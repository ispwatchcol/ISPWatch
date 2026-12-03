<?php

namespace Tests\Feature\Router;

use App\Models\Plan;
use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MikroTik\RouterEndpointResolver;
use App\Services\MikroTikSshService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * «Cargar a RB» un plan en un router RADIUS (AAA).
 *
 * Reporte de CNO (piloto PILOTO-AAA, 2026-12-02): la carga masiva de un plan
 * PPPoE al router lógico respondía «El router no tiene credenciales completas:
 * IP VPN (¿VPN conectada?). Genera el script VPN y conéctalo primero». No se
 * escribía nada —eso estaba bien—, pero el mensaje pedía montar una VPN hacia
 * un equipo que puede no existir: lo contrario del modelo RADIUS, donde
 * ISPWatch no escribe en el router y la velocidad la aplica el AAA.
 *
 * Lo que se cuida: el rechazo llega ANTES de mirar credenciales y de resolver
 * el endpoint, así que no se abre ninguna sesión contra el CORE.
 */
class RadiusRouterPlanSyncTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    private function actingAdmin(Tenant $tenant): void
    {
        $role = Role::create(['name' => 'Admin' . (++$this->seq), 'permissions' => ['*']]);

        Sanctum::actingAs(User::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]));
    }

    /** Falla la prueba si alguien intenta tocar la red. */
    private function forbidNetwork(): void
    {
        $this->mock(MikroTikSshService::class)->shouldNotReceive(
            'syncPppoeProfileOnRouter',
            'syncHotspotUserProfileOnRouter',
            'syncPcqEngineOnRouter',
        );
        $this->mock(RouterEndpointResolver::class)->shouldNotReceive('resolve');
    }

    public static function endpoints(): array
    {
        return [
            'PPPoE'   => ['pppoe', 'sync-pppoe-profile'],
            'HotSpot' => ['hotspot', 'sync-hotspot-profile'],
            'PCQ'     => ['pcq', 'sync-pcq-engine'],
        ];
    }

    #[Test]
    #[DataProvider('endpoints')]
    public function un_router_radius_rechaza_la_carga_del_plan_sin_pedir_vpn(string $type, string $endpoint): void
    {
        $tenant = Tenant::factory()->create();
        $this->actingAdmin($tenant);
        $this->forbidNetwork();

        // Router lógico como PILOTO-AAA: RADIUS activo y sin IP ni credenciales.
        $router = Router::create([
            'name'      => 'PILOTO-AAA',
            'tenant_id' => $tenant->id,
            'status'    => 'active',
            'radius'    => true,
        ]);
        $plan = Plan::factory()->create(['tenant_id' => $tenant->id, 'type' => $type]);

        $response = $this->postJson("/api/plans/{$plan->id}/{$endpoint}", ['router_id' => $router->id]);

        $response->assertStatus(422)
            ->assertJsonPath('success', false)
            ->assertJsonPath('code', 'router_managed_by_external_aaa');

        $message = $response->json('message');
        $this->assertStringContainsString('PILOTO-AAA', $message);
        $this->assertStringContainsString('RADIUS', $message);
        $this->assertStringNotContainsString('VPN', $message);
    }

    #[Test]
    public function un_router_radius_con_credenciales_tampoco_recibe_el_plan(): void
    {
        // Aunque el equipo sea real y tenga VPN y credenciales, en RADIUS
        // ISPWatch no escribe en él: el rechazo no depende de que falten datos.
        $tenant = Tenant::factory()->create();
        $this->actingAdmin($tenant);
        $this->forbidNetwork();

        $router = Router::create([
            'name'        => 'NAS real',
            'tenant_id'   => $tenant->id,
            'status'      => 'active',
            'radius'      => true,
            'ip'          => '10.10.10.5',
            'user_rb'     => 'admin',
            'password_rb' => 'secreta',
        ]);
        $plan = Plan::factory()->create(['tenant_id' => $tenant->id, 'type' => 'pppoe']);

        $this->postJson("/api/plans/{$plan->id}/sync-pppoe-profile", ['router_id' => $router->id])
            ->assertStatus(422)
            ->assertJsonPath('code', 'router_managed_by_external_aaa');
    }

    #[Test]
    public function un_router_clasico_sin_credenciales_sigue_pidiendo_la_vpn(): void
    {
        // El mensaje de la VPN es el correcto para un router que ISPWatch sí
        // gestiona: el arreglo no debe tragárselo.
        $tenant = Tenant::factory()->create();
        $this->actingAdmin($tenant);
        $this->forbidNetwork();

        $router = Router::create([
            'name'      => 'RB clásico',
            'tenant_id' => $tenant->id,
            'status'    => 'active',
            'pppoe'     => true,
        ]);
        $plan = Plan::factory()->create(['tenant_id' => $tenant->id, 'type' => 'pppoe']);

        $response = $this->postJson("/api/plans/{$plan->id}/sync-pppoe-profile", ['router_id' => $router->id]);

        $response->assertStatus(422)->assertJsonMissingPath('code');
        $this->assertStringContainsString('Genera el script VPN', $response->json('message'));
    }
}

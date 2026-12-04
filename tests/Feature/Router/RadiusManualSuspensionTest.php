<?php

namespace Tests\Feature\Router;

use App\Models\ApiClient;
use App\Models\CustomerProfile;
use App\Models\PartnerEvent;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MikroTik\RouterEndpointResolver;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Corte y reconexión MANUALES de un cliente en un router RADIUS (AAA).
 *
 * La pregunta de CNO (piloto PILOTO-AAA, 2026-12-04): si el cliente de prueba
 * tiene «No facturar», ¿un corte manual sigue publicando el evento y cambiando
 * `access.granted`? Sí: `exclude_from_billing` sólo lo saca del ciclo
 * AUTOMÁTICO, y la decisión de acceso depende del estado comercial, no de la
 * facturación. Esta prueba lo fija de punta a punta: botón del panel → feed →
 * `/customers/{id}`.
 *
 * También fija el mensaje. El cliente de un router RADIUS no lleva IP (la
 * asigna el pool del AAA), y el panel respondía «suspendido (sin router
 * asignado)»: falso, y sugería que algo había fallado.
 */
class RadiusManualSuspensionTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private string $partnerToken;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();

        $role = Role::create(['name' => 'Admin', 'permissions' => ['*']]);
        Sanctum::actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));

        $client = ApiClient::create(['tenant_id' => $this->tenant->id, 'name' => 'AAA CNO', 'is_active' => true]);
        $token  = $client->createToken('aaa', ['read:customers', 'read:services', 'read:events']);
        $token->accessToken->forceFill(['allowed_ips' => ['127.0.0.1']])->save();
        $this->partnerToken = $token->plainTextToken;

        // Ni el corte ni la reconexión pueden intentar llegar a un equipo.
        $this->mock(RouterEndpointResolver::class)->shouldNotReceive('resolve');
    }

    private function customerOn(Router $router, bool $excludeFromBilling = false): CustomerProfile
    {
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);
        $plan = Plan::factory()->create(['tenant_id' => $this->tenant->id, 'type' => 'pppoe', 'name' => 'PILOTO-AAA-5M']);

        return CustomerProfile::create([
            'user_id'              => $user->id,
            'name'                 => 'Piloto',
            'last_name'            => 'Uno',
            'cedula'               => '900' . $user->id,
            'service_status'       => 'activo',
            'status'               => true,
            'service_id'           => $plan->id,
            'router_id'            => $router->id,
            'ip_user'              => null,
            'pppoe_username'       => 'piloto.uno',
            'exclude_from_billing' => $excludeFromBilling,
        ]);
    }

    private function access(int $customerId): array
    {
        return $this->withHeaders(['Authorization' => 'Bearer ' . $this->partnerToken])
            ->getJson("/api/v1/partner/customers/{$customerId}")
            ->assertOk()
            ->json('data.access');
    }

    private function eventTypes(int $customerId): array
    {
        return PartnerEvent::where('customer_id', $customerId)->orderBy('id')->pluck('event_type')->all();
    }

    #[Test]
    public function con_no_facturar_el_corte_manual_publica_el_evento_y_niega_el_acceso(): void
    {
        $router   = Router::create(['tenant_id' => $this->tenant->id, 'name' => 'PILOTO-AAA', 'status' => 'active', 'radius' => true]);
        $customer = $this->customerOn($router, excludeFromBilling: true);
        $id       = (int) $customer->user_id;

        $this->assertTrue($this->access($id)['granted']);

        $corte = $this->postJson("/api/customers/{$id}/suspend")->assertOk()->assertJsonPath('success', true);
        $this->assertStringContainsString('RADIUS', $corte->json('message'));
        $this->assertStringNotContainsString('sin router', $corte->json('message'));

        $this->assertSame(['granted' => false, 'reason' => 'suspended'], $this->access($id));
        $this->assertContains(PartnerEvent::SERVICE_SUSPENDED, $this->eventTypes($id));

        $reconexion = $this->postJson("/api/customers/{$id}/activate")->assertOk()->assertJsonPath('success', true);
        $this->assertStringContainsString('RADIUS', $reconexion->json('message'));

        $this->assertSame(['granted' => true, 'reason' => 'active'], $this->access($id));
        $this->assertContains(PartnerEvent::SERVICE_REACTIVATED, $this->eventTypes($id));

        // «No facturar» no se tocó: sigue fuera del ciclo automático.
        $this->assertTrue((bool) $customer->fresh()->exclude_from_billing);
    }

    #[Test]
    public function en_un_router_clasico_sin_ip_el_mensaje_no_dice_que_no_tiene_router(): void
    {
        $router   = Router::create(['tenant_id' => $this->tenant->id, 'name' => 'RB-SEDE', 'status' => 'active', 'ip' => '10.9.0.2']);
        $customer = $this->customerOn($router);

        $message = $this->postJson("/api/customers/{$customer->user_id}/suspend")->assertOk()->json('message');

        $this->assertStringNotContainsString('sin router asignado', $message);
        $this->assertStringContainsString('no tiene IP asignada', $message);
    }
}

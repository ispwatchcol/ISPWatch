<?php

namespace Tests\Feature\Router;

use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\Router;
use App\Models\SuspensionActionLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MikroTik\RouterEndpointResolver;
use App\Services\MikroTik\SuspensionManager;
use App\Services\RouterPolicyInstallerService;
use App\Services\RouterProvisioningService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * Tocaima, 2026-12-07: al SUSPENDER, el panel decía «Cliente suspendido en BD
 * pero error en router: Failed to remove IP from suspended list», que es el
 * error de una RECONEXIÓN vieja, en un aviso verde.
 *
 * Tres fallas juntas: el motivo real del router solo iba al log del servidor
 * (a la tabla iba un genérico), el panel leía «el último log del cliente» sin
 * mirar de qué acción era, y la pantalla pintaba de verde un `success: false`.
 * Estas pruebas fijan las dos primeras; la tercera vive en Customers.vue.
 */
class ManualCutShowsRouterReasonTest extends TestCase
{
    use RefreshDatabase;

    private const TIMEOUT = 'No se pudo abrir SSH al router 172.16.16.248:22 desde el CORE. Nadie respondió en esa dirección. Detalle del router: action timed out - try again (13)';

    private Tenant $tenant;
    private Router $router;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();

        $role = Role::create(['name' => 'Admin', 'permissions' => ['*']]);
        Sanctum::actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));

        $this->router = Router::create([
            'tenant_id'    => $this->tenant->id,
            'name'         => 'CORE_TOCAIMA',
            'status'       => 'active',
            'ip'           => '172.16.16.248',
            'vpn_username' => 'mL6b8SjaHa',
            'user_rb'      => 'ispwatch',
            'password_rb'  => 'secreto',
        ]);

        $this->mock(RouterEndpointResolver::class)->shouldReceive('resolve')->andReturn([
            'ip' => '172.16.16.248', 'ssh_port' => 22, 'api_port' => 8728, 'source' => 'ppp-active',
            'drifted' => false, 'stored_ip' => '172.16.16.248', 'duplicate_tunnels' => [],
        ]);
        $this->mock(RouterPolicyInstallerService::class)->shouldReceive('ensurePolicyInstalled')->andReturn(true);
    }

    private function customer(bool $active): CustomerProfile
    {
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

        return CustomerProfile::create([
            'user_id'        => $user->id,
            'name'           => 'Cliente',
            'last_name'      => 'Tocaima',
            'cedula'         => '700' . $user->id,
            'status'         => $active,
            'service_status' => $active ? 'activo' : 'suspendido',
            'router_id'      => $this->router->id,
            'ip_user'        => '10.72.103.50',
        ]);
    }

    private function routerSays(string $method, array $result): void
    {
        $manager = Mockery::mock(SuspensionManager::class);
        $manager->shouldReceive($method)->once()->andReturn($result);

        $this->app->instance(RouterProvisioningService::class, new RouterProvisioningService($manager));
    }

    /** Las dos filas abiertas que dejaron los intentos anteriores, la de reconexión más nueva. */
    private function previousFailures(int $customerId): SuspensionActionLog
    {
        $suspend = SuspensionActionLog::create([
            'router_id' => $this->router->id, 'customer_id' => $customerId, 'ip' => '10.72.103.50',
            'action' => SuspensionActionLog::ACTION_SUSPEND, 'status' => SuspensionActionLog::STATUS_FAILED,
            'attempts' => 1, 'error_message' => 'Failed to add IP to suspended list',
        ]);
        SuspensionActionLog::create([
            'router_id' => $this->router->id, 'customer_id' => $customerId, 'ip' => '10.72.103.50',
            'action' => SuspensionActionLog::ACTION_UNSUSPEND, 'status' => SuspensionActionLog::STATUS_FAILED,
            'attempts' => 1, 'error_message' => 'Failed to remove IP from suspended list',
        ]);

        return $suspend;
    }

    #[Test]
    public function el_corte_fallido_muestra_el_motivo_del_router_y_no_el_de_una_reconexion_vieja(): void
    {
        $customer = $this->customer(active: true);
        $id       = (int) $customer->user_id;
        $previous = $this->previousFailures($id);

        $this->routerSays('addSuspendedIpViaCore', ['success' => false, 'message' => self::TIMEOUT]);

        $message = $this->postJson("/api/customers/{$id}/suspend")
            ->assertOk()
            ->assertJsonPath('success', false)
            ->json('message');

        $this->assertStringContainsString('action timed out', $message);
        $this->assertStringContainsString('NO aplicó el corte', $message);
        $this->assertStringNotContainsString('Failed to remove IP', $message);

        // El motivo queda también en la fila del corte, que es la que ve el
        // panel de failover; se reutilizó la abierta y sumó el intento.
        $log = $previous->fresh();
        $this->assertStringContainsString('action timed out', $log->error_message);
        $this->assertStringStartsWith('No se pudo agregar la IP a la lista de suspendidos', $log->error_message);
        $this->assertSame(2, (int) $log->attempts);
    }

    #[Test]
    public function la_reconexion_fallida_muestra_su_propio_motivo(): void
    {
        $customer = $this->customer(active: false);
        $id       = (int) $customer->user_id;

        // Aquí la fila más nueva es la de un corte: la trampa es la inversa.
        SuspensionActionLog::create([
            'router_id' => $this->router->id, 'customer_id' => $id, 'ip' => '10.72.103.50',
            'action' => SuspensionActionLog::ACTION_UNSUSPEND, 'status' => SuspensionActionLog::STATUS_FAILED,
            'attempts' => 1, 'error_message' => 'Failed to remove IP from suspended list',
        ]);
        SuspensionActionLog::create([
            'router_id' => $this->router->id, 'customer_id' => $id, 'ip' => '10.72.103.50',
            'action' => SuspensionActionLog::ACTION_SUSPEND, 'status' => SuspensionActionLog::STATUS_FAILED,
            'attempts' => 1, 'error_message' => 'Failed to add IP to suspended list',
        ]);

        $this->routerSays('removeSuspendedIpViaCore', ['success' => false, 'message' => self::TIMEOUT]);

        $message = $this->postJson("/api/customers/{$id}/activate")
            ->assertOk()
            ->assertJsonPath('success', false)
            ->json('message');

        $this->assertStringContainsString('action timed out', $message);
        $this->assertStringContainsString('NO lo reconectó', $message);
        $this->assertStringNotContainsString('Failed to add IP', $message);
    }

    #[Test]
    public function el_corte_que_si_entra_sigue_diciendo_exito(): void
    {
        $customer = $this->customer(active: true);
        $id       = (int) $customer->user_id;

        $this->routerSays('addSuspendedIpViaCore', ['success' => true, 'message' => 'Operación suspend exitosa via CORE']);

        $this->postJson("/api/customers/{$id}/suspend")
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('message', 'Cliente suspendido correctamente.');

        $this->assertSame(
            SuspensionActionLog::STATUS_SUCCESS,
            SuspensionActionLog::where('customer_id', $id)->where('action', SuspensionActionLog::ACTION_SUSPEND)->value('status')
        );
    }
}

<?php

namespace Tests\Feature\Billing;

use App\Constants\Permissions;
use App\Models\Billing;
use App\Models\BillingActionLog;
use App\Models\CustomerInstallation;
use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\InvoiceCarryover;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Plan;
use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use App\Models\UserService;
use App\Services\BillingService;
use App\Services\BooksAuditService;
use App\Services\InstallationBillingService;
use App\Services\WhatsAppService;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-129 · R1: los dos arreglos rescatados de `develop` conviven con lo que
 * main ya tenía.
 *
 *  - La corrida mensual resiliente (c7b8f6a, bitácora § 140) sobre la puerta
 *    única de la mensualidad de #300 y los candados de #301.
 *  - La cartera que solo cubre lo que la factura debe (223615b, P-103, § 141)
 *    con abonos de Facturación que entran por la vía idempotente de KAN-128
 *    (`registerPaymentOnce`, `client_request_id`, `replayed`).
 */
class BillingRescueCoexistenceTest extends TestCase
{
    use RefreshDatabase;

    private int $seq = 0;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 9, 30, 0));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    // ── Corrida mensual ─────────────────────────────────────────────────

    #[Test]
    public function la_corrida_mensual_factura_a_los_demas_aunque_un_cliente_lance_y_el_comando_sale_con_1(): void
    {
        $tenant = Tenant::factory()->create();
        $plan   = Plan::factory()->create(['tenant_id' => $tenant->id, 'cost_product' => 50000, 'is_courtesy' => false]);

        $routerA = $this->router($tenant);
        $routerB = $this->router($tenant);

        $sanoA = $this->cliente($tenant, $routerA, $plan);
        $roto  = $this->cliente($tenant, $routerA, $plan);
        $sanoB = $this->cliente($tenant, $routerB, $plan);

        $service = new class(app(WhatsAppService::class)) extends BillingService {
            /** @var int[] */
            public array $rotos = [];

            protected function resolveFirstInvoiceCharge(
                CustomerProfile $profile,
                ?UserService $userService,
                Billing $billingConfig,
                Plan $servicePlan,
                Carbon $periodStart,
                Carbon $periodEnd,
            ): ?array {
                if (in_array((int) $profile->user_id, $this->rotos, true)) {
                    throw new \RuntimeException('cliente roto a propósito');
                }

                return parent::resolveFirstInvoiceCharge($profile, $userService, $billingConfig, $servicePlan, $periodStart, $periodEnd);
            }
        };
        $service->rotos = [$roto->id];
        $this->app->instance(BillingService::class, $service);

        // El comando del planificador: la corrida termina, pero no en «Successfully».
        $this->artisan('billing:generate-monthly')->assertExitCode(1);

        foreach ([$sanoA, $sanoB] as $sano) {
            $this->assertSame(1, $this->mensualidadesDeOctubre($sano), "El cliente {$sano->id} se quedó sin factura.");
        }
        $this->assertSame(0, $this->mensualidadesDeOctubre($roto));

        $log = BillingActionLog::where('customer_id', $roto->id)->sole();
        $this->assertSame(BillingActionLog::ACTION_GENERATE_MONTHLY, $log->action);
        $this->assertSame(BillingActionLog::STATUS_FAILED, $log->status);
        $this->assertStringContainsString('cliente roto a propósito', $log->last_error);
        $this->assertSame([$roto->id], array_column($service->lastRunFailures(), 'customer_id'));

        // La hora siguiente, ya sin la causa: se recupera y la fila se cierra.
        // Los sanos no se duplican (puerta única de #300).
        $service->rotos = [];
        Carbon::setTestNow(Carbon::create(2026, 10, 1, 10, 30, 0));
        $this->artisan('billing:generate-monthly')->assertExitCode(0);

        foreach ([$sanoA, $sanoB, $roto] as $cliente) {
            $this->assertSame(1, $this->mensualidadesDeOctubre($cliente));
        }
        $this->assertSame(BillingActionLog::STATUS_SUCCESS, $log->fresh()->status);
    }

    // ── Cartera de instalación + abono idempotente de Facturación ───────

    #[Test]
    public function la_cartera_solo_cubre_el_faltante_con_un_abono_de_facturacion_reenviado_y_rechaza_el_exceso_con_422(): void
    {
        $tenant  = Tenant::factory()->create();
        $cliente = User::factory()->create(['tenant_id' => $tenant->id]);
        $cartera = app(InstallationBillingService::class);

        // Orden de $100.000; el técnico cobró $40.000.
        $orden = CustomerInstallation::create([
            'tenant_id'         => $tenant->id,
            'customer_id'       => $cliente->id,
            'scheduled_date'    => now()->toDateString(),
            'address'           => 'Calle 1',
            'status'            => 'pendiente',
            'installation_cost' => 100000,
            'payment_received'  => 40000,
            'payment_method'    => 'Efectivo',
        ]);
        $factura = $cartera->upsertInstallationInvoice($orden->refresh(), $tenant->id);

        // Abono en Facturación por la vía de KAN-128. Llega dos veces (504 y reintento).
        $abono = [
            'tenant_id'         => $tenant->id,
            'customer_id'       => $cliente->id,
            'amount'            => 30000,
            'payment_date'      => now()->toDateString(),
            'method'            => 'Efectivo',
            'client_request_id' => 'k-rescate-1',
            'allocations'       => [['invoice_id' => $factura->id, 'amount' => 30000]],
        ];
        [$primero, $creado]   = app(BillingService::class)->registerPaymentOnce($abono);
        [$segundo, $creado2]  = app(BillingService::class)->registerPaymentOnce($abono);

        $this->assertTrue($creado);
        $this->assertFalse($creado2, 'El reenvío creó otro pago.');
        $this->assertSame($primero->id, $segundo->id);
        $this->assertEquals(70000, (float) PaymentAllocation::where('invoice_id', $factura->id)->sum('amount'),
            'El reenvío dejó otra asignación sobre la factura.');

        // El abono parcial cerró la factura y mandó los $30.000 que faltaban a la mensualidad.
        $this->assertEquals(30000, (float) InvoiceCarryover::shortfalls()->where('from_invoice_id', $factura->id)->sum('amount'));

        // Volver a guardar la cartera con lo mismo: solo cubre su faltante ($40.000).
        $factura = $cartera->upsertInstallationInvoice(tap($orden->refresh())->update(['payment_notes' => 'revisado']), $tenant->id);
        $propio  = Payment::withoutGlobalScope('tenant')->where('installation_id', $orden->id)->sole();
        $this->assertEquals(40000, (float) PaymentAllocation::where('payment_id', $propio->id)->sum('amount'));
        $this->assertEquals(0, (float) $factura->balance_due);

        // Subir lo recibido por encima del faltante, en el servicio: ValidationException…
        try {
            $orden->refresh()->update(['payment_received' => 50000]);
            $cartera->upsertInstallationInvoice($orden->refresh(), $tenant->id);
            $this->fail('La cartera cubrió algo que ya estaba abonado en Facturación.');
        } catch (ValidationException $e) {
            $this->assertStringContainsString('hasta $40.000, no $50.000', $e->errors()['payment_received'][0]);
        }
        $orden->refresh()->update(['payment_received' => 40000]);

        // …y por la API: 422, y la orden no queda a medias.
        Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);
        $rol = Role::create([
            'name' => 'Cartera', 'code' => 'staff', 'tenant_id' => $tenant->id,
            'permissions' => [Permissions::VIEW_SUPPORT, Permissions::VIEW_CLIENTS, Permissions::ADD_CLIENTS, Permissions::EDIT_DISCOUNT],
        ]);
        $asesor = User::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $rol->id]);

        $this->actingAs($asesor)
            ->putJson("/api/installations/{$orden->id}/billing", ['payment_received' => 50000])
            ->assertStatus(422)
            ->assertJsonValidationErrors('payment_received');

        $this->assertEquals(40000, (float) $orden->fresh()->payment_received);
        $this->assertSame(2, Payment::withoutGlobalScope('tenant')->where('customer_id', $cliente->id)->count());
        $this->assertSame([], app(BooksAuditService::class)->run($tenant->id));
    }

    // ── Helpers ─────────────────────────────────────────────────────────

    private function router(Tenant $tenant): Router
    {
        $this->seq++;

        $config = Billing::create([
            'create_invoice'      => Carbon::create(2026, 1, 1)->toDateString(),
            'create_invoice_time' => '09:00:00',
            'payment_day'         => Carbon::create(2026, 1, 10)->toDateString(),
            'overdue_invoices'    => 2,
            'billing_mode'        => Billing::MODE_ANTICIPADO,
            'status'              => 'pending',
        ]);

        return Router::create([
            'name'              => "Router {$this->seq}",
            'tenant_id'         => $tenant->id,
            'billing_router_id' => $config->id,
            'status'            => 'active',
        ]);
    }

    private function cliente(Tenant $tenant, Router $router, Plan $plan): User
    {
        $this->seq++;
        $inicio = Carbon::create(2026, 3, 1);

        $user = User::factory()->create(['tenant_id' => $tenant->id, 'created_at' => $inicio]);

        CustomerProfile::create([
            'user_id'           => $user->id,
            'name'              => "Cliente{$this->seq}",
            'last_name'         => "Apellido{$this->seq}",
            'router_id'         => $router->id,
            'status'            => true,
            'service_status'    => 'activo',
            'installation_date' => $inicio->toDateString(),
        ]);

        UserService::create([
            'user_id'         => $user->id,
            'service_plan_id' => $plan->id,
            'status'          => UserService::STATUS_ACTIVE,
            'start_date'      => $inicio,
        ]);

        return $user;
    }

    private function mensualidadesDeOctubre(User $user): int
    {
        return Invoice::where('customer_id', $user->id)
            ->whereDate('period_start', '>=', '2026-10-01')
            ->whereDate('period_start', '<=', '2026-10-31')
            ->count();
    }
}

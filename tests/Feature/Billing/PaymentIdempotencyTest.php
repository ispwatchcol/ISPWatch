<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\PaymentAllocation;
use App\Models\Role;
use App\Models\SuspensionActionLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use App\Services\WhatsAppService;
use App\Support\ReconnectionOutcome;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Mockery;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-128 · P-54 (parte A): un pago reenviado no entra dos veces.
 *
 * EL CASO REAL. El cajero registra el pago de un cliente cortado. El pago se
 * guarda y la petición sigue abierta mientras se reconecta el router por SSH.
 * El router tarda, el gateway devuelve 504, el cajero cree que no entró y
 * vuelve a pulsar. Hasta ahora eso era el mismo dinero contado dos veces.
 *
 * LO QUE FIJAN ESTAS PRUEBAS. La pantalla manda una clave por formulario
 * (`client_request_id`). Una segunda petición con la misma clave devuelve el
 * pago guardado (`replayed`) sin crear fila y sin volver a reconectar, y le
 * cuenta al cajero cómo quedó la reconexión, leyéndolo sin red. Una clave
 * reusada con otros datos no se toma por repetición. La clave de otro ISP no
 * existe para este. Cuando dos peticiones con la misma clave se cruzan, la
 * garantía es el índice único, no la consulta previa.
 */
class PaymentIdempotencyTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Tenant $otroTenant;
    private User $admin;
    private User $cajero;
    private User $cliente;
    private User $otroCliente;

    protected function setUp(): void
    {
        parent::setUp();

        // `CheckPermission` deja pasar siempre a `role_id == 1`: se quema ese
        // id para que el cajero sin `execute_mass_actions` no pase por el bypass.
        Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

        $this->tenant     = Tenant::factory()->create(['name' => 'ISP propio']);
        $this->otroTenant = Tenant::factory()->create(['name' => 'ISP ajeno']);

        $this->admin  = $this->staff($this->tenant, ['*']);
        $this->cajero = $this->staff($this->tenant, ['view_billing', 'register_payments']);

        $this->cliente     = $this->clienteDe($this->tenant);
        $this->otroCliente = $this->clienteDe($this->tenant);
    }

    protected function tearDown(): void
    {
        // Si Mockery lanza en close(), RefreshDatabase tiene que poder revertir
        // igual; si no, el test siguiente muere por la transacción abierta.
        try {
            Mockery::close();
        } finally {
            parent::tearDown();
        }
    }

    // ── Andamiaje ────────────────────────────────────────────────────

    private function staff(Tenant $tenant, array $permissions): User
    {
        $rol = Role::create(['name' => 'Rol ' . uniqid(), 'tenant_id' => $tenant->id, 'permissions' => $permissions]);

        return User::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $rol->id]);
    }

    private function clienteDe(Tenant $tenant, array $perfil = []): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        CustomerProfile::create(array_merge([
            'user_id'   => $user->id,
            'tenant_id' => $tenant->id,
            'name'      => 'Cliente',
            'last_name' => $tenant->name,
            'status'    => true,
        ], $perfil));

        return $user;
    }

    /**
     * Cliente cortado por mora, SIN router asignado: la reconexión queda
     * pendiente sin tocar ningún equipo (la frena el preflight), que es el
     * desenlace fallido más barato de reproducir.
     */
    private function clienteCortadoSinRouter(): User
    {
        $user = $this->clienteDe($this->tenant, [
            'status'         => false,
            'service_status' => 'suspendido',
            'router_id'      => null,
            'ip_user'        => '10.0.0.9',
        ]);

        $this->facturaAbierta($user);

        return $user;
    }

    private function facturaAbierta(User $user): Invoice
    {
        return Invoice::create([
            'tenant_id'    => $this->tenant->id,
            'customer_id'  => $user->id,
            'number'       => uniqid('INV-'),
            'issue_date'   => now()->subDays(30),
            'due_date'     => now()->subDays(10),
            'period_start' => now()->subMonth()->startOfMonth(),
            'period_end'   => now()->subMonth()->endOfMonth(),
            'subtotal'     => 25000,
            'total'        => 25000,
            'balance_due'  => 25000,
            'status'       => 'overdue',
        ]);
    }

    private function cuerpo(array $extra = []): array
    {
        return $extra + [
            'tenant_id'    => $this->tenant->id,
            'customer_id'  => $this->cliente->id,
            'amount'       => 25000,
            'payment_date' => '2026-11-30',
            'method'       => 'Efectivo',
        ];
    }

    private function registrar(array $extra = [], ?User $como = null)
    {
        return $this->actingAs($como ?? $this->admin)->postJson('/api/billing/payments', $this->cuerpo($extra));
    }

    /**
     * BillingService real con `reactivateIfCleared` contado. Constructor real
     * y `passthru`, así el pago y la reconexión siguen siendo de verdad.
     */
    private function espiarReconexion(int $veces): void
    {
        $spy = Mockery::mock(BillingService::class, [app(WhatsAppService::class)])->makePartial();
        $spy->shouldReceive('reactivateIfCleared')->times($veces)->passthru();

        $this->app->instance(BillingService::class, $spy);
    }

    private function pagos(): int
    {
        return Payment::withoutGlobalScopes()->count();
    }

    // ── Repetición con la misma clave ────────────────────────────────

    #[Test]
    public function misma_clave_dos_veces_un_solo_pago_y_una_sola_reconexion(): void
    {
        $cortado = $this->clienteCortadoSinRouter();
        $this->espiarReconexion(1);

        $primero = $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-504'])
            ->assertCreated()
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('reactivation.pending', true);

        // El cajero no vio la respuesta (504) y vuelve a pulsar: misma clave.
        $segundo = $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-504'])
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('id', $primero->json('id'));

        $this->assertSame(1, $this->pagos(), 'La repetición no puede crear otra fila.');
        $this->assertSame(1, PaymentAllocation::count(), 'Ni volver a repartir el dinero en facturas.');
        $this->assertEquals(0, (float) Invoice::where('customer_id', $cortado->id)->value('balance_due'));

        // La forma del 201 se conserva en la repetición.
        $segundo->assertJsonStructure(['id', 'allocations', 'creator', 'reactivation', 'correlation_id', 'replayed', 'message']);
        $this->assertNotSame($primero->json('correlation_id'), $segundo->json('correlation_id'));
    }

    #[Test]
    public function la_repeticion_cuenta_que_la_reconexion_quedo_pendiente_sin_volver_a_intentarla(): void
    {
        $cortado = $this->clienteCortadoSinRouter();
        $this->espiarReconexion(1);

        $primero = $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-pend'])
            ->assertCreated()
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::PENDIENTE_ROUTER_NO_ASIGNADO);

        $logs = SuspensionActionLog::count();

        $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-pend'])
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('reactivation.was_suspended', true)
            ->assertJsonPath('reactivation.pending', true)
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::PENDIENTE_ROUTER_NO_ASIGNADO)
            ->assertJsonPath('reactivation.can_retry', true)
            ->assertJsonPath('reactivation.log_id', $primero->json('reactivation.log_id'))
            ->assertJsonPath('reactivation.original_correlation_id', $primero->json('correlation_id'));

        $this->assertSame($logs, SuspensionActionLog::count(), 'Leer el estado no puede escribir en la bitácora de cortes.');
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'payment.reconnection')->count());
    }

    #[Test]
    public function la_repeticion_ofrece_el_reintento_con_la_misma_regla_que_el_201(): void
    {
        $cortado = $this->clienteCortadoSinRouter();

        $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-cajero'], $this->cajero)
            ->assertCreated()
            ->assertJsonPath('reactivation.can_retry', false);

        $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-cajero'], $this->cajero)
            ->assertOk()
            ->assertJsonPath('reactivation.pending', true)
            ->assertJsonPath('reactivation.can_retry', false);
    }

    #[Test]
    public function si_un_reintento_ya_reconecto_la_repeticion_no_grita_pendiente(): void
    {
        $cortado = $this->clienteCortadoSinRouter();

        $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-ok'])
            ->assertJsonPath('reactivation.pending', true);

        // Lo que deja un reintento exitoso desde Acciones masivas.
        SuspensionActionLog::where('customer_id', $cortado->id)->latest('id')->first()
            ->update(['status' => SuspensionActionLog::STATUS_SUCCESS, 'outcome' => ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE]);

        $this->registrar(['customer_id' => $cortado->id, 'client_request_id' => 'k-ok'])
            ->assertOk()
            ->assertJsonPath('reactivation.pending', false)
            ->assertJsonPath('reactivation.can_retry', false)
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::YA_REACTIVADO);
    }

    #[Test]
    public function la_repeticion_de_un_cliente_que_no_estaba_cortado_no_habla_de_reconexion(): void
    {
        $this->espiarReconexion(1);

        $this->registrar(['client_request_id' => 'k-activo'])->assertCreated();

        $this->registrar(['client_request_id' => 'k-activo'])
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('reactivation.was_suspended', false)
            ->assertJsonPath('reactivation.pending', false)
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::NO_APLICA);
    }

    #[Test]
    public function la_referencia_se_compara_normalizada_al_repetir(): void
    {
        $primero = $this->registrar(['client_request_id' => 'k-ref', 'reference' => 'ABC-1'])->assertCreated();

        $this->registrar(['client_request_id' => 'k-ref', 'reference' => '  abc-1 '])
            ->assertOk()
            ->assertJsonPath('id', $primero->json('id'));
    }

    #[Test]
    public function un_reintento_con_referencia_no_choca_con_su_propio_aviso(): void
    {
        // El aviso de duplicado buscaría justo este pago (misma referencia):
        // la búsqueda por clave va antes, así que el reintento nunca recibe 409.
        $this->registrar(['client_request_id' => 'k-mismo', 'reference' => 'TRX-77'])->assertCreated();

        $this->registrar(['client_request_id' => 'k-mismo', 'reference' => 'TRX-77'])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame(1, $this->pagos());
    }

    #[Test]
    public function un_reintento_de_registrar_de_todas_formas_no_duplica_ni_la_auditoria(): void
    {
        $this->registrar(['client_request_id' => 'k-1', 'reference' => 'R-1'])->assertCreated();
        $this->registrar(['client_request_id' => 'k-2', 'reference' => 'R-1'])->assertStatus(409);

        $this->registrar(['client_request_id' => 'k-2', 'reference' => 'R-1', 'confirm_duplicate' => true])->assertCreated();
        // El 504 cae justo en «Registrar de todas formas» y el cajero repite.
        $this->registrar(['client_request_id' => 'k-2', 'reference' => 'R-1', 'confirm_duplicate' => true])
            ->assertOk()
            ->assertJsonPath('replayed', true);

        $this->assertSame(2, $this->pagos());
        $this->assertSame(1, AuditLog::withoutGlobalScopes()->where('action', 'payment.duplicate_confirmed')->count());
    }

    // ── La clave reusada con otros datos no es una repetición ─────────

    public static function cambiosQueHacenOtroPago(): array
    {
        return [
            'otro monto'          => ['amount', 30000],
            'otra fecha'          => ['payment_date', '2026-11-29'],
            'otro cliente'        => ['customer_id', 'otro'],
            'otra referencia'     => ['reference', 'OTRA'],
            'otra forma de pago'  => ['method', 'Transferencia'],
        ];
    }

    #[Test]
    #[DataProvider('cambiosQueHacenOtroPago')]
    public function la_misma_clave_con_otros_datos_responde_422_y_no_crea_nada(string $campo, mixed $valor): void
    {
        $primero = $this->registrar(['client_request_id' => 'k-reuso', 'reference' => 'REF-1'])->assertCreated();

        $valor = $valor === 'otro' ? $this->otroCliente->id : $valor;

        $this->registrar(['client_request_id' => 'k-reuso', 'reference' => 'REF-1', $campo => $valor])
            ->assertStatus(422)
            ->assertJsonPath('code', 'request_key_mismatch')
            ->assertJsonPath('existing.id', $primero->json('id'))
            ->assertJsonPath('existing.amount', '25000.00')
            ->assertJsonPath('existing.payment_date', '2026-11-30')
            ->assertJsonPath('existing.reference', 'REF-1')
            ->assertJsonMissingPath('replayed');

        $this->assertSame(1, $this->pagos(), 'El pago viejo no se devuelve como repetición ni se crea otro.');
    }

    // ── Aislamiento por tenant ───────────────────────────────────────

    #[Test]
    public function una_clave_de_otro_tenant_no_devuelve_ese_pago(): void
    {
        $staffAjeno   = $this->staff($this->otroTenant, ['*']);
        $clienteAjeno = $this->clienteDe($this->otroTenant);

        $ajeno = $this->actingAs($staffAjeno)->postJson('/api/billing/payments', [
            'customer_id'       => $clienteAjeno->id,
            'amount'            => 25000,
            'payment_date'      => '2026-11-30',
            'method'            => 'Efectivo',
            'client_request_id' => 'k-compartida',
        ])->assertCreated();

        // Misma clave, aunque el cuerpo diga que es del otro tenant: manda la sesión.
        $propio = $this->registrar(['client_request_id' => 'k-compartida', 'tenant_id' => $this->otroTenant->id])
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->assertNotSame($ajeno->json('id'), $propio->json('id'));
        $this->assertSame($this->tenant->id, (int) Payment::withoutGlobalScopes()->find($propio->json('id'))->tenant_id);
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('tenant_id', $this->otroTenant->id)->count());
    }

    // ── La carrera ───────────────────────────────────────────────────

    #[Test]
    public function la_carrera_perdida_devuelve_el_pago_ganador(): void
    {
        // Reproduce el instante exacto de la carrera: la petición B busca la
        // clave y no la encuentra; justo entonces A confirma su pago (la fila
        // rival, insertada FUERA de la transacción de B), y B intenta insertar.
        // El índice único la rechaza, B revierte todo y responde con el de A.
        $this->espiarReconexion(0);
        $this->facturaAbierta($this->cliente);

        $rival = null;
        DB::listen(function (QueryExecuted $q) use (&$rival) {
            if ($rival !== null || !str_contains($q->sql, '"client_request_id" = ?')) {
                return;
            }

            $rival = DB::table('payments')->insertGetId([
                'tenant_id'         => $this->tenant->id,
                'customer_id'       => $this->cliente->id,
                'amount'            => 25000,
                'payment_date'      => '2026-11-30',
                'method'            => 'Efectivo',
                'status'            => 'completed',
                'client_request_id' => 'k-carrera',
                'created_at'        => now(),
                'updated_at'        => now(),
            ]);
        });

        $this->registrar(['client_request_id' => 'k-carrera'])
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('id', $rival);

        $this->assertSame(1, $this->pagos());
        $this->assertSame(0, PaymentAllocation::count(), 'Las asignaciones del perdedor se revirtieron con su pago.');
        $this->assertEquals(25000, (float) Invoice::where('customer_id', $this->cliente->id)->value('balance_due'));
    }

    #[Test]
    public function el_indice_rechaza_dos_pagos_con_la_misma_clave_en_un_tenant_y_la_admite_en_otro(): void
    {
        // La garantía ante dos peticiones simultáneas vive en el motor.
        $fila = fn (int $tenantId, int $customerId) => [
            'tenant_id' => $tenantId, 'customer_id' => $customerId, 'amount' => 1000,
            'payment_date' => '2026-11-30', 'method' => 'cash', 'status' => 'completed',
            'client_request_id' => 'k-motor', 'created_at' => now(), 'updated_at' => now(),
        ];

        DB::table('payments')->insert($fila($this->tenant->id, $this->cliente->id));
        DB::table('payments')->insert($fila($this->otroTenant->id, $this->clienteDe($this->otroTenant)->id));
        $this->assertSame(2, $this->pagos());

        $this->expectException(UniqueConstraintViolationException::class);
        DB::table('payments')->insert($fila($this->tenant->id, $this->otroCliente->id));
    }

    // ── Clientes que no mandan clave ─────────────────────────────────

    #[Test]
    public function sin_clave_funciona_como_hoy(): void
    {
        $respuesta = $this->registrar()
            ->assertCreated()
            ->assertJsonStructure(['id', 'allocations', 'creator', 'reactivation', 'correlation_id'])
            ->assertJsonPath('replayed', false)
            ->assertJsonPath('client_request_id', null);

        // Otro pago distinto, también sin clave, entra como siempre.
        $this->registrar(['amount' => 18000])->assertCreated();

        $this->assertSame(2, $this->pagos());
        $this->assertNull(Payment::withoutGlobalScopes()->find($respuesta->json('id'))->client_request_id);
    }
}

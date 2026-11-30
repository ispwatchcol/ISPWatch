<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\CustomerProfile;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-128 · P-54 (parte A): aviso de pago repetido.
 *
 * La clave de idempotencia protege el reenvío del MISMO formulario. No protege
 * al cajero que, tras un 504, recarga la pantalla y digita el pago otra vez:
 * eso es un formulario nuevo y una clave nueva. Para ese caso está el aviso.
 * Antes de crear, si ya hay un pago que parece el mismo dinero, se responde
 * 409 con el pago anterior y el cajero decide.
 *
 * «Parece el mismo dinero»: mismo tenant, cliente, monto y fecha de pago,
 * estado `completed`, y además la misma referencia no vacía, o ninguna
 * referencia y menos de BillingService::DUPLICATE_WINDOW_MINUTES entre los dos.
 *
 * Es un aviso, no una restricción: `confirm_duplicate` registra igual y deja
 * constancia en audit_logs de quién lo hizo y sobre qué pago anterior.
 */
class PossibleDuplicatePaymentTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Tenant $otroTenant;
    private User $staff;
    private User $cliente;
    private User $otroCliente;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(Carbon::parse('2026-11-30 10:00:00'));

        $this->tenant     = Tenant::factory()->create(['name' => 'ISP propio']);
        $this->otroTenant = Tenant::factory()->create(['name' => 'ISP ajeno']);

        $rol = Role::create(['name' => 'Admin', 'permissions' => ['*']]);

        $this->staff = User::factory()->create([
            'tenant_id'     => $this->tenant->id,
            'role_id'       => $rol->id,
            'name'          => 'Caja Uno',
            'user_name'     => 'Laura',
            'user_lastname' => 'Pérez',
        ]);

        $this->cliente     = $this->clienteDe($this->tenant);
        $this->otroCliente = $this->clienteDe($this->tenant);
    }

    private function clienteDe(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        CustomerProfile::create([
            'user_id'   => $user->id,
            'tenant_id' => $tenant->id,
            'name'      => 'Cliente',
            'last_name' => $tenant->name,
            'status'    => true,
        ]);

        return $user;
    }

    /** Cada llamada es un formulario nuevo: clave nueva, salvo que se pida otra. */
    private function registrar(array $extra = [])
    {
        return $this->actingAs($this->staff)->postJson('/api/billing/payments', $extra + [
            'customer_id'       => $this->cliente->id,
            'amount'            => 25000,
            'payment_date'      => '2026-11-30',
            'method'            => 'Efectivo',
            'client_request_id' => (string) Str::uuid(),
        ]);
    }

    private function pagos(): int
    {
        return Payment::withoutGlobalScopes()->count();
    }

    // ── Con referencia ───────────────────────────────────────────────

    #[Test]
    public function la_misma_referencia_responde_409_con_el_pago_existente(): void
    {
        $primero = $this->registrar(['reference' => 'ABC-1'])->assertCreated();

        $this->travel(3)->minutes();

        $this->registrar(['reference' => '  abc-1 '])
            ->assertStatus(409)
            ->assertJsonPath('code', 'possible_duplicate')
            ->assertJsonPath('window_minutes', BillingService::DUPLICATE_WINDOW_MINUTES)
            ->assertJsonPath('existing.id', $primero->json('id'))
            ->assertJsonPath('existing.amount', '25000.00')
            ->assertJsonPath('existing.payment_date', '2026-11-30')
            ->assertJsonPath('existing.reference', 'ABC-1')
            ->assertJsonPath('existing.created_at', Carbon::parse('2026-11-30 10:00:00')->toIso8601String())
            ->assertJsonPath('existing.creator.id', $this->staff->id)
            ->assertJsonPath('existing.creator.user_name', 'Laura')
            ->assertJsonPath('existing.creator.user_lastname', 'Pérez')
            ->assertJsonStructure(['message', 'correlation_id']);

        $this->assertSame(1, $this->pagos(), 'El aviso no crea nada.');
    }

    #[Test]
    public function con_la_misma_referencia_avisa_aunque_hayan_pasado_horas(): void
    {
        $this->registrar(['reference' => 'TRX-9'])->assertCreated();

        $this->travel(2)->hours();

        $this->registrar(['reference' => 'TRX-9'])->assertStatus(409);
    }

    #[Test]
    public function una_referencia_distinta_es_otro_pago(): void
    {
        $this->registrar(['reference' => 'TRX-1'])->assertCreated();
        $this->registrar(['reference' => 'TRX-2'])->assertCreated();

        $this->assertSame(2, $this->pagos());
    }

    // ── Sin referencia: sólo dentro de la ventana ─────────────────────

    #[Test]
    public function sin_referencia_dentro_de_la_ventana_responde_409(): void
    {
        $this->registrar()->assertCreated();

        $this->travel(9 * 60 + 59)->seconds();

        $this->registrar()->assertStatus(409)->assertJsonPath('existing.reference', null);
        $this->assertSame(1, $this->pagos());
    }

    #[Test]
    public function sin_referencia_fuera_de_la_ventana_entra(): void
    {
        $this->registrar()->assertCreated();

        $this->travel(10 * 60 + 1)->seconds();

        $this->registrar()->assertCreated();
        $this->assertSame(2, $this->pagos());
    }

    #[Test]
    public function un_pago_con_referencia_no_se_toma_por_uno_sin_referencia(): void
    {
        // «Sin referencia» es que NINGUNO de los dos la tenga: un comprobante
        // nuevo contra un pago sin comprobante no es el mismo dinero.
        $this->registrar()->assertCreated();
        $this->registrar(['reference' => 'TRX-1'])->assertCreated();
    }

    // ── Lo que hace que sea otro pago ────────────────────────────────

    public static function otrosPagos(): array
    {
        return [
            'monto distinto'   => ['amount', 25001],
            'cliente distinto' => ['customer_id', 'otro'],
            'fecha distinta'   => ['payment_date', '2026-11-29'],
        ];
    }

    #[Test]
    #[DataProvider('otrosPagos')]
    public function otro_monto_cliente_o_fecha_entra_sin_aviso(string $campo, mixed $valor): void
    {
        $this->registrar(['reference' => 'R-1'])->assertCreated();

        $valor = $valor === 'otro' ? $this->otroCliente->id : $valor;

        $this->registrar(['reference' => 'R-1', $campo => $valor])->assertCreated();
        $this->assertSame(2, $this->pagos());
    }

    #[Test]
    public function un_pago_anulado_no_cuenta_como_duplicado(): void
    {
        $primero = $this->registrar(['reference' => 'R-1'])->assertCreated();
        Payment::withoutGlobalScopes()->whereKey($primero->json('id'))->update(['status' => 'void']);

        $this->registrar(['reference' => 'R-1'])->assertCreated();
    }

    #[Test]
    public function el_aviso_no_mira_pagos_de_otro_tenant(): void
    {
        // Una fila incoherente a propósito (cliente de este ISP, tenant ajeno)
        // para probar que la consulta se acota por tenant y no sólo por cliente.
        DB::table('payments')->insert([
            'tenant_id' => $this->otroTenant->id, 'customer_id' => $this->cliente->id,
            'amount' => 25000, 'payment_date' => '2026-11-30', 'method' => 'Efectivo',
            'reference' => 'R-1', 'status' => 'completed', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->registrar(['reference' => 'R-1'])->assertCreated();
    }

    #[Test]
    public function sin_clave_de_idempotencia_el_aviso_tambien_funciona(): void
    {
        $this->registrar(['reference' => 'R-1', 'client_request_id' => null])->assertCreated();
        $this->registrar(['reference' => 'R-1', 'client_request_id' => null])->assertStatus(409);
    }

    // ── Registrar de todas formas ────────────────────────────────────

    #[Test]
    public function confirm_duplicate_registra_y_deja_auditoria(): void
    {
        $primero = $this->registrar(['reference' => 'R-1'])->assertCreated();
        $this->registrar(['reference' => 'R-1'])->assertStatus(409);

        $segundo = $this->registrar(['reference' => 'R-1', 'confirm_duplicate' => true])
            ->assertCreated()
            ->assertJsonPath('replayed', false);

        $this->assertSame(2, $this->pagos());

        $audit = AuditLog::withoutGlobalScopes()->where('action', 'payment.duplicate_confirmed')->sole();

        $this->assertSame($this->staff->id, (int) $audit->user_id, 'El autor queda registrado.');
        $this->assertSame($this->tenant->id, (int) $audit->tenant_id);
        $this->assertSame(Payment::class, $audit->model_type);
        $this->assertSame($segundo->json('id'), (int) $audit->model_id);
        $this->assertSame($primero->json('id'), $audit->new_values['previous_payment_id']);
        $this->assertSame($segundo->json('correlation_id'), $audit->new_values['correlation_id']);
        $this->assertSame('R-1', $audit->new_values['reference']);
    }

    #[Test]
    public function confirm_duplicate_sin_duplicado_no_deja_auditoria_ni_se_puede_fabricar(): void
    {
        // Ni el flag sin duplicado real, ni un `duplicate_of` metido en el
        // cuerpo, escriben la entrada: sólo el servidor sabe si hubo aviso.
        $this->registrar(['reference' => 'R-1', 'confirm_duplicate' => true, 'duplicate_of' => 999])
            ->assertCreated();

        $this->assertSame(0, AuditLog::withoutGlobalScopes()->where('action', 'payment.duplicate_confirmed')->count());
    }
}

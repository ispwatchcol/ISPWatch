<?php

namespace Tests\Feature\Billing;

use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Symfony\Component\Process\Process;
use Tests\TestCase;

/**
 * KAN-128 · La carrera REAL del recaudo sobre PostgreSQL: dos procesos del
 * sistema operativo, cada uno con su conexión, registrando el mismo pago con
 * la misma clave de idempotencia.
 *
 * A registra y se queda con la transacción abierta (la fila existe pero nadie
 * más la ve). B arranca mientras tanto: su búsqueda por clave no encuentra
 * nada, su aviso de duplicado tampoco, e intenta insertar. El índice único
 * `payments_client_request_unique` lo detiene hasta que A confirma, y entonces
 * lo rechaza. B revierte todo y responde con el pago de A.
 *
 * Es lo que la prueba de SQLite simula con un `DB::listen`. Aquí lo hace el
 * motor: si mañana alguien cambia el índice por una consulta previa, B no
 * esperaría y entraría un segundo pago.
 *
 * Sólo corre en el job de PostgreSQL del CI, como
 * MonthlyInvoiceConcurrencyPostgresTest, del que copia el arnés. No usa
 * RefreshDatabase: los hijos tienen que ver datos CONFIRMADOS.
 */
class PaymentIdempotencyPostgresTest extends TestCase
{
    private const HOLD_MS = 3000;

    private ?int $tenantId = null;

    protected function setUp(): void
    {
        parent::setUp();

        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Concurrencia real: sólo en el job de PostgreSQL.');
        }

        if (!Schema::hasColumn('payments', 'client_request_id')) {
            $this->markTestSkipped('La base de PostgreSQL no está migrada.');
        }
    }

    protected function tearDown(): void
    {
        if ($this->tenantId !== null) {
            $this->purgeTenant($this->tenantId);
        }

        parent::tearDown();
    }

    #[Test]
    public function two_processes_with_the_same_key_register_one_payment(): void
    {
        $c = $this->committedCustomer();

        [$a, $b] = $this->race($this->writer('hold', $c), $this->writer('create', $c));

        $this->assertTrue($a['created'], 'A tenía que crear el pago.');
        $this->assertFalse($b['created'], 'B tenía que devolver el pago de A, no crear otro.');
        $this->assertSame($a['payment_id'], $b['payment_id']);
        $this->assertGreaterThanOrEqual(1000, $b['elapsed_ms'], 'B tenía que ESPERAR al índice, no pasar de largo.');

        $this->assertSame(1, DB::table('payments')->where('tenant_id', $c['tenant_id'])->count());
        $this->assertSame(1, DB::table('payment_allocations')
            ->whereIn('payment_id', DB::table('payments')->where('tenant_id', $c['tenant_id'])->pluck('id'))
            ->count(), 'Las asignaciones de B se revirtieron con su pago.');
        $this->assertEquals(0, (float) DB::table('invoices')->where('customer_id', $c['customer_id'])->value('balance_due'));
    }

    // ── Andamiaje (el de MonthlyInvoiceConcurrencyPostgresTest) ──────────

    /** @return array{0: array<string,mixed>, 1: array<string,mixed>} */
    private function race(Process $a, Process $b): array
    {
        $a->start();
        $a->waitUntil(fn ($type, $out) => str_contains($out, 'LOCKED'));

        $b->start();
        $a->wait();
        $b->wait();

        $this->assertTrue($a->isSuccessful(), 'A falló: ' . $a->getErrorOutput() . $a->getOutput());
        $this->assertTrue($b->isSuccessful(), 'B falló: ' . $b->getErrorOutput() . $b->getOutput());

        return [$this->parse($a), $this->parse($b)];
    }

    private function parse(Process $p): array
    {
        $this->assertMatchesRegularExpression('/^RESULT \{.*\}$/m', $p->getOutput(), 'Sin RESULT: ' . $p->getOutput());
        preg_match('/^RESULT (\{.*\})$/m', $p->getOutput(), $m);

        return json_decode($m[1], true);
    }

    private function writer(string $modo, array $c): Process
    {
        return new Process(
            [PHP_BINARY, base_path('tests/Support/Concurrency/payment_writer.php'), $modo, json_encode([
                'tenant_id'   => $c['tenant_id'],
                'customer_id' => $c['customer_id'],
                'key'         => 'k-concurrencia',
                'hold_ms'     => self::HOLD_MS,
            ])],
            base_path(),
            $this->childEnv(),
            null,
            60
        );
    }

    /** La conexión YA RESUELTA de esta prueba, explícita, y sin correo real. */
    private function childEnv(): array
    {
        $cfg = DB::connection()->getConfig();

        return [
            'APP_ENV'          => 'testing',
            'DB_CONNECTION'    => 'pgsql',
            'DB_HOST'          => (string) $cfg['host'],
            'DB_PORT'          => (string) ($cfg['port'] ?? '5432'),
            'DB_DATABASE'      => (string) $cfg['database'],
            'DB_USERNAME'      => (string) $cfg['username'],
            'DB_PASSWORD'      => (string) ($cfg['password'] ?? ''),
            'DB_SCHEMA'        => (string) ($cfg['schema'] ?? $cfg['search_path'] ?? 'public'),
            'DB_SSLMODE'       => (string) ($cfg['sslmode'] ?? 'disable'),
            'DB_URL'           => '',
            'MAIL_MAILER'      => 'array',
            'QUEUE_CONNECTION' => 'sync',
        ];
    }

    /** Cliente al día con una factura abierta, todo CONFIRMADO para que los hijos lo vean. */
    private function committedCustomer(): array
    {
        $tenant = Tenant::factory()->create();
        $this->tenantId = (int) $tenant->id;

        $user = User::factory()->create(['tenant_id' => $tenant->id]);

        CustomerProfile::create([
            'user_id' => $user->id, 'tenant_id' => $tenant->id, 'name' => 'Concurrencia',
            'last_name' => 'Recaudo', 'status' => true, 'service_status' => 'activo',
        ]);

        $invoice = new Invoice([
            'customer_id'  => $user->id,
            'number'       => uniqid('INV-'),
            'issue_date'   => '2026-11-01',
            'due_date'     => '2026-11-10',
            'period_start' => '2026-11-01',
            'period_end'   => '2026-11-30',
            'subtotal'     => 25000,
            'total'        => 25000,
            'balance_due'  => 25000,
            'status'       => 'issued',
        ]);
        $invoice->tenant_id = $tenant->id;
        $invoice->save();

        return ['tenant_id' => (int) $tenant->id, 'customer_id' => (int) $user->id];
    }

    private function purgeTenant(int $tenantId): void
    {
        $users    = DB::table('users')->where('tenant_id', $tenantId)->pluck('id')->all();
        $invoices = DB::table('invoices')->where('tenant_id', $tenantId)->pluck('id')->all();
        $payments = DB::table('payments')->where('tenant_id', $tenantId)->pluck('id')->all();

        DB::transaction(function () use ($tenantId, $users, $invoices, $payments) {
            DB::table('payment_allocations')->whereIn('payment_id', $payments)->delete();
            DB::table('customer_credits')->whereIn('customer_id', $users)->delete();
            DB::table('invoice_items')->whereIn('invoice_id', $invoices)->delete();

            foreach (['invoice_carryovers', 'billing_action_logs', 'partner_events', 'audit_logs', 'invoices', 'payments'] as $tabla) {
                if (Schema::hasTable($tabla) && Schema::hasColumn($tabla, 'tenant_id')) {
                    DB::table($tabla)->where('tenant_id', $tenantId)->delete();
                }
            }

            DB::table('suspension_action_logs')->whereIn('customer_id', $users)->delete();
            DB::table('customer_profile')->whereIn('user_id', $users)->delete();
            DB::table('users')->whereIn('id', $users)->delete();
            DB::table('tenant')->where('id', $tenantId)->delete();
        });
    }
}

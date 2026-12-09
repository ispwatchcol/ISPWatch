<?php

namespace Tests\Feature\Billing;

use App\Models\AuditLog;
use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\Payment;
use App\Models\Role;
use App\Models\Router;
use App\Models\SuspensionActionLog;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MikroTik\RouterEndpointResolver;
use App\Services\MikroTik\SuspensionManager;
use App\Services\OverdueSuspensionService;
use App\Services\RouterProvisioningService;
use App\Support\ReconnectionLock;
use App\Support\ReconnectionOutcome;
use App\Support\TimeBudget;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Laravel\Sanctum\Sanctum;
use Mockery;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-128, parte B: el pago contesta a tiempo aunque el router no.
 *
 * El router es un doble que, al hablarle, adelanta el reloj del presupuesto:
 * «colgado 60 s» tarda cero segundos de verdad. Todo lo demás —candado,
 * bitácora, reconciliador, HTTP— es el código real. Que los sockets de verdad se
 * corten lo prueba SilentRouterTest.
 */
class BoundedReconnectionTest extends TestCase
{
    use RefreshDatabase;

    private float $clock = 0.0;

    /** Cuántas veces se habló con un equipo. */
    private int $sessions = 0;

    private Tenant $tenant;

    private Router $router;

    private int $seq = 1;

    protected function setUp(): void
    {
        parent::setUp();

        // role_id 1 se salta los permisos: se quema.
        Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

        $this->tenant = Tenant::factory()->create();
        $this->router = Router::create([
            'name' => 'Router ' . uniqid(), 'tenant_id' => $this->tenant->id, 'status' => 'active',
            'ip' => '10.10.0.1', 'user_rb' => 'ispwatch', 'password_rb' => 'secreto-del-router',
        ]);

        TimeBudget::useClock(fn () => $this->clock);

        $this->mock(RouterEndpointResolver::class, function ($mock) {
            $mock->shouldReceive('resolveIp')->andReturn('10.10.0.1');
            $mock->shouldReceive('resolve')->andReturn([
                'ip' => '10.10.0.1', 'ssh_port' => 22, 'api_port' => 8728, 'source' => 'db',
                'drifted' => false, 'stored_ip' => '10.10.0.1', 'duplicate_tunnels' => [],
            ]);
        });

        Sanctum::actingAs($this->staff($this->tenant, ['view_billing', 'register_payments', 'execute_mass_actions']));
    }

    protected function tearDown(): void
    {
        TimeBudget::useClock(null);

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

    private function cliente(array $perfil = []): User
    {
        $user = User::factory()->create(['tenant_id' => $this->tenant->id]);

        CustomerProfile::updateOrCreate(['user_id' => $user->id], array_merge([
            'tenant_id' => $this->tenant->id, 'name' => 'Cliente', 'last_name' => 'Nº ' . $user->id,
            'router_id' => $this->router->id, 'ip_user' => '10.0.0.' . ++$this->seq,
            'status' => true, 'service_status' => 'activo',
        ], $perfil));

        return $user;
    }

    /** Cliente cortado por mora, con una factura vencida de 25.000. */
    private function cortado(): User
    {
        $user = $this->cliente(['status' => false, 'service_status' => 'suspendido']);

        Invoice::create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $user->id, 'number' => uniqid('INV-'),
            'issue_date' => now()->subDays(30), 'due_date' => now()->subDays(10),
            'period_start' => now()->subMonth()->startOfMonth(), 'period_end' => now()->subMonth()->endOfMonth(),
            'subtotal' => 25000, 'total' => 25000, 'balance_due' => 25000, 'status' => 'overdue',
        ]);

        return $user;
    }

    /** Reconexión que el equipo no confirmó, sobre un cliente ya activo. */
    private function sinConfirmar(User $cliente, array $overrides = []): SuspensionActionLog
    {
        return SuspensionActionLog::create(array_merge([
            'router_id' => $this->router->id, 'customer_id' => $cliente->id, 'ip' => '10.0.0.5',
            'action' => SuspensionActionLog::ACTION_UNSUSPEND, 'reason' => SuspensionActionLog::REASON_AUTO_RECONNECT,
            'outcome' => ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK, 'status' => SuspensionActionLog::STATUS_FAILED,
            'attempts' => 1, 'next_retry_at' => now()->subMinute(),
        ], $overrides));
    }

    /**
     * El equipo tarda `$seconds` en contestar. Si no le alcanza el plazo, la
     * capa de red corta y devuelve el fallo, como haría la de verdad.
     */
    private function routerTarda(float $seconds, bool $ok = true): void
    {
        $this->routerResponde(function () use ($seconds, $ok) {
            $left = TimeBudget::active()?->remaining() ?? INF;
            $this->clock += min($seconds, $left);

            return $seconds >= $left || !$ok
                ? ['success' => false, 'message' => 'Error: el router no respondió a tiempo.']
                : ['success' => true];
        });
    }

    private function routerResponde(callable $respuesta): void
    {
        $manager = Mockery::mock(SuspensionManager::class);
        $manager->shouldReceive('removeSuspendedIpViaCore')->andReturnUsing(function () use ($respuesta) {
            $this->sessions++;

            return $respuesta();
        });

        $this->app->instance(RouterProvisioningService::class, new RouterProvisioningService($manager));
    }

    private function pagar(User $cliente, array $datos = []): TestResponse
    {
        return $this->postJson('/api/billing/payments', array_merge([
            'customer_id'  => $cliente->id,
            'amount'       => 25000,
            'payment_date' => now()->toDateString(),
            'method'       => 'cash',
        ], $datos));
    }

    private function estado(int $pagoId): TestResponse
    {
        return $this->getJson("/api/billing/payments/{$pagoId}/reconnection")->assertOk();
    }

    private function reconciliar(?float $tope = null): array
    {
        return app(OverdueSuspensionService::class)->reconcileReconnections(maxSeconds: $tope);
    }

    private function fila(User $cliente): ?SuspensionActionLog
    {
        return SuspensionActionLog::where('customer_id', $cliente->id)->latest('id')->first();
    }

    /** El margen del candado que deja un intento cortado por tiempo. */
    private function pasaElMargen(): void
    {
        $this->travel(5)->minutes();
    }

    // ── (a) El router contesta a tiempo: igual que siempre ───────────

    #[Test]
    public function router_rapido_reconecta_igual_que_hoy(): void
    {
        $this->routerTarda(3);
        $cliente = $this->cortado();

        $pago = $this->pagar($cliente)
            ->assertCreated()
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE)
            ->assertJsonPath('reactivation.pending', false)
            ->assertJsonPath('reactivation.in_progress', false)
            ->assertJsonPath('reactivation.next_check_at', null);

        $this->assertSame(SuspensionActionLog::STATUS_SUCCESS, $this->fila($cliente)->status);
        $this->estado($pago->json('id'))->assertJsonPath('outcome', ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE);

        // Y suelta el candado: el siguiente no espera a nadie.
        $this->assertFalse(ReconnectionLock::busy($cliente->id));
    }

    #[Test]
    public function un_router_que_falla_a_tiempo_sigue_diciendo_que_fallo(): void
    {
        $this->routerTarda(3, ok: false);

        $this->pagar($this->cortado())
            ->assertCreated()
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK)
            ->assertJsonPath('reactivation.in_progress', false);
    }

    #[Test]
    public function un_si_en_el_ultimo_instante_es_un_si(): void
    {
        $this->routerResponde(function () {
            $this->clock += 60;

            return ['success' => true];
        });

        $this->pagar($this->cortado())
            ->assertCreated()
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE);
    }

    // ── (b) Router colgado ───────────────────────────────────────────

    #[Test]
    public function router_colgado_guarda_el_pago_y_deja_la_reconexion_en_curso(): void
    {
        $this->routerTarda(60);
        $cliente = $this->cortado();

        $respuesta = $this->pagar($cliente)
            ->assertCreated()
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::PENDIENTE_EN_CURSO)
            ->assertJsonPath('reactivation.label', 'Reconexión en curso')
            ->assertJsonPath('reactivation.pending', true)
            ->assertJsonPath('reactivation.in_progress', true);

        // En el tiempo prometido: el plazo entero, con 7 s de margen hasta 25.
        $this->assertLessThanOrEqual(18.0, $this->clock);
        $this->assertSame(1, $this->sessions);

        // El pago queda, la factura se salda y el cliente vuelve a estar activo.
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('customer_id', $cliente->id)->count());
        $this->assertSame('paid', Invoice::where('customer_id', $cliente->id)->value('status'));
        $this->assertTrue((bool) CustomerProfile::where('user_id', $cliente->id)->value('status'));

        // Y la fila que recoge el reconciliador.
        $fila = $this->fila($cliente);
        $this->assertSame(SuspensionActionLog::ACTION_UNSUSPEND, $fila->action);
        $this->assertSame(SuspensionActionLog::STATUS_FAILED, $fila->status);
        $this->assertSame(ReconnectionOutcome::PENDIENTE_EN_CURSO, $fila->outcome);
        $this->assertSame(1, (int) $fila->attempts);
        $this->assertEqualsWithDelta(120, now()->diffInSeconds($fila->next_retry_at), 5);
        $this->assertStringContainsString('no respondió a tiempo', $fila->error_message);
        $this->assertSame($fila->id, $respuesta->json('reactivation.log_id'));
        $this->assertNotNull($respuesta->json('reactivation.next_check_at'));

        $this->assertSame(
            ReconnectionOutcome::PENDIENTE_EN_CURSO,
            AuditLog::withoutTenantScope()->where('action', 'payment.reconnection')->latest('id')->first()->new_values['outcome']
        );
    }

    #[Test]
    public function el_cliente_ya_figura_activo_mientras_se_habla_con_el_router(): void
    {
        // Si no, reconcile-suspensions lo recorta a mitad de la reconexión.
        $cliente = $this->cortado();
        $estado  = null;

        $this->routerResponde(function () use ($cliente, &$estado) {
            $estado = (bool) CustomerProfile::where('user_id', $cliente->id)->value('status');

            return ['success' => true];
        });

        $this->pagar($cliente)->assertCreated();

        $this->assertTrue($estado);
    }

    // ── (c) El reconciliador la termina ──────────────────────────────

    #[Test]
    public function el_reconciliador_la_completa_una_sola_vez(): void
    {
        $this->routerTarda(60);
        $cliente = $this->cortado();
        $pago    = $this->pagar($cliente)->json('id');

        // Antes de tiempo no la toca.
        $this->assertSame(0, $this->reconciliar()['reconnected_ok']);
        $this->assertSame(1, $this->sessions);

        $this->pasaElMargen();
        $this->routerTarda(40); // no cabía en el pago; en segundo plano sí

        $this->assertSame(1, $this->reconciliar()['reconnected_ok']);
        $this->assertSame(2, $this->sessions);
        $this->assertSame(1, SuspensionActionLog::where('customer_id', $cliente->id)->count());
        $this->assertSame(SuspensionActionLog::STATUS_SUCCESS, $this->fila($cliente)->status);

        // La pantalla del cajero se entera, y con el desenlace verdadero.
        $this->estado($pago)
            ->assertJsonPath('outcome', ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE)
            ->assertJsonPath('router_ok', true)
            ->assertJsonPath('in_progress', false);

        // Otra corrida no vuelve al equipo.
        $this->assertSame(0, $this->reconciliar()['reconnected_ok']);
        $this->assertSame(2, $this->sessions);
    }

    #[Test]
    public function si_el_reconciliador_tampoco_puede_pasa_a_fallo_con_el_backoff_de_siempre(): void
    {
        $this->routerTarda(200);
        $cliente = $this->cortado();
        $pago    = $this->pagar($cliente)->json('id');

        $this->pasaElMargen();
        $this->assertSame(1, $this->reconciliar()['reconnect_failed']);

        $fila = $this->fila($cliente);
        $this->assertSame(ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK, $fila->outcome);
        $this->assertSame(2, (int) $fila->attempts);
        $this->assertEqualsWithDelta(
            SuspensionActionLog::RETRY_BACKOFF_SECONDS[2],
            now()->diffInSeconds($fila->next_retry_at),
            5
        );

        $this->estado($pago)
            ->assertJsonPath('outcome', ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK)
            ->assertJsonPath('in_progress', false)
            ->assertJsonPath('can_retry', true);
    }

    #[Test]
    public function una_reconexion_vieja_sin_cerrar_no_estorba_a_la_nueva(): void
    {
        // Reconexión fallida → vuelven a cortarlo → paga. Si el pago reutilizara
        // la fila vieja, quedaría detrás del corte y el reconciliador la daría
        // por superada: no se completaría nunca.
        $cliente = $this->cortado();
        $vieja   = $this->sinConfirmar($cliente);
        $this->sinConfirmar($cliente, [
            'action' => SuspensionActionLog::ACTION_SUSPEND, 'status' => SuspensionActionLog::STATUS_SUCCESS, 'outcome' => null,
        ]);

        $this->routerTarda(60);
        $this->pagar($cliente)->assertCreated()->assertJsonPath('reactivation.in_progress', true);
        $this->assertGreaterThan($vieja->id, $this->fila($cliente)->id);

        $this->pasaElMargen();
        $this->routerTarda(1);
        $this->assertSame(1, $this->reconciliar()['reconnected_ok']);

        // Y la vieja deja de figurar como pendiente en el panel de failover.
        $this->assertSame(SuspensionActionLog::STATUS_SUCCESS, $vieja->fresh()->status);
    }

    // ── (d) El cajero reenvía el mismo pago ──────────────────────────

    #[Test]
    public function reenviar_el_mismo_pago_mientras_esta_pendiente_no_abre_otra_sesion(): void
    {
        $this->routerTarda(60);
        $cliente = $this->cortado();
        $clave   = ['client_request_id' => 'kan-128-b'];

        $primero = $this->pagar($cliente, $clave)->assertCreated();

        $this->pagar($cliente, $clave)
            ->assertOk()
            ->assertJsonPath('replayed', true)
            ->assertJsonPath('id', $primero->json('id'))
            ->assertJsonPath('reactivation.outcome', ReconnectionOutcome::PENDIENTE_EN_CURSO)
            ->assertJsonPath('reactivation.in_progress', true);

        $this->assertSame(1, $this->sessions);
        $this->assertSame(1, Payment::withoutGlobalScopes()->where('customer_id', $cliente->id)->count());
    }

    #[Test]
    public function reenviar_con_la_primera_peticion_aun_viva_dice_en_curso(): void
    {
        // El pago ya está guardado y el cliente activo, pero su petición sigue
        // con el router: todavía no hay bitácora que leer.
        $cliente = $this->cliente();
        $pago    = Payment::create([
            'tenant_id' => $this->tenant->id, 'customer_id' => $cliente->id, 'amount' => 25000,
            'payment_date' => now()->toDateString(), 'method' => 'cash', 'status' => 'completed',
        ]);
        ReconnectionLock::acquire($cliente->id, 18);

        $this->estado($pago->id)->assertJsonPath('in_progress', true);
    }

    // ── (e) Una sola sesión por cliente ──────────────────────────────

    #[Test]
    public function nadie_abre_una_segunda_sesion_mientras_otro_la_tiene(): void
    {
        $this->routerTarda(1);
        $cliente = $this->cliente();
        $fila    = $this->sinConfirmar($cliente);

        // El reconciliador lo tiene tomado.
        $this->assertNotNull(ReconnectionLock::acquire($cliente->id, 90));

        // El reintento del cajero.
        $this->postJson("/api/billing/customers/{$cliente->id}/retry-reconnection")
            ->assertStatus(409)
            ->assertJsonPath('message', 'Ya hay una reconexión en curso para este cliente. Espera a que termine.');

        // El de Acciones masivas.
        $this->postJson("/api/billing/suspension-logs/{$fila->id}/retry")
            ->assertJsonPath('success', false)
            ->assertJsonPath('message', 'ya hay una reconexión en curso para este cliente. Espera a que termine.');

        // Otra corrida del reconciliador.
        $this->assertSame(1, $this->reconciliar()['skipped_in_flight']);

        $this->assertSame(0, $this->sessions);

        // Y la fila del que sí la tiene queda como estaba.
        $fila->refresh();
        $this->assertSame(SuspensionActionLog::STATUS_FAILED, $fila->status);
        $this->assertSame(1, (int) $fila->attempts);
    }

    #[Test]
    public function un_pago_con_el_candado_tomado_se_guarda_y_queda_en_curso(): void
    {
        $this->routerTarda(1);
        $cliente = $this->cortado();
        ReconnectionLock::acquire($cliente->id, 90);

        $this->pagar($cliente)
            ->assertCreated()
            ->assertJsonPath('reactivation.in_progress', true);

        $this->assertSame(0, $this->sessions);
    }

    #[Test]
    public function cortada_por_tiempo_el_candado_no_se_suelta_de_inmediato(): void
    {
        // El ssh-exec puede seguir vivo dentro del CORE.
        $this->routerTarda(60);
        $cliente = $this->cortado();
        $this->pagar($cliente)->assertCreated();

        $this->assertTrue(ReconnectionLock::busy($cliente->id));
        $this->postJson("/api/billing/customers/{$cliente->id}/retry-reconnection")->assertStatus(409);

        $this->pasaElMargen();
        $this->assertFalse(ReconnectionLock::busy($cliente->id));
    }

    #[Test]
    public function mirar_el_candado_no_lo_toma(): void
    {
        $this->assertFalse(ReconnectionLock::busy(77));
        $this->assertNotNull(ReconnectionLock::acquire(77, 18));
        $this->assertTrue(ReconnectionLock::busy(77));
    }

    // ── Presupuesto total de la corrida ──────────────────────────────

    #[Test]
    public function con_mas_pendientes_de_los_que_caben_la_corrida_para_antes_del_tope_y_la_siguiente_retoma(): void
    {
        $this->routerTarda(200); // routers caídos: cada intento agota sus 90 s

        $ids = [];
        foreach (range(1, 5) as $_) {
            $cliente = $this->cliente();
            $this->sinConfirmar($cliente);
            $ids[] = $cliente->id;
        }

        $tope   = (float) config('billing.reconnect.run_seconds');
        $vistos = [];

        foreach ([[2, 3], [2, 1], [1, 0]] as [$intentados, $quedan]) {
            $inicio = $this->clock;
            $stats  = $this->reconciliar($tope);

            $this->assertSame($intentados, $stats['reconnect_failed']);
            $this->assertSame($quedan, $stats['deferred']);
            $this->assertLessThanOrEqual($tope, $this->clock - $inicio);

            $vistos[] = SuspensionActionLog::where('attempts', 2)->orderBy('id')->pluck('customer_id')->all();
        }

        // Por antigüedad, y cada uno exactamente una vez.
        $this->assertSame(array_slice($ids, 0, 2), $vistos[0]);
        $this->assertSame(array_slice($ids, 0, 4), $vistos[1]);
        $this->assertSame($ids, $vistos[2]);
        $this->assertSame(5, $this->sessions);

        // Los ya intentados quedaron en backoff: no hay nada más que hacer.
        $this->assertSame(0, $this->reconciliar($tope)['reconnect_failed']);
    }

    #[Test]
    public function el_comando_aplica_el_tope_y_su_candado_es_mayor(): void
    {
        $this->routerTarda(200);
        foreach (range(1, 4) as $_) {
            $this->sinConfirmar($this->cliente());
        }

        $this->artisan('billing:reconcile-reconnections');
        $this->assertSame(2, $this->sessions);

        $evento = collect(app(Schedule::class)->events())
            ->first(fn ($e) => str_contains((string) $e->command, 'billing:reconcile-reconnections'));

        $this->assertTrue($evento->withoutOverlapping);
        $this->assertGreaterThan(config('billing.reconnect.run_seconds'), $evento->expiresAt * 60);
    }

    // ── «Reconexión pendiente»: ficha, listado, panel y /health ──────

    #[Test]
    public function mientras_no_se_confirme_la_ficha_y_el_listado_dicen_reconexion_pendiente(): void
    {
        Sanctum::actingAs($this->staff($this->tenant, ['*']));

        $enCurso = $this->cliente();
        $this->sinConfirmar($enCurso, ['outcome' => ReconnectionOutcome::PENDIENTE_EN_CURSO]);

        // Acciones masivas y la ficha no estampan el desenlace: también cuenta.
        $sinDesenlace = $this->cliente();
        $this->sinConfirmar($sinDesenlace, ['outcome' => null, 'status' => SuspensionActionLog::STATUS_PENDING]);

        $limpio = $this->cliente();
        $this->sinConfirmar($limpio, ['status' => SuspensionActionLog::STATUS_SUCCESS]);

        // Cortado después de aquella reconexión: lo que vale es el corte.
        $recortado = $this->cliente(['status' => false, 'service_status' => 'suspendido']);
        $this->sinConfirmar($recortado);
        $this->sinConfirmar($recortado, [
            'action' => SuspensionActionLog::ACTION_SUSPEND, 'status' => SuspensionActionLog::STATUS_SUCCESS,
        ]);

        $lista = collect($this->getJson('/api/customers')->assertOk()->json())->keyBy('user_id');

        $this->assertTrue($lista[$enCurso->id]['reconnection']['in_progress']);
        $this->assertTrue($lista[$sinDesenlace->id]['reconnection']['pending']);
        $this->assertNull($lista[$limpio->id]['reconnection']);
        $this->assertNull($lista[$recortado->id]['reconnection']);

        foreach ([[$enCurso, true], [$sinDesenlace, true], [$limpio, false], [$recortado, false]] as [$cliente, $pendiente]) {
            $ficha = $this->getJson("/api/customers/{$cliente->id}")->assertOk()->json('reconnection');
            $this->assertSame($pendiente, $ficha !== null);
        }

        $ficha = $this->getJson("/api/customers/{$enCurso->id}")->json('reconnection');
        $this->assertFalse($ficha['needs_manual']);

        // Mientras se reintenta sola no es una alerta.
        $this->getJson('/health')->assertJsonPath('checks.reconnections.needs_manual', 0);
    }

    #[Test]
    public function al_agotar_los_intentos_aparece_en_la_ficha_en_el_panel_y_en_health(): void
    {
        Sanctum::actingAs($this->staff($this->tenant, ['*']));

        // Cuarto y último intento, y el router sigue sin contestar.
        $this->routerTarda(200);
        $cliente = $this->cliente();
        $fila    = $this->sinConfirmar($cliente, [
            'attempts' => SuspensionActionLog::MAX_ATTEMPTS - 1,
            'outcome'  => ReconnectionOutcome::PENDIENTE_EN_CURSO,
        ]);
        $this->reconciliar();
        $this->assertTrue($fila->fresh()->isExhausted());

        // Ficha y listado.
        foreach ([
            $this->getJson("/api/customers/{$cliente->id}")->json('reconnection'),
            collect($this->getJson('/api/customers')->json())->firstWhere('user_id', $cliente->id)['reconnection'],
        ] as $aviso) {
            $this->assertSame(ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK, $aviso['outcome']);
            $this->assertTrue($aviso['needs_manual']);
            $this->assertFalse($aviso['in_progress']);
        }

        // Panel de failover.
        $this->getJson('/api/billing/suspension-logs/stats')
            ->assertOk()
            ->assertJsonPath('needs_manual', 1)
            ->assertJsonPath('reconnections_manual', 1);
        $this->getJson('/api/billing/suspension-logs')
            ->assertOk()
            ->assertJsonPath('data.0.id', $fila->id)
            ->assertJsonPath('data.0.action', SuspensionActionLog::ACTION_UNSUSPEND);

        // /health: alerta con el número, sin nombres ni direcciones.
        $salud = $this->getJson('/health');
        $salud->assertJsonPath('alerts', ['reconnections'])
            ->assertJsonPath('checks.reconnections.status', 'warn')
            ->assertJsonPath('checks.reconnections.needs_manual', 1);
        $this->assertNotContains('reconnections', $salud->json('failing'));
        $this->assertStringNotContainsString('10.0.0.', $salud->getContent());

        // Y cuando por fin se reconecta, se apaga todo.
        $this->pasaElMargen();
        $this->routerTarda(1);
        $this->postJson("/api/billing/customers/{$cliente->id}/retry-reconnection")
            ->assertOk()
            ->assertJsonPath('reconnected', true);

        $this->assertNull($this->getJson("/api/customers/{$cliente->id}")->json('reconnection'));
        $this->getJson('/health')->assertJsonPath('checks.reconnections.status', 'ok');
    }

    // ── Consulta del estado ──────────────────────────────────────────

    #[Test]
    public function el_estado_de_un_pago_ajeno_no_existe(): void
    {
        $this->routerTarda(60);
        $pago = $this->pagar($this->cortado())->json('id');

        Sanctum::actingAs($this->staff(Tenant::factory()->create(), ['*']));

        $this->getJson("/api/billing/payments/{$pago}/reconnection")->assertNotFound();
    }

    #[Test]
    public function consultar_el_estado_pide_permiso_de_caja_y_no_toca_nada(): void
    {
        $this->routerTarda(60);
        $pago = $this->pagar($this->cortado())->json('id');

        Sanctum::actingAs($this->staff($this->tenant, ['view_customers']));
        $this->getJson("/api/billing/payments/{$pago}/reconnection")->assertForbidden();

        Sanctum::actingAs($this->staff($this->tenant, ['view_billing', 'register_payments']));
        DB::enableQueryLog();
        $this->estado($pago)->assertJsonPath('can_retry', false);

        $escrituras = collect(DB::getQueryLog())->pluck('query')
            ->filter(fn ($sql) => preg_match('/^\s*(insert|update|delete)/i', $sql));
        $this->assertSame([], $escrituras->values()->all());
        $this->assertSame(1, $this->sessions);
    }
}

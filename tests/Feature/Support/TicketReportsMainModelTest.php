<?php

namespace Tests\Feature\Support;

use App\Constants\Permissions;
use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TicketMeasurements;
use App\Support\TicketWorkflow;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-129 · R2a — el tablero y la exportación de tickets sobre el flujo de
 * `main` (workflow de 22 estados, modo simple/formal, reapertura).
 *
 * Los tickets se mueven por los ENDPOINTS reales (`PATCH .../status`,
 * `POST .../close`, `POST .../reopen`) con el reloj fijado, para que los
 * timestamps y el historial sean los que deja la aplicación y no unos
 * inventados por la prueba.
 *
 * Lo que fija (ARQUITECTURA § 15.9):
 *  (a) las esperas CUENTAN en el tiempo medido; la exportación dice cuánto pesaron;
 *  (b) en el modo simple la solución se mide con el cierre; en el formal, con
 *      el restablecimiento;
 *  (c) la exportación de un ISP no trae filas de otro; sin ISP, 403;
 *  (d) sin `ticket_export`, 403;
 *  (e) un reabierto vivo no cuenta como cerrado; un duplicado no cuenta;
 *  (f) reabierto y vuelto a cerrar: cierre hasta el cierre vigente; solución
 *      hasta la PRIMERA (formal) o hasta el ÚLTIMO cierre (simple).
 */
class TicketReportsMainModelTest extends TestCase
{
    use RefreshDatabase;

    /**
     * Radicado de todos los tickets: día 10 del mes SIGUIENTE al reloj real, a
     * las 13:00 UTC. Tiene que ser futuro porque `TicketCatalogs::vigentes()`
     * exige `valid_from <= now()` y el catálogo se siembra con la hora real; y
     * del día 10 al 12 no se cruza de mes, así que «resueltos este mes» es
     * estable.
     */
    private Carbon $t0;

    private Tenant $tenant;
    private User $cliente;
    private User $supervisor;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        $this->t0 = Carbon::now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(9)->setTime(13, 0);

        // Se quema el id 1: `CheckPermission` deja pasar siempre a role_id == 1.
        Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

        $this->tenant = Tenant::factory()->create();
        $this->cliente = $this->clienteDe($this->tenant);
        $this->supervisor = $this->usuarioCon($this->tenant, [
            Permissions::TICKET_VIEW, Permissions::TICKET_TRANSITION, Permissions::TICKET_CLOSE,
            Permissions::TICKET_REOPEN, Permissions::TICKET_EXPORT,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── (a) Pausas ───────────────────────────────────────────────────────

    #[Test]
    public function la_espera_cuenta_en_el_tiempo_medido_y_la_exportacion_dice_cuanto_peso(): void
    {
        $ticket = $this->ticketEn(TicketWorkflow::RADICADO);

        $this->mover($ticket, TicketWorkflow::PENDIENTE_CLIENTE, 2);
        $this->mover($ticket, TicketWorkflow::EN_INTERVENCION, 12);
        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO, 14);

        $stats = $this->stats();

        // Calendario: 14 h, aunque 10 de ellas fueron esperando al cliente.
        $this->assertSame(1, $stats['resolution_time']['count']);
        $this->assertEquals(14.0, $stats['resolution_time']['median_hours']);
        $this->assertSame(0, $stats['resolution_time']['from_closure']);

        $fila = $this->filaDe($ticket);
        $this->assertSame('14,00', $fila['Horas hasta solución']);
        $this->assertSame('10,00', $fila['Horas en espera']);
        $this->assertSame('restablecimiento', $fila['Solución medida por']);
    }

    #[Test]
    public function una_espera_abierta_cuenta_hasta_ahora_y_el_grupo_filtra(): void
    {
        $enEspera = $this->ticketEn(TicketWorkflow::RADICADO);
        $this->mover($enEspera, TicketWorkflow::PENDIENTE_MATERIAL, 1);
        $this->ticketEn(TicketWorkflow::RADICADO);

        Carbon::setTestNow($this->t0->copy()->addHours(4));

        $this->assertSame('3,00', $this->filaDe($enEspera)['Horas en espera']);

        $stats = $this->stats('status_group=en_espera');
        $this->assertSame(1, $stats['total_tickets']);
        $this->assertSame('en_espera', $stats['filters']['status_group']);

        $this->actingAs($this->supervisor)
            ->getJson('/api/support/statistics?status_group=otro')
            ->assertStatus(422)->assertJsonValidationErrors('status_group');
    }

    // ── (b) Simple vs formal ─────────────────────────────────────────────

    #[Test]
    public function en_el_modo_simple_la_solucion_se_mide_con_el_cierre(): void
    {
        $this->tenant->forceFill(['ticket_workflow_mode' => TicketWorkflow::MODO_SIMPLE])->save();

        $cerrado = $this->ticketEn(TicketWorkflow::RADICADO, ['solution' => 'AC02']);
        $this->mover($cerrado, TicketWorkflow::EN_INTERVENCION, 1);
        $this->cerrar($cerrado, 6);

        // Dos códigos del formal que en el simple se llaman igual: «Abierto».
        $this->ticketEn(TicketWorkflow::RADICADO);
        $this->ticketEn(TicketWorkflow::EN_CLASIFICACION);

        $this->assertNull($cerrado->fresh()->resolved_at, 'El simple no pasa por servicio_restablecido.');

        $stats = $this->stats();

        $this->assertSame(TicketWorkflow::MODO_SIMPLE, $stats['workflow_mode']);
        $this->assertSame(1, $stats['resolution_time']['count']);
        $this->assertSame(1, $stats['resolution_time']['from_closure']);
        $this->assertEquals(6.0, $stats['resolution_time']['median_hours']);
        $this->assertEquals(6.0, $stats['closure_time']['median_hours']);
        $this->assertSame(1, $stats['resolved_this_month']);

        $porEstado = collect($stats['by_status'])->pluck('count', 'status')->all();
        $this->assertSame(['Abierto' => 2, 'Cerrado' => 1], $this->ordenado($porEstado));

        $fila = $this->filaDe($cerrado);
        $this->assertSame('Cerrado', $fila['Estado']);
        $this->assertSame('cierre', $fila['Solución medida por']);
        $this->assertSame('6,00', $fila['Horas hasta solución']);
    }

    #[Test]
    public function en_el_modo_formal_la_solucion_es_el_restablecimiento(): void
    {
        $ticket = $this->ticketEn(TicketWorkflow::EN_INTERVENCION, $this->diagnosticoCompleto());
        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO, 3);
        $this->cerrar($ticket, 8);

        $stats = $this->stats();

        $this->assertSame(TicketWorkflow::MODO_FORMAL, $stats['workflow_mode']);
        $this->assertEquals(3.0, $stats['resolution_time']['median_hours']);
        $this->assertSame(0, $stats['resolution_time']['from_closure']);
        $this->assertEquals(8.0, $stats['closure_time']['median_hours']);
        // Restablecido y YA cerrado: antes no contaba como «resuelto este mes».
        $this->assertSame(1, $stats['resolved_this_month']);
        // En el formal las etiquetas son las del catálogo, código por código.
        $this->assertSame(['Cerrado'], collect($stats['by_status'])->pluck('status')->all());
    }

    // ── (c) Aislamiento entre ISP ────────────────────────────────────────

    #[Test]
    public function el_csv_de_un_isp_no_trae_filas_de_otro(): void
    {
        $propio = $this->ticketEn(TicketWorkflow::RADICADO);

        $otro = Tenant::factory()->create();
        $ajeno = SupportTicket::create([
            'tenant_id' => $otro->id, 'user_id' => $this->clienteDe($otro)->id,
            'subject' => 'Ajeno', 'status' => TicketWorkflow::RADICADO, 'priority' => 'medium', 'category' => 'technical',
        ]);

        $csv = $this->actingAs($this->supervisor)->get('/api/support/export')->assertOk()->streamedContent();
        $ids = array_column(array_slice($this->filas($csv), 1), 0);

        $this->assertSame([(string) $propio->id], $ids);
        $this->assertNotContains((string) $ajeno->id, $ids);
        $this->assertStringNotContainsString('Ajeno', $csv);

        // Y el usuario del otro ISP tampoco ve el nuestro.
        $suyo = $this->usuarioCon($otro, [Permissions::TICKET_EXPORT]);
        $ids = array_column(array_slice($this->filas(
            $this->actingAs($suyo)->get('/api/support/export')->assertOk()->streamedContent()
        ), 1), 0);
        $this->assertSame([(string) $ajeno->id], $ids);
    }

    #[Test]
    public function sin_isp_no_hay_exportacion_y_el_tablero_solo_para_el_superadmin_de_plataforma(): void
    {
        $this->ticketEn(TicketWorkflow::RADICADO);
        $otro = Tenant::factory()->create();
        SupportTicket::create([
            'tenant_id' => $otro->id, 'user_id' => $this->clienteDe($otro)->id,
            'subject' => 'Ajeno', 'status' => TicketWorkflow::RADICADO, 'priority' => 'medium', 'category' => 'technical',
        ]);

        $sinIsp = $this->usuarioCon(null, [Permissions::TICKET_EXPORT]);

        $this->actingAs($sinIsp)->getJson('/api/support/statistics')
            ->assertForbidden()->assertJsonPath('error', 'tenant_required');
        $this->actingAs($sinIsp)->get('/api/support/export')->assertForbidden();

        // `users.is_superadmin` existe en producción, no en el esquema de
        // pruebas: se fija en la instancia, como en ApiKeyOperatorVisibilityTest.
        $plataforma = $this->usuarioCon(null, [Permissions::TICKET_EXPORT]);
        $plataforma->setAttribute('is_superadmin', true);

        // Conserva lo que hacía antes de KAN-129: el tablero de todos los ISP.
        $this->assertSame(2, $this->actingAs($plataforma)->getJson('/api/support/statistics')
            ->assertOk()->json('total_tickets'));
        // Pero un CSV con los clientes de todos los ISP, nunca.
        $this->actingAs($plataforma)->get('/api/support/export')->assertForbidden();
    }

    // ── (d) Permiso ──────────────────────────────────────────────────────

    #[Test]
    public function sin_ticket_export_el_tablero_y_la_exportacion_son_403(): void
    {
        $tecnico = $this->usuarioCon($this->tenant, [
            Permissions::TICKET_VIEW, Permissions::TICKET_TRANSITION, Permissions::TICKET_CLOSE,
        ]);

        $this->actingAs($tecnico)->getJson('/api/support/statistics')->assertForbidden();
        $this->actingAs($tecnico)->get('/api/support/export')->assertForbidden();
    }

    // ── (e) Reabierto vivo y duplicado ───────────────────────────────────

    #[Test]
    public function un_reabierto_vivo_no_cuenta_como_cerrado_y_un_duplicado_no_cuenta(): void
    {
        $reabierto = $this->ticketEn(TicketWorkflow::EN_INTERVENCION, $this->diagnosticoCompleto());
        $this->mover($reabierto, TicketWorkflow::SERVICIO_RESTABLECIDO, 2);
        $this->cerrar($reabierto, 4);
        $this->reabrir($reabierto, 10);

        $this->assertNotNull($reabierto->fresh()->closed_at, '§ 19.5: la reapertura no borra el cierre anterior.');

        $duplicado = $this->ticketEn(TicketWorkflow::RADICADO);
        // KAN-129 R2b: «duplicado» ya no se acepta sin decir de cuál.
        $this->enHora(1);
        $this->actingAs($this->supervisor)->patchJson("/api/support/{$duplicado->id}/status", [
            'status' => TicketWorkflow::DUPLICADO, 'duplicate_of_id' => $reabierto->id,
        ])->assertOk();

        $stats = $this->stats();

        $this->assertSame(0, $stats['closure_time']['count'], 'Vivo otra vez: su closed_at viejo no es un cierre.');
        $this->assertSame(1, $stats['resolution_time']['count'], 'El restablecimiento sí ocurrió.');
        $this->assertEquals(2.0, $stats['resolution_time']['median_hours']);

        $fila = $this->filaDe($reabierto);
        $this->assertSame('', $fila['Horas hasta cierre']);
        $this->assertSame('1', $fila['Reaperturas']);

        $fila = $this->filaDe($duplicado);
        $this->assertSame('', $fila['Horas hasta solución']);
        $this->assertSame('', $fila['Horas hasta cierre']);
    }

    // ── (f) Reabierto y vuelto a cerrar ──────────────────────────────────

    #[Test]
    public function formal_reabierto_y_recerrado_cierre_al_vigente_y_solucion_a_la_primera(): void
    {
        $ticket = $this->ticketEn(TicketWorkflow::EN_INTERVENCION, $this->diagnosticoCompleto());
        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO, 3);   // t1
        $this->cerrar($ticket, 5);
        $this->reabrir($ticket, 20);
        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO, 22);  // t2: no reescribe resolved_at
        $this->cerrar($ticket, 30);                                        // t3

        $stats = $this->stats();

        $this->assertEquals(3.0, $stats['resolution_time']['median_hours'], 'Primera solución (t1).');
        $this->assertSame(0, $stats['resolution_time']['from_closure']);
        $this->assertEquals(30.0, $stats['closure_time']['median_hours'], 'Cierre vigente (t3).');

        $fila = $this->filaDe($ticket);
        $this->assertSame('3,00', $fila['Horas hasta solución']);
        $this->assertSame('30,00', $fila['Horas hasta cierre']);
        $this->assertSame('1', $fila['Reaperturas']);
    }

    #[Test]
    public function simple_reabierto_y_recerrado_la_solucion_va_hasta_el_ultimo_cierre(): void
    {
        $this->tenant->forceFill(['ticket_workflow_mode' => TicketWorkflow::MODO_SIMPLE])->save();

        $ticket = $this->ticketEn(TicketWorkflow::RADICADO, ['solution' => 'AC02']);
        $this->cerrar($ticket, 2);
        $this->reabrir($ticket, 5);
        $this->cerrar($ticket, 9);

        $stats = $this->stats();

        // Asimetría ACEPTADA (ARQUITECTURA § 15.9): sin `resolved_at`, la
        // solución es el cierre, y `closed_at` se reescribe en cada cierre.
        $this->assertEquals(9.0, $stats['resolution_time']['median_hours']);
        $this->assertSame(1, $stats['resolution_time']['from_closure']);
        $this->assertEquals(9.0, $stats['closure_time']['median_hours']);
    }

    // ── Ayudas ───────────────────────────────────────────────────────────

    /** @param  array<int, string>  $permisos */
    private function usuarioCon(?Tenant $tenant, array $permisos): User
    {
        $rol = Role::create([
            'name' => 'Rol ' . uniqid(), 'code' => 'staff',
            'permissions' => $permisos, 'tenant_id' => $tenant?->id,
        ]);

        return User::factory()->create(['tenant_id' => $tenant?->id, 'role_id' => $rol->id]);
    }

    private function clienteDe(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        CustomerProfile::create(['user_id' => $user->id, 'name' => 'Ana', 'last_name' => 'Ruiz', 'status' => true]);

        return $user;
    }

    /** @return array<string, string> causa confirmada, acción y resultado (§ 15) */
    private function diagnosticoCompleto(): array
    {
        return ['confirmed_cause' => 'RF', 'solution' => 'AC02', 'result' => 'R01'];
    }

    /** Ticket radicado en t0 (UTC), por el modelo: el observer deja el alta. */
    private function ticketEn(string $estado, array $extra = []): SupportTicket
    {
        Carbon::setTestNow($this->t0->copy());

        return SupportTicket::create($extra + [
            'tenant_id' => $this->tenant->id, 'user_id' => $this->cliente->id,
            'subject' => 'Sin internet', 'status' => $estado, 'priority' => 'medium', 'category' => 'technical',
        ]);
    }

    private function enHora(int $horas): void
    {
        Carbon::setTestNow($this->t0->copy()->addHours($horas));
    }

    private function mover(SupportTicket $ticket, string $destino, int $horas): void
    {
        $this->enHora($horas);
        $this->actingAs($this->supervisor)
            ->patchJson("/api/support/{$ticket->id}/status", ['status' => $destino])
            ->assertOk();
    }

    private function cerrar(SupportTicket $ticket, int $horas): void
    {
        $this->enHora($horas);
        $this->actingAs($this->supervisor)->postJson("/api/support/{$ticket->id}/close", [
            // Regla 5 del § 15 (sólo la exige el formal; el simple la ignora).
            'final_test_waiver_reason' => TicketMeasurements::codigosDeRazon()[0],
            'final_test_waiver_note'   => 'El cliente no permitió la medición final.',
        ])->assertOk();
    }

    private function reabrir(SupportTicket $ticket, int $horas): void
    {
        $this->enHora($horas);
        $this->actingAs($this->supervisor)
            ->postJson("/api/support/{$ticket->id}/reopen", ['reason' => 'La falla volvió al día siguiente.'])
            ->assertOk();
    }

    /** @return array<string, mixed> */
    private function stats(string $query = ''): array
    {
        return $this->actingAs($this->supervisor)
            ->getJson('/api/support/statistics' . ($query ? "?{$query}" : ''))
            ->assertOk()->json();
    }

    /** @return array<string, string> la fila del CSV de ese ticket, por cabecera */
    private function filaDe(SupportTicket $ticket): array
    {
        $filas = $this->filas($this->actingAs($this->supervisor)->get('/api/support/export')->assertOk()->streamedContent());

        foreach (array_slice($filas, 1) as $fila) {
            if ($fila[0] === (string) $ticket->id) {
                return array_combine($filas[0], $fila);
            }
        }

        $this->fail("El ticket {$ticket->id} no está en la exportación.");
    }

    /** @param  array<string, int>  $mapa */
    private function ordenado(array $mapa): array
    {
        ksort($mapa);

        return $mapa;
    }

    /** @return array<int, array<int, string>> */
    private function filas(string $csv): array
    {
        $csv = preg_replace('/^\xEF\xBB\xBF/', '', $csv);
        $lineas = array_values(array_filter(preg_split('/\r\n|\n/', $csv), fn ($l) => $l !== ''));

        return array_map(fn ($l) => str_getcsv($l, ';', '"', ''), $lineas);
    }
}

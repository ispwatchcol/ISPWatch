<?php

namespace Tests\Feature\Support;

use App\Constants\Permissions;
use App\Mail\SendTicketNotification;
use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\Role;
use App\Models\Sectorial;
use App\Models\SupportTicket;
use App\Models\SupportTicketHistory;
use App\Models\Tenant;
use App\Models\User;
use App\Support\TicketMeasurements;
use App\Support\TicketWorkflow;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-129 R2b · Lo que hubo que resolver al montar los incidentes masivos y los
 * duplicados sobre el flujo simple/formal y las métricas de R2a.
 *
 * Lo que se fija:
 *  - (a) un ISP no ve ni vincula nada de otro, tampoco un superadministrador;
 *  - (b) el arrastre funciona en el modo SIMPLE, donde un ticket nunca pasa por
 *        «servicio restablecido», y el asociado se puede cerrar después;
 *  - (c) un asociado que resulta ser otra falla se suelta del incidente;
 *  - (d) duplicados y asociados no cuentan como resueltos ni mueven los tiempos;
 *  - (e) un ticket sin cliente no rompe los cobros ni los correos;
 *  - (f) los permisos son los que ya existían;
 *  - (g) la migración sólo anula los dos campos de afectación incoherentes.
 */
class TicketIncidentsR2bTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private User $operador;
    private User $cliente;
    private Sectorial $nodo;
    private Carbon $t0;

    protected function setUp(): void
    {
        parent::setUp();

        Mail::fake();

        // El día 10 del mes que viene, a las 13:00 UTC (8:00 en Bogotá): lejos
        // de los bordes de mes, para que «resueltos este mes» no dependa de
        // cuándo se corra la prueba.
        $this->t0 = Carbon::now('UTC')->addMonthNoOverflow()->startOfMonth()->addDays(9)->setTime(13, 0);

        // Se quema el id 1: `CheckPermission` deja pasar siempre a role_id == 1.
        Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

        $this->tenant = Tenant::factory()->create();
        $this->cliente = $this->clienteDe($this->tenant);
        $this->nodo = $this->elementoDe($this->tenant, 'Nodo Centro');
        $this->operador = $this->usuarioCon([
            Permissions::TICKET_VIEW, Permissions::TICKET_CREATE, Permissions::TICKET_EDIT,
            Permissions::TICKET_TRANSITION, Permissions::TICKET_CLOSE, Permissions::TICKET_CLOSE_OVERRIDE,
            Permissions::TICKET_REOPEN, Permissions::TICKET_EXPORT, Permissions::TICKET_NOTE, Permissions::TICKET_CHARGE,
        ]);
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    // ── (a) Aislamiento entre ISP ────────────────────────────────────────

    #[Test]
    public function no_se_vincula_a_un_ticket_de_otro_isp(): void
    {
        [$ajeno, $masivoAjeno] = $this->otroIsp();
        $ticket = $this->ticket();

        $this->actingAs($this->operador)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::DUPLICADO, 'duplicate_of_id' => $ajeno->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('duplicate_of_id');

        $this->actingAs($this->operador)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, 'parent_ticket_id' => $masivoAjeno->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_ticket_id');

        // Ni el vínculo, ni el estado, ni un evento: no se escribió nada.
        $ticket->refresh();
        $this->assertSame(TicketWorkflow::RADICADO, $ticket->status);
        $this->assertNull($ticket->duplicate_of_id);
        $this->assertNull($ticket->parent_ticket_id);
        $this->assertSame(0, $this->eventos($ticket, SupportTicketHistory::DUPLICATE_LINKED)
            + $this->eventos($ticket, SupportTicketHistory::INCIDENT_LINKED));
    }

    /**
     * Un superadministrador no tiene scope de tenant: lo que le impide mezclar
     * ISP no puede ser el scope.
     */
    #[Test]
    public function ni_siquiera_un_superadministrador_vincula_tickets_de_dos_isp(): void
    {
        [$ajeno, $masivoAjeno] = $this->otroIsp();
        $ticket = $this->ticket();
        $raiz = $this->superadministrador();

        $this->actingAs($raiz)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, 'parent_ticket_id' => $masivoAjeno->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_ticket_id');

        $this->actingAs($raiz)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::DUPLICADO, 'duplicate_of_id' => $ajeno->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('duplicate_of_id');

        $this->assertSame(TicketWorkflow::RADICADO, $ticket->fresh()->status);
    }

    #[Test]
    public function open_for_no_ensena_nada_de_otro_isp(): void
    {
        [$ajeno, $masivoAjeno, $otro] = $this->otroIsp();
        $propio = $this->masivo();

        $r = $this->actingAs($this->operador)->getJson('/api/support/open-for')->assertOk();
        $this->assertSame([$propio->id], array_column($r->json('active_incidents'), 'id'));

        // Pedir el cliente o el elemento del otro se rechaza, no devuelve vacío.
        $this->actingAs($this->operador)->getJson("/api/support/open-for?user_id={$ajeno->user_id}")
            ->assertUnprocessable();
        $this->actingAs($this->operador)->getJson("/api/support/open-for?sectorial_id={$masivoAjeno->sectorial_id}")
            ->assertUnprocessable();

        // El superadministrador, sin ISP, ve los del ISP por el que pregunta y
        // nada si no pregunta por ninguno.
        $raiz = $this->superadministrador();

        $this->actingAs($raiz)->getJson('/api/support/open-for')->assertOk()
            ->assertExactJson(['open_tickets' => [], 'active_incidents' => []]);
        $this->assertSame([$propio->id], array_column(
            $this->actingAs($raiz)->getJson("/api/support/open-for?exclude={$this->ticket()->id}")->assertOk()->json('active_incidents'),
            'id',
        ));
        $this->assertSame([$ajeno->id], array_column(
            $this->actingAs($raiz)->getJson("/api/support/open-for?user_id={$ajeno->user_id}")->assertOk()->json('open_tickets'),
            'id',
        ));
    }

    #[Test]
    public function links_no_ensena_nada_de_otro_isp(): void
    {
        [$ajeno, $masivoAjeno] = $this->otroIsp();
        $masivo = $this->masivo();

        $this->actingAs($this->operador)->getJson("/api/support/{$masivoAjeno->id}/links")->assertNotFound();

        // Aunque un dato torcido cruzara dos ISP, la respuesta no lo enseña.
        DB::table('support_ticket')->where('id', $ajeno->id)->update(['parent_ticket_id' => $masivo->id]);
        $ticket = $this->ticket();
        DB::table('support_ticket')->where('id', $ticket->id)->update(['parent_ticket_id' => $masivoAjeno->id]);

        $r = $this->actingAs($this->operador)->getJson("/api/support/{$masivo->id}/links")->assertOk();
        $this->assertSame([], $r->json('incident_children'));
        $this->assertSame(0, $r->json('impact.contacts'));

        $this->actingAs($this->operador)->getJson("/api/support/{$ticket->id}/links")->assertOk()
            ->assertJsonPath('parent', null);
    }

    #[Test]
    public function los_elementos_de_red_son_los_del_isp_y_sin_credenciales(): void
    {
        $this->otroIsp();
        $ap = Sectorial::create([
            'tenant_id' => $this->tenant->id, 'name' => 'AP Norte', 'element_type' => 'sectorial',
            'parent_id' => $this->nodo->id, 'ip' => '10.0.0.5', 'user_rb' => 'admin', 'pass_rb' => 'secreto',
        ]);

        $this->actingAs($this->operador)->getJson('/api/support/network-elements')->assertOk()
            ->assertExactJson(['data' => [
                ['id' => $ap->id, 'name' => 'AP Norte', 'element_type' => 'sectorial', 'parent_name' => 'Nodo Centro'],
                ['id' => $this->nodo->id, 'name' => 'Nodo Centro', 'element_type' => 'nodo', 'parent_name' => null],
            ]]);
    }

    // ── (b) Modo simple ──────────────────────────────────────────────────

    #[Test]
    public function el_modo_simple_tambien_ofrece_asociar_a_un_incidente(): void
    {
        $this->modoSimple();

        $destinos = collect($this->transiciones($this->ticket())['transitions'])->keyBy('code');

        $this->assertSame('parent_ticket_id', $destinos[TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO]['requires_link']);
        $this->assertSame('duplicate_of_id', $destinos[TicketWorkflow::DUPLICADO]['requires_link']);
        $this->assertNull($destinos[TicketWorkflow::EN_INTERVENCION]['requires_link']);

        // En un masivo, ninguno de los dos.
        $delMasivo = array_column($this->transiciones($this->masivo())['transitions'], 'code');
        $this->assertNotContains(TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, $delMasivo);
        $this->assertNotContains(TicketWorkflow::DUPLICADO, $delMasivo);
    }

    /**
     * En el simple el masivo va de «En proceso» a cerrarse, sin pasar por
     * «servicio restablecido»: si el arrastre mirara sólo ese estado, sus
     * asociados se quedarían colgados para siempre.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function formasDeTerminarEnElSimple(): array
    {
        return [
            'cerrándolo'            => ['close', []],
            'proponiendo el cierre' => ['propose-closure', ['reason' => 'El nodo volvió y se midió en sitio.']],
            'por excepción'         => ['close-exception', ['reason' => 'Se cierra sin acción registrada.', '_sin_solucion' => true]],
        ];
    }

    #[Test]
    #[DataProvider('formasDeTerminarEnElSimple')]
    public function en_el_simple_al_terminar_el_masivo_vuelven_sus_asociados_y_luego_se_cierran(string $accion, array $cuerpo): void
    {
        $this->modoSimple();

        $masivo = $this->masivo(TicketWorkflow::EN_INTERVENCION, empty($cuerpo['_sin_solucion']) ? ['solution' => 'AC02'] : []);
        unset($cuerpo['_sin_solucion']);
        $asociado = $this->asociar($this->ticket(['solution' => 'AC02']), $masivo);

        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/{$accion}", $cuerpo)
            ->assertOk()->assertJsonPath('restored_children', 1);

        // Vuelve con el incidente, pero NO se cierra solo.
        $asociado->refresh();
        $this->assertSame(TicketWorkflow::SERVICIO_RESTABLECIDO, $asociado->status);
        $this->assertNull($asociado->closed_at);
        $this->assertSame(1, $this->eventos($asociado, SupportTicketHistory::RESTORED_BY_INCIDENT));

        // «Servicio restablecido» es un estado por el que el simple nunca pasa.
        // Lo que la pantalla usa para pintar el botón tiene que ofrecer cerrar…
        $t = $this->transiciones($asociado);
        $this->assertSame('Resuelto', $t['status_label']);
        $this->assertSame('para_cerrar', $t['status_group']);
        $this->assertSame('close', $t['next_step']['kind']);
        $this->assertTrue($t['actions']['close']);
        $this->assertNull($t['close_blocked_by']);

        // …y cerrarlo, funcionar.
        $this->actingAs($this->operador)->postJson("/api/support/{$asociado->id}/close")->assertOk();
        $this->assertSame(TicketWorkflow::CERRADO, $asociado->fresh()->status);
    }

    /** El asociado también se puede sacar de «Resuelto» con una transición normal. */
    #[Test]
    public function en_el_simple_un_asociado_restablecido_puede_volver_a_trabajarse(): void
    {
        $this->modoSimple();

        $masivo = $this->masivo(TicketWorkflow::EN_INTERVENCION, ['solution' => 'AC02']);
        $asociado = $this->asociar($this->ticket(), $masivo);
        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/close")->assertOk();

        $this->mover($asociado, TicketWorkflow::EN_INTERVENCION);

        $asociado->refresh();
        $this->assertSame(TicketWorkflow::EN_INTERVENCION, $asociado->status);
        // Ya estaba restablecido: la caída SÍ fue su causa, así que no se suelta.
        $this->assertSame($masivo->id, (int) $asociado->parent_ticket_id);
    }

    #[Test]
    public function en_el_simple_los_minutos_cliente_llegan_hasta_el_cierre(): void
    {
        $this->modoSimple();
        Carbon::setTestNow($this->t0->copy());

        $masivo = $this->masivo(TicketWorkflow::EN_INTERVENCION, [
            'solution' => 'AC02', 'affected_services' => 50, 'affected_services_basis' => 'confirmado',
        ]);

        Carbon::setTestNow($this->t0->copy()->addHours(2));
        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/close")->assertOk();
        $this->assertNull($masivo->fresh()->resolved_at, 'El simple no estampa resolved_at.');

        // Mucho después la cifra sigue siendo la misma: ya no está en curso.
        Carbon::setTestNow($this->t0->copy()->addDays(5));
        $this->actingAs($this->operador)->getJson("/api/support/{$masivo->id}/links")->assertOk()
            ->assertJsonPath('impact.ongoing', false)
            ->assertJsonPath('impact.duration_minutes', 120)
            ->assertJsonPath('impact.customer_minutes', 6000);

        $incidentes = $this->stats()['incidents'];
        $this->assertSame(6000, $incidentes['customer_minutes']);
        $this->assertSame(0, $incidentes['ongoing']);

        $this->assertSame('6000', $this->filaDe($masivo)['Minutos-cliente']);
    }

    // ── (b bis) Modo formal ──────────────────────────────────────────────

    /** Un asociado que llegó tarde, con el incidente ya restablecido, también vuelve. */
    #[Test]
    public function en_el_formal_proponer_y_cerrar_el_masivo_tambien_arrastra(): void
    {
        $masivo = $this->masivo(TicketWorkflow::SERVICIO_RESTABLECIDO, [
            'confirmed_cause' => 'RF', 'solution' => 'AC02', 'result' => 'R01',
        ]);

        $primero = $this->asociar($this->ticket(), $masivo);
        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/propose-closure", [
            'reason' => 'El nodo volvió y se midió en sitio.',
        ] + $this->sinMedicion())->assertOk()->assertJsonPath('restored_children', 1);
        $this->assertSame(TicketWorkflow::SERVICIO_RESTABLECIDO, $primero->fresh()->status);

        $segundo = $this->asociar($this->ticket(), $masivo);
        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/close")
            ->assertOk()->assertJsonPath('restored_children', 1);
        $this->assertSame(TicketWorkflow::SERVICIO_RESTABLECIDO, $segundo->fresh()->status);

        // Y cerrado ya no admite más.
        $this->actingAs($this->operador)->patchJson("/api/support/{$this->ticket()->id}/status", [
            'status' => TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, 'parent_ticket_id' => $masivo->id,
        ])->assertUnprocessable()->assertJsonValidationErrors('parent_ticket_id');
    }

    // ── (c) Soltarse del incidente ───────────────────────────────────────

    #[Test]
    public function un_asociado_que_resulta_ser_otra_falla_se_suelta_del_incidente(): void
    {
        $masivo = $this->masivo(TicketWorkflow::EN_DIAGNOSTICO_REMOTO);
        $ticket = $this->asociar($this->ticket(), $masivo);

        $this->mover($ticket, TicketWorkflow::EN_INTERVENCION);

        $this->assertNull($ticket->fresh()->parent_ticket_id);
        $evento = SupportTicketHistory::where('support_ticket_id', $ticket->id)
            ->where('event_type', SupportTicketHistory::INCIDENT_UNLINKED)->sole();
        $this->assertSame((string) $masivo->id, $evento->old_value);

        // Y el incidente ya no lo arrastra.
        $this->actingAs($this->operador)->patchJson("/api/support/{$masivo->id}/status", [
            'status' => TicketWorkflow::SERVICIO_RESTABLECIDO,
        ])->assertOk()->assertJsonPath('restored_children', 0);
        $this->assertSame(TicketWorkflow::EN_INTERVENCION, $ticket->fresh()->status);
    }

    #[Test]
    public function en_el_simple_un_asociado_que_era_duplicado_cambia_de_vinculo(): void
    {
        $this->modoSimple();

        $original = $this->ticket();
        $ticket = $this->asociar($this->ticket(), $this->masivo());

        $this->actingAs($this->operador)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::DUPLICADO, 'duplicate_of_id' => $original->id,
        ])->assertOk();

        $ticket->refresh();
        $this->assertSame($original->id, (int) $ticket->duplicate_of_id);
        $this->assertNull($ticket->parent_ticket_id);
        $this->assertSame(1, $this->eventos($ticket, SupportTicketHistory::INCIDENT_UNLINKED));
        $this->assertSame(1, $this->eventos($ticket, SupportTicketHistory::DUPLICATE_LINKED));
    }

    #[Test]
    public function restablecer_a_mano_un_asociado_conserva_el_vinculo(): void
    {
        $masivo = $this->masivo();
        $ticket = $this->asociar($this->ticket(), $masivo);

        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO);

        $this->assertSame($masivo->id, (int) $ticket->fresh()->parent_ticket_id);
    }

    // ── (d) Métricas de R2a ──────────────────────────────────────────────

    #[Test]
    public function una_caida_con_asociados_cuenta_como_un_solo_trabajo_resuelto(): void
    {
        Carbon::setTestNow($this->t0->copy());
        $masivo = $this->masivo(TicketWorkflow::EN_INTERVENCION);
        $asociados = [];
        foreach (range(1, 3) as $i) {
            $asociados[] = $this->asociar($this->ticket(), $masivo);
        }

        Carbon::setTestNow($this->t0->copy()->addHours(4));
        $this->mover($masivo, TicketWorkflow::SERVICIO_RESTABLECIDO);

        // Dos días después se cierra uno de los asociados: tampoco cuenta.
        Carbon::setTestNow($this->t0->copy()->addDays(2));
        $this->cerrarPorExcepcion($asociados[0]);

        $stats = $this->stats();

        $this->assertSame(1, $stats['resolved_this_month'], 'El incidente, una vez.');
        $this->assertSame(1, $stats['resolution_time']['count']);
        $this->assertEquals(4.0, $stats['resolution_time']['median_hours']);
        $this->assertSame(0, $stats['closure_time']['count']);

        // Pero siguen estando: en el total, por estado y en los incidentes.
        $this->assertSame(4, $stats['total_tickets']);
        $this->assertSame(4, array_sum(array_column($stats['by_status'], 'count')));
        $this->assertSame(1, $stats['incidents']['mass_incidents']);
        $this->assertSame(3, $stats['incidents']['associated_tickets']);

        // En el CSV, lo mismo: la hora de los hechos sí, la duración no.
        $fila = $this->filaDe($asociados[0]);
        $this->assertNotSame('', $fila['Cerrado (America/Bogota)']);
        $this->assertSame('', $fila['Horas hasta solución']);
        $this->assertSame('', $fila['Solución medida por']);
        $this->assertSame('', $fila['Horas hasta cierre']);
        $this->assertSame('4,00', $this->filaDe($masivo)['Horas hasta solución']);
    }

    #[Test]
    public function un_duplicado_que_ya_se_habia_resuelto_no_cuenta_como_resuelto(): void
    {
        Carbon::setTestNow($this->t0->copy());
        $original = $this->ticket();
        $copia = $this->ticket(['resolved_at' => $this->t0->copy()->addHour()]);

        // Trae `resolved_at` de antes: mientras es un ticket normal, cuenta.
        Carbon::setTestNow($this->t0->copy()->addHours(3));
        $this->assertSame(1, $this->stats()['resolved_this_month']);

        $this->actingAs($this->operador)->patchJson("/api/support/{$copia->id}/status", [
            'status' => TicketWorkflow::DUPLICADO, 'duplicate_of_id' => $original->id,
        ])->assertOk();

        $stats = $this->stats();
        $this->assertSame(0, $stats['resolved_this_month']);
        $this->assertSame(0, $stats['resolution_time']['count']);
        $this->assertSame(2, $stats['total_tickets']);
        $this->assertSame(1, $stats['incidents']['duplicates']);
        $this->assertSame('', $this->filaDe($copia)['Horas hasta solución']);
    }

    #[Test]
    public function un_asociado_que_se_suelta_vuelve_a_contar(): void
    {
        Carbon::setTestNow($this->t0->copy());
        $ticket = $this->asociar($this->ticket(), $this->masivo());

        $this->mover($ticket, TicketWorkflow::EN_INTERVENCION);
        Carbon::setTestNow($this->t0->copy()->addHours(6));
        $this->mover($ticket, TicketWorkflow::SERVICIO_RESTABLECIDO);

        $stats = $this->stats();
        $this->assertSame(1, $stats['resolved_this_month']);
        $this->assertEquals(6.0, $stats['resolution_time']['median_hours']);
    }

    /** El vínculo viaja al CSV sin abrir la puerta a fórmulas (P-137). */
    #[Test]
    public function la_exportacion_del_masivo_neutraliza_las_formulas(): void
    {
        $masivo = $this->masivo(extra: ['subject' => '=HYPERLINK("http://malo")']);

        $this->assertStringStartsWith("'=", $this->filaDe($masivo)['Asunto']);
        $this->assertSame('Masivo', $this->filaDe($masivo)['Modalidad']);
    }

    // ── (e) Ticket sin cliente ───────────────────────────────────────────

    #[Test]
    public function un_masivo_no_se_le_cobra_a_nadie(): void
    {
        $masivo = $this->masivo();

        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/charge", [
            'items' => [['description' => 'Visita', 'quantity' => 1, 'unit_price' => 50000]],
        ])->assertUnprocessable()->assertJsonValidationErrors('user_id');

        $this->assertSame(0, Invoice::count());
    }

    #[Test]
    public function una_nota_en_un_masivo_avisa_al_tecnico_y_no_falla_por_no_tener_cliente(): void
    {
        $masivo = $this->masivo(extra: ['staff_id' => $this->operador->id]);

        $this->actingAs($this->operador)->postJson("/api/support/{$masivo->id}/message", [
            'message' => 'Se va a revisar la fuente del nodo.', 'is_internal' => false,
        ])->assertCreated();

        Mail::assertSent(SendTicketNotification::class, 1);
        $this->assertStringContainsString(
            'Caída del nodo',
            (new SendTicketNotification($masivo->fresh(['user', 'staff']), 'message'))->render(),
        );
    }

    #[Test]
    public function un_masivo_no_se_queda_sin_elemento_de_red(): void
    {
        $masivo = $this->masivo();

        $this->actingAs($this->operador)->putJson("/api/support/{$masivo->id}", ['sectorial_id' => null])
            ->assertUnprocessable()->assertJsonValidationErrors('sectorial_id');

        $this->assertSame($this->nodo->id, (int) $masivo->fresh()->sectorial_id);
    }

    // ── La cola ──────────────────────────────────────────────────────────

    #[Test]
    public function la_cola_marca_los_masivos_y_filtra_por_modalidad(): void
    {
        $masivo = $this->masivo();
        $asociado = $this->asociar($this->ticket(), $masivo);

        $todas = collect($this->actingAs($this->operador)->getJson('/api/support?tab=open')->assertOk()->json('data'))->keyBy('id');
        $this->assertSame('masivo', $todas[$masivo->id]['modality']);
        $this->assertSame(1, $todas[$masivo->id]['children_count']);
        $this->assertSame('Nodo Centro', $todas[$masivo->id]['sectorial']['name']);
        $this->assertNull($todas[$masivo->id]['user']);
        $this->assertSame('individual', $todas[$asociado->id]['modality']);
        $this->assertSame($masivo->id, $todas[$asociado->id]['parent_ticket_id']);

        $soloMasivos = $this->actingAs($this->operador)->getJson('/api/support?tab=open&modality=masivo')->assertOk();
        $this->assertSame([$masivo->id], array_column($soloMasivos->json('data'), 'id'));
        $this->assertSame(1, $soloMasivos->json('counts.open'));

        // Un valor que no existe se ignora.
        $this->assertSame(2, $this->actingAs($this->operador)->getJson('/api/support?tab=open&modality=otro')->json('total'));
    }

    // ── (f) Permisos: ninguno nuevo ──────────────────────────────────────

    #[Test]
    public function sin_ticket_view_no_se_lee_ningun_vinculo(): void
    {
        $masivo = $this->masivo();
        $nadie = $this->usuarioCon([Permissions::TICKET_CREATE, Permissions::TICKET_TRANSITION]);

        foreach (['open-for', 'network-elements', "{$masivo->id}/links"] as $ruta) {
            $this->actingAs($nadie)->getJson("/api/support/{$ruta}")->assertForbidden();
        }
    }

    #[Test]
    public function con_solo_ticket_view_se_leen_los_vinculos_pero_no_se_escribe_nada(): void
    {
        $masivo = $this->masivo();
        $ticket = $this->ticket();
        $lector = $this->usuarioCon([Permissions::TICKET_VIEW]);

        foreach (['open-for', 'network-elements', "{$masivo->id}/links"] as $ruta) {
            $this->actingAs($lector)->getJson("/api/support/{$ruta}")->assertOk();
        }

        $this->actingAs($lector)->postJson('/api/support', [
            'subject' => 'Caída', 'modality' => 'masivo', 'sectorial_id' => $this->nodo->id,
        ])->assertForbidden();
        $this->actingAs($lector)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, 'parent_ticket_id' => $masivo->id,
        ])->assertForbidden();
    }

    // ── (g) La migración ─────────────────────────────────────────────────

    #[Test]
    public function la_migracion_solo_anula_los_dos_campos_incoherentes_y_lo_registra(): void
    {
        $bueno      = $this->masivo(extra: ['affected_services' => 120, 'affected_services_basis' => 'estimado']);
        $sinNada    = $this->masivo();
        $sinBase    = $this->masivo();
        $sinCifra   = $this->masivo();
        $individual = $this->ticket();

        // Así podían quedar: el CHECK viejo los dejaba pasar (los dos primeros)
        // o no miraba la modalidad (el tercero).
        $this->sinElCheck();
        $this->torcer($sinBase, ['affected_services' => 40]);
        $this->torcer($sinCifra, ['affected_services_basis' => 'confirmado']);
        $this->torcer($individual, ['affected_services' => 7, 'affected_services_basis' => 'estimado']);

        $antes = DB::table('support_ticket')->orderBy('id')->get()->keyBy('id')->map(fn ($f) => (array) $f);

        Log::spy();
        $this->migracion()->up();

        Log::shouldHaveReceived('info')->once()->withArgs(
            fn ($mensaje, $contexto) => str_contains($mensaje, '3 fila(s)') && $contexto['filas'] === 3,
        );

        $despues = DB::table('support_ticket')->orderBy('id')->get()->keyBy('id')->map(fn ($f) => (array) $f);

        // Ni un ticket más ni uno menos, y ninguna otra columna tocada: tampoco
        // `updated_at`.
        $this->assertSame($antes->keys()->all(), $despues->keys()->all());
        $anulados = ['affected_services' => null, 'affected_services_basis' => null];
        foreach ([$sinBase, $sinCifra, $individual] as $t) {
            $this->assertEquals(array_merge($antes[$t->id], $anulados), $despues[$t->id]);
        }
        foreach ([$bueno, $sinNada] as $t) {
            $this->assertEquals($antes[$t->id], $despues[$t->id]);
        }

        // Repetirla no hace nada más: el despliegue puede reintentarse.
        $this->migracion()->up();
        $this->assertEquals($despues->all(), DB::table('support_ticket')->orderBy('id')->get()
            ->keyBy('id')->map(fn ($f) => (array) $f)->all());
    }

    /**
     * Sólo PostgreSQL: SQLite no admite añadir un CHECK con ALTER.
     *
     * @return array<string, array{0: string, 1: array<string, mixed>}>
     */
    public static function afectacionesImposibles(): array
    {
        return [
            'cifra sin decir si es estimada' => ['masivo', ['affected_services' => 40]],
            'naturaleza sin cifra'           => ['masivo', ['affected_services_basis' => 'estimado']],
            'naturaleza inventada'           => ['masivo', ['affected_services' => 40, 'affected_services_basis' => 'a ojo']],
            'en un ticket individual'        => ['individual', ['affected_services' => 40, 'affected_services_basis' => 'estimado']],
        ];
    }

    #[Test]
    #[DataProvider('afectacionesImposibles')]
    public function postgresql_rechaza_una_afectacion_incoherente(string $modalidad, array $valores): void
    {
        if (DB::getDriverName() !== 'pgsql') {
            $this->markTestSkipped('El CHECK sólo existe en PostgreSQL.');
        }

        $ticket = $modalidad === 'masivo' ? $this->masivo() : $this->ticket();

        $this->expectException(QueryException::class);
        $this->expectExceptionMessage('support_ticket_affected_services_check');

        $this->torcer($ticket, $valores);
    }

    // ── Ayudas ───────────────────────────────────────────────────────────

    /**
     * Superadministrador de plataforma: sin ISP y con el rol de id 1, que es el
     * que `CheckPermission` deja pasar.
     *
     * El id se pone a mano: en PostgreSQL la secuencia no vuelve a 1 entre
     * pruebas, así que el rol que crea `setUp()` sólo es el 1 en SQLite. Y no
     * choca con ella: `setUp()` ya la hizo avanzar.
     */
    private function superadministrador(): User
    {
        if (! Role::withoutGlobalScopes()->whereKey(1)->exists()) {
            (new Role)->forceFill([
                'id' => 1, 'name' => 'Administrador', 'code' => 'administrador', 'permissions' => ['*'], 'tenant_id' => null,
            ])->save();
        }

        return User::factory()->create(['tenant_id' => null, 'role_id' => 1]);
    }

    /** @param  array<int, string>  $permisos */
    private function usuarioCon(array $permisos): User
    {
        $rol = Role::create([
            'name' => 'Rol ' . uniqid(), 'code' => 'mesa_de_ayuda',
            'permissions' => $permisos, 'tenant_id' => $this->tenant->id,
        ]);

        return User::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $rol->id]);
    }

    private function clienteDe(Tenant $tenant): User
    {
        $user = User::factory()->create(['tenant_id' => $tenant->id]);
        CustomerProfile::create(['user_id' => $user->id, 'name' => 'Ana', 'last_name' => 'Ruiz', 'status' => true]);

        return $user;
    }

    private function elementoDe(Tenant $tenant, string $nombre): Sectorial
    {
        return Sectorial::create(['tenant_id' => $tenant->id, 'name' => $nombre, 'element_type' => 'nodo']);
    }

    /** @return array{0: SupportTicket, 1: SupportTicket, 2: Tenant} un ticket y un masivo de OTRO operador */
    private function otroIsp(): array
    {
        $otro = Tenant::factory()->create();
        $comun = ['tenant_id' => $otro->id, 'status' => TicketWorkflow::RADICADO, 'priority' => 'medium', 'category' => 'technical'];

        return [
            SupportTicket::create($comun + ['user_id' => $this->clienteDe($otro)->id, 'subject' => 'Ajeno']),
            SupportTicket::create($comun + [
                'user_id' => null, 'modality' => SupportTicket::MODALITY_MASIVO,
                'sectorial_id' => $this->elementoDe($otro, 'Nodo ajeno')->id, 'subject' => 'Caída ajena',
            ]),
            $otro,
        ];
    }

    /** @param  array<string, mixed>  $extra */
    private function ticket(array $extra = []): SupportTicket
    {
        return SupportTicket::create(['tenant_id' => $this->tenant->id] + $extra + [
            'user_id' => $this->cliente->id, 'subject' => 'Sin internet',
            'status' => TicketWorkflow::RADICADO, 'priority' => 'medium', 'category' => 'technical',
        ]);
    }

    /** @param  array<string, mixed>  $extra */
    private function masivo(string $estado = TicketWorkflow::RADICADO, array $extra = []): SupportTicket
    {
        return $this->ticket($extra + [
            'user_id' => null, 'modality' => SupportTicket::MODALITY_MASIVO,
            'sectorial_id' => $this->nodo->id, 'subject' => 'Caída del nodo', 'status' => $estado,
        ]);
    }

    private function asociar(SupportTicket $ticket, SupportTicket $masivo): SupportTicket
    {
        $this->actingAs($this->operador)->patchJson("/api/support/{$ticket->id}/status", [
            'status' => TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO, 'parent_ticket_id' => $masivo->id,
        ])->assertOk();

        return $ticket->fresh();
    }

    private function mover(SupportTicket $ticket, string $destino): void
    {
        $this->actingAs($this->operador)
            ->patchJson("/api/support/{$ticket->id}/status", ['status' => $destino])->assertOk();
    }

    private function cerrarPorExcepcion(SupportTicket $ticket): void
    {
        $this->actingAs($this->operador)->postJson("/api/support/{$ticket->id}/close-exception", [
            'reason' => 'El cliente confirmó que tiene servicio.',
        ])->assertOk();
    }

    /** @return array<string, string> regla 5 del § 15, que sólo exige el formal */
    private function sinMedicion(): array
    {
        return [
            'final_test_waiver_reason' => TicketMeasurements::codigosDeRazon()[0],
            'final_test_waiver_note'   => 'No hubo forma de medir en el nodo.',
        ];
    }

    private function modoSimple(): void
    {
        $this->tenant->forceFill(['ticket_workflow_mode' => TicketWorkflow::MODO_SIMPLE])->save();
    }

    /** @return array<string, mixed> */
    private function transiciones(SupportTicket $ticket): array
    {
        return $this->actingAs($this->operador)->getJson("/api/support/{$ticket->id}/transitions")->assertOk()->json();
    }

    private function eventos(SupportTicket $ticket, string $tipo): int
    {
        return SupportTicketHistory::where('support_ticket_id', $ticket->id)->where('event_type', $tipo)->count();
    }

    /** @return array<string, mixed> */
    private function stats(): array
    {
        return $this->actingAs($this->operador)->getJson('/api/support/statistics')->assertOk()->json();
    }

    /** @return array<string, string> la fila del CSV de ese ticket, por cabecera */
    private function filaDe(SupportTicket $ticket): array
    {
        $csv = $this->actingAs($this->operador)->get('/api/support/export')->assertOk()->streamedContent();
        $lineas = array_values(array_filter(preg_split('/\r\n|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $csv)), fn ($l) => $l !== ''));
        $filas = array_map(fn ($l) => str_getcsv($l, ';', '"', ''), $lineas);

        foreach (array_slice($filas, 1) as $fila) {
            if ($fila[0] === (string) $ticket->id) {
                return array_combine($filas[0], $fila);
            }
        }

        $this->fail("El ticket {$ticket->id} no está en la exportación.");
    }

    private function migracion(): object
    {
        return require database_path('migrations/2026_12_10_000001_tighten_affected_services_check_on_support_ticket.php');
    }

    private function sinElCheck(): void
    {
        if (DB::getDriverName() === 'pgsql') {
            DB::statement('ALTER TABLE support_ticket DROP CONSTRAINT IF EXISTS support_ticket_affected_services_check');
        }
    }

    /** @param  array<string, mixed>  $valores */
    private function torcer(SupportTicket $ticket, array $valores): void
    {
        DB::table('support_ticket')->where('id', $ticket->id)->update($valores);
    }
}

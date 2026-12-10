<?php

namespace App\Http\Controllers;

use App\Models\Router;
use App\Models\Sectorial;
use App\Models\SupportTicket;
use App\Models\SupportTicketHistory;
use App\Services\TicketIncidentService;
use App\Support\TicketCatalogs;
use App\Support\TicketMetrics;
use App\Support\TicketReportFilters;
use App\Support\TicketWorkflow;
use App\Traits\ExportsCsv;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Tablero y exportación de tickets — PR #7 del seguimiento de CNO, portado a
 * `main` en KAN-129 (desde 704cb65) y remapeado al flujo de tickets de `main`.
 *
 *   · F1-19 · mediana, P90 y P95 además del promedio (§ 17).
 *   · F1-18 · exportación completa, filtrable por infraestructura (§ 19.10).
 *   · F1-20 · cortes de día y mes, y fechas del archivo, en America/Bogota.
 *
 * Las dos rutas exigen `ticket_export`, la capacidad que el § 18 le da al
 * Auditor / gerencia («consulta, exportación, tableros»), y comparten los
 * filtros de `TicketReportFilters` para que lo que se ve y lo que se descarga
 * salgan del mismo conjunto.
 *
 * QUÉ SE MIDE (ARQUITECTURA § 15.9). Horas de CALENDARIO desde el radicado; las
 * esperas (`pendiente_*`, `no_fue_posible_contactar`) cuentan.
 *
 *   · Solución: hasta `resolved_at` (lo estampa `servicio_restablecido`, una
 *     sola vez: la PRIMERA solución) o, si no lo hay, hasta el `closed_at` de
 *     un ticket que hoy está cerrado. Sin esa caída el modo simple —que cierra
 *     desde «En proceso» sin pasar por restablecido— no tendría tiempos.
 *   · Cierre: hasta `closed_at`, sólo de tickets HOY cerrados. La reapertura no
 *     borra `closed_at` (§ 19.5), así que un reabierto vivo tiene uno viejo.
 *
 * Este controlador sólo LEE: no mueve estados ni escribe historial.
 *
 * Los tickets ARCHIVADOS no entran en ninguna de las dos: `SupportTicket` usa
 * SoftDeletes y archivar es, para el negocio, sacarlo de la operación.
 */
class SupportReportController extends Controller
{
    use ExportsCsv;

    /** Estados en los que un ticket está HOY cerrado (no `duplicado`). */
    private const CERRADOS = TicketMetrics::CERRADOS;

    public function __construct(
        private readonly TicketCatalogs $catalogs,
        private readonly TicketIncidentService $incidentes,
    ) {
    }

    /**
     * Tablero. Conserva TODAS las claves que devolvía antes (la pantalla y las
     * pruebas las leen) y añade `resolution_time`, `closure_time`,
     * `workflow_mode`, `timezone`, `filters` y `filter_options`.
     */
    public function statistics(Request $request)
    {
        $usuario = $request->user();
        $tenantId = $usuario?->tenant_id;

        // Sin ISP sólo pasa el superadministrador de PLATAFORMA (marca
        // `users.is_superadmin`), que ya veía este tablero sobre todos los ISP.
        // Cualquier otro usuario sin tenant recibe 403, no los datos de todos.
        if (! $tenantId && $usuario?->getAttribute('is_superadmin') !== true) {
            return $this->sinIsp();
        }

        $filtros = TicketReportFilters::validar($request);
        $modo = TicketWorkflow::modoDelTenant($tenantId);

        $baseQuery = $this->consultaBase($tenantId, $filtros);

        // Se cuenta por EQUIVALENCIA, no por el código exacto. Con los estados
        // de la Solicitud Maestra, «abiertos» ya no son sólo los `open`: son
        // también `radicado` y `en_clasificacion`, que es a lo que equivalen.
        $idsDe = fn (string $legacy) => $this->catalogs->idsEquivalentesA($legacy);

        $totalTickets = (clone $baseQuery)->count();
        $openTickets = (clone $baseQuery)->whereIn('status_id', $idsDe(SupportTicket::STATUS_OPEN))->count();
        $inProgressTickets = (clone $baseQuery)->whereIn('status_id', $idsDe(SupportTicket::STATUS_IN_PROGRESS))->count();

        // «Resueltos este mes»: tickets cuya SOLUCIÓN cae en el mes de Bogotá
        // (F1-20), estén hoy donde estén. Antes exigía además estar en un
        // estado «resuelto», lo que dejaba fuera lo ya cerrado y, en el modo
        // simple, prácticamente todo.
        $ahora = Carbon::now(TicketMetrics::ZONA);
        $inicioDelMes = $ahora->copy()->startOfMonth()->utc();
        $cerrados = $this->idsCerrados();
        $resolvedThisMonth = $this->conTiempoPropio(clone $baseQuery)
            ->where(fn ($q) => $q->where('resolved_at', '>=', $inicioDelMes)
                ->orWhere(fn ($q) => $q->whereNull('resolved_at')
                    ->whereIn('status_id', $cerrados)
                    ->where('closed_at', '>=', $inicioDelMes)))
            ->count();

        [$resolucion, $cierre] = $this->distribucionesDeTiempo($baseQuery);

        // Se conserva el número que la pantalla mostraba antes —días, un
        // decimal— pero sale de la MISMA distribución que los percentiles.
        $avgResolutionTime = $resolucion['avg_hours'] === null ? 0 : round($resolucion['avg_hours'] / 24, 1);

        $distribucion = fn (string $columna, string $tabla, string $clave) =>
            (clone $baseQuery)->select($columna, DB::raw('count(*) as count'))
                ->whereNotNull($columna)
                ->groupBy($columna)
                ->get()
                ->map(fn ($item) => [
                    $clave  => $this->catalogs->label($tabla, (int) $item->{$columna}),
                    'code'  => $this->catalogs->code($tabla, (int) $item->{$columna}),
                    'count' => (int) $item->count,
                ]);

        // Tendencia mensual (últimos 6 meses), con los meses de Bogotá.
        $monthlyTrend = [];
        for ($i = 5; $i >= 0; $i--) {
            $mes = $ahora->copy()->startOfMonth()->subMonthsNoOverflow($i);

            $monthlyTrend[] = [
                'month' => $mes->locale('es')->translatedFormat('M'),
                'count' => (clone $baseQuery)
                    ->whereBetween('created_at', [$mes->copy()->utc(), $mes->copy()->endOfMonth()->utc()])
                    ->count(),
            ];
        }

        // KAN-129 R2b · § 17: «incidentes reales, contactos asociados» y
        // «reincidencia a 7, 30 y 90 días».
        $incidentes = [
            'mass_incidents'     => (clone $baseQuery)->where('modality', SupportTicket::MODALITY_MASIVO)->count(),
            'associated_tickets' => (clone $baseQuery)->whereNotNull('parent_ticket_id')->count(),
            'duplicates'         => (clone $baseQuery)
                ->whereIn('status_id', $this->catalogs->ids(TicketCatalogs::STATUS, [TicketWorkflow::DUPLICADO]))
                ->count(),
        ];
        // F1-16 · § 17: «servicios afectados y minutos-cliente».
        $incidentes += $this->incidentes->totalesDeAfectacion($baseQuery);

        $recentTickets = (clone $baseQuery)->with(['user', 'staff'])
            ->orderBy('created_at', 'desc')
            ->limit(10)
            ->get();

        return response()->json([
            'total_tickets'       => $totalTickets,
            'open_tickets'        => $openTickets,
            'in_progress_tickets' => $inProgressTickets,
            'resolved_this_month' => $resolvedThisMonth,
            'avg_resolution_time' => $avgResolutionTime,
            'resolution_time'     => $resolucion,
            'closure_time'        => $cierre,
            'incidents'           => $incidentes,
            'recurrence'          => $this->incidentes->tasaDeReincidencia($baseQuery),
            'by_priority'         => $distribucion('priority_id', TicketCatalogs::PRIORITY, 'priority'),
            'by_status'           => $this->porEstadoSegunModo(
                $distribucion('status_id', TicketCatalogs::STATUS, 'status'),
                $modo,
            ),
            'by_category'         => $distribucion('category_id', TicketCatalogs::CATEGORY, 'category'),
            'monthly_trend'       => $monthlyTrend,
            'recent_tickets'      => $recentTickets,
            'workflow_mode'       => $modo,
            'timezone'            => TicketMetrics::ZONA,
            'filters'             => array_filter($filtros, fn ($v) => $v !== null && $v !== ''),
            'filter_options'      => $this->opcionesDeFiltro($tenantId),
        ]);
    }

    /**
     * Exportación CSV de TODOS los tickets del filtro, no de una página.
     *
     * Va por STREAMING (`ExportsCsv::streamCsv`, `lazy(500)`): no hay tope de
     * filas y la memoria no crece con el ISP. Sin contraseñas ni tokens; el
     * texto libre se neutraliza contra inyección de fórmulas (`csvText`).
     *
     * El código va aparte de la etiqueta porque la etiqueta es editable (R1) y
     * el código no: quien cruce el archivo con otro sistema necesita el que no
     * cambia.
     */
    public function export(Request $request)
    {
        // Un archivo con los tickets de TODOS los ISP no se genera nunca: la
        // exportación exige un ISP en la sesión, también al superadministrador.
        $tenantId = $request->user()?->tenant_id;
        if (! $tenantId) {
            return $this->sinIsp();
        }

        $filtros = TicketReportFilters::validar($request);
        $modo = TicketWorkflow::modoDelTenant($tenantId);

        $query = $this->consultaBase($tenantId, $filtros)
            ->with([
                'user.customerProfile.router', 'staff', 'sectorial',
                // Alta, cambios de estado y reaperturas, en orden: de ahí salen
                // las horas en espera y las reaperturas. Se cargan por lote.
                'historyEvents' => fn ($q) => $q
                    ->whereIn('event_type', [
                        SupportTicketHistory::CREATED,
                        SupportTicketHistory::STATUS,
                        SupportTicketHistory::REOPENED,
                    ])
                    ->orderBy('created_at')->orderBy('id'),
            ])
            ->withCount(['interventions', 'incidentChildren'])
            ->orderBy('created_at', 'desc')
            ->orderBy('id', 'desc');

        $diagnostico = [
            'symptom'         => 'Síntoma',
            'suspected_cause' => 'Causa sospechada',
            'confirmed_cause' => 'Causa confirmada',
            'solution'        => 'Acción',
            'result'          => 'Resultado',
        ];

        $zona = TicketMetrics::ZONA;
        $columnas = [
            'Ticket', "Creado ({$zona})", 'Estado', 'Código estado', 'Prioridad', 'Categoría',
            'Asunto', 'Descripción', 'Cliente', 'Cédula', 'Router', 'Sectorial', 'Técnico',
        ];
        foreach ($diagnostico as $nombre) {
            $columnas[] = $nombre;
            $columnas[] = "Código {$nombre}";
        }
        array_push(
            $columnas,
            "Resuelto ({$zona})", "Cerrado ({$zona})",
            'Horas hasta solución', 'Solución medida por', 'Horas hasta cierre',
            'Horas en espera', 'Reaperturas',
            'Intervenciones', 'Sin cobro', 'Motivo sin cobro',
            // KAN-129 R2b · el vínculo con otro ticket, por número.
            'Modalidad', 'Incidente padre', 'Duplicado de',
            // F1-16 · sólo en el masivo. Minutos-cliente, sólo si ya se restableció.
            'Servicios afectados', 'Cifra de afectados', 'Contactos asociados', 'Minutos-cliente',
        );

        $nombreArchivo = 'tickets-' . Carbon::now($zona)->format('Y-m-d') . '.csv';

        return $this->streamCsv($nombreArchivo, $columnas, $query, function (SupportTicket $t) use ($diagnostico, $zona, $modo) {
            $perfil = $t->user?->customerProfile;
            $cliente = $perfil
                ? trim(($perfil->name ?? '') . ' ' . ($perfil->last_name ?? ''))
                : trim(($t->user?->user_name ?? '') . ' ' . ($t->user?->user_lastname ?? ''));
            $tecnico = $t->staff ? trim(($t->staff->user_name ?? '') . ' ' . ($t->staff->user_lastname ?? '')) : '';

            $estadoVisible = (TicketWorkflow::esSimple($modo) ? TicketWorkflow::etiquetaSimple($t->status) : null)
                ?? $t->status_label;

            $fila = [
                $t->id,
                $this->csvDateTime($t->created_at, $zona),
                $this->csvText($estadoVisible),
                $t->status,
                $this->csvText($t->priority_label),
                $this->csvText($t->category_label),
                $this->csvText($t->subject),
                $this->csvText($t->description),
                $this->csvText($cliente),
                $this->csvText($perfil?->cedula),
                $this->csvText($perfil?->router?->name),
                $this->csvText($t->sectorial?->name),
                $this->csvText($tecnico),
            ];

            $diag = $t->diagnosis;
            foreach (array_keys($diagnostico) as $campo) {
                $fila[] = $this->csvText($diag[$campo]['label'] ?? '');
                $fila[] = $diag[$campo]['code'] ?? '';
            }

            $cerradoHoy = in_array($t->status, self::CERRADOS, true);
            // Un duplicado o un asociado a un incidente no tiene tiempo propio:
            // sus horas van en blanco, igual que no entran en el tablero. Así
            // el P90 que el cliente recalcule en Excel da lo mismo.
            $cuentaTiempo = $t->status !== TicketWorkflow::DUPLICADO && $t->parent_ticket_id === null;
            [$solucion, $medidaPor] = $cuentaTiempo
                ? TicketMetrics::momentoDeSolucion($t->resolved_at, $t->closed_at, $cerradoHoy)
                : [null, null];

            $eventos = $t->historyEvents;
            $minutosEspera = TicketMetrics::minutosEnEspera(
                $t->created_at,
                $this->estadoInicial($eventos),
                $eventos->where('event_type', SupportTicketHistory::STATUS)
                    ->map(fn ($e) => [$e->created_at, $e->new_value])->values()->all(),
                $cerradoHoy && $t->closed_at ? $t->closed_at : Carbon::now(),
            );

            array_push(
                $fila,
                $this->csvDateTime($t->resolved_at, $zona),
                $this->csvDateTime($t->closed_at, $zona),
                $this->horasEntre($t->created_at, $solucion),
                $medidaPor === null ? '' : ($medidaPor === 'closure' ? 'cierre' : 'restablecimiento'),
                $cerradoHoy && $cuentaTiempo ? $this->horasEntre($t->created_at, $t->closed_at) : '',
                number_format($minutosEspera / 60, 2, ',', ''),
                $eventos->where('event_type', SupportTicketHistory::REOPENED)->count(),
                $t->interventions_count,
                $t->no_charge ? 'Sí' : 'No',
                $this->csvText($t->no_charge_reason),
                $t->esMasivo() ? 'Masivo' : 'Individual',
                $t->parent_ticket_id ?? '',
                $t->duplicate_of_id ?? '',
            );

            $afectacion = $this->incidentes->afectacion($t);
            array_push(
                $fila,
                $afectacion['affected_services'] ?? '',
                $afectacion['basis'] ?? '',
                $afectacion['contacts'] ?? '',
                ($afectacion && ! $afectacion['ongoing']) ? ($afectacion['customer_minutes'] ?? '') : '',
            );

            return $fila;
        });
    }

    // ── Internos ─────────────────────────────────────────────────────────

    private function sinIsp()
    {
        return response()->json([
            'message' => 'Tu usuario no pertenece a ningún ISP: el tablero y la exportación de tickets '
                . 'son siempre de un ISP.',
            'error'   => 'tenant_required',
        ], 403);
    }

    /** @param  array<string, mixed>  $filtros */
    private function consultaBase(?int $tenantId, array $filtros): Builder
    {
        // El scope global ya acota al tenant; el `where` explícito se conserva
        // como en el resto del módulo (OWASP A01): un reporte es justo el
        // sitio donde una fuga entre ISPs sería masiva.
        $query = SupportTicket::query();
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return TicketReportFilters::aplicar($query, $filtros, $this->catalogs);
    }

    /** @return array<int, int> ids de `cerrado` y `closed` */
    private function idsCerrados(): array
    {
        return array_values(array_filter(array_map(
            fn (string $code) => $this->catalogs->id(TicketCatalogs::STATUS, $code),
            self::CERRADOS,
        )));
    }

    /**
     * Sólo los tickets con un tiempo de atención PROPIO (KAN-129 R2b).
     *
     *   · Un DUPLICADO es el mismo reporte dos veces: no es un trabajo
     *     resuelto, aunque traiga un `resolved_at` de antes de marcarlo.
     *   · Un ASOCIADO a un incidente masivo —también ya restablecido o
     *     cerrado— lo resolvió el incidente, que cuenta UNA vez. Una caída con
     *     cuarenta llamadas es un trabajo, no cuarenta y uno; si no, la mediana
     *     sería la del nodo repetida cuarenta veces.
     *
     * No toca los totales ni el reparto por estado: ahí siguen contando.
     */
    private function conTiempoPropio(Builder $query): Builder
    {
        $duplicado = $this->catalogs->ids(TicketCatalogs::STATUS, [TicketWorkflow::DUPLICADO]);

        return $query
            ->whereNull('parent_ticket_id')
            ->where(fn ($q) => $q->whereNull('status_id')->orWhereNotIn('status_id', $duplicado));
    }

    /**
     * Distribuciones de «radicado → solución» y «radicado → cierre vigente».
     *
     * Son los dos tiempos del § 17 que el modelo registra hoy. Primera
     * atención, diagnóstico, asignación y llegada no tienen timestamp propio
     * todavía, y fabricarlos desde el historial sería inventar una definición
     * que el cliente no ha dado.
     *
     * Una duración negativa (fecha anterior a la de radicado, por datos
     * importados) se descarta y se cuenta aparte: meterla movería la mediana
     * sin que nadie lo notara.
     *
     * @return array{0: array<string, mixed>, 1: array<string, mixed>}
     */
    private function distribucionesDeTiempo(Builder $baseQuery): array
    {
        $cerrados = $this->idsCerrados();

        $filas = $this->conTiempoPropio(clone $baseQuery)
            ->where(fn ($q) => $q->whereNotNull('resolved_at')
                ->orWhere(fn ($q) => $q->whereNotNull('closed_at')->whereIn('status_id', $cerrados)))
            ->toBase()
            ->select(['created_at', 'resolved_at', 'closed_at', 'status_id'])
            ->get();

        $minutos = ['resolution' => [], 'closure' => []];
        $descartadas = ['resolution' => 0, 'closure' => 0];
        $porCierre = 0;

        $medir = function (string $clave, $desde, $hasta) use (&$minutos, &$descartadas): bool {
            $m = Carbon::parse($desde, 'UTC')->diffInMinutes(Carbon::parse($hasta, 'UTC'), false);

            if ($m < 0) {
                $descartadas[$clave]++;

                return false;
            }

            $minutos[$clave][] = $m;

            return true;
        };

        foreach ($filas as $fila) {
            $cerradoHoy = in_array((int) $fila->status_id, $cerrados, true);

            [$solucion, $medidaPor] = TicketMetrics::momentoDeSolucion($fila->resolved_at, $fila->closed_at, $cerradoHoy);
            if ($solucion !== null && $medir('resolution', $fila->created_at, $solucion) && $medidaPor === 'closure') {
                $porCierre++;
            }

            if ($cerradoHoy && $fila->closed_at !== null) {
                $medir('closure', $fila->created_at, $fila->closed_at);
            }
        }

        return [
            TicketMetrics::resumen($minutos['resolution']) + [
                'excluded'     => $descartadas['resolution'],
                'from_closure' => $porCierre,
            ],
            TicketMetrics::resumen($minutos['closure']) + ['excluded' => $descartadas['closure']],
        ];
    }

    /**
     * En el modo SIMPLE el tablero habla como la cola: «Abierto», «En
     * proceso», «En espera del cliente»… (`TicketWorkflow::ETIQUETAS_SIMPLES`).
     * Varios códigos comparten nombre, así que se suman en una fila; el `code`
     * es el del grupo más numeroso, para colorear. En el formal no cambia nada.
     *
     * @param  \Illuminate\Support\Collection<int, array{status: ?string, code: ?string, count: int}>  $filas
     */
    private function porEstadoSegunModo($filas, string $modo)
    {
        if (! TicketWorkflow::esSimple($modo)) {
            return $filas;
        }

        return $filas
            ->map(fn ($f) => ['status' => TicketWorkflow::etiquetaSimple($f['code']) ?? $f['status']] + $f)
            ->groupBy('status')
            ->map(fn ($grupo, $etiqueta) => [
                'status' => $etiqueta,
                'code'   => $grupo->sortByDesc('count')->first()['code'],
                'count'  => $grupo->sum('count'),
            ])
            ->values();
    }

    /**
     * Estado al radicar: el del evento de alta o, si no lo hay, el de origen
     * del primer cambio. Sin ninguno de los dos (ticket anterior al historial)
     * es null, y las horas en espera salen 0: no se inventan.
     *
     * @param  \Illuminate\Support\Collection<int, SupportTicketHistory>  $eventos
     */
    private function estadoInicial($eventos): ?string
    {
        $alta = $eventos->firstWhere('event_type', SupportTicketHistory::CREATED);
        if ($alta && ! empty($alta->metadata['status'])) {
            return $alta->metadata['status'];
        }

        return $eventos->firstWhere('event_type', SupportTicketHistory::STATUS)?->old_value;
    }

    /**
     * Routers y sectoriales del ISP para los filtros del tablero.
     *
     * Van en la misma respuesta para no depender de `/routers` ni de
     * `/sectorials`, que exigen permisos de otros módulos: un Auditor con
     * `ticket_export` tiene que poder filtrar sin que le den `manage_routers`.
     * Sólo id y nombre, que es lo que el expediente del ticket ya muestra.
     *
     * @return array{routers: mixed, sectorials: mixed}
     */
    private function opcionesDeFiltro(?int $tenantId): array
    {
        $deEsteIsp = fn ($q) => $tenantId ? $q->where('tenant_id', $tenantId) : $q;

        return [
            'routers'    => $deEsteIsp(Router::query())->orderBy('name')->get(['id', 'name']),
            'sectorials' => $deEsteIsp(Sectorial::query())->orderBy('name')->get(['id', 'name']),
        ];
    }

    private function horasEntre($desde, $hasta): string
    {
        if (! $desde || ! $hasta) {
            return '';
        }

        $minutos = Carbon::parse($desde)->diffInMinutes(Carbon::parse($hasta), false);

        return $minutos < 0 ? '' : number_format($minutos / 60, 2, ',', '');
    }
}

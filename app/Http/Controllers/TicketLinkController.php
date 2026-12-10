<?php

namespace App\Http\Controllers;

use App\Constants\Permissions;
use App\Models\Sectorial;
use App\Models\SupportTicket;
use App\Models\User;
use App\Services\TicketIncidentService;
use App\Support\TicketWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Lectura de vínculos entre tickets — PR #6 de CNO (§ 16, § 19.7 y § 19.8),
 * montada sobre las pantallas actuales en KAN-129 R2b.
 *
 * Sólo LEE. Vincular un duplicado o asociar a un incidente es una TRANSICIÓN
 * (`PATCH /support/{id}/status` con `duplicate_of_id` o `parent_ticket_id`):
 * el vínculo y el estado se escriben juntos o no se escribe ninguno.
 *
 * Las tres rutas van con `ticket_view`: quien radica tiene que ver si el
 * cliente ya tiene un ticket abierto, y quien mira un expediente tiene que ver
 * con qué otros está relacionado. Un ticket de otro ISP no aparece (scope de
 * `BelongsToTenant`).
 */
class TicketLinkController extends Controller
{
    public function __construct(private readonly TicketIncidentService $incidentes)
    {
    }

    /**
     * Prevención de duplicados (§ 16): antes de radicar —o al vincular— los
     * tickets abiertos del mismo servicio y los incidentes activos sobre su
     * infraestructura.
     *
     * `GET /support/open-for?user_id=&sectorial_id=&exclude=`
     */
    public function openFor(Request $request)
    {
        $tenantId = $request->user()?->tenant_id;
        $delIsp = fn (string $tabla) => $tenantId
            ? Rule::exists($tabla, 'id')->where('tenant_id', $tenantId)
            : Rule::exists($tabla, 'id');

        $data = $request->validate([
            'user_id'      => ['nullable', 'integer', $delIsp('users')],
            'sectorial_id' => ['nullable', 'integer', $delIsp('sectorial')],
            'exclude'      => ['nullable', 'integer'],
        ]);

        $userId = isset($data['user_id']) ? (int) $data['user_id'] : null;
        $sectorialId = isset($data['sectorial_id']) ? (int) $data['sectorial_id'] : null;
        $excluir = isset($data['exclude']) ? (int) $data['exclude'] : null;

        // Un superadministrador de plataforma no tiene ISP: se toma el de lo que
        // pregunta. Sin nada de donde deducirlo no se enseña nada, en vez de los
        // incidentes de todos los operadores mezclados.
        $tenantId ??= match (true) {
            $userId !== null      => User::query()->whereKey($userId)->value('tenant_id'),
            $sectorialId !== null => Sectorial::query()->whereKey($sectorialId)->value('tenant_id'),
            $excluir !== null     => SupportTicket::query()->whereKey($excluir)->value('tenant_id'),
            default               => null,
        };

        if (! $tenantId) {
            return response()->json(['open_tickets' => [], 'active_incidents' => []]);
        }

        $modo = TicketWorkflow::modoDelTenant((int) $tenantId);

        return response()->json([
            'open_tickets' => $userId
                ? $this->incidentes->abiertosDelCliente((int) $tenantId, $userId, $excluir)
                    ->map(fn ($t) => $this->resumen($t, $modo))->values()
                : [],
            'active_incidents' => $this->incidentes->incidentesActivos((int) $tenantId, $userId, $sectorialId, $excluir)
                ->map(fn ($t) => $this->resumenDeIncidente($t, $modo))->values(),
        ]);
    }

    /**
     * Elementos de red del ISP, para radicar un incidente masivo.
     *
     * `GET /support/network-elements`
     *
     * Existe porque `GET /sectorials` pide permisos de otros módulos
     * (`view_sectorials`, `view_clients`…): quien recibe las llamadas puede no
     * tener ninguno, y el desplegable del que depende el alta le saldría vacío
     * sin explicación. Sólo id, nombre, tipo y de quién cuelga: ni IP ni
     * usuario del equipo.
     */
    public function networkElements(Request $request)
    {
        $tenantId = $request->user()?->tenant_id;

        if (! $tenantId) {
            return response()->json(['data' => []]);
        }

        // `toBase()`: sin los atributos calculados del modelo (puertos libres y
        // usados), que cuestan una consulta por fila y aquí no se leen.
        $filas = Sectorial::query()
            ->where('tenant_id', $tenantId)
            ->orderBy('name')
            ->toBase()
            ->get(['id', 'name', 'element_type', 'parent_id']);

        $nombres = $filas->pluck('name', 'id');

        return response()->json([
            'data' => $filas->map(fn ($f) => [
                'id'           => (int) $f->id,
                'name'         => $f->name,
                'element_type' => $f->element_type,
                'parent_name'  => $f->parent_id !== null ? ($nombres[$f->parent_id] ?? null) : null,
            ])->values(),
        ]);
    }

    /**
     * Con qué está relacionado un ticket, y su reincidencia (§ 16).
     *
     * `GET /support/{ticket}/links`
     */
    public function links(Request $request, $ticket)
    {
        $ticket = SupportTicket::query()
            ->when($this->puedeVerArchivados($request), fn ($q) => $q->withTrashed())
            ->findOrFail($ticket);

        $ticket->load([
            'sectorial:id,name,element_type',
            'parent' => fn ($q) => $q->withTrashed()->with('sectorial:id,name,element_type'),
            'duplicateOf' => fn ($q) => $q->withTrashed(),
        ]);

        $hijos = $ticket->esMasivo()
            ? $ticket->incidentChildren()->with('user.customerProfile:user_id,name,last_name')->orderBy('created_at')->get()
            : collect();

        $duplicados = $ticket->duplicates()->orderBy('created_at')->get();
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        return response()->json([
            'modality'         => $ticket->modality,
            'sectorial'        => $this->elemento($ticket),
            'parent'           => $ticket->parent ? $this->resumenDeIncidente($ticket->parent, $modo) : null,
            'duplicate_of'     => $ticket->duplicateOf ? $this->resumen($ticket->duplicateOf, $modo) : null,
            'incident_children' => $hijos->map(fn ($t) => $this->resumen($t, $modo) + [
                'customer' => $this->nombreDelCliente($t),
            ])->values(),
            'duplicates'       => $duplicados->map(fn ($t) => $this->resumen($t, $modo))->values(),
            // Un masivo no tiene servicio propio: su reincidencia es la del
            // elemento, que también sale aquí.
            'recurrence'       => $this->incidentes->reincidencia($ticket),
            // F1-16: servicios afectados, contactos y minutos-cliente del masivo.
            'impact'           => $this->incidentes->afectacion($ticket),
        ]);
    }

    // ── Internos ─────────────────────────────────────────────────────────

    /** @return array<string, mixed> */
    private function resumen(SupportTicket $t, string $modo): array
    {
        return [
            'id'           => $t->id,
            'subject'      => $t->subject,
            'status'       => $t->status,
            // Como lo muestra el resto de la pantalla: en el modo simple, el
            // nombre corto («En proceso») y no el del catálogo.
            'status_label' => (TicketWorkflow::esSimple($modo) ? TicketWorkflow::etiquetaSimple($t->status) : null)
                ?? $t->status_label,
            'status_group' => TicketWorkflow::grupoDe($t->status),
            'is_terminal'  => TicketWorkflow::esTerminal($t->status),
            'modality'     => $t->modality,
            'created_at'   => $t->created_at?->toJSON(),
            'is_archived'  => $t->is_archived,
        ];
    }

    /** @return array<string, mixed> */
    private function resumenDeIncidente(SupportTicket $t, string $modo): array
    {
        return $this->resumen($t, $modo) + [
            'sectorial' => $this->elemento($t),
            'children_count' => $t->incident_children_count ?? $t->incidentChildren()->count(),
        ];
    }

    /** @return array{id: int, name: ?string, element_type: ?string}|null */
    private function elemento(SupportTicket $t): ?array
    {
        return $t->sectorial ? [
            'id'           => $t->sectorial->id,
            'name'         => $t->sectorial->name,
            'element_type' => $t->sectorial->element_type,
        ] : null;
    }

    private function nombreDelCliente(SupportTicket $t): string
    {
        $perfil = $t->user?->customerProfile;

        return $perfil
            ? trim(($perfil->name ?? '') . ' ' . ($perfil->last_name ?? ''))
            : trim(($t->user?->user_name ?? '') . ' ' . ($t->user?->user_lastname ?? ''));
    }

    /** El mismo criterio que el detalle del ticket (PR C). */
    private function puedeVerArchivados(Request $request): bool
    {
        $u = $request->user();

        return (int) $u?->role_id === 1
            || $u?->hasPermission(Permissions::TICKET_ARCHIVE)
            || $u?->hasPermission(Permissions::TICKET_RESTORE);
    }
}

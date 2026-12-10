<?php

namespace App\Http\Controllers;

use App\Constants\Permissions;
use App\Models\Invoice;
use App\Models\SupportTicket;
use App\Models\SupportTicketMessage;
use App\Models\SupportTicketAttachment;
use App\Models\SupportTicketHistory;
use App\Models\TicketSubject;
use App\Models\User;
use App\Services\BillingService;
use App\Services\TicketChargeInstallments;
use App\Services\TicketIncidentService;
use App\Models\CustomerInstallation;
use App\Support\TicketCatalogs;
use App\Models\TicketMeasurement;
use App\Support\TicketMeasurements;
use App\Support\TicketWorkflow;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Rules\In;
use Illuminate\Validation\ValidationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Auth;
use App\Mail\SendTicketNotification;

class SupportTicketController extends Controller
{
    /**
     * FASE 1 · R2 — campo de la petición => [columna FK, tabla de catálogo].
     *
     * El controlador ya no toca las columnas enum: recibe códigos, los resuelve
     * contra el catálogo y consulta por clave foránea.
     */
    private const CATALOGOS_FILTRABLES = [
        'status'   => ['status_id',   TicketCatalogs::STATUS],
        'priority' => ['priority_id', TicketCatalogs::PRIORITY],
        'category' => ['category_id', TicketCatalogs::CATEGORY],
    ];

    public function __construct(
        private readonly TicketCatalogs $catalogs,
        private readonly TicketIncidentService $incidentes,
    ) {
    }

    /**
     * Reglas de validación tomadas del catálogo y no escritas a mano.
     *
     * Con esto, retirar una fila (ponerle `valid_until`) deja de aceptarla en la
     * API sin tocar código ni desplegar. Antes la lista vivía duplicada en tres
     * sitios de este mismo archivo, y añadir un estado obligaba a acordarse de
     * los tres.
     */
    private function reglaDe(string $tabla): In
    {
        return Rule::in($this->catalogs->codigosVigentes($tabla));
    }

    /**
     * PR #2 · campo de la petición => catálogo que lo valida.
     *
     * Que cada campo se valide contra SU catálogo es lo que impide asignar una
     * causa donde va un síntoma: `Rule::in` sólo acepta los códigos de la tabla
     * que le corresponde, así que un `RF` enviado como `symptom` se rechaza con
     * un 422 y nunca llega al modelo.
     */
    private const CATALOGOS_DIAGNOSTICO = [
        'symptom'         => TicketCatalogs::SYMPTOM,
        'suspected_cause' => TicketCatalogs::CAUSE,
        'confirmed_cause' => TicketCatalogs::CAUSE,
        'solution'        => TicketCatalogs::SOLUTION,
        'result'          => TicketCatalogs::RESULT,
    ];

    /**
     * Reglas del diagnóstico, acotadas al vocabulario visible para este ISP.
     *
     * Se usa `codigosVigentesParaTenant` y no `codigosVigentes` a propósito: el
     * segundo devuelve también las filas privadas de OTROS ISP, y aceptarlas
     * dejaría un ticket apuntando a vocabulario que su dueño no puede ni ver en
     * el desplegable. El aislamiento tiene que valer en la escritura, no sólo en
     * la lectura.
     *
     * `nullable` en los cinco: un ticket puede existir sin diagnóstico y se
     * diagnostica más tarde. El PR #2 no impone obligatoriedad — eso son las
     * reglas de cierre del PR #4.
     *
     * @return array<string, array<int, mixed>>
     */
    private function reglasDeDiagnostico(?int $tenantId, string $presencia = 'sometimes'): array
    {
        $reglas = [];

        foreach (self::CATALOGOS_DIAGNOSTICO as $campo => $tabla) {
            $reglas[$campo] = [
                $presencia,
                'nullable',
                'string',
                Rule::in($this->catalogs->codigosVigentesParaTenant($tabla, $tenantId)),
            ];
        }

        return $reglas;
    }

    /**
     * Sólo los campos de diagnóstico presentes en la petición.
     *
     * Se filtra por presencia y no por valor: enviar `result: null` es una orden
     * de BORRAR el resultado, y confundirla con «no lo mandó» haría imposible
     * deshacer un diagnóstico desde el formulario.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, string|null>
     */
    private function diagnosticoDe(array $data): array
    {
        return array_intersect_key($data, self::CATALOGOS_DIAGNOSTICO);
    }

    /**
     * Mensajes en español para los cinco campos.
     *
     * El mensaje por defecto de `in` («The selected symptom is invalid») no dice
     * nada útil a quien diligencia, y la pantalla es de personal técnico.
     *
     * @return array<string, string>
     */
    private function mensajesDeDiagnostico(): array
    {
        $nombres = [
            'symptom'         => 'El síntoma',
            'suspected_cause' => 'La causa sospechada',
            'confirmed_cause' => 'La causa confirmada',
            'solution'        => 'La acción',
            'result'          => 'El resultado',
        ];

        $mensajes = [];

        foreach ($nombres as $campo => $nombre) {
            $mensajes["{$campo}.in"] = "{$nombre} no pertenece al catálogo vigente.";
        }

        $mensajes['subject_id.exists'] = 'El asunto elegido no pertenece al catálogo de asuntos.';
        $mensajes['subject.required_without'] = 'El asunto es requerido: elige uno del catálogo o escribe uno.';

        return $mensajes;
    }

    /**
     * Regla de `subject_id`: un asunto del catálogo de ESTE ISP.
     *
     * Sólo comprueba pertenencia, no vigencia: un ticket radicado con un asunto
     * que después se retiró tiene que poder volver a guardarse sin cambiarle el
     * asunto. La vigencia se exige al CAMBIAR de asunto, en `resolverAsunto()`.
     *
     * @return array<int, mixed>
     */
    private function reglaDeAsunto(?int $tenantId): array
    {
        return [
            'nullable',
            'integer',
            Rule::exists('ticket_subjects', 'id')->where('tenant_id', $tenantId),
        ];
    }

    /**
     * P-121 · `exists` acotado al ISP del ticket.
     *
     * Antes `user_id`, `staff_id` y `sectorial_id` se validaban con
     * `exists:tabla,id` a secas: quien pudiera crear o asignar tickets mandaba a
     * mano el id de un cliente, técnico o sectorial de OTRO operador y el ticket
     * lo guardaba. Mismo patrón que P-62/P-65; las intervenciones ya lo hacían
     * bien (`TicketInterventionRequest`).
     *
     * `$actual` es el valor que el ticket ya tiene: pasa siempre, aunque sea de
     * otro tenant, para que un dato heredado no bloquee el guardado de un campo
     * que nadie tocó. El closure va anidado entre paréntesis por el
     * `DatabasePresenceVerifier`, así que el `OR` no se escapa del tenant.
     */
    private function existeEnTenant(string $tabla, ?int $tenantId, ?int $actual = null): \Illuminate\Validation\Rules\Exists
    {
        return Rule::exists($tabla, 'id')->where(function ($q) use ($tenantId, $actual) {
            $tenantId === null
                ? $q->whereNull('tenant_id')
                : $q->where('tenant_id', $tenantId);

            if ($actual !== null) {
                $q->orWhere('id', $actual);
            }
        });
    }

    /** @return array<string, string> */
    private function mensajesDePertenencia(): array
    {
        return [
            'user_id.exists'      => 'El cliente seleccionado no pertenece a este operador.',
            'staff_id.exists'     => 'El técnico seleccionado no pertenece a este operador.',
            'sectorial_id.exists' => 'El sectorial seleccionado no pertenece a este operador.',
        ];
    }

    /**
     * Deja `subject` y `subject_id` coherentes entre sí antes de guardar.
     *
     *  · Con asunto del catálogo, el TEXTO se copia de su nombre: lo que el
     *    navegador mande en `subject` se ignora. Así no puede quedar un ticket
     *    con `subject_id` de «Sin internet» y texto «Traslado».
     *  · Si el asunto del catálogo no cambia, no se toca el texto: el ticket
     *    conserva lo que se radicó ese día aunque el asunto se haya renombrado
     *    después.
     *  · «Otro…» es `subject_id = null` + texto libre, que entonces sí es
     *    obligatorio.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function resolverAsunto(array $data, ?SupportTicket $ticket = null): array
    {
        if (!array_key_exists('subject_id', $data)) {
            // Un cliente que sólo conoce el texto (la pantalla anterior a este
            // cambio, un integrador) y lo CAMBIA sobre un ticket con asunto de
            // catálogo: el ticket pasa a «Otro…». Dejar el `subject_id` viejo
            // lo seguiría agrupando bajo un asunto que ya no dice.
            if ($ticket && $ticket->subject_id !== null && array_key_exists('subject', $data)
                && trim((string) $data['subject']) !== (string) $ticket->subject) {
                $data['subject']    = trim((string) $data['subject']);
                $data['subject_id'] = null;
            }

            return $data;
        }

        $nuevoId  = $data['subject_id'] === null ? null : (int) $data['subject_id'];
        $actualId = $ticket?->subject_id === null ? null : (int) $ticket->subject_id;

        if ($nuevoId === null) {
            // Pasar de un asunto del catálogo a «Otro…» exige escribirlo: el
            // texto viejo era el nombre del catálogo, no lo que se quiere ahora.
            $respaldo = ($ticket && $actualId === null) ? $ticket->subject : '';
            $texto    = trim((string) ($data['subject'] ?? $respaldo));

            if ($texto === '') {
                throw ValidationException::withMessages([
                    'subject' => 'Escribe el asunto, o elige uno del catálogo.',
                ]);
            }

            $data['subject'] = $texto;

            return $data;
        }

        if ($ticket && $nuevoId === $actualId) {
            unset($data['subject']);

            return $data;
        }

        $asunto = TicketSubject::find($nuevoId);

        if (!$asunto || !$asunto->is_active) {
            throw ValidationException::withMessages([
                'subject_id' => 'Ese asunto está desactivado: elige uno vigente del catálogo.',
            ]);
        }

        $data['subject'] = $asunto->name;

        return $data;
    }

    /**
     * Display a listing of support tickets.
     */
    public function index(Request $request)
    {
        // Cola de trabajo paginada, con pestañas y contadores (bitácora § 133).
        // Sin `page` ni `tab`, la respuesta de siempre: un arreglo con todo,
        // que es lo que consumen la ficha del cliente y los integradores.
        if ($request->has('page') || $request->has('tab')) {
            return response()->json(app(\App\Support\TicketBoard::class)->listar($request));
        }

        // SECURITY FIX (OWASP A01): Scope to authenticated user's tenant
        $tenantId = $request->user()?->tenant_id;
        $query = SupportTicket::with(['user', 'staff', 'messages', 'attachments']);

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        // Filtros. Llegan como CÓDIGO, como siempre, pero se resuelven contra el
        // catálogo y se filtra por clave foránea (R2). Un código inexistente
        // resuelve a null y no devuelve tickets, en vez de ignorarse en silencio.
        foreach (self::CATALOGOS_FILTRABLES as $campo => [$columna, $tabla]) {
            if ($request->has($campo) && $request->{$campo} != 'all') {
                $query->where($columna, $this->catalogs->id($tabla, $request->{$campo}));
            }
        }

        if ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $this->filtrarPorAsunto($query, $request);

        // Búsqueda. whereLike/orWhereLike eligen ilike o like según el motor y
        // escapan los comodines: con `LIKE` a secas, PostgreSQL distingue
        // mayúsculas y buscar "eliud" no encontraba "Eliud" — un fallo que los
        // tests no ven porque corren sobre SQLite, donde LIKE es insensible.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLike('subject', $search)
                  ->orWhereLike('description', $search);
            });
        }

        $tickets = $query->orderBy('created_at', 'desc')->get();

        return response()->json($tickets);
    }

    /**
     * Store a newly created ticket.
     */
    public function store(Request $request)
    {
        $tenantId = $request->user()?->tenant_id;
        // Donde se guarda el ticket. Se calcula UNA vez y se usa para validar y
        // para escribir: si la validación acotara a un tenant y el alta
        // escribiera en otro, el acotado no protegería nada.
        $tenantDelTicket = $tenantId ?? 1;

        $data = $request->validate([
            // Del catálogo (`subject_id`) o escrito a mano («Otro…»). Uno de
            // los dos: la API de socios y los tickets viejos siguen mandando
            // sólo el texto, y eso no cambia.
            'subject' => 'required_without:subject_id|nullable|string|max:255',
            'subject_id' => $this->reglaDeAsunto($tenantId),
            'description' => 'nullable|string',
            'category' => ['nullable', $this->reglaDe(TicketCatalogs::CATEGORY)],
            // Elegible desde el alta (bitácora § 133). Antes nacía siempre
            // «Media» y la columna de la lista no decía nada. Marcar otra que no
            // sea Media exige `ticket_set_priority`, igual que cambiarla después.
            'priority' => ['nullable', $this->reglaDe(TicketCatalogs::PRIORITY)],
            // KAN-129 R2b · § 6: el operador sólo elige «Individual» o «Masivo».
            // Un masivo es el INCIDENTE PADRE: no tiene cliente —los clientes
            // llegan como tickets asociados— y sí tiene el elemento de red
            // afectado, que es justo lo que lo hace masivo.
            'modality' => ['nullable', Rule::in(SupportTicket::MODALITIES)],
            // P-121 · Cliente, técnico y sectorial tienen que ser del ISP en el
            // que el ticket se va a guardar. Un `exists` a secas aceptaba el id
            // de otro operador. `$tenantDelTicket` es el MISMO valor que se
            // escribe en `tenant_id` más abajo, con su respaldo incluido.
            'user_id' => ['bail', 'required_unless:modality,' . SupportTicket::MODALITY_MASIVO,
                'prohibited_if:modality,' . SupportTicket::MODALITY_MASIVO,
                'nullable', 'integer', $this->existeEnTenant('users', $tenantDelTicket)],
            'staff_id' => ['bail', 'nullable', 'integer', $this->existeEnTenant('users', $tenantDelTicket)],
            'sectorial_id' => ['bail', 'required_if:modality,' . SupportTicket::MODALITY_MASIVO,
                'nullable', 'integer', $this->existeEnTenant('sectorial', $tenantDelTicket)],
            // F1-16 · § 16: cuántos servicios dejó sin servicio la falla y si la
            // cifra es estimada o confirmada. Sólo existe en el masivo: en un
            // ticket individual el afectado es su propio cliente.
            'affected_services' => ['nullable', 'integer', 'min:0', 'max:1000000',
                'prohibited_unless:modality,' . SupportTicket::MODALITY_MASIVO],
            'affected_services_basis' => ['nullable', 'required_with:affected_services',
                'prohibited_unless:modality,' . SupportTicket::MODALITY_MASIVO,
                Rule::in(SupportTicket::AFFECTED_BASES)],
            'attachments.*' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,pdf,doc,docx,txt',
            // PR #2: el diagnóstico se puede capturar ya desde el alta, aunque lo
            // habitual sea rellenarlo después de la visita.
            // La visita que no se le cobra al cliente: se decide al abrir la
            // orden, que es cuando se sabe si va por garantía.
            'no_charge'        => 'nullable|boolean',
            'no_charge_reason' => 'nullable|string|max:255',
        ] + $this->reglasDeDiagnostico($tenantId), $this->mensajesDeDiagnostico() + $this->mensajesDePertenencia());

        // PR B · La ruta ya exigió `ticket_create`, que cubre el acto de abrir
        // el ticket con su asunto, su categoría y su técnico asignado.
        // Diagnosticar y adjuntar evidencia son capacidades distintas y se
        // exigen también al crear: si no, quien no puede diagnosticar un ticket
        // existente podría hacerlo colando los campos en el alta.
        if ($falta = $this->permisoQueFaltaAlCrear($request, $data)) {
            return $this->negar($falta);
        }

        $data = $this->resolverAsunto($data);

        DB::beginTransaction();

        try {
            // Crear el ticket
            // SECURITY FIX (OWASP A01): Derive tenant_id from authenticated user
            $ticket = SupportTicket::create([
                // `tenant_id` va PRIMERO: los mutators del diagnóstico resuelven
                // el código en el ámbito del tenant, y `fill()` recorre el array
                // en orden. Ver `SupportTicket::tenantParaResolver()`.
                'tenant_id' => $tenantDelTicket,
                'user_id' => $data['user_id'] ?? null,
                'modality' => $data['modality'] ?? SupportTicket::MODALITY_INDIVIDUAL,
                'staff_id' => $data['staff_id'] ?? null,
                'sectorial_id' => $data['sectorial_id'] ?? null,
                'affected_services' => $data['affected_services'] ?? null,
                // Sin cifra no hay naturaleza: el CHECK de PostgreSQL las exige juntas.
                'affected_services_basis' => isset($data['affected_services'])
                    ? $data['affected_services_basis'] : null,
                'subject' => $data['subject'],
                'subject_id' => $data['subject_id'] ?? null,
                'description' => $data['description'] ?? null,
                'category' => $data['category'] ?? 'general',
                'priority' => $data['priority'] ?? SupportTicket::PRIORITY_MEDIUM,
                // El estado de apertura sale del CATÁLOGO (`is_initial`), no de
                // una constante. La Solicitud Maestra abre en `radicado`, y
                // dejarlo escrito aquí habría obligado a desplegar código para
                // cambiar el primer paso del flujo.
                'status' => $this->catalogs->estadoInicial() ?? SupportTicket::STATUS_OPEN,
                // Al abrir el ticket no se exige permiso aparte para marcarla:
                // forma parte de radicar la visita. Cambiarla después sí pasa
                // por `ticket_edit` y queda en el historial.
                'no_charge'        => (bool) ($data['no_charge'] ?? false),
                'no_charge_reason' => $data['no_charge_reason'] ?? null,
            ] + $this->diagnosticoDe($data));

            // Nace con técnico: en el flujo formal queda «Asignado» en vez de
            // «Radicado». Cada paso es una transición válida de la matriz y deja
            // su evento en el historial (lo escribe el observer), así que el
            // expediente cuenta lo que pasó: se clasificó y se asignó al abrirlo.
            if (!empty($data['staff_id'])) {
                $this->avanzarAlAsignar($ticket, 'Técnico asignado al abrir el ticket');
            }

            if (!empty($data['sectorial_id'])) {
                \App\Models\SectorialHistory::log(
                    (int) $data['sectorial_id'],
                    'ticket_linked',
                    'Se vinculó el ticket #' . $ticket->id . ': ' . $ticket->subject,
                    ['ticket_id' => $ticket->id]
                );
            }

            // Subir archivos adjuntos si existen
            if ($request->hasFile('attachments')) {
                $this->guardarAdjuntos($request, $ticket, $data['user_id'] ?? $request->user()?->id);
            }

            DB::commit();

            // Recargar relaciones
            $ticket->load(['user', 'staff', 'attachments']);

            // Enviar email de notificación (opcional, no debe fallar la creación)
            /*
            try {
                Mail::to($ticket->user->email)->send(new SendTicketNotification($ticket, 'created'));
            } catch (\Exception $e) {
                \Log::error('Error sending ticket notification email: ' . $e->getMessage());
            }
            */

            return response()->json([
                'message' => 'Ticket creado correctamente. ✅',
                'ticket' => $ticket
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al crear el ticket.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    /**
     * Display the specified ticket.
     *
     * PR C · Punto de lectura que SÍ debe ver lo archivado, para quien puede
     * archivar o restaurar. Sin esto, archivar un ticket lo volvería
     * inaccesible incluso para quien tiene que revisarlo antes de restaurarlo,
     * y el «expediente completamente reconstruible» del diseño sería falso.
     *
     * Para todos los demás sigue siendo un 404, no un 403: quien no puede ver
     * archivados tampoco debe poder deducir que ese ticket existe.
     */
    public function show(Request $request, $id)
    {
        $ticket = $this->buscarTicket($request, $id, [
            'user',
            'staff',
            'messages.user',
            'attachments.user',
            'archiver:id,user_name,user_lastname',
        ]);

        return response()->json($ticket);
    }

    /**
     * Update the specified ticket.
     */
    public function update(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);

        $validator = \Validator::make($request->all(), [
            // `subject` ya no es `required` aquí: con un asunto del catálogo el
            // texto lo pone el servidor. Vacío y sin catálogo se rechaza abajo.
            'subject' => 'sometimes|nullable|string|max:255',
            'subject_id' => array_merge(['sometimes'], $this->reglaDeAsunto($ticket->tenant_id)),
            'description' => 'nullable|string',
            'category' => ['sometimes', $this->reglaDe(TicketCatalogs::CATEGORY)],
            'priority' => ['sometimes', $this->reglaDe(TicketCatalogs::PRIORITY)],
            // `status` SALIÓ DE AQUÍ. El estado ya no se mueve por el formulario
            // de edición: un cambio de estado es una TRANSICIÓN, con estado
            // origen válido, permiso propio y motivo, y va por
            // `PATCH /support/{id}/status`. Mientras estuvo en este `PUT`,
            // cualquiera con `ticket_transition` podía saltar de `radicado` a
            // `cerrado` sin causa confirmada y sin que nada lo notara.
            //
            // Se ignora si llega, en vez de dar 422: la pantalla de edición
            // reenvía el formulario entero, y rechazar la petición por un campo
            // que el usuario no tocó rompería el guardado.
            // P-121 · Acotados al ISP del ticket. El valor que el ticket YA
            // tiene pasa siempre: la pantalla de edición reenvía el formulario
            // entero, y un ticket viejo con un id de otro operador no debe
            // quedar imposible de guardar por un campo que nadie tocó.
            'staff_id' => ['bail', 'sometimes', 'nullable', 'integer',
                $this->existeEnTenant('users', $ticket->tenant_id, $ticket->staff_id)],
            'sectorial_id' => ['bail', 'sometimes', 'nullable', 'integer',
                $this->existeEnTenant('sectorial', $ticket->tenant_id, $ticket->sectorial_id)],
            'attachments.*' => 'nullable|file|max:10240|mimes:jpg,jpeg,png,pdf,doc,docx,txt',
            'no_charge' => 'sometimes|boolean',
            'no_charge_reason' => 'sometimes|nullable|string|max:255',
            // F1-16: la cifra de servicios afectados de un masivo se corrige
            // durante el incidente (de estimada a confirmada). Que el ticket sea
            // masivo y que cifra y naturaleza vayan juntas se comprueba abajo.
            'affected_services' => 'sometimes|nullable|integer|min:0|max:1000000',
            'affected_services_basis' => ['sometimes', 'nullable', Rule::in(SupportTicket::AFFECTED_BASES)],
            // PR #2. El tenant sale del ticket y no del usuario: `findOrFail` ya
            // pasó por el scope global de BelongsToTenant, así que el ticket es
            // forzosamente del ISP de quien pide, y usar su tenant deja el
            // vocabulario admitido alineado con el dueño del dato.
        ] + $this->reglasDeDiagnostico($ticket->tenant_id), $this->mensajesDeDiagnostico() + $this->mensajesDePertenencia());

        if ($validator->fails()) {
            \Log::warning('Validation failed for ticket update:', [
                'id' => $id,
                'errors' => $validator->errors()->toArray(),
                'request_data' => $request->except(['attachments'])
            ]);
            return response()->json([
                'message' => 'Error de validación.',
                'errors' => $validator->errors()
            ], 422);
        }

        $data = $validator->validated();

        if (array_key_exists('subject', $data) && !array_key_exists('subject_id', $data)
            && trim((string) $data['subject']) === '') {
            return response()->json([
                'message' => 'Error de validación.',
                'errors'  => ['subject' => ['El asunto es requerido.']],
            ], 422);
        }

        // El elemento de red es lo que HACE masivo a un incidente: se cambia por
        // otro, pero no se deja vacío.
        if ($ticket->esMasivo() && array_key_exists('sectorial_id', $data) && $data['sectorial_id'] === null) {
            return response()->json([
                'message' => 'Error de validación.',
                'errors'  => ['sectorial_id' => ['Un incidente masivo necesita el elemento de red afectado.']],
            ], 422);
        }

        if ($error = $this->errorDeAfectacion($ticket, $data)) {
            return response()->json([
                'message' => 'Error de validación.',
                'errors'  => $error,
            ], 422);
        }
        $data = $this->normalizarAfectacion($ticket, $data);

        // Elegir asunto del catálogo cuenta como editar el asunto (`ticket_edit`):
        // `permisoQueFalta()` compara `subject_id` contra el ticket más abajo.
        try {
            $data = $this->resolverAsunto($data, $ticket);
        } catch (ValidationException $e) {
            return response()->json([
                'message' => 'Error de validación.',
                'errors'  => $e->errors(),
            ], 422);
        }

        // PR B · AUTORIZACIÓN POR CAMPO.
        //
        // Este endpoint hace seis cosas distintas —editar contenido, asignar
        // técnico, cambiar prioridad, cambiar categoría, registrar diagnóstico y
        // subir adjuntos— y cada una tiene su permiso. La ruta sólo garantiza
        // `ticket_view`, que es la puerta mínima para tocar un ticket; el
        // reparto fino tiene que ocurrir aquí, que es donde se sabe QUÉ campos
        // trae la petición.
        if ($falta = $this->permisoQueFalta($request, $ticket, $data)) {
            return $this->negar($falta);
        }

        DB::beginTransaction();

        try {
            $marcaAntes = (bool) $ticket->no_charge;
            $sinTecnicoAntes = $ticket->staff_id === null;

            $ticket->update($data);

            // Recibe su primer técnico mientras seguía en la recepción: queda
            // «Asignado» (flujo formal), igual que si hubiera nacido con él.
            if ($sinTecnicoAntes && !empty($data['staff_id'])) {
                $this->avanzarAlAsignar($ticket, 'Técnico asignado');
            }

            // Perdonar —o dejar de perdonar— el cobro de una visita es una
            // decisión de dinero, y el expediente tiene que decir quién la tomó
            // y cuándo. Sin esto, un ticket podría pasar de gratis a cobrable
            // la víspera de facturarlo sin que quedara rastro.
            if (array_key_exists('no_charge', $data) && (bool) $data['no_charge'] !== $marcaAntes) {
                SupportTicketHistory::registrar(
                    $ticket,
                    SupportTicketHistory::NO_CHARGE,
                    field: 'no_charge',
                    oldValue: $marcaAntes ? 'sin cobro al cliente' : 'se le cobra al cliente',
                    newValue: $ticket->no_charge ? 'sin cobro al cliente' : 'se le cobra al cliente',
                    metadata: array_filter(['reason' => $ticket->no_charge_reason]),
                );
            }

            // Aquí había un bloque que estampaba `resolved_at` cuando el `PUT`
            // movía el estado a resuelto. Ya no puede ocurrir: `status` salió de
            // la validación y el estampado lo decide el catálogo
            // (`stamps_resolved_at`) desde la transición. Ver `transicionar()`.

            // Subir archivos adjuntos si existen en update
            if ($request->hasFile('attachments')) {
                $this->guardarAdjuntos($request, $ticket, $request->user()?->id);
            }

            DB::commit();

            $ticket->load(['user', 'staff', 'messages', 'attachments']);

            // El correo por cambio de estado lo manda ahora la transición, que
            // es el único camino por el que el estado se mueve.

            return response()->json([
                'message' => 'Ticket actualizado correctamente. ✅',
                'ticket' => $ticket
            ]);
        } catch (\Exception $e) {
            DB::rollBack();
            \Log::error('Error updating ticket: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString()
            ]);
            return response()->json([
                'message' => 'Error al actualizar el ticket.',
                'error' => $e->getMessage(),
                'details' => [
                    'file' => $e->getFile(),
                    'line' => $e->getLine()
                ]
            ], 500);
        }
    }

    /**
     * Guarda los adjuntos de una petición en el disco remoto.
     *
     * POR QUÉ `s3` Y NO EL DISCO LOCAL
     *
     * El disco de App Platform es EFÍMERO y por instancia: lo que se sube vive
     * hasta el siguiente despliegue. Así se perdió `sp1.jpg` — la fila seguía en
     * la base, la lista lo mostraba, y la imagen salía rota. Además el
     * `run_command` del despliegue no ejecuta `storage:link`, así que la ruta
     * `/storage/…` con la que se servían no existía siquiera.
     *
     * `s3` es el mismo disco donde ya viven los documentos de cliente
     * (`CustomerDocumentController`), así que no se introduce infraestructura
     * nueva: se deja de usar la que no funciona.
     *
     * El nombre se limpia como en documentos de cliente. `time()` a secas
     * colisionaba entre archivos subidos en el mismo segundo; con `uniqid` no.
     */
    private function guardarAdjuntos(Request $request, SupportTicket $ticket, ?int $autorId): void
    {
        foreach ($request->file('attachments') as $file) {
            $nombreLimpio = preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
            $fileName = time() . '_' . uniqid() . '_' . $nombreLimpio;

            $filePath = $file->storeAs("support_attachments/{$ticket->id}", $fileName, 's3');

            $adjunto = SupportTicketAttachment::create([
                'ticket_id' => $ticket->id,
                'user_id'   => $autorId,
                'file_name' => $file->getClientOriginalName(),
                'file_path' => $filePath,
                'file_size' => $file->getSize(),
                'mime_type' => $file->getMimeType(),
            ]);

            // PR #3 · La RUTA DE ALMACENAMIENTO NO ENTRA en el historial. Es un
            // dato interno del bucket privado y el historial se muestra en
            // pantalla; publicarla anularía lo que se acaba de cerrar al mover
            // los adjuntos a `s3` con endpoint autenticado. Van el nombre que
            // ve el usuario, el tamaño y el id, con el que se arma la URL
            // autorizada si hace falta.
            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::ATTACHMENT_ADDED,
                metadata: [
                    'attachment_id' => $adjunto->id,
                    'file_name'     => $adjunto->file_name,
                    'file_size'     => $adjunto->file_size,
                    'mime_type'     => $adjunto->mime_type,
                ],
            );
        }
    }

    /**
     * Campo de la petición => permiso que hace falta para tocarlo.
     *
     * `status` NO está aquí: el cambio de estado por `PUT` se trata aparte más
     * abajo, porque cerrar exige un permiso distinto de transicionar.
     */
    private const PERMISO_POR_CAMPO = [
        'subject'         => Permissions::TICKET_EDIT,
        'subject_id'      => Permissions::TICKET_EDIT,
        'description'     => Permissions::TICKET_EDIT,
        'sectorial_id'    => Permissions::TICKET_EDIT,
        'staff_id'        => Permissions::TICKET_ASSIGN,
        'priority'        => Permissions::TICKET_SET_PRIORITY,
        'category'        => Permissions::TICKET_SET_CATEGORY,
        'symptom'         => Permissions::TICKET_DIAGNOSE,
        'suspected_cause' => Permissions::TICKET_DIAGNOSE,
        'solution'        => Permissions::TICKET_DIAGNOSE,
        'result'          => Permissions::TICKET_DIAGNOSE,
        // Confirmar la causa es una potestad aparte en el requerimiento: el
        // documento se la da al Supervisor, no a quien diagnostica.
        'confirmed_cause' => Permissions::TICKET_CONFIRM_CAUSE,
        // Perdonar el cobro de una visita es editar el ticket, no facturarlo:
        // se queda con `ticket_edit` por coherencia con el resto de este
        // controlador —el cargo mismo tampoco exige un permiso de facturación—
        // y lo que lo hace revisable es que el cambio queda en el historial.
        'no_charge'        => Permissions::TICKET_EDIT,
        'no_charge_reason' => Permissions::TICKET_EDIT,
        // F1-16: la cifra del masivo es contenido del incidente, como el
        // elemento afectado; el cambio queda en el historial.
        'affected_services'       => Permissions::TICKET_EDIT,
        'affected_services_basis' => Permissions::TICKET_EDIT,
    ];

    /**
     * F1-16 · Errores de la cifra de servicios afectados en un `PUT`, o `null`.
     *
     * Sólo un masivo la lleva, y cifra y naturaleza («estimado» /
     * «confirmado») van juntas: se mira el resultado de aplicar la petición
     * sobre el ticket, porque la pantalla puede mandar sólo uno de los dos.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<int, string>>|null
     */
    private function errorDeAfectacion(SupportTicket $ticket, array $data): ?array
    {
        $tocaCifra = array_key_exists('affected_services', $data);
        $tocaBase  = array_key_exists('affected_services_basis', $data);

        if (! $tocaCifra && ! $tocaBase) {
            return null;
        }

        if (! $ticket->esMasivo()) {
            $hayValor = ($data['affected_services'] ?? null) !== null
                || ($data['affected_services_basis'] ?? null) !== null;

            // Reenviar el formulario con los dos campos vacíos no es un error.
            return $hayValor
                ? ['affected_services' => ['Sólo un incidente masivo registra servicios afectados.']]
                : null;
        }

        $cifra = $tocaCifra ? $data['affected_services'] : $ticket->affected_services;
        $base  = $tocaBase ? $data['affected_services_basis'] : $ticket->affected_services_basis;

        if ($cifra !== null && $base === null) {
            return ['affected_services_basis' => ['Indica si la cifra es estimada o confirmada.']];
        }

        return null;
    }

    /**
     * Sin cifra no hay naturaleza: borrar la cantidad borra también si era
     * estimada o confirmada (el CHECK de PostgreSQL las exige juntas). Y en un
     * ticket individual los dos campos se descartan, para que un formulario
     * reenviado con ellos vacíos no cuente como cambio.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function normalizarAfectacion(SupportTicket $ticket, array $data): array
    {
        if (! $ticket->esMasivo()) {
            unset($data['affected_services'], $data['affected_services_basis']);

            return $data;
        }

        if (array_key_exists('affected_services', $data) && $data['affected_services'] === null) {
            $data['affected_services_basis'] = null;
        }

        return $data;
    }

    /**
     * Primer permiso que le falta a quien hace la petición, o `null` si los
     * tiene todos.
     *
     * Se mira SÓLO lo que la petición trae. Un `PUT` que reenvía el formulario
     * entero —que es lo que hace la pantalla de edición— exigiría todos los
     * permisos aunque no cambie nada; por eso se comparan los valores contra el
     * ticket y se ignoran los campos que llegan iguales. Sin eso, separar los
     * permisos rompería la pantalla para cualquiera que no los tuviera todos.
     *
     * @param  array<string, mixed>  $data
     */
    private function permisoQueFalta(Request $request, SupportTicket $ticket, array $data): ?string
    {
        $usuario = $request->user();

        $cambia = fn (string $campo, $valor): bool
            // Comparación laxa a propósito: un `staff_id` llega como "7" desde
            // un formulario y vale 7 en la base.
            => $ticket->{$campo} != $valor;

        foreach (self::PERMISO_POR_CAMPO as $campo => $permiso) {
            if (!array_key_exists($campo, $data) || !$cambia($campo, $data[$campo])) {
                continue;
            }

            if (!$usuario->hasPermission($permiso)) {
                return $permiso;
            }
        }

        if ($request->hasFile('attachments') && !$usuario->hasPermission(Permissions::TICKET_ATTACH)) {
            return Permissions::TICKET_ATTACH;
        }

        // El estado YA NO VIAJA POR AQUÍ. Se movía con `ticket_transition` —y
        // con `ticket_close` si el destino era cerrado— desde el mismo `PUT` que
        // edita el asunto. Ahora es una transición con estado origen válido,
        // requisitos de cierre y motivo. Ver `transicionar()`.

        return null;
    }

    /**
     * Permiso que falta para los campos del ALTA que no cubre `ticket_create`.
     *
     * @param  array<string, mixed>  $data
     */
    private function permisoQueFaltaAlCrear(Request $request, array $data): ?string
    {
        $usuario = $request->user();

        foreach (self::CATALOGOS_DIAGNOSTICO as $campo => $tabla) {
            if (($data[$campo] ?? null) === null) {
                continue;
            }

            $permiso = $campo === 'confirmed_cause'
                ? Permissions::TICKET_CONFIRM_CAUSE
                : Permissions::TICKET_DIAGNOSE;

            if (!$usuario->hasPermission($permiso)) {
                return $permiso;
            }
        }

        if ($request->hasFile('attachments') && !$usuario->hasPermission(Permissions::TICKET_ATTACH)) {
            return Permissions::TICKET_ATTACH;
        }

        // Una prioridad distinta de la de siempre es una decisión con permiso
        // propio. «Media» es lo que el alta ponía sin preguntar, así que
        // mandarla explícita no exige nada nuevo.
        if (($data['priority'] ?? SupportTicket::PRIORITY_MEDIUM) !== SupportTicket::PRIORITY_MEDIUM
            && !$usuario->hasPermission(Permissions::TICKET_SET_PRIORITY)) {
            return Permissions::TICKET_SET_PRIORITY;
        }

        return null;
    }

    /**
     * Lleva el ticket a «Asignado» cuando recibe técnico y todavía estaba en
     * la recepción (formal). En el simple no hace nada: «Abierto» con técnico
     * es un estado perfectamente claro.
     *
     * Usa `transicionar()` paso a paso y sin correo: el observer escribe un
     * `status_changed` por paso, y avisar al cliente dos veces de que su ticket
     * «cambió» en el mismo segundo en que lo abrió no le sirve a nadie.
     */
    private function avanzarAlAsignar(SupportTicket $ticket, string $motivo): void
    {
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        $pasos = TicketWorkflow::pasosAlAsignar($ticket->status, $modo);
        $ultimo = array_key_last($pasos);

        foreach ($pasos as $i => $paso) {
            if (!TicketWorkflow::permite($ticket->status, $paso)) {
                return;
            }

            // El motivo, una sola vez (en el último paso): una nota por paso
            // repetiría la misma frase en el historial.
            $this->transicionar($ticket, $paso, $i === $ultimo ? $motivo : null, notificar: false);
        }
    }

    /**
     * Filtro por asunto del catálogo. `subject_id=other` agrupa los que NO
     * tienen asunto de catálogo: los escritos a mano («Otro…») y los tickets
     * anteriores al catálogo. `all` o ausente no filtra.
     */
    private function filtrarPorAsunto($query, Request $request): void
    {
        $valor = $request->query('subject_id');

        if ($valor === null || $valor === '' || $valor === 'all') {
            return;
        }

        if ($valor === 'other') {
            $query->whereNull('subject_id');

            return;
        }

        $query->where('subject_id', (int) $valor);
    }

    /** 403 uniforme que dice QUÉ permiso falta, sin revelar nada más. */
    private function negar(string $permiso)
    {
        return response()->json([
            'message'             => 'No tienes permiso para realizar esa acción sobre el ticket.',
            'required_permission' => $permiso,
        ], 403);
    }

    /**
     * El borrado físico de un ticket está PROHIBIDO. Esto lo rechaza.
     *
     * QUÉ HABÍA AQUÍ Y POR QUÉ SE RETIRÓ
     *
     * Hasta este PR existía un `destroy()` que borraba el ticket de verdad. Tres
     * problemas encadenados, ninguno visible desde la interfaz:
     *
     *  1. Estaba tras `permission:view_support` — el MISMO permiso que leer. Los
     *     roles `Tecnico` y `Staff` de todos los ISP lo tienen. Quien podía ver
     *     un ticket podía destruirlo, y la única barrera era un `confirm()` del
     *     navegador.
     *
     *  2. Desde el PR #3, `support_ticket_history` cuelga del ticket con
     *     `ON DELETE CASCADE`. Borrar el ticket **borraba su auditoría**, que es
     *     exactamente lo que esa tabla existe para impedir. El requerimiento del
     *     cliente pide «historial inalterable» y «revisión sin alterar el
     *     expediente» (Solicitud Maestra §18); un botón que lo evapora es lo
     *     contrario.
     *
     *  3. Borraba los adjuntos de `Storage::disk('public')`, pero el PR #252 los
     *     movió a `s3`. Es decir: no borraba el archivo del bucket —quedaban
     *     huérfanos con datos del cliente— y sí borraba la fila que decía dónde
     *     estaba. Lo peor de los dos mundos.
     *
     * Y una cuarta consecuencia: `invoices.ticket_id` es `nullOnDelete()`, así
     * que un cargo facturado quedaba sin expediente de origen.
     *
     * POR QUÉ 403 Y NO SIMPLEMENTE QUITAR LA RUTA
     *
     * Una ruta inexistente devuelve un 405 escueto que no explica nada, y quien
     * lo reciba pensará que es un fallo. Aquí el rechazo es deliberado y se dice
     * por qué. El método NO TOCA LA BASE DE DATOS: ni siquiera busca el ticket,
     * para que no exista camino alguno hacia un `delete()`.
     *
     * QUÉ VIENE DESPUÉS
     *
     * El archivado/anulación reversible y auditado es el PR C del diseño
     * (`docs/cliente/CNO/DISENO_PERMISOS_Y_ARCHIVADO.md`). Se dejó fuera de aquí
     * a propósito: este PR sólo cierra el agujero, y mezclar una funcionalidad
     * nueva con un correctivo de seguridad retrasa el correctivo.
     */
    public function destroy($id)
    {
        return response()->json([
            'message' => 'Los tickets no se pueden eliminar. El expediente y su historial '
                . 'deben conservarse. Para retirar un ticket de la operación usa '
                . 'POST /api/support/{id}/archive, que es reversible y queda auditado.',
            'error'   => 'ticket_deletion_disabled',
        ], 403);
    }

    /**
     * Add a message to a ticket.
     */
    public function addMessage(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);

        // `user_id` YA NO SE ACEPTA. Antes venía en el cuerpo, lo mandaba
        // SupportDetail.vue leyéndolo de `localStorage.userData` — donde la
        // sesión sólo está si se marcó «recordarme»; si no, vive en
        // `sessionStorage`. Sin ese dato la interfaz caía al literal `1`, que en
        // producción no corresponde a ningún usuario, y `exists:users,id`
        // devolvía 422 en cada intento de guardar una nota.
        //
        // Arreglar la lectura del storage habría tapado el síntoma. El problema
        // de fondo es que la AUTORÍA la decidía el cliente: cualquiera podía
        // firmar una nota en nombre de otro cambiando el payload. El autor sale
        // ahora de la sesión, que es la única fuente que no se puede falsificar.
        $data = $request->validate([
            'message'     => 'required|string|max:5000',
            'is_internal' => 'sometimes|boolean',
        ], [
            'message.required' => 'La nota no puede estar vacía.',
            'message.max'      => 'La nota no puede superar los 5000 caracteres.',
        ]);

        $autor = $request->user()->id;

        // Reenvío accidental (doble clic, o el usuario que reintenta al ver la
        // pantalla quieta). Se devuelve la nota que ya existe en vez de crear
        // una gemela. La ventana es corta a propósito: repetir literalmente la
        // misma frase pasados unos segundos es una nota nueva legítima.
        $reciente = SupportTicketMessage::where('ticket_id', $ticket->id)
            ->where('user_id', $autor)
            ->where('message', $data['message'])
            ->where('created_at', '>=', now()->subSeconds(10))
            ->latest('id')
            ->first();

        if ($reciente) {
            $reciente->load('user');

            return response()->json([
                'message'        => 'La nota ya estaba guardada.',
                'ticket_message' => $reciente,
            ]);
        }

        DB::beginTransaction();

        try {
            $message = SupportTicketMessage::create([
                'ticket_id' => $ticket->id,
                'user_id' => $autor,
                'message' => $data['message'],
                'is_internal' => $data['is_internal'] ?? false,
            ]);

            // PR #3 · Se registra QUE se anotó, no el contenido: la nota ya se
            // lee entera en la bitácora de trabajo, justo encima del historial.
            // Duplicarla aquí la volvería inmutable por la puerta de atrás —el
            // historial no se puede editar y la nota sí— y dejaría dos copias
            // que pueden divergir.
            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::NOTE_ADDED,
                metadata: [
                    'note_id'     => $message->id,
                    'is_internal' => (bool) $message->is_internal,
                ],
            );

            DB::commit();

            $message->load('user');

            // Enviar email si no es nota interna
            if (!$message->is_internal) {
                try {
                    $ticket->load('user', 'staff');
                    // Un incidente masivo no tiene cliente a quien avisar.
                    if ($ticket->user?->email) {
                        Mail::to($ticket->user->email)->send(new SendTicketNotification($ticket, 'message'));
                    }
                    if ($ticket->staff) {
                        Mail::to($ticket->staff->email)->send(new SendTicketNotification($ticket, 'message'));
                    }
                } catch (\Exception $e) {
                    \Log::error('Error sending message notification email: ' . $e->getMessage());
                }
            }

            return response()->json([
                'message' => 'Mensaje agregado correctamente. ✅',
                'ticket_message' => $message
            ], 201);
        } catch (\Exception $e) {
            DB::rollBack();
            return response()->json([
                'message' => 'Error al agregar el mensaje.',
                'error' => $e->getMessage()
            ], 500);
        }
    }

    // ─────────────────────────────────────────────────────────────────────
    // Workflow formal · estados, transiciones, cierre y reapertura
    //
    // Fuente: Solicitud_Maestra_ISPwash_CNO_V1_1.docx §7 (ciclo de vida),
    // §15 (reglas obligatorias de cierre) y §18 (roles). CNO confirmó los
    // estados y transiciones por chat el 11/09/2026 y delegó en el equipo la
    // definición operativa del cierre, las excepciones y la reapertura.
    //
    // POR QUÉ EL ESTADO SALIÓ DEL `PUT`
    //
    // Hasta ahora el estado se movía desde el formulario de edición, con
    // `ticket_transition`, y desde `PATCH .../status` sin comprobar de dónde
    // venía. Se podía saltar de `radicado` a `cerrado` sin causa confirmada,
    // sin acción y sin resultado — las tres primeras reglas del §15— y el
    // historial sólo dejaba constancia de que alguien lo hizo.
    // ─────────────────────────────────────────────────────────────────────

    /** Motivo obligatorio con la misma forma en todo el módulo (PR C). */
    private const REGLA_MOTIVO = 'required|string|min:10|max:500';

    private const MENSAJES_MOTIVO = [
        'reason.required' => 'El motivo es obligatorio.',
        'reason.min'      => 'El motivo debe explicar la decisión: mínimo 10 caracteres.',
        'reason.max'      => 'El motivo no puede pasar de 500 caracteres.',
    ];

    /**
     * Qué puede hacer AHORA quien pide, con este ticket.
     *
     * Existe para que la interfaz no mantenga su propia copia de la matriz. Una
     * segunda copia en JavaScript se desincroniza el día que alguien toca la
     * primera, y entonces el panel ofrece botones que la API rechaza.
     */
    public function transitions(Request $request, $id)
    {
        $ticket  = $this->buscarTicket($request, $id);
        $usuario = $request->user();
        $actual  = $ticket->status;

        $puede = fn (string $permiso): bool => (int) $usuario->role_id === 1
            || $usuario->hasPermission($permiso);

        // Formal (Solicitud Maestra) o simple. Decide la matriz, los requisitos
        // y las etiquetas; los permisos no cambian con el modo.
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        $siguiente = TicketWorkflow::siguientePaso($actual, $modo);

        $destinos = [];

        foreach (TicketWorkflow::destinosSegunModo($actual, $modo) as $code) {
            // Cerrar no se ofrece aquí: tiene endpoint propio, permiso propio y
            // requisitos que comprobar. Mezclarlo con el resto haría que un
            // `PATCH .../status` con destino `cerrado` saltara el §15.
            if ($code === TicketWorkflow::CERRADO) {
                continue;
            }

            // KAN-129 R2b · Un masivo no puede ser duplicado ni asociarse a
            // otro incidente: ofrecerlo terminaría siempre en 422.
            if ($ticket->esMasivo() && isset(TicketWorkflow::VINCULO_REQUERIDO[$code])) {
                continue;
            }

            $destinos[] = [
                'code'    => $code,
                'label'   => $this->etiquetaDe($code, $modo),
                // Para que la pantalla agrupe: el paso normal va como botón
                // principal y las esperas y desvíos, en «Más acciones».
                'group'   => TicketWorkflow::grupoDe($code),
                'primary' => $code === $siguiente,
                // KAN-129 R2b · Qué vínculo exige este destino (`duplicate_of_id`,
                // `parent_ticket_id`) o `null`. La pantalla pide el ticket
                // objetivo sólo cuando el servidor dice que hace falta.
                'requires_link' => TicketWorkflow::VINCULO_REQUERIDO[$code] ?? null,
            ];
        }

        $faltantes = $this->requisitosFaltantes($ticket, TicketWorkflow::requisitosDeCierre($modo));

        // PR F2 - la regla 5 del parrafo 15 tambien cuenta aqui. Sin esto la
        // pantalla diria «listo para cerrar» y el cierre respondaria 422, que es
        // justo lo que este endpoint existe para evitar.
        if (TicketWorkflow::exigePruebaFinal($modo) && $this->faltaPruebaFinal($ticket)) {
            $faltantes['prueba_final'] = 'Medición final o justificación de por qué no fue posible (regla 5 del § 15)';
        }

        // POR QUÉ no se puede reabrir, además de si se puede.
        //
        // Sin esto, un administrador abría un ticket cerrado y no veía el botón
        // «Reabrir» por ningún lado, sin ninguna pista de si faltaba un permiso,
        // si el estado no lo admitía o si la pantalla estaba rota. La interfaz
        // no debe adivinarlo —no conoce los permisos del servidor— así que lo
        // dice el servidor, que es el único que lo sabe.
        $reopenBlocked = match (true) {
            $ticket->is_archived                            => 'archived',
            !TicketWorkflow::sePuedeReabrir($actual)         => 'not_closed',
            !$puede(Permissions::TICKET_REOPEN)              => 'permission',
            default                                          => null,
        };

        // Lo mismo para CERRAR. Antes el botón sólo existía en cinco estados y
        // fuera de ellos no había ninguna pista: desde «Radicado» hacían falta
        // cuatro transiciones y el operador decía «no me deja cerrar». Ahora el
        // servidor dice por qué no y qué pasos faltan (caminoAlCierre usa la
        // misma matriz, así que cada paso es una transición válida).
        $camino = TicketWorkflow::caminoAlCierreSegunModo($actual, $modo);
        $puedeCerrarDesdeAqui = TicketWorkflow::puedeCerrarDesde($actual, $modo);
        $closeBlocked = match (true) {
            $ticket->is_archived                                       => 'archived',
            TicketWorkflow::esTerminal($actual) && !$puedeCerrarDesdeAqui => 'terminal',
            !$puedeCerrarDesdeAqui                                     => 'status',
            !$puede(Permissions::TICKET_CLOSE)                         => 'permission',
            default                                                    => null,
        };

        // La lista de comprobación del cierre, ESTRUCTURADA. `closure_requirements`
        // sigue trayendo los textos; esto dice además qué campo es cada cosa para
        // que la pantalla pueda pintar ✓/✗ y abrir el campo que falta.
        $checklist = [];

        if (!$puedeCerrarDesdeAqui && !TicketWorkflow::esTerminal($actual)) {
            $checklist[] = [
                'key'   => 'status',
                'label' => 'Servicio restablecido',
                'ok'    => false,
            ];
        }

        foreach (TicketWorkflow::requisitosDeCierre($modo) as $campo => $descripcion) {
            $checklist[] = [
                'key'   => $campo,
                'label' => match ($campo) {
                    'confirmed_cause' => 'Causa confirmada',
                    'solution'        => TicketWorkflow::esSimple($modo) ? 'Qué se hizo' : 'Acción realizada',
                    'result'          => 'Resultado',
                    default           => $descripcion,
                },
                'ok'    => !array_key_exists($campo, $faltantes),
            ];
        }

        if (TicketWorkflow::exigePruebaFinal($modo)) {
            $checklist[] = [
                'key'   => 'prueba_final',
                'label' => 'Medición final (o por qué no se pudo)',
                'ok'    => !array_key_exists('prueba_final', $faltantes),
            ];
        }

        return response()->json([
            'status'      => $actual,
            'status_label' => $this->etiquetaDe($actual, $modo),
            'status_group' => TicketWorkflow::grupoDe($actual),
            'workflow_mode' => $modo,
            'is_archived' => $ticket->is_archived,
            // Un terminal no ofrece transiciones ordinarias, y la pantalla
            // necesita saberlo para explicarlo en vez de no pintar nada.
            'is_terminal' => TicketWorkflow::esTerminal($actual),
            // Qué transiciones ordinarias caben desde aquí.
            'transitions' => $ticket->is_archived || !$puede(Permissions::TICKET_TRANSITION) ? [] : $destinos,
            // Y las cuatro operaciones con nombre propio.
            'actions'     => [
                'propose_closure' => !$ticket->is_archived
                    && $puede(Permissions::TICKET_TRANSITION)
                    && TicketWorkflow::puedeProponerDesde($actual, $modo),
                'close' => !$ticket->is_archived
                    && $puede(Permissions::TICKET_CLOSE)
                    && $puedeCerrarDesdeAqui,
                'close_exception' => !$ticket->is_archived
                    && $puede(Permissions::TICKET_CLOSE_OVERRIDE)
                    && $puedeCerrarDesdeAqui,
                'reopen' => !$ticket->is_archived
                    && $puede(Permissions::TICKET_REOPEN)
                    && TicketWorkflow::sePuedeReabrir($actual),
            ],
            // Lo que le falta al expediente para poder cerrarse. La interfaz lo
            // muestra ANTES de abrir el modal, para que nadie se entere de que
            // falta la causa confirmada después de escribir el motivo.
            'closure_requirements' => [
                'missing'  => array_values($faltantes),
                'complete' => $faltantes === [],
            ],
            // `null` cuando sí se puede. `permission` es el caso que motivó
            // este correctivo: el permiso existía y no se había repartido.
            'reopen_blocked_by'   => $reopenBlocked,
            'reopen_permission'   => Permissions::TICKET_REOPEN,
            // `status`: el estado todavía no admite cierre y `close_path` dice
            // por dónde se llega. `permission`: falta `ticket_close` (queda
            // «Proponer cierre» si tiene `ticket_transition`).
            'close_blocked_by'    => $closeBlocked,
            'close_permission'    => Permissions::TICKET_CLOSE,
            'close_path'          => $ticket->is_archived || $camino === null ? [] : array_map(fn (string $code) => [
                'code'  => $code,
                'label' => $this->etiquetaDe($code, $modo),
            ], $camino),
            // Recorrer el camino exige poder mover el estado.
            'can_walk_close_path' => !$ticket->is_archived && $puede(Permissions::TICKET_TRANSITION) && !empty($camino),

            // Lo que la pantalla ofrece como botón PRINCIPAL. `transition`: el
            // siguiente estado del recorrido normal (y sólo si quien mira puede
            // moverlo); `close`: ya se puede cerrar; null: nada que proponer.
            'next_step' => match (true) {
                $ticket->is_archived => null,
                $siguiente !== null && $puede(Permissions::TICKET_TRANSITION) => [
                    'kind'  => 'transition',
                    'code'  => $siguiente,
                    'label' => $this->etiquetaDe($siguiente, $modo),
                ],
                $puedeCerrarDesdeAqui && !TicketWorkflow::esTerminal($actual) || $actual === TicketWorkflow::RESOLVED => [
                    'kind'  => 'close',
                    'code'  => TicketWorkflow::CERRADO,
                    'label' => 'Cerrar',
                ],
                default => null,
            },
            'checklist' => $ticket->is_archived ? [] : $checklist,
            'requires_final_test' => TicketWorkflow::exigePruebaFinal($modo),
        ]);
    }

    /**
     * Transición ordinaria. Valida ORIGEN y destino contra la matriz.
     *
     * No cierra ni reabre: los dos tienen endpoint propio porque llevan
     * permisos y requisitos distintos.
     */
    public function updateStatus(Request $request, $id)
    {
        // Sin `withTrashed()`: un ticket archivado está fuera de la operación y
        // no se mueve. Para tocarlo hay que restaurarlo primero, que es una
        // decisión con su propio permiso y su motivo.
        $ticket = SupportTicket::findOrFail($id);

        $data = $request->validate([
            'status' => ['required', $this->reglaDe(TicketCatalogs::STATUS)],
            // Opcional en una transición ordinaria: mover un ticket de
            // «asignado» a «en intervención» no necesita justificarse. Si llega,
            // se guarda.
            'reason' => 'nullable|string|max:500',
            // KAN-129 R2b · El vínculo viaja CON la transición: «duplicado» exige de
            // cuál, y «asociado a incidente masivo» exige a cuál. Ver
            // `TicketWorkflow::VINCULO_REQUERIDO`.
            'duplicate_of_id'  => 'nullable|integer',
            'parent_ticket_id' => 'nullable|integer',
        ]);

        $destino = $data['status'];

        if ($destino === $ticket->status) {
            // Ni evento ni escritura. El requerimiento pide explícitamente que
            // repetir el mismo estado no genere historial, y responder 200 en
            // silencio dejaría al operador creyendo que hizo algo.
            return response()->json([
                'message' => 'El ticket ya está en ese estado.',
                'error'   => 'ticket_same_status',
                'status'  => $ticket->status,
            ], 422);
        }

        // Cerrar y REABRIR no pasan por aquí: cada uno tiene su endpoint, su
        // permiso y sus requisitos. Se rechazan por una tabla y no por dos `if`
        // encadenados, para que añadir una operación con nombre propio no deje
        // un destino alcanzable por la puerta genérica.
        if ($ruta = TicketWorkflow::DESTINOS_CON_ENDPOINT_PROPIO[$destino] ?? null) {
            $esCierre = $ruta === 'close';

            return response()->json([
                'message' => ($esCierre
                    ? 'Cerrar un ticket no es una transición más: usa POST /api/support/'
                    : 'Reabrir un ticket no es una transición más: usa POST /api/support/')
                    . $ticket->id . '/' . $ruta
                    . ($esCierre
                        ? ', que comprueba los requisitos de cierre.'
                        : ', que exige `ticket_reopen` y un motivo.'),
                'error'   => $esCierre ? 'ticket_close_requires_endpoint' : 'ticket_reopen_requires_endpoint',
            ], 422);
        }

        if ($respuesta = $this->rechazarTransicion($ticket, $destino)) {
            return $respuesta;
        }

        // KAN-129 R2b · Sin vínculo no hay transición: un duplicado que no dice
        // de cuál es exactamente el hueco que dejó el PR #4.
        $vinculo = TicketWorkflow::VINCULO_REQUERIDO[$destino] ?? null;

        if ($vinculo !== null && empty($data[$vinculo])) {
            throw ValidationException::withMessages([
                $vinculo => $vinculo === 'duplicate_of_id'
                    ? 'Indica de qué ticket es duplicado.'
                    : 'Indica a qué incidente masivo se asocia.',
            ]);
        }

        [$anterior, $arrastrados] = DB::transaction(function () use ($ticket, $destino, $data, $vinculo) {
            $objetivo = $vinculo !== null
                ? $this->objetivoDelVinculo($ticket, $vinculo, (int) $data[$vinculo])
                : null;

            // Un asociado que vuelve a trabajarse es uno que NO era la misma
            // falla: se suelta del incidente. Si conservara el vínculo, seguiría
            // contando como llamada de esa caída y fuera de los tiempos.
            $soltado = TicketWorkflow::sueltaElIncidente($ticket->status, $destino)
                ? $ticket->parent_ticket_id
                : null;

            if ($soltado !== null) {
                $ticket->parent_ticket_id = null;
            }

            if ($objetivo !== null) {
                // Se escribe antes que el estado para que el `save()` de la
                // transición los guarde juntos.
                $ticket->{$vinculo} = $objetivo->id;
            }

            // El correo, fuera de la transacción: si la base revierte, el
            // cliente no debe haber recibido el aviso de un cambio que no fue.
            $anterior = $this->transicionar($ticket, $destino, $data['reason'] ?? null, notificar: false);

            if ($soltado !== null) {
                SupportTicketHistory::registrar(
                    $ticket,
                    SupportTicketHistory::INCIDENT_UNLINKED,
                    field: 'parent_ticket_id',
                    oldValue: (string) $soltado,
                    metadata: ['ticket_id' => $soltado],
                );
            }

            if ($objetivo !== null) {
                SupportTicketHistory::registrar(
                    $ticket,
                    $vinculo === 'duplicate_of_id'
                        ? SupportTicketHistory::DUPLICATE_LINKED
                        : SupportTicketHistory::INCIDENT_LINKED,
                    field: $vinculo,
                    newValue: (string) $objetivo->id,
                    metadata: ['ticket_id' => $objetivo->id, 'subject' => $objetivo->subject],
                );
            }

            return [$anterior, $this->arrastrarAsociados($ticket, $destino)];
        });

        $this->notificarCambioDeEstado($ticket);

        return response()->json([
            'message'         => 'Estado actualizado correctamente. ✅' . $this->textoDeArrastre($arrastrados),
            'previous_status' => $anterior,
            'restored_children' => $arrastrados,
            'ticket'          => $ticket->fresh(['user', 'staff']),
        ]);
    }

    /**
     * El ticket al que se vincula (original o incidente), ya validado y
     * BLOQUEADO hasta que termine la transacción. Se llama dentro de una.
     *
     * EL ISP ES EL DEL TICKET, no el de quien pide: un superadministrador no
     * tiene scope de tenant, y sin este `where` podría colgar el ticket de un
     * operador del incidente de otro. Un ticket de otro ISP «no existe».
     *
     * EL BLOQUEO existe por dos carreras: asociar a un incidente mientras
     * alguien lo cierra (el asociado quedaría colgado de algo ya cerrado, sin
     * nadie que lo arrastre) y marcar A duplicado de B a la vez que B de A. Van
     * los dos en orden de id para no bloquearse entre sí.
     */
    private function objetivoDelVinculo(SupportTicket $ticket, string $vinculo, int $idObjetivo): SupportTicket
    {
        $objetivo = SupportTicket::query()
            ->where('tenant_id', $ticket->tenant_id)
            ->whereIn('id', [$ticket->id, $idObjetivo])
            ->orderBy('id')
            ->lockForUpdate()
            ->get()
            ->firstWhere('id', $idObjetivo);

        $error = $vinculo === 'duplicate_of_id'
            ? $this->incidentes->motivoParaNoDuplicar($ticket, $objetivo)
            : $this->incidentes->motivoParaNoAsociar($ticket, $objetivo);

        if ($error !== null) {
            throw ValidationException::withMessages([$vinculo => $error]);
        }

        return $objetivo;
    }

    /** Lo que se añade al mensaje cuando el incidente arrastró a alguien. */
    private function textoDeArrastre(int $arrastrados): string
    {
        return $arrastrados ? " También se restablecieron {$arrastrados} ticket(s) asociados." : '';
    }

    /**
     * El incidente masivo volvió: sus tickets asociados vuelven con él.
     *
     * Es lo que el PR #4 dejó escrito en la matriz («se resuelve cuando se
     * resuelve el padre»). Sólo arrastra a los que SIGUEN en
     * `asociado_incidente_masivo`: uno que ya se sacó del incidente —porque
     * resultó ser otra falla— sigue su propio camino.
     *
     * Vale para cualquier forma de terminar el incidente —restablecerlo,
     * proponer su cierre o cerrarlo, también por excepción—: en el modo simple
     * no se pasa por «servicio restablecido». Ver
     * `TicketWorkflow::RESTABLECE_ASOCIADOS`.
     *
     * Restablece, NO cierra. Cerrar cada ticket sigue exigiendo su propio
     * expediente (§ 15): que el nodo volviera no confirma la causa de cada
     * cliente ni sustituye su prueba final.
     *
     * Sin correo al cliente, a propósito: el envío es síncrono y un incidente
     * con cientos de asociados dejaría colgada la petición. Ver MEJORAS P-151.
     *
     * @return int cuántos se restablecieron
     */
    private function arrastrarAsociados(SupportTicket $incidente, string $destino): int
    {
        if (! $incidente->esMasivo() || ! in_array($destino, TicketWorkflow::RESTABLECE_ASOCIADOS, true)) {
            return 0;
        }

        $idAsociado = $this->catalogs->id(TicketCatalogs::STATUS, TicketWorkflow::ASOCIADO_INCIDENTE_MASIVO);

        if (! $idAsociado) {
            return 0;
        }

        $hijos = $incidente->incidentChildren()->where('status_id', $idAsociado)->get();

        foreach ($hijos as $hijo) {
            $this->transicionar($hijo, TicketWorkflow::SERVICIO_RESTABLECIDO, notificar: false);

            SupportTicketHistory::registrar(
                $hijo,
                SupportTicketHistory::RESTORED_BY_INCIDENT,
                metadata: ['incident_id' => $incidente->id, 'subject' => $incidente->subject],
            );
        }

        return $hijos->count();
    }

    /**
     * PROPUESTA DE CIERRE. §18 se la da al Técnico de campo, tras las pruebas
     * finales.
     *
     * NO CIERRA EL TICKET, y ése es todo el punto: separa a quien hizo el
     * trabajo de quien acredita que está bien hecho. Deja el ticket en
     * «En observación» —el estado que el documento coloca justo antes de
     * CERRADO— y un evento con la acción, el resultado y la observación.
     *
     * Exige acción y resultado (reglas 2 y 3 del §15) pero NO causa confirmada:
     * confirmar la causa es potestad del Supervisor, también según §18.
     */
    public function proposeClosure(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        if (!TicketWorkflow::puedeProponerDesde($ticket->status, $modo)) {
            return response()->json([
                'message' => 'Sólo se puede proponer el cierre de un ticket cuyo servicio ya está '
                    . 'restablecido. Este ticket está en «' . $this->etiquetaDe($ticket->status, $modo) . '».',
                'error'   => 'ticket_cannot_propose_closure',
                'status'  => $ticket->status,
            ], 422);
        }

        $data = $request->validate(
            ['reason' => self::REGLA_MOTIVO] + $this->reglasDeExencion(),
            self::MENSAJES_MOTIVO + $this->mensajesDeExencion() + [
                'reason.required' => 'La observación técnica de la propuesta es obligatoria.',
            ],
        );

        $this->aplicarExencionDePruebaFinal($ticket, $data);

        $faltantes = $this->requisitosFaltantes($ticket, TicketWorkflow::requisitosDePropuesta($modo));

        // PR F2 - la regla 5 se exige TAMBIEN al proponer, no solo al cerrar. El
        // parrafo 18 le da al Tecnico de campo «pruebas finales y propuesta de
        // cierre» en la misma frase: es el mismo momento del trabajo, y dejarlo
        // solo para el cierre trasladaria al supervisor un dato que solo tiene
        // quien estuvo en sitio. (Sólo en el flujo formal: es su regla.)
        if (TicketWorkflow::exigePruebaFinal($modo) && $this->faltaPruebaFinal($ticket)) {
            $faltantes['prueba_final'] = 'Medición final o justificación de por qué no fue posible (regla 5 del § 15)';
        }

        if ($faltantes) {
            return $this->rechazarPorRequisitos($faltantes, 'proponer el cierre');
        }

        $destino  = TicketWorkflow::ESTADO_TRAS_PROPUESTA;
        $anterior = $ticket->status;

        $arrastrados = DB::transaction(function () use ($ticket, $destino, $data, $anterior) {
            // El ticket puede estar YA en observación: entonces la propuesta no
            // mueve el estado, sólo deja el evento. Sin esta comprobación se
            // intentaría una transición de un estado a sí mismo.
            if ($anterior !== $destino) {
                $this->transicionar($ticket, $destino, null, notificar: false);
            }

            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::CLOSURE_PROPOSED,
                metadata: array_filter([
                    'reason'    => $data['reason'],
                    'from'      => $anterior,
                    'solution'  => $ticket->solution,
                    'result'    => $ticket->result,
                ], fn ($v) => $v !== null),
            );

            return $this->arrastrarAsociados($ticket, $destino);
        });

        return response()->json([
            'message'         => 'Cierre propuesto. El ticket queda a la espera de la revisión del supervisor. 📋'
                . $this->textoDeArrastre($arrastrados),
            'previous_status' => $anterior,
            'restored_children' => $arrastrados,
            'ticket'          => $ticket->fresh(['user', 'staff']),
        ]);
    }

    /**
     * CIERRE NORMAL. §18 se lo da al Supervisor; exige `ticket_close`.
     *
     * Comprueba las tres reglas del §15 que el modelo de datos puede sostener
     * hoy: causa confirmada, acción y resultado. Las otras siete quedan
     * documentadas en `TicketWorkflow::REQUISITOS_DE_CIERRE` y son la razón por
     * la que F1-10 sigue PARCIAL: exigen campos de captura que el ticket no
     * tiene todavía.
     */
    public function close(Request $request, $id)
    {
        return $this->cerrar($request, $id, excepcion: false);
    }

    /**
     * CIERRE EXCEPCIONAL. §15.1 lo contempla —«salvo excepción autorizada y
     * justificada»— y §18 se lo da al Supervisor como «cierre especial».
     *
     * NO es un cierre normal con otro nombre: deja un evento propio, registra
     * QUÉ requisito faltaba y por qué se autorizó, y exige
     * `ticket_close_override`, que nadie tiene por defecto.
     */
    public function closeException(Request $request, $id)
    {
        return $this->cerrar($request, $id, excepcion: true);
    }

    private function cerrar(Request $request, $id, bool $excepcion)
    {
        $ticket = SupportTicket::findOrFail($id);
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        if (TicketWorkflow::esTerminal($ticket->status)) {
            return response()->json([
                'message' => 'El ticket ya está cerrado.',
                'error'   => 'ticket_already_closed',
                'status'  => $ticket->status,
            ], 422);
        }

        if (!TicketWorkflow::puedeCerrarDesde($ticket->status, $modo)) {
            return response()->json([
                'message' => 'No se puede cerrar un ticket en «' . $this->etiquetaDe($ticket->status, $modo)
                    . '»: el servicio todavía no está restablecido. El documento separa restablecer '
                    . 'de cerrar, y cerrar sin restablecer deja el expediente diciendo algo que no pasó.',
                'error'   => 'ticket_cannot_close_from_status',
                'status'  => $ticket->status,
            ], 422);
        }

        $reglas = $excepcion
            ? ['reason' => self::REGLA_MOTIVO]
            : ['reason' => 'nullable|string|max:500'];

        $data = $request->validate($reglas + $this->reglasDeExencion(), self::MENSAJES_MOTIVO + $this->mensajesDeExencion() + [
            'reason.required' => 'El cierre excepcional exige explicar por qué se autoriza sin '
                . 'cumplir todos los requisitos.',
        ]);

        // PR F2 - antes de contar lo que falta: si viene la justificacion de por
        // que no hubo medicion final, se guarda, porque `faltaPruebaFinal()` la
        // lee del ticket.
        $this->aplicarExencionDePruebaFinal($ticket, $data);

        $faltantes = $this->requisitosFaltantes($ticket, TicketWorkflow::requisitosDeCierre($modo));

        // Regla 5 del parrafo 15. Va aparte de `REQUISITOS_DE_CIERRE` porque se
        // cumple de dos maneras -medicion final O justificacion- y aquella
        // constante solo sabe comparar campos del ticket contra `blank()`.
        // Es del flujo formal: el simple no la exige.
        if (TicketWorkflow::exigePruebaFinal($modo) && $this->faltaPruebaFinal($ticket)) {
            $faltantes['prueba_final'] = 'Medición final o justificación de por qué no fue posible (regla 5 del § 15)';
        }

        // §15.9: una solución temporal no se cierra sin «seguimiento o
        // autorización». El cierre excepcional ES esa autorización.
        if ($ticket->status === TicketWorkflow::SOLUCION_TEMPORAL
            && TicketWorkflow::solucionTemporalExigeAutorizacion($modo)) {
            $faltantes['solucion_temporal'] = 'Cierre con solución temporal: exige autorización (regla 9 del § 15)';
        }

        if (!$excepcion && $faltantes) {
            return $this->rechazarPorRequisitos($faltantes, 'cerrar');
        }

        if ($excepcion && !$faltantes) {
            // Sin nada que excepcionar, un «cierre excepcional» sería un cierre
            // normal con el permiso más alto y un evento que miente sobre lo
            // que pasó. Se rechaza y se dirige al cierre ordinario.
            return response()->json([
                'message' => 'Este ticket cumple todos los requisitos de cierre: ciérralo de forma '
                    . 'ordinaria. El cierre excepcional deja constancia de un requisito incumplido, '
                    . 'y usarlo sin que falte nada ensucia la auditoría.',
                'error'   => 'ticket_no_exception_needed',
            ], 422);
        }

        $anterior = $ticket->status;

        $arrastrados = DB::transaction(function () use ($ticket, $data, $excepcion, $faltantes, $anterior) {
            $this->transicionar($ticket, TicketWorkflow::CERRADO, null, notificar: false);

            SupportTicketHistory::registrar(
                $ticket,
                $excepcion ? SupportTicketHistory::CLOSED_EXCEPTION : SupportTicketHistory::CLOSED,
                metadata: array_filter([
                    'reason' => $data['reason'] ?? null,
                    'from'   => $anterior,
                    // QUÉ requisito faltó. Es la mitad del valor de un cierre
                    // excepcional: sin esto sólo consta que alguien lo forzó.
                    'requisitos_incumplidos' => $excepcion ? array_values($faltantes) : null,
                    'confirmed_cause' => $ticket->confirmed_cause,
                    'solution'        => $ticket->solution,
                    'result'          => $ticket->result,
                ], fn ($v) => $v !== null && $v !== []),
            );

            return $this->arrastrarAsociados($ticket, TicketWorkflow::CERRADO);
        });

        $this->notificarCambioDeEstado($ticket);

        return response()->json([
            'message' => ($excepcion
                ? 'Ticket cerrado por excepción. El motivo y el requisito incumplido quedan en el historial. ⚠️'
                : 'Ticket cerrado. ✅') . $this->textoDeArrastre($arrastrados),
            'previous_status' => $anterior,
            'exception'       => $excepcion,
            'restored_children' => $arrastrados,
            'ticket'          => $ticket->fresh(['user', 'staff']),
        ]);
    }

    /**
     * REAPERTURA. §7 la nombra como estado auxiliar («Reabierto») y el Anexo B
     * la trata como modalidad STR («la afectación reaparece después del
     * cierre»). Exige `ticket_reopen`.
     *
     * NO BORRA `closed_at`. El §19.5 pide que «los estados y timestamps se
     * conserven sin sobrescritura»: la fecha del cierre anterior sigue siendo
     * un hecho, y el historial guarda el evento completo de aquel cierre.
     */
    public function reopen(Request $request, $id)
    {
        // Un archivado no se reabre: primero hay que restaurarlo, que es otra
        // decisión con otro permiso. `findOrFail` sin `withTrashed()` lo cubre.
        $ticket = SupportTicket::findOrFail($id);

        // La tabla de reapertura, no `esTerminal()`: declara explícitamente de
        // qué estado se puede volver y a cuál, y deja la respuesta capaz de
        // decirlo. Un ticket ya reabierto cae aquí con el mismo error, que es
        // lo que pide «reapertura repetida recibe error claro».
        $destino = TicketWorkflow::estadoTrasReabrir($ticket->status);

        if ($destino === null) {
            return response()->json([
                'message' => 'Sólo se reabre un ticket cerrado. Este está en «'
                    . $this->etiquetaDe($ticket->status) . '».',
                'error'   => 'ticket_not_closed',
                'status'  => $ticket->status,
            ], 422);
        }

        $data = $request->validate(
            ['reason' => self::REGLA_MOTIVO],
            self::MENSAJES_MOTIVO + [
                'reason.required' => 'El motivo de la reapertura es obligatorio.',
            ],
        );

        $anterior  = $ticket->status;
        $cerradoEl = $ticket->closed_at?->toJSON();

        // KAN-129 R2b · Reabrir un duplicado es decir que NO lo era: el vínculo se
        // suelta, y de cuál se creía duplicado queda en el evento.
        $eraDuplicadoDe = $anterior === TicketWorkflow::DUPLICADO ? $ticket->duplicate_of_id : null;

        DB::transaction(function () use ($ticket, $data, $anterior, $cerradoEl, $destino, $eraDuplicadoDe) {
            if ($eraDuplicadoDe !== null) {
                $ticket->duplicate_of_id = null;
            }

            // `closed_at` NO se limpia: el §19.5 pide que «los estados y
            // timestamps se conserven sin sobrescritura», y la fecha de aquel
            // cierre sigue siendo un hecho. `transicionar()` tampoco la toca
            // porque `reabierto` no declara `stamps_closed_at`.
            $this->transicionar($ticket, $destino, null, notificar: false);

            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::REOPENED,
                metadata: array_filter([
                    'reason'    => $data['reason'],
                    'from'      => $anterior,
                    'to'        => $destino,
                    'closed_at' => $cerradoEl,
                    'duplicate_of' => $eraDuplicadoDe,
                ], fn ($v) => $v !== null),
            );
        });

        $this->notificarCambioDeEstado($ticket);

        return response()->json([
            'message'         => 'Ticket reabierto. La fecha del cierre anterior se conserva. ↩️',
            'previous_status' => $anterior,
            'ticket'          => $ticket->fresh(['user', 'staff']),
        ]);
    }

    // ── Piezas compartidas ───────────────────────────────────────────────

    /**
     * Aplica la transición: estado, timestamps y correo.
     *
     * El evento `status_changed` del historial NO se escribe aquí: lo pone el
     * observer al detectar el cambio de `status_id`. Escribirlo también desde
     * el controlador dejaría dos eventos por cada movimiento.
     *
     * @return string el estado anterior
     */
    private function transicionar(
        SupportTicket $ticket,
        string $destino,
        ?string $motivo = null,
        bool $notificar = true,
    ): string {
        $anterior = $ticket->status;

        $fila = $this->catalogs->estado($destino);

        $ticket->status = $destino;

        // Los timestamps los decide el CATÁLOGO, no una cadena de `if`. Añadir
        // un estado que estampe `resolved_at` es editar una fila, no desplegar.
        //
        // Y NO SE BORRAN NUNCA: «los estados y timestamps se conservan sin
        // sobrescritura» (§19.5). Un ticket que vuelve a intervención mantiene
        // el `resolved_at` del restablecimiento anterior.
        if ($fila?->stamps_resolved_at && $ticket->resolved_at === null) {
            $ticket->resolved_at = now();
        }

        if ($fila?->stamps_closed_at) {
            $ticket->closed_at = now();
        }

        $ticket->save();

        if ($motivo !== null && $motivo !== '') {
            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::TRANSITION_NOTE,
                field: 'status',
                metadata: ['reason' => $motivo, 'from' => $anterior, 'to' => $destino],
            );
        }

        if ($notificar) {
            $this->notificarCambioDeEstado($ticket);
        }

        return $anterior;
    }

    /** El correo al cliente nunca debe tumbar la transición. */
    private function notificarCambioDeEstado(SupportTicket $ticket): void
    {
        try {
            $ticket->loadMissing('user');

            if ($ticket->user?->email) {
                Mail::to($ticket->user->email)->send(new SendTicketNotification($ticket, 'updated'));
            }
        } catch (\Exception $e) {
            \Log::error('Error sending status update notification email: ' . $e->getMessage());
        }
    }

    /** 422 uniforme cuando la matriz no admite el movimiento. */
    private function rechazarTransicion(SupportTicket $ticket, string $destino)
    {
        // La matriz del MODO del ISP: en el simple caben movimientos que el
        // formal no admite (de «Abierto» directo a «En proceso»).
        $modo = TicketWorkflow::modoDelTenant($ticket->tenant_id);

        if (TicketWorkflow::permiteSegunModo($ticket->status, $destino, $modo)) {
            return null;
        }

        $permitidos = TicketWorkflow::destinosSegunModo($ticket->status, $modo);
        $posibles = array_map(fn ($c) => $this->etiquetaDe($c, $modo), $permitidos);

        return response()->json([
            'message' => 'No se puede pasar de «' . $this->etiquetaDe($ticket->status, $modo) . '» a «'
                . $this->etiquetaDe($destino, $modo) . '».'
                . ($posibles ? ' Desde aquí se puede ir a: ' . implode(', ', array_unique($posibles)) . '.' : ''),
            'error'             => 'ticket_transition_not_allowed',
            'from'              => $ticket->status,
            'to'                => $destino,
            'allowed'           => $permitidos,
        ], 422);
    }

    /**
     * Requisitos del §15 que al expediente todavía le faltan.
     *
     * @param  array<string, string>  $requisitos  campo => descripción
     * @return array<string, string>
     */
    private function requisitosFaltantes(SupportTicket $ticket, array $requisitos): array
    {
        $faltantes = [];

        foreach ($requisitos as $campo => $descripcion) {
            if (blank($ticket->{$campo})) {
                $faltantes[$campo] = $descripcion;
            }
        }

        return $faltantes;
    }

    /** @param array<string, string> $faltantes */
    /**
     * PR F2 - regla 5 del parrafo 15: «Exigir prueba final o justificacion de
     * por que no fue posible».
     *
     * Es la unica regla del parrafo 15 con una O: se cumple de dos maneras
     * distintas, y por eso no cabe en `REQUISITOS_DE_CIERRE`, que compara campos
     * del ticket contra `blank()`. Aqui hay que mirar OTRA tabla.
     *
     * La justificacion vale solo si viene COMPLETA -razon y nota-, porque el
     * parrafo 13 pide «seleccionar una razon y escribir la justificacion», con la
     * conjuncion. Media justificacion no explica nada.
     */
    private function faltaPruebaFinal(SupportTicket $ticket): bool
    {
        if (TicketMeasurement::tienePruebaFinal((int) $ticket->getKey())) {
            return false;
        }

        return blank($ticket->final_test_waiver_reason) || blank($ticket->final_test_waiver_note);
    }

    /**
     * Reglas para declarar por que NO hubo medicion final.
     *
     * La razon es de lista cerrada -el parrafo 13 dice «seleccionar»- y la nota es
     * obligatoria en cuanto llega una razon. Sin `required_with` se podria
     * mandar la razon sola y quedarnos con la mitad de lo que el documento pide.
     *
     * @return array<string, mixed>
     */
    private function reglasDeExencion(): array
    {
        return [
            'final_test_waiver_reason' => [
                'sometimes', 'nullable',
                Rule::in(TicketMeasurements::codigosDeRazon()),
            ],
            'final_test_waiver_note' => [
                'required_with:final_test_waiver_reason', 'nullable',
                'string', 'min:10', 'max:500',
            ],
        ];
    }

    /** @return array<string, string> */
    private function mensajesDeExencion(): array
    {
        return [
            'final_test_waiver_reason.in' => 'Esa razon no esta en la lista de motivos admitidos.',
            'final_test_waiver_note.required_with' => 'Indica tambien la justificacion: el documento pide razon Y explicacion.',
            'final_test_waiver_note.min' => 'La justificacion debe explicar el caso: minimo 10 caracteres.',
        ];
    }

    /**
     * Guarda la exencion, si viene, ANTES de comprobar los requisitos.
     *
     * El orden importa: `faltaPruebaFinal()` lee el ticket, asi que la exencion
     * tiene que estar persistida cuando se evalue. Deja evento propio -no basta
     * con el del cierre- porque el parrafo 15.5 convierte esto en una excepcion
     * documentada, y tiene que poder consultarse aunque el ticket se reabra
     * despues.
     *
     * @param  array<string, mixed>  $data
     */
    private function aplicarExencionDePruebaFinal(SupportTicket $ticket, array $data): void
    {
        $razon = $data['final_test_waiver_reason'] ?? null;

        if (blank($razon)) {
            return;
        }

        $ticket->forceFill([
            'final_test_waiver_reason' => $razon,
            'final_test_waiver_note'   => $data['final_test_waiver_note'] ?? null,
        ])->save();

        SupportTicketHistory::registrar(
            $ticket,
            SupportTicketHistory::FINAL_TEST_WAIVED,
            field: 'final_test_waiver_reason',
            newValue: $razon,
            metadata: [
                'reason_label' => TicketMeasurements::razonesSinPruebaFinal()[$razon] ?? null,
                'note'         => $data['final_test_waiver_note'] ?? null,
            ],
        );
    }

    private function rechazarPorRequisitos(array $faltantes, string $accion)
    {
        return response()->json([
            'message' => 'No se puede ' . $accion . ': faltan ' . count($faltantes)
                . ' requisito(s) del expediente — ' . implode('; ', array_values($faltantes)) . '.',
            'error'   => 'ticket_closure_requirements_missing',
            'missing' => array_keys($faltantes),
            'details' => array_values($faltantes),
        ], 422);
    }

    /**
     * Etiqueta del catálogo para un código, o el código si no hay fila. En el
     * modo simple, el nombre corto («Abierto», «En proceso»…) cuando lo hay.
     */
    private function etiquetaDe(?string $code, ?string $modo = null): string
    {
        if ($code === null) {
            return '—';
        }

        if (TicketWorkflow::esSimple($modo) && ($simple = TicketWorkflow::etiquetaSimple($code))) {
            return $simple;
        }

        return $this->catalogs->label(TicketCatalogs::STATUS, $this->catalogs->id(TicketCatalogs::STATUS, $code))
            ?? $code;
    }

    /**
     * Update a ticket message.
     */
    public function updateMessage(Request $request, $id)
    {
        $message = SupportTicketMessage::findOrFail($id);

        $data = $request->validate([
            'message' => 'required|string',
        ]);

        $message->update($data);

        return response()->json([
            'message' => 'Mensaje actualizado correctamente. ✅',
            'ticket_message' => $message->load('user')
        ]);
    }

    /**
     * Delete a ticket message.
     */
    public function deleteMessage($id)
    {
        $message = SupportTicketMessage::findOrFail($id);
        $message->delete();

        return response()->json([
            'message' => 'Mensaje eliminado correctamente. ✅'
        ]);
    }

    /**
     * Generate a charge invoice linked to this ticket.
     */
    public function generateCharge(Request $request, $id)
    {
        $ticket = SupportTicket::findOrFail($id);

        // La marca es una PROHIBICIÓN, no un valor por defecto. El interruptor
        // «Cargo Asociado» del alta ya venía apagado, y eso no impedía nada:
        // este endpoint sigue abierto toda la vida del ticket, así que la
        // visita que el técnico dio por regalada se podía facturar un mes
        // después sin que nadie lo notara. Quitar la marca es posible —exige
        // `ticket_edit` y queda en el historial—, pero hay que hacerlo a
        // propósito.
        if ($ticket->no_charge) {
            return response()->json([
                'message' => 'Este ticket está marcado sin cobro al cliente, así que no puede generar cargos. '
                    . 'Quita la marca en el ticket si finalmente hay que cobrarlo.',
                'errors'  => ['no_charge' => ['El ticket está marcado sin cobro al cliente.']],
            ], 422);
        }

        // Un incidente masivo no tiene cliente: sin esto saldría una factura sin
        // titular. Se cobra en el ticket del cliente, no en el del nodo.
        if ($ticket->user_id === null) {
            return response()->json([
                'message' => 'Este ticket no tiene cliente, así que no hay a quién cobrarle.'
                    . ($ticket->esMasivo() ? ' Es un incidente masivo: genera el cargo en el ticket del cliente.' : ''),
                'errors'  => ['user_id' => ['El ticket no tiene cliente.']],
            ], 422);
        }

        $data = $request->validate([
            'items'               => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity'    => 'required|numeric|min:0.01',
            'items.*.unit'        => 'nullable|string|max:30',
            'items.*.unit_price'  => 'required|numeric|min:0',
            'items.*.type'        => 'nullable|string|max:50',
            'due_date'            => 'nullable|date',
            'notes'               => 'nullable|string',
        ] + $this->reglasDeCuotas());

        try {
            $billingService = app(BillingService::class);

            // El cargo y su acuerdo de pago nacen juntos: si el plan se
            // rechaza (modo inválido, demasiadas cuotas), no queda una factura
            // suelta cobrando todo de una vez.
            $invoice = DB::transaction(function () use ($billingService, $ticket, $data, $request) {
                $invoice = $billingService->generateServiceChargeInvoice([
                    'tenant_id'   => $ticket->tenant_id,
                    'customer_id' => $ticket->user_id,
                    'ticket_id'   => $ticket->id,
                    'items'       => $data['items'],
                    'due_date'    => $data['due_date'] ?? null,
                    'notes'       => $data['notes'] ?? "Cargo por ticket #{$ticket->id}: {$ticket->subject}",
                ]);

                if ((int) ($data['installments_count'] ?? 0) > 0) {
                    app(TicketChargeInstallments::class)->apply(
                        $invoice,
                        $ticket,
                        (int) $data['installments_count'],
                        $data['installments_mode'] ?? null,
                        $data['installments_first_due_date'] ?? null,
                        $request->user()?->id,
                    );
                    $invoice = $invoice->fresh();
                }

                return $invoice;
            });

            // PR #3 · Referencia, no copia. El importe y el detalle viven en la
            // factura y allí se mantienen —se anulan, se pagan—; duplicarlos en
            // un registro inmutable dejaría una cifra que envejece y que alguien
            // acabaría leyendo como buena. Va el número, que es lo que permite
            // ir a buscarla.
            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::CHARGE_CREATED,
                metadata: array_filter([
                    'invoice_id'     => $invoice->id ?? null,
                    'invoice_number' => $invoice->invoice_number ?? null,
                ], fn ($v) => $v !== null),
            );

            return response()->json([
                'message' => 'Cargo generado correctamente. ✅',
                'invoice' => $invoice,
            ], 201);
        } catch (\Illuminate\Validation\ValidationException $e) {
            // Un plan de cuotas rechazado es un 422 con su motivo, no un 500.
            throw $e;
        } catch (\Exception $e) {
            \Log::error('Error generating ticket charge: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error al generar el cargo.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * List all charge invoices linked to this ticket.
     */
    /**
     * Historial inalterable del ticket. PR #3 · F1-17.
     *
     * SÓLO LECTURA, y no por omisión: no existe endpoint de edición ni de
     * borrado, y el modelo lanza si alguien lo intenta por código. El
     * requerimiento pide que «la auditoría no sea editable desde la operación
     * ordinaria», y eso incluye no ofrecer la puerta.
     *
     * Paginado porque un ticket vivo acumula decenas de eventos y la pantalla
     * los carga bajo demanda. Orden descendente: lo último es lo que interesa.
     *
     * El aislamiento sale de `findOrFail` —que pasa por el scope de tenant— y
     * además se filtra por `tenant_id` en la propia consulta: un evento con el
     * tenant mal estampado no debe poder colarse porque el ticket sí sea visible.
     */
    public function history(Request $request, $id)
    {
        // PR C · El historial de un ticket archivado sigue siendo consultable
        // para quien puede restaurarlo: es donde consta el motivo por el que se
        // archivó y quién lo decidió.
        $ticket = $this->buscarTicket($request, $id);

        $eventos = SupportTicketHistory::with('actor:id,user_name,user_lastname,email')
            ->where('support_ticket_id', $ticket->id)
            ->where('tenant_id', $ticket->tenant_id)
            ->orderByDesc('id')
            ->paginate(min((int) $request->query('per_page', 25), 100));

        return response()->json($eventos);
    }

    public function getCharges(Request $request, $id)
    {
        // PR C · Un ticket archivado no debería tener cargos vivos —archivar lo
        // impide—, pero sí puede tener facturas anuladas, y la trazabilidad
        // contable tiene que poder verlas desde el expediente.
        $ticket  = $this->buscarTicket($request, $id);
        $charges = Invoice::with(['items', 'payments'])
            ->where('ticket_id', $ticket->id)
            ->orderBy('created_at', 'desc')
            ->get();

        // Cada cargo con su acuerdo de pago (null si se cobra de una vez).
        $cuotas = app(TicketChargeInstallments::class);
        $charges->each(fn (Invoice $c) => $c->setAttribute('installments', $cuotas->summary($c)));

        return response()->json($charges);
    }

    /**
     * Cambia el acuerdo de pago de un cargo del ticket: número de cuotas, modo
     * (dentro de la mensualidad o en facturas aparte) y primer vencimiento.
     * `installments_count` 0 lo quita. Lo ya cobrado queda fijo.
     */
    public function updateChargeInstallments(Request $request, $id, $invoiceId)
    {
        $ticket  = SupportTicket::findOrFail($id);
        $invoice = Invoice::where('ticket_id', $ticket->id)->findOrFail($invoiceId);

        $data = $request->validate(['installments_count' => 'required|integer|min:0|max:' . CustomerInstallation::MAX_INSTALLMENTS]
            + $this->reglasDeCuotas());

        $cuotas = app(TicketChargeInstallments::class);
        $cuotas->apply(
            $invoice,
            $ticket,
            (int) $data['installments_count'],
            $data['installments_mode'] ?? null,
            $data['installments_first_due_date'] ?? null,
            $request->user()?->id,
        );

        $invoice = $invoice->fresh(['items', 'payments']);
        $invoice->setAttribute('installments', $cuotas->summary($invoice));

        return response()->json([
            'message' => (int) $data['installments_count'] > 0
                ? 'Acuerdo de pago actualizado.'
                : 'El cargo quedó para cobrarse de una vez.',
            'invoice' => $invoice,
        ]);
    }

    /** Campos del acuerdo de pago de un cargo (alta y edición). */
    private function reglasDeCuotas(): array
    {
        return [
            'installments_count'          => 'nullable|integer|min:0|max:' . CustomerInstallation::MAX_INSTALLMENTS,
            'installments_mode'           => 'nullable|in:' . implode(',', CustomerInstallation::INSTALLMENT_MODES),
            'installments_first_due_date' => 'nullable|date',
        ];
    }

    // ─────────────────────────────────────────────────────────────────────
    // PR C · Archivado y restauración de expedientes
    //
    // El PR A retiró el borrado físico del ticket y dejó un hueco deliberado:
    // no había forma de sacar de la vista un ticket abierto por error. CNO
    // aprobó el 2026-09-11 sustituirlo por archivado reversible y auditado
    // «para Administradores y Propietarios».
    //
    // «Propietario» NO EXISTE como rol en ISPWatch —los `code` son admin,
    // staff, technician, accounting y client—, así que se implementa como
    // `admin` más el superadministrador global. Supuesto S-1 del diseño.
    // ─────────────────────────────────────────────────────────────────────

    /**
     * Estados en los que archivar es casi siempre un error: hay trabajo vivo.
     *
     * Era la pareja `open`/`in_progress` escrita a mano. Con los dieciocho
     * estados de la Solicitud Maestra eso habría dejado un boquete: archivar un
     * ticket «En intervención» se habría saltado las dos barreras del PR C sin
     * que nada fallara. Ahora se deduce del workflow —todo lo que no es
     * terminal— así que añadir un estado no abre el agujero.
     */
    private function estadosActivos(): array
    {
        return TicketWorkflow::estadosActivos();
    }

    /**
     * Las dos únicas razones que justifican archivar trabajo en curso.
     *
     * Un ticket duplicado o abierto por error no es trabajo: es ruido que
     * ensucia las métricas. Cualquier otro motivo —«ya no aplica», «el cliente
     * no contesta»— describe un ticket que hay que CERRAR, no esconder, y el
     * cierre deja el expediente en las estadísticas donde debe estar.
     */
    private const MOTIVOS_SOBRE_ACTIVO = ['duplicate', 'registration_error'];

    /** Estados de factura que significan «este cargo ya no se cobra». */
    private const FACTURAS_ANULADAS = ['void', 'cancelled'];

    /**
     * ¿Puede quien pide ver los expedientes archivados?
     *
     * Replica la semántica de `CheckPermission`, bypass de superadministrador
     * incluido, porque esto se evalúa DENTRO del controlador en rutas que no
     * exigen el permiso por middleware (`show`, `history`, `getCharges`).
     */
    private function puedeVerArchivados(Request $request): bool
    {
        $usuario = $request->user();

        if (!$usuario) {
            return false;
        }

        return (int) $usuario->role_id === 1
            || $usuario->hasPermission(Permissions::TICKET_ARCHIVE)
            || $usuario->hasPermission(Permissions::TICKET_RESTORE);
    }

    /**
     * Busca un ticket incluyendo los archivados SÓLO si quien pide puede verlos.
     *
     * El aislamiento por tenant lo sigue poniendo el scope global de
     * `BelongsToTenant`, que `withTrashed()` no toca.
     *
     * @param  array<int, string>  $con
     */
    private function buscarTicket(Request $request, $id, array $con = []): SupportTicket
    {
        return SupportTicket::with($con)
            ->when($this->puedeVerArchivados($request), fn ($q) => $q->withTrashed())
            ->findOrFail($id);
    }

    /**
     * Listado de expedientes archivados. Sólo para quien archiva o restaura.
     *
     * Paginado y no `get()` como el listado ordinario: los archivados sólo
     * crecen —nada los saca de aquí salvo restaurarlos— y una consulta sin
     * límite envejece mal.
     */
    public function archived(Request $request)
    {
        $tenantId = $request->user()?->tenant_id;

        $query = SupportTicket::onlyTrashed()->with([
            'user:id,user_name,user_lastname,email',
            'staff:id,user_name,user_lastname',
            'archiver:id,user_name,user_lastname',
        ]);

        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        // Los mismos filtros por código que el listado ordinario: quien busca
        // un archivado busca igual que siempre.
        foreach (self::CATALOGOS_FILTRABLES as $campo => [$columna, $tabla]) {
            if ($request->has($campo) && $request->{$campo} != 'all') {
                $query->where($columna, $this->catalogs->id($tabla, $request->{$campo}));
            }
        }

        if ($request->has('user_id')) {
            $query->where('user_id', $request->user_id);
        }

        $this->filtrarPorAsunto($query, $request);

        // `whereLike` elige ilike o like según el motor: con LIKE a secas
        // PostgreSQL distingue mayúsculas y la búsqueda falla en producción sin
        // fallar en los tests. Mismo criterio que `index()`.
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function ($q) use ($search) {
                $q->whereLike('subject', $search)
                  ->orWhereLike('description', $search)
                  ->orWhereLike('archived_reason', $search);
            });
        }

        return response()->json(
            $query->orderByDesc('deleted_at')
                  ->orderByDesc('id')
                  ->paginate(min((int) $request->query('per_page', 25), 100))
        );
    }

    /**
     * Archiva un expediente. Reversible, auditado y con motivo obligatorio.
     *
     * CUATRO BARRERAS, Y NINGUNA VIVE SÓLO EN LA INTERFAZ
     *
     * 1. **Motivo de 10 a 500 caracteres.** Diez caracteres no garantizan una
     *    explicación, pero descartan «ok» y «ya» — y sobre todo obligan a
     *    detenerse. El motivo es la evidencia de la decisión.
     * 2. **Escribir el número del ticket** (`confirm_ticket_id`). Es la doble
     *    confirmación, y se valida en el servidor además de en el modal: un
     *    `confirm()` se acepta por reflejo, y una barrera que sólo existe en el
     *    navegador no es una barrera.
     * 3. **Trabajo vivo bloqueado.** Un ticket `open` o `in_progress` sólo se
     *    archiva por duplicado o error de registro, y con una confirmación
     *    adicional explícita.
     * 4. **Cargos vivos bloqueados.** Con una factura sin anular, archivar
     *    rompería la trazabilidad contable: el cargo seguiría cobrándose y su
     *    expediente habría desaparecido de la operación.
     *
     * NO SE BORRA NADA. Ni notas, ni adjuntos, ni cargos, ni historial, ni un
     * solo archivo del bucket — CNO dejó instrucción expresa de no purgar.
     */
    public function archive(Request $request, $id)
    {
        // Sin `withTrashed()` a propósito: archivar lo ya archivado es un 404,
        // no una operación idempotente que registraría un evento de más.
        $ticket = SupportTicket::findOrFail($id);

        $esActivo = in_array($ticket->status, $this->estadosActivos(), true);

        $reglas = [
            'reason'            => 'required|string|min:10|max:500',
            'confirm_ticket_id' => 'required',
        ];

        // Las dos barreras del trabajo vivo se AÑADEN, no se declaran siempre
        // con una condición dentro. `Rule::requiredIf(false)` se colapsa a una
        // cadena vacía pero no desactiva las reglas que van a su lado: con
        // `['accepted']` al lado, un ticket cerrado exigía igualmente la
        // casilla. Construir el conjunto de reglas es más claro y no tiene
        // esquinas.
        if ($esActivo) {
            $reglas['reason_code']        = ['required', Rule::in(self::MOTIVOS_SOBRE_ACTIVO)];
            // `accepted` exige true, "1", "on" o "yes": false no pasa.
            $reglas['acknowledge_active'] = ['required', 'accepted'];
        }

        $data = $request->validate($reglas, [
            'reason.required'             => 'El motivo del archivado es obligatorio.',
            'reason.min'                  => 'El motivo debe explicar la decisión: mínimo 10 caracteres.',
            'reason.max'                  => 'El motivo no puede pasar de 500 caracteres.',
            'confirm_ticket_id.required'  => 'Escribe el número del ticket para confirmar.',
            'reason_code.required'        => 'Un ticket abierto o en progreso sólo se archiva por duplicado o error de registro.',
            'reason_code.in'              => 'Un ticket abierto o en progreso sólo se archiva por duplicado o error de registro.',
            'acknowledge_active.required' => 'Confirma que entiendes que estás archivando un ticket con trabajo en curso.',
            'acknowledge_active.accepted' => 'Confirma que entiendes que estás archivando un ticket con trabajo en curso.',
        ]);

        // Comparación como cadena: el número llega del formulario como texto.
        if ((string) $data['confirm_ticket_id'] !== (string) $ticket->id) {
            return response()->json([
                'message' => 'El número de ticket que escribiste no coincide con el que vas a archivar.',
                'error'   => 'ticket_confirmation_mismatch',
            ], 422);
        }

        $factura = Invoice::where('ticket_id', $ticket->id)
            ->whereNotIn('status', self::FACTURAS_ANULADAS)
            ->first();

        if ($factura) {
            return response()->json([
                // La columna es `number`. NO `invoice_number`, que no existe en
                // `invoices` — ver P-46 en docs/MEJORAS_RECOMENDADAS.md, donde
                // queda anotado que `generateCharge()` sí la usa y por eso los
                // eventos `charge_created` nunca guardaron el número.
                'message' => 'Este ticket tiene un cargo sin anular y no puede archivarse. '
                    . 'Anula primero la factura ' . ($factura->number ?? "#{$factura->id}") . '.',
                'error'   => 'ticket_has_active_charge',
                'invoice' => [
                    'id'     => $factura->id,
                    'number' => $factura->number ?? null,
                    'status' => $factura->status,
                ],
            ], 422);
        }

        DB::transaction(function () use ($ticket, $data, $request, $esActivo) {
            // El evento va ANTES del archivado y dentro de la misma transacción:
            // si el archivado fallara, el historial no debe afirmar que ocurrió.
            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::ARCHIVED,
                metadata: array_filter([
                    'reason'      => $data['reason'],
                    'reason_code' => $data['reason_code'] ?? null,
                    // El estado en que quedó congelado el expediente. Restaurarlo
                    // lo devuelve ahí, y conviene que conste sin recalcularlo.
                    'status'      => $ticket->status,
                    'era_activo'  => $esActivo ?: null,
                ], fn ($v) => $v !== null),
            );

            // Asignación directa y no `fill()`: `archived_by` y `archived_reason`
            // NO están en `$fillable`, para que ningún `PUT` del formulario de
            // edición pueda escribirlos. Sólo se tocan por este camino.
            $ticket->archived_by     = $request->user()?->id;
            $ticket->archived_reason = $data['reason'];
            $ticket->save();

            // `delete()` sobre un modelo con SoftDeletes escribe `deleted_at`.
            // El guardia del modelo deja pasar esto y sigue bloqueando
            // `forceDelete()`.
            $ticket->delete();
        });

        return response()->json([
            'message' => 'Ticket archivado. El expediente se conserva íntegro y puede restaurarse. 🗄️',
            'ticket'  => SupportTicket::withTrashed()->with('archiver:id,user_name,user_lastname')->find($ticket->id),
        ]);
    }

    /**
     * Devuelve un expediente archivado a la operación.
     *
     * Exige motivo propio, como archivar. Restaurar también es una decisión
     * —alguien va a encontrarse de vuelta un ticket que creía retirado— y la
     * simetría evita el patrón habitual: mucha ceremonia para esconder y
     * ninguna para devolver.
     *
     * SIN LÍMITE DE TIEMPO. Si el archivado es reversible, un error deja de ser
     * una catástrofe; ponerle caducidad lo devolvería a serlo.
     */
    public function restore(Request $request, $id)
    {
        $ticket = SupportTicket::onlyTrashed()->findOrFail($id);

        $data = $request->validate([
            'reason' => 'required|string|min:10|max:500',
        ], [
            'reason.required' => 'El motivo de la restauración es obligatorio.',
            'reason.min'      => 'El motivo debe explicar la decisión: mínimo 10 caracteres.',
            'reason.max'      => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $motivoOriginal = $ticket->archived_reason;
        $archivadoEl    = $ticket->deleted_at?->toJSON();

        DB::transaction(function () use ($ticket, $data, $motivoOriginal, $archivadoEl) {
            $ticket->restore();

            // Se limpian para que la fila no siga afirmando que está archivada.
            // Nada se pierde: quién archivó, cuándo y por qué queda en el
            // historial, que es inalterable y por eso es la fuente buena.
            $ticket->archived_by     = null;
            $ticket->archived_reason = null;
            $ticket->save();

            SupportTicketHistory::registrar(
                $ticket,
                SupportTicketHistory::RESTORED,
                metadata: array_filter([
                    'reason'          => $data['reason'],
                    'archived_reason' => $motivoOriginal,
                    'archived_at'     => $archivadoEl,
                ], fn ($v) => $v !== null),
            );
        });

        return response()->json([
            'message' => 'Ticket restaurado. Vuelve a aparecer en la operación. ↩️',
            'ticket'  => $ticket->fresh(),
        ]);
    }
}

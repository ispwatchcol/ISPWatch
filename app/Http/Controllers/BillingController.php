<?php

namespace App\Http\Controllers;

use App\Constants\Permissions;
use App\Exceptions\PaymentRequestKeyMismatchException;
use App\Exceptions\PossibleDuplicatePaymentException;
use App\Models\Billing;
use App\Models\Expense;
use App\Models\Invoice;
use App\Models\InvoiceItem;
use App\Models\Payment;
use App\Models\User;
use App\Services\BillingService;
use App\Services\OverdueSuspensionService;
use App\Services\Templates\TemplateRenderer;
use App\Traits\ExportsCsv;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class BillingController extends Controller
{
    use ExportsCsv;

    protected $billingService;
    protected TemplateRenderer $templateRenderer;

    public function __construct(BillingService $billingService, TemplateRenderer $templateRenderer)
    {
        $this->billingService = $billingService;
        $this->templateRenderer = $templateRenderer;
    }

    /** Reglas de los filtros de facturas, compartidas por el listado y la exportación. */
    private function validatedInvoiceFilters(Request $request): array
    {
        return $request->validate([
            'search'       => 'nullable|string|max:255',
            'number'       => 'nullable|string|max:100',
            'customer'     => 'nullable|string|max:255',
            'customer_id'  => 'nullable|integer',
            'status'       => 'nullable|string|max:30',
            'invoice_type' => 'nullable|string|max:50',
            'period'       => 'nullable|string|max:20',
            'due_from'     => 'nullable|date',
            'due_to'       => 'nullable|date',
            'total_min'    => 'nullable|numeric',
            'total_max'    => 'nullable|numeric',
            'balance_min'  => 'nullable|numeric',
            'balance_max'  => 'nullable|numeric',
            'sort_by'      => 'nullable|in:issue_date,due_date,number,total,balance_due,status,invoice_type',
            'sort_dir'     => 'nullable|in:asc,desc',
            'per_page'     => 'nullable|integer|min:1|max:200',
        ]);
    }

    /**
     * Consulta de facturas con los filtros del listado aplicados, SIN orden ni
     * paginación.
     *
     * Vive aparte porque la usan el listado y la exportación: si cada uno
     * armara sus propios filtros, acabarían divergiendo y el CSV dejaría de
     * corresponder a lo que el usuario tenía en pantalla — que es justo lo que
     * la exportación promete.
     *
     * Además de la búsqueda general hay un filtro por cada columna de la tabla,
     * igual que en Recaudos: con un solo `search` la única forma de revisar las
     * facturas emitidas era escribir en el buscador y esperar que el término
     * cayera en el número o en el nombre.
     */
    private function filteredInvoicesQuery(Request $request, array $f)
    {
        $query = Invoice::query()->with(['customer.customerProfile']);

        // Búsqueda general: número o cliente.
        if (!empty($f['search'])) {
            $search = $f['search'];
            $query->where(function ($q) use ($search) {
                $q->whereLike('number', $search)
                    ->orWhereHas('customer', fn ($cq) => $this->applyCustomerSearch($cq, $search));
            });
        }

        // ── Filtros específicos por columna ───────────────────────────────────
        if (!empty($f['number'])) {
            $query->whereLike('number', $f['number']);
        }

        if (!empty($f['customer'])) {
            $query->whereHas('customer', fn ($cq) => $this->applyCustomerSearch($cq, $f['customer']));
        }

        if (!empty($f['customer_id'])) {
            $query->where('customer_id', $f['customer_id']);
        }

        if (!empty($f['status'])) {
            $query->where('status', $f['status']);
        }

        if (!empty($f['invoice_type'])) {
            $query->where('invoice_type', $f['invoice_type']);
        }

        if (!empty($f['period'])) {
            try {
                $period = Carbon::parse($f['period'])->format('Y-m');
                $query->where('period_start', 'like', $period . '%');
            } catch (\Exception $e) {
                $query->where('period_start', 'like', $f['period'] . '%');
            }
        }

        if (!empty($f['due_from'])) {
            $query->whereDate('due_date', '>=', $f['due_from']);
        }

        if (!empty($f['due_to'])) {
            $query->whereDate('due_date', '<=', $f['due_to']);
        }

        // Ojo: 0 es un importe válido (factura en cero, saldo saldado), por eso
        // aquí se usa isset y no !empty.
        if (isset($f['total_min'])) {
            $query->where('total', '>=', $f['total_min']);
        }

        if (isset($f['total_max'])) {
            $query->where('total', '<=', $f['total_max']);
        }

        if (isset($f['balance_min'])) {
            $query->where('balance_due', '>=', $f['balance_min']);
        }

        if (isset($f['balance_max'])) {
            $query->where('balance_due', '<=', $f['balance_max']);
        }

        // SECURITY FIX (OWASP A01): Always filter by authenticated user's tenant.
        // Never accept tenant_id from query params — that allows cross-tenant invoice browsing.
        $tenantId = $request->user()?->tenant_id;
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return $query;
    }

    // List Invoices
    public function index(Request $request)
    {
        $f     = $this->validatedInvoiceFilters($request);
        $query = $this->filteredInvoicesQuery($request, $f);

        // Agregados del listado, misma convención que Gastos: clave `summary` en
        // la MISMA respuesta, calculada en SQL sobre el filtro completo. En un
        // endpoint aparte, la cifra y la lista podrían responder a filtros
        // distintos sin que nada lo delatara.
        //
        // Las anuladas quedan fuera del dinero: una factura 'void'/'cancelled'
        // no se facturó. Es la regla equivalente a la de los gastos anulados.
        $summaryQuery = (clone $query)->whereNotIn('status', ['void', 'cancelled']);

        // `issue_date` es una fecha sin hora y se repite (toda la facturación
        // mensual comparte día): sin desempate estable, dos páginas pueden
        // repetir u omitir la misma factura. Vale para cualquier columna de
        // orden, no sólo la de por defecto.
        $paginator = $query->orderBy($f['sort_by'] ?? 'issue_date', $f['sort_dir'] ?? 'desc')
            ->orderBy('id', 'desc')
            ->paginate($f['per_page'] ?? 20)
            ->withQueryString();

        return response()->json($paginator->toArray() + [
            'summary' => [
                'total'       => (float) (clone $summaryQuery)->sum('total'),
                'balance_due' => (float) (clone $summaryQuery)->sum('balance_due'),
                'count'       => (clone $summaryQuery)->count(),
            ],
        ]);
    }

    /**
     * Exporta a CSV las facturas del filtro aplicado — todas, no la página.
     *
     * Reutiliza `filteredInvoicesQuery()`, la misma consulta del listado: el
     * archivo no puede contener un conjunto distinto del que se ve en pantalla.
     */
    public function exportInvoices(Request $request)
    {
        $f = $this->validatedInvoiceFilters($request);

        $query = $this->filteredInvoicesQuery($request, $f)
            ->orderBy($f['sort_by'] ?? 'issue_date', $f['sort_dir'] ?? 'desc')
            ->orderBy('id', 'desc');

        $columns = [
            'Número', 'Cliente', 'Correo', 'Tipo', 'Estado',
            'Emisión', 'Vencimiento', 'Período', 'Total', 'Saldo pendiente',
        ];

        return $this->streamCsv(
            'facturas-' . now()->format('Y-m-d') . '.csv',
            $columns,
            $query,
            function (Invoice $invoice) {
                return [
                    $invoice->number,
                    // Cae al titular congelado si la factura sobrevivió al
                    // borrado de su cliente (P-43): sin esto, una exportación
                    // contable tendría filas con importe y sin nombre.
                    $invoice->customerDisplayName(),
                    $invoice->customer?->email ?? '',
                    $invoice->invoice_type,
                    $invoice->status,
                    $this->csvDate($invoice->issue_date),
                    $this->csvDate($invoice->due_date),
                    $this->csvDate($invoice->period_start),
                    $this->csvMoney($invoice->total),
                    $this->csvMoney($invoice->balance_due),
                ];
            }
        );
    }

    /**
     * Exporta a CSV los recaudos del filtro aplicado — todos, no la página.
     * Comparte `filteredPaymentsQuery()` con el listado por la misma razón.
     */
    public function exportPayments(Request $request)
    {
        $f = $this->validatedPaymentFilters($request);

        $query = $this->filteredPaymentsQuery($request, $f)
            ->orderBy($f['sort_by'] ?? 'payment_date', $f['sort_dir'] ?? 'desc')
            ->orderBy('id', 'desc');

        $columns = [
            'Fecha', 'Cliente', 'Monto', 'Método', 'Referencia',
            'Registrado por', 'Facturas afectadas',
        ];

        return $this->streamCsv(
            'recaudos-' . now()->format('Y-m-d') . '.csv',
            $columns,
            $query,
            function (Payment $payment) {
                $creator = $payment->creator;
                $quien   = $creator
                    ? (trim(($creator->user_name ?? '') . ' ' . ($creator->user_lastname ?? '')) ?: ($creator->name ?? ''))
                    : 'sistema';

                // Misma información que la columna "Facturas afectadas" de la
                // tabla; sin asignaciones, el recaudo quedó como saldo a favor.
                $facturas = $payment->allocations
                    ->map(fn ($a) => $a->invoice?->number)
                    ->filter()
                    ->implode(', ');

                return [
                    $this->csvDate($payment->payment_date),
                    // Igual que en las facturas: el titular congelado sostiene
                    // la columna cuando el cliente ya no existe (P-43).
                    $payment->customerDisplayName(),
                    $this->csvMoney($payment->amount),
                    // Nombre vigente del catálogo: el reporte tiene que cuadrar
                    // con el filtro, que va por id (KAN-109).
                    $payment->methodLabel(),
                    $payment->reference ?? '',
                    $quien,
                    $facturas !== '' ? $facturas : 'Saldo a favor',
                ];
            }
        );
    }

    // Show Invoice
    public function show($id)
    {
        return response()->json(
            Invoice::with([
                'customer.customerProfile', 'items', 'payments', 'ticket',
                // Arrastre: de dónde vino el saldo que cobra esta factura y a
                // qué factura se fue el que ella dejó pendiente.
                'carryoversIn.fromInvoice:id,number',
                'carryoversOut.toInvoice:id,number',
                // Quién anuló, para que el aviso del detalle pueda nombrarlo.
                // Sólo el nombre: la pantalla no necesita más y el correo del
                // operador no tiene por qué viajar en la respuesta.
                'voider:id,user_name,user_lastname',
            ])->findOrFail($id)
        );
    }

    // Manual Create (Draft)
    public function store(Request $request)
    {
        $data = $request->validate([
            'customer_id' => 'required|exists:users,id',
            'tenant_id'   => 'required',
            'issue_date'  => 'required|date',
            'due_date'    => 'required|date',
            'period_start'=> 'required|date',
            'period_end'  => 'required|date',
            'total'       => 'nullable|numeric|min:0',
            'notes'       => 'nullable|string',
            'invoice_type'=> ['nullable', 'string', 'max:50', $this->invoiceTypeRule($request)],
            // Concepto de la línea de detalle. Opcional: si no viene, se deriva
            // del tipo de factura.
            'description' => 'nullable|string|max:255',
        ]);

        // Sin tipo explícito se mantiene el comportamiento histórico (la columna
        // nace con default 'monthly'), pero el formulario ya lo manda siempre.
        $data['invoice_type'] = $data['invoice_type'] ?? Invoice::TYPE_MONTHLY;

        $description = trim((string) ($data['description'] ?? '')) ?: $this->defaultItemDescription($data);
        unset($data['description']);

        $total = $data['total'] ?? 0;
        $data['status']      = 'issued';
        $data['subtotal']    = $total;
        $data['total']       = $total;
        $data['balance_due'] = $total;
        $data['currency']    = 'COP';

        // Todo o nada: la factura, su ítem y el saldo aplicado son un solo
        // hecho. A medias dejaría justo los estados que este cambio viene a
        // eliminar — una factura sin detalle, o un saldo descontado del cliente
        // que no llegó a bajar ningún saldo.
        $invoice = DB::transaction(function () use ($data, $total, $description) {
            // Generate invoice number using BillingService
            $data['number'] = $this->billingService->generateInvoiceNumber($data['tenant_id']);

            $invoice = Invoice::create($data);

            // La factura nace CON su línea de detalle. Sin esto el PDF salía con
            // la tabla de ítems vacía y un total suelto al pie: el cliente
            // recibía un documento que no dice qué se le está cobrando. La
            // automática siempre creó su ítem; sólo el alta manual se quedaba
            // sin él.
            if ($total > 0) {
                InvoiceItem::create([
                    'invoice_id'  => $invoice->id,
                    'type'        => $this->itemTypeFor($data['invoice_type']),
                    'description' => $description,
                    'quantity'    => 1,
                    'unit_price'  => $total,
                    'amount'      => $total,
                ]);
            }

            // Y consume el saldo a favor del cliente, igual que la automática.
            // Sin esto, quien borraba una factura pagada y creaba otra en su
            // lugar dejaba al cliente con saldo a favor Y con la factura nueva
            // debiendo entera: el dinero seguía en el sistema pero no pagaba
            // nada, y el cliente aparecía debiendo lo que ya había pagado.
            return $this->billingService->applyCreditToManualInvoice($invoice);
        });

        return response()->json($invoice->fresh('items'), 201);
    }

    /**
     * Concepto por defecto de la línea de una factura manual: el nombre del tipo
     * en el catálogo del tenant y, si es mensual, el mes que cubre.
     */
    private function defaultItemDescription(array $data): string
    {
        $slug = $data['invoice_type'];

        $nombre = \App\Models\InvoiceType::forTenant((int) $data['tenant_id'])
            ->where('slug', $slug)
            ->value('name') ?: ucfirst(str_replace('_', ' ', $slug));

        if ($slug === Invoice::TYPE_MONTHLY && !empty($data['period_start'])) {
            try {
                return $nombre . ': ' . Carbon::parse($data['period_start'])->translatedFormat('F \d\e Y');
            } catch (\Exception $e) {
                // Fecha rara: mejor el nombre a secas que reventar el alta.
            }
        }

        return $nombre;
    }

    /** Tipo de ítem coherente con el tipo de factura (`invoice_items.type`). */
    private function itemTypeFor(string $invoiceType): string
    {
        return match ($invoiceType) {
            Invoice::TYPE_MONTHLY => 'plan',
            'installation'        => 'service',
            default               => 'charge',
        };
    }

    // Update Invoice
    public function update(Request $request, $id)
    {
        $invoice = Invoice::findOrFail($id);

        // Una factura anulada es de SÓLO LECTURA. Es el registro contable de
        // algo que dejó de tener efecto; editarle el importe o las fechas
        // después reescribiría el pasado.
        if ($respuesta = $this->rechazarSiEstaAnulada($invoice, 'editarse')) {
            return $respuesta;
        }

        $data = $request->validate([
            // `cancelled` YA NO SE ACEPTA AQUÍ, y `pending` nunca fue un estado
            // válido: el CHECK de `invoices.status` admite draft, issued, paid,
            // partial, void, overdue y cancelled, así que mandar `pending`
            // reventaba con un 23514 en PostgreSQL y pasaba en SQLite.
            //
            // Anular tenía que dejar de ser un caso particular de «editar». Con
            // esta ruta bastaba `view_billing` —un permiso de LECTURA— para
            // sacar una factura de las cuentas, sin motivo, sin confirmación y
            // sin una línea en `audit_logs`. Ahora se hace por
            // `POST /billing/invoices/{id}/void`, que exige `invoice_void`.
            'status'       => 'sometimes|in:issued,paid,partial,overdue',
            'issue_date'   => 'sometimes|date',
            'due_date'     => 'sometimes|date',
            'period_start' => 'sometimes|nullable|date',
            'period_end'   => 'sometimes|nullable|date',
            'total'        => 'sometimes|numeric|min:0',
            'balance_due'  => 'sometimes|numeric|min:0',
            'notes'        => 'nullable|string',
        ]);

        $invoice->update($data);
        return response()->json($invoice->fresh(['customer', 'items', 'payments']));
    }

    // Mark an invoice as unpaid: reverse its payments and restore the balance.
    public function markUnpaid($id)
    {
        $invoice = Invoice::findOrFail($id);

        if ($respuesta = $this->rechazarSiEstaAnulada($invoice, 'marcarse como no pagada')) {
            return $respuesta;
        }

        $invoice = $this->billingService->markInvoiceUnpaid($invoice);

        return response()->json($invoice);
    }

    // Delete an invoice (reverses its payments to credit, removes items).
    public function destroy($id)
    {
        $invoice = Invoice::findOrFail($id);

        // EL BORRADO FÍSICO QUEDA PARA LOS BORRADORES SIN ESTRENAR, y nada más.
        //
        // Una factura emitida, pagada, parcial, vencida o ligada a un ticket es
        // un documento con valor contable: tiene número consecutivo, importes
        // que cuadran contra la caja y, si viene de un ticket, es el respaldo
        // del cobro de esa visita. Destruirla rompe la trazabilidad por un sitio
        // que nadie mira hasta que alguien reclama.
        //
        // Se responde 422 y no 403 a propósito: no es que al usuario le falte un
        // permiso —lo tiene—, es que la operación no procede para esta factura.
        // El mensaje dice cuál es el camino correcto.
        //
        // Esto se comprueba en el SERVIDOR, no sólo ocultando el botón: la
        // pantalla ya no lo ofrece, pero un `curl` con el permiso llegaba igual.
        if ($motivo = $invoice->porQueNoSePuedeBorrar()) {
            return response()->json([
                'message'   => $motivo,
                'error'     => 'invoice_deletion_blocked',
                'status'    => $invoice->status,
                'ticket_id' => $invoice->ticket_id,
            ], 422);
        }

        // Auditoría ANTES de borrar: después la fila ya no existe y se perdería
        // el importe, el periodo y el cliente. Borrar una factura además deja
        // una lápida `suppressed` que impide regenerarla, así que es la acción
        // menos reversible del módulo: tiene que quedar quién la ejecutó.
        \App\Models\AuditLog::log([
            'action'      => 'invoice.deleted',
            'model_type'  => Invoice::class,
            'model_id'    => $invoice->id,
            'old_values'  => $invoice->only([
                'number', 'customer_id', 'total', 'balance_due',
                'status', 'period_start', 'period_end', 'invoice_type',
            ]),
            'description' => "Factura {$invoice->number} eliminada (no se regenerará para ese periodo).",
        ]);

        $this->billingService->deleteInvoice($invoice);

        return response()->json(['message' => 'Factura eliminada correctamente.']);
    }

    /**
     * 422 uniforme cuando alguien intenta escribir sobre una factura anulada.
     *
     * Devuelve `null` si la factura está viva, para poder usarlo como guardia
     * al principio de cada método: `if ($r = $this->rechazarSiEstaAnulada(...))
     * return $r;`.
     */
    private function rechazarSiEstaAnulada(Invoice $invoice, string $accion)
    {
        if (!$invoice->estaAnulada()) {
            return null;
        }

        return response()->json([
            'message' => "La factura {$invoice->number} está anulada y no puede {$accion}. "
                . 'Una factura anulada es de sólo lectura: se conserva como registro contable.',
            'error'   => 'invoice_is_void',
            'status'  => $invoice->status,
        ], 422);
    }

    /**
     * ANULA una factura. Reemplaza al borrado para todo lo que no sea un
     * borrador sin estrenar.
     *
     * POR QUÉ ESTE ENDPOINT EXISTE
     *
     * Anular ya se podía: bastaba un `PUT /billing/invoices/{id}` con
     * `status: cancelled`, detrás de `view_billing` — un permiso de LECTURA.
     * Sin motivo, sin confirmación y sin una línea en `audit_logs`. El aviso del
     * modal de borrado incluso lo recomendaba («edítala y ponla en Cancelada»).
     *
     * Ahora es una operación con nombre propio: permiso propio, motivo
     * obligatorio, auditoría y un efecto sobre el dinero que está escrito en un
     * solo sitio (`BillingService::voidInvoice`).
     *
     * QUÉ CONSERVA: número, subtotal, impuesto, total, titular congelado,
     * ítems, fechas y el vínculo con el ticket. Lo único que cambia es el
     * estado, el saldo —a cero, que es lo que la saca de la cobranza— y el trío
     * de anulación.
     */
    public function voidInvoice(Request $request, $id)
    {
        $invoice = Invoice::findOrFail($id);

        if ($invoice->estaAnulada()) {
            return response()->json([
                'message' => "La factura {$invoice->number} ya estaba anulada.",
                'error'   => 'invoice_already_void',
                'status'  => $invoice->status,
            ], 422);
        }

        $data = $request->validate([
            'reason' => 'required|string|min:10|max:500',
        ], [
            'reason.required' => 'El motivo de la anulación es obligatorio.',
            'reason.min'      => 'El motivo debe explicar la decisión: mínimo 10 caracteres.',
            'reason.max'      => 'El motivo no puede pasar de 500 caracteres.',
        ]);

        $estadoAnterior = $invoice->status;
        $correlacion    = (string) Str::uuid();

        // La auditoría va ANTES y FUERA de la transacción del servicio, por lo
        // mismo que en la eliminación de clientes: si la anulación falla a mitad
        // de camino, el intento tiene que quedar registrado igualmente. Un
        // intento fallido de sacar una factura de las cuentas es justo lo que
        // hay que poder revisar después.
        \App\Models\AuditLog::log([
            'tenant_id'   => $invoice->tenant_id,
            'action'      => 'invoice.voided',
            'model_type'  => Invoice::class,
            'model_id'    => $invoice->id,
            'old_values'  => $invoice->only([
                'number', 'customer_id', 'customer_name', 'ticket_id',
                'total', 'balance_due', 'status', 'issue_date',
                'period_start', 'period_end', 'invoice_type',
            ]),
            'new_values'  => [
                'status'         => Invoice::STATUS_VOID,
                'balance_due'    => 0,
                'reason'         => $data['reason'],
                'correlation_id' => $correlacion,
            ],
            'description' => "Factura {$invoice->number} anulada"
                . ($invoice->ticket_id ? " (cargo del ticket #{$invoice->ticket_id})" : '')
                . ": {$data['reason']}",
        ]);

        try {
            $anulada = $this->billingService->voidInvoice(
                $invoice,
                $data['reason'],
                $request->user()?->id,
            );
        } catch (\Throwable $e) {
            \Log::error('Error al anular la factura: ' . $e->getMessage(), [
                'invoice_id'     => $invoice->id,
                'correlation_id' => $correlacion,
                'exception'      => get_class($e),
            ]);

            return response()->json([
                'message'        => 'No se pudo anular la factura: ' . $e->getMessage(),
                'correlation_id' => $correlacion,
            ], 500);
        }

        return response()->json([
            'message'        => "Factura {$anulada->number} anulada. "
                . 'Se conserva el número, los importes y el histórico. 🧾',
            'invoice'        => $anulada,
            'previous_status' => $estadoAnterior,
            'correlation_id' => $correlacion,
        ]);
    }

    // Add Items
    public function addItems(Request $request, $id)
    {
        $invoice = Invoice::findOrFail($id);

        if ($respuesta = $this->rechazarSiEstaAnulada($invoice, 'recibir ítems nuevos')) {
            return $respuesta;
        }

        $request->validate([
            'description' => 'required',
            'amount' => 'required|numeric',
        ]);

        $item = InvoiceItem::create([
            'invoice_id' => $invoice->id,
            'type' => $request->type ?? 'adjustment',
            'description' => $request->description,
            'quantity' => $request->quantity ?? 1,
            'unit_price' => $request->unit_price ?? $request->amount,
            'amount' => $request->amount
        ]);

        // Recalculate totals
        $invoice->subtotal += $item->amount;
        $invoice->total = $invoice->subtotal;
        $invoice->balance_due += $item->amount;
        $invoice->save();

        return response()->json($invoice->load('items'));
    }

    // Register Payment
    public function registerPayment(Request $request)
    {
        $request->validate([
            // KAN-110: acotado al tenant de la sesion. Con `exists:users,id` a
            // secas, un `customer_id` de otro ISP pasaba la validacion y el pago
            // se creaba a nombre de un cliente ajeno.
            'customer_id' => ['required', 'integer', $this->tenantCustomerRule($request)],
            'amount' => 'required|numeric|min:0.01',
            'payment_date' => 'required|date',
            // Forma de pago del catálogo por id (KAN-109). `method` como texto
            // sigue valiendo para los clientes que aún no mandan el id.
            'payment_method_id' => ['nullable', 'integer', $this->tenantPaymentMethodRule($request)],
            'method' => 'required_without:payment_method_id|nullable|string|max:255',
            // KAN-128 · clave de idempotencia que genera la pantalla al abrir
            // el formulario. Opcional: los clientes que no la mandan siguen
            // funcionando como antes, sólo que sin protección contra el reenvío.
            'client_request_id' => 'nullable|string|max:64',
            // El cajero vio el aviso de posible duplicado y registra igual.
            'confirm_duplicate' => 'sometimes|boolean',
        ], [
            'customer_id.exists' => 'El cliente no pertenece a este operador.',
        ]);

        // Stamp the staff user who registered the payment (from the auth token,
        // never trusting a client-supplied value).
        $data = $request->all();
        $data['created_by'] = $request->user()?->id;

        // KAN-110 · EL TENANT SALE DE LA SESION, NUNCA DEL CUERPO.
        //
        // `$request->all()` arrastra el `tenant_id` que mande el cliente, y el
        // hook `creating` de BelongsToTenant no lo corrige: solo rellena cuando
        // viene vacio, y aqui venia lleno. Resultado: un usuario con
        // `view_billing` podia crear un pago en otro ISP con solo cambiar ese
        // campo del cuerpo.
        //
        // Se sella, no se rechaza. `RegisterPayment.vue` SI manda `tenant_id`
        // —lo toma de la sesion, asi que siempre coincide—, y devolver 422 por
        // un valor que el propio frontend envia romperia el contrato de las
        // peticiones legitimas. Sobrescribirlo deja el pago siempre en el tenant
        // correcto y no rompe a nadie.
        $data['tenant_id'] = $this->sellarTenant($request, $data['tenant_id'] ?? null);

        // Ata el pago con su intento de reconexión y con las dos entradas que
        // dejan en audit_logs, para poder reconstruir el caso entero después.
        $correlacion = (string) Str::uuid();
        $data['correlation_id'] = $correlacion;
        $data['source']         = 'payment';

        // KAN-128 · Un reenvío con la misma clave devuelve el pago guardado, y
        // un pago que parece el mismo dinero se avisa antes de entrar. Ver
        // BillingService::registerPaymentOnce() para el orden y la carrera.
        try {
            [$payment, $created] = $this->billingService->registerPaymentOnce(
                $data,
                $request->boolean('confirm_duplicate')
            );
        } catch (PossibleDuplicatePaymentException $e) {
            return response()->json([
                'code'           => 'possible_duplicate',
                'message'        => $e->getMessage(),
                'existing'       => $this->duplicateSummary($e->existing),
                'window_minutes' => BillingService::DUPLICATE_WINDOW_MINUTES,
                'correlation_id' => $correlacion,
            ], 409);
        } catch (PaymentRequestKeyMismatchException $e) {
            return response()->json([
                'code'           => 'request_key_mismatch',
                'message'        => $e->getMessage(),
                'existing'       => [
                    'id'           => $e->existing->id,
                    'amount'       => $e->existing->amount,
                    'payment_date' => $e->existing->payment_date?->toDateString(),
                    'reference'    => $e->existing->reference,
                ],
                'correlation_id' => $correlacion,
            ], 422);
        } catch (\InvalidArgumentException $e) {
            // Forma de pago de otro tenant que se coló por un tenant_id del
            // cuerpo distinto al de la sesión: es un dato inválido, no un fallo.
            return response()->json(['message' => $e->getMessage()], 422);
        } catch (\Throwable $e) {
            \Log::error('Error al registrar pago: ' . $e->getMessage(), [
                'customer_id'    => $data['customer_id'] ?? null,
                'amount'         => $data['amount'] ?? null,
                'correlation_id' => $correlacion,
                'exception'      => get_class($e),
            ]);
            return response()->json([
                'message'        => 'No se pudo registrar el pago: ' . $e->getMessage(),
                'correlation_id' => $correlacion,
            ], 500);
        }

        // `reactivation` sale del servicio (no es una columna): le dice al cajero
        // si el cliente estaba cortado y CÓMO terminó la reconexión. Se agrega
        // como clave suelta del JSON para no tocar la forma que ya consume el
        // front (allocations, creator, …).
        //
        // El pago ya está guardado y no se revierte pase lo que pase con el
        // equipo: por eso sigue siendo 201, y el problema del router viaja
        // dentro del cuerpo en lugar de convertirse en un error HTTP que haría
        // creer al cajero que el pago no entró.
        //
        // En una repetición (`replayed`) NO se vuelve a llamar a la reconexión:
        // la petición original ya la lanzó y quizá siga corriendo. Lo que se
        // devuelve es una lectura de cómo quedó, sin red y sin SSH.
        $reactivation = $created
            ? $payment->reactivation
            : $this->billingService->reconnectionSnapshotFor($payment);

        $body = $payment->load(['allocations', 'creator:id,name,user_name,user_lastname'])->toArray();
        $body['reactivation']   = $reactivation;
        $body['correlation_id'] = $correlacion;
        $body['replayed']       = !$created;

        // El botón de reintento sólo existe para quien puede ejecutarlo. Se
        // decide en el servidor: que el front lo esconda no es una protección.
        $body['reactivation']['can_retry'] = ($reactivation['pending'] ?? false)
            && (bool) $request->user()?->hasPermission(Permissions::EXECUTE_MASS_ACTIONS);

        if (!$created) {
            $body['message'] = 'Este pago ya estaba registrado: no se cobró otra vez.';
        }

        return response()->json($body, $created ? 201 : 200);
    }

    /**
     * ¿Cómo va la reconexión de este pago? (KAN-128, parte B)
     *
     * Para el pago que se guardó mientras el router seguía sin contestar: la
     * pantalla pregunta aquí en vez de recargar a ciegas. Sólo lee la base: ni
     * red, ni SSH, ni escrituras. El scope de tenant de Payment hace el 404.
     */
    public function paymentReconnection(Request $request, int $id)
    {
        $status = $this->billingService->reconnectionSnapshotFor(Payment::findOrFail($id));

        $status['can_retry'] = $status['pending']
            && (bool) $request->user()?->hasPermission(Permissions::EXECUTE_MASS_ACTIONS);

        return response()->json($status);
    }

    /**
     * Lo que el cajero necesita ver para decidir si es el mismo dinero: cuánto,
     * de qué fecha, con qué comprobante, quién y cuándo lo registró.
     */
    private function duplicateSummary(Payment $payment): array
    {
        $creator = $payment->creator;

        return [
            'id'           => $payment->id,
            'amount'       => $payment->amount,
            'payment_date' => $payment->payment_date?->toDateString(),
            'reference'    => $payment->reference,
            'created_at'   => $payment->created_at?->toIso8601String(),
            'creator'      => $creator ? [
                'id'            => $creator->id,
                'name'          => $creator->name,
                'user_name'     => $creator->user_name,
                'user_lastname' => $creator->user_lastname,
            ] : null,
        ];
    }

    /**
     * Reintento manual de la reconexión de UN cliente.
     *
     * Existe aparte del reintento de `suspension-logs/{id}` porque el caso que
     * motivó todo esto —cliente sin router asignado— no tiene fila con equipo
     * que reintentar: el operador arregla la ficha y quiere reintentar por
     * CLIENTE, no por log.
     *
     * Protegido por `execute_mass_actions`, que es el permiso con el que ya se
     * operan los cortes y reconexiones fallidas. Registrar pagos NO alcanza:
     * cobrar en el mostrador y escribir en un RouterBoard son atribuciones
     * distintas.
     */
    public function retryReconnection(Request $request, int $customerId)
    {
        $tenantId = $request->user()?->tenant_id;

        // Aislamiento por sede: un operador sólo reintenta sobre clientes de su
        // tenant. Se resuelve contra users, que es donde vive el tenant_id del
        // cliente, y un cliente de otra sede es indistinguible de uno que no
        // existe.
        $customer = \App\Models\User::where('id', $customerId)
            ->when($tenantId, fn ($q) => $q->where('tenant_id', $tenantId))
            ->firstOrFail();

        $profile = \App\Models\CustomerProfile::where('user_id', $customer->id)->firstOrFail();

        $correlacion = (string) Str::uuid();

        // Un servicio, una reconexión a la vez. Si ya hay una corriendo (doble
        // click, o el pago todavía resolviendo), NO se lanza otra: dos procesos
        // escribiendo la misma lista del RouterBoard es la carrera que produce
        // falsos positivos.
        // Dos candados: éste frena el doble clic; el de ReconnectionLock dice si
        // el pago, el reconciliador u otra pantalla ya están con este cliente.
        $lock = Cache::lock("reconnect-retry-{$customer->id}", 60);
        if (\App\Support\ReconnectionLock::busy($customer->id) || !$lock->get()) {
            return response()->json([
                'message'        => 'Ya hay una reconexión en curso para este cliente. Espera a que termine.',
                'correlation_id' => $correlacion,
            ], 409);
        }

        try {
            $outcome = $this->billingService->attemptReconnection($profile, [
                'source'         => 'retry',
                'correlation_id' => $correlacion,
                'actor_id'       => $request->user()?->id,
            ]);
        } finally {
            $lock->release();
        }

        \App\Models\AuditLog::log([
            'tenant_id'   => $tenantId,
            'user_id'     => $request->user()?->id,
            'action'      => 'reconnection.retried',
            'model_type'  => \App\Models\CustomerProfile::class,
            'model_id'    => $profile->id,
            'new_values'  => [
                'customer_id'    => $customer->id,
                'outcome'        => $outcome,
                'source'         => 'retry',
                'correlation_id' => $correlacion,
            ],
            'description' => 'Reintento manual de reconexión: '
                . \App\Support\ReconnectionOutcome::label($outcome),
        ]);

        return response()->json(array_merge(
            \App\Support\ReconnectionOutcome::describe($outcome),
            [
                'reconnected'    => $outcome === \App\Support\ReconnectionOutcome::REACTIVADO_AUTOMATICAMENTE,
                'correlation_id' => $correlacion,
            ]
        ));
    }

    // Update Payment
    public function updatePayment(Request $request, $id)
    {
        $payment = Payment::findOrFail($id);

        $data = $request->validate([
            'amount'       => 'sometimes|numeric|min:0.01',
            'payment_date' => 'sometimes|date',
            // Vacío o nulo = no tocar la forma de pago: es lo que manda un
            // select abierto sin selección, y no puede borrar el dato (KAN-109).
            'method'            => 'sometimes|nullable|string|max:255',
            'payment_method_id' => ['sometimes', 'nullable', 'integer', $this->tenantPaymentMethodRule($request)],
            'reference'    => 'nullable|string|max:255',
            'notes'        => 'nullable|string',
        ]);

        $payment = $this->billingService->updatePayment($payment, $data);

        return response()->json($payment->load(['allocations', 'paymentMethod:id,name,is_active']));
    }

    // Delete Payment
    public function deletePayment($id)
    {
        $payment = Payment::findOrFail($id);
        $this->billingService->deletePayment($payment);
        return response()->json(['message' => 'Pago eliminado correctamente.']);
    }

    // Create standalone additional charge (not linked to a ticket)
    public function storeAdditionalCharge(Request $request)
    {
        $data = $request->validate([
            'customer_id'         => 'required|exists:users,id',
            'items'               => 'required|array|min:1',
            'items.*.description' => 'required|string|max:255',
            'items.*.quantity'    => 'required|numeric|min:0.01',
            'items.*.unit'        => 'nullable|string|max:30',
            'items.*.unit_price'  => 'required|numeric|min:0',
            'items.*.type'        => 'nullable|string|max:50',
            'due_date'            => 'nullable|date',
            'notes'               => 'nullable|string',
            // Cargo de equipos, de TV, de reconexión... el operador elige del
            // catálogo; 'additional' sigue siendo el valor por defecto.
            'invoice_type'        => ['nullable', 'string', 'max:50', $this->invoiceTypeRule($request)],
        ]);

        $tenantId = $request->user()?->tenant_id;

        try {
            $invoice = $this->billingService->generateServiceChargeInvoice([
                'tenant_id'    => $tenantId,
                'customer_id'  => $data['customer_id'],
                'invoice_type' => $data['invoice_type'] ?? Invoice::TYPE_ADDITIONAL,
                'items'        => $data['items'],
                'due_date'     => $data['due_date'] ?? null,
                'notes'        => $data['notes'] ?? null,
            ]);

            return response()->json([
                'message' => 'Cargo adicional generado correctamente. ✅',
                'invoice' => $invoice,
            ], 201);
        } catch (\Exception $e) {
            \Log::error('Error generating additional charge: ' . $e->getMessage());
            return response()->json([
                'message' => 'Error al generar el cargo adicional.',
                'error'   => $e->getMessage(),
            ], 500);
        }
    }

    /**
     * Regla de validación del tipo de factura: tiene que existir en el catálogo
     * del tenant (tipo del sistema o propio) y estar activo. Se rechaza el slug
     * de otro tenant, que si no permitiría etiquetar facturas con tipos ajenos.
     */
    /**
     * La forma de pago tiene que ser del catálogo del tenant de la sesión.
     * Sin esto, un id de otro ISP pasaría la validación con un `exists` plano.
     */
    /**
     * KAN-110 · El cliente tiene que ser de QUIEN registra el pago.
     *
     * Acota el `exists` en la misma consulta, sin un segundo viaje a la base y
     * sin poder olvidarse. Es el mismo patron que `tenantPaymentMethodRule`,
     * que el KAN-109 introdujo para la forma de pago.
     */
    private function tenantCustomerRule(Request $request): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('users', 'id')
            ->where('tenant_id', (int) $request->user()?->tenant_id);
    }

    /**
     * KAN-110 · Devuelve SIEMPRE el tenant de la sesion, y deja rastro si el
     * cuerpo traia otro.
     *
     * No se rechaza la peticion: el frontend manda `tenant_id` de forma
     * legitima —lo toma de la sesion— y un 422 por ese campo romperia el
     * contrato. Pero un valor DISTINTO al de la sesion no es un descuido del
     * formulario: o alguien manipulo la peticion, o un cliente quedo con un
     * tenant viejo en memoria. Las dos cosas merecen quedar escritas.
     */
    private function sellarTenant(Request $request, $tenantDelCuerpo): ?int
    {
        $tenantDeLaSesion = $request->user()?->tenant_id;

        if ($tenantDelCuerpo !== null && (int) $tenantDelCuerpo !== (int) $tenantDeLaSesion) {
            \Log::warning('Se ignoro un tenant_id del cuerpo distinto al de la sesion', [
                'ruta'              => $request->path(),
                'tenant_sesion'     => $tenantDeLaSesion,
                'tenant_recibido'   => $tenantDelCuerpo,
                'usuario'           => $request->user()?->id,
                'ip'                => $request->realIp(),
            ]);
        }

        return $tenantDeLaSesion === null ? null : (int) $tenantDeLaSesion;
    }

    private function tenantPaymentMethodRule(Request $request): \Illuminate\Validation\Rules\Exists
    {
        return \Illuminate\Validation\Rule::exists('payment_methods', 'id')
            ->where('tenant_id', (int) $request->user()?->tenant_id);
    }

    private function invoiceTypeRule(Request $request): \Closure
    {
        $tenantId = $request->user()?->tenant_id;

        return function (string $attribute, $value, \Closure $fail) use ($tenantId) {
            if ($value === null || $value === '') {
                return;
            }

            if (!\App\Models\InvoiceType::isUsableSlug($value, $tenantId ? (int) $tenantId : null)) {
                $fail('El tipo de factura seleccionado no existe o está inactivo.');
            }
        };
    }

    // PDF Download
    public function downloadPdf($id)
    {
        $invoice = Invoice::with(['customer.customerProfile', 'items', 'tenant', 'ticket'])->findOrFail($id);

        $pdf = $this->templateRenderer->renderInvoice($invoice);
        return $pdf->download('Invoice-' . $invoice->number . '.pdf');
    }

    // Run Monthly Generation (Admin)
    public function runMonthlyGeneration(Request $request)
    {
        $period = $request->input('period'); // YYYY-MM
        $count = $this->billingService->generateMonthlyInvoices($period);

        // Sólo el número: la corrida recorre TODOS los tenants y el detalle
        // (clientes, mensajes) de los demás no es de quien la dispara. El
        // detalle está en el log y en billing_action_logs.
        $errors = count($this->billingService->lastRunFailures());

        return response()->json([
            'message' => "Generated $count invoices." . ($errors ? " {$errors} error(s); see billing_action_logs." : ''),
            'errors'  => $errors,
        ]);
    }

    // Adjust customer credit balance (manual correction)
    public function updateCreditBalance(Request $request, $customerId)
    {
        $data = $request->validate([
            'credit_balance' => 'required|numeric|min:0',
            'reason'         => 'nullable|string|max:255',
        ]);

        $customer = \App\Models\CustomerProfile::where('user_id', $customerId)->firstOrFail();
        $previous = (float) $customer->credit_balance;

        // El ajuste entra por el libro de movimientos: queda con autor, motivo y
        // saldo resultante. Antes solo se escribía a un Log::info de archivo,
        // que en producción rota y se pierde — es decir, tocar el saldo a mano
        // era la única operación de plata que no dejaba rastro recuperable.
        \App\Models\CustomerCredit::adjust(
            (int) $customerId,
            (float) $data['credit_balance'],
            $previous,
            $data['reason'] ?? null
        );

        $customer->refresh();

        return response()->json([
            'credit_balance' => (float) $customer->credit_balance,
            'previous'       => $previous,
        ]);
    }

    // Customer Balance
    public function getCustomerBalance($customerId)
    {
        $balance       = (float) Invoice::where('customer_id', $customerId)->sum('balance_due');
        $customer      = \App\Models\CustomerProfile::where('user_id', $customerId)->first();
        $creditBalance = $customer ? (float) $customer->credit_balance : 0;
        $netBalance    = max(0, $balance - $creditBalance);

        // Saldo arrastrado: abonos parciales que cerraron su factura y todavía
        // no los ha cobrado ninguna factura nueva. NO se suma al saldo por
        // cobrar de hoy (el cliente no lo debe aún), pero el cajero tiene que
        // verlo: es plata que le va a llegar en la próxima factura.
        $pendingCarryover = \App\Models\InvoiceCarryover::pendingTotalFor((int) $customerId);

        // Cuotas de instalación que esperan la mensualidad: una por factura.
        // Aparte del arrastre porque NO se suman todas a la próxima factura.
        $pendingInstallments = \App\Models\InvoiceCarryover::pendingInstallmentsFor((int) $customerId);

        // Estado de corte: el cajero tiene que saber ANTES de cobrar que el
        // cliente está suspendido, y que registrar el pago lo va a reconectar.
        $suspension = $this->billingService->suspensionStatusFor((int) $customerId);

        return response()->json([
            'balance'          => $balance,
            'credit_balance'   => $creditBalance,
            'net_balance'      => $netBalance,
            'carryover_balance'=> $pendingCarryover,
            'installments_balance' => $pendingInstallments['amount'],
            'installments_pending' => $pendingInstallments['count'],
            'suspension'       => $suspension,
        ]);
    }

    /**
     * Listado de recaudos: búsqueda general + filtros específicos por columna,
     * ordenamiento y paginación real.
     *
     * Antes solo existía `search` y el frontend nunca mandaba `page`, así que la
     * vista se quedaba clavada en los 10 recaudos más recientes: el resto solo
     * aparecía escribiendo en el buscador. Ahora se filtra por fecha, cliente,
     * monto, método, referencia y quién lo registró, y se recorren todas las
     * páginas.
     */
    public function getPayments(Request $request)
    {
        $f     = $this->validatedPaymentFilters($request);
        $query = $this->filteredPaymentsQuery($request, $f);

        $sortBy  = $f['sort_by'] ?? 'payment_date';
        $sortDir = $f['sort_dir'] ?? 'desc';

        // Agregados del listado, misma convención que Gastos y Facturación.
        //
        // Aquí NO se excluye ningún estado: a diferencia de facturas y gastos,
        // un recaudo no se anula — se elimina, y al eliminarlo se revierten sus
        // asignaciones (`deletePayment`). Lo que está en la tabla es dinero
        // efectivamente recibido.
        $summaryQuery = clone $query;

        $paginator = $query->orderBy($sortBy, $sortDir)
            ->orderBy('id', 'desc') // desempate estable entre páginas
            ->paginate($f['per_page'] ?? 15)
            ->withQueryString();

        return response()->json($paginator->toArray() + [
            'summary' => [
                'total' => (float) (clone $summaryQuery)->sum('amount'),
                'count' => (clone $summaryQuery)->count(),
            ],
        ]);
    }

    /** Reglas de los filtros de recaudos, compartidas por el listado y la exportación. */
    private function validatedPaymentFilters(Request $request): array
    {
        return $request->validate([
            'search'        => 'nullable|string|max:255',
            'customer'      => 'nullable|string|max:255',
            'customer_id'   => 'nullable|integer',
            'reference'     => 'nullable|string|max:255',
            // Texto exacto con que se registró el pago. Se mantiene por
            // compatibilidad; la pantalla filtra por payment_method_id.
            'method'        => 'nullable|string|max:255',
            'payment_method_id' => 'nullable|integer',
            'registered_by' => 'nullable|string|max:255',
            'invoice'       => 'nullable|string|max:100',
            'date_from'     => 'nullable|date',
            'date_to'       => 'nullable|date',
            'amount_min'    => 'nullable|numeric',
            'amount_max'    => 'nullable|numeric',
            'sort_by'       => 'nullable|in:payment_date,amount,method,reference,created_at',
            'sort_dir'      => 'nullable|in:asc,desc',
            'per_page'      => 'nullable|integer|min:1|max:200',
        ]);
    }

    /**
     * Consulta de recaudos con los filtros aplicados, SIN orden ni paginación.
     * Compartida por el listado y la exportación para que el CSV no pueda
     * divergir de lo que el usuario ve en pantalla.
     */
    private function filteredPaymentsQuery(Request $request, array $f)
    {
        // Sólo las columnas que pinta la tabla: `users` y `customer_profile`
        // tienen decenas de campos y traerlos enteros multiplicaba el peso de la
        // respuesta, sobre todo con per_page alto.
        $query = Payment::query()->with([
            'customer:id,user_name,email',
            'customer.customerProfile:user_id,name,last_name',
            'allocations:id,payment_id,invoice_id,amount',
            'allocations.invoice:id,number,invoice_type',
            'creator:id,name,user_name,user_lastname',
            'paymentMethod:id,name,is_active',
        ]);

        // Búsqueda general: referencia o cliente.
        if (!empty($f['search'])) {
            $search = $f['search'];
            $query->where(function ($q) use ($search) {
                $q->whereLike('reference', $search)
                    ->orWhereHas('customer', fn ($cq) => $this->applyCustomerSearch($cq, $search));
            });
        }

        // ── Filtros específicos por columna ───────────────────────────────────
        if (!empty($f['customer'])) {
            $query->whereHas('customer', fn ($cq) => $this->applyCustomerSearch($cq, $f['customer']));
        }

        if (!empty($f['customer_id'])) {
            $query->where('customer_id', $f['customer_id']);
        }

        if (!empty($f['reference'])) {
            $query->whereLike('reference', $f['reference']);
        }

        // Por id y no por nombre: el nombre del catálogo se puede cambiar y
        // los pagos anteriores al cambio guardan el nombre viejo (KAN-109). El
        // global scope de Payment ya acota al tenant, así que un id ajeno
        // simplemente no encuentra nada.
        if (!empty($f['payment_method_id'])) {
            $query->where('payment_method_id', $f['payment_method_id']);
        }

        if (!empty($f['method'])) {
            $query->where('method', $f['method']);
        }

        // Columna "Facturas afectadas": número de alguna factura cubierta por
        // el recaudo.
        if (!empty($f['invoice'])) {
            $invoice = $f['invoice'];
            $query->whereHas('allocations.invoice', fn ($iq) => $iq->whereLike('number', $invoice));
        }

        if (!empty($f['date_from'])) {
            $query->whereDate('payment_date', '>=', $f['date_from']);
        }

        if (!empty($f['date_to'])) {
            $query->whereDate('payment_date', '<=', $f['date_to']);
        }

        // Ojo: 0 es un monto válido, por eso aquí sí se usa isset y no !empty.
        if (isset($f['amount_min'])) {
            $query->where('amount', '>=', $f['amount_min']);
        }

        if (isset($f['amount_max'])) {
            $query->where('amount', '<=', $f['amount_max']);
        }

        // Quién registró el recaudo. Los pagos automáticos (facturación de
        // instalación, etc.) no tienen creator: se filtran con "sistema".
        if (!empty($f['registered_by'])) {
            $registeredBy = trim($f['registered_by']);
            if (in_array(mb_strtolower($registeredBy), ['sistema', 'system', 'automatico', 'automático'], true)) {
                $query->whereNull('created_by');
            } else {
                $query->whereHas('creator', function ($uq) use ($registeredBy) {
                    $uq->where(function ($q) use ($registeredBy) {
                        $q->whereLike('user_name', $registeredBy)
                            ->orWhereLike('user_lastname', $registeredBy)
                            ->orWhereLike('name', $registeredBy)
                            ->orWhereLike("COALESCE(user_name, '') || ' ' || COALESCE(user_lastname, '')", $registeredBy);
                    });
                });
            }
        }

        // SECURITY FIX (OWASP A01): el tenant SIEMPRE sale del usuario
        // autenticado. Aceptarlo por query param permitía ver los recaudos de
        // otro tenant (y un `tenant=` vacío dejaba la lista en blanco).
        $tenantId = $request->user()?->tenant_id;
        if ($tenantId) {
            $query->where('tenant_id', $tenantId);
        }

        return $query;
    }

    /**
     * Filtro de cliente reutilizado por la búsqueda general y por el filtro
     * específico "Cliente": nombre, apellido, nombre completo, cédula, usuario
     * o correo. El nombre completo va concatenado porque buscar "Juan Pérez"
     * no coincide con ninguna columna por separado.
     */
    private function applyCustomerSearch($query, string $term)
    {
        return $query->where(function ($cq) use ($term) {
            $cq->whereLike('user_name', $term)
                ->orWhereLike('email', $term)
                ->orWhereHas('customerProfile', function ($cpq) use ($term) {
                    $cpq->whereLike('name', $term)
                        ->orWhereLike('last_name', $term)
                        ->orWhereLike('cedula', $term)
                        ->orWhereLike("COALESCE(customer_profile.name, '') || ' ' || COALESCE(customer_profile.last_name, '')", $term);
                });
        });
    }

    /**
     * Panel de Finanzas.
     *
     * Las cifras son de UN MES, salvo la cartera. La distinción no es cosmética:
     * facturado, recaudado y gastos son **flujo** y sólo significan algo dentro
     * de un periodo, mientras que el pendiente es un **saldo** — lo que te deben
     * es todo lo que te deben, y recortarlo al mes escondería precisamente la
     * mora vieja, que es la que duele. Antes el panel no filtraba nada y las
     * cuatro tarjetas eran el acumulado histórico del ISP.
     *
     * Tres exclusiones que antes faltaban y movían los números:
     *  - facturas `void`/`cancelled`: inflaban lo facturado sin aportar pagos, y
     *    por tanto hundían la tasa de cobro. El listado de facturas ya las
     *    excluía, así que el panel y el listado no cuadraban entre sí.
     *  - pagos `void`: sumaban plata que se había anulado.
     *  - gastos `anulado`.
     */
    public function getStats(Request $request)
    {
        // El tenant sale del usuario autenticado, NUNCA del query param: antes
        // llegaba como `?tenant=`, así que cualquiera con view_billing podía
        // pedir las finanzas de otra empresa cambiando un número en la URL.
        $tenantId = $request->user()?->tenant_id;
        abort_if(!$tenantId, 403, 'No autorizado.');

        $data = $request->validate([
            'month' => 'nullable|date_format:Y-m',
        ]);

        $start = empty($data['month'])
            ? Carbon::now()->startOfMonth()
            : Carbon::createFromFormat('Y-m', $data['month'])->startOfMonth();
        $end = $start->copy()->endOfMonth();

        $totalInvoiced = (float) Invoice::where('tenant_id', $tenantId)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->whereBetween('issue_date', [$start, $end])
            ->sum('total');

        $totalPaid = (float) Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('payment_date', [$start, $end])
            ->sum('amount');

        // La cartera es acumulada a propósito (ver el docblock).
        $totalPending = (float) Invoice::where('tenant_id', $tenantId)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->sum('balance_due');

        $canSeeExpenses = $this->userCanViewExpenses($request);
        $totalExpenses = $canSeeExpenses
            ? (float) Expense::where('tenant_id', $tenantId)
                ->where('status', Expense::STATUS_ACTIVE)
                ->whereBetween('expense_date', [$start, $end])
                ->sum('amount')
            : null;

        $recentInvoices = Invoice::where('tenant_id', $tenantId)
            ->whereNotIn('status', ['void', 'cancelled'])
            ->whereBetween('issue_date', [$start, $end])
            ->with('customer.customerProfile')
            ->orderBy('created_at', 'desc')->limit(5)->get();

        $recentPayments = Payment::where('tenant_id', $tenantId)
            ->where('status', 'completed')
            ->whereBetween('payment_date', [$start, $end])
            ->with(['customer.customerProfile', 'paymentMethod:id,name'])
            ->orderBy('created_at', 'desc')->limit(5)->get();

        return response()->json([
            'period' => [
                'month' => $start->format('Y-m'),
                'label' => $this->monthLabel($start),
                'start' => $start->toDateString(),
                'end'   => $end->toDateString(),
                'is_current_month' => $start->isSameMonth(Carbon::now()),
            ],
            'summary' => [
                'total_invoiced' => $totalInvoiced,
                'total_paid'     => $totalPaid,
                'total_expenses' => $totalExpenses,
                // Balance de CAJA: lo que entró menos lo que salió. No es
                // facturado − gastos (causación), porque una factura emitida y
                // no pagada no sirve para cubrir la nómina.
                'balance'        => $canSeeExpenses ? round($totalPaid - $totalExpenses, 2) : null,
                'total_pending'  => $totalPending,
                'collection_rate' => $this->collectionRate($tenantId, $start, $end, $totalInvoiced),
                'can_view_expenses' => $canSeeExpenses,
            ],
            'recent_invoices' => $recentInvoices,
            'recent_payments' => $recentPayments,
            'currency' => '$'
        ]);
    }

    /**
     * Qué porcentaje de LO FACTURADO EN EL MES está pagado.
     *
     * Se mide contra los pagos imputados a esas facturas (`payment_allocations`),
     * no contra el total recaudado en el mes: si se cobra mora vieja, ese dinero
     * pertenece a facturas de meses anteriores y meterlo aquí daría tasas por
     * encima del 100% que no significan nada.
     */
    private function collectionRate(int $tenantId, Carbon $start, Carbon $end, float $totalInvoiced): float
    {
        if ($totalInvoiced <= 0) {
            return 0;
        }

        $collected = (float) DB::table('payment_allocations')
            ->join('invoices', 'invoices.id', '=', 'payment_allocations.invoice_id')
            ->join('payments', 'payments.id', '=', 'payment_allocations.payment_id')
            ->where('invoices.tenant_id', $tenantId)
            ->whereNotIn('invoices.status', ['void', 'cancelled'])
            ->whereBetween('invoices.issue_date', [$start, $end])
            ->where('payments.status', 'completed')
            ->sum('payment_allocations.amount');

        return round(($collected / $totalInvoiced) * 100, 2);
    }

    /**
     * Los gastos son de otro permiso (`view_expenses`): el rol Contabilidad los
     * ve y un rol sólo-facturación no. Devolver null en vez de 0 permite que el
     * panel esconda las tarjetas en vez de mostrar un balance falso.
     */
    private function userCanViewExpenses(Request $request): bool
    {
        $user = $request->user();

        if ((int) $user->role_id === 1) {
            return true;
        }

        $user->loadMissing('role');

        return $user->role?->hasPermission(Permissions::VIEW_EXPENSES) ?? false;
    }

    /** "Agosto 2026" — Carbon no localiza los meses sin configurar el locale. */
    private function monthLabel(Carbon $date): string
    {
        $months = [
            1 => 'Enero', 'Febrero', 'Marzo', 'Abril', 'Mayo', 'Junio',
            'Julio', 'Agosto', 'Septiembre', 'Octubre', 'Noviembre', 'Diciembre',
        ];

        return $months[$date->month] . ' ' . $date->year;
    }

    // Process Overdue Invoices (Admin) — legacy endpoint
    public function processOverdue(Request $request)
    {
        $suspensionService = app(OverdueSuspensionService::class);
        $stats = $suspensionService->processOverdueInvoices();

        return response()->json([
            'message' => 'Overdue processing complete',
            'stats' => $stats,
        ]);
    }

    // ─── Billing Configs ─────────────────────────────────────────────────────

    /**
     * Configuraciones de facturación del tenant de la sesión (KAN-121).
     *
     * `Billing` no lleva scope de tenant (P-RLS-2 / KAN-42), así que sin este
     * filtro el listado devolvía las de TODOS los ISP, y el PUT dejaba
     * modificar la de otro — días de facturación y de corte incluidos.
     *
     * No basta con `tenant_id`: las filas anteriores a que RouterController lo
     * poblara pueden tenerlo en NULL y siguen en uso. Esas se reconocen por el
     * router que las referencia, que sí es del tenant.
     */
    private function tenantBillingConfigs(Request $request)
    {
        $tenantId = $request->user()?->tenant_id;

        return Billing::query()->where(function ($q) use ($tenantId) {
            $q->where('tenant_id', $tenantId)
                ->orWhere(function ($legacy) use ($tenantId) {
                    $legacy->whereNull('tenant_id')
                        ->whereHas('routers', fn ($r) => $r->where('tenant_id', $tenantId));
                });
        });
    }

    // List the tenant's billing configs with their associated routers
    public function getBillingConfigs(Request $request)
    {
        $configs = $this->tenantBillingConfigs($request)
            ->with('routers:id,name,cut_type_id,billing_router_id')
            ->with('routers.cutType:id,name')
            ->get();

        return response()->json($configs);
    }

    // Update a billing config (cut_day, cut_time, overdue_invoices, etc.)
    public function updateBillingConfig(Request $request, $id)
    {
        // Otro tenant → 404, igual que un id inexistente (KAN-121).
        $billing = $this->tenantBillingConfigs($request)->findOrFail($id);

        $validated = $request->validate([
            'create_invoice' => 'nullable|date',
            'create_invoice_time' => 'nullable|date_format:H:i,H:i:s',
            'payment_day' => 'nullable|date',
            'payment_reminder' => 'nullable|date',
            'payment_reminder_time' => 'nullable|date_format:H:i,H:i:s',
            'payment_reminder_enabled' => 'nullable|boolean',
            'cut_day' => 'nullable|date',
            'cut_time' => 'nullable|date_format:H:i,H:i:s',
            'overdue_invoices' => 'nullable|integer|min:1',
            // Margen del tope de facturación (null = sin tope, se factura siempre).
            'stop_invoicing_extra' => 'nullable|integer|min:0|max:60',
            'billing_mode' => 'nullable|in:anticipado,vencido',
            'notification_type' => 'nullable|in:email,whatsapp,both,none',
            'notificar_wpp' => 'nullable|boolean',
            'comments' => 'nullable|string',
        ]);

        $billing->update($validated);

        return response()->json($billing->fresh()->load('routers'));
    }

    // Trigger auto-cut manually (optionally scoped to one router)
    public function runAutoCut(Request $request)
    {
        $request->validate([
            'router_id' => 'nullable|integer|exists:router,id',
        ]);

        $suspensionService = app(OverdueSuspensionService::class);
        $stats = $suspensionService->processOverdueInvoices($request->input('router_id'));

        return response()->json([
            'message' => 'Corte automático ejecutado',
            'stats' => $stats,
        ]);
    }
}

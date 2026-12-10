<?php

use Illuminate\Support\Facades\Route;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\CustomerProfileController;
use App\Http\Controllers\CustomerDocumentController;
use App\Http\Controllers\CustomerEquipmentController;
use App\Http\Controllers\CustomerInstallationController;
use App\Http\Controllers\ProspectController;
use App\Http\Controllers\RouterController;
use App\Http\Controllers\RouterOutageController;
use App\Http\Controllers\InventoryDeviceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SectorialController;
use App\Http\Controllers\SectorialPhotoController;
use App\Http\Controllers\SectorialNoteController;
use App\Http\Controllers\SectorialHistoryController;
use App\Http\Controllers\PlanController;
use App\Http\Controllers\SupportTicketAttachmentController;
use App\Http\Controllers\TicketInterventionController;
use App\Http\Controllers\TicketLinkController;
use App\Http\Controllers\TicketMeasurementController;
use App\Http\Controllers\TicketSubjectController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\SupportStaffOptionsController;
use App\Http\Controllers\SupportCustomerController;
use App\Http\Controllers\SupportReportController;
use App\Http\Controllers\TicketEquipmentController;
use App\Http\Controllers\TenantController;
use App\Http\Controllers\SettingsController;
use App\Http\Controllers\BillingController;
use App\Http\Controllers\AuditLogController;
use App\Http\Controllers\BillingActionLogController;
use App\Http\Controllers\SuspensionActionLogController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\RegistrationController;
use App\Http\Controllers\VerificationController;
use App\Http\Controllers\PaymentReminderController;
use App\Http\Controllers\ImportController;
use App\Http\Controllers\PaymentMethodController;
use App\Http\Controllers\InvoiceTypeController;
use App\Http\Controllers\AdditionalServiceController;
use App\Http\Controllers\CustomerAdditionalServiceController;
use App\Http\Controllers\HelpCenterController;
use App\Http\Controllers\CatalogController;
use App\Http\Controllers\InventoryStockController;
use App\Http\Controllers\InventoryUnitController;
use App\Http\Controllers\InventoryProviderController;
use App\Http\Controllers\InventoryBranchController;
use App\Http\Controllers\InventoryMovementController;
use App\Http\Controllers\InstallationEquipmentController;
use App\Http\Controllers\InstallationPlanningController;
use App\Http\Controllers\ExpenseController;
use App\Http\Controllers\ExpenseCategoryController;
use App\Http\Controllers\DocumentTemplateController;
use App\Http\Controllers\ContractSignatureLinkController;
use App\Http\Controllers\PublicContractController;
use App\Http\Controllers\SaasStatusController;
use App\Http\Controllers\ApiClientController;
use App\Http\Controllers\TenantApiKeyController;
use App\Http\Controllers\Api\Partner\PartnerBillingController;
use App\Http\Controllers\Api\Partner\PartnerCustomerController;
use App\Http\Controllers\Api\Partner\PartnerEventController;
use App\Http\Controllers\Api\Partner\PartnerMetaController;
use App\Http\Controllers\Api\Partner\PartnerRouterController;
use App\Http\Controllers\Api\Partner\PartnerServiceController;
use App\Http\Controllers\Api\Partner\PartnerSupportController;

/*
|--------------------------------------------------------------------------
| PUBLIC ROUTES (No authentication required)
|--------------------------------------------------------------------------
*/
Route::post('/login', [AuthController::class, 'login']);
Route::post('/register', [RegistrationController::class, 'register']);
Route::post('/register/send-code', [RegistrationController::class, 'sendVerificationCode']);

// Email Verification
Route::get('/verify-email/{id}/{hash}', [VerificationController::class, 'verify'])
    ->middleware(['signed'])
    ->name('verification.verify');
Route::post('/verify-email/resend', [VerificationController::class, 'resend'])
    ->name('verification.resend');

// ─── FIRMA REMOTA DEL CONTRATO (sin autenticación) ───
// El token del link ES la autorización: no hay usuario del que derivar el
// tenant, y por eso PublicContractController parte SIEMPRE del link para saber
// de qué cliente habla. El throttle es por IP porque no hay nada más por lo que
// contar; el techo por link (5 intentos de verificación) vive en el modelo.
Route::middleware('throttle:public-contract')->group(function () {
    Route::get('/public/contract/{token}', [PublicContractController::class, 'show']);
    Route::post('/public/contract/{token}/verify', [PublicContractController::class, 'verify']);
    Route::post('/public/contract/{token}/sign', [PublicContractController::class, 'sign']);
});

/*
|--------------------------------------------------------------------------
| PROTECTED ROUTES (require auth:sanctum)
|--------------------------------------------------------------------------
*/
// `deny_api_clients` va en el grupo entero, no ruta por ruta: un token de la
// API pública autentica igual de bien contra CUALQUIER ruta con auth:sanctum,
// así que la barrera tiene que estar donde no se pueda olvidar al agregar un
// endpoint nuevo. Ver App\Http\Middleware\DenyApiClients.
//
// `saas_active` (KAN-126) va aquí por la misma razón: si Converza suspendió al
// ISP por falta de pago, TODO el panel responde 423 y el frontend muestra la
// pantalla de «servicio suspendido». Las únicas excepciones son las dos rutas
// de abajo con `withoutMiddleware`. Ver App\Http\Middleware\EnsureSaasServiceActive.
Route::middleware(['auth:sanctum', 'deny_api_clients', 'saas_active'])->group(function () {

    // ─── AUTH ───
    // Abierta durante la suspensión: la sesión sigue identificada.
    Route::get('/auth/me', [AuthController::class, 'me'])->withoutMiddleware('saas_active');

    // ─── ESTADO DEL SERVICIO (KAN-126) ───
    // Abierta durante la suspensión: es como la pantalla sabe si ya puede volver.
    Route::get('/saas/status', [SaasStatusController::class, 'show'])->withoutMiddleware('saas_active');

    // ─── DASHBOARD ───
    Route::get('/dashboard/stats', [DashboardController::class, 'stats']);

    // ─── ROLE CATALOG (read-only, any authenticated user) ───
    // SECURITY FIX (OWASP A01): role names + their permission sets must not
    // be exposed unauthenticated. Read stays open to any logged-in user
    // (needed for staff/role dropdowns); create/update/delete remain gated
    // by permission:manage_roles via the apiResource below.
    Route::get('/roles', [RoleController::class, 'index']);

    // ─── CUSTOMERS (custom routes before apiResource) ───
    Route::get('/customers/statistics', [CustomerProfileController::class, 'statistics'])
        ->middleware('permission:view_clients');
    Route::get('/customers/map', [CustomerProfileController::class, 'mapData'])
        ->middleware('permission:view_clients');
    Route::get('/customers/used-ips', [CustomerProfileController::class, 'usedIps'])
        ->middleware('permission:view_clients,add_clients');
    // Sólo calcula (no escribe): qué se le cobraría al cliente en sus primeros
    // meses. Lo usa el formulario de alta/edición para mostrar el prorrateo y
    // los meses de cortesía antes de guardar.
    Route::post('/customers/first-invoice-preview', [CustomerProfileController::class, 'firstInvoicePreview'])
        ->middleware('permission:view_clients,add_clients');
    Route::post('/customers/{id}/provision', [CustomerProfileController::class, 'provision'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:router-ops']);
    Route::post('/customers/bulk-provision', [CustomerProfileController::class, 'bulkProvision'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:bulk-ops']);
    // Aprovisionamiento masivo asíncrono (job en cola + polling de progreso).
    Route::post('/customers/bulk-provision-async', [CustomerProfileController::class, 'bulkProvisionAsync'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:bulk-ops']);
    Route::get('/customers/bulk-provision-status/{jobId}', [CustomerProfileController::class, 'bulkProvisionStatus'])
        ->middleware('permission:activate_deactivate_clients');
    Route::post('/customers/{id}/suspend', [CustomerProfileController::class, 'suspend'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:router-ops']);
    Route::post('/customers/{id}/activate', [CustomerProfileController::class, 'activate'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:router-ops']);

    // ─── CUSTOMER INSTALLATIONS ───
    // Instalaciones no tiene permiso propio: viaja con view_support (así lo
    // refleja también el Sidebar). Las rutas colgadas de /customers/{customer}
    // se abren además a view_clients porque la ficha del cliente las consulta
    // desde su pestaña "Instalaciones".
    Route::get('/installations', [CustomerInstallationController::class, 'all'])
        ->middleware('permission:view_support');
    Route::post('/installations', [CustomerInstallationController::class, 'createWithProspect'])
        ->middleware('permission:view_support');
    Route::get('/installations/technicians', [CustomerInstallationController::class, 'technicians'])
        ->middleware('permission:view_support');
    Route::get('/installations/customers', [CustomerInstallationController::class, 'customersForInstallation'])
        ->middleware('permission:view_support');
    // Catálogo para PLANIFICAR la orden (productos + disponibilidad agregada).
    // Sólo lectura, no reserva. Va antes de /installations/{installation}
    // para que el comodín no se lo trague como un id.
    Route::get('/installations/planning-catalog', [InstallationPlanningController::class, 'catalog'])
        ->middleware('permission:view_support');
    Route::get('/installations/{installation}', [CustomerInstallationController::class, 'show'])
        ->middleware('permission:view_support,view_clients');
    Route::put('/installations/{installation}/prospect', [CustomerInstallationController::class, 'updateProspect'])
        ->middleware('permission:view_support');
    Route::get('/customers/{customer}/installations', [CustomerInstallationController::class, 'index'])
        ->middleware('permission:view_support,view_clients');
    Route::post('/customers/{customer}/installations', [CustomerInstallationController::class, 'store'])
        ->middleware('permission:view_support,add_clients');
    Route::put('/customers/installations/{installation}', [CustomerInstallationController::class, 'update'])
        ->middleware('permission:view_support');
    Route::delete('/customers/installations/{installation}', [CustomerInstallationController::class, 'destroy'])
        ->middleware('permission:delete_installations,view_support');
    Route::put('/installations/{installation}/billing', [CustomerInstallationController::class, 'updateBilling'])
        ->middleware('permission:edit_discount');
    Route::put('/installations/{installation}/sheet', [CustomerInstallationController::class, 'saveSheet'])
        ->middleware('permission:view_support');
    Route::post('/installations/{installation}/photos', [CustomerInstallationController::class, 'uploadPhotos'])
        ->middleware('permission:view_support');
    Route::post('/installations/{installation}/sheet-preview', [CustomerInstallationController::class, 'previewSheet'])
        ->middleware('permission:view_support');
    Route::post('/installations/{installation}/sign', [CustomerInstallationController::class, 'sign'])
        ->middleware('permission:view_support');

    // Equipos y materiales de la orden. Viajan con view_support como el resto
    // de la hoja: quien puede llenar la hoja es quien descarga el inventario.
    Route::get('/installations/{installation}/equipment', [InstallationEquipmentController::class, 'index'])
        ->middleware('permission:view_support,view_clients');
    Route::get('/installations/{installation}/equipment/available', [InstallationEquipmentController::class, 'available'])
        ->middleware('permission:view_support');
    Route::post('/installations/{installation}/equipment', [InstallationEquipmentController::class, 'store'])
        ->middleware('permission:view_support');
    Route::delete('/installations/{installation}/equipment/{item}', [InstallationEquipmentController::class, 'destroy'])
        ->middleware('permission:view_support');

    // Equipos y materiales de una visita de SOPORTE. Van aquí y no en el grupo
    // `staff_profile` de más abajo por una razón operativa: ese grupo sólo deja
    // pasar los códigos de rol `admin` y `staff`, y quien carga el equipo en la
    // visita es el TÉCNICO DE CAMPO. Metidas allí, la sección existiría para
    // todos menos para quien tiene que usarla — que es exactamente el motivo
    // por el que las de instalación tampoco están dentro.
    //
    // UN SOLO PERMISO POR RUTA, Y A PROPÓSITO. `CheckPermission` tiene semántica
    // **OR**: `permission:view_support,ticket_edit` deja pasar a quien tenga
    // cualquiera de los dos, y `view_support` lo tiene todo el módulo. Gobernar
    // así una escritura significa que un permiso de LECTURA autoriza descontar
    // existencias y cambiar la custodia de un bien. Por eso aquí va
    // `ticket_equipment` a secas, en lectura y en escritura.
    //
    // La regla de qué puede tomar cada quien —lo suyo, lo del técnico asignado,
    // las bodegas sólo con permiso de inventario— la sigue aplicando
    // InventoryLedger, no la ruta: la ruta dice QUIÉN entra, el ledger dice DE
    // DÓNDE puede tomar.
    Route::get('/support/{id}/equipment', [TicketEquipmentController::class, 'index'])
        ->middleware('permission:ticket_equipment');
    Route::get('/support/{id}/equipment/available', [TicketEquipmentController::class, 'available'])
        ->middleware('permission:ticket_equipment');
    Route::post('/support/{id}/equipment', [TicketEquipmentController::class, 'store'])
        ->middleware('permission:ticket_equipment');
    // No es un borrado: escribe una REVERSA auditada y deja las dos líneas a la
    // vista. El verbo se conserva porque es el gesto de la papelera en la
    // pantalla, pero nada desaparece. Ver TicketEquipment y el § 78.
    Route::delete('/support/{id}/equipment/{item}', [TicketEquipmentController::class, 'destroy'])
        ->middleware('permission:ticket_equipment');

    // ─── PROSPECTS ───
    // El alta de cliente lee el prospecto y lo marca como convertido, así que
    // add_clients también entra además de view_support.
    Route::middleware('permission:view_support,view_clients,add_clients')->group(function () {
        Route::get('/prospects', [ProspectController::class, 'index']);
        Route::get('/prospects/{prospect}', [ProspectController::class, 'show']);
    });
    Route::middleware('permission:view_support,add_clients')->group(function () {
        Route::post('/prospects', [ProspectController::class, 'store']);
        Route::put('/prospects/{prospect}', [ProspectController::class, 'update']);
        Route::patch('/prospects/{prospect}', [ProspectController::class, 'update']);
        Route::post('/prospects/{prospect}/mark-converted', [ProspectController::class, 'markConverted']);
        Route::post('/prospects/{prospect}/installations', [CustomerInstallationController::class, 'storeForProspect']);
    });
    Route::delete('/prospects/{prospect}', [ProspectController::class, 'destroy'])
        ->middleware('permission:view_support');

    // ─── CUSTOMER EQUIPMENT (pestaña «Equipos» de la ficha, sólo lectura) ───
    // Abierta a quien ve la ficha (view_clients), al técnico (view_support) y
    // al almacenista (view_inventory): los tres necesitan saber qué tiene en casa.
    Route::get('/customers/{customer}/equipment', [CustomerEquipmentController::class, 'index'])
        ->middleware('permission:view_clients,view_support,view_inventory');

    // ─── CUSTOMER DOCUMENTS & CONTRACT ───
    Route::get('/customers/{customer}/documents', [CustomerDocumentController::class, 'index'])
        ->middleware('permission:view_clients');
    Route::post('/customers/{customer}/documents', [CustomerDocumentController::class, 'store'])
        ->middleware('permission:edit_internet_service,add_clients,view_support');
    Route::delete('/customers/documents/{document}', [CustomerDocumentController::class, 'destroy'])
        ->middleware('permission:edit_internet_service');
    Route::get('/customers/{customer}/contract-data', [CustomerDocumentController::class, 'contractData'])
        ->middleware('permission:view_clients');
    Route::post('/customers/{customer}/contract-sign', [CustomerDocumentController::class, 'signContract'])
        ->middleware('permission:edit_internet_service,add_clients');

    // Links de firma remota. Mismos permisos que firmar presencialmente: quien
    // puede generar el contrato firmado es quien puede mandarlo a firmar.
    Route::get('/customers/{customer}/contract-links', [ContractSignatureLinkController::class, 'index'])
        ->middleware('permission:view_clients');
    Route::post('/customers/{customer}/contract-links', [ContractSignatureLinkController::class, 'store'])
        ->middleware('permission:edit_internet_service,add_clients');
    Route::delete('/customers/contract-links/{link}', [ContractSignatureLinkController::class, 'destroy'])
        ->middleware('permission:edit_internet_service,add_clients');

    // ─── ROUTER MANAGEMENT ───
    // free-ips lo consulta el formulario de alta de cliente, así que add_clients
    // también entra. El resto son operaciones de infraestructura: manage_routers.
    Route::get('/routers/{router}/free-ips', [RouterController::class, 'getFreeIps'])
        ->middleware('permission:manage_routers,add_clients,view_clients');
    Route::get('/routers/{router}/vpn-script', [RouterController::class, 'generateVpnScript'])
        ->middleware('permission:manage_routers');
    Route::post('/routers/{router}/verify-vpn', [RouterController::class, 'verifyVpnConnection'])
        ->middleware(['permission:manage_routers', 'throttle:router-ops']);
    Route::get('/routers/{router}/interfaces', [RouterController::class, 'getInterfaces'])
        ->middleware('permission:manage_routers');
    Route::get('/routers/{router}/traffic', [RouterController::class, 'trafficHistory'])
        ->middleware('permission:manage_routers,view_client_traffic');
    Route::post('/routers/{router}/set-wan-interface', [RouterController::class, 'setWanInterface'])
        ->middleware('permission:manage_routers');
    Route::post('/routers/{router}/apply-block-rules', [RouterController::class, 'applyBlockRules'])
        ->middleware(['permission:activate_deactivate_clients', 'throttle:router-ops']);
    Route::get('/routers/{router}/verify-block-rules', [RouterController::class, 'verifyBlockRules'])
        ->middleware('permission:manage_routers,activate_deactivate_clients');
    Route::get('/routers/{router}/test-ssh-connection', [RouterController::class, 'testClientSshConnection'])
        ->middleware(['permission:manage_routers', 'throttle:router-ops']);
    Route::get('/routers/test-core-connection', [RouterController::class, 'testCoreConnection'])
        ->middleware(['permission:manage_routers', 'throttle:router-ops']);
    Route::post('/routers/{router}/test-secret-sync', [RouterController::class, 'testSecretSync'])
        ->middleware('permission:manage_routers');
    // SECURITY FIX (OWASP A01): the GET variant must require the same
    // permission as POST — otherwise it is a method-based authz bypass.
    Route::get('/routers/{router}/test-secret-sync', [RouterController::class, 'testSecretSync'])
        ->middleware('permission:manage_routers');
    Route::get('/routers/{router}/test-queue-sync', [RouterController::class, 'testQueueSync'])
        ->middleware('permission:manage_routers');

    // ─── FALLA MASIVA (mass outage broadcast) ───
    // Records the outage/recovery signal; Converza polls it read-only and sends.
    Route::get('/routers/{router}/outage', [RouterOutageController::class, 'show']);
    Route::post('/routers/{router}/outage/notify', [RouterOutageController::class, 'notify'])
        ->middleware('permission:manage_routers');
    Route::post('/routers/{router}/outage/resolve', [RouterOutageController::class, 'resolve'])
        ->middleware('permission:manage_routers');

    // Plan → RB engine sync (per control method)
    Route::middleware('permission:view_plans,manage_routers')->group(function () {
        Route::post('/plans/{plan}/sync-pppoe-profile', [PlanController::class, 'syncPppoeProfile']);
        Route::post('/plans/{plan}/sync-hotspot-profile', [PlanController::class, 'syncHotspotProfile']);
        Route::post('/plans/{plan}/sync-pcq-engine', [PlanController::class, 'syncPcqEngine']);
    });

    // ─── BILLING ───
    Route::middleware(['permission:view_billing'])->group(function () {
        Route::get('/billing/stats', [BillingController::class, 'getStats']);
        Route::get('/billing/invoices', [BillingController::class, 'index']);
        // OJO: antes de `/billing/invoices/{id}`, o "export" se interpreta como un id.
        Route::get('/billing/invoices/export', [BillingController::class, 'exportInvoices']);
        Route::get('/billing/invoices/{id}', [BillingController::class, 'show']);
        Route::post('/billing/invoices', [BillingController::class, 'store']);
        Route::put('/billing/invoices/{id}', [BillingController::class, 'update']);
        Route::post('/billing/invoices/{id}/mark-unpaid', [BillingController::class, 'markUnpaid']);
        // El borrado FÍSICO sigue enrutado, pero el controlador sólo lo deja
        // pasar para un borrador sin número y sin ticket — que el sistema no
        // genera nunca. Todo lo demás se anula. Quitar la ruta daría un 405
        // escueto en vez de un mensaje que explica el camino correcto.
        Route::delete('/billing/invoices/{id}', [BillingController::class, 'destroy'])
            ->middleware('permission:delete_invoice');

        // ANULAR: permiso propio y no `view_billing` ni `delete_invoice`.
        // Hasta ahora se anulaba con un `PUT` de estado detrás de un permiso de
        // LECTURA, sin motivo ni auditoría. Borrar y anular son operaciones
        // distintas y dejan de compartir puerta.
        Route::post('/billing/invoices/{id}/void', [BillingController::class, 'voidInvoice'])
            ->middleware('permission:invoice_void');
        Route::post('/billing/invoices/{id}/items', [BillingController::class, 'addItems']);
        Route::get('/billing/invoices/{id}/pdf', [BillingController::class, 'downloadPdf']);
        Route::get('/billing/payments', [BillingController::class, 'getPayments']);
        Route::get('/billing/payments/export', [BillingController::class, 'exportPayments']);
        Route::post('/billing/payments', [BillingController::class, 'registerPayment']);
        Route::get('/billing/payments/{id}/reconnection', [BillingController::class, 'paymentReconnection'])->whereNumber('id');
        Route::put('/billing/payments/{id}', [BillingController::class, 'updatePayment']);
        Route::delete('/billing/payments/{id}', [BillingController::class, 'deletePayment']);
        Route::get('/billing/customers/{customerId}/balance', [BillingController::class, 'getCustomerBalance']);
        Route::patch('/billing/customers/{customerId}/credit', [BillingController::class, 'updateCreditBalance']);
        Route::post('/billing/run-monthly', [BillingController::class, 'runMonthlyGeneration']);
        Route::post('/billing/run-overdue', [BillingController::class, 'processOverdue']);
        Route::get('/billing/configs', [BillingController::class, 'getBillingConfigs']);
        Route::put('/billing/configs/{id}', [BillingController::class, 'updateBillingConfig']);
        Route::post('/billing/run-auto-cut', [BillingController::class, 'runAutoCut']);

        // Additional charges (cargo adicional sin ticket)
        Route::post('/billing/additional-charges', [BillingController::class, 'storeAdditionalCharge']);

        // Payment Reminders
        Route::post('/billing/invoices/{id}/send-reminder', [PaymentReminderController::class, 'sendReminder']);
        Route::post('/billing/invoices/bulk-reminders', [PaymentReminderController::class, 'sendBulkReminders']);
        Route::get('/billing/whatsapp-status', [PaymentReminderController::class, 'checkWhatsAppStatus']);

        // Payment Methods (formas de pago)
        Route::get('/billing/payment-methods', [PaymentMethodController::class, 'index']);
        Route::post('/billing/payment-methods', [PaymentMethodController::class, 'store']);
        Route::put('/billing/payment-methods/{id}', [PaymentMethodController::class, 'update']);
        Route::delete('/billing/payment-methods/{id}', [PaymentMethodController::class, 'destroy']);

        // Tipos de factura (catálogo: equipos, TV, reconexión...). Va con
        // view_billing igual que las formas de pago: un permiso nuevo dejaría a
        // los roles admin existentes sin la pestaña hasta re-sembrarlos.
        Route::get('/billing/invoice-types', [InvoiceTypeController::class, 'index']);
        Route::post('/billing/invoice-types', [InvoiceTypeController::class, 'store']);
        Route::put('/billing/invoice-types/{id}', [InvoiceTypeController::class, 'update']);
        Route::delete('/billing/invoice-types/{id}', [InvoiceTypeController::class, 'destroy']);

        // Catálogo de servicios adicionales recurrentes. Mismo permiso que las
        // dos listas de arriba y por la misma razón.
        // OJO: antes de `/billing/additional-services/{id}`, o 'unbilled' se
        // interpretaría como un id si algún día se añade un GET show.
        Route::get('/billing/additional-services/unbilled', [AdditionalServiceController::class, 'unbilled']);
        Route::get('/billing/additional-services', [AdditionalServiceController::class, 'index']);
        Route::post('/billing/additional-services', [AdditionalServiceController::class, 'store']);
        Route::put('/billing/additional-services/{id}', [AdditionalServiceController::class, 'update']);
        Route::delete('/billing/additional-services/{id}', [AdditionalServiceController::class, 'destroy']);

        // Asignaciones por cliente. Anidadas bajo el cliente en las cuatro:
        // así el ámbito viaja siempre en la URL y no hay forma de tocar la
        // asignación de otro cliente pasando sólo su id.
        Route::get('/billing/customers/{customer}/additional-services', [CustomerAdditionalServiceController::class, 'index']);
        Route::post('/billing/customers/{customer}/additional-services', [CustomerAdditionalServiceController::class, 'store']);
        Route::put('/billing/customers/{customer}/additional-services/{id}', [CustomerAdditionalServiceController::class, 'update']);
        Route::delete('/billing/customers/{customer}/additional-services/{id}', [CustomerAdditionalServiceController::class, 'destroy']);
    });

    // ─── BILLING ACTION LOGS (failover de facturación) ───
    Route::middleware(['permission:execute_mass_actions'])->group(function () {
        Route::get('/billing/action-logs',             [BillingActionLogController::class, 'index']);
        Route::get('/billing/action-logs/stats',       [BillingActionLogController::class, 'stats']);
        Route::post('/billing/action-logs/{id}/retry', [BillingActionLogController::class, 'retry']);
        Route::post('/billing/action-logs/retry-all',  [BillingActionLogController::class, 'retryAll']);

        // ─── SUSPENSION ACTION LOGS (failover de cortes / sincronización RB) ───
        Route::get('/billing/suspension-logs',             [SuspensionActionLogController::class, 'index']);
        Route::get('/billing/suspension-logs/stats',       [SuspensionActionLogController::class, 'stats']);
        Route::post('/billing/suspension-logs/{id}/retry', [SuspensionActionLogController::class, 'retry']);
        Route::post('/billing/suspension-logs/reconcile',  [SuspensionActionLogController::class, 'reconcile']);

        // Reintento de reconexión por CLIENTE. Va aquí, y no con el resto de
        // facturación, porque escribe en el RouterBoard: `register_payments`
        // autoriza a cobrar, no a operar equipos. El caso "cliente sin router
        // asignado" no tiene fila de log que reintentar, por eso se direcciona
        // por cliente y no por log.
        Route::post('/billing/customers/{customerId}/retry-reconnection', [BillingController::class, 'retryReconnection']);
    });

    // ─── BITÁCORA DE AUDITORÍA (quién movió plata y cuándo) ───
    // Solo lectura: una bitácora editable desde la app no sirve como bitácora.
    Route::middleware(['permission:view_audit_log'])->group(function () {
        Route::get('/audit-logs',         [AuditLogController::class, 'index']);
        Route::get('/audit-logs/filters', [AuditLogController::class, 'filters']);
    });

    // El extracto de saldo a favor lo necesita quien cobra en el mostrador, que
    // no siempre tiene acceso a la bitácora completa del sistema.
    Route::middleware(['permission:view_audit_log,view_billing,register_payments'])->group(function () {
        Route::get('/billing/customers/{customer}/credit-movements', [AuditLogController::class, 'creditMovements']);
    });

    // ─── SUPPORT: operación del ticket ───
    //
    // CADA RUTA LA GOBIERNA SU PERMISO, Y NADA MÁS (2026-11-26, P-45).
    //
    // Hasta esa fecha estas rutas iban dentro de un grupo `staff_profile`
    // (CheckStaffProfile, ya eliminado), que NO miraba permisos: dejaba pasar
    // los códigos de rol `admin` y `staff`. Un técnico con «Tickets · cerrar» marcado en Roles
    // veía el botón y la API le respondía 403 — el panel decía una cosa y el
    // servidor hacía otra. Se retiró: lo que puede cada rol se decide en Roles.
    //
    // No amplió el acceso de nadie: el backfill del PR B
    // (2026_09_11_000001) sólo dio `ticket_note`, `ticket_transition`,
    // `ticket_close` y `ticket_export` a los roles `admin`/`staff`, así que los
    // demás reciben estas capacidades sólo si alguien se las marca. Los COBROS,
    // que no tenían permiso propio, estrenan `ticket_charge` con su backfill.
    //
    // PR #7 · Tablero (mediana/P90/P95) y exportación CSV (portado en KAN-129
    // desde 704cb65). Mismo permiso y mismos filtros (`TicketReportFilters`):
    // lo que se ve y lo que se descarga salen del mismo conjunto. Antes del
    // apiResource, o `support/export` casaría con `support/{support}`.
    Route::get('/support/statistics', [SupportReportController::class, 'statistics'])
        ->middleware('permission:ticket_export');
    Route::get('/support/export', [SupportReportController::class, 'export'])
        ->middleware('permission:ticket_export');

    Route::post('/support/{id}/message', [SupportTicketController::class, 'addMessage'])
        ->middleware('permission:ticket_note');
    Route::put('/support/messages/{id}', [SupportTicketController::class, 'updateMessage'])
        ->middleware('permission:ticket_note');
    Route::delete('/support/messages/{id}', [SupportTicketController::class, 'deleteMessage'])
        ->middleware('permission:ticket_note');

    // ── Workflow formal (Solicitud Maestra §7, §15, §18) ──
    //
    // El estado SALIÓ del `PUT` genérico: moverlo es una transición con
    // estado origen válido. Y cerrar, proponer cerrar y reabrir tienen cada
    // uno su ruta, su permiso y sus requisitos — el requerimiento los
    // distingue y compartir endpoint los volvía indistinguibles.
    Route::patch('/support/{id}/status', [SupportTicketController::class, 'updateStatus'])
        ->middleware('permission:ticket_transition');

    // Propuesta de cierre: §18 se la da al Técnico de campo. NO cierra.
    Route::post('/support/{id}/propose-closure', [SupportTicketController::class, 'proposeClosure'])
        ->middleware('permission:ticket_transition');

    // Cierre ordinario y cierre especial. §18 los da al Supervisor.
    Route::post('/support/{id}/close', [SupportTicketController::class, 'close'])
        ->middleware('permission:ticket_close');
    Route::post('/support/{id}/close-exception', [SupportTicketController::class, 'closeException'])
        ->middleware('permission:ticket_close_override');

    Route::post('/support/{id}/reopen', [SupportTicketController::class, 'reopen'])
        ->middleware('permission:ticket_reopen');

    // Los COBROS son dinero, no operación del ticket: permiso propio. No se
    // cuelgan de `ticket_edit` (lo tiene el técnico) ni de `view_billing`
    // (se lo quitaría a Staff, que hoy cobra). Lo reparte la migración
    // 2026_11_26_000001 a quien lo tenía por código de rol.
    Route::post('/support/{id}/charge', [SupportTicketController::class, 'generateCharge'])
        ->middleware('permission:ticket_charge');
    Route::get('/support/{id}/charges', [SupportTicketController::class, 'getCharges'])
        ->middleware('permission:ticket_charge');
    // Acuerdo de pago de un cargo (cuotas). Misma puerta que crear el cargo.
    Route::put('/support/{id}/charges/{invoice}/installments', [SupportTicketController::class, 'updateChargeInstallments'])
        ->middleware('permission:ticket_charge');

    // ─── SECTORIAL: photos / notes / history / linked tickets ───
    Route::middleware('permission:view_sectorials')->group(function () {
        Route::post('/sectorials/{sectorial}/photos', [SectorialPhotoController::class, 'store']);
        Route::delete('/sectorials/{sectorial}/photos/{photo}', [SectorialPhotoController::class, 'destroy']);

        Route::post('/sectorials/{sectorial}/notes', [SectorialNoteController::class, 'store']);
        Route::put('/sectorials/{sectorial}/notes/{note}', [SectorialNoteController::class, 'update']);
        Route::delete('/sectorials/{sectorial}/notes/{note}', [SectorialNoteController::class, 'destroy']);
    });

    Route::middleware('permission:view_sectorials,view_support')->group(function () {
        Route::get('/sectorials/{sectorial}/photos',  [SectorialPhotoController::class, 'index']);
        // Entrega autenticada de la foto: misma puerta que el listado (P-40).
        Route::get('/sectorials/{sectorial}/photos/{photo}', [SectorialPhotoController::class, 'show']);
        Route::get('/sectorials/{sectorial}/notes',   [SectorialNoteController::class, 'index']);
        Route::get('/sectorials/{sectorial}/history', [SectorialHistoryController::class, 'index']);
        Route::get('/sectorials/{sectorial}/tickets', [SectorialHistoryController::class, 'tickets']);
    });

    /*
    |--------------------------------------------------------------------------
    | CRUD RESOURCES
    |--------------------------------------------------------------------------
    |
    | SECURITY FIX (OWASP A01, 2026-07-30): estos apiResource sólo exigían
    | `auth:sanctum`. El control de acceso real lo hacía la guarda de vue-router,
    | que es puramente cosmética: cualquier usuario autenticado —incluido un rol
    | "Cliente" con permisos vacíos— podía crear, modificar o borrar clientes,
    | routers y planes llamando la API directamente.
    |
    | Los permisos de LECTURA llevan varios valores (semántica OR en
    | CheckPermission) porque son datos de referencia que otras pantallas
    | necesitan: el formulario de alta de cliente carga planes, sectoriales y
    | routers, y el rol Técnico tiene `add_clients` pero no `view_plans`,
    | `view_sectorials` ni `manage_routers`. La ESCRITURA sí exige el permiso
    | dueño del módulo, a secas.
    |
    | El borrado de cliente tiene permiso propio, `delete_customers` (P-1,
    | migración 2026_08_31_000001): sólo lo tienen los roles admin. Ya no se
    | apoya en `edit_internet_service`.
    |
    */

    // Clientes
    Route::middleware('permission:view_clients')->group(function () {
        Route::get('/customers', [CustomerProfileController::class, 'index']);
        Route::get('/customers/{customer}', [CustomerProfileController::class, 'show']);
    });
    Route::post('/customers', [CustomerProfileController::class, 'store'])
        ->middleware('permission:add_clients');
    Route::match(['put', 'patch'], '/customers/{customer}', [CustomerProfileController::class, 'update'])
        ->middleware('permission:edit_internet_service');
    // Permiso PROPIO y no `edit_internet_service`: borrar un cliente arrastra en
    // cascada sus facturas, pagos, créditos y documentos. Con el permiso de
    // edición podían hacerlo 20 roles, incluido `Tecnico`. Ver la migración
    // 2026_08_31_000001 y docs/cliente/CNO/DISENO_PERMISOS_Y_ARCHIVADO.md.
    Route::delete('/customers/{customer}', [CustomerProfileController::class, 'destroy'])
        ->middleware('permission:delete_customers');

    // Routers
    Route::middleware('permission:manage_routers,view_clients,add_clients,view_billing,execute_mass_actions')
        ->group(function () {
            Route::get('/routers', [RouterController::class, 'index']);
            Route::get('/routers/{router}', [RouterController::class, 'show']);
        });
    Route::middleware('permission:manage_routers')->group(function () {
        Route::post('/routers', [RouterController::class, 'store']);
        Route::match(['put', 'patch'], '/routers/{router}', [RouterController::class, 'update']);
        Route::delete('/routers/{router}', [RouterController::class, 'destroy']);
    });

    // Planes
    Route::middleware('permission:view_plans,view_clients,add_clients,view_billing')->group(function () {
        Route::get('/plans', [PlanController::class, 'index']);
        Route::get('/plans/{plan}', [PlanController::class, 'show']);
    });
    Route::middleware('permission:view_plans')->group(function () {
        Route::post('/plans', [PlanController::class, 'store']);
        Route::match(['put', 'patch'], '/plans/{plan}', [PlanController::class, 'update']);
        Route::delete('/plans/{plan}', [PlanController::class, 'destroy']);
    });

    // Sectoriales / planta FTTH
    Route::middleware('permission:view_sectorials,view_clients,add_clients,view_support')->group(function () {
        Route::get('/sectorials', [SectorialController::class, 'index']);
        Route::get('/sectorials/{sectorial}', [SectorialController::class, 'show']);
    });
    Route::middleware('permission:view_sectorials')->group(function () {
        Route::post('/sectorials', [SectorialController::class, 'store']);
        Route::match(['put', 'patch'], '/sectorials/{sectorial}', [SectorialController::class, 'update']);
        Route::delete('/sectorials/{sectorial}', [SectorialController::class, 'destroy']);
    });

    // Soporte
    //
    // PR B · Cada ruta exige ahora la CAPACIDAD concreta en vez del
    // `view_support` paraguas. `view_support` no desaparece: sigue gobernando
    // instalaciones, sectoriales e inventario, y la migración
    // 2026_09_11_000001 repartió a cada rol exactamente lo que ya podía
    // ejercer, así que nadie gana ni pierde nada con el despliegue.
    //
    // `PUT /support/{id}` se queda con `ticket_view` como puerta mínima —hay
    // que poder ver un ticket para tocarlo— y la autorización fina va POR CAMPO
    // dentro del controlador: ese endpoint edita contenido, asigna técnico,
    // cambia prioridad y categoría, registra diagnóstico y sube adjuntos, y
    // cada cosa tiene su permiso.
    Route::middleware('permission:ticket_view')->group(function () {
        // Adjuntos. Van ANTES del apiResource porque `support/{support}` casaría
        // con `support/{id}/attachments/...` si se declararan después.
        //
        // Se sirven por aquí y no por `asset('storage/…')`: esa URL era pública
        // —cualquiera con la ruta leía el adjunto de otro ISP— y además no
        // funciona en App Platform, que no ejecuta `storage:link` y tiene disco
        // efímero. Ver SupportTicketAttachmentController.
        Route::get('/support/{ticket}/attachments/{attachment}', [SupportTicketAttachmentController::class, 'show'])
            ->middleware('permission:ticket_view_evidence');
        Route::get('/support/{ticket}/attachments/{attachment}/download', [SupportTicketAttachmentController::class, 'download'])
            ->middleware('permission:ticket_view_evidence');

        // PR F1 · Intervenciones tecnicas (seccion 14). Antes del apiResource,
        // por lo mismo que los adjuntos: `support/{support}` casaria con
        // `support/{id}/interventions` si fueran despues.
        //
        // NO HAY RUTA DE BORRADO, y no es un olvido. Una intervencion no se
        // borra: si esta mal se reabre con motivo y se corrige, y la correccion
        // queda en el historial. El modelo bloquea ademas `deleting`.
        Route::get('/support/{ticket}/interventions', [TicketInterventionController::class, 'index']);
        Route::get('/support/{ticket}/measurements', [TicketMeasurementController::class, 'index']);

        Route::middleware('permission:ticket_intervene')->group(function () {
            Route::post('/support/{ticket}/interventions', [TicketInterventionController::class, 'store']);
            Route::put('/support/{ticket}/interventions/{intervention}', [TicketInterventionController::class, 'update']);
            Route::post('/support/{ticket}/interventions/{intervention}/reopen', [TicketInterventionController::class, 'reopen']);
            Route::post('/support/{ticket}/interventions/{intervention}/evidence', [TicketInterventionController::class, 'linkEvidence']);

            // PR F2 - mediciones tecnicas (secciones 12 y 13). Mismo permiso que
            // las intervenciones: la seccion 18 le da al Tecnico de campo
            // «visita, evidencias, materiales, equipos, pruebas finales» en una
            // sola frase, asi que separarlas en dos permisos partiria una
            // capacidad que el documento describe como una.
            //
            // NO HAY RUTA DE BORRADO: una medicion es la constancia de lo que se
            // leyo, y el parrafo 15.5 la hace requisito de cierre.
            Route::post('/support/{ticket}/measurements', [TicketMeasurementController::class, 'store']);
            Route::put('/support/{ticket}/measurements/{measurement}', [TicketMeasurementController::class, 'update']);
        });

        // PR #3 · Historial inalterable (F1-17). Sólo lectura: no hay ruta de
        // edición ni de borrado, y el modelo lanza si alguien lo intenta por
        // código. El requerimiento exige que la auditoría no sea editable
        // desde la operación ordinaria, y eso empieza por no ofrecer la puerta.
        Route::get('/support/{ticket}/history', [SupportTicketController::class, 'history'])
            ->middleware('permission:ticket_view_history');

        // Qué puede hacer AHORA quien pide, con este ticket. La interfaz lo lee
        // en vez de mantener su propia copia de la matriz de transiciones: una
        // segunda copia en JavaScript se desincroniza el día que alguien toca la
        // primera, y entonces el panel ofrece botones que la API rechaza.
        //
        // Sólo `ticket_view`: saber qué acciones existen no es poder hacerlas —
        // la respuesta ya dice cuáles están permitidas para este usuario.
        Route::get('/support/{ticket}/transitions', [SupportTicketController::class, 'transitions']);

        // PR C · Archivado y restauración. Sustituyen definitivamente a la
        // noción de borrar un ticket: CNO aprobó el 2026-09-11 un archivado
        // reversible y auditado «para Administradores y Propietarios».
        //
        // El listado va ANTES del apiResource por lo mismo que los adjuntos:
        // `support/{support}` casaría con `support/archived` y el detalle
        // intentaría buscar un ticket con id «archived».
        //
        // Semántica OR a propósito: quien puede archivar o restaurar puede ver
        // el listado. No se creó un `ticket_view_archived` aparte porque el
        // cliente pidió simplicidad y hoy los dos permisos van al mismo rol;
        // separarlo es trivial si el PR E necesita un Auditor que mire sin
        // tocar (supuesto S-3 del diseño).
        Route::get('/support/archived', [SupportTicketController::class, 'archived'])
            ->middleware('permission:ticket_archive,ticket_restore');

        // Asuntos frecuentes del ticket (catálogo por ISP). Antes del
        // apiResource por lo mismo que `archived`: `support/{support}` casaría
        // con `support/subjects`. Leer basta con `ticket_view` (quien radica o
        // filtra necesita la lista); administrarlos es `ticket_manage_catalogs`
        // (D-13, concedido a `admin` por la migración 2026_10_11_000002).
        Route::get('/support/subjects', [TicketSubjectController::class, 'index']);

        // Personal para los desplegables de soporte (asignado a, técnico y
        // acompañante de la intervención). Antes del apiResource por lo mismo
        // que `subjects`. NO es `/staff`: ese exige `view_staff`, que un técnico
        // no tiene, y le dejaba los desplegables vacíos sin aviso.
        Route::get('/support/staff-options', [SupportStaffOptionsController::class, 'index']);

        // El cliente visto desde soporte (bitácora § 133). Antes del apiResource
        // por lo mismo que `subjects`. El buscador del alta pide poder abrir o
        // editar tickets —no `view_clients`, que quien radica no siempre
        // tiene—; la ficha va con `ticket_view` y el saldo sólo sale para quien
        // ya puede ver facturación (lo decide el controlador).
        Route::get('/support/customer-options', [SupportCustomerController::class, 'options'])
            ->middleware('permission:ticket_create,ticket_edit');
        Route::get('/support/customer-context/{user}', [SupportCustomerController::class, 'context']);

        Route::middleware('permission:ticket_manage_catalogs')->group(function () {
            Route::post('/support/subjects', [TicketSubjectController::class, 'store']);
            Route::put('/support/subjects/{subject}', [TicketSubjectController::class, 'update']);
            Route::delete('/support/subjects/{subject}', [TicketSubjectController::class, 'destroy']);
        });

        // KAN-129 R2b · Duplicados, incidentes masivos y reincidencia (§ 16).
        // Sólo LECTURA: vincular es una transición (`PATCH .../status`). Antes
        // del apiResource: `support/{support}` casaría con `support/open-for`.
        Route::get('/support/open-for', [TicketLinkController::class, 'openFor']);
        Route::get('/support/network-elements', [TicketLinkController::class, 'networkElements']);
        Route::get('/support/{ticket}/links', [TicketLinkController::class, 'links']);

        Route::post('/support/{ticket}/archive', [SupportTicketController::class, 'archive'])
            ->middleware('permission:ticket_archive');
        Route::post('/support/{ticket}/restore', [SupportTicketController::class, 'restore'])
            ->middleware('permission:ticket_restore');

        // `destroy` sigue enrutado A PROPÓSITO, pero ya no borra nada: responde
        // 403 explicando por qué. Quitar la ruta daría un 405 escueto que
        // cualquiera leería como un fallo del servidor. Ver el comentario de
        // SupportTicketController::destroy(), el guard de SupportTicket y la
        // clave foránea RESTRICT de support_ticket_history.
        // `store` exige además `ticket_create`: ver un ticket y abrir uno nuevo
        // no son la misma capacidad. `update` y `destroy` se quedan con
        // `ticket_view` — el primero porque autoriza por campo dentro del
        // controlador, el segundo porque ya responde 403 pase quien pase.
        Route::apiResource('support', SupportTicketController::class)
            ->middlewareFor('store', 'permission:ticket_create');
    });

    // Inventario: CATÁLOGOS (modelos, proveedores, sucursales, unidades). Se
    // abren a view_support porque quien planifica una orden los necesita. La
    // lista de EQUIPOS (/inventory) ya no está aquí: desde 2026-11-26 sólo la ve
    // quien administra inventario — un técnico ve lo suyo en /inventory/mine (§ 138).
    Route::middleware('permission:view_inventory,view_support')->group(function () {
        Route::get('/inventory-stock', [InventoryStockController::class, 'index']);
        Route::get('/inventory-providers', [InventoryProviderController::class, 'index']);
        Route::get('/inventory-branches', [InventoryBranchController::class, 'index']);
        // Catálogo de unidades de medida: lo leen el formulario de producto y quien planifica.
        Route::get('/inventory-units', [InventoryUnitController::class, 'index']);
    });
    // El kardex y las entregas son gestión de inventario, no consulta de campo.
    Route::middleware('permission:view_inventory')->group(function () {
        // La lista de todos los equipos, con dónde está cada uno: gestión.
        Route::get('/inventory', [InventoryDeviceController::class, 'index']);
        Route::get('/inventory/movements', [InventoryMovementController::class, 'index']);
        Route::get('/inventory/holdings', [InventoryMovementController::class, 'holdings']);
        // Qué tiene cada bodega o persona (conteos), para que Entregas abra donde hay algo.
        Route::get('/inventory/holders-summary', [InventoryMovementController::class, 'holdersSummary']);
        // Material cuyo custodio se borró. Va acá arriba, entre las literales:
        // debajo del comodin /inventory/{inventory} se lo tragaria como un id.
        Route::get('/inventory/orphan-balances', [InventoryMovementController::class, 'orphanBalances']);
        Route::post('/inventory/transfers', [InventoryMovementController::class, 'store']);
        // Descontar material: corregir una entrada digitada de más, o dar de baja.
        Route::post('/inventory/write-offs', [InventoryMovementController::class, 'writeOff']);
        Route::post('/inventory/{inventory}/retire', [InventoryMovementController::class, 'retire']);
    });
    // «Mis equipos»: lo que tiene asignado quien pregunta, y nada más. Lo abre
    // `view_own_inventory` (el técnico) o `view_inventory`. Literal: va antes del
    // comodín /inventory/{inventory}, que se tragaría «mine» como un id.
    Route::get('/inventory/mine', [InventoryMovementController::class, 'mine'])
        ->middleware('permission:view_own_inventory,view_inventory');
    // Va DESPUÉS de las rutas literales de arriba: registrada antes, /inventory/{inventory}
    // se tragaría /inventory/movements y /inventory/holdings como si fueran ids.
    // Sólo gestión (2026-11-26): con view_support un técnico podía pedir la ficha
    // de cualquier equipo, de cualquier custodio.
    Route::get('/inventory/{inventory}', [InventoryDeviceController::class, 'show'])
        ->middleware('permission:view_inventory');
    Route::middleware('permission:view_inventory')->group(function () {
        Route::post('/inventory', [InventoryDeviceController::class, 'store']);
        Route::match(['put', 'patch'], '/inventory/{inventory}', [InventoryDeviceController::class, 'update']);

        Route::apiResource('inventory-stock', InventoryStockController::class)
            ->only(['store', 'update']);
        Route::apiResource('inventory-providers', InventoryProviderController::class)
            ->only(['store', 'update']);
        Route::apiResource('inventory-branches', InventoryBranchController::class)
            ->only(['store', 'update']);
        Route::apiResource('inventory-units', InventoryUnitController::class)
            ->only(['store', 'update']);
    });
    // Borrar exige permiso propio: `view_inventory` es de LECTURA y autorizaba
    // los cuatro `destroy` de aquí abajo. Mientras nada los expusiera el agujero
    // era teórico; KAN-98 añadió el botón Eliminar en la tarjeta de equipo y lo
    // dejó a un clic de cualquiera que pudiera ver el inventario, `Staff`
    // incluido. Mismo patrón que `delete_customers` (ver KAN-99 y P-43).
    Route::middleware('permission:delete_inventory')->group(function () {
        Route::delete('/inventory/{inventory}', [InventoryDeviceController::class, 'destroy']);

        Route::apiResource('inventory-stock', InventoryStockController::class)
            ->only(['destroy']);
        Route::apiResource('inventory-providers', InventoryProviderController::class)
            ->only(['destroy']);
        Route::apiResource('inventory-branches', InventoryBranchController::class)
            ->only(['destroy']);
        Route::apiResource('inventory-units', InventoryUnitController::class)
            ->only(['destroy']);
    });

    // ─── STAFF ───
    Route::middleware(['permission:view_staff'])->group(function () {
        Route::apiResource('staff', UserController::class);
    });

    // ─── EXPENSES ─── (Gastos) Tenant-scoped via BelongsToTenant. No hard
    // delete on expenses: they are voided (status=anulado) via update.
    Route::middleware(['permission:view_expenses'])->group(function () {
        Route::get('/expenses', [ExpenseController::class, 'index']);
        Route::get('/expenses/export', [ExpenseController::class, 'exportExpenses']);
        Route::get('/expense-categories', [ExpenseCategoryController::class, 'index']);
    });
    Route::middleware(['permission:add_expense'])->group(function () {
        Route::post('/expenses', [ExpenseController::class, 'store']);
        Route::post('/expense-categories', [ExpenseCategoryController::class, 'store']);
    });
    Route::middleware(['permission:edit_expense'])->group(function () {
        Route::put('/expenses/{expense}', [ExpenseController::class, 'update']);
        Route::put('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'update']);
        Route::delete('/expense-categories/{expenseCategory}', [ExpenseCategoryController::class, 'destroy']);
    });

    // ─── CATALOGS ───
    // Global reference data (no tenant_id), read-only. Replaces the frontend's
    // former direct Supabase reads of cut_type / script_version / type_billing.
    Route::get('/catalogs/cut-types',       [CatalogController::class, 'cutTypes']);
    Route::get('/catalogs/script-versions', [CatalogController::class, 'scriptVersions']);
    Route::get('/catalogs/type-billings',   [CatalogController::class, 'typeBillings']);
    Route::get('/catalogs/users',           [CatalogController::class, 'users']);
    // Catálogos del ticket (estados, prioridades, categorías). Sin permiso
    // propio, como el resto de este grupo: son datos de referencia que la
    // pantalla de soporte necesita para pintar cualquier ticket.
    // PR B · Antes no exigía ningún permiso: cualquier usuario autenticado del
    // panel podía leer el vocabulario completo. Ahora pide `ticket_view`, que
    // es coherente — quien no puede listar tickets tampoco necesita su
    // catálogo— y no quita nada usable: la pantalla que lo consume ya exigía
    // ese mismo permiso para traer los tickets.
    Route::get('/catalogs/ticket',          [CatalogController::class, 'ticketCatalogs'])
        ->middleware('permission:ticket_view');

    Route::get('/roles/permissions', [RoleController::class, 'permissions'])
        ->middleware('permission:manage_roles');
    Route::middleware('permission:manage_roles')->group(function () {
        Route::apiResource('roles', RoleController::class);
    });

    // Maps config: readable by any authenticated user so non-admins can view
    // the customer map. Writing the key still goes through the manage_tenant
    // protected /tenants/{id} update below.
    Route::get('/tenant/maps-config', [TenantController::class, 'mapsConfig']);

    Route::get('/tenants/{id}', [TenantController::class, 'show'])
        ->middleware('permission:manage_tenant');
    Route::put('/tenants/{id}', [TenantController::class, 'update'])
        ->middleware('permission:manage_tenant');
    Route::match(['put', 'patch'], '/tenant/config', [TenantController::class, 'updateConfig'])
        ->middleware('permission:manage_tenant');
    Route::post('/tenant/logo', [TenantController::class, 'uploadLogo'])
        ->middleware('permission:manage_tenant');

    // ─── DOCUMENT TEMPLATES (factura, contrato, instalación) ───
    // Deliberately its OWN permission, not manage_tenant: manage_tenant only
    // guards structured company-identity fields (NIT, razón social,
    // dirección de facturación...) with tight validation. Document template
    // bodies are free-form legal/fiscal-facing text — a tenant could grant
    // manage_tenant to a custom role meant only for "update our phone
    // number" (this app supports arbitrary custom role/permission
    // combinations, see RoleController), and that role would otherwise also
    // be able to rewrite contract clauses or invoice footers. Splitting it
    // keeps that blast radius separate.
    //
    // No ->where() constraint on {type}: an invalid value must still hit the
    // controller so DocumentTemplateController::assertValidType() can return
    // a clean JSON 404, instead of the route failing to match and falling
    // through to the SPA catch-all route.
    Route::middleware(['permission:manage_document_templates'])->group(function () {
        Route::get('/document-templates', [DocumentTemplateController::class, 'index']);
        // El listado de plantillas base va dentro de show(); esto sólo baja el
        // cuerpo de la que el tenant elija (varios KB por plantilla).
        Route::get('/document-templates/{type}/starters/{slug}', [DocumentTemplateController::class, 'starter']);
        Route::get('/document-templates/{type}', [DocumentTemplateController::class, 'show']);
        Route::put('/document-templates/{type}', [DocumentTemplateController::class, 'update']);
        Route::post('/document-templates/{type}/reset', [DocumentTemplateController::class, 'reset']);
        Route::post('/document-templates/{type}/preview', [DocumentTemplateController::class, 'preview']);
    });

    // ─── SETTINGS ───
    Route::middleware(['permission:view_settings'])->group(function () {
        Route::post('/settings/cache/clear', [SettingsController::class, 'clearCache']);
    });

    // Versión del despliegue. Fuera del grupo de arriba a propósito: es lo
    // primero que pregunta soporte, y exigir `view_settings` se lo negaría
    // justamente a quien está llamando a pedir ayuda.
    Route::get('/system/version', [SettingsController::class, 'version']);
    // Estado real del tile «Estado del Sistema» (P-33): el latido del planificador.
    Route::get('/system/status', [SettingsController::class, 'status']);

    // ─── HELP CENTER / MANUAL ───
    // La LECTURA queda abierta a cualquier autenticado: es el manual del
    // producto y la ruta /manual no exige permiso. La ESCRITURA no: hasta
    // 2026-07-30 cualquier usuario autenticado podía reescribir o borrar los
    // artículos de ayuda de su tenant.
    Route::get('/help-center', [HelpCenterController::class, 'index']);
    Route::middleware('permission:view_settings')->group(function () {
        Route::post('/help-center/categories', [HelpCenterController::class, 'storeCategory']);
        Route::put('/help-center/categories/{id}', [HelpCenterController::class, 'updateCategory']);
        Route::delete('/help-center/categories/{id}', [HelpCenterController::class, 'destroyCategory']);
        Route::post('/help-center/articles', [HelpCenterController::class, 'storeArticle']);
        Route::put('/help-center/articles/{id}', [HelpCenterController::class, 'updateArticle']);
        Route::delete('/help-center/articles/{id}', [HelpCenterController::class, 'destroyArticle']);
    });

    // ─── MASS ACTIONS / IMPORT ───
    Route::middleware(['permission:execute_mass_actions', 'throttle:bulk-ops'])->prefix('import')->group(function () {
        Route::get('template', [ImportController::class, 'downloadUnifiedTemplate']);
        Route::post('upload', [ImportController::class, 'importUnified']);
        Route::get('docs', [ImportController::class, 'fieldDocs']);
        Route::post('errors-excel', [ImportController::class, 'exportErrors']);

        // Bulk customer update (separate flow from initial bulk load)
        Route::get('customers-update-template', [ImportController::class, 'downloadCustomersUpdateTemplate']);
        Route::post('customers-update', [ImportController::class, 'importCustomersUpdate']);
        Route::get('customers-update-docs', [ImportController::class, 'customersUpdateFieldDocs']);

        // Bulk inventory load (devices with serial/MAC; stock/provider/branch by name)
        Route::get('inventory-template', [ImportController::class, 'downloadInventoryTemplate']);
        Route::post('inventory', [ImportController::class, 'importInventory']);
        Route::get('inventory-docs', [ImportController::class, 'inventoryFieldDocs']);
    });

    // ─── LLAVES DE LA API PÚBLICA · CAMINO DEL OPERADOR ───
    // El permiso lo tiene el rol Administrador de todos los tenants, así que
    // ApiClientController vuelve a comprobar que quien llama es del tenant
    // operador (config/api_keys.php). Este camino no tiene topes: emite para
    // cualquier tenant, con cualquier ability y sin límite de vigencia.
    Route::middleware('permission:manage_api_keys')->group(function () {
        Route::get('/api-clients', [ApiClientController::class, 'index']);
        Route::get('/api-clients/tenants', [ApiClientController::class, 'tenants']);
        Route::post('/api-clients', [ApiClientController::class, 'store']);
        Route::put('/api-clients/{apiClient}', [ApiClientController::class, 'update']);
        Route::get('/api-clients/{apiClient}/logs', [ApiClientController::class, 'logs']);
        Route::post('/api-clients/{apiClient}/keys', [ApiClientController::class, 'storeKey']);
        Route::delete('/api-clients/{apiClient}/keys/{tokenId}', [ApiClientController::class, 'destroyKey']);
    });

    // ─── LLAVES DE LA API PÚBLICA · AUTO-SERVICIO DEL ISP ───
    //
    // Permiso DISTINTO al de arriba a propósito: `manage_own_api_keys` sólo
    // alcanza al tenant de quien llama. Rutas separadas y no las mismas con un
    // condicional dentro, porque los dos caminos tienen modelos de autorización
    // incompatibles y mezclarlos es donde se cuela el caso que nadie contempló.
    //
    // Sin `{apiClient}` con vinculación implícita: el modelo se resuelve dentro
    // del controlador filtrando por tenant. Con binding implícito, Laravel
    // resolvería PRIMERO el ApiClient de cualquier tenant y sólo después
    // correría la comprobación — y un id ajeno devolvería 403 en vez de 404,
    // confirmando que existe.
    //
    // Los topes (abilities, número de llaves, vigencia, amplitud de la
    // allowlist de IP) están en config/api_keys.php → self_service.
    Route::middleware(['permission:manage_own_api_keys', 'throttle:self-service-keys'])
        ->prefix('my-api-keys')
        ->group(function () {
            Route::get('/', [TenantApiKeyController::class, 'index']);
            Route::post('/clients', [TenantApiKeyController::class, 'store']);
            Route::get('/clients/{client}/logs', [TenantApiKeyController::class, 'logs'])
                ->whereNumber('client');
            Route::post('/clients/{client}/keys', [TenantApiKeyController::class, 'storeKey'])
                ->whereNumber('client');
            Route::delete('/clients/{client}/keys/{tokenId}', [TenantApiKeyController::class, 'destroyKey'])
                ->whereNumber('client')
                ->whereNumber('tokenId');
        });
});

/*
|--------------------------------------------------------------------------
| API PÚBLICA DE SOLO LECTURA (llaves de integración)
|--------------------------------------------------------------------------
|
| Grupo separado y versionado a propósito: lo que se publica aquí es un
| contrato con un tercero, y romperlo al refactorizar una pantalla del panel
| no es una opción. Por eso NO reutiliza los controladores de la aplicación —
| esos devuelven el modelo entero, incluidas credenciales PPPoE/hotspot.
|
| Cadena de middleware, en orden:
|   auth:api_key   → guard propio (config/auth.php): sólo autentica tokens cuyo
|                    dueño es un ApiClient, nunca un usuario del panel
|   api_key        → solo GET, HTTPS, allowlist de IPs, llave viva, bitácora
|   throttle:api-key → cubo propio, para que el integrador no consuma la
|                      capacidad que el ISP necesita para cobrar y reconectar
|   ability:*      → permiso de lectura por área, declarado por ruta
|
*/
Route::prefix('v1/partner')
    ->middleware(['auth:api_key', 'api_key', 'throttle:api-key'])
    ->group(function () {
        // Sin `ability`: sirve para verificar la llave antes de tener permisos.
        Route::get('/ping', [PartnerMetaController::class, 'ping']);

        // Contrato OpenAPI de esta misma API. Tampoco lleva `ability`: describe
        // la forma de lo que la llave puede pedir, no datos del ISP.
        Route::get('/openapi.yaml', [PartnerMetaController::class, 'spec']);

        Route::middleware('ability:read:customers')->group(function () {
            Route::get('/customers', [PartnerCustomerController::class, 'index']);
            Route::get('/customers/{customer}', [PartnerCustomerController::class, 'show'])
                ->whereNumber('customer');
        });

        // Servicios contratados. Ability propia y no `read:customers`: un
        // integrador de cartera necesita clientes y facturas, pero no tiene por
        // qué ver la configuración de red de cada punto.
        Route::middleware('ability:read:services')->group(function () {
            Route::get('/services', [PartnerServiceController::class, 'index']);
            Route::get('/services/{service}', [PartnerServiceController::class, 'show'])
                ->whereNumber('service');

            // Inventario de routers: misma ability que servicios, porque es la
            // misma área (red) y quien sincroniza servicios por `router_id`
            // necesita conocer los routers, incluidos los que aún no tienen
            // abonados. No expone IP, puerto ni credenciales.
            Route::get('/routers', [PartnerRouterController::class, 'index']);
            Route::get('/routers/{router}', [PartnerRouterController::class, 'show'])
                ->whereNumber('router');
        });

        // Feed de cambios comerciales por cursor. Ver PartnerEventController
        // para por qué es cursor y no paginación por página.
        Route::middleware('ability:read:events')->group(function () {
            Route::get('/events', [PartnerEventController::class, 'index']);
        });

        Route::middleware('ability:read:billing')->group(function () {
            Route::get('/invoices', [PartnerBillingController::class, 'invoices']);
            Route::get('/payments', [PartnerBillingController::class, 'payments']);
        });

        Route::middleware('ability:read:support')->group(function () {
            Route::get('/tickets', [PartnerSupportController::class, 'tickets']);
            Route::get('/installations', [PartnerSupportController::class, 'installations']);
        });
    });

/*
|--------------------------------------------------------------------------
| Ruta inexistente bajo /api  (KAN-97 · P-41)
|--------------------------------------------------------------------------
|
| Antes de esto, `GET /api/lo-que-sea` no casaba con ninguna ruta de este
| archivo y terminaba en el catch-all del SPA de routes/web.php: 200 con el
| HTML de la aplicación. Un integrador —o el propio frontend tras renombrar un
| endpoint— recibía un éxito con un cuerpo que no es JSON, y el error aparecía
| mucho más lejos, al intentar leerlo.
|
| Se registra con `Route::any(...)->fallback()` y no con `Route::fallback()`:
| el helper del framework sólo declara GET, y entonces un POST a una URL que no
| existe encontraba la ruta pero no el verbo y respondía 405 «método no
| permitido». Un 405 afirma que el endpoint existe —manda al integrador a
| cambiar el verbo— cuando el problema es que la URL está mal.
|
| `->fallback()` es lo que la deja de última: una ruta marcada así sólo se
| considera cuando ninguna otra casó, sin importar el orden de registro.
|
*/
Route::any('{ispwatchApiFallback}', function () {
    $request = request();
    $partner = $request->is('api/v1/partner*');

    // ¿La URL SÍ existe, pero bajo otro verbo? Entonces el problema no es la
    // ruta sino el método, y hay que decirlo con 405 y su cabecera `Allow`.
    // No es un matiz: la API pública es de SOLO LECTURA y ese 405 es la forma
    // en que se lo dice a quien intenta escribir —hay un test que lo fija—.
    // Un 404 ahí mandaría al integrador a buscar una URL que sí tiene.
    $allowed = collect(Route::getRoutes()->getRoutes())
        ->reject(fn ($route) => $route->isFallback)
        ->filter(fn ($route) => $route->matches($request, false))
        ->flatMap(fn ($route) => $route->methods())
        ->unique()
        ->values();

    if ($allowed->isNotEmpty()) {
        $message = 'El método ' . $request->method() . ' no está permitido en este recurso.';

        return response()->json(
            $partner
                ? ['error' => 'method_not_allowed', 'message' => $message]
                : ['success' => false, 'message' => $message],
            405
        )->header('Allow', $allowed->implode(', '));
    }

    return response()->json(
        $partner
            ? ['error' => 'not_found', 'message' => 'Este recurso no existe en la API pública de ISPWatch.']
            : ['success' => false, 'message' => 'El recurso solicitado no existe en la API de ISPWatch.'],
        404
    );
})->where('ispwatchApiFallback', '.*')->fallback();

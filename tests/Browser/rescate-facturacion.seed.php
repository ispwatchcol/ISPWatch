<?php

/**
 * Siembra del recorrido tests/Browser/rescate-facturacion.mjs (KAN-129 · R1).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base: crea usuarios y pagos.
 *
 * Deja:
 *  - un tenant con un administrador de prueba (`E2E_ADMIN_USER`, contraseña
 *    `E2E_ADMIN_PASS`, que genera el .mjs en cada corrida);
 *  - una orden de instalación de $100.000 con $40.000 recibidos en la cartera;
 *  - un abono de $30.000 en Facturación por la vía de KAN-128
 *    (`registerPaymentOnce`, con `client_request_id`), que cierra la factura y
 *    arrastra lo que faltaba a la mensualidad.
 *
 * Imprime una línea JSON con los ids que necesita el recorrido.
 */

use App\Models\CustomerInstallation;
use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use App\Services\BillingService;
use App\Services\InstallationBillingService;
use Illuminate\Support\Facades\Hash;

require __DIR__ . '/../../vendor/autoload.php';
$app = require __DIR__ . '/../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

$conn = config('database.default');
$db   = (string) config("database.connections.{$conn}.database");
if ($conn !== 'sqlite' || $db === ':memory:' || !is_file($db) || !app()->environment('testing')) {
    fwrite(STDERR, "Me niego a sembrar fuera de un SQLite desechable (conexión {$conn}, base {$db}).\n");
    exit(2);
}

$user = getenv('E2E_ADMIN_USER') ?: 'admin_rescate';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Rescate E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);

User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => $user,
    'user_name'         => 'Admin',
    'user_lastname'     => 'Rescate',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

$cliente = User::factory()->create(['tenant_id' => $tenant->id, 'email_verified_at' => now()]);
CustomerProfile::create([
    'user_id'        => $cliente->id,
    'name'           => 'Marta',
    'last_name'      => 'Abono Previo',
    'status'         => true,
    'service_status' => 'activo',
]);

$orden = CustomerInstallation::create([
    'tenant_id'         => $tenant->id,
    'customer_id'       => $cliente->id,
    'scheduled_date'    => now()->toDateString(),
    'address'           => 'Calle 1 # 2-3',
    'status'            => 'pendiente',
    'installation_cost' => 100000,
    'payment_received'  => 40000,
    'payment_method'    => 'Efectivo',
]);

$factura = app(InstallationBillingService::class)->upsertInstallationInvoice($orden->refresh(), $tenant->id);

[$abono] = app(BillingService::class)->registerPaymentOnce([
    'tenant_id'         => $tenant->id,
    'customer_id'       => $cliente->id,
    'amount'            => 30000,
    'payment_date'      => now()->toDateString(),
    'method'            => 'Efectivo',
    'reference'         => 'CAJA-E2E-1',
    'client_request_id' => 'e2e-rescate-abono-1',
    'allocations'       => [['invoice_id' => $factura->id, 'amount' => 30000]],
]);

echo json_encode([
    'installation_id' => $orden->id,
    'invoice_id'      => $factura->id,
    'invoice_number'  => $factura->number,
    'customer_id'     => $cliente->id,
    'abono_id'        => $abono->id,
]), PHP_EOL;

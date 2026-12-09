<?php

/**
 * Siembra del recorrido tests/Browser/reconexion-acotada.mjs (KAN-128 · parte B).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base: crea usuarios y pagos.
 *
 * Deja:
 *  - un tenant con un administrador de prueba (contraseña generada por el .mjs);
 *  - un router cuya API es el simulador del .mjs, y un cliente cortado por mora
 *    que debe $25.000;
 *  - otro router con dos clientes que ya pagaron y el equipo no confirmó: uno
 *    que se sigue reintentando solo y otro con los intentos agotados.
 *
 * Imprime una línea JSON con los ids que necesita el recorrido.
 */

use App\Models\CustomerProfile;
use App\Models\Invoice;
use App\Models\PaymentMethod;
use App\Models\Role;
use App\Models\Router;
use App\Models\SuspensionActionLog;
use App\Models\Tenant;
use App\Models\User;
use App\Support\ReconnectionOutcome;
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

$pass = getenv('E2E_ADMIN_PASS');
$port = (int) getenv('E2E_ROUTER_PORT');
if (!$pass || strlen($pass) < 12 || !$port) {
    fwrite(STDERR, "Faltan E2E_ADMIN_PASS o E2E_ROUTER_PORT (los pone el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Reconexión E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);

User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => getenv('E2E_ADMIN_USER'),
    'user_name'         => 'Admin',
    'user_lastname'     => 'Reconexión',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

PaymentMethod::firstOrCreate(['tenant_id' => $tenant->id, 'name' => 'Efectivo'], ['is_active' => true]);

// `vpn_username` obliga a preguntarle al CORE la IP viva, y el CORE del
// recorrido está mudo: es el peor caso real, no sólo el router colgado.
$router = Router::create([
    'tenant_id'    => $tenant->id,
    'name'         => 'Router simulado',
    'status'       => 'active',
    'ip'           => '127.0.0.1',
    'puerto_api'   => $port,
    'vpn_username' => 'e2e-simulado',
    'user_rb'      => 'e2e',
    'password_rb'  => 'e2e',
]);

$otro = Router::create([
    'tenant_id'   => $tenant->id,
    'name'        => 'Router caído',
    'status'      => 'active',
    'ip'          => '127.0.0.2',
    'user_rb'     => 'e2e',
    'password_rb' => 'e2e',
]);

$cliente = function (string $nombre, string $apellido, Router $r, string $ip, bool $activo) use ($tenant): User {
    $user = User::factory()->create(['tenant_id' => $tenant->id, 'email_verified_at' => now()]);
    CustomerProfile::create([
        'user_id'        => $user->id,
        'tenant_id'      => $tenant->id,
        'name'           => $nombre,
        'last_name'      => $apellido,
        'router_id'      => $r->id,
        'ip_user'        => $ip,
        'status'         => $activo,
        'service_status' => $activo ? 'activo' : 'suspendido',
    ]);

    return $user;
};

$cortado = $cliente('Marta', 'Cortada', $router, '10.77.0.5', false);
Invoice::create([
    'tenant_id'    => $tenant->id,
    'customer_id'  => $cortado->id,
    'number'       => 'E2E-1',
    'issue_date'   => now()->subDays(30),
    'due_date'     => now()->subDays(10),
    'period_start' => now()->subMonth()->startOfMonth(),
    'period_end'   => now()->subMonth()->endOfMonth(),
    'subtotal'     => 25000,
    'total'        => 25000,
    'balance_due'  => 25000,
    'status'       => 'overdue',
]);

$enCurso = $cliente('Pedro', 'En Curso', $otro, '10.77.1.5', true);
$agotado = $cliente('Rosa', 'Agotada', $otro, '10.77.1.6', true);
$cliente('Luis', 'Al Día', $otro, '10.77.1.7', true);

foreach ([
    [$enCurso, ReconnectionOutcome::PENDIENTE_EN_CURSO, 1],
    [$agotado, ReconnectionOutcome::PENDIENTE_ERROR_MIKROTIK, SuspensionActionLog::MAX_ATTEMPTS],
] as [$user, $outcome, $attempts]) {
    SuspensionActionLog::create([
        'router_id'     => $otro->id,
        'customer_id'   => $user->id,
        'ip'            => '10.77.1.5',
        'action'        => SuspensionActionLog::ACTION_UNSUSPEND,
        'reason'        => SuspensionActionLog::REASON_AUTO_RECONNECT,
        'outcome'       => $outcome,
        'status'        => SuspensionActionLog::STATUS_FAILED,
        'attempts'      => $attempts,
        'next_retry_at' => now()->addHours(2),
        'error_message' => 'No se pudo quitar la IP de la lista de suspendidos: el router no respondió a tiempo.',
    ]);
}

echo json_encode([
    'router_id'  => $router->id,
    'cortado_id' => $cortado->id,
    'en_curso_id' => $enCurso->id,
    'agotado_id' => $agotado->id,
]), PHP_EOL;

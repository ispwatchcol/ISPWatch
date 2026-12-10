<?php

/**
 * Siembra del recorrido tests/Browser/router-script-y-pantallas.mjs.
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base.
 *
 * Dos routers del mismo tenant:
 *  - RB NUEVO: nunca se le generó el script del central (sin vpn_username).
 *  - CORE_TOCAIMA_E2E: ya tiene el script; el central simulado del .mjs lo da
 *    por conectado en 172.16.<tenant>.248. Es el caso del bug: al abrir
 *    «Editar router» aparecía como si nunca se hubiera configurado.
 *
 * Imprime una línea JSON con lo que el recorrido necesita.
 */

use App\Models\CutType;
use App\Models\Role;
use App\Models\ScriptVersion;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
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

$user = getenv('E2E_ADMIN_USER') ?: 'admin_routers';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Routers E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);

$admin = User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => $user,
    'user_name'         => 'Admin',
    'user_lastname'     => 'Routers',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

auth()->setUser($admin);

// Catálogos que pide «Nuevo router» (la versión de RouterOS es obligatoria).
ScriptVersion::create(['version' => 'v6']);
ScriptVersion::create(['version' => 'v7']);
CutType::create(['name' => CutType::AUTOMATIC]);

$nuevo = Router::create([
    'name'                => 'RB NUEVO',
    'tenant_id'           => $tenant->id,
    'status'              => 'active',
    'pppoe'               => true,
    'agregar_cliente_mkt' => true,
]);

$tocaima = Router::create([
    'name'                => 'CORE_TOCAIMA_E2E',
    'tenant_id'           => $tenant->id,
    'status'              => 'active',
    'ip'                  => "172.16.{$tenant->id}.200",
    'vpn_username'        => 'e2eTunel01',
    'vpn_password'        => 'clave-vpn-e2e',
    'user_rb'             => 'ispwatch',
    'firmware_version'    => 'v7',
    'password_rb'         => 'clave-rb-e2e',
    'pppoe'               => true,
    'agregar_cliente_mkt' => true,
    'lan_interface'       => 'ether2',
    'rangos_ip'           => "10.72.103.0/24",
]);

echo json_encode([
    'tenant_id'  => $tenant->id,
    'nuevo_id'   => $nuevo->id,
    'tocaima_id' => $tocaima->id,
    'vpn_user'   => 'e2eTunel01',
]), PHP_EOL;

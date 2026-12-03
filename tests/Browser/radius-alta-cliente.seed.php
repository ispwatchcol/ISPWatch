<?php

/**
 * Siembra del recorrido tests/Browser/radius-alta-cliente.mjs (§ 148).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base.
 *
 * Reproduce el piloto de CNO (2026-12-02): un tenant con
 *  - PILOTO-AAA: router lógico con RADIUS activo, sin IP, sin credenciales,
 *    sin rangos IP y sin días de facturación;
 *  - RB PPPOE: un router clásico con Control PPPOE, para comparar;
 *  - el plan PPPoE PILOTO-AAA-5M y un plan Queue «10 MEGAS RADIO» que un
 *    router RADIUS NO debe ofrecer.
 *
 * Imprime una línea JSON con lo que el recorrido necesita.
 */

use App\Models\Plan;
use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Database\Seeders\TypePlansSeeder;
use Illuminate\Support\Facades\DB;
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

$user = getenv('E2E_ADMIN_USER') ?: 'admin_radius';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Radius E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);
// El alta le asigna al cliente el rol «Cliente» del tenant; sin él, el INSERT
// del usuario cae en un role_id inexistente y la FK lo rechaza.
Role::create(['name' => 'Cliente', 'code' => 'client', 'permissions' => [], 'tenant_id' => $tenant->id]);

$admin = User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => $user,
    'user_name'         => 'Admin',
    'user_lastname'     => 'Radius',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

// BelongsToTenant pone el tenant_id del usuario autenticado.
auth()->setUser($admin);

(new TypePlansSeeder())->run();
$tipo = fn (string $code) => DB::table('type_plans')->where('code', $code)->value('id');

$piloto = Router::create([
    'name'      => 'PILOTO-AAA',
    'tenant_id' => $tenant->id,
    'status'    => 'active',
    'radius'    => true,
]);

$clasico = Router::create([
    'name'        => 'RB PPPOE',
    'tenant_id'   => $tenant->id,
    'status'      => 'active',
    'pppoe'       => true,
    'ip'          => '10.99.0.2',
    'user_rb'     => 'admin',
    'password_rb' => 'secreta-e2e',
]);

$planPppoe = Plan::create([
    'tenant_id'    => $tenant->id,
    'name'         => 'PILOTO-AAA-5M',
    'speed_down'   => '5M',
    'speed_up'     => '5M',
    'cost_product' => 0,
    'type'         => 'pppoe',
    'type_plan_id' => $tipo('pppoe'),
]);

Plan::create([
    'tenant_id'    => $tenant->id,
    'name'         => '10 MEGAS RADIO',
    'speed_down'   => '10M',
    'speed_up'     => '10M',
    'cost_product' => 105000,
    'type'         => 'queue',
    'type_plan_id' => $tipo('queue'),
]);

echo json_encode([
    'piloto_id'  => $piloto->id,
    'clasico_id' => $clasico->id,
    'plan_id'    => $planPppoe->id,
]), PHP_EOL;

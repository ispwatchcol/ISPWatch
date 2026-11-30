<?php

/**
 * Siembra del recorrido tests/Browser/metricas-tickets.mjs (KAN-129 · R2a).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base: crea usuarios y tickets.
 *
 * Deja un ISP en flujo FORMAL con:
 *  - un administrador de prueba (`E2E_ADMIN_USER`, contraseña `E2E_ADMIN_PASS`,
 *    que genera el .mjs en cada corrida);
 *  - dos routers, «Torre Norte» y «Torre Sur», con un cliente cada uno;
 *  - cinco tickets restablecidos en 1, 4 y 20 h (Norte) y 2 y 8 h (Sur), y uno
 *    abierto que no entra en los tiempos.
 *
 * Cifras calculadas a mano (PERCENTILE.INC), que el recorrido compara:
 *  - todos: 1, 2, 4, 8, 20 → mediana 4 · P90 15,2 · P95 17,6 · promedio 7;
 *  - Torre Sur: 2, 8 → mediana 5 · P90 7,4 · P95 7,7 · promedio 5.
 *
 * Imprime una línea JSON con los ids que necesita el recorrido.
 */

use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\Router;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Support\Carbon;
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

$user = getenv('E2E_ADMIN_USER') ?: 'admin_metricas';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Métricas E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);

User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => $user,
    'user_name'         => 'Admin',
    'user_lastname'     => 'Métricas',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

$norte = Router::create(['tenant_id' => $tenant->id, 'name' => 'Torre Norte', 'status' => 'active']);
$sur   = Router::create(['tenant_id' => $tenant->id, 'name' => 'Torre Sur', 'status' => 'active']);

$cliente = function (Router $router, string $nombre) use ($tenant): User {
    $u = User::factory()->create(['tenant_id' => $tenant->id, 'email_verified_at' => now()]);
    CustomerProfile::create([
        'user_id' => $u->id, 'name' => $nombre, 'last_name' => 'E2E',
        'status' => true, 'service_status' => 'activo', 'router_id' => $router->id,
    ]);

    return $u;
};
$deNorte = $cliente($norte, 'Ana');
$deSur   = $cliente($sur, 'Luis');

// Radicados hace tres días a las 15:00 UTC (10:00 en Bogotá).
$radicado = Carbon::now('UTC')->subDays(3)->setTime(15, 0);

$ticket = function (User $c, ?int $horas, string $asunto) use ($tenant, $radicado): SupportTicket {
    $t = SupportTicket::create([
        'tenant_id' => $tenant->id, 'user_id' => $c->id, 'subject' => $asunto,
        'status' => $horas === null ? 'radicado' : 'servicio_restablecido',
        'priority' => 'medium', 'category' => 'technical',
    ]);

    // Fechas fijas por `DB::table`, como en TicketReportsTest: el recorrido
    // compara contra cifras calculadas a mano.
    DB::table('support_ticket')->where('id', $t->id)->update([
        'created_at'  => $radicado->format('Y-m-d H:i:s'),
        'resolved_at' => $horas === null ? null : $radicado->copy()->addHours($horas)->format('Y-m-d H:i:s'),
    ]);

    return $t;
};

$ids = [
    $ticket($deNorte, 1, 'Sin señal 1 h')->id,
    $ticket($deNorte, 4, 'Lento 4 h')->id,
    $ticket($deNorte, 20, 'Caído 20 h')->id,
    $ticket($deSur, 2, 'Intermitente 2 h')->id,
    $ticket($deSur, 8, 'Sin señal 8 h')->id,
];
$abierto = $ticket($deSur, null, 'Abierto sin resolver')->id;

echo json_encode([
    'router_sur'  => $sur->id,
    'tickets'     => $ids,
    'abierto'     => $abierto,
]), PHP_EOL;

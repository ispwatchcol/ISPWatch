<?php

/**
 * Siembra del recorrido tests/Browser/incidentes-masivos.mjs (KAN-129 · R2b).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base: crea usuarios y tickets.
 *
 * Deja un ISP en flujo FORMAL con:
 *  - un administrador (`E2E_ADMIN_USER`) y un técnico SIN `ticket_edit`
 *    (`E2E_TECH_USER`), con la contraseña `E2E_ADMIN_PASS` que genera el .mjs;
 *  - «Nodo Centro» y «Nodo Norte»;
 *  - Ana y Luis en Nodo Centro, con un ticket abierto cada uno; Marta, con dos
 *    tickets del mismo problema; Pedro en Nodo Norte, con uno;
 *  - un incidente masivo YA restablecido en Nodo Norte: 40 servicios durante
 *    120 minutos = 4.800 minutos-cliente, con un asociado que se restableció a
 *    las 30 horas y que NO debe contar en los tiempos.
 *
 * Imprime una línea JSON con los ids que necesita el recorrido.
 *
 * Con `atrasar <id> <minutos>` no siembra: mueve hacia atrás el radicado de un
 * ticket, para que el incidente creado desde la pantalla tenga una duración
 * que comprobar.
 */

use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\Sectorial;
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

if (($argv[1] ?? null) === 'atrasar') {
    DB::table('support_ticket')->where('id', (int) $argv[2])->update([
        'created_at' => Carbon::now('UTC')->subMinutes((int) $argv[3])->format('Y-m-d H:i:s'),
    ]);
    echo json_encode(['atrasado' => (int) $argv[2]]), PHP_EOL;
    exit(0);
}

$user = getenv('E2E_ADMIN_USER') ?: 'admin_masivos';
$tech = getenv('E2E_TECH_USER') ?: 'tecnico_masivos';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Masivos E2E']);
$admin  = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);
$mesa   = Role::create([
    'name' => 'Técnico', 'code' => 'tecnico', 'tenant_id' => $tenant->id,
    'permissions' => ['ticket_view', 'ticket_transition', 'ticket_note', 'ticket_diagnose', 'ticket_view_history'],
]);

foreach ([[$user, $admin, 'Admin'], [$tech, $mesa, 'Técnico']] as [$login, $rol, $nombre]) {
    User::factory()->create([
        'tenant_id'         => $tenant->id,
        'role_id'           => $rol->id,
        'email_tenant'      => $login,
        'user_name'         => $nombre,
        'user_lastname'     => 'Masivos',
        'password'          => Hash::make($pass),
        'email_verified_at' => now(),
    ]);
}

$centro = Sectorial::create(['tenant_id' => $tenant->id, 'name' => 'Nodo Centro', 'element_type' => 'nodo']);
$norte  = Sectorial::create(['tenant_id' => $tenant->id, 'name' => 'Nodo Norte', 'element_type' => 'nodo']);

$cliente = function (string $nombre, ?Sectorial $elemento) use ($tenant): User {
    $u = User::factory()->create([
        'tenant_id' => $tenant->id, 'user_name' => $nombre, 'user_lastname' => 'E2E', 'email_verified_at' => now(),
    ]);
    CustomerProfile::create([
        'user_id' => $u->id, 'name' => $nombre, 'last_name' => 'E2E',
        'status' => true, 'service_status' => 'activo', 'sectorial_id' => $elemento?->id,
    ]);

    return $u;
};
$ana   = $cliente('Ana', $centro);
$luis  = $cliente('Luis', $centro);
$marta = $cliente('Marta', null);
$pedro = $cliente('Pedro', $norte);

$ticket = fn (array $datos): SupportTicket => SupportTicket::create($datos + [
    'tenant_id' => $tenant->id, 'status' => 'radicado', 'priority' => 'medium', 'category' => 'technical',
]);

/** Fechas fijas por `DB::table`: el recorrido compara contra cifras calculadas a mano. */
$fechar = fn (SupportTicket $t, Carbon $radicado, ?Carbon $resuelto = null) => DB::table('support_ticket')
    ->where('id', $t->id)->update([
        'created_at'  => $radicado->format('Y-m-d H:i:s'),
        'resolved_at' => $resuelto?->format('Y-m-d H:i:s'),
    ]);

$haceTresDias = Carbon::now('UTC')->subDays(3);

$viejo = $ticket([
    'user_id' => null, 'modality' => 'masivo', 'sectorial_id' => $norte->id, 'status' => 'servicio_restablecido',
    'subject' => 'Caída anterior de Nodo Norte', 'affected_services' => 40, 'affected_services_basis' => 'confirmado',
]);
$fechar($viejo, $haceTresDias, $haceTresDias->copy()->addMinutes(120));

$hijoViejo = $ticket([
    'user_id' => $marta->id, 'parent_ticket_id' => $viejo->id, 'status' => 'servicio_restablecido',
    'subject' => 'Sin servicio (asociado de la caída anterior)',
]);
$fechar($hijoViejo, $haceTresDias, $haceTresDias->copy()->addHours(30));

echo json_encode([
    'cliente_ana'     => $ana->id,
    'ana'             => $ticket(['user_id' => $ana->id, 'subject' => 'Ana sin internet'])->id,
    'luis'            => $ticket(['user_id' => $luis->id, 'subject' => 'Luis sin internet'])->id,
    'marta_original'  => $ticket(['user_id' => $marta->id, 'subject' => 'Internet lento'])->id,
    'marta_repetido'  => $ticket(['user_id' => $marta->id, 'subject' => 'Sigue lento el internet'])->id,
    'pedro'           => $ticket(['user_id' => $pedro->id, 'subject' => 'Pedro sin internet'])->id,
    'viejo'           => $viejo->id,
]), PHP_EOL;

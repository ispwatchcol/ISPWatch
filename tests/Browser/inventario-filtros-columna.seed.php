<?php

/**
 * Siembra del recorrido tests/Browser/inventario-filtros-columna.mjs (§ 147).
 *
 * Lo ejecuta el propio .mjs contra un SQLite desechable (APP_ENV=testing,
 * DB_CONNECTION=sqlite, DB_DATABASE=<archivo temporal>). Se niega a correr con
 * cualquier otra base.
 *
 * Deja un tenant con un administrador de prueba (`E2E_ADMIN_USER` /
 * `E2E_ADMIN_PASS`), un técnico «Carlos Prueba» y un inventario parecido al de
 * Chaguaní (2026-12-02):
 *  - 14 «V.SOL ROUTER V2801S-B» en bodega CHAGUANI, uno con MAC AA:BB:CC:00:23:A1;
 *  - el mismo número de serie cargado dos veces: VSOL00239DF8 (router, en
 *    bodega) y VISOL00239DF8 (ONU, asignada a Carlos);
 *  - 2 «V-SOL ONU V2801S-B» más en BODEGA NORTE, de otro proveedor.
 *
 * Imprime una línea JSON con lo que el recorrido necesita.
 */

use App\Models\InventoryBranch;
use App\Models\InventoryDevice;
use App\Models\InventoryProvider;
use App\Models\InventoryStock;
use App\Models\Role;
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

$user = getenv('E2E_ADMIN_USER') ?: 'admin_filtros';
$pass = getenv('E2E_ADMIN_PASS');
if (!$pass || strlen($pass) < 12) {
    fwrite(STDERR, "Falta E2E_ADMIN_PASS (la genera el .mjs).\n");
    exit(2);
}

// role_id 1 lo deja pasar CheckPermission siempre: se quema con un global.
Role::create(['name' => 'Superadmin global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);

$tenant = Tenant::factory()->create(['name' => 'ISP Filtros E2E']);
$rol    = Role::create(['name' => 'Administrador', 'code' => 'admin', 'permissions' => ['*'], 'tenant_id' => $tenant->id]);

$admin = User::factory()->create([
    'tenant_id'         => $tenant->id,
    'role_id'           => $rol->id,
    'email_tenant'      => $user,
    'user_name'         => 'Admin',
    'user_lastname'     => 'Filtros',
    'password'          => Hash::make($pass),
    'email_verified_at' => now(),
]);

$carlos = User::factory()->create([
    'tenant_id'     => $tenant->id,
    'role_id'       => $rol->id,
    'name'          => 'Carlos Prueba',
    'user_name'     => 'Carlos',
    'user_lastname' => 'Prueba',
]);

// BelongsToTenant pone el tenant_id del usuario autenticado.
auth()->setUser($admin);

$chaguani = InventoryBranch::create(['name' => 'CHAGUANI']);
$norte    = InventoryBranch::create(['name' => 'BODEGA NORTE']);
$syscom   = InventoryProvider::create(['name' => 'SYSCOM']);
$otro     = InventoryProvider::create(['name' => 'REDES ANDINAS']);

$router = InventoryStock::create(['brand' => 'V.SOL', 'model' => 'ROUTER V2801S-B', 'price' => 0, 'is_serialized' => true]);
$onu    = InventoryStock::create(['brand' => 'V-SOL', 'model' => 'ONU V2801S-B', 'price' => 0, 'is_serialized' => true]);

$enBodega = fn (InventoryStock $stock, string $serial, InventoryBranch $branch, InventoryProvider $prov, ?string $mac = null) =>
    InventoryDevice::create([
        'stock_id'    => $stock->id,
        'provider_id' => $prov->id,
        'branch_id'   => $branch->id,
        'status'      => InventoryDevice::STATUS_STOCK,
        'serial'      => $serial,
        'mac'         => $mac,
    ]);

$seriales = [
    'VSOL0023AB18', 'VSOL0023A8BC', 'VSOL00239920', 'VSOL0023939C', 'VSOL002395A4', 'VSOL0023A20C',
    'VSOL00239020', 'VSOL0023A368', 'VSOL0023AD98', 'VSOL0023A7C0', 'VSOL0023A7E4', 'VSOL0023AAB8',
];
foreach ($seriales as $serial) {
    $enBodega($router, $serial, $chaguani, $syscom);
}
$conMac = $enBodega($router, 'VSOL0023A4F4', $chaguani, $syscom, 'AA:BB:CC:00:23:A1');
$bien   = $enBodega($router, 'VSOL00239DF8', $chaguani, $syscom);

$mal = InventoryDevice::create([
    'stock_id'    => $onu->id,
    'provider_id' => $syscom->id,
    'user_id'     => $carlos->id,
    'status'      => InventoryDevice::STATUS_ASSIGNED,
    'serial'      => 'VISOL00239DF8',
]);

$enBodega($onu, 'VSOL00755BC9', $norte, $otro);
$enBodega($onu, 'VSOL00755E71', $norte, $otro);

echo json_encode([
    'total'          => InventoryDevice::count(),
    'id_con_mac'     => $conMac->id,
    'id_bien'        => $bien->id,
    'id_mal'         => $mal->id,
]), PHP_EOL;

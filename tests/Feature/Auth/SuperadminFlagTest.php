<?php

namespace Tests\Feature\Auth;

use App\Constants\Permissions;
use App\Models\CustomerProfile;
use App\Models\Role;
use App\Models\SupportTicket;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-129 · R3 — `users.is_superadmin` sale de una migración y se lee igual en
 * SQLite y en PostgreSQL.
 *
 * Los usuarios se releen SIEMPRE de la base: fijar el atributo en memoria, como
 * hacían las pruebas cuando la columna no existía, esconde justo el fallo que
 * aquí se persigue (SQLite devuelve 1, y `1 !== true`).
 */
class SuperadminFlagTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        // `role_id` 1 pasa siempre por CheckPermission: que no lo lleve nadie.
        Role::create(['name' => 'Global', 'code' => 'superadmin', 'permissions' => ['*'], 'tenant_id' => null]);
        if (! Role::find(1)) {
            Role::forceCreate(['id' => 1, 'name' => 'Uno', 'permissions' => [], 'tenant_id' => null]);
        }
    }

    private function usuario(?Tenant $tenant, array $permisos, bool $superadmin = false): User
    {
        $rol = Role::create([
            'name' => 'Rol ' . uniqid(), 'code' => 'staff', 'permissions' => $permisos, 'tenant_id' => $tenant?->id,
        ]);
        $user = User::factory()->create(['tenant_id' => $tenant?->id, 'role_id' => $rol->id]);

        if ($superadmin) {
            DB::table('users')->where('id', $user->id)->update(['is_superadmin' => true]);
        }

        return User::findOrFail($user->id);
    }

    private function ticketDe(Tenant $tenant): void
    {
        $cliente = User::factory()->create(['tenant_id' => $tenant->id]);
        CustomerProfile::create(['user_id' => $cliente->id, 'name' => 'Ana', 'last_name' => 'Ruiz', 'status' => true]);
        SupportTicket::create([
            'tenant_id' => $tenant->id, 'user_id' => $cliente->id, 'subject' => 'Sin internet',
            'status' => 'open', 'priority' => 'medium', 'category' => 'technical',
        ]);
    }

    private function migracion(): Migration
    {
        return require database_path('migrations/2026_12_11_000001_add_is_superadmin_to_users_table.php');
    }

    // ── Tablero de soporte ───────────────────────────────────────────────

    #[Test]
    public function el_superadmin_leido_de_la_base_ve_el_tablero_de_todos_los_isp(): void
    {
        $this->ticketDe(Tenant::factory()->create());
        $this->ticketDe(Tenant::factory()->create());

        $this->actingAs($this->usuario(null, [Permissions::TICKET_EXPORT], superadmin: true))
            ->getJson('/api/support/statistics')
            ->assertOk()
            ->assertJsonPath('total_tickets', 2);
    }

    #[Test]
    public function un_usuario_normal_no_ve_el_tablero_global(): void
    {
        $propio = Tenant::factory()->create();
        $this->ticketDe($propio);
        $this->ticketDe(Tenant::factory()->create());

        $this->actingAs($this->usuario(null, [Permissions::TICKET_EXPORT]))
            ->getJson('/api/support/statistics')
            ->assertForbidden();

        $this->actingAs($this->usuario($propio, [Permissions::TICKET_EXPORT]))
            ->getJson('/api/support/statistics')
            ->assertOk()
            ->assertJsonPath('total_tickets', 1);
    }

    // ── Otros lectores de la marca ───────────────────────────────────────

    #[Test]
    public function el_centro_de_ayuda_solo_lo_edita_el_superadmin(): void
    {
        $tenant = Tenant::factory()->create();
        $categoria = ['name' => 'Categoría ' . uniqid()];

        $this->actingAs($this->usuario($tenant, [Permissions::VIEW_SETTINGS]))
            ->postJson('/api/help-center/categories', $categoria)->assertForbidden();

        $this->actingAs($this->usuario($tenant, [Permissions::VIEW_SETTINGS], superadmin: true))
            ->postJson('/api/help-center/categories', $categoria)->assertSuccessful();
    }

    #[Test]
    public function la_marca_llega_siempre_como_booleano(): void
    {
        $tenant = Tenant::factory()->create();

        $this->assertTrue($this->usuario($tenant, [], superadmin: true)->is_superadmin);
        $this->assertFalse($this->usuario($tenant, [])->is_superadmin);
    }

    // ── Nadie se asciende solo ───────────────────────────────────────────

    #[Test]
    public function la_asignacion_masiva_no_asciende_a_nadie(): void
    {
        $this->assertFalse((new User())->isFillable('is_superadmin'));

        $user = $this->usuario(Tenant::factory()->create(), []);
        $user->update(['is_superadmin' => true, 'user_name' => 'Cambiado']);

        $this->assertSame('Cambiado', $user->fresh()->user_name);
        $this->assertFalse($user->fresh()->is_superadmin);
    }

    #[Test]
    public function la_api_de_usuarios_ignora_la_marca(): void
    {
        $tenant = Tenant::factory()->create();
        $jefe = $this->usuario($tenant, ['*']);

        $this->actingAs($jefe)->putJson("/api/staff/{$jefe->id}", [
            'role_id' => $jefe->role_id, 'name' => 'Jefe', 'user_name' => 'Jefe', 'user_lastname' => 'Uno',
            'email' => $jefe->email, 'is_superadmin' => true,
        ])->assertOk();

        $this->assertFalse($jefe->fresh()->is_superadmin);
    }

    // ── Migración ────────────────────────────────────────────────────────

    #[Test]
    public function repetir_la_migracion_no_altera_un_valor_existente(): void
    {
        $super = $this->usuario(null, [], superadmin: true);
        $normal = $this->usuario(null, []);

        $this->migracion()->up();

        $this->assertTrue($super->fresh()->is_superadmin);
        $this->assertFalse($normal->fresh()->is_superadmin);
    }

    #[Test]
    public function revertir_la_migracion_no_borra_la_columna(): void
    {
        $super = $this->usuario(null, [], superadmin: true);

        $this->migracion()->down();

        $this->assertTrue(Schema::hasColumn('users', 'is_superadmin'));
        $this->assertTrue($super->fresh()->is_superadmin);
    }

    #[Test]
    public function sin_la_columna_la_migracion_la_crea_en_falso(): void
    {
        $user = $this->usuario(null, []);
        Schema::table('users', fn ($table) => $table->dropColumn('is_superadmin'));

        $this->migracion()->up();

        $this->assertTrue(Schema::hasColumn('users', 'is_superadmin'));
        $this->assertFalse(User::findOrFail($user->id)->is_superadmin);
    }
}

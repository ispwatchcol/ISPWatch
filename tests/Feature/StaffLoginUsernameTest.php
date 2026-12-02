<?php

namespace Tests\Feature;

use App\Models\Role;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * El usuario de acceso del personal (§ 146).
 *
 * El alta de Staff lo guardaba tal como llegaba: con mayúsculas, sin revisar
 * que nadie más lo tuviera, y con el dominio repetido si el operador escribía
 * el correo completo (la pantalla le pega «@dominio»). Editar no lo enviaba
 * nunca, así que tampoco se podía corregir.
 */
class StaffLoginUsernameTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;
    private Role $role;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tenant = Tenant::factory()->create();
        $this->role   = Role::create(['name' => 'StaffManager', 'permissions' => ['view_staff']]);

        Sanctum::actingAs(User::factory()->create([
            'status'    => true,
            'tenant_id' => $this->tenant->id,
            'role_id'   => $this->role->id,
        ]));
    }

    private function alta(array $overrides = [])
    {
        return $this->postJson('/api/staff', array_merge([
            'role_id'       => $this->role->id,
            'name'          => 'Juan Pérez',
            'user_name'     => 'Juan',
            'user_lastname' => 'Pérez',
            'email'         => 'juan.personal@example.com',
            'email_tenant'  => 'Juan_Perez@mi-isp',
            'password'      => 'secreto123',
        ], $overrides));
    }

    private function staff(string $emailTenant, bool $activo = true): User
    {
        return User::factory()->create([
            'email_tenant' => $emailTenant,
            'status'       => $activo,
            'tenant_id'    => $this->tenant->id,
        ]);
    }

    #[Test]
    public function el_alta_guarda_el_usuario_en_minusculas(): void
    {
        $this->alta()->assertCreated();

        $this->assertDatabaseHas('users', ['email_tenant' => 'juan_perez@mi-isp']);
    }

    #[Test]
    public function el_alta_rechaza_el_dominio_repetido(): void
    {
        $this->alta(['email_tenant' => 'juan_perez@mi-isp@mi-isp'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_tenant');

        $this->assertDatabaseMissing('users', ['email' => 'juan.personal@example.com']);
    }

    #[Test]
    public function el_alta_rechaza_un_usuario_sin_nada_antes_de_la_arroba(): void
    {
        // Lo que mandaba la pantalla con el campo vacío: solo «@dominio».
        $this->alta(['email_tenant' => '@mi-isp'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_tenant');
    }

    #[Test]
    public function el_alta_rechaza_un_usuario_que_ya_usa_otra_cuenta_aunque_cambien_las_mayusculas(): void
    {
        $this->staff('juan_perez@mi-isp');

        $this->alta(['email_tenant' => 'JUAN_PEREZ@mi-isp'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_tenant');
    }

    #[Test]
    public function el_alta_libera_el_usuario_de_una_cuenta_desactivada(): void
    {
        $viejo = $this->staff('juan_perez@mi-isp', activo: false);

        $this->alta()->assertCreated();

        $this->assertStringStartsWith('juan_perez@mi-isp_deleted_', $viejo->fresh()->email_tenant);
        $this->assertSame(1, User::where('email_tenant', 'juan_perez@mi-isp')->count());
    }

    #[Test]
    public function editar_corrige_un_usuario_mal_formado(): void
    {
        $juan = $this->staff('Juan_Perez@mi-isp@mi-isp');

        $this->putJson("/api/staff/{$juan->id}", ['email_tenant' => 'juan_perez@mi-isp'])
            ->assertOk();

        $this->assertSame('juan_perez@mi-isp', $juan->fresh()->email_tenant);
    }

    #[Test]
    public function editar_puede_dejar_el_mismo_usuario_con_otras_mayusculas(): void
    {
        // Su propia cuenta no cuenta como «ya lo usa otra cuenta».
        $juan = $this->staff('Juan_Perez@mi-isp');

        $this->putJson("/api/staff/{$juan->id}", ['email_tenant' => 'juan_perez@mi-isp'])
            ->assertOk();

        $this->assertSame('juan_perez@mi-isp', $juan->fresh()->email_tenant);
    }

    #[Test]
    public function editar_sin_usuario_o_con_usuario_vacio_no_le_quita_el_acceso(): void
    {
        $juan = $this->staff('juan_perez@mi-isp');

        $this->putJson("/api/staff/{$juan->id}", ['user_name' => 'Juan Andrés'])->assertOk();
        $this->putJson("/api/staff/{$juan->id}", ['email_tenant' => ''])->assertOk();

        $this->assertSame('juan_perez@mi-isp', $juan->fresh()->email_tenant);
    }

    #[Test]
    public function editar_rechaza_el_usuario_de_otra_cuenta_activa(): void
    {
        $this->staff('maria@mi-isp');
        $juan = $this->staff('juan_perez@mi-isp');

        $this->putJson("/api/staff/{$juan->id}", ['email_tenant' => 'Maria@mi-isp'])
            ->assertStatus(422)
            ->assertJsonValidationErrors('email_tenant');

        $this->assertSame('juan_perez@mi-isp', $juan->fresh()->email_tenant);
    }
}

<?php

namespace Tests\Feature\Router;

use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * «Editar router» tiene que saber si al equipo ya se le generó el script.
 *
 * Antes no lo sabía: el formulario abría con «Activar Script» apagado aunque el
 * router llevara meses conectado al central, y el operador lo leía como «falta
 * configurarlo». La ficha (GET /api/routers/{id}) ahora trae `vpn_configured`.
 */
class RouterShowsVpnConfiguredTest extends TestCase
{
    use RefreshDatabase;

    private Tenant $tenant;

    protected function setUp(): void
    {
        parent::setUp();

        Role::create(['name' => 'Administrador', 'permissions' => ['*']]); // ocupa el id 1
        $this->tenant = Tenant::factory()->create();
        $role = Role::create(['name' => 'Admin routers', 'permissions' => ['manage_routers']]);
        Sanctum::actingAs(User::factory()->create(['tenant_id' => $this->tenant->id, 'role_id' => $role->id]));
    }

    private function router(array $extra = []): Router
    {
        return Router::create(array_merge([
            'name'      => 'RB de prueba',
            'tenant_id' => $this->tenant->id,
            'status'    => 'active',
        ], $extra));
    }

    #[Test]
    public function un_router_al_que_nunca_se_le_genero_el_script_lo_dice(): void
    {
        $router = $this->router();

        $this->getJson("/api/routers/{$router->id}")
            ->assertOk()
            ->assertJsonPath('vpn_configured', false);
    }

    #[Test]
    public function un_router_con_tunel_l2tp_abre_configurado(): void
    {
        $router = $this->router(['vpn_username' => 'e2eTunel01', 'ip' => '172.16.16.248']);

        $this->getJson("/api/routers/{$router->id}")
            ->assertOk()
            ->assertJsonPath('vpn_configured', true)
            ->assertJsonMissingPath('vpn_password');
    }

    #[Test]
    public function con_wireguard_se_mira_la_clave_del_peer(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);

        $sinClave = $this->router(['name' => 'RB sin clave', 'vpn_transport' => Router::TRANSPORT_WIREGUARD, 'vpn_username' => 'viejoL2tp']);
        $conClave = $this->router(['name' => 'RB con clave', 'vpn_transport' => Router::TRANSPORT_WIREGUARD]);
        $conClave->forceFill(['wg_public_key' => 'cGVlci1wdWJsaWMta2V5LWRlLXBydWViYS0wMDAwMDA='])->save();

        // El túnel en uso es WireGuard: un usuario L2TP viejo no cuenta.
        $this->getJson("/api/routers/{$sinClave->id}")->assertJsonPath('vpn_configured', false);
        $this->getJson("/api/routers/{$conClave->id}")->assertJsonPath('vpn_configured', true);
    }
}

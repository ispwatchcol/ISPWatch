<?php

namespace Tests\Feature\Router;

use App\Models\Role;
use App\Models\Router;
use App\Models\Tenant;
use App\Models\User;
use App\Services\MikroTik\PppSecretManager;
use App\Services\MikroTik\WireguardManager;
use App\Services\VpnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * P-146 · *Verificar VPN* revisa el túnel que ISPWatch USA, no siempre L2TP.
 *
 * El caso real (Tocaima, 2026-12-07): el router estaba marcado WireGuard y el
 * botón miraba /ppp active. Dijo «VPN ACTIVA» por un l2tp-client sobrante que
 * ISPWatch no usaba, mientras toda la gestión fallaba, y además le pisaba
 * router.ip con la dirección L2TP.
 */
class VerifyVpnByTransportTest extends TestCase
{
    use RefreshDatabase;

    private function wireguardRouter(array $extra = []): Router
    {
        return Router::create(array_merge([
            'name'          => 'CORE_TOCAIMA',
            'tenant_id'     => null,
            'status'        => 'active',
            'ip'            => '172.18.16.2',
            'vpn_transport' => Router::TRANSPORT_WIREGUARD,
            'wg_address'    => '172.18.16.2',
            'vpn_username'  => 'mL6b8SjaHa',
            'user_rb'       => 'ispwatch',
        ], $extra));
    }

    /**
     * @param array<string, array<string, mixed>> $peers  indexados por comentario, como WireguardManager::peers()
     * @param array<int, array<string, mixed>>    $ppp    tabla /ppp active
     */
    private function service(array $peers, array $ppp = []): VpnService
    {
        $wireguard = new class($peers) extends WireguardManager
        {
            public function __construct(private array $fakePeers)
            {
                parent::__construct();
            }

            public function peers(): array
            {
                return ['success' => true, 'peers' => $this->fakePeers];
            }
        };

        $sessions = new class($ppp) extends PppSecretManager
        {
            public function __construct(private array $sessions)
            {
                // A propósito sin llamar al padre: no queremos abrir conexiones.
            }

            public function getPppActive(): array
            {
                return ['success' => true, 'method' => 'API', 'connections' => $this->sessions];
            }
        };

        return new class($wireguard, $sessions) extends VpnService
        {
            public function __construct(private WireguardManager $fakeWireguard, private PppSecretManager $fakeSessions)
            {
                parent::__construct();
            }

            protected function wireguard(): WireguardManager
            {
                return $this->fakeWireguard;
            }

            protected function pppSessions(): PppSecretManager
            {
                return $this->fakeSessions;
            }
        };
    }

    private function peerFor(Router $router, string $handshake): array
    {
        return [(new WireguardManager())->peerComment($router) => ['last-handshake' => $handshake]];
    }

    #[Test]
    public function con_wireguard_encendido_mira_el_saludo_del_peer(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);
        $router = $this->wireguardRouter();

        $result = $this->service($this->peerFor($router, '1m20s'))->verifyConnection($router);

        $this->assertTrue($result['connected']);
        $this->assertSame(Router::TRANSPORT_WIREGUARD, $result['transport']);
        $this->assertStringContainsString('WireGuard', $result['message']);
        $this->assertSame('1m20s', $result['last_handshake']);
        $this->assertSame('172.18.16.2', $result['assigned_ip']);
        $this->assertNull($result['leftover_l2tp']);
    }

    #[Test]
    public function un_saludo_viejo_es_un_tunel_caido(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);
        $router = $this->wireguardRouter();

        $result = $this->service($this->peerFor($router, '2h4m'))->verifyConnection($router);

        $this->assertFalse($result['connected']);
        $this->assertStringContainsString('2h4m', $result['message']);
    }

    #[Test]
    public function sin_peer_en_el_core_lo_dice(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);
        $router = $this->wireguardRouter();

        $result = $this->service([])->verifyConnection($router);

        $this->assertFalse($result['connected']);
        $this->assertStringContainsString('no tiene registrado el peer', $result['message']);
    }

    #[Test]
    public function el_caso_tocaima_avisa_del_l2tp_sobrante_y_no_pisa_la_ip(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);
        $router = $this->wireguardRouter();

        $result = $this->service(
            $this->peerFor($router, '40s'),
            [['name' => 'mL6b8SjaHa', 'service' => 'l2tp', 'address' => '172.16.16.248', 'caller_id' => '190.14.255.110', 'uptime' => '3h']]
        )->verifyConnection($router);

        $this->assertTrue($result['connected']);
        $this->assertStringContainsString('sigue conectado por L2TP', $result['message']);
        $this->assertSame('172.16.16.248', $result['leftover_l2tp']['address']);
        $this->assertSame('172.18.16.2', $router->fresh()->ip, 'En WireGuard la IP del overlay es fija: no se toca.');
    }

    #[Test]
    public function con_wireguard_apagado_verifica_l2tp_y_corrige_la_ip(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);
        $router = $this->wireguardRouter();

        $result = $this->service(
            [],
            [['name' => 'mL6b8SjaHa', 'service' => 'l2tp', 'address' => '172.16.16.248', 'caller_id' => '190.14.255.110', 'uptime' => '3h']]
        )->verifyConnection($router);

        $this->assertTrue($result['connected']);
        $this->assertSame(Router::TRANSPORT_L2TP, $result['transport']);
        $this->assertSame('172.16.16.248', $router->fresh()->ip);
    }

    #[Test]
    public function la_ficha_del_router_dice_por_que_tunel_lo_gestiona_isp_watch(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        Role::create(['name' => 'Administrador', 'permissions' => ['*']]); // ocupa el id 1
        $tenant = Tenant::factory()->create();
        $role   = Role::create(['name' => 'Admin routers', 'permissions' => ['manage_routers', 'view_plans']]);
        Sanctum::actingAs(User::factory()->create(['tenant_id' => $tenant->id, 'role_id' => $role->id]));

        $router = $this->wireguardRouter(['tenant_id' => $tenant->id]);

        $this->getJson("/api/routers/{$router->id}")
            ->assertOk()
            ->assertJsonPath('vpn_transport', Router::TRANSPORT_WIREGUARD)
            ->assertJsonPath('vpn_transport_effective', Router::TRANSPORT_L2TP);
    }
}

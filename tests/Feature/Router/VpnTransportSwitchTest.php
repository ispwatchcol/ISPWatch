<?php

namespace Tests\Feature\Router;

use App\Models\Router;
use App\Services\MikroTik\PppSecretManager;
use App\Services\MikroTik\RouterEndpointResolver;
use App\Services\VpnService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * WireGuard está APAGADO en ISPWatch: todo router se gestiona por L2TP aunque
 * la base lo marque como WireGuard.
 *
 * El caso real (2026-12-07, Tocaima): en el CORE el WireGuard es de otro
 * aplicativo (Olterra) y el de ISPWatch es L2TP. CORE_TOCAIMA quedó marcado en
 * la base como WireGuard (172.18.16.2) y ISPWatch marcaba ahí: «No se pudo
 * abrir SSH al router 172.18.16.2:22», las altas no se cargaban al router y
 * los clientes que pagaban seguían cortados, con su túnel L2TP vivo al lado.
 */
class VpnTransportSwitchTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function el_interruptor_de_wireguard_viene_apagado(): void
    {
        $this->assertFalse(config('services.mikrotik.wireguard_transport'));
        $this->assertFalse(Router::wireguardTransportEnabled());
    }

    #[Test]
    public function un_router_marcado_wireguard_se_gestiona_por_l2tp_con_el_interruptor_apagado(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        $router = new Router();
        $router->vpn_transport = Router::TRANSPORT_WIREGUARD;

        $this->assertSame(Router::TRANSPORT_L2TP, $router->vpnTransport());
        $this->assertFalse($router->usesWireguard());
    }

    #[Test]
    public function con_el_interruptor_encendido_la_columna_vuelve_a_mandar(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);

        $wireguard = new Router();
        $wireguard->vpn_transport = Router::TRANSPORT_WIREGUARD;

        $l2tp = new Router();
        $l2tp->vpn_transport = Router::TRANSPORT_L2TP;

        $this->assertTrue($wireguard->usesWireguard());
        $this->assertFalse($l2tp->usesWireguard());
    }

    #[Test]
    public function el_resolver_marca_a_la_ip_l2tp_viva_y_no_al_overlay_wireguard(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        // Como quedó CORE_TOCAIMA tras el backfill del 30-jul.
        $router = Router::create([
            'name'          => 'CORE_TOCAIMA',
            'tenant_id'     => null,
            'status'        => 'active',
            'ip'            => '172.18.16.2',
            'vpn_transport' => Router::TRANSPORT_WIREGUARD,
            'wg_address'    => '172.18.16.2',
            'vpn_username'  => 'mL6b8SjaHa',
        ]);

        $resolver = new RouterEndpointResolver($this->coreWithSessions([
            ['name' => 'mL6b8SjaHa', 'service' => 'l2tp', 'address' => '172.16.16.254', 'caller_id' => '190.14.255.110', 'uptime' => '3h'],
        ]));

        $endpoint = $resolver->resolve($router);

        $this->assertSame('172.16.16.254', $endpoint['ip']);
        $this->assertSame('ppp-active', $endpoint['source']);
        $this->assertSame('172.16.16.254', $router->fresh()->ip, 'La IP viva debe quedar en la base');
    }

    #[Test]
    public function el_script_vpn_de_un_router_marcado_wireguard_sale_l2tp(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        // Sin tenant: con tenant, el script sincroniza pool y perfil contra el
        // CORE real. Aquí se mide qué transporte se emite.
        $router = Router::create([
            'name'             => 'CORE_TOCAIMA',
            'tenant_id'        => null,
            'status'           => 'active',
            'ip'               => '172.18.16.2',
            'user_rb'          => 'ispwatch',
            'password_rb'      => 'secreta',
            'firmware_version' => 'v7',
            'vpn_transport'    => Router::TRANSPORT_WIREGUARD,
            'wg_address'       => '172.18.16.2',
        ]);

        $service = new class extends VpnService
        {
            protected function syncPppSecret(string $username, string $password, string $routerName = '', string $profile = 'profile-vpn'): bool
            {
                return true; // el alta del secret en el CORE no es lo que se prueba aquí
            }
        };

        $script = $service->generateScript($router);

        $this->assertStringContainsString('/interface l2tp-client', $script);
        $this->assertStringNotContainsString('/interface/wireguard', $script);
    }

    private function coreWithSessions(array $sessions): PppSecretManager
    {
        return new class($sessions) extends PppSecretManager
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
    }
}

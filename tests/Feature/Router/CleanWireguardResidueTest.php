<?php

namespace Tests\Feature\Router;

use App\Services\MikroTik\WireguardManager;
use Mockery\MockInterface;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * P-146 · `vpn:wireguard-residue`. Sin --apply no escribe nada en el CORE, que
 * es compartido con otro aplicativo; con --apply borra en orden peers →
 * direcciones → interfaz, y se niega si ISPWatch tiene WireGuard encendido.
 */
class CleanWireguardResidueTest extends TestCase
{
    private function inventory(): array
    {
        return [
            'success'    => true,
            'interfaces' => [['.id' => '*A', 'name' => 'ISPWatch-WG']],
            'peers'      => [
                ['.id' => '*1', 'interface' => 'ISPWatch-WG', 'comment' => 'ISPWatch - CORE_TOCAIMA (router 45)', 'last-handshake' => '6d'],
            ],
            'addresses'  => [
                ['.id' => '*10', 'address' => '172.18.16.1/24', 'interface' => 'ISPWatch-WG', 'comment' => 'ISPWatch WG tenant 16'],
            ],
        ];
    }

    #[Test]
    public function sin_apply_solo_lista(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        $this->mock(WireguardManager::class, function (MockInterface $mock) {
            $mock->shouldReceive('coreInventory')->once()->andReturn($this->inventory());
            $mock->shouldNotReceive('removeCoreObject');
        });

        $this->artisan('vpn:wireguard-residue')
            ->expectsOutputToContain('No se borró nada')
            ->assertSuccessful();
    }

    #[Test]
    public function con_apply_retira_en_orden_peers_direcciones_interfaz(): void
    {
        config(['services.mikrotik.wireguard_transport' => false]);

        $this->mock(WireguardManager::class, function (MockInterface $mock) {
            $mock->shouldReceive('coreInventory')->once()->andReturn($this->inventory());
            $mock->shouldReceive('removeCoreObject')->once()->ordered()->with('peer', '*1')->andReturn(['success' => true]);
            $mock->shouldReceive('removeCoreObject')->once()->ordered()->with('address', '*10')->andReturn(['success' => true]);
            $mock->shouldReceive('removeCoreObject')->once()->ordered()->with('interface', '*A')->andReturn(['success' => true]);
        });

        $this->artisan('vpn:wireguard-residue', ['--apply' => true])
            ->expectsOutputToContain('3 objeto(s) retirados')
            ->assertSuccessful();
    }

    #[Test]
    public function con_wireguard_encendido_se_niega_a_retirar(): void
    {
        config(['services.mikrotik.wireguard_transport' => true]);

        $this->mock(WireguardManager::class, function (MockInterface $mock) {
            $mock->shouldNotReceive('coreInventory');
            $mock->shouldNotReceive('removeCoreObject');
        });

        $this->artisan('vpn:wireguard-residue', ['--apply' => true])
            ->expectsOutputToContain('ENCENDIDO')
            ->assertFailed();
    }

    #[Test]
    public function si_el_core_no_responde_falla_sin_tocar_nada(): void
    {
        $this->mock(WireguardManager::class, function (MockInterface $mock) {
            $mock->shouldReceive('coreInventory')->once()->andReturn(['success' => false, 'message' => 'No se pudo conectar a la API del CORE']);
            $mock->shouldNotReceive('removeCoreObject');
        });

        $this->artisan('vpn:wireguard-residue', ['--apply' => true])
            ->expectsOutputToContain('No se pudo leer el CORE')
            ->assertFailed();
    }
}

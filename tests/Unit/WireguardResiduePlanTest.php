<?php

namespace Tests\Unit;

use App\Support\WireguardResidue;
use PHPUnit\Framework\TestCase;

/**
 * P-146 · Qué dejó ISPWatch de WireGuard en el CORE y qué se puede retirar.
 *
 * El CORE es compartido con otro aplicativo (Olterra), cuyo transporte ES
 * WireGuard. Cada prueba de «se deja» protege algo que no es de ISPWatch o que
 * todavía alguien usa.
 */
class WireguardResiduePlanTest extends TestCase
{
    private const IFACE = ['.id' => '*A', 'name' => 'ISPWatch-WG', 'comment' => 'ISPWatch WireGuard CORE'];

    private function peer(string $id, string $comment, ?string $handshake, string $iface = 'ISPWatch-WG'): array
    {
        return array_filter([
            '.id'             => $id,
            'interface'       => $iface,
            'comment'         => $comment,
            'allowed-address' => '172.18.16.2/32',
            'last-handshake'  => $handshake,
        ], fn ($v) => $v !== null);
    }

    private function ourAddress(string $id = '*10'): array
    {
        return ['.id' => $id, 'address' => '172.18.16.1/24', 'interface' => 'ISPWatch-WG', 'comment' => 'ISPWatch WG tenant 16'];
    }

    private function actions(array $rows): array
    {
        return array_column($rows, 'action', 'id');
    }

    public function test_sin_uso_se_retira_todo_lo_de_isp_watch(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE],
            [
                $this->peer('*1', 'ISPWatch - CORE_TOCAIMA (router 45)', '3d2h'),
                $this->peer('*2', 'ISPWatch - CORE_VEGA (router 12)', null), // nunca saludó
            ],
            [$this->ourAddress()],
            60
        );

        $this->assertSame(['*1' => 'remove', '*2' => 'remove'], $this->actions($plan['peers']));
        $this->assertSame('remove', $plan['addresses'][0]['action']);
        $this->assertSame('remove', $plan['interface']['action']);
        $this->assertSame('*A', $plan['interface']['id']);
    }

    public function test_un_peer_en_uso_se_queda_y_la_interfaz_tambien(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE],
            [
                $this->peer('*1', 'ISPWatch - CORE_TOCAIMA (router 45)', '45s'),
                $this->peer('*2', 'ISPWatch - CORE_VEGA (router 12)', '5d'),
            ],
            [$this->ourAddress()],
            60
        );

        $this->assertSame(['*1' => 'keep', '*2' => 'remove'], $this->actions($plan['peers']));
        $this->assertSame('keep', $plan['interface']['action']);
        $this->assertStringContainsString('en uso', $plan['interface']['reason']);
        $this->assertSame('keep', $plan['addresses'][0]['action'], 'Con la interfaz en uso, su dirección hace falta.');
    }

    public function test_un_peer_ajeno_en_la_interfaz_nunca_se_toca_y_la_retiene(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE],
            [$this->peer('*9', 'olterra-demo-CORE_VIOTA', '10d')],
            [$this->ourAddress()],
            60
        );

        $this->assertSame('keep', $plan['peers'][0]['action']);
        $this->assertSame('keep', $plan['interface']['action']);
        $this->assertStringContainsString('no es de ISPWatch', $plan['interface']['reason']);
    }

    public function test_lo_de_otras_interfaces_ni_se_mira(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE, ['.id' => '*B', 'name' => 'olterra-wg']],
            [$this->peer('*7', 'ISPWatch - CORE_TOCAIMA (router 45)', '9d', 'olterra-wg')],
            [['.id' => '*20', 'address' => '172.18.16.1/24', 'interface' => 'olterra-wg', 'comment' => 'ISPWatch WG tenant 16']],
            60
        );

        $this->assertSame([], $plan['peers']);
        $this->assertSame([], $plan['addresses']);
        $this->assertSame('remove', $plan['interface']['action']);
    }

    public function test_una_direccion_ajena_en_la_interfaz_la_retiene(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE],
            [],
            [['.id' => '*30', 'address' => '198.18.1.254/24', 'interface' => 'ISPWatch-WG', 'comment' => 'olterra']],
            60
        );

        $this->assertSame('keep', $plan['interface']['action']);
        $this->assertSame('keep', $plan['addresses'][0]['action']);
    }

    public function test_un_saludo_ilegible_no_se_da_por_sin_uso(): void
    {
        $plan = WireguardResidue::plan(
            [self::IFACE],
            [$this->peer('*1', 'ISPWatch - CORE_TOCAIMA (router 45)', 'hace un rato')],
            [],
            60
        );

        $this->assertSame('keep', $plan['peers'][0]['action']);
        $this->assertSame('keep', $plan['interface']['action']);
    }

    public function test_sin_interfaz_no_hay_nada_que_retirar(): void
    {
        $plan = WireguardResidue::plan([], [], [], 60);

        $this->assertFalse($plan['interface']['present']);
        $this->assertSame('keep', $plan['interface']['action']);
    }
}

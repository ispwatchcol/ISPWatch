<?php

namespace Tests\Unit;

use App\Services\MikroTik\MikroTikApiProtocol;
use App\Services\MikroTik\MikroTikConnectionManager;
use App\Services\MikroTik\SuspensionManager;
use Mockery;
use Tests\TestCase;

/**
 * Lo que dice el corte cuando el CORE no llega al router.
 *
 * Antes el texto crudo de RouterOS («action timed out») viajaba tal cual, y ni
 * siquiera hasta el panel. Ahora el corte habla como la carga de clientes:
 * qué salto falló y qué revisar.
 */
class SuspensionManagerRunErrorTest extends TestCase
{
    private function explain(string $runError, ?int $port = null): string
    {
        $manager = new class(Mockery::mock(MikroTikConnectionManager::class), Mockery::mock(MikroTikApiProtocol::class)) extends SuspensionManager
        {
            public function explainForTest(string $runError, string $ip, ?int $port): string
            {
                return $this->explainSshExecRunError($runError, $ip, $port);
            }
        };

        return $manager->explainForTest($runError, '172.16.16.248', $port);
    }

    public function test_un_timeout_manda_primero_al_firewall_del_router(): void
    {
        $msg = $this->explain('action timed out - try again, if error continues contact MikroTik support (13)');

        $this->assertStringContainsString('172.16.16.248:22', $msg);
        $this->assertStringContainsString('ISPWatch-CORE-MGMT', $msg);
        $this->assertStringContainsString('action timed out', $msg, 'El texto del router se conserva al final.');
    }

    public function test_una_clave_rechazada_no_se_confunde_con_un_fallo_de_conexion(): void
    {
        $msg = $this->explain('failure: authentication failure (/system/ssh-exec; line 1)', 2200);

        $this->assertStringContainsString('RECHAZÓ', $msg);
        $this->assertStringContainsString('172.16.16.248:2200', $msg);
    }

    public function test_cualquier_otro_error_se_deja_como_lo_dijo_el_router(): void
    {
        $this->assertSame('Error: not enough permissions (9)', $this->explain('not enough permissions (9)'));
    }
}

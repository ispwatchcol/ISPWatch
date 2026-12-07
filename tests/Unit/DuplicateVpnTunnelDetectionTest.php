<?php

namespace Tests\Unit;

use App\Services\MikroTik\PppSecretManager;
use PHPUnit\Framework\TestCase;

/**
 * Dos túneles L2TP discando desde la MISMA IP pública no son redundancia: se
 * reciclan entre sí y dejan al router con dos direcciones de overlay, así que
 * todo lo que el CORE inicia hacia él muere a mitad de camino.
 *
 * Medido en producción el 2026-08-13 sobre CORE_SAN_ISIDRO: sus dos sesiones
 * (`6hRZFLsOnM` y el huérfano `SV5YANDeKg`) entraban desde 190.14.255.100 y
 * reciclaban cada 1-2 minutos, mientras la sesión que no compartía pública
 * llevaba 1h44m intacta. La lectura de interfaces WAN fallaba y el botón
 * "Verificar VPN" seguía diciendo "✅ VPN ACTIVA", sin nada que relacionara
 * ambas cosas.
 */
class DuplicateVpnTunnelDetectionTest extends TestCase
{
    /** Tabla /ppp active tal como la devolvió el CORE aquel día. */
    private function productionSessions(): array
    {
        return [
            ['name' => 'mL6b8SjaHa', 'address' => '172.16.16.254', 'caller_id' => '190.14.255.110', 'uptime' => '1h44m21s'],
            ['name' => '6hRZFLsOnM', 'address' => '172.16.17.248', 'caller_id' => '190.14.255.100', 'uptime' => '2m22s'],
            ['name' => 'SV5YANDeKg', 'address' => '172.16.17.249', 'caller_id' => '190.14.255.100', 'uptime' => '45s'],
        ];
    }

    private function managerReturning(array $sessions): PppSecretManager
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

    public function test_it_flags_a_session_sharing_its_public_ip_with_another(): void
    {
        $result = $this->managerReturning($this->productionSessions())->isVpnConnected('6hRZFLsOnM');

        $this->assertTrue($result['connected']);
        $this->assertSame('190.14.255.100', $result['caller_id']);
        $this->assertCount(1, $result['duplicate_tunnels']);
        $this->assertSame('SV5YANDeKg', $result['duplicate_tunnels'][0]['name']);
        $this->assertStringContainsString('duplicado', $result['message']);
    }

    public function test_a_session_alone_on_its_public_ip_stays_a_plain_ok(): void
    {
        // No basta con detectar el duplicado: el caso sano no puede ensuciarse
        // con advertencias, o el aviso deja de significar algo.
        $result = $this->managerReturning($this->productionSessions())->isVpnConnected('mL6b8SjaHa');

        $this->assertTrue($result['connected']);
        $this->assertSame([], $result['duplicate_tunnels']);
        $this->assertSame('✅ VPN ACTIVA', $result['message']);
    }

    public function test_it_does_not_invent_duplicates_when_the_caller_id_is_unknown(): void
    {
        // Sin caller-id no se puede comparar. Callar es correcto; afirmar que no
        // hay duplicados sería una respuesta inventada.
        $sessions = [
            ['name' => 'aaa', 'address' => '172.16.17.10', 'caller_id' => '', 'uptime' => '1m'],
            ['name' => 'bbb', 'address' => '172.16.17.11', 'caller_id' => '', 'uptime' => '1m'],
        ];

        $result = $this->managerReturning($sessions)->isVpnConnected('aaa');

        $this->assertSame([], $result['duplicate_tunnels']);
        $this->assertSame('✅ VPN ACTIVA', $result['message']);
    }

    public function test_a_router_with_no_session_is_still_reported_as_down(): void
    {
        $result = $this->managerReturning($this->productionSessions())->isVpnConnected('noExiste');

        $this->assertFalse($result['connected']);
        $this->assertStringContainsString('no conectada', $result['message']);
    }

    /**
     * El CORE es compartido con otro aplicativo (Olterra). El 2026-12-07 el
     * botón de Tocaima avisó «HAY OTRO TÚNEL desde la misma IP pública» por
     * `olterra-demo-CORE_VIOTA`. Solo dos L2TP/IPsec se disputan la política
     * IPsec de esa pública; una sesión de otro tipo convive sin problema.
     */
    public function test_a_non_l2tp_session_on_the_same_public_ip_is_not_a_duplicate(): void
    {
        $sessions = [
            ['name' => 'mL6b8SjaHa', 'service' => 'l2tp', 'address' => '172.16.16.254', 'caller_id' => '190.14.255.110', 'uptime' => '3h'],
            ['name' => 'olterra-demo-CORE_VIOTA', 'service' => 'sstp', 'address' => '198.18.1.1', 'caller_id' => '190.14.255.110', 'uptime' => '2h'],
        ];

        $result = $this->managerReturning($sessions)->isVpnConnected('mL6b8SjaHa');

        $this->assertSame([], $result['duplicate_tunnels']);
        $this->assertSame('✅ VPN ACTIVA', $result['message']);
    }

    public function test_two_l2tp_sessions_on_the_same_public_ip_still_collide(): void
    {
        // Si la otra sesión SÍ es L2TP, el choque es real y el aviso se queda.
        $sessions = [
            ['name' => 'mL6b8SjaHa', 'service' => 'l2tp', 'address' => '172.16.16.254', 'caller_id' => '190.14.255.110', 'uptime' => '1m'],
            ['name' => 'olterra-demo-CORE_VIOTA', 'service' => 'l2tp', 'address' => '198.18.1.1', 'caller_id' => '190.14.255.110', 'uptime' => '40s'],
        ];

        $result = $this->managerReturning($sessions)->isVpnConnected('mL6b8SjaHa');

        $this->assertCount(1, $result['duplicate_tunnels']);
        $this->assertSame('olterra-demo-CORE_VIOTA', $result['duplicate_tunnels'][0]['name']);
    }

    public function test_a_session_of_unknown_type_is_still_treated_as_l2tp(): void
    {
        // Sin `service` no sabemos el tipo: se avisa. Callar un choque real
        // cuesta más que un aviso de más.
        $sessions = [
            ['name' => 'aaa', 'service' => 'l2tp', 'address' => '172.16.17.10', 'caller_id' => '200.1.1.1', 'uptime' => '1m'],
            ['name' => 'bbb', 'address' => '172.16.17.11', 'caller_id' => '200.1.1.1', 'uptime' => '1m'],
        ];

        $result = $this->managerReturning($sessions)->isVpnConnected('aaa');

        $this->assertCount(1, $result['duplicate_tunnels']);
    }
}

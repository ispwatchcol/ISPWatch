<?php

namespace Tests\Unit;

use App\Support\RouterOsDuration;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

/**
 * El `last-handshake` de WireGuard llega como duración de RouterOS. De esta
 * lectura dependen `vpn:verify-tunnels`, *Verificar VPN* y el retiro de objetos
 * sin uso del CORE: si se equivoca, un túnel vivo se da por caído o al revés.
 */
class RouterOsDurationTest extends TestCase
{
    #[DataProvider('durations')]
    public function test_converts_to_seconds(string $duration, ?int $expected): void
    {
        $this->assertSame($expected, RouterOsDuration::toSeconds($duration));
    }

    public static function durations(): array
    {
        return [
            'segundos'          => ['45s', 45],
            'minutos+segundos'  => ['1m30s', 90],
            'horas compuestas'  => ['5h6m21s', 18381],
            'días y horas'      => ['2d3h', 183600],
            'semanas'           => ['1w2d', 777600],
            // Ilegible = null: quien llama no puede afirmar que esté caído.
            'texto'             => ['hace un rato', null],
            'vacío'             => ['', null],
        ];
    }
}

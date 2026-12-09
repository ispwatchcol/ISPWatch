<?php

namespace Tests\Feature\Router;

use App\Exceptions\TimeBudgetExceeded;
use App\Services\MikroTik\MikroTikApiProtocol;
use App\Services\MikroTik\SuspensionManager;
use App\Support\TimeBudget;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-128, parte B: un equipo que acepta la conexión y no contesta nunca.
 *
 * Con sockets de verdad, porque lo que se prueba son las esperas del sistema
 * operativo: con un doble no se vería si la lectura se corta o no. El servidor
 * es local y los plazos, de un segundo o menos.
 */
class SilentRouterTest extends TestCase
{
    /** @var resource */
    private $server;

    private int $port;

    private array $env = [];

    protected function setUp(): void
    {
        parent::setUp();

        // Escucha pero nunca acepta: el sistema completa el saludo TCP y nadie
        // dice una palabra. Es lo que hace un router colgado.
        $this->server = stream_socket_server('tcp://127.0.0.1:0');
        $this->port   = (int) substr(strrchr(stream_socket_get_name($this->server, false), ':'), 1);
    }

    protected function tearDown(): void
    {
        fclose($this->server);

        foreach ($this->env as $key => $value) {
            if ($value === null) {
                unset($_ENV[$key], $_SERVER[$key]);
            } else {
                $_ENV[$key] = $_SERVER[$key] = $value;
            }
        }

        parent::tearDown();
    }

    private function env(string $key, string $value): void
    {
        if (!array_key_exists($key, $this->env)) {
            $this->env[$key] = $_ENV[$key] ?? null;
        }

        $_ENV[$key] = $_SERVER[$key] = $value;
    }

    #[Test]
    public function la_lectura_se_corta_en_el_plazo_y_el_silencio_no_pasa_por_exito(): void
    {
        $api     = new MikroTikApiProtocol();
        $started = microtime(true);

        try {
            TimeBudget::run(0.5, function () use ($api) {
                $socket = $api->connect('127.0.0.1', $this->port, 10);
                $this->assertNotFalse($socket);

                $api->readWord($socket);
            });
            $this->fail('Un router mudo no puede leerse como una respuesta vacía.');
        } catch (TimeBudgetExceeded) {
        }

        $this->assertLessThan(2.0, microtime(true) - $started);
    }

    #[Test]
    public function la_reconexion_entera_contra_equipos_mudos_termina_en_el_plazo_y_dice_que_fallo(): void
    {
        // El cliente y el CORE, los dos mudos, por la API y por SSH.
        $this->env('MIKROTIK_USE_CORE_TUNNEL', 'false');
        foreach (['API', 'SSH'] as $via) {
            $this->env("MIKROTIK_CORE_{$via}_HOST", '127.0.0.1');
            $this->env("MIKROTIK_CORE_{$via}_PORT", (string) $this->port);
        }
        config(['billing.reconnect.client_api_seconds' => 0.4]);

        $started = microtime(true);

        $result = TimeBudget::run(
            1.0,
            fn () => (new SuspensionManager())->removeSuspendedIpViaCore('127.0.0.1', 'u', 'p', '10.0.0.5', $this->port, 22)
        );

        $this->assertFalse($result['success']);
        $this->assertLessThan(5.0, microtime(true) - $started);
        $this->assertNull(TimeBudget::active());
    }
}

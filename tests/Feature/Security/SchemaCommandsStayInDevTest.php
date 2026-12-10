<?php

namespace Tests\Feature\Security;

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Foundation\Console\ClosureCommand;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * KAN-129 — desde local se migra solo `ispwatch_dev`; `public` migra al desplegar.
 *
 * `migrate` se sustituye por un doble que anota el esquema con el que lo
 * llamaron. Ninguna prueba abre una conexión: el puerto no existe.
 */
class SchemaCommandsStayInDevTest extends TestCase
{
    private const ADMINISTRADA = 'aws-0-us-east-1.pooler.supabase.com';

    /** @var list<string|null> esquemas sobre los que se llegó a pedir `migrate` */
    public array $esquemas = [];

    private string $conexionOriginal;

    protected function setUp(): void
    {
        parent::setUp();

        $this->conexionOriginal = (string) config('database.default');
    }

    protected function tearDown(): void
    {
        config(['database.default' => $this->conexionOriginal]);
        DB::purge('pgsql');

        parent::tearDown();
    }

    private function preparar(string $host, string $esquema = 'ispwatch_dev', int $salida = 0): void
    {
        config([
            'database.default'           => 'pgsql',
            'database.connections.pgsql' => [
                'driver' => 'pgsql', 'host' => $host, 'port' => 1, 'database' => 'nada', 'schema' => $esquema,
            ],
        ]);

        $test = $this;
        $this->app[Kernel::class]->registerCommand(
            new ClosureCommand('migrate {--force} {--path=}', function () use ($test, $salida) {
                $test->esquemas[] = config('database.connections.pgsql.schema');

                return $salida;
            })
        );
    }

    #[Test]
    public function migrate_both_se_niega_contra_la_base_administrada_aunque_arranque_en_desarrollo(): void
    {
        // El caso que la salvaguarda de consola NO ve: DB_SCHEMA=ispwatch_dev.
        $this->preparar(self::ADMINISTRADA);

        $this->artisan('migrate:both', ['--force' => true])
            ->expectsOutputToContain('producción')
            ->assertExitCode(1);

        $this->assertSame([], $this->esquemas, 'No debe llegar a migrar ningún esquema.');
    }

    #[Test]
    public function migrate_both_tambien_reconoce_el_host_dentro_de_db_url(): void
    {
        $this->preparar('127.0.0.1');
        config(['database.connections.pgsql.url' => 'postgres://u:x@' . self::ADMINISTRADA . ':5432/postgres']);

        $this->artisan('migrate:both')->assertExitCode(1);

        $this->assertSame([], $this->esquemas);
    }

    #[Test]
    public function db_sync_dev_migra_solo_desarrollo_aunque_db_schema_diga_public(): void
    {
        // El doble devuelve error para que el comando pare antes de consultar.
        $this->preparar(self::ADMINISTRADA, 'public', salida: 1);

        $this->artisan('db:sync-dev', ['--yes' => true])->assertExitCode(1);

        $this->assertSame(['ispwatch_dev'], $this->esquemas);
        $this->assertSame('public', config('database.connections.pgsql.schema'), 'El esquema de origen se restaura.');
    }

    #[Test]
    public function si_la_migracion_de_desarrollo_falla_no_se_borra_nada(): void
    {
        $this->preparar(self::ADMINISTRADA, salida: 1);

        $this->artisan('db:sync-dev', ['--yes' => true])
            ->expectsOutputToContain('No se copió ni se borró nada')
            ->assertExitCode(1);
    }
}

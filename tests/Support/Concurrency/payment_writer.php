<?php

/**
 * Proceso hijo de PaymentIdempotencyPostgresTest. NO es una herramienta.
 *
 * Arranca la aplicación en su propio proceso, con su propia conexión a
 * PostgreSQL, para que la carrera sea real: dos procesos del sistema operativo
 * registrando el mismo pago con la misma clave de idempotencia.
 *
 *   php payment_writer.php hold   '{"tenant_id":1,"customer_id":2,"key":"k","hold_ms":3000}'
 *   php payment_writer.php create '{"tenant_id":1,"customer_id":2,"key":"k"}'
 *
 * hold:   abre una transacción, registra el pago (la fila queda escrita pero
 *         SIN confirmar), avisa por stdout («LOCKED») y espera hold_ms antes
 *         de confirmar. Es la petición que va primero y tarda en el SSH.
 * create: registra el pago por la vía normal (registerPaymentOnce), igual que
 *         el reintento del cajero tras el 504.
 *
 * Imprime una línea final «RESULT {json}» con el resultado y lo que tardó.
 */

use App\Services\BillingService;
use Illuminate\Support\Facades\DB;

require __DIR__ . '/../../../vendor/autoload.php';

$app = require __DIR__ . '/../../../bootstrap/app.php';
$app->make(Illuminate\Contracts\Console\Kernel::class)->bootstrap();

// La misma salvaguarda que tests/TestCase.php: sólo un PostgreSQL desechable.
$conn = DB::connection();
if ($conn->getDriverName() !== 'pgsql'
    || !in_array((string) $conn->getConfig('host'), ['127.0.0.1', 'localhost', '::1', 'postgres'], true)
    || !str_ends_with((string) $conn->getConfig('database'), '_test')) {
    fwrite(STDERR, "Salvaguarda: este script sólo corre contra un PostgreSQL local *_test.\n");
    exit(2);
}

[$modo, $json] = [$argv[1] ?? '', $argv[2] ?? '{}'];
$args = json_decode($json, true);

$billing  = app(BillingService::class);
$registrar = fn () => $billing->registerPaymentOnce([
    'tenant_id'         => (int) $args['tenant_id'],
    'customer_id'       => (int) $args['customer_id'],
    'amount'            => 25000,
    'payment_date'      => '2026-11-30',
    'method'            => 'Efectivo',
    'client_request_id' => (string) $args['key'],
    'correlation_id'    => "concurrencia-{$modo}",
    'source'            => 'payment',
]);

$t0 = microtime(true);

if ($modo === 'hold') {
    [$payment, $created] = DB::transaction(function () use ($args, $registrar) {
        $resultado = $registrar();
        fwrite(STDOUT, "LOCKED\n");
        fflush(STDOUT);
        usleep((int) $args['hold_ms'] * 1000);

        return $resultado;
    });
} elseif ($modo === 'create') {
    [$payment, $created] = $registrar();
} else {
    fwrite(STDERR, "Modo desconocido: {$modo}\n");
    exit(2);
}

fwrite(STDOUT, 'RESULT ' . json_encode([
    'created'    => $created,
    'payment_id' => (int) $payment->id,
    'elapsed_ms' => (int) round((microtime(true) - $t0) * 1000),
]) . "\n");

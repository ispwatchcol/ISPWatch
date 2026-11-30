<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * KAN-128 · P-54 (parte A): clave de idempotencia del recaudo.
 *
 * EL PROBLEMA. Registrar un pago sobre un cliente cortado abre la reconexión
 * SSH dentro de la misma petición. La transacción del pago ya se confirmó, pero
 * si el router tarda el gateway devuelve 504: el cajero cree que el pago no
 * entró, lo registra otra vez, y el mismo dinero queda contado dos veces.
 *
 * EL DISEÑO. Es el mismo de las líneas de equipo (2026_10_10_000002). La
 * pantalla genera una clave al ABRIR el formulario y la reenvía igual en cada
 * reintento. Si la clave ya existe en el tenant, el servidor devuelve el pago
 * guardado en vez de crear otro.
 *
 * La garantía la da el índice único y no una consulta previa. Dos peticiones
 * simultáneas con la misma clave pasan las dos la consulta, pero sólo una puede
 * insertar: la otra revierte su transacción entera (también las asignaciones a
 * facturas) y responde con el pago de la primera.
 *
 * `string(64)` y no `uuid` nativo, igual que en las líneas de equipo. Fuera de
 * un contexto seguro (http en la LAN) `crypto.randomUUID` no existe, y la clave
 * de respaldo de `newRequestKey()` no es un UUID válido: una columna `uuid` de
 * PostgreSQL la rechazaría con un 500.
 *
 * Nulable: los pagos viejos y los clientes de la API que no mandan clave siguen
 * igual. Un índice único admite varios NULL en PostgreSQL y en SQLite.
 *
 * Sólo aditiva. `down()` quita el índice y la columna, y ningún monto cambia.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->string('client_request_id', 64)->nullable();
            $table->unique(['tenant_id', 'client_request_id'], 'payments_client_request_unique');
        });
    }

    public function down(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique('payments_client_request_unique');
            $table->dropColumn('client_request_id');
        });
    }
};

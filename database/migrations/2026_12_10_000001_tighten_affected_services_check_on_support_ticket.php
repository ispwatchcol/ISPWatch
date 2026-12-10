<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

/**
 * KAN-129 R2b · El CHECK de los servicios afectados, esta vez de verdad.
 *
 * QUÉ FALLABA
 *
 * El de `2026_11_07_000001` quería exigir que la cifra y su naturaleza fueran
 * juntas, y no lo hacía: con una cifra y la naturaleza en NULL, la segunda
 * mitad de la condición da NULL —no falso— y PostgreSQL ACEPTA un CHECK que
 * evalúa a NULL. Tampoco comprobaba que el ticket fuera masivo, que es el único
 * que lleva cifra.
 *
 * POR QUÉ UNA MIGRACIÓN NUEVA y no editar aquélla: el esquema de desarrollo ya
 * la tiene corrida, y una migración corrida no se vuelve a ejecutar.
 *
 * EN PRODUCCIÓN las columnas se crean en el MISMO despliegue (las dos
 * migraciones de noviembre van antes por fecha), así que aquí no habrá ni una
 * fila que limpiar. Si por lo que fuera no existieran, esta no hace nada: no
 * puede tumbar un despliegue.
 *
 * LA LIMPIEZA SÓLO PONE A NULL `affected_services` y `affected_services_basis`,
 * y sólo en las filas donde no cuadran. No borra tickets, no toca ninguna otra
 * columna —tampoco `updated_at`— y deja en el registro cuántas filas cambió y
 * qué valor tenían.
 */
return new class extends Migration
{
    private const COLUMNAS = ['modality', 'affected_services', 'affected_services_basis'];

    private const CHECK = 'support_ticket_affected_services_check';

    public function up(): void
    {
        if (! $this->hayColumnas()) {
            Log::warning('[KAN-129 R2b] support_ticket no tiene las columnas de afectación: no hay nada que ajustar.');

            return;
        }

        $this->limpiarIncoherentes();

        // SQLite no admite añadir un CHECK con ALTER.
        if (DB::getDriverName() !== 'pgsql') {
            return;
        }

        DB::statement('ALTER TABLE support_ticket DROP CONSTRAINT IF EXISTS ' . self::CHECK);

        // Cada término da verdadero o falso, nunca NULL: `IS NULL` no propaga
        // nulos, y los que comparan valores van tras un `IS NULL OR`, que ya
        // los protege. `IS NOT DISTINCT FROM` compara la modalidad sin NULL.
        DB::statement('ALTER TABLE support_ticket ADD CONSTRAINT ' . self::CHECK . " CHECK (
            (affected_services IS NULL) = (affected_services_basis IS NULL)
            AND (affected_services IS NULL OR affected_services >= 0)
            AND (affected_services_basis IS NULL OR affected_services_basis::text = ANY (ARRAY['estimado','confirmado']::text[]))
            AND (affected_services IS NULL OR modality::text IS NOT DISTINCT FROM 'masivo')
        )");
    }

    /** Vuelve al CHECK de `2026_11_07_000001`. Los valores anulados no regresan. */
    public function down(): void
    {
        if (DB::getDriverName() !== 'pgsql' || ! $this->hayColumnas()) {
            return;
        }

        DB::statement('ALTER TABLE support_ticket DROP CONSTRAINT IF EXISTS ' . self::CHECK);
        DB::statement('ALTER TABLE support_ticket ADD CONSTRAINT ' . self::CHECK . " CHECK (
            (affected_services IS NULL AND affected_services_basis IS NULL)
            OR (affected_services >= 0 AND affected_services_basis::text = ANY (ARRAY['estimado','confirmado']::text[]))
        )");
    }

    private function hayColumnas(): bool
    {
        return Schema::hasTable('support_ticket') && Schema::hasColumns('support_ticket', self::COLUMNAS);
    }

    /**
     * Pone a NULL las dos columnas donde no cuadran: una sin la otra, un valor
     * fuera de rango o de lista, o en un ticket que no es masivo.
     */
    private function limpiarIncoherentes(): void
    {
        // `DB::table()` y no el modelo: ni eventos, ni `updated_at`, ni scopes.
        // Incluye los archivados: el CHECK mira TODAS las filas.
        $incoherentes = fn () => DB::table('support_ticket')
            ->where(fn ($q) => $q->whereNotNull('affected_services')->orWhereNotNull('affected_services_basis'))
            ->where(fn ($q) => $q
                ->whereNull('affected_services')
                ->orWhereNull('affected_services_basis')
                ->orWhere('affected_services', '<', 0)
                ->orWhereNotIn('affected_services_basis', ['estimado', 'confirmado'])
                ->orWhereNull('modality')
                ->orWhere('modality', '<>', 'masivo'));

        // Lo que se va a anular, para que quede en el registro: después de
        // ponerlo a NULL no hay de dónde recuperarlo.
        $antes = $incoherentes()
            ->orderBy('id')
            ->limit(200)
            ->get(['id', 'modality', 'affected_services', 'affected_services_basis']);

        $tocadas = $incoherentes()->update([
            'affected_services'       => null,
            'affected_services_basis' => null,
        ]);

        Log::info("[KAN-129 R2b] Servicios afectados incoherentes puestos a NULL: {$tocadas} fila(s).", [
            'filas'  => $tocadas,
            'antes'  => $antes->map(fn ($f) => (array) $f)->all(),
        ]);
    }
};

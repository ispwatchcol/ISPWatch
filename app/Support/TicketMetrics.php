<?php

namespace App\Support;

/**
 * Métricas de tiempo del módulo de tickets (PR #7 · F1-19 / F1-20).
 *
 * La Solicitud Maestra (§ 17) pide «mediana, P90 y P95 además del promedio».
 * El promedio solo esconde la cola: diez tickets de 2 horas y uno de 20 días
 * promedian casi dos días, y ninguno de los once tardó eso. Por eso cada tiempo
 * se reporta con su distribución, no con un número.
 *
 * Todo aquí es puro —recibe números y devuelve números— para que el cálculo se
 * pueda fijar con un conjunto conocido sin base de datos.
 */
final class TicketMetrics
{
    /**
     * Zona en la que se PRESENTA y se CORTA por día/mes (F1-20).
     *
     * El almacenamiento sigue en UTC (`config/app.php`), que es lo correcto: lo
     * que cambia con la zona es dónde empieza «hoy» y «este mes». Un ticket
     * radicado el 31 a las 21:00 en Bogotá es del 1 en UTC; contarlo en el mes
     * siguiente es exactamente el error que F1-20 pide evitar.
     */
    public const ZONA = 'America/Bogota';

    /** Estados en los que un ticket está HOY cerrado (no `duplicado`). */
    public const CERRADOS = [TicketWorkflow::CERRADO, TicketWorkflow::CLOSED];

    /**
     * Momento de solución de un ticket y con qué se midió.
     *
     *   · `resolved_at` si existe: el PRIMER restablecimiento. Un ticket que se
     *     reabre y se vuelve a restablecer conserva el primero (§ 19.5).
     *   · si no, el `closed_at` de un ticket HOY cerrado: es el caso del modo
     *     simple (y del cierre desde solución temporal en el formal). Como
     *     `closed_at` se reescribe en cada cierre, aquí cuenta el ÚLTIMO.
     *
     * Vive aquí porque lo usan el tablero, la exportación y los minutos-cliente
     * de un incidente masivo (KAN-129 R2b): si cada uno tuviera su propia idea
     * de cuándo volvió el servicio, el tablero se contradiría a sí mismo.
     *
     * @return array{0: mixed, 1: ?string} [instante, 'restoration'|'closure'|null]
     */
    public static function momentoDeSolucion($resueltoEl, $cerradoEl, bool $cerradoHoy): array
    {
        if ($resueltoEl) {
            return [$resueltoEl, 'restoration'];
        }

        if ($cerradoHoy && $cerradoEl) {
            return [$cerradoEl, 'closure'];
        }

        return [null, null];
    }

    /**
     * Percentil por interpolación lineal entre rangos (el método
     * `PERCENTILE.INC` de Excel / `numpy.percentile` por defecto).
     *
     * Se eligió este y no el de «rango más cercano» porque es el que obtiene el
     * cliente si recalcula el valor en una hoja de cálculo con la exportación:
     * dos cifras distintas para el mismo P90 serían una discusión innecesaria.
     *
     * @param  array<int, int|float>  $valores
     * @param  float  $p  Entre 0 y 1 (0.9 = P90).
     */
    public static function percentil(array $valores, float $p): ?float
    {
        if ($valores === []) {
            return null;
        }

        if ($p < 0 || $p > 1) {
            throw new \InvalidArgumentException("El percentil va de 0 a 1; llegó {$p}.");
        }

        $ordenados = array_values($valores);
        sort($ordenados, SORT_NUMERIC);

        $rango = $p * (count($ordenados) - 1);
        $abajo = (int) floor($rango);
        $arriba = (int) ceil($rango);

        $base = (float) $ordenados[$abajo];

        return $base + ($rango - $abajo) * ((float) $ordenados[$arriba] - $base);
    }

    /**
     * Minutos que un ticket pasó en un estado de ESPERA (`TicketWorkflow::esPausa`)
     * entre `$desde` y `$hasta` (KAN-129).
     *
     * Es INFORMATIVO: los tiempos del tablero son de calendario y las esperas
     * cuentan (decisión de KAN-129; el tiempo neto queda en MEJORAS P-136
     * hasta que el cliente diga qué esperas son imputables). Este número dice
     * cuánto pesaron, para que quien lea la exportación lo vea.
     *
     * Se reconstruye del historial: `$estadoInicial` es el estado al radicar y
     * cada cambio es `[instante, estado nuevo]`, en orden. Un ticket sin
     * historial de estados (anterior al historial) da 0: no se inventa.
     *
     * @param  array<int, array{0: \DateTimeInterface|string, 1: ?string}>  $cambios
     */
    public static function minutosEnEspera(
        \DateTimeInterface|string $desde,
        ?string $estadoInicial,
        array $cambios,
        \DateTimeInterface|string $hasta,
    ): int {
        $aCarbon = fn ($v) => $v instanceof \DateTimeInterface
            ? \Illuminate\Support\Carbon::instance($v)
            : \Illuminate\Support\Carbon::parse($v, 'UTC');

        $fin = $aCarbon($hasta);
        $estado = $estadoInicial;
        $tramoDesde = $aCarbon($desde);
        $total = 0;

        foreach ([...$cambios, [$fin, null]] as [$instante, $nuevo]) {
            $momento = $aCarbon($instante);
            if ($momento->greaterThan($fin)) {
                $momento = $fin;
            }

            if (TicketWorkflow::esPausa($estado) && $momento->greaterThan($tramoDesde)) {
                $total += (int) $tramoDesde->diffInMinutes($momento);
            }

            $estado = $nuevo;
            $tramoDesde = $momento;
        }

        return $total;
    }

    /**
     * Resumen de una distribución de duraciones expresadas en MINUTOS,
     * devuelto en HORAS con dos decimales.
     *
     * Minutos de entrada porque es la resolución útil de un ticket (los
     * segundos son ruido); horas de salida porque es la unidad en que se lee un
     * tiempo de atención —«2,5 h», no «150 min» ni «0,1 días»—.
     *
     * @param  array<int, int|float>  $minutos
     * @return array{count: int, avg_hours: ?float, median_hours: ?float, p90_hours: ?float, p95_hours: ?float}
     */
    public static function resumen(array $minutos): array
    {
        $horas = fn (?float $m) => $m === null ? null : round($m / 60, 2);

        $n = count($minutos);

        return [
            'count'        => $n,
            'avg_hours'    => $horas($n ? array_sum($minutos) / $n : null),
            'median_hours' => $horas(self::percentil($minutos, 0.5)),
            'p90_hours'    => $horas(self::percentil($minutos, 0.9)),
            'p95_hours'    => $horas(self::percentil($minutos, 0.95)),
        ];
    }
}

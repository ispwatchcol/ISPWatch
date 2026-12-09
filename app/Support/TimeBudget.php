<?php

namespace App\Support;

use App\Exceptions\TimeBudgetExceeded;
use Closure;

/**
 * Plazo compartido por toda una operación (KAN-128, parte B).
 *
 * Reconectar a un cliente son varias esperas en serie (API del CORE, túnel,
 * API del cliente, ssh-exec), cada una con su timeout. Acotarlas por separado
 * no acota la suma. Aquí el plazo se fija UNA vez, arriba, y las capas que de
 * verdad esperan en un socket preguntan cuánto queda.
 *
 * POR QUÉ ES ESTADO DE PROCESO Y NO UN PARÁMETRO. Las clases de MikroTik se
 * crean con `new` unas dentro de otras y las comparten los cortes, las altas y
 * las acciones masivas. Pasar el plazo por parámetro obligaría a cambiar la
 * firma de todas. A cambio, la regla es estricta:
 *
 *   SIN UN PLAZO ACTIVO, ESTA CLASE NO HACE NADA. `cap()` devuelve lo que
 *   recibe, `check()` no lanza y `slice()` sólo ejecuta. Todo lo que no se
 *   envuelva en `run()` se comporta exactamente como antes.
 *
 * Al vencer se LANZA, no se devuelve vacío. Importa: el protocolo de RouterOS
 * toma una lectura sin respuesta por «sin error», así que un timeout corto que
 * sólo devolviera vacío haría pasar a un router mudo por reconectado.
 */
final class TimeBudget
{
    private static ?self $current = null;

    private static ?Closure $clock = null;

    private function __construct(private readonly float $deadline)
    {
    }

    /**
     * Ejecuta `$fn` con un plazo. Si ya había uno activo, manda el que venza
     * antes: un plazo interior nunca alarga el exterior.
     *
     * @template T
     * @param  callable(self): T  $fn
     * @return T
     */
    public static function run(float $seconds, callable $fn): mixed
    {
        $outer    = self::$current;
        $deadline = self::now() + $seconds;

        self::$current = new self($outer ? min($outer->deadline, $deadline) : $deadline);

        try {
            return $fn(self::$current);
        } finally {
            self::$current = $outer;
        }
    }

    /**
     * Una porción del plazo activo, para que un paso no se lo coma entero. Sin
     * plazo activo sólo ejecuta.
     *
     * @template T
     * @param  callable(): T  $fn
     * @return T
     */
    public static function slice(float $seconds, callable $fn): mixed
    {
        return self::$current === null ? $fn() : self::run($seconds, fn () => $fn());
    }

    public static function active(): ?self
    {
        return self::$current;
    }

    public function remaining(): float
    {
        return max(0.0, $this->deadline - self::now());
    }

    public function expired(): bool
    {
        return $this->remaining() <= 0.0;
    }

    /**
     * Un timeout recortado a lo que queda. Sin plazo activo, el mismo valor.
     *
     * @throws TimeBudgetExceeded
     */
    public static function cap(int|float $seconds): int|float
    {
        if (self::$current === null) {
            return $seconds;
        }

        self::check();

        return min($seconds, self::$current->remaining());
    }

    /**
     * @throws TimeBudgetExceeded
     */
    public static function check(): void
    {
        if (self::$current?->expired()) {
            throw new TimeBudgetExceeded();
        }
    }

    /** Reloj de las pruebas (segundos). Null vuelve al real. */
    public static function useClock(?callable $clock): void
    {
        self::$clock = $clock === null ? null : Closure::fromCallable($clock);
    }

    private static function now(): float
    {
        return self::$clock ? (float) (self::$clock)() : hrtime(true) / 1e9;
    }
}

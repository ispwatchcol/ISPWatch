<?php

namespace App\Support;

use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;

/**
 * Un cliente, una reconexión a la vez (KAN-128, parte B).
 *
 * A reconectar se entra por el pago, el reintento del cajero, el reconciliador,
 * Acciones masivas y la ficha. Todas piden este mismo candado, así que ninguna
 * abre una segunda sesión contra el equipo mientras otra lo está usando.
 *
 * Además de tomarse se puede MIRAR (`busy()`), sin tomarlo: si mirar lo tomara
 * aunque fuera un instante, el pago que llegara en ese instante lo vería ocupado
 * y dejaría su reconexión en manos de nadie.
 *
 * Nunca se espera por él: si está tomado, alguien ya está reconectando a este
 * cliente y lo correcto es decirlo.
 *
 * El vencimiento es el tiempo máximo del intento MÁS un margen. Con menos
 * (antes eran 60 s fijos) el candado podía caducar con la sesión todavía viva.
 */
final class ReconnectionLock
{
    /** El candado ya tomado, o null si otro lo tiene. */
    public static function acquire(int $customerId, float $attemptSeconds): ?Lock
    {
        $ttl  = (int) ceil($attemptSeconds) + (int) config('billing.reconnect.lock_grace_seconds');
        $lock = Cache::lock("reconnect-customer-{$customerId}", $ttl);

        if (!$lock->get()) {
            return null;
        }

        Cache::put(self::marker($customerId), true, $ttl);

        return $lock;
    }

    public static function release(int $customerId, Lock $lock): void
    {
        Cache::forget(self::marker($customerId));
        $lock->release();
    }

    /** ¿Alguien está reconectando a este cliente ahora mismo? */
    public static function busy(int $customerId): bool
    {
        return Cache::has(self::marker($customerId));
    }

    private static function marker(int $customerId): string
    {
        return "reconnecting-customer-{$customerId}";
    }
}

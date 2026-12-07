<?php

namespace App\Support;

/**
 * Duraciones de RouterOS ("1m30s", "5h6m21s", "2d3h", "1w2d") a segundos.
 *
 * La usan `vpn:verify-tunnels` y *Verificar VPN* para leer el `last-handshake`
 * de un peer WireGuard. Vive aquí para que los dos no puedan discrepar sobre si
 * un túnel está caído.
 */
final class RouterOsDuration
{
    private const UNITS = ['w' => 604800, 'd' => 86400, 'h' => 3600, 'm' => 60, 's' => 1];

    /**
     * Devuelve null si el formato no se reconoce. Quien llama lo trata como
     * «no puedo afirmar que esté caído»: preferimos callar antes que alertar en
     * falso sobre un formato que no supimos leer.
     */
    public static function toSeconds(string $duration): ?int
    {
        if (!preg_match_all('/(\d+)([wdhms])/', $duration, $matches, PREG_SET_ORDER)) {
            return null;
        }

        $total = 0;
        foreach ($matches as $match) {
            $total += ((int) $match[1]) * self::UNITS[$match[2]];
        }

        return $total;
    }
}

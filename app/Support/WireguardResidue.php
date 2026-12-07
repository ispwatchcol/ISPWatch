<?php

namespace App\Support;

use App\Services\MikroTik\WireguardManager;

/**
 * Qué dejó ISPWatch de WireGuard en el CORE y qué se puede retirar (P-146).
 *
 * El CORE es COMPARTIDO: su WireGuard es de otro aplicativo (Olterra). Por eso
 * la regla es estrecha a propósito y se equivoca siempre hacia «dejarlo»:
 *
 *  - Solo cuenta como de ISPWatch lo que lleva su marca: la interfaz
 *    `ISPWatch-WG`, las direcciones con comentario `ISPWatch WG tenant N` sobre
 *    esa interfaz y los peers con comentario `ISPWatch - <nombre> (router N)`
 *    sobre esa interfaz. Lo de cualquier otra interfaz ni se mira.
 *  - Un peer de ISPWatch que saludó hace poco está EN USO (un router todavía
 *    disca por él): se deja. También si su último saludo no se pudo leer.
 *  - La interfaz y sus direcciones solo se retiran si después no le queda
 *    ningún peer ni ninguna dirección ajena: si algo de otro la usa, se queda.
 *
 * Es puro: recibe lo que devolvió el CORE y responde un plan. No borra nada.
 */
final class WireguardResidue
{
    public const ACTION_REMOVE = 'remove';
    public const ACTION_KEEP   = 'keep';

    private const PEER_COMMENT    = '/^ISPWatch - .+ \(router \d+\)$/';
    private const ADDRESS_COMMENT = '/^ISPWatch WG tenant \d+$/';

    /**
     * @param array<int, array<string, mixed>> $interfaces  /interface/wireguard/print
     * @param array<int, array<string, mixed>> $peers       /interface/wireguard/peers/print
     * @param array<int, array<string, mixed>> $addresses   /ip/address/print
     * @return array{interface: array<string, mixed>, peers: array<int, array<string, mixed>>, addresses: array<int, array<string, mixed>>}
     */
    public static function plan(array $interfaces, array $peers, array $addresses, int $staleMinutes): array
    {
        $iface = null;
        foreach ($interfaces as $candidate) {
            if (($candidate['name'] ?? '') === WireguardManager::IFACE) {
                $iface = $candidate;
                break;
            }
        }

        $peerRows = [];
        $blockers = [];

        foreach ($peers as $peer) {
            if (($peer['interface'] ?? '') !== WireguardManager::IFACE) {
                continue; // de otra interfaz: no es nuestro y no nos afecta
            }

            $comment   = (string) ($peer['comment'] ?? '');
            $handshake = trim((string) ($peer['last-handshake'] ?? ''));
            $row = [
                'id'              => (string) ($peer['.id'] ?? ''),
                'comment'         => $comment,
                'allowed_address' => (string) ($peer['allowed-address'] ?? ''),
                'last_handshake'  => $handshake !== '' ? $handshake : null,
            ];

            if (!preg_match(self::PEER_COMMENT, $comment)) {
                $row += ['action' => self::ACTION_KEEP, 'reason' => 'no es de ISPWatch (otro comentario)'];
                $blockers[] = 'un peer que no es de ISPWatch';
            } elseif ($handshake === '') {
                $row += ['action' => self::ACTION_REMOVE, 'reason' => 'nunca saludó'];
            } else {
                $seconds = RouterOsDuration::toSeconds($handshake);

                if ($seconds === null) {
                    $row += ['action' => self::ACTION_KEEP, 'reason' => 'último saludo ilegible: no se puede afirmar que esté sin uso'];
                    $blockers[] = 'un peer con saludo ilegible';
                } elseif ($seconds <= $staleMinutes * 60) {
                    $row += ['action' => self::ACTION_KEEP, 'reason' => "en uso: saludó hace {$handshake}"];
                    $blockers[] = 'un peer de ISPWatch todavía en uso';
                } else {
                    $row += ['action' => self::ACTION_REMOVE, 'reason' => "sin uso: último saludo hace {$handshake}"];
                }
            }

            if ($row['id'] === '' && $row['action'] === self::ACTION_REMOVE) {
                $row['action'] = self::ACTION_KEEP;
                $row['reason'] = 'el CORE no devolvió su .id';
                $blockers[] = 'un peer sin .id';
            }

            $peerRows[] = $row;
        }

        $addressRows = [];
        foreach ($addresses as $address) {
            if (($address['interface'] ?? '') !== WireguardManager::IFACE) {
                continue;
            }

            $comment = (string) ($address['comment'] ?? '');
            $ours    = (bool) preg_match(self::ADDRESS_COMMENT, $comment);
            if (!$ours) {
                $blockers[] = 'una dirección que no es de ISPWatch';
            }

            $addressRows[] = [
                'id'      => (string) ($address['.id'] ?? ''),
                'address' => (string) ($address['address'] ?? ''),
                'comment' => $comment,
                'ours'    => $ours,
            ];
        }

        $blockers = array_values(array_unique($blockers));

        if ($iface === null) {
            $interface = ['present' => false, 'id' => null, 'action' => self::ACTION_KEEP, 'reason' => 'no existe en el CORE'];
        } elseif (!empty($blockers)) {
            $interface = [
                'present' => true,
                'id'      => (string) ($iface['.id'] ?? ''),
                'action'  => self::ACTION_KEEP,
                'reason'  => 'le queda ' . implode(', ', $blockers),
            ];
        } elseif (($iface['.id'] ?? '') === '') {
            $interface = ['present' => true, 'id' => null, 'action' => self::ACTION_KEEP, 'reason' => 'el CORE no devolvió su .id'];
        } else {
            $interface = ['present' => true, 'id' => (string) $iface['.id'], 'action' => self::ACTION_REMOVE, 'reason' => 'sin uso'];
        }

        // Las direcciones nuestras van con la interfaz: sin ella no sirven, y
        // con ella en uso hacen falta.
        foreach ($addressRows as &$row) {
            if (!$row['ours']) {
                $row += ['action' => self::ACTION_KEEP, 'reason' => 'no es de ISPWatch (otro comentario)'];
            } elseif ($interface['action'] === self::ACTION_REMOVE && $row['id'] !== '') {
                $row += ['action' => self::ACTION_REMOVE, 'reason' => 'se retira con la interfaz'];
            } else {
                $row += ['action' => self::ACTION_KEEP, 'reason' => 'la interfaz se queda'];
            }
            unset($row['ours']);
        }
        unset($row);

        return [
            'interface' => $interface,
            'peers'     => $peerRows,
            'addresses' => $addressRows,
        ];
    }
}

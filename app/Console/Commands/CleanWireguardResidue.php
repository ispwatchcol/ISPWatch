<?php

namespace App\Console\Commands;

use App\Models\Router;
use App\Services\MikroTik\WireguardManager;
use App\Support\WireguardResidue as ResiduePlan;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

/**
 * Lo que ISPWatch dejó de WireGuard en el CORE, y su retiro (P-146).
 *
 * WireGuard está apagado en ISPWatch desde el 2026-12-07: en el CORE es de
 * otro aplicativo (Olterra) y el transporte de ISPWatch es L2TP. En julio
 * ISPWatch creó en ese CORE la interfaz `ISPWatch-WG`, una dirección por tenant
 * y un peer por router. Este comando los lista y, SOLO con --apply, retira lo
 * que es de ISPWatch y no está en uso. Las reglas están en
 * App\Support\WireguardResidue y se equivocan siempre hacia «dejarlo».
 *
 * Sin --apply no escribe nada. No toca la base de datos.
 */
class CleanWireguardResidue extends Command
{
    /**
     * php artisan vpn:wireguard-residue
     * php artisan vpn:wireguard-residue --stale=120
     * php artisan vpn:wireguard-residue --apply
     */
    protected $signature = 'vpn:wireguard-residue
                            {--apply : Retira del CORE lo que el plan marca para retirar}
                            {--stale=60 : Minutos sin saludo tras los que un peer de ISPWatch se da por sin uso}';

    protected $description = 'Lista lo que ISPWatch dejó de WireGuard en el CORE (interfaz ISPWatch-WG, direcciones y peers) y, con --apply, retira lo suyo que no esté en uso.';

    public function handle(WireguardManager $wireguard): int
    {
        $apply = (bool) $this->option('apply');
        $stale = max(1, (int) $this->option('stale'));

        if ($apply && Router::wireguardTransportEnabled()) {
            $this->error('WireGuard está ENCENDIDO en ISPWatch (MIKROTIK_WIREGUARD_TRANSPORT=true): estos objetos están en uso. No se retira nada.');
            return Command::FAILURE;
        }

        $inventory = $wireguard->coreInventory();
        if (!($inventory['success'] ?? false)) {
            $this->error('No se pudo leer el CORE: ' . ($inventory['message'] ?? 'error desconocido'));
            return Command::FAILURE;
        }

        $plan = ResiduePlan::plan(
            $inventory['interfaces'] ?? [],
            $inventory['peers'] ?? [],
            $inventory['addresses'] ?? [],
            $stale
        );

        $this->render($plan);

        $toRemove = $this->removals($plan);
        if (empty($toRemove)) {
            $this->info('Nada que retirar.');
            return Command::SUCCESS;
        }

        if (!$apply) {
            $this->warn(count($toRemove) . ' objeto(s) marcados para retirar. No se borró nada: para hacerlo, --apply.');
            return Command::SUCCESS;
        }

        $failed = 0;
        foreach ($toRemove as [$kind, $id, $label]) {
            $result = $wireguard->removeCoreObject($kind, $id);
            if ($result['success'] ?? false) {
                $this->line("  ✓ retirado {$kind}: {$label}");
                Log::warning('[WireGuard] objeto de ISPWatch retirado del CORE', ['kind' => $kind, 'id' => $id, 'label' => $label]);
            } else {
                $failed++;
                $this->error("  ✗ {$kind} {$label}: " . ($result['message'] ?? 'error desconocido'));
            }
        }

        if ($failed > 0) {
            $this->error("{$failed} objeto(s) no se pudieron retirar. Vuelve a correr el comando para ver el estado.");
            return Command::FAILURE;
        }

        $this->info('Listo: ' . count($toRemove) . ' objeto(s) retirados del CORE.');
        return Command::SUCCESS;
    }

    /**
     * En orden: peers, direcciones y por último la interfaz (mientras tenga
     * peers o direcciones encima, RouterOS la deja con referencias colgando).
     *
     * @return array<int, array{0: string, 1: string, 2: string}>
     */
    private function removals(array $plan): array
    {
        $out = [];

        foreach ($plan['peers'] as $peer) {
            if ($peer['action'] === ResiduePlan::ACTION_REMOVE) {
                $out[] = ['peer', $peer['id'], $peer['comment']];
            }
        }
        foreach ($plan['addresses'] as $address) {
            if ($address['action'] === ResiduePlan::ACTION_REMOVE) {
                $out[] = ['address', $address['id'], $address['address']];
            }
        }
        if ($plan['interface']['action'] === ResiduePlan::ACTION_REMOVE) {
            $out[] = ['interface', $plan['interface']['id'], WireguardManager::IFACE];
        }

        return $out;
    }

    private function render(array $plan): void
    {
        $verb = fn (string $action) => $action === ResiduePlan::ACTION_REMOVE ? 'RETIRAR' : 'dejar';

        $iface = $plan['interface'];
        $this->line('Interfaz ' . WireguardManager::IFACE . ': '
            . ($iface['present'] ? $verb($iface['action']) . ' — ' . $iface['reason'] : $iface['reason']));

        if (!empty($plan['peers'])) {
            $this->table(
                ['Peer', 'Dirección', 'Último saludo', 'Acción', 'Motivo'],
                array_map(fn ($p) => [
                    $p['comment'] !== '' ? $p['comment'] : '(sin comentario)',
                    $p['allowed_address'],
                    $p['last_handshake'] ?? 'nunca',
                    $verb($p['action']),
                    $p['reason'],
                ], $plan['peers'])
            );
        }

        if (!empty($plan['addresses'])) {
            $this->table(
                ['Dirección', 'Comentario', 'Acción', 'Motivo'],
                array_map(fn ($a) => [
                    $a['address'],
                    $a['comment'] !== '' ? $a['comment'] : '(sin comentario)',
                    $verb($a['action']),
                    $a['reason'],
                ], $plan['addresses'])
            );
        }
    }
}

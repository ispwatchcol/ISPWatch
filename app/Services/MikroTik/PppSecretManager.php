<?php

namespace App\Services\MikroTik;

use Illuminate\Support\Facades\Log;

/**
 * PPP Secret Manager
 * 
 * Handles VPN user management: creating/updating PPP secrets,
 * checking active connections, and verifying VPN status.
 */
class PppSecretManager
{
    private MikroTikConnectionManager $connectionManager;
    private MikroTikApiProtocol $apiProtocol;

    public function __construct(
        ?MikroTikConnectionManager $connectionManager = null,
        ?MikroTikApiProtocol $apiProtocol = null
    ) {
        $this->connectionManager = $connectionManager ?? new MikroTikConnectionManager();
        $this->apiProtocol = $apiProtocol ?? $this->connectionManager->getApiProtocol();
    }

    // ==================== PPP ACTIVE CONNECTIONS ====================

    /**
     * Get PPP active connections (VPN status)
     * Uses API first, SSH as fallback
     */
    public function getPppActive(): array
    {
        $apiResult = $this->getPppActiveViaApi();
        if ($apiResult['success']) {
            return $apiResult;
        }

        Log::info('[PppSecretManager] API failed for getPppActive, trying SSH', [
            'api_error' => $apiResult['message'] ?? 'unknown'
        ]);

        return $this->getPppActiveViaSsh();
    }

    /**
     * Get PPP active connections via API
     */
    private function getPppActiveViaApi(): array
    {
        try {
            $socket = $this->apiProtocol->connect(
                $this->connectionManager->getApiHost(),
                $this->connectionManager->getApiPort(),
                10
            );

            if (!$socket) {
                return ['success' => false, 'message' => 'API connection failed'];
            }

            if (
                !$this->apiProtocol->login(
                    $socket,
                    $this->connectionManager->getApiUser(),
                    $this->connectionManager->getApiPass()
                )
            ) {
                $this->apiProtocol->close($socket);
                return ['success' => false, 'message' => 'API authentication failed'];
            }

            $this->apiProtocol->sendCommand($socket, '/ppp/active/print');
            $records = $this->apiProtocol->readAllRecords($socket);

            $this->apiProtocol->close($socket);

            $connections = [];
            foreach ($records as $record) {
                $connections[] = [
                    'name' => $record['name'] ?? '',
                    'service' => $record['service'] ?? 'l2tp',
                    'caller_id' => $record['caller-id'] ?? '',
                    'address' => $record['address'] ?? '',
                    'uptime' => $record['uptime'] ?? '',
                ];
            }

            return [
                'success' => true,
                'method' => 'API',
                'connections' => $connections,
            ];

        } catch (\Throwable $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Get PPP active connections via SSH
     */
    private function getPppActiveViaSsh(): array
    {
        $result = $this->connectionManager->executeSsh('/ppp active print');

        if (!$result['success']) {
            return $result;
        }

        $lines = explode("\n", $result['output']);
        $connections = [];

        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line) || str_starts_with($line, 'Flags') || str_starts_with($line, '#')) {
                continue;
            }

            if (preg_match('/^\d+\s+(\S+)\s+l2tp\s+(\S+)\s+(\S+)\s+(\S+)/', $line, $matches)) {
                $connections[] = [
                    'name' => $matches[1],
                    'service' => 'l2tp',
                    'caller_id' => $matches[2],
                    'address' => $matches[3],
                    'uptime' => $matches[4],
                ];
            }
        }

        return [
            'success' => true,
            'method' => 'SSH',
            'connections' => $connections,
            'raw' => $result['output'],
        ];
    }

    // ==================== VPN CONNECTION CHECK ====================

    /**
     * Check if specific VPN user is connected.
     *
     * "Conectado" no es toda la verdad. Si OTRA sesión activa entra desde la
     * misma IP pública (`caller-id`), hay dos túneles L2TP compitiendo desde el
     * mismo punto y **se tumban entre sí**: es la patología de los dos flujos
     * descrita en ARQUITECTURA.md, y deja al router con dos direcciones de
     * overlay, así que todo lo que el CORE inicie hacia él (API, ssh-exec) se
     * cuelga a mitad de camino. Medido en producción el 2026-08-13: dos sesiones
     * desde 190.14.255.100 reciclando cada 1-2 minutos mientras la sesión que no
     * compartía pública llevaba 1h44m intacta.
     *
     * Devolver solo `connected: true` ocultaba justo eso — el botón decía
     * "VPN ACTIVA" y la lectura de interfaces fallaba a continuación sin que
     * nada relacionara las dos cosas.
     */
    public function isVpnConnected(string $vpnUsername): array
    {
        $result = $this->getPppActive();

        if (!$result['success']) {
            return [
                'success' => false,
                'connected' => false,
                'message' => $result['message'] ?? 'Error al consultar conexiones',
            ];
        }

        $connections = $result['connections'] ?? [];

        foreach ($connections as $conn) {
            if ($conn['name'] === $vpnUsername) {
                $siblings = $this->sessionsSharingCallerId($connections, $conn);

                return [
                    'success' => true,
                    'connected' => true,
                    'message' => empty($siblings)
                        ? '✅ VPN ACTIVA'
                        : '⚠️ VPN ACTIVA pero con túnel duplicado desde la misma IP pública',
                    'method' => $result['method'] ?? 'unknown',
                    'assigned_ip' => $conn['address'] ?? null,
                    'uptime' => $conn['uptime'] ?? null,
                    'caller_id' => $conn['caller_id'] ?? null,
                    'duplicate_tunnels' => $siblings,
                ];
            }
        }

        return [
            'success' => true,
            'connected' => false,
            'message' => '❌ VPN no conectada',
            'method' => $result['method'] ?? 'unknown',
        ];
    }

    /**
     * Other active sessions dialling in from the same public IP as $session.
     *
     * @param  array<int, array<string, mixed>> $connections
     * @param  array<string, mixed>             $session
     * @return array<int, array{name: string, address: string, uptime: string}>
     */
    public function sessionsSharingCallerId(array $connections, array $session): array
    {
        $callerId = trim((string) ($session['caller_id'] ?? ''));

        // Sin caller-id no hay nada que comparar. No lo tratamos como "sin
        // duplicados": simplemente no lo sabemos, y afirmarlo sería peor.
        if ($callerId === '') {
            return [];
        }

        // Solo dos L2TP/IPsec se pisan: el CORE arma la política IPsec por IP
        // pública y puerto 1701, y dos clientes detrás del mismo NAT se la
        // disputan. Una sesión de otro tipo (SSTP, OVPN...) desde la misma
        // pública convive sin problema. El CORE es compartido con otro
        // aplicativo (Olterra), así que comparar solo el caller-id daba
        // falsas alarmas de «túnel duplicado» contra sesiones que no eran L2TP.
        if ($this->isKnownNonL2tp($session)) {
            return [];
        }

        $siblings = [];

        foreach ($connections as $other) {
            if (($other['name'] ?? '') === ($session['name'] ?? '')) {
                continue;
            }
            if (trim((string) ($other['caller_id'] ?? '')) !== $callerId) {
                continue;
            }
            if ($this->isKnownNonL2tp($other)) {
                continue;
            }

            $siblings[] = [
                'name'    => (string) ($other['name'] ?? ''),
                'address' => (string) ($other['address'] ?? ''),
                'uptime'  => (string) ($other['uptime'] ?? ''),
            ];
        }

        return $siblings;
    }

    /**
     * ¿La sesión dice ser de un tipo que NO es L2TP?
     *
     * Sin `service` no sabemos el tipo, y entonces se trata como L2TP: es lo
     * prudente, porque callar un choque real cuesta más que un aviso de más.
     */
    private function isKnownNonL2tp(array $session): bool
    {
        $service = strtolower(trim((string) ($session['service'] ?? '')));

        return $service !== '' && $service !== 'l2tp';
    }

    // ==================== PPP SECRET MANAGEMENT ====================

    /**
     * Create or Update PPP secret
     * Uses API ONLY (SSH fallback disabled for production - causes timeouts)
     */
    public function ensurePppSecret(
        string $username,
        string $password,
        string $service = 'l2tp',
        string $profile = 'default',
        string $comment = 'ISPWatch Auto'
    ): array {
        $apiResult = $this->ensurePppSecretViaApi($username, $password, $service, $profile, $comment);

        if (!$apiResult['success']) {
            Log::warning('[PppSecretManager] API failed for ensurePppSecret', [
                'api_error' => $apiResult['message'] ?? 'unknown',
                'username' => $username,
            ]);
        }

        return $apiResult;
    }

    /**
     * Create or Update PPP secret via API
     */
    private function ensurePppSecretViaApi(
        string $username,
        string $password,
        string $service,
        string $profile,
        string $comment = 'ISPWatch Auto'
    ): array {
        try {
            Log::info('[PppSecretManager] Intentando crear/actualizar secret via API', [
                'username' => $username,
            ]);

            $socket = $this->apiProtocol->connect(
                $this->connectionManager->getApiHost(),
                $this->connectionManager->getApiPort(),
                10
            );

            if (!$socket) {
                return ['success' => false, 'message' => 'API connection failed'];
            }

            if (
                !$this->apiProtocol->login(
                    $socket,
                    $this->connectionManager->getApiUser(),
                    $this->connectionManager->getApiPass()
                )
            ) {
                $this->apiProtocol->close($socket);
                return ['success' => false, 'message' => 'API authentication failed'];
            }

            // Check if secret exists
            $this->apiProtocol->sendCommand($socket, '/ppp/secret/print', [
                '?name=' . $username,
            ]);
            $existing = $this->apiProtocol->readAllRecords($socket);

            $action = 'unknown';
            $apiError = null;

            if (!empty($existing)) {
                // Update existing
                $secretId = $existing[0]['.id'] ?? null;
                if ($secretId) {
                    Log::info('[PppSecretManager] Actualizando secret existente', ['id' => $secretId]);
                    $this->apiProtocol->sendCommand($socket, '/ppp/secret/set', [
                        '=.id=' . $secretId,
                        '=password=' . $password,
                        '=service=' . $service,
                        '=profile=' . $profile,
                    ]);
                    $apiError = $this->apiProtocol->readUntilDoneWithError($socket);
                    $action = 'updated';
                }
            } else {
                // Create new
                Log::info('[PppSecretManager] Creando nuevo secret', ['username' => $username]);
                $this->apiProtocol->sendCommand($socket, '/ppp/secret/add', [
                    '=name='     . $username,
                    '=password=' . $password,
                    '=service='  . $service,
                    '=profile='  . $profile,
                    '=comment='  . $comment,
                ]);
                $apiError = $this->apiProtocol->readUntilDoneWithError($socket);
                $action = 'created';
            }

            if ($apiError) {
                $this->apiProtocol->close($socket);
                return [
                    'success' => false,
                    'message' => "API error: $apiError",
                    'action' => $action,
                ];
            }

            usleep(100000); // 100ms pause

            // Verify creation
            $this->apiProtocol->sendCommand($socket, '/ppp/secret/print', [
                '?name=' . $username,
            ]);
            $verification = $this->apiProtocol->readAllRecords($socket);

            $this->apiProtocol->close($socket);

            if (empty($verification)) {
                return [
                    'success' => false,
                    'message' => 'Secret no encontrado después de creación/actualización',
                    'action' => $action,
                ];
            }

            Log::info('[PppSecretManager] PPP secret gestionado exitosamente', [
                'username' => $username,
                'action' => $action,
            ]);

            return [
                'success' => true,
                'method' => 'API',
                'action' => $action,
                'message' => "Secret {$action} successfully via API",
                'verified' => true,
            ];

        } catch (\Throwable $e) {
            Log::error('[PppSecretManager] Exception managing PPP secret', [
                'error' => $e->getMessage(),
            ]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    /**
     * Create or Update PPP secret via SSH (fallback method)
     */
    public function ensurePppSecretViaSsh(
        string $username,
        string $password,
        string $service,
        string $profile,
        string $comment = 'ISPWatch Auto'
    ): array {
        $current = $this->getPppSecret($username);

        if (!$current['success']) {
            return $current;
        }

        if ($current['found']) {
            $cmd = sprintf(
                '/ppp secret set [find name=%s] password=%s service=%s profile=%s',
                escapeshellarg($username),
                escapeshellarg($password),
                escapeshellarg($service),
                escapeshellarg($profile)
            );
            $action = "updated";
        } else {
            $cmd = sprintf(
                '/ppp secret add name=%s password=%s service=%s profile=%s comment="%s"',
                escapeshellarg($username),
                escapeshellarg($password),
                escapeshellarg($service),
                escapeshellarg($profile),
                addslashes($comment)
            );
            $action = "created";
        }

        $result = $this->connectionManager->executeSsh($cmd);

        if ($result['success']) {
            $result['method'] = 'SSH';
            $result['action'] = $action;
            $result['message'] = "Secret $action successfully via SSH";
        }

        return $result;
    }

    /**
     * Get specific PPP secret details (SSH only)
     */
    public function getPppSecret(string $username): array
    {
        $cmd = sprintf('/ppp secret print detail where name=%s', escapeshellarg($username));
        $result = $this->connectionManager->executeSsh($cmd);

        if (!$result['success']) {
            return $result;
        }

        $output = $result['output'];

        if (trim($output) === '' || !str_contains($output, 'name=')) {
            return [
                'success' => true,
                'found' => false,
                'data' => null,
                'raw_debug' => $output
            ];
        }

        return [
            'success' => true,
            'found' => true,
            'raw' => $output
        ];
    }

    /**
     * Create PPP secret for new router (Legacy wrapper)
     */
    public function createPppSecret(string $username, string $password): array
    {
        return $this->ensurePppSecret($username, $password);
    }

    // ==================== IP POOL MANAGEMENT (CORE) ====================

    /**
     * Ensure an IP pool exists on the CORE. Creates it if missing.
     */
    public function ensureIpPool(string $poolName, string $ranges): array
    {
        try {
            $socket = $this->apiProtocol->connect(
                $this->connectionManager->getApiHost(),
                $this->connectionManager->getApiPort(),
                10
            );
            if (!$socket) {
                return ['success' => false, 'message' => 'API connection failed'];
            }

            if (!$this->apiProtocol->login(
                $socket,
                $this->connectionManager->getApiUser(),
                $this->connectionManager->getApiPass()
            )) {
                $this->apiProtocol->close($socket);
                return ['success' => false, 'message' => 'API authentication failed'];
            }

            $this->apiProtocol->sendCommand($socket, '/ip/pool/print', ['?name=' . $poolName]);
            $existing = $this->apiProtocol->readAllRecords($socket);

            if (!empty($existing)) {
                $this->apiProtocol->close($socket);
                Log::debug('[PppSecretManager] IP pool ya existe', ['pool' => $poolName]);
                return ['success' => true, 'action' => 'exists'];
            }

            $this->apiProtocol->sendCommand($socket, '/ip/pool/add', [
                '=name='   . $poolName,
                '=ranges=' . $ranges,
            ]);
            $error = $this->apiProtocol->readUntilDoneWithError($socket);
            $this->apiProtocol->close($socket);

            if ($error) {
                return ['success' => false, 'message' => "API error: $error"];
            }

            Log::info('[PppSecretManager] IP pool creado en CORE', ['pool' => $poolName, 'ranges' => $ranges]);
            return ['success' => true, 'action' => 'created'];

        } catch (\Throwable $e) {
            Log::error('[PppSecretManager] Error creando IP pool', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // ==================== PPP PROFILE MANAGEMENT (CORE) ====================

    /**
     * Ensure a PPP profile for tenant VPN exists on the CORE. Creates it if missing.
     */
    public function ensurePppProfile(string $profileName, string $localAddress, string $remotePool): array
    {
        try {
            $socket = $this->apiProtocol->connect(
                $this->connectionManager->getApiHost(),
                $this->connectionManager->getApiPort(),
                10
            );
            if (!$socket) {
                return ['success' => false, 'message' => 'API connection failed'];
            }

            if (!$this->apiProtocol->login(
                $socket,
                $this->connectionManager->getApiUser(),
                $this->connectionManager->getApiPass()
            )) {
                $this->apiProtocol->close($socket);
                return ['success' => false, 'message' => 'API authentication failed'];
            }

            $this->apiProtocol->sendCommand($socket, '/ppp/profile/print', ['?name=' . $profileName]);
            $existing = $this->apiProtocol->readAllRecords($socket);

            if (!empty($existing)) {
                $this->apiProtocol->close($socket);
                Log::debug('[PppSecretManager] Perfil PPP ya existe', ['profile' => $profileName]);
                return ['success' => true, 'action' => 'exists'];
            }

            $this->apiProtocol->sendCommand($socket, '/ppp/profile/add', [
                '=name='           . $profileName,
                '=local-address='  . $localAddress,
                '=remote-address=' . $remotePool,
                '=use-encryption=yes',
                '=change-tcp-mss=yes',
            ]);
            $error = $this->apiProtocol->readUntilDoneWithError($socket);
            $this->apiProtocol->close($socket);

            if ($error) {
                return ['success' => false, 'message' => "API error: $error"];
            }

            Log::info('[PppSecretManager] Perfil PPP creado en CORE', [
                'profile'      => $profileName,
                'localAddress' => $localAddress,
                'remotePool'   => $remotePool,
            ]);
            return ['success' => true, 'action' => 'created'];

        } catch (\Throwable $e) {
            Log::error('[PppSecretManager] Error creando perfil PPP', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }

    // ==================== FIREWALL ADDRESS-LIST (CORE) ====================

    /**
     * Ensure an entry exists in a CORE /ip firewall address-list. Idempotent:
     * checks first and only adds if the exact list+address pair is missing.
     *
     * Used to auto-add each tenant's VPN /24 to the firewall bypass list so new
     * tenants/routers never get blocked by the input chain's blacklist logic.
     */
    public function ensureCoreAddressListEntry(string $list, string $address, string $comment = 'ISPWatch Auto'): array
    {
        try {
            $socket = $this->apiProtocol->connect(
                $this->connectionManager->getApiHost(),
                $this->connectionManager->getApiPort(),
                10
            );
            if (!$socket) {
                return ['success' => false, 'message' => 'API connection failed'];
            }

            if (!$this->apiProtocol->login(
                $socket,
                $this->connectionManager->getApiUser(),
                $this->connectionManager->getApiPass()
            )) {
                $this->apiProtocol->close($socket);
                return ['success' => false, 'message' => 'API authentication failed'];
            }

            $this->apiProtocol->sendCommand($socket, '/ip/firewall/address-list/print', [
                '?list='    . $list,
                '?address=' . $address,
            ]);
            $existing = $this->apiProtocol->readAllRecords($socket);

            if (!empty($existing)) {
                $this->apiProtocol->close($socket);
                Log::debug('[PppSecretManager] Entrada address-list ya existe', [
                    'list' => $list, 'address' => $address,
                ]);
                return ['success' => true, 'action' => 'exists'];
            }

            $this->apiProtocol->sendCommand($socket, '/ip/firewall/address-list/add', [
                '=list='    . $list,
                '=address=' . $address,
                '=comment=' . $comment,
            ]);
            $error = $this->apiProtocol->readUntilDoneWithError($socket);
            $this->apiProtocol->close($socket);

            if ($error) {
                return ['success' => false, 'message' => "API error: $error"];
            }

            Log::info('[PppSecretManager] Entrada address-list creada en CORE', [
                'list' => $list, 'address' => $address,
            ]);
            return ['success' => true, 'action' => 'created'];

        } catch (\Throwable $e) {
            Log::error('[PppSecretManager] Error creando entrada address-list', ['error' => $e->getMessage()]);
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

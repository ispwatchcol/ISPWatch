<?php

namespace App\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use App\Models\User;

class AuthController extends Controller
{
    /**
     * Máximo de intentos de login permitidos por minuto
     */
    private const MAX_ATTEMPTS = 5;
    private const DECAY_MINUTES = 1;

    /** Tope de cuentas con el mismo usuario a desempatar: cada una cuesta un bcrypt. */
    private const MAX_LOGIN_CANDIDATES = 5;

    public function login(Request $request)
    {
        try {
            // ===== 1. RATE LIMITING =====
            $rateLimitKey = $this->getRateLimitKey($request);

            if (RateLimiter::tooManyAttempts($rateLimitKey, self::MAX_ATTEMPTS)) {
                $seconds = RateLimiter::availableIn($rateLimitKey);

                Log::warning('Rate limit exceeded for login', [
                    'ip' => $request->realIp(),
                    'email_tenant' => $request->email_tenant ?? 'unknown',
                    'retry_after' => $seconds,
                ]);

                return response()->json([
                    'success' => false,
                    'message' => "Demasiados intentos. Espera {$seconds} segundos.",
                    'retry_after' => $seconds,
                ], 429);
            }

            // ===== 2. VALIDACIÓN =====
            $request->validate([
                'email_tenant' => 'required|string|max:100',
                'password' => 'required|string|max:100',
            ]);

            // ===== 3. SANITIZACIÓN =====
            $emailTenant = $this->sanitizeInput($request->email_tenant);

            // Detectar patrones sospechosos
            if ($this->detectSuspiciousInput($emailTenant)) {
                Log::alert('Suspicious login attempt detected', [
                    'ip' => $request->realIp(),
                    'raw_input' => $request->email_tenant,
                    'sanitized_input' => $emailTenant,
                    'user_agent' => $request->userAgent(),
                ]);

                return response()->json([
                    'success' => false,
                    'message' => 'Entrada no válida detectada.',
                ], 400);
            }

            // ===== 4. BUSCAR USUARIO =====
            // Sin distinguir mayúsculas: «Juan_Perez@…» y «juan_perez@…» son el
            // mismo usuario (§ 146).
            $user = $this->findLoginUser($emailTenant, (string) $request->password);

            if (!$user) {
                $this->handleFailedAttempt($request, $rateLimitKey, $emailTenant);
                return response()->json(['success' => false, 'message' => 'Credenciales incorrectas.'], 401);
            }

            // CHECK EMAIL VERIFICATION
            if (!$user->hasVerifiedEmail()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Por favor verifica tu correo electrónico antes de iniciar sesión. Revisa tu bandeja de entrada o usa la opción de reenviar correo.'
                ], 403);
            }

            // ===== 5. VERIFICAR CONTRASEÑA =====
            if (!Hash::check($request->password, $user->password)) {
                $this->handleFailedAttempt($request, $rateLimitKey, $emailTenant);
                return response()->json(['success' => false, 'message' => 'Credenciales incorrectas.'], 401);
            }

            // ===== 6. LOGIN EXITOSO =====
            RateLimiter::clear($rateLimitKey);

            $user->update(['last_access' => now()]);

            // Iniciar sesión para el guard 'web' (Persistencia de sesión)
            // Wrapped in try-catch to handle session issues in production
            try {
                auth()->login($user, true);
                if ($request->hasSession()) {
                    $request->session()->regenerate();
                }
            } catch (\Exception $e) {
                // Log session error but continue - frontend uses localStorage anyway
                Log::warning('Session handling failed during login', [
                    'user_id' => $user->id,
                    'error' => $e->getMessage(),
                ]);
            }

            Log::info('Successful login', [
                'user_id' => $user->id,
                'email_tenant' => $user->email_tenant,
                'ip' => $request->realIp(),
            ]);

            $user->load(['role' => fn($q) => $q->withoutGlobalScope('tenant')]);

            return response()->json([
                'success' => true,
                'data' => [
                    'id' => $user->id,
                    'user_name' => $user->user_name,
                    'user_lastname' => $user->user_lastname,
                    'email_tenant' => $user->email_tenant,
                    'role_id' => $user->role_id,
                    'tenant_id' => $user->tenant_id,
                    'role_name' => $user->role?->name ?? 'Sin rol',
                    'role_code' => $user->role?->code ?? null,
                    'permissions' => $user->role?->permissions ?? [],
                    'has_staff_profile' => $user->staffProfile !== null,
                    'is_superadmin' => $user->is_superadmin ?? false,
                    // Sólo el tenant operador administra llaves de la API
                    // pública. Va calculado en el backend (config/api_keys.php)
                    // y no comparando el tenant en el front: son dos fuentes de
                    // verdad que se desincronizarían al cambiar el operador.
                    'is_api_key_operator' => (int) $user->tenant_id === (int) config('api_keys.operator_tenant_id'),
                    // Sólo para el superadmin: un tenant operador inexistente
                    // no falla, hace desaparecer la emisión centralizada (P-35).
                    'api_key_operator_issue' => ($user->is_superadmin ?? false)
                        ? \App\Support\ApiKeyOperator::configurationIssue()
                        : null,
                    // Interruptor del auto-servicio. Viaja aparte del permiso
                    // porque son cosas distintas: el permiso dice si ESTE
                    // usuario puede emitir, y esto dice si la plataforma lo
                    // permite hoy. Sin él, apagar el auto-servicio dejaría la
                    // pestaña visible devolviendo 403 al abrirla.
                    'self_service_api_keys' => (bool) config('api_keys.self_service.enabled'),
                ]
            ]);

        } catch (ValidationException $e) {
            // Se relanza para que Laravel la convierta en el 422 con el detalle
            // por campo. Sin esto la atrapaba el `catch (\Exception)` de abajo y
            // un «falta el campo contraseña» salía como 500 «Error interno del
            // servidor»: el usuario no sabía qué corregir y el log se llenaba de
            // errores internos que no lo eran.
            throw $e;
        } catch (\Exception $e) {
            // Log the full error for debugging (internamente, nunca al usuario)
            Log::error('Login error', [
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
                'trace' => $e->getTraceAsString(),
            ]);

            // Nunca retornar información de debug al usuario
            return response()->json([
                'success' => false,
                'message' => 'Error interno del servidor.',
            ], 500);
        }
    }

    /**
     * La cuenta de un usuario de acceso, sin distinguir mayúsculas (§ 146).
     *
     * Antes era un `where('email_tenant', …)` exacto. En PostgreSQL eso
     * distingue mayúsculas, y el alta de personal guardaba el usuario tal como
     * se tecleó: quien lo creó «Juan_Perez@…» no podía entrar como «juan_perez@…».
     *
     * `email_tenant` no tiene índice único y hay usuarios repetidos (dos clientes
     * «Juan Pérez» autogenerados comparten juan.perez@dominio). Si varias cuentas
     * responden al mismo usuario, entra la única cuya contraseña coincide. Con
     * cero o con varias no entra nadie, en vez de la que saliera primero.
     */
    private function findLoginUser(string $emailTenant, string $password): ?User
    {
        $candidatos = User::with('role')
            ->whereRaw('LOWER(email_tenant) = ?', [mb_strtolower($emailTenant)])
            ->orderBy('id')
            ->limit(self::MAX_LOGIN_CANDIDATES)
            ->get();

        if ($candidatos->count() <= 1) {
            return $candidatos->first();
        }

        $conEsaClave = $candidatos->filter(function (User $candidato) use ($password) {
            try {
                return $candidato->password && Hash::check($password, $candidato->password);
            } catch (\RuntimeException) {
                // Un hash que no es bcrypt en OTRA cuenta no debe tumbar el login.
                return false;
            }
        });

        if ($conEsaClave->count() === 1) {
            return $conEsaClave->first();
        }

        Log::warning('Login ambiguo: varias cuentas comparten el usuario de acceso', [
            'email_tenant'  => $emailTenant,
            'cuentas'       => $candidatos->pluck('id')->all(),
            'con_esa_clave' => $conEsaClave->count(),
        ]);

        return null;
    }

    /**
     * Genera una clave única para rate limiting basada en IP + email
     */
    private function getRateLimitKey(Request $request): string
    {
        return 'login_attempt:' . $request->realIp() . ':' . Str::lower($request->email_tenant ?? '');
    }

    /**
     * Maneja un intento de login fallido
     */
    private function handleFailedAttempt(Request $request, string $rateLimitKey, string $emailTenant): void
    {
        RateLimiter::hit($rateLimitKey, self::DECAY_MINUTES * 60);

        Log::warning('Failed login attempt', [
            'ip' => $request->realIp(),
            'email_tenant' => $emailTenant,
            'attempts_remaining' => self::MAX_ATTEMPTS - RateLimiter::attempts($rateLimitKey),
            'user_agent' => $request->userAgent(),
        ]);
    }

    /**
     * Sanitiza la entrada eliminando caracteres peligrosos
     */
    private function sanitizeInput(string $input): string
    {
        // Eliminar tags HTML
        $sanitized = strip_tags($input);

        // Eliminar caracteres de control
        $sanitized = preg_replace('/[\x00-\x1F\x7F]/', '', $sanitized);

        // Trim espacios
        $sanitized = trim($sanitized);

        return $sanitized;
    }

    /**
     * Detecta patrones sospechosos de inyección
     */
    private function detectSuspiciousInput(string $input): bool
    {
        $suspiciousPatterns = [
            '/[\'"]/',                    // Comillas (SQL injection)
            '/--/',                       // SQL comment
            '/;/',                        // Statement terminator
            '/\/\*/',                     // SQL block comment
            '/\bunion\b/i',               // SQL UNION
            '/\bselect\b/i',              // SQL SELECT
            '/\bdrop\b/i',                // SQL DROP
            '/\binsert\b/i',              // SQL INSERT
            '/\bdelete\b/i',              // SQL DELETE
            '/\bupdate\b.*\bset\b/i',     // SQL UPDATE SET
            '/<script/i',                 // XSS script
            '/javascript:/i',             // XSS protocol
            '/on\w+\s*=/i',               // XSS event handlers
        ];

        foreach ($suspiciousPatterns as $pattern) {
            if (preg_match($pattern, $input)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Retorna el usuario autenticado con su rol y permisos actuales.
     * Usado por el frontend para refrescar permisos sin cerrar sesión.
     */
    public function me(Request $request)
    {
        // Bypass the Role tenant global scope: a user's own role must always resolve
        // regardless of tenant matching (mirrors @login). Otherwise a page refresh
        // that calls /me would drop the role and strip the user's permissions.
        $user = $request->user()->load(['role' => fn($q) => $q->withoutGlobalScope('tenant')]);

        return response()->json([
            'success' => true,
            'data' => [
                'id'               => $user->id,
                'user_name'        => $user->user_name,
                'user_lastname'    => $user->user_lastname,
                'email_tenant'     => $user->email_tenant,
                'role_id'          => $user->role_id,
                'tenant_id'        => $user->tenant_id,
                'role_name'        => $user->role?->name ?? 'Sin rol',
                'role_code'        => $user->role?->code ?? null,
                'permissions'      => $user->role?->permissions ?? [],
                'has_staff_profile' => $user->staffProfile !== null,
                'is_superadmin'    => $user->is_superadmin ?? false,
                'is_api_key_operator' => (int) $user->tenant_id === (int) config('api_keys.operator_tenant_id'),
                'api_key_operator_issue' => ($user->is_superadmin ?? false)
                    ? \App\Support\ApiKeyOperator::configurationIssue()
                    : null,
                'self_service_api_keys' => (bool) config('api_keys.self_service.enabled'),
            ],
        ]);
    }
}

<?php

namespace App\Http\Middleware;

use App\Models\McpCredential;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateCeisaApi
{
    /**
     * Otentikasi H2H API CEISA 4.0 menggunakan internal/H2H API key
     * atau McpCredential token (scope + permission). Fail-closed (401/403).
     */
    public function handle(Request $request, Closure $next, ?string $permissions = null): Response
    {
        $requiredPermissions = array_values(array_filter(
            array_map('trim', explode('|', (string) $permissions))
        ));

        $rawToken = $request->header('X-CEISA-Api-Key')
            ?? $request->header('X-API-Key')
            ?? $request->header('X-MCP-Token')
            ?? $request->bearerToken();

        if ($rawToken !== null) {
            $token = trim((string) $rawToken);
            if (str_starts_with($token, 'Bearer ')) {
                $token = trim(substr($token, 7));
            }

            if ($token === '') {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Kredensial API CEISA tidak valid.',
                ], 401);
            }

            $internalKey = (string) config('ceisa.api.internal_api_key', '');
            $h2hKey = (string) config('ceisa.api.h2h_api_key', '');

            if ($internalKey !== '' && hash_equals($internalKey, $token)) {
                $granted = (array) config('ceisa.api.internal_api_permissions', ['document.view']);
                if (empty($requiredPermissions) || empty(array_intersect($requiredPermissions, $granted))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden: Internal API key tidak memiliki izin (' . implode('|', $requiredPermissions) . ').',
                    ], 403);
                }

                return $next($request);
            }

            if ($h2hKey !== '' && hash_equals($h2hKey, $token)) {
                $granted = (array) config('ceisa.api.h2h_api_permissions', ['document.view']);
                if ((!$request->isMethod('GET') && !$request->isMethod('HEAD'))
                    || empty($requiredPermissions)
                    || empty(array_intersect($requiredPermissions, $granted))) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden: H2H API key hanya diizinkan untuk endpoint baca yang terotorisasi.',
                    ], 403);
                }

                return $next($request);
            }

            $hash = hash('sha256', $token);
            $credential = McpCredential::with('user.roles.permissions')
                ->where('token_hash', $hash)
                ->first();

            if (!$credential || !$credential->isValid()) {
                return response()->json([
                    'success' => false,
                    'message' => 'Unauthorized: Token API CEISA tidak sah, dicabut, atau kedaluwarsa.',
                ], 401);
            }

            // Isolasi domain token: token mobile tidak boleh digunakan ke H2H CEISA API
            $providerHint = strtolower((string) ($credential->provider_hint ?? ''));
            if (str_starts_with($providerHint, 'mobile') || str_starts_with($token, 'genie_mob_')) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Token Mobile API tidak diizinkan mengakses endpoint H2H CEISA.',
                ], 403);
            }

            $credential->markAsUsed();

            $isMutating = !$request->isMethod('GET') && !$request->isMethod('HEAD');
            $isSubmitRoute = $request->is('api/v1/ceisa/bc-*/submit');
            $allowedScopes = $isSubmitRoute
                ? ['customs:submit', 'ceisa:submit', 'customs:write', 'customs:*', '*']
                : ($isMutating
                    ? ['customs:create', 'customs:write', 'customs:submit', 'ceisa:submit', 'customs:*', '*']
                    : ['customs:read', 'customs:create', 'customs:write', 'customs:submit', 'ceisa:submit', 'customs:*', '*']);

            if (!$credential->hasAnyScope($allowedScopes)) {
                return response()->json([
                    'success' => false,
                    'message' => 'Forbidden: Token tidak memiliki scope izin API CEISA yang dibutuhkan.',
                ], 403);
            }

            if (!empty($requiredPermissions)) {
                if (!$credential->user || !$credential->user->is_active) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden: Pengguna terkait token tidak aktif atau tidak ditemukan.',
                    ], 403);
                }

                $hasPerm = $credential->user->isSuperAdmin()
                    || $credential->user->hasAnyPermission($requiredPermissions);

                if (!$hasPerm) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden: Pengguna terkait token tidak memiliki izin yang dibutuhkan (' . implode('|', $requiredPermissions) . ').',
                    ], 403);
                }
            }

            $request->attributes->set('mcp_credential', $credential);

            return $next($request);
        }

        return response()->json([
            'success' => false,
            'message' => 'Unauthorized: Kredensial API CEISA wajib disertakan.',
        ], 401);
    }
}

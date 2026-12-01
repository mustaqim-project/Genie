<?php

namespace App\Http\Middleware;

use App\Models\McpCredential;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateMobileApi
{
    /**
     * Otentikasi Bearer Token untuk Mobile App API menggunakan McpCredential (SHA-256).
     */
    public function handle(Request $request, Closure $next, ?string $permissions = null): Response
    {
        $rawToken = $request->bearerToken() ?? $request->header('X-Mobile-Token');
        if (!$rawToken || trim($rawToken) === '') {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated: Bearer token diperlukan.',
            ], 401);
        }

        $tokenHash = hash('sha256', trim($rawToken));
        $credential = McpCredential::with('user')
            ->where('token_hash', $tokenHash)
            ->first();

        if (!$credential || !$credential->isValid()) {
            return response()->json([
                'success' => false,
                'message' => 'Unauthenticated: Token tidak valid, kedaluwarsa, atau telah dicabut.',
            ], 401);
        }

        // Isolasi domain token: token MCP/AI non-mobile tidak boleh dipakai mengakses Mobile API
        $providerHint = strtolower((string) ($credential->provider_hint ?? ''));
        if (!str_starts_with($providerHint, 'mobile') && !str_starts_with(trim((string) $rawToken), 'genie_mob_')) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Token non-mobile tidak diizinkan mengakses endpoint Mobile API.',
            ], 403);
        }

        $user = $credential->user;
        if (!$user || !$user->is_active) {
            return response()->json([
                'success' => false,
                'message' => 'Forbidden: Akun pengguna tidak aktif.',
            ], 403);
        }

        Auth::setUser($user);
        $request->attributes->set('mobile_credential', $credential);
        $credential->updateQuietly(['last_used_at' => now()]);

        if ($permissions) {
            $required = array_values(array_filter(array_map('trim', explode('|', $permissions))));
            if (!empty($required) && !$user->isSuperAdmin()) {
                $allowed = false;
                foreach ($required as $perm) {
                    if ($user->hasPermission($perm)) {
                        $allowed = true;
                        break;
                    }
                }
                if (!$allowed) {
                    return response()->json([
                        'success' => false,
                        'message' => 'Forbidden: Anda tidak memiliki izin (' . implode('|', $required) . ').',
                    ], 403);
                }
            }
        }

        return $next($request);
    }
}

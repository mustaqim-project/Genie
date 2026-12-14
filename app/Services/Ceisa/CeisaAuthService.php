<?php

namespace App\Services\Ceisa;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

class CeisaAuthService
{
    protected string $authUrl;
    protected string $refreshTokenUrl;
    protected string $username;
    protected string $password;
    protected bool $mockMode;
    protected int $tokenTtl;

    public function __construct()
    {
        $this->authUrl = (string) (config('ceisa.api.auth_url') ?: 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/login');
        $this->refreshTokenUrl = (string) (config('ceisa.api.refresh_token_url') ?: 'https://apis-gw.beacukai.go.id/v1/openapi-auth/user/update-token');
        $this->username = (string) (config('ceisa.api.username') ?? '');
        $this->password = (string) (config('ceisa.api.password') ?? '');
        $this->mockMode = (bool) config('ceisa.api.mock_mode', false);
        $this->tokenTtl = (int) config('ceisa.api.token_cache_ttl', 240);
    }

    /**
     * Dapatkan access token yang valid (dari Cache, Refresh, atau Login ulang)
     */
    public function getAccessToken(): string
    {
        $username = (string) (config('ceisa.api.username') ?? $this->username);
        $cacheKey = 'ceisa_access_token_' . md5($username);

        $cachedToken = Cache::get($cacheKey);
        if ($cachedToken) {
            return $cachedToken;
        }

        // Coba refresh token terlebih dahulu jika ada refresh token di cache
        $refreshTokenKey = 'ceisa_refresh_token_' . md5($username);
        $refreshToken = Cache::get($refreshTokenKey);
        if ($refreshToken && !$this->isMockMode()) {
            $refreshed = $this->refreshToken($refreshToken);
            if ($refreshed) {
                return $refreshed;
            }
        }

        return $this->requestNewToken();
    }

    public function isMockMode(): bool
    {
        return (bool) config('ceisa.api.mock_mode', $this->mockMode);
    }

    /**
     * Request token baru via Login (/user/login) ke server otorisasi CEISA 4.0 DJBC
     */
    public function requestNewToken(): string
    {
        $username = (string) (config('ceisa.api.username') ?? $this->username);
        $password = (string) (config('ceisa.api.password') ?? $this->password);

        if ($this->isMockMode()) {
            $mockToken = 'eyJhbGciOiJIUzI1NiIsInR5cCI6IkpXVCJ9.mock_ceisa_token_for_' . $username . '_' . time();
            $cacheKey = 'ceisa_access_token_' . md5($username);
            Cache::put($cacheKey, $mockToken, $this->tokenTtl);
            return $mockToken;
        }

        if (trim($username) === '' || trim($password) === '') {
            throw new \RuntimeException('Kredensial CEISA 4.0 (username/password) belum dikonfigurasi untuk mode live.');
        }

        try {
            $authHeaders = [
                'Content-Type' => 'application/json',
            ];
            if ($apiKey = config('ceisa.api.api_key')) {
                $authHeaders['beacukai-api-key'] = $apiKey;
            }
            if ($appId = config('ceisa.api.application_id')) {
                $authHeaders['Application-ID'] = $appId;
            }

            $loginPayload = [
                'username' => $username,
                'password' => $password,
            ];
            if ($appId = config('ceisa.api.application_id')) {
                $loginPayload['application_id'] = $appId;
            }

            $authUrl = (string) (config('ceisa.api.auth_url') ?: $this->authUrl);
            if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($authUrl)) {
                throw new \RuntimeException('Auth URL CEISA ditolak oleh proteksi SSRF.');
            }

            $response = Http::withHeaders($authHeaders)
                ->timeout(config('ceisa.api.timeout', 30))
                ->post($authUrl, $loginPayload);

            if ($response->successful()) {
                $data = $response->json();
                $token = $data['item']['access_token'] ?? $data['access_token'] ?? null;
                $refreshToken = $data['item']['refresh_token'] ?? $data['refresh_token'] ?? null;

                if ($token) {
                    $cacheKey = 'ceisa_access_token_' . md5($username);
                    Cache::put($cacheKey, $token, $this->tokenTtl);

                    if ($refreshToken) {
                        $refreshTokenKey = 'ceisa_refresh_token_' . md5($username);
                        Cache::put($refreshTokenKey, $refreshToken, 86400); // 24 jam
                    }

                    return $token;
                }
            }

            Log::error('CEISA Auth Failed: HTTP ' . $response->status());
            throw new \Exception('Gagal mendapatkan token autentikasi dari CEISA 4.0 (HTTP ' . $response->status() . ').');
        } catch (\Throwable $e) {
            Log::error('CEISA Auth Exception: ' . $e->getMessage());
            throw $e;
        }
    }

    /**
     * Perbarui Access Token via /user/update-token menggunakan refresh token
     */
    public function refreshToken(string $refreshToken): ?string
    {
        $username = (string) (config('ceisa.api.username') ?? $this->username);

        try {
            $headers = ['Content-Type' => 'application/json'];
            if ($apiKey = config('ceisa.api.api_key')) {
                $headers['beacukai-api-key'] = $apiKey;
            }
            if ($appId = config('ceisa.api.application_id')) {
                $headers['Application-ID'] = $appId;
            }

            $refreshUrl = (string) (config('ceisa.api.refresh_token_url') ?: $this->refreshTokenUrl);
            if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($refreshUrl)) {
                throw new \RuntimeException('Refresh Token URL CEISA ditolak oleh proteksi SSRF.');
            }

            $response = Http::withHeaders($headers)
                ->timeout(config('ceisa.api.timeout', 30))
                ->post($refreshUrl, [
                    'refresh_token' => $refreshToken,
                    'username' => $username,
                ]);

            if ($response->successful()) {
                $data = $response->json();
                $newToken = $data['item']['access_token'] ?? $data['access_token'] ?? null;
                $newRefreshToken = $data['item']['refresh_token'] ?? $data['refresh_token'] ?? $refreshToken;

                if ($newToken) {
                    $cacheKey = 'ceisa_access_token_' . md5($username);
                    Cache::put($cacheKey, $newToken, $this->tokenTtl);

                    $refreshTokenKey = 'ceisa_refresh_token_' . md5($username);
                    Cache::put($refreshTokenKey, $newRefreshToken, 86400);

                    return $newToken;
                }
            }
        } catch (\Throwable $e) {
            Log::warning('CEISA Refresh Token Failed, falling back to login: ' . $e->getMessage());
        }

        return null;
    }

    /**
     * Hapus token dari cache untuk force-login
     */
    public function clearToken(): void
    {
        $username = (string) (config('ceisa.api.username') ?? $this->username);
        $cacheKey = 'ceisa_access_token_' . md5($username);
        $refreshTokenKey = 'ceisa_refresh_token_' . md5($username);
        Cache::forget($cacheKey);
        Cache::forget($refreshTokenKey);
    }
}

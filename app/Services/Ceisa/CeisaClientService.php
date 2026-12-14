<?php

namespace App\Services\Ceisa;

use App\Models\CeisaApiLog;
use App\Models\SystemSetting;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class CeisaClientService
{
    protected CeisaAuthService $authService;
    protected string $baseUrl;
    protected string $apiKey;
    protected ?string $applicationId;
    protected bool $mockMode;

    public function __construct(CeisaAuthService $authService)
    {
        $this->authService = $authService;
        $this->baseUrl = rtrim((string) (config('ceisa.api.base_url') ?: 'https://apis-gw.beacukai.go.id/v2/openapi'), '/');
        $this->apiKey = (string) (config('ceisa.api.api_key') ?? '');
        $this->applicationId = config('ceisa.api.application_id');
        $this->mockMode = (bool) config('ceisa.api.mock_mode', false);
    }

    /**
     * Cek apakah gateway CEISA sedang berjalan dalam mode mock/sandbox lokal.
     */
    public function isMockMode(): bool
    {
        return $this->authService->isMockMode();
    }

    /**
     * Helper GET request ke CEISA 4.0
     */
    public function get(string $endpoint, array $query = [], ?string $nomorAju = null): array
    {
        if (!empty($query)) {
            $separator = str_contains($endpoint, '?') ? '&' : '?';
            $endpoint .= $separator . http_build_query($query);
        }

        return $this->send('GET', $endpoint, [], $nomorAju);
    }

    /**
     * Helper POST request ke CEISA 4.0
     */
    public function post(string $endpoint, array $payload = [], ?string $nomorAju = null): array
    {
        return $this->send('POST', $endpoint, $payload, $nomorAju);
    }

    /**
     * Unduh file biner/PDF resmi dari CEISA 4.0 (mis. /download-respon?path=... atau /respon/billing/{nomorAju})
     * dengan auto-refresh JWT sekali bila menerima HTTP 401.
     */
    public function downloadBinary(string $endpoint, array $query = [], ?string $nomorAju = null): array
    {
        $baseUrl = rtrim((string) (config('ceisa.api.base_url') ?: $this->baseUrl), '/');
        $url = $baseUrl . '/' . ltrim($endpoint, '/');
        if (!empty($query)) {
            $url .= (str_contains($url, '?') ? '&' : '?') . http_build_query($query);
        }

        $correlationId = (string) Str::uuid();
        $startTime = microtime(true);

        if ($this->authService->isMockMode()) {
            return [
                'success' => false,
                'status_code' => 0,
                'message' => 'Mode simulasi CEISA aktif.',
                'content' => null,
                'content_type' => null,
            ];
        }

        $apiKey = (string) (config('ceisa.api.api_key') ?? $this->apiKey);
        $username = (string) (config('ceisa.api.username') ?? '');
        $password = (string) (config('ceisa.api.password') ?? '');
        if (trim($apiKey) === '' || trim($username) === '' || trim($password) === '') {
            return [
                'success' => false,
                'status_code' => 503,
                'message' => 'Kredensial CEISA 4.0 belum lengkap untuk mengunduh file respon.',
                'content' => null,
                'content_type' => null,
            ];
        }

        if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
            return [
                'success' => false,
                'status_code' => 422,
                'message' => 'URL unduhan CEISA ditolak oleh proteksi SSRF.',
                'content' => null,
                'content_type' => null,
            ];
        }

        $baseHeaders = [
            'Accept' => 'application/pdf, application/json, application/octet-stream, */*',
            'beacukai-api-key' => $apiKey,
            'X-Correlation-ID' => $correlationId,
        ];
        $appId = config('ceisa.api.application_id', $this->applicationId);
        if (!empty($appId)) {
            $baseHeaders['Application-ID'] = $appId;
        }

        try {
            $token = $this->authService->getAccessToken();
            $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $token]);
            $response = Http::withHeaders($headers)->timeout((int) config('ceisa.api.timeout', 30))->get($url);

            if ($response->status() === 401) {
                $this->authService->clearToken();
                $freshToken = $this->authService->getAccessToken();
                $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $freshToken]);
                $response = Http::withHeaders($headers)->timeout((int) config('ceisa.api.timeout', 30))->get($url);
            }

            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $statusCode = $response->status();
            $contentType = strtolower((string) $response->header('Content-Type', ''));
            $rawBody = $response->body();

            $binary = null;
            $jsonData = null;

            if ($response->successful() && $rawBody !== '') {
                if (str_starts_with($rawBody, '%PDF-') || str_contains($contentType, 'pdf') || str_contains($contentType, 'octet-stream')) {
                    $binary = $rawBody;
                } else {
                    $decoded = json_decode($rawBody, true);
                    if (is_array($decoded)) {
                        $jsonData = $decoded;
                        $b64 = $decoded['data']['file']
                            ?? $decoded['data']['pdf']
                            ?? $decoded['item']['file']
                            ?? $decoded['file']
                            ?? $decoded['pdf']
                            ?? null;
                        if (is_string($b64) && $b64 !== '') {
                            $cleanB64 = preg_replace('/^data:application\/pdf;base64,/i', '', trim($b64));
                            $decodedBytes = base64_decode((string) $cleanB64, true);
                            if (is_string($decodedBytes) && $decodedBytes !== '') {
                                $binary = $decodedBytes;
                                $contentType = 'application/pdf';
                            }
                        }
                    }
                }
            }

            $isSuccess = $response->successful() && ($binary !== null || is_array($jsonData));
            $this->logRequest(
                $nomorAju,
                $endpoint,
                'GET',
                $statusCode,
                $headers,
                $query,
                ['content_type' => $contentType, 'bytes' => strlen($binary ?? $rawBody)],
                $duration,
                $isSuccess,
                $correlationId
            );

            return [
                'success' => $isSuccess,
                'status_code' => $statusCode,
                'message' => $isSuccess ? 'OK' : "Gagal mengunduh respon CEISA (HTTP {$statusCode}).",
                'content' => $binary,
                'data' => $jsonData,
                'content_type' => $contentType ?: 'application/pdf',
            ];
        } catch (\Throwable $e) {
            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $this->logRequest($nomorAju, $endpoint, 'GET', 0, $baseHeaders, $query, ['error' => $e->getMessage()], $duration, false, $correlationId);

            return [
                'success' => false,
                'status_code' => 0,
                'message' => 'Gagal mengunduh file respon CEISA: ' . $e->getMessage(),
                'content' => null,
                'content_type' => null,
            ];
        }
    }

    /**
     * Kirim request ke CEISA 4.0 DJBC
     */
    public function send(string $method, string $endpoint, array $payload = [], ?string $nomorAju = null, ?string $correlationId = null): array
    {
        $httpMethod = strtoupper($method);
        $baseUrl = rtrim((string) (config('ceisa.api.base_url') ?: $this->baseUrl), '/');
        $url = $baseUrl . '/' . ltrim($endpoint, '/');
        $correlationId = $correlationId ?: (string) Str::uuid();
        $startTime = microtime(true);

        // Proteksi Mode Tarik Data Saja (Read-Only): blokir pengiriman / submit dokumen ke CEISA
        if ($httpMethod !== 'GET' && (bool) config('ceisa.api.read_only', true)) {
            $blockedResponse = [
                'status_code' => 403,
                'success' => false,
                'correlation_id' => $correlationId,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: pengiriman data ke CEISA diblokir.',
                'data' => [
                    'status' => 'blocked',
                    'message' => 'Mode Tarik Data Saja (Read-Only) aktif: pengiriman data ke CEISA diblokir.',
                ],
            ];

            $this->logRequest($nomorAju, $endpoint, $httpMethod, 403, ['Content-Type' => 'application/json', 'X-Correlation-ID' => $correlationId], $payload, $blockedResponse, 0, false, $correlationId);
            return $blockedResponse;
        }

        $apiKey = (string) (config('ceisa.api.api_key') ?? $this->apiKey);
        $baseHeaders = [
            'Content-Type' => 'application/json',
            'beacukai-api-key' => $apiKey,
            'X-Correlation-ID' => $correlationId,
        ];

        $appId = config('ceisa.api.application_id', $this->applicationId);
        if (!empty($appId)) {
            $baseHeaders['Application-ID'] = $appId;
        }

        // MODE MOCK / SIMULASI UNTUK PENGEMBANGAN LOKAL
        if ($this->authService->isMockMode()) {
            $token = $this->authService->getAccessToken();
            $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $token]);
            $mockResponse = $this->generateMockResponse($endpoint, $payload, $nomorAju);
            $mockResponse['correlation_id'] = $correlationId;
            $duration = (int) ((microtime(true) - $startTime) * 1000);

            $this->logRequest($nomorAju, $endpoint, $method, 200, $headers, $payload, $mockResponse, $duration, true, $correlationId);
            return $mockResponse;
        }

        $headers = $baseHeaders;
        $username = (string) (config('ceisa.api.username') ?? '');
        $password = (string) (config('ceisa.api.password') ?? '');
        if (trim($apiKey) === '' || trim($username) === '' || trim($password) === '') {
            $errorData = [
                'error' => 'Konfigurasi kredensial CEISA 4.0 (API Key / Username / Password) belum lengkap untuk mode live.',
                'config_error' => true,
            ];
            $this->logRequest($nomorAju, $endpoint, $method, 503, $headers, $payload, $errorData, 0, false, $correlationId);

            return [
                'status_code' => 503,
                'success' => false,
                'config_error' => true,
                'correlation_id' => $correlationId,
                'message' => $errorData['error'],
                'data' => $errorData,
            ];
        }

        try {
            $token = $this->authService->getAccessToken();
            $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $token]);

            if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
                throw new \RuntimeException('URL CEISA ditolak oleh proteksi SSRF.');
            }

            $sendHttp = function (array $reqHeaders) use ($httpMethod, $url, $payload) {
                $request = Http::withHeaders($reqHeaders)
                    ->timeout((int) config('ceisa.api.timeout', 30));

                return match ($httpMethod) {
                    'POST' => $request->post($url, $payload),
                    'PUT' => $request->put($url, $payload),
                    'DELETE' => $request->delete($url, $payload),
                    default => empty($payload) ? $request->get($url) : $request->get($url, $payload),
                };
            };

            $response = $sendHttp($headers);

            // Auto-refresh token sekali jika JWT kedaluwarsa (HTTP 401)
            if ($response->status() === 401) {
                $this->authService->clearToken();
                $freshToken = $this->authService->getAccessToken();
                $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $freshToken]);
                $response = $sendHttp($headers);
            }

            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $statusCode = $response->status();
            $responseData = $response->json() ?? ['raw' => $response->body()];
            $isSuccess = $response->successful();

            // Validasi status bisnis CEISA meskipun HTTP 200 OK
            if ($isSuccess && is_array($responseData)) {
                $bizStatus = strtoupper((string) ($responseData['status'] ?? $responseData['kodeStatus'] ?? ''));
                if (
                    ($responseData['success'] ?? null) === false
                    || in_array($bizStatus, ['ERROR', 'FAILED', 'FAIL', 'REJECT', 'REJECTED', 'INVALID'], true)
                    || (!empty($responseData['error']) && !in_array($bizStatus, ['OK', 'SUCCESS', 'BERHASIL', 'SUBMITTED', 'TERKIRIM'], true))
                ) {
                    $isSuccess = false;
                }
            }

            $this->logRequest($nomorAju, $endpoint, $method, $statusCode, $headers, $payload, $responseData, $duration, $isSuccess, $correlationId);

            return [
                'status_code' => $statusCode,
                'success' => $isSuccess,
                'correlation_id' => $correlationId,
                'message' => $isSuccess
                    ? ($responseData['message'] ?? 'OK')
                    : ($responseData['message'] ?? ($responseData['error'] ?? "Gateway CEISA mengembalikan HTTP {$statusCode}.")),
                'data' => $responseData,
            ];
        } catch (\Illuminate\Http\Client\ConnectionException $e) {
            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $isTimeout = str_contains(strtolower($e->getMessage()), 'timed out') || str_contains(strtolower($e->getMessage()), 'timeout');
            $errorData = [
                'error' => $e->getMessage(),
                'error_type' => $isTimeout ? 'timeout' : 'connection',
            ];

            $this->logRequest($nomorAju, $endpoint, $method, 0, $headers, $payload, $errorData, $duration, false, $correlationId);

            return [
                'status_code' => 0,
                'success' => false,
                'correlation_id' => $correlationId,
                'error_type' => $errorData['error_type'],
                'message' => $isTimeout
                    ? 'Koneksi ke gateway CEISA 4.0 timeout melebihi batas waktu.'
                    : 'Tidak dapat terhubung ke gateway CEISA 4.0: ' . $e->getMessage(),
                'data' => $errorData,
            ];
        } catch (\Throwable $e) {
            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $errorData = ['error' => $e->getMessage(), 'error_type' => 'exception'];

            $this->logRequest($nomorAju, $endpoint, $method, 500, $headers, $payload, $errorData, $duration, false, $correlationId);

            return [
                'status_code' => 500,
                'success' => false,
                'correlation_id' => $correlationId,
                'error_type' => 'exception',
                'message' => 'Kesalahan internal pengiriman CEISA 4.0: ' . $e->getMessage(),
                'data' => $errorData,
            ];
        }
    }

    /**
     * Unggah lampiran biner Dokumen Pelengkap / Gambar Barang (multipart/form-data) sesuai OpenAPI DJBC
     * (/file/dokumen, /file/barang, /file/upload-dokap-npd).
     */
    public function sendMultipart(string $endpoint, string $filePath, array $paramJson, ?string $nomorAju = null, ?string $correlationId = null): array
    {
        $baseUrl = rtrim((string) (config('ceisa.api.base_url') ?: $this->baseUrl), '/');
        $url = $baseUrl . '/' . ltrim($endpoint, '/');
        $correlationId = $correlationId ?: (string) Str::uuid();
        $startTime = microtime(true);

        if ((bool) config('ceisa.api.read_only', true)) {
            $blockedResponse = [
                'status_code' => 403,
                'success' => false,
                'correlation_id' => $correlationId,
                'message' => 'Mode Tarik Data Saja (Read-Only) aktif: upload file ke CEISA diblokir.',
                'data' => ['status' => 'blocked'],
            ];
            $this->logRequest($nomorAju, $endpoint, 'POST', 403, ['X-Correlation-ID' => $correlationId], $paramJson, $blockedResponse, 0, false, $correlationId);
            return $blockedResponse;
        }

        if (!is_file($filePath)) {
            return [
                'status_code' => 422,
                'success' => false,
                'correlation_id' => $correlationId,
                'message' => 'Berkas lampiran tidak ditemukan di penyimpanan.',
                'data' => ['error' => 'File not found'],
            ];
        }

        $apiKey = (string) (config('ceisa.api.api_key') ?? $this->apiKey);
        $baseHeaders = [
            'beacukai-api-key' => $apiKey,
            'X-Correlation-ID' => $correlationId,
        ];
        if ($appId = config('ceisa.api.application_id', $this->applicationId)) {
            $baseHeaders['Application-ID'] = $appId;
        }

        if ($this->authService->isMockMode()) {
            $token = $this->authService->getAccessToken();
            $mockRes = [
                'status_code' => 200,
                'success' => true,
                'correlation_id' => $correlationId,
                'message' => 'Mock Upload Dokap Berhasil',
                'data' => [
                    'status' => 'OK',
                    'message' => 'Lampiran dokumen pelengkap berhasil diunggah ke CEISA 4.0 (Simulasi).',
                    'param' => $paramJson,
                    'fileName' => basename($filePath),
                ],
            ];
            $this->logRequest($nomorAju, $endpoint, 'POST', 200, array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $token]), $paramJson, $mockRes, 15, true, $correlationId);
            return $mockRes;
        }

        $username = (string) (config('ceisa.api.username') ?? '');
        $password = (string) (config('ceisa.api.password') ?? '');
        if (trim($apiKey) === '' || trim($username) === '' || trim($password) === '') {
            $errorData = ['error' => 'Kredensial CEISA 4.0 belum lengkap untuk upload dokap live.', 'config_error' => true];
            $this->logRequest($nomorAju, $endpoint, 'POST', 503, $baseHeaders, $paramJson, $errorData, 0, false, $correlationId);
            return [
                'status_code' => 503,
                'success' => false,
                'config_error' => true,
                'correlation_id' => $correlationId,
                'message' => $errorData['error'],
                'data' => $errorData,
            ];
        }

        $headers = $baseHeaders;
        try {
            $token = $this->authService->getAccessToken();
            $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $token]);
            $paramString = json_encode($paramJson, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);

            if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
                throw new \RuntimeException('URL upload CEISA ditolak oleh proteksi SSRF.');
            }

            $uploadCall = static function (array $reqHeaders) use ($url, $filePath, $paramString) {
                $stream = fopen($filePath, 'r');
                try {
                    return Http::withHeaders($reqHeaders)
                        ->timeout((int) config('ceisa.api.timeout', 30))
                        ->attach('file', $stream, basename($filePath))
                        ->post($url, ['param' => $paramString]);
                } finally {
                    if (is_resource($stream)) {
                        @fclose($stream);
                    }
                }
            };

            $response = $uploadCall($headers);
            if ($response->status() === 401) {
                $this->authService->clearToken();
                $freshToken = $this->authService->getAccessToken();
                $headers = array_merge($baseHeaders, ['Authorization' => 'Bearer ' . $freshToken]);
                $response = $uploadCall($headers);
            }

            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $statusCode = $response->status();
            $responseData = $response->json() ?? ['raw' => $response->body()];
            $isSuccess = $response->successful();

            // Validasi status bisnis CEISA meskipun HTTP 200 OK
            if ($isSuccess && is_array($responseData)) {
                $bizStatus = strtoupper((string) ($responseData['status'] ?? $responseData['kodeStatus'] ?? ''));
                if (
                    ($responseData['success'] ?? null) === false
                    || in_array($bizStatus, ['ERROR', 'FAILED', 'FAIL', 'REJECT', 'REJECTED', 'INVALID'], true)
                    || (!empty($responseData['error']) && !in_array($bizStatus, ['OK', 'SUCCESS', 'BERHASIL', 'SUBMITTED', 'TERKIRIM'], true))
                ) {
                    $isSuccess = false;
                }
            }

            $this->logRequest($nomorAju, $endpoint, 'POST', $statusCode, $headers, $paramJson, $responseData, $duration, $isSuccess, $correlationId);

            return [
                'status_code' => $statusCode,
                'success' => $isSuccess,
                'correlation_id' => $correlationId,
                'message' => $isSuccess ? ($responseData['message'] ?? 'OK') : ($responseData['message'] ?? "Upload Dokap gagal (HTTP {$statusCode})."),
                'data' => $responseData,
            ];
        } catch (\Throwable $e) {
            $duration = (int) ((microtime(true) - $startTime) * 1000);
            $errorData = ['error' => $e->getMessage()];
            $this->logRequest($nomorAju, $endpoint, 'POST', 0, $headers, $paramJson, $errorData, $duration, false, $correlationId);

            return [
                'status_code' => 0,
                'success' => false,
                'correlation_id' => $correlationId,
                'message' => 'Gagal unggah dokumen pelengkap ke CEISA 4.0: ' . $e->getMessage(),
                'data' => $errorData,
            ];
        }
    }

    /**
     * Catat log audit integrasi API (dengan redaksi header sensitif sebelum disimpan)
     */
    protected function logRequest(
        ?string $nomorAju,
        string $endpoint,
        string $method,
        int $statusCode,
        array $headers,
        array $payload,
        array $response,
        int $duration,
        bool $isSuccess,
        ?string $correlationId = null
    ): void {
        try {
            $sanitizedHeaders = [];
            foreach ($headers as $k => $v) {
                $lk = strtolower((string) $k);
                if (in_array($lk, ['authorization', 'beacukai-api-key', 'x-api-key', 'x-ceisa-webhook-secret'], true)) {
                    $sanitizedHeaders[$k] = '[REDACTED]';
                } else {
                    $sanitizedHeaders[$k] = $v;
                }
            }

            CeisaApiLog::create([
                'nomor_aju' => $nomorAju,
                'correlation_id' => $correlationId,
                'actor_id' => auth()->id(),
                'endpoint' => $endpoint,
                'method' => strtoupper($method),
                'status_code' => $statusCode,
                'request_header' => $sanitizedHeaders,
                'request_body' => $payload,
                'response_body' => $response,
                'duration_ms' => $duration,
                'is_success' => $isSuccess,
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat log CEISA: ' . $e->getMessage());
        }
    }

    /**
     * Simulator respon cerdas CEISA 4.0 sesuai standar Gateway v2 DJBC
     */
    protected function generateMockResponse(string $endpoint, array $payload, ?string $nomorAju): array
    {
        $nomorAju = $nomorAju ?? ($payload['nomorAju'] ?? ($payload['header']['nomorAju'] ?? '040300' . date('Ymd') . '000001'));
        $docTypeFromPayload = (string) ($payload['kodeDokumen'] ?? ($payload['header']['kodeDokumen'] ?? ''));
        if ($docTypeFromPayload !== '') {
            $isBC20 = ($docTypeFromPayload !== '30');
        } else {
            $cleanAjuDigits = preg_replace('/\D/', '', (string) $nomorAju);
            if (strlen($cleanAjuDigits) >= 6 && substr($cleanAjuDigits, 4, 2) === '30') {
                $isBC20 = false;
            } else {
                $existingDoc = \App\Models\CeisaDocument::where('nomor_aju', $nomorAju)
                    ->orWhereRaw("REPLACE(nomor_aju, '-', '') = ?", [$cleanAjuDigits])
                    ->first();
                $isBC20 = $existingDoc ? ((string) $existingDoc->jenis_dokumen !== '30') : true;
            }
        }

        // 1. Endpoint Validasi Skema Pre-Check (POST /document/check)
        if (str_contains($endpoint, 'check')) {
            if (!empty($payload)) {
                $isDoc20 = ($payload['kodeDokumen'] ?? ($payload['header']['kodeDokumen'] ?? '')) === '20';
                $isDoc30 = ($payload['kodeDokumen'] ?? ($payload['header']['kodeDokumen'] ?? '')) === '30';

                if ($isDoc20) {
                    if (empty($payload['nomorBc11']) || empty($payload['posBc11'])) {
                        return [
                            'status_code' => 400,
                            'success' => false,
                            'data' => [
                                'status' => 'error',
                                'message' => 'Schema Validation Failed: nomorBc11 dan posBc11 wajib diisi untuk BC 2.0 (PIB)',
                            ],
                        ];
                    }
                }

                if ($isDoc30) {
                    if (empty($payload['kesiapanBarang']) || empty($payload['bankDevisa'])) {
                        return [
                            'status_code' => 400,
                            'success' => false,
                            'data' => [
                                'status' => 'error',
                                'message' => 'Schema Validation Failed: kesiapanBarang dan bankDevisa wajib diisi untuk BC 3.0 (PEB)',
                            ],
                        ];
                    }
                }
            }

            return [
                'status_code' => 200,
                'success' => true,
                'data' => [
                    'status' => 'success',
                    'message' => 'JSON Schema Valid dan sesuai spesifikasi CEISA 4.0 DJBC',
                ],
            ];
        }

        $respTemplate = SystemSetting::get('ceisa_mock_response_template', []);
        $kodeStatusDef = $respTemplate['kode_status_default'] ?? '200';
        $ketStatusDef = $respTemplate['keterangan_status'] ?? 'Dokumen terdaftar dan telah masuk dalam sistem penjaluran DJBC';
        $headerPrefix = $respTemplate['id_header_prefix'] ?? 'fbb63046';

        // 2. Endpoint Kirim Dokumen Resmi (POST /document)
        if (str_contains($endpoint, 'document') || (str_contains($endpoint, 'dokumen') && !str_contains($endpoint, 'status') && !str_contains($endpoint, 'respon'))) {
            return [
                'status_code' => 200,
                'success' => true,
                'data' => [
                    'status' => 'OK',
                    'message' => 'Sukses, Data Berhasil Ditambahkan',
                    'idHeader' => $headerPrefix . '-' . substr(md5($nomorAju), 0, 4) . '-4649-98ae-bfcb0aa82f09',
                    'nomorAju' => $nomorAju,
                    'waktuTerima' => now()->toIso8601String(),
                ],
            ];
        }

        // 3. Endpoint Status & Respon Dokumen Terpadu (GET /status/{nomorAju} atau legacy status-dokumen/respon-dokumen)
        if (str_contains($endpoint, 'status') || str_contains($endpoint, 'respon')) {
            $noDaftar = '0' . random_int(10000, 99999);
            $tglDaftar = now()->format('Y-m-d');
            $noRespon = ($isBC20 ? 'SPPB-' : 'NPE-') . '040300-' . date('Y') . '-' . random_int(10000, 99999);

            return [
                'status_code' => 200,
                'success' => true,
                'data' => [
                    // Struktur Resmi DJBC Gateway v2
                    'dataStatus' => [
                        [
                            'nomorAju' => $nomorAju,
                            'kodeStatus' => $kodeStatusDef,
                            'nomorDaftar' => $noDaftar,
                            'tanggalDaftar' => $tglDaftar,
                            'waktuStatus' => now()->toIso8601String(),
                            'keterangan' => $ketStatusDef,
                        ],
                    ],
                    'dataRespon' => [
                        [
                            'nomorAju' => $nomorAju,
                            'kodeRespon' => $isBC20 ? 'SPPB' : 'NPE',
                            'nomorDaftar' => $noDaftar,
                            'tanggalDaftar' => $tglDaftar,
                            'nomorRespon' => $noRespon,
                            'tanggalRespon' => now()->format('Y-m-d'),
                            'waktuRespon' => now()->format('H:i:s'),
                            'waktuStatus' => now()->toIso8601String(),
                            'keterangan' => $isBC20 
                                ? 'Persetujuan Pengeluaran Barang (SPPB) Diterbitkan (Jalur Hijau)' 
                                : 'Nota Pelayanan Ekspor (NPE) Diterbitkan. Barang diizinkan dimuat.',
                            'pesan' => [
                                'Dokumen pabean disetujui.',
                                'Pemeriksaan fisik dinyatakan tidak diperlukan (Jalur Hijau).'
                            ],
                            'Pdf' => null,
                        ],
                    ],
                    // Field Kompatibilitas untuk Layanan Existing
                    'nomorAju' => $nomorAju,
                    'nomorDaftar' => $noDaftar,
                    'tanggalDaftar' => $tglDaftar,
                    'kodeDokumen' => $isBC20 ? '20' : '30',
                    'jalur' => 'HIJAU',
                    'status' => $isBC20 ? 'SPPB' : 'NPE',
                    'keterangan' => $isBC20 
                        ? 'Persetujuan Pengeluaran Barang (SPPB) Diterbitkan (Jalur Hijau)' 
                        : 'Nota Pelayanan Ekspor (NPE) Diterbitkan (Jalur Hijau)',
                    'billing' => [
                        'kodeBilling' => '82026' . random_int(1000000000, 9999999999),
                        'totalNominal' => $isBC20 ? 53493750 : 2500000,
                        'tglKadaluarsa' => now()->addDays(3)->format('Y-m-d H:i:s'),
                        'akunPenerimaan' => $isBC20 
                            ? '411123 (PPN Impor) & 411124 (PPh 22 Impor)' 
                            : '411125 (Bea Keluar Ekspor)',
                    ],
                    'sppb' => $isBC20 ? [
                        'nomorSppb' => $noRespon,
                        'tanggalSppb' => now()->format('Y-m-d H:i:s'),
                        'namaPejabat' => 'SISTEM ELEKTRONIK OTOMATIS DJBC',
                    ] : null,
                    'npe' => !$isBC20 ? [
                        'nomorNpe' => $noRespon,
                        'tanggalNpe' => now()->format('Y-m-d H:i:s'),
                        'namaPejabat' => 'SISTEM ELEKTRONIK OTOMATIS DJBC',
                    ] : null,
                ],
            ];
        }

        // 4. Endpoint Kurs Real-Time (GET /kurs/{kodeValuta})
        if (str_contains($endpoint, 'kurs')) {
            $parts = explode('/', trim($endpoint, '/'));
            $curr = strtoupper(end($parts));
            $rates = [
                'USD' => 15850.00,
                'EUR' => 17200.00,
                'CNY' => 2200.00,
                'JPY' => 105.00,
                'SGD' => 12100.00,
                'AUD' => 10400.00,
                'MYR' => 3600.00,
                'GBP' => 20200.00,
            ];
            $valuta = isset($rates[$curr]) ? $curr : 'USD';
            $rate = $rates[$valuta] ?? 15850.00;

            return [
                'status_code' => 200,
                'success' => true,
                'data' => [
                    'kodeValuta' => $valuta,
                    'nilaiKurs' => $rate,
                    'nomorKmk' => 'KMK-NDPBM/' . now()->format('Y-W'),
                    'tanggalMulai' => now()->startOfWeek()->format('Y-m-d'),
                    'tanggalSelesai' => now()->endOfWeek()->format('Y-m-d'),
                ],
            ];
        }

        // 5. Endpoint Tarif HS (GET /tarif-hs)
        if (str_contains($endpoint, 'tarif-hs')) {
            return [
                'status_code' => 200,
                'success' => true,
                'data' => [
                    'posTarif' => '84713020',
                    'bm' => 0,
                    'ppn' => 11,
                    'pph' => 2.5,
                ],
            ];
        }

        return [
            'status_code' => 200,
            'success' => true,
            'data' => ['message' => 'OK', 'endpoint' => $endpoint],
        ];
    }
}

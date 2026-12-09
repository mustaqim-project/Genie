<?php

namespace App\Console\Commands;

use App\Models\SystemSetting;
use App\Models\WhatsappSetting;
use App\Services\Ai\OpenAiCustomsService;
use App\Services\Calendar\GoogleCalendarService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Schema;

class ExternalGatewaySmokeCommand extends Command
{
    protected $signature = 'ops:smoke-external {--live : Execute read-only live HTTP probes for configured gateways} {--json : Emit machine-readable JSON report}';

    protected $description = 'Verify production go-live configuration hygiene and external gateway credential readiness (CEISA, Meta WABA, AI LLM, Google Calendar)';

    public function handle(OpenAiCustomsService $aiService, GoogleCalendarService $calendarService): int
    {
        $hasSettings = Schema::hasTable('system_settings');
        $isLive = (bool) $this->option('live');

        // 1. Go-Live Environment Pre-Flight
        $preflight = [
            'app_env' => config('app.env'),
            'app_debug' => (bool) config('app.debug'),
            'cors_allowed_origins' => config('cors.allowed_origins', []),
            'mail_mailer' => config('mail.default'),
            'meta_enforce_client_phone' => (bool) config('services.meta.enforce_client_phone', app()->isProduction()),
            'csp_enforce' => (bool) config('security.csp_enforce', false),
        ];

        // 2. DJBC CEISA 4.0 OpenAPI
        $ceisaUser = (string) (config('ceisa.api.username') ?: ($hasSettings ? SystemSetting::get('ceisa_username', '') : ''));
        $ceisaPass = (string) (config('ceisa.api.password') ?: ($hasSettings ? SystemSetting::get('ceisa_password', '') : ''));
        $ceisaConfigured = trim($ceisaUser) !== '' && trim($ceisaPass) !== '';
        $ceisaResult = [
            'gateway' => 'DJBC CEISA 4.0 OpenAPI',
            'configured' => $ceisaConfigured,
            'status' => $ceisaConfigured ? 'READY_FOR_LIVE_SMOKE' : 'BLOCKED_MISSING_CREDENTIALS',
            'detail' => $ceisaConfigured ? 'Credentials configured (' . config('ceisa.api.env', 'sandbox') . ').' : 'No CEISA username/password configured.',
        ];
        if ($isLive && $ceisaConfigured) {
            try {
                $resp = Http::timeout(10)->post((string) config('ceisa.api.auth_url'), [
                    'username' => $ceisaUser,
                    'password' => $ceisaPass,
                ]);
                $ceisaResult['status'] = $resp->successful() ? 'LIVE_OK' : 'LIVE_HTTP_' . $resp->status();
                $ceisaResult['detail'] = "HTTP {$resp->status()} from auth_url.";
            } catch (\Throwable $e) {
                $ceisaResult['status'] = 'LIVE_ERROR';
                $ceisaResult['detail'] = $e->getMessage();
            }
        }

        // 3. Meta WhatsApp Business API (WABA)
        $waSetting = Schema::hasTable('whatsapp_settings') ? WhatsappSetting::first() : null;
        $metaSys = $hasSettings ? (SystemSetting::get('whatsapp_meta_config', []) ?: []) : [];
        $metaToken = config('services.meta.token') ?: ($waSetting?->access_token ?: ($metaSys['api_token'] ?? ''));
        $metaPhoneId = config('services.meta.phone_number_id') ?: ($waSetting?->phone_number_id ?: ($metaSys['phone_number_id'] ?? ''));
        $metaConfigured = trim((string) $metaToken) !== '' && trim((string) $metaPhoneId) !== '';
        $metaResult = [
            'gateway' => 'Meta WhatsApp Business API',
            'configured' => $metaConfigured,
            'status' => $metaConfigured ? 'READY_FOR_LIVE_SMOKE' : 'BLOCKED_MISSING_CREDENTIALS',
            'detail' => $metaConfigured ? "Phone Number ID {$metaPhoneId} configured." : 'Meta WABA access token or phone_number_id is missing.',
        ];
        if ($isLive && $metaConfigured) {
            try {
                $base = rtrim((string) config('services.meta.base_url', 'https://graph.facebook.com'), '/');
                $ver = ltrim((string) config('services.meta.graph_version', 'v19.0'), '/');
                $resp = Http::withToken((string) $metaToken)->timeout(10)->get("{$base}/{$ver}/{$metaPhoneId}?fields=id,display_phone_number");
                $metaResult['status'] = $resp->successful() ? 'LIVE_OK' : 'LIVE_HTTP_' . $resp->status();
                $metaResult['detail'] = "HTTP {$resp->status()} from Graph API.";
            } catch (\Throwable $e) {
                $metaResult['status'] = 'LIVE_ERROR';
                $metaResult['detail'] = $e->getMessage();
            }
        }

        // 4. OpenAI / Customs AI LLM Gateway
        $aiEndpoint = (string) ($hasSettings ? SystemSetting::get('ai_endpoint', '') : '');
        $aiKey = (string) ($hasSettings ? SystemSetting::get('ai_api_key', '') : '');
        $aiConfigured = trim($aiEndpoint) !== '' && trim($aiKey) !== '';
        $aiSafeEndpoint = $aiConfigured ? OpenAiCustomsService::isSafeExternalEndpoint($aiEndpoint) : null;
        $aiResult = [
            'gateway' => 'OpenAI / AI LLM Gateway',
            'configured' => $aiConfigured,
            'ssrf_safe' => $aiSafeEndpoint,
            'status' => $aiConfigured
                ? ($aiSafeEndpoint ? 'READY_FOR_LIVE_SMOKE' : 'BLOCKED_UNSAFE_ENDPOINT')
                : 'BLOCKED_MISSING_CREDENTIALS',
            'detail' => $aiConfigured
                ? ($aiSafeEndpoint ? "Safe external endpoint configured ({$aiEndpoint})." : "Endpoint rejected by SSRF guard ({$aiEndpoint}).")
                : 'AI endpoint or API key not configured.',
        ];
        if ($isLive && $aiConfigured && $aiSafeEndpoint) {
            $probe = $aiService->testConnectionDirect($aiEndpoint, $aiKey);
            $aiResult['status'] = !empty($probe['success']) ? 'LIVE_OK' : 'LIVE_ERROR';
            $aiResult['detail'] = (string) ($probe['message'] ?? $probe['error'] ?? 'Probe completed.');
        }

        // 5. Google Calendar OAuth
        $calConfigured = false;
        try {
            $calConfigured = $hasSettings && $calendarService->isConfigured();
        } catch (\Throwable) {
            $calConfigured = false;
        }
        $calResult = [
            'gateway' => 'Google Calendar OAuth',
            'configured' => $calConfigured,
            'status' => $calConfigured ? 'READY_FOR_LIVE_SMOKE' : 'BLOCKED_MISSING_CREDENTIALS',
            'detail' => $calConfigured ? 'OAuth client_id & client_secret configured.' : 'Google Calendar OAuth client credentials not configured.',
        ];

        $gateways = [$ceisaResult, $metaResult, $aiResult, $calResult];
        $payload = [
            'mode' => $isLive ? 'live' : 'dry-run',
            'checked_at' => now()->toIso8601String(),
            'preflight' => $preflight,
            'gateways' => $gateways,
        ];

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('GENIE ERP - External Gateway Smoke & Go-Live Readiness (' . $payload['mode'] . ')');
            $this->table(
                ['Gateway', 'Configured', 'Status', 'Detail'],
                array_map(fn ($g) => [$g['gateway'], $g['configured'] ? 'YES' : 'NO', $g['status'], $g['detail']], $gateways)
            );
        }

        if ($isLive) {
            $anyLiveFailed = collect($gateways)->contains(fn ($g) => $g['configured'] && !str_starts_with($g['status'], 'LIVE_OK') && $g['gateway'] !== 'Google Calendar OAuth');
            return $anyLiveFailed ? self::FAILURE : self::SUCCESS;
        }

        return self::SUCCESS;
    }
}

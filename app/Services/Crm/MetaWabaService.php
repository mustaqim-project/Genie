<?php

namespace App\Services\Crm;

use App\Models\CrmContact;
use App\Models\CrmConversation;
use App\Models\CrmMessage;
use App\Models\Shipment;
use App\Models\SystemSetting;
use App\Models\WhatsappSetting;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class MetaWabaService
{
    protected string $baseUrl = 'https://graph.facebook.com/v19.0';
    protected ?WhatsappSetting $setting = null;
    protected ?string $apiToken = null;

    public function __construct()
    {
        $metaConfig = $this->getMetaSettingsConfig();
        $this->setting = Schema::hasTable('whatsapp_settings') ? WhatsappSetting::first() : null;

        $token = config('services.meta.token')
            ?: ($this->setting?->access_token ?: ($metaConfig['api_token'] ?? null));
        $this->apiToken = is_string($token) && trim($token) !== '' ? trim($token) : null;

        $base = config('services.meta.base_url') ?: ($metaConfig['base_url'] ?? 'https://graph.facebook.com');
        $ver = config('services.meta.graph_version') ?: ($metaConfig['api_version'] ?? 'v19.0');
        $this->baseUrl = rtrim((string) $base, '/') . '/' . ltrim((string) $ver, '/');
    }

    protected function getMetaSettingsConfig(): array
    {
        if (!Schema::hasTable('system_settings')) {
            return [];
        }

        $value = SystemSetting::get('whatsapp_meta_config', []);
        return is_array($value) ? $value : [];
    }

    protected function refreshSetting(): ?WhatsappSetting
    {
        if (!$this->setting && Schema::hasTable('whatsapp_settings')) {
            $this->setting = WhatsappSetting::first();
        }

        return $this->setting;
    }

    protected function resolveApiToken(array $metaConfig): string
    {
        $setting = $this->refreshSetting();

        return trim((string) (
            config('services.meta.token')
            ?: ($this->apiToken ?: ($setting?->access_token ?: ($metaConfig['api_token'] ?? '')))
        ));
    }

    protected function resolvePhoneNumberId(array $metaConfig): string
    {
        $setting = $this->refreshSetting();

        return trim((string) (
            config('services.meta.phone_number_id')
            ?: ($setting?->phone_number_id ?: ($metaConfig['phone_number_id'] ?? ''))
        ));
    }

    /**
     * Kirim pesan teks bebas ke nomor WhatsApp tujuan via Meta Cloud API.
     */
    public function sendTextMessage(string $to, string $message): array
    {
        $phone = preg_replace('/[^0-9]/', '', $to);
        if (str_starts_with($phone, '08')) {
            $phone = '62' . substr($phone, 1);
        }

        $metaConfig = $this->getMetaSettingsConfig();
        $apiToken = $this->resolveApiToken($metaConfig);
        $phoneId = $this->resolvePhoneNumberId($metaConfig);

        if ($apiToken === '' || $phoneId === '') {
            Log::warning("Meta WABA sendTextMessage diblokir (fail-closed): kredensial atau phone_number_id kosong.");
            return [
                'success' => false,
                'error' => 'Kredensial Meta WABA (token atau phone_number_id) belum dikonfigurasi.',
            ];
        }

        if (!preg_match('/^[0-9]+$/', $phoneId)) {
            return [
                'success' => false,
                'error' => 'Phone Number ID Meta WABA tidak valid.',
            ];
        }

        $url = "{$this->baseUrl}/{$phoneId}/messages";
        if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
            return [
                'success' => false,
                'error' => 'Endpoint Meta WABA ditolak oleh proteksi SSRF.',
            ];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'text',
            'text' => [
                'preview_url' => true,
                'body' => $message,
            ],
        ];

        try {
            $response = Http::withToken($apiToken)
                ->timeout(10)
                ->post($url, $payload);

            if ($response->successful()) {
                Log::info('Meta WABA Text Message berhasil terkirim.', ['message_id' => $response->json('messages.0.id')]);
                return [
                    'success' => true,
                    'message_id' => $response->json('messages.0.id'),
                    'response' => $response->json(),
                ];
            }

            Log::warning("Meta WABA API Response Non-200 (+{$phone}): " . $response->body());
            return [
                'success' => false,
                'error' => $response->json('error.message') ?? $response->body(),
            ];
        } catch (\Throwable $e) {
            Log::error("Koneksi HTTP Meta Cloud API gagal ke +{$phone}: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Kirim pesan template resmi (Utility/Marketing) via Meta Cloud API.
     */
    public function sendTemplateMessage(string $to, string $templateName, array $parameters = []): array
    {
        $phone = preg_replace('/[^0-9]/', '', $to);
        if (str_starts_with($phone, '08')) {
            $phone = '62' . substr($phone, 1);
        }

        $metaConfig = $this->getMetaSettingsConfig();
        $apiToken = $this->resolveApiToken($metaConfig);
        $phoneId = $this->resolvePhoneNumberId($metaConfig);

        if ($apiToken === '' || $phoneId === '') {
            Log::warning("Meta WABA sendTemplateMessage diblokir (fail-closed): kredensial atau phone_number_id kosong.");
            return [
                'success' => false,
                'error' => 'Kredensial Meta WABA (token atau phone_number_id) belum dikonfigurasi.',
            ];
        }

        if (!preg_match('/^[0-9]+$/', $phoneId)) {
            return [
                'success' => false,
                'error' => 'Phone Number ID Meta WABA tidak valid.',
            ];
        }

        $url = "{$this->baseUrl}/{$phoneId}/messages";
        if (!\App\Services\Security\SsrfGuard::isSafeExternalEndpoint($url)) {
            return [
                'success' => false,
                'error' => 'Endpoint Meta WABA ditolak oleh proteksi SSRF.',
            ];
        }

        $bodyParams = [];
        foreach ($parameters as $param) {
            $bodyParams[] = ['type' => 'text', 'text' => (string) $param];
        }

        $payload = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => $phone,
            'type' => 'template',
            'template' => [
                'name' => $templateName,
                'language' => ['code' => 'id'],
                'components' => [
                    [
                        'type' => 'body',
                        'parameters' => $bodyParams,
                    ],
                ],
            ],
        ];

        try {
            $response = Http::withToken($apiToken)
                ->timeout(10)
                ->post($url, $payload);

            return [
                'success' => $response->successful(),
                'response' => $response->json(),
            ];
        } catch (\Throwable $e) {
            Log::error("Gagal mengirim template Meta WABA ke +{$phone}: " . $e->getMessage());
            return [
                'success' => false,
                'error' => $e->getMessage(),
            ];
        }
    }

    /**
     * Verifikasi Veritoken Webhook Meta Cloud API (GET Request, fail-closed).
     */
    public function verifyWebhook(Request $request)
    {
        $metaConfig = $this->getMetaSettingsConfig();
        $setting = $this->refreshSetting();

        $verifyToken = trim((string) (
            config('services.meta.verify_token')
            ?: ($setting?->webhook_verify_token ?: ($metaConfig['webhook_verify_token'] ?? ''))
        ));

        $mode = (string) $request->query('hub_mode', '');
        $token = (string) $request->query('hub_verify_token', '');
        $challenge = (string) $request->query('hub_challenge', '');

        if ($verifyToken !== '' && $mode === 'subscribe' && hash_equals($verifyToken, $token)) {
            return response($challenge, 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    /**
     * Tangani Pesan Masuk (Inbound Webhook) & Auto-Reply Bot Kargo.
     * Wajib verifikasi HMAC-SHA256 X-Hub-Signature-256 (fail-closed).
     */
    public function handleInboundWebhook(Request $request): array|JsonResponse
    {
        $metaConfig = $this->getMetaSettingsConfig();
        $setting = $this->refreshSetting();

        $appSecret = trim((string) (
            config('services.meta.app_secret')
            ?: ($setting?->app_secret ?: ($metaConfig['app_secret'] ?? ''))
        ));
        $signatureHeader = trim((string) $request->header('X-Hub-Signature-256', ''));

        if ($appSecret === '' || $signatureHeader === '') {
            Log::warning('Meta WABA inbound webhook ditolak: App Secret belum dikonfigurasi atau X-Hub-Signature-256 tidak ada.');
            return response()->json(['error' => 'Invalid or missing webhook signature'], 401);
        }

        $expectedSignature = 'sha256=' . hash_hmac('sha256', $request->getContent(), $appSecret);
        if (!hash_equals($expectedSignature, $signatureHeader)) {
            Log::warning('Meta WABA inbound webhook ditolak: X-Hub-Signature-256 tidak cocok.');
            return response()->json(['error' => 'Invalid or missing webhook signature'], 401);
        }

        $payload = $request->all();
        $entry = $payload['entry'][0]['changes'][0]['value'] ?? null;

        if (!$entry || empty($entry['messages'])) {
            return ['status' => 'no_messages'];
        }

        $messageData = $entry['messages'][0];
        $from = (string) ($messageData['from'] ?? '');
        $text = (string) ($messageData['text']['body'] ?? '');
        $maskedFrom = strlen($from) > 4 ? str_repeat('*', strlen($from) - 4) . substr($from, -4) : '****';

        Log::info("Inbound WhatsApp Message diterima dari {$maskedFrom} (panjang=" . strlen($text) . ').');

        // Cari atau buat kontak
        $contact = CrmContact::firstOrCreate(
            ['phone' => "+{$from}"],
            ['name' => $entry['contacts'][0]['profile']['name'] ?? "Pelanggan +{$from}"]
        );

        // Pastikan kanal WHATSAPP tersedia di crm_channels
        $channelId = $this->resolveWhatsAppChannelId($metaConfig);

        $conversation = CrmConversation::firstOrCreate(
            [
                'contact_id' => $contact->id,
                'channel_id' => $channelId,
            ],
            [
                'status' => 'OPEN',
                'last_message_at' => now(),
            ]
        );

        // Rekam pesan masuk sesuai skema crm_messages
        CrmMessage::create([
            'conversation_id' => $conversation->id,
            'direction' => 'INBOUND',
            'body' => $text,
            'sent_by' => 'CLIENT',
            'ai_generated' => false,
            'created_at' => now(),
        ]);

        $conversation->update(['last_message_at' => now()]);

        // Auto-reply Bot: Cek format "Status {BL_NUMBER}" dengan pencocokan eksak minimal 6 karakter
        if (preg_match('/^status\s+([A-Za-z0-9\-]{6,})$/i', trim($text), $matches)) {
            $blNumber = strtoupper(trim($matches[1]));
            $shipment = Shipment::with(['client', 'ceisaDocument'])
                ->whereRaw('UPPER(nomor_bl_awb) = ?', [$blNumber])
                ->first();

            $authorized = false;
            if ($shipment) {
                $senderNorm = preg_replace('/[^0-9]/', '', $from);
                if (str_starts_with($senderNorm, '0')) {
                    $senderNorm = '62' . substr($senderNorm, 1);
                }

                $candidatePhones = array_filter([
                    $shipment->client?->phone ?? null,
                    $shipment->client?->whatsapp ?? null,
                    $shipment->client?->pic_phone ?? null,
                ]);
                $normalizedCandidates = array_map(function ($p) {
                    $digits = preg_replace('/[^0-9]/', '', (string) $p);
                    return str_starts_with($digits, '0') ? '62' . substr($digits, 1) : $digits;
                }, $candidatePhones);

                if (config('services.meta.enforce_client_phone', app()->isProduction())) {
                    $authorized = !empty($normalizedCandidates) && in_array($senderNorm, $normalizedCandidates, true);
                } else {
                    $authorized = true;
                }
            }

            if ($shipment && $authorized) {
                $statusTahap = $shipment->status_tahap ?? 'PROSES';
                $jalur = $shipment->customs_channel ?? ($shipment->ceisaDocument?->jalur ?? 'HIJAU');
                $trackingUrl = $shipment->portal_token
                    ? route('portal.track', $shipment->portal_token)
                    : route('portal.index');

                $reply = "Halo Bapak/Ibu,\nStatus kargo B/L *{$blNumber}* saat ini:\n\n"
                       . "• Proyek: {$shipment->project_no}\n"
                       . "• Tahapan: {$statusTahap}\n"
                       . "• Jalur Pabean: {$jalur}\n"
                       . "• Kapal: {$shipment->nama_kapal} ({$shipment->voyage_no})\n"
                       . "• Pelacakan: {$trackingUrl}";
            } else {
                $reply = "Maaf, nomor B/L *{$blNumber}* tidak ditemukan atau nomor WhatsApp Anda belum terverifikasi pada sistem Genie ERP PT Agung Trans Solusindo.";
            }

            // Kirim balasan bot otomatis
            $this->sendTextMessage($from, $reply);

            CrmMessage::create([
                'conversation_id' => $conversation->id,
                'direction' => 'OUTBOUND',
                'body' => $reply,
                'sent_by' => 'BOT',
                'ai_generated' => false,
                'created_at' => now(),
            ]);
        }

        return ['status' => 'processed', 'from' => $from];
    }

    protected function resolveWhatsAppChannelId(array $metaConfig): string
    {
        $channel = DB::table('crm_channels')->where('kind', 'WHATSAPP')->first();
        if ($channel) {
            return (string) $channel->id;
        }

        $channelId = (string) Str::uuid();
        $phoneId = $this->resolvePhoneNumberId($metaConfig);

        DB::table('crm_channels')->insert([
            'id' => $channelId,
            'kind' => 'WHATSAPP',
            'label' => 'WhatsApp Meta WABA Resmi',
            'external_id' => $phoneId !== '' ? $phoneId : null,
            'status' => 'ACTIVE',
            'created_at' => now(),
            'updated_at' => now(),
        ]);

        return $channelId;
    }
}

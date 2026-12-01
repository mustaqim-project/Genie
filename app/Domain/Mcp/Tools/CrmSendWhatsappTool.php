<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\CrmMessage;
use App\Models\Shipment;

class CrmSendWhatsappTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'crm_send_whatsapp';
    }

    public function getDescription(): string
    {
        return 'Mengirim pesan notifikasi WhatsApp resmi kepada klien atau PIC operasional, misalnya: notifikasi SPPB terbit, update kapal sandar (ETA), pengingat jatuh tempo DO, atau pengiriman invoice.';
    }

    public function getCategory(): string
    {
        return 'CRM & Klien';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'phone' => [
                    'type' => 'string',
                    'description' => 'Nomor WhatsApp penerima (format: 0812... atau 62812...).',
                ],
                'message' => [
                    'type' => 'string',
                    'description' => 'Isi teks pesan notifikasi WhatsApp.',
                ],
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan terkait (opsional).',
                ],
            ],
            'required' => ['phone', 'message'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $phone = preg_replace('/[^0-9]/', '', (string) ($arguments['phone'] ?? ''));
        if (str_starts_with($phone, '0')) {
            $phone = '62' . substr($phone, 1);
        }

        $message = trim((string) ($arguments['message'] ?? ''));
        if (empty($phone) || empty($message)) {
            return ['success' => false, 'error' => 'Parameter phone dan message wajib diisi.'];
        }

        $waba = app(\App\Services\Crm\MetaWabaService::class);
        $dispatch = $waba->sendTextMessage($phone, $message);

        if (empty($dispatch['success'])) {
            return [
                'success' => false,
                'error' => $dispatch['error'] ?? 'Gagal mengirim pesan WhatsApp melalui Meta WABA Gateway.',
            ];
        }

        return [
            'success' => true,
            'message' => "Pesan WhatsApp berhasil dikirim ke nomor +{$phone}.",
            'details' => [
                'recipient' => '+' . $phone,
                'status' => 'SENT',
                'message_id' => $dispatch['message_id'] ?? null,
                'timestamp' => now()->toDateTimeString(),
                'preview' => substr($message, 0, 100) . '...',
            ],
        ];
    }
}

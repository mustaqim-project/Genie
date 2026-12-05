<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Services\Security\DocumentUploadGuard;
use App\Services\Shipment\DocumentExtractionService;

class CustomsParsePackingListTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'customs_parse_packing_list';
    }

    public function getDescription(): string
    {
        return 'Mengekstrak berkas Packing List (teks mentah atau base64). Mengklasifikasikan pos tarif HS Code BTKI 2022 tiap barang secara otomatis, memeriksa kepatuhan perizinan Lartas, dan mendeteksi kebutuhan dokumen perizinan Bea Cukai.';
    }

    public function getCategory(): string
    {
        return 'Kepabeanan & CEISA 4.0';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'raw_text' => [
                    'type' => 'string',
                    'description' => 'Teks mentah hasil OCR atau isi dokumen packing list.',
                ],
                'direction' => [
                    'type' => 'string',
                    'enum' => ['IMPORT', 'EXPORT', 'IMPORT_BC20', 'EKSPORT_BC30'],
                    'description' => 'Arah pengapalan (impor PIB BC 2.0 atau ekspor PEB BC 3.0).',
                ],
                'file_base64' => [
                    'type' => 'string',
                    'description' => 'Konten berkas dokumen dalam format base64.',
                ],
                'file_name' => [
                    'type' => 'string',
                    'description' => 'Nama file dokumen (contoh: PACKING_LIST_SAMARINDA.pdf).',
                ],
                'use_ai' => [
                    'type' => 'string',
                    'enum' => ['auto', 'false', 'true'],
                    'description' => 'Mode ekstraksi: false (100% Tanpa AI), auto (default: pakai AI jika tersedia & fallback aman ke Rule Engine), true (Wajib AI).',
                ],
                'ai_model' => [
                    'type' => 'string',
                    'description' => 'Opsional model AI spesifik jika AI aktif.',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $extractionService = app(DocumentExtractionService::class);
        $rawText = $arguments['raw_text'] ?? null;
        $direction = $arguments['direction'] ?? 'IMPORT_BC20';
        $aiModel = !empty($arguments['ai_model']) ? (string) $arguments['ai_model'] : null;
        $rawUseAi = $arguments['use_ai'] ?? 'auto';
        $useAi = is_bool($rawUseAi) ? $rawUseAi : strtolower(trim((string) $rawUseAi));
        if (!in_array($useAi, [true, false, 'auto', 'false', 'true'], true)) {
            $useAi = 'auto';
        }

        if (!empty($arguments['file_base64'])) {
            $base64 = (string) $arguments['file_base64'];
            if (str_contains($base64, ',') && str_starts_with($base64, 'data:')) {
                $base64 = substr($base64, strpos($base64, ',') + 1);
            }

            $decoded = base64_decode($base64, true);
            if ($decoded === false || $decoded === '') {
                return ['success' => false, 'error' => 'Konten file_base64 tidak valid atau kosong.'];
            }

            if (strlen($decoded) > 20 * 1024 * 1024) {
                return ['success' => false, 'error' => 'Ukuran file melebihi batas maksimal 20MB.'];
            }

            $rawName = (string) ($arguments['file_name'] ?? ('upload_' . time() . '.pdf'));
            $safeFileName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawName));
            $ext = strtolower(pathinfo($safeFileName, PATHINFO_EXTENSION));

            // Validasi ekstensi, magic bytes, dan MIME di memori sebelum menulis ke temp disk
            $validation = DocumentUploadGuard::validateBytes($ext, $decoded);
            if (!$validation['ok']) {
                return ['success' => false, 'error' => $validation['message']];
            }

            $tmpDir = rtrim(realpath(sys_get_temp_dir()) ?: sys_get_temp_dir(), "\\/");
            $tmpPath = $tmpDir . DIRECTORY_SEPARATOR . uniqid('mcp_pl_', true) . '_' . $safeFileName;
            file_put_contents($tmpPath, $decoded);

            try {
                if ($ext === 'xlsx' && !DocumentUploadGuard::isValidOoxmlFile($tmpPath)) {
                    return ['success' => false, 'error' => 'Konten file bukan dokumen OOXML (.xlsx) yang valid.'];
                }

                $uploadedFile = new \Illuminate\Http\UploadedFile(
                    $tmpPath,
                    $safeFileName,
                    $validation['mime'],
                    null,
                    true
                );

                return $extractionService->parsePackingListContent($uploadedFile, $direction, $aiModel, $useAi);
            } finally {
                if (is_file($tmpPath)) {
                    @unlink($tmpPath);
                }
            }
        }

        if (empty($rawText)) {
            return [
                'success' => false,
                'error' => 'Parameter raw_text atau file_base64 wajib diisi.',
            ];
        }

        return $extractionService->parsePackingListText($rawText, $direction, $aiModel, $useAi);
    }
}

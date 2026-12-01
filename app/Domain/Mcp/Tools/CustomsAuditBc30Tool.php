<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\DocumentBC30Service;

class CustomsAuditBc30Tool implements McpToolInterface
{
    public function getName(): string
    {
        return 'customs_audit_bc30';
    }

    public function getDescription(): string
    {
        return 'Menjalankan audit kepatuhan & rekonsiliasi lokal CEISA 4.0 untuk dokumen BC 3.0 (PEB Ekspor), mengembalikan skor kesiapan (0-100%), error pemblokir, peringatan, lartas ekspor, PKB/bank devisa, diagnosis error API, dan matriks pungutan Bea Keluar / Dana Sawit.';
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
                'document_id' => [
                    'type' => 'string',
                    'description' => 'UUID CeisaDocument BC 3.0 (opsional jika nomor_aju atau shipment_id diisi).',
                ],
                'nomor_aju' => [
                    'type' => 'string',
                    'description' => 'Nomor Aju 26 digit BC 3.0.',
                ],
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan terkait BC 3.0.',
                ],
            ],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $doc = null;

        if (!empty($arguments['document_id'])) {
            $doc = CeisaDocument::where('jenis_dokumen', '30')->find($arguments['document_id']);
        } elseif (!empty($arguments['nomor_aju'])) {
            $doc = CeisaDocument::where('jenis_dokumen', '30')->where('nomor_aju', $arguments['nomor_aju'])->first();
        } elseif (!empty($arguments['shipment_id'])) {
            $shp = Shipment::where('id', $arguments['shipment_id'])
                ->orWhere('project_no', $arguments['shipment_id'])
                ->first();
            if ($shp && $shp->ceisaDocument && (string) $shp->ceisaDocument->jenis_dokumen === '30') {
                $doc = $shp->ceisaDocument;
            }
        }

        if (!$doc) {
            return [
                'success' => false,
                'error' => 'Dokumen BC 3.0 tidak ditemukan. Berikan document_id, nomor_aju, atau shipment_id yang valid.',
            ];
        }

        $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
        $compliance = DocumentBC30Service::validateCompliance($payload);
        $latestErrLog = $doc->logs()
            ->where(fn ($q) => $q->where('status_code', '>=', 400)->orWhere('status_code', 0))
            ->latest()
            ->first();

        return [
            'success' => true,
            'document_id' => $doc->id,
            'nomor_aju' => $doc->nomor_aju,
            'status' => $doc->status,
            'jalur' => $doc->jalur,
            'kode_kantor' => $doc->kode_kantor,
            'compliance' => $compliance,
            'lartas_info' => $doc->lartas_info,
            'pungutan' => $payload['pungutan'] ?? null,
            'kesiapan_barang' => $payload['kesiapanBarang'] ?? [],
            'bank_devisa' => $payload['bankDevisa'] ?? [],
            'error_diagnosis' => $latestErrLog
                ? CeisaDocumentService::diagnoseApiError($latestErrLog->status_code, $latestErrLog->response_body, $doc->status)
                : null,
        ];
    }
}

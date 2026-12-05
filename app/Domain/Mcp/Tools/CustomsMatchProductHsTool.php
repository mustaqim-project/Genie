<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\CeisaDocument;
use App\Models\Shipment;

class CustomsMatchProductHsTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'customs_match_product_hs';
    }

    public function getDescription(): string
    {
        return 'Mencocokkan pos tarif HS Code BTKI 2022 + Kamus HS Klien + (opsional) AI dengan seluruh produk pada dokumen PIB (BC 2.0) maupun PEB (BC 3.0) atau daftar produk bebas. Mendukung mode pratinjau (apply=false) dan penerapan langsung beserta kalkulasi tarif/Lartas/pungutan (apply=true).';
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
                'document_id' => ['type' => 'string', 'description' => 'UUID CeisaDocument (PIB BC 2.0 atau PEB BC 3.0).'],
                'nomor_aju' => ['type' => 'string', 'description' => 'Nomor Aju 26 digit PIB/PEB.'],
                'shipment_id' => ['type' => 'string', 'description' => 'UUID atau Nomor Proyek Shipment.'],
                'direction' => [
                    'type' => 'string',
                    'enum' => ['IMPORT_BC20', 'EKSPORT_BC30', 'IMPORT', 'EXPORT'],
                    'description' => 'Arah pabean saat mencocokkan daftar products[] tanpa dokumen.',
                ],
                'products' => [
                    'type' => 'array',
                    'description' => 'Daftar produk bebas (string nama barang atau objek {uraian, hs_code, merk, spesifikasi}) jika tidak memakai document_id.',
                ],
                'seri_barang' => ['description' => 'Opsional filter seri barang (integer atau array integer 1-based).'],
                'client_id' => ['type' => 'string', 'description' => 'Opsional UUID Client untuk memprioritaskan Kamus HS Code Klien.'],
                'apply' => ['type' => 'boolean', 'description' => 'Jika true, langsung simpan hasil HS Code, tarif, & Lartas ke dokumen PIB/PEB dan hitung ulang billing.'],
                'only_empty' => ['type' => 'boolean', 'description' => 'Jika apply=true, hanya isi item yang belum punya HS Code 8 digit.'],
                'save_to_client_dictionary' => ['type' => 'boolean', 'description' => 'Jika apply=true dan client ditemukan, simpan pemetaan produk <-> HS Code ke Kamus Klien.'],
                'use_ai' => ['type' => 'string', 'enum' => ['auto', 'false', 'true'], 'description' => 'Mode klasifikasi: false (Rule Engine BTKI Offline), auto (default: Kamus Klien -> AI jika tersedia -> Rule Engine), true (Wajib AI).'],
                'ai_model' => ['type' => 'string', 'description' => 'Opsional model AI spesifik.'],
                'reason' => ['type' => 'string', 'description' => 'Catatan audit untuk pencocokan HS Code.'],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $doc = null;
        if (!empty($arguments['document_id'])) {
            $doc = CeisaDocument::find($arguments['document_id']);
        } elseif (!empty($arguments['nomor_aju'])) {
            $doc = CeisaDocument::where('nomor_aju', trim((string) $arguments['nomor_aju']))->first();
        } elseif (!empty($arguments['shipment_id'])) {
            $shp = Shipment::with('ceisaDocument')
                ->where('id', $arguments['shipment_id'])
                ->orWhere('project_no', $arguments['shipment_id'])
                ->first();
            $doc = $shp?->ceisaDocument;
        }

        if ((empty($arguments['products']) || !is_array($arguments['products'])) && !$doc) {
            return [
                'success' => false,
                'error' => 'Berikan document_id, nomor_aju, shipment_id yang valid atau daftar products[] untuk pencocokan HS Code.',
            ];
        }

        $isExport = false;
        if ($doc) {
            $isExport = (string) $doc->jenis_dokumen === '30';
        } else {
            $dir = strtoupper(trim((string) ($arguments['direction'] ?? 'IMPORT_BC20')));
            $isExport = str_contains($dir, 'EXPORT') || str_contains($dir, 'EKSPORT') || str_contains($dir, '30');
            $arguments['apply'] = false;
        }

        $delegate = $isExport
            ? app(CustomsManageBc30Tool::class)
            : app(CustomsManageBc20Tool::class);

        $arguments['action'] = 'match_hs_codes';

        return $delegate->execute($arguments);
    }
}

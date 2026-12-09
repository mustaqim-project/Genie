<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Client;
use App\Models\Shipment;

class ShipmentCreateProjectTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'shipment_create_project';
    }

    public function getDescription(): string
    {
        return 'Membuat proyek pengapalan baru (Job Shipment P01) untuk impor (PIB) atau ekspor (PEB) lengkap dengan data klien, dokumen pengapalan, pelayaran, dan muatan kontainer.';
    }

    public function getCategory(): string
    {
        return 'Operasional & Pengapalan (P01)';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'client_name' => [
                    'type' => 'string',
                    'description' => 'Nama perusahaan importir/eksportir.',
                ],
                'client_id' => [
                    'type' => 'string',
                    'description' => 'UUID klien jika sudah terdaftar.',
                ],
                'service_type' => [
                    'type' => 'string',
                    'enum' => ['IMPORT', 'EXPORT'],
                    'description' => 'Tipe pengapalan (default: IMPORT).',
                ],
                'bl_awb_no' => [
                    'type' => 'string',
                    'description' => 'Nomor Bill of Lading (B/L) atau Airway Bill (AWB).',
                ],
                'vessel_name' => [
                    'type' => 'string',
                    'description' => 'Nama kapal pengangkut (misal: WAN HAI 312).',
                ],
                'voyage_no' => [
                    'type' => 'string',
                    'description' => 'Nomor voyage pelayaran.',
                ],
                'pol' => [
                    'type' => 'string',
                    'description' => 'Pelabuhan muat (Port of Loading).',
                ],
                'pod' => [
                    'type' => 'string',
                    'description' => 'Pelabuhan bongkar (Port of Discharge, misal: Tanjung Priok, Samarinda).',
                ],
                'containers' => [
                    'type' => 'string',
                    'description' => 'Daftar nomor kontainer dipisahkan koma (misal: WHSU5219482, TEMU9182371).',
                ],
                'total_gross_weight' => [
                    'type' => 'number',
                    'description' => 'Total berat kotor (KGS).',
                ],
            ],
            'required' => ['bl_awb_no'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $client = null;
        $clientId = $arguments['client_id'] ?? null;
        if ($clientId) {
            $client = Client::find($clientId);
        } elseif (!empty($arguments['client_name'])) {
            $client = Client::where('name', 'like', '%' . trim($arguments['client_name']) . '%')->first();
        }

        if (!$client) {
            return [
                'success' => false,
                'error' => 'Klien tidak ditemukan. Daftarkan klien terlebih dahulu dengan Surat Kuasa PPJK yang berlaku minimal 30 hari kalender (BR-03).',
            ];
        }

        if (!$client->hasValidSuratKuasa(30)) {
            return [
                'success' => false,
                'error' => $client->suratKuasaFailureReason(30),
            ];
        }

        $clientId = $client->id;

        $projectNo = Shipment::generateProjectNo();
        $createdByUserId = auth()->id()
            ?? (app()->bound('request') ? request()->attributes->get('mcp_credential')?->user_id : null);

        $rawService = strtoupper(trim((string) ($arguments['service_type'] ?? 'IMPORT_BC20')));
        $jenisLayanan = in_array($rawService, ['IMPORT_BC20', 'EKSPORT_BC30'], true)
            ? $rawService
            : (str_contains($rawService, 'EXP') || str_contains($rawService, '30') ? 'EKSPORT_BC30' : 'IMPORT_BC20');

        $shipment = Shipment::create([
            'project_no' => $projectNo,
            'client_id' => $clientId,
            'jenis_layanan' => $jenisLayanan,
            'nomor_bl_awb' => $arguments['bl_awb_no'],
            'tgl_bl_awb' => now(),
            'nama_kapal' => $arguments['vessel_name'] ?? 'Vessel TBD',
            'voyage_no' => $arguments['voyage_no'] ?? 'V.01',
            'pelabuhan_muat' => $arguments['pol'] ?? 'SHANGHAI',
            'pelabuhan_bongkar' => $arguments['pod'] ?? 'IDTPP - TANJUNG PRIOK',
            'total_kontainer' => !empty($arguments['containers']) ? count(explode(',', $arguments['containers'])) : 1,
            'nomor_kontainer' => $arguments['containers'] ?? null,
            'total_bruto' => $arguments['total_gross_weight'] ?? 1000.0,
            'status_tahap' => 'DOC_COLLECTING',
            'status_do' => 'PENDING_REQUEST',
            'customs_channel' => 'HIJAU',
            'created_by_user_id' => $createdByUserId,
        ]);

        return [
            'success' => true,
            'message' => "Proyek pengapalan '{$projectNo}' berhasil dibuat.",
            'shipment' => [
                'id' => $shipment->id,
                'project_no' => $shipment->project_no,
                'client_id' => $shipment->client_id,
                'nomor_bl_awb' => $shipment->nomor_bl_awb,
                'status_tahap' => $shipment->status_tahap,
            ],
        ];
    }
}

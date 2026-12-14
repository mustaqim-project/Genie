<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Services\Ceisa\CeisaDocumentService;

class CustomsCheckCeisaStatusTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'customs_check_ceisa_status';
    }

    public function getDescription(): string
    {
        return 'Mengecek status respon pabean CEISA 4.0 DJBC (Jalur Hijau/Kuning/Merah, Nomor & Tanggal Pendaftaran PIB/PEB, Kode Billing Pajak, SPJM, SPPB, SPTNP) untuk pengapalan tertentu.';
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
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan (misal: SHP-202610-0011).',
                ],
                'document_id' => [
                    'type' => 'string',
                    'description' => 'UUID dokumen CEISA PIB/PEB (opsional sebagai alternatif shipment_id).',
                ],
                'nomor_aju' => [
                    'type' => 'string',
                    'description' => 'Nomor Aju 26 digit CEISA 4.0 (opsional sebagai alternatif shipment_id).',
                ],
                'sync_live' => [
                    'type' => 'boolean',
                    'description' => 'Jika true, tarik status & respon terbaru dari gateway CEISA 4.0 DJBC terlebih dahulu.',
                ],
            ],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $id = $arguments['shipment_id'] ?? null;
        $docId = $arguments['document_id'] ?? null;
        $nomorAju = $arguments['nomor_aju'] ?? null;
        if (!$id && !$docId && !$nomorAju) {
            return ['success' => false, 'error' => 'Berikan minimal satu parameter: shipment_id, document_id, atau nomor_aju.'];
        }

        $doc = null;
        $shipment = null;

        if ($docId) {
            $doc = CeisaDocument::with('shipment.client')->find($docId);
            $shipment = $doc?->shipment;
        } elseif ($nomorAju) {
            $doc = CeisaDocument::with('shipment.client')->where('nomor_aju', trim((string) $nomorAju))->first();
            $shipment = $doc?->shipment;
        }

        if (!$shipment && $id) {
            $shipment = Shipment::with(['client', 'ceisaDocument'])
                ->where('id', $id)
                ->orWhere('project_no', $id)
                ->first();
            $doc = $doc ?? $shipment?->ceisaDocument;
        }

        if (!$shipment && !$doc) {
            $ref = $id ?: ($nomorAju ?: $docId);
            return ['success' => false, 'error' => "Pengapalan atau dokumen CEISA '{$ref}' tidak ditemukan."];
        }

        if ($doc && !empty($arguments['sync_live'])) {
            $actor = auth()->user();
            if ($actor && !$actor->isSuperAdmin() && !$actor->hasAnyPermission(['document.edit', 'document.edit_after_ceisa', 'ceisa.submit'])) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: sync_live membutuhkan izin document.edit atau ceisa.submit.');
            }
            try {
                $ceisaService = app(CeisaDocumentService::class);
                $ceisaService->checkStatus($doc);
                $ceisaService->fetchResponse($doc);
                $doc->refresh();
                $shipment?->refresh();
            } catch (\Throwable) {
            }
        }

        $channel = strtoupper((string) ($doc?->jalur ?: ($shipment?->customs_channel ?: 'BELUM_PENJALURAN')));

        return [
            'success' => true,
            'document_id' => $doc?->id,
            'shipment_no' => $shipment?->project_no,
            'client' => $shipment?->client?->name ?? ($doc?->nama_perusahaan_lokal ?: 'Importir/Eksportir'),
            'nomor_bl_awb' => $shipment?->nomor_bl_awb,
            'customs_channel' => $channel,
            'status_tahap' => $shipment?->status_tahap,
            'ceisa_status' => [
                'is_registered' => (bool) $doc,
                'jenis_dokumen' => $doc?->jenis_dokumen,
                'nomor_aju' => $doc?->nomor_aju,
                'status' => $doc?->status ?? 'BELUM_DIBUAT',
                'status_description' => $doc?->status_description,
                'nomor_daftar' => $doc?->nomor_daftar,
                'tanggal_daftar' => $doc?->tanggal_daftar?->format('Y-m-d'),
                'nomor_billing' => $doc?->kode_billing,
                'total_billing_idr' => $doc ? (float) $doc->total_billing : null,
                'status_billing' => $doc?->status_billing,
                'billing_expired_at' => $doc?->tgl_jatuh_tempo_billing?->format('Y-m-d H:i:s'),
                'nomor_sppb_npe' => $doc?->nomor_sppb_npe,
                'tanggal_sppb_npe' => $doc?->tanggal_sppb_npe?->format('Y-m-d H:i:s'),
                'status_respon' => match ($channel) {
                    'MERAH' => 'SPJM (Surat Pemberitahuan Jalur Merah - Pemeriksaan Fisik)',
                    'KUNING' => 'SPJK (Surat Pemberitahuan Jalur Kuning - Dokumen Tambahan)',
                    'HIJAU' => $doc?->nomor_sppb_npe ? 'SPPB (Surat Persetujuan Pengeluaran Barang Terbit)' : 'Jalur Hijau',
                    default => $doc?->status_description ?? 'Menunggu penjaluran CEISA 4.0',
                },
            ],
            'last_sync' => $doc?->updated_at?->toDateTimeString() ?? now()->toDateTimeString(),
        ];
    }
}

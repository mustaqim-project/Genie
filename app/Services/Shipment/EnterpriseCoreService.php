<?php

namespace App\Services\Shipment;

use App\Models\AuditLog;
use App\Models\Quotation;
use App\Models\SalesOrder;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use Illuminate\Support\Facades\DB;

class EnterpriseCoreService
{
    public const STAGE_ORDER = [
        'P01_INTAKE' => 'P02_DOCS_VERIFIED',
        'P02_DOCS_VERIFIED' => 'P03_HS_DETECTED',
        'P03_HS_DETECTED' => 'P04_CEISA_DRAFT',
        'P04_CEISA_DRAFT' => 'P05_CEISA_SUBMITTED',
        'P05_CEISA_SUBMITTED' => 'P06_CUSTOMS_CLEARANCE',
        'P06_CUSTOMS_CLEARANCE' => 'P07_DO_RELEASE',
        'P07_DO_RELEASE' => 'P08_TRAFFIC_DELIVERY',
        'P08_TRAFFIC_DELIVERY' => 'P09_COMPLETED',
    ];

    public const STAGE_LABELS = [
        'P01_INTAKE' => 'Intake Dokumen Awal',
        'P02_DOCS_VERIFIED' => 'Verifikasi 3 Dokumen Utama',
        'P03_HS_DETECTED' => 'Klasifikasi HS Code & Lartas',
        'P04_CEISA_DRAFT' => 'Draft PIB / PEB CEISA 4.0',
        'P05_CEISA_SUBMITTED' => 'Submit ke Portal CEISA',
        'P06_CUSTOMS_CLEARANCE' => 'Penjaluran & SPPB / NPE',
        'P07_DO_RELEASE' => 'Penebusan DO Pelayaran',
        'P08_TRAFFIC_DELIVERY' => 'Pengiriman Trucking / Traffic',
        'P09_COMPLETED' => 'Proyek Selesai & Siap Billing',
    ];

    /**
     * Daftar sumber data sistem yang siap ditarik menjadi Proyek Pengapalan (Sales Order, Quotation, Proyek Terdahulu).
     */
    public function getSystemPullSources(): array
    {
        $salesOrders = SalesOrder::with('client')
            ->whereIn('status', ['CONFIRMED', 'DRAFT'])
            ->whereNull('shipment_id')
            ->latest('order_date')
            ->take(20)
            ->get(['id', 'order_number', 'client_id', 'quotation_id', 'order_date', 'total_amount_idr', 'status']);

        $quotations = Quotation::with('client')
            ->where('status', 'ACCEPTED')
            ->latest('tanggal')
            ->take(20)
            ->get(['id', 'quotation_no', 'client_id', 'pelabuhan_asal', 'pelabuhan_tujuan', 'total_idr', 'tanggal']);

        $recentShipments = Shipment::with('client')
            ->latest()
            ->take(15)
            ->get(['id', 'project_no', 'client_id', 'jenis_layanan', 'nomor_bl_awb', 'pelabuhan_muat', 'pelabuhan_bongkar', 'kode_valuta']);

        return [
            'sales_orders' => $salesOrders,
            'quotations' => $quotations,
            'shipments' => $recentShipments,
        ];
    }

    /**
     * Tarik data dari Sales Order, Quotation, atau Clone Shipment menjadi Proyek Pengapalan baru yang akurat.
     */
    public function createShipmentFromSystemSource(string $sourceType, string $sourceId, string $blNumber, string $type = 'IMPORT'): Shipment
    {
        $normalizedType = strtoupper($type) === 'EXPORT' ? 'EXPORT' : 'IMPORT';
        $jenisLayanan = $normalizedType === 'EXPORT' ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        // Cegah duplikasi B/L
        $dup = Shipment::where('nomor_bl_awb', trim($blNumber))->first();
        if ($dup) {
            throw new \DomainException("Mitigasi Risiko Duplikasi: Nomor B/L [{$blNumber}] sudah terdaftar pada proyek {$dup->project_no}.");
        }

        return DB::transaction(function () use ($sourceType, $sourceId, $blNumber, $jenisLayanan) {
            $projectNo = 'PRJ-' . date('Ym') . '-' . strtoupper(substr(uniqid(), -5));

            if ($sourceType === 'sales_order') {
                $so = SalesOrder::with(['client', 'quotation.lines'])->findOrFail($sourceId);
                $client = $so->client;
                if (!$client || !$client->hasValidSuratKuasa(30)) {
                    throw new \DomainException($client ? $client->suratKuasaFailureReason(30) : 'Klien tidak ditemukan.');
                }
                $quo = $so->quotation;

                $shipment = Shipment::create([
                    'project_no' => $projectNo,
                    'client_id' => $so->client_id,
                    'jenis_layanan' => $jenisLayanan,
                    'nomor_bl_awb' => trim($blNumber),
                    'pelabuhan_muat' => $quo?->pelabuhan_asal,
                    'pelabuhan_bongkar' => $quo?->pelabuhan_tujuan,
                    'kode_valuta' => 'IDR',
                    'ndbm_kurs' => 1,
                    'total_nilai_valuta' => (float) $so->total_amount_idr,
                    'total_nilai_idr' => (float) $so->total_amount_idr,
                    'status_tahap' => 'P01_INTAKE',
                ]);

                $so->update([
                    'shipment_id' => $shipment->id,
                    'status' => 'CONVERTED_TO_SHIPMENT',
                ]);

                AuditLog::record('PULL_FROM_SALES_ORDER', 'Shipment', $shipment->id, null, ['sales_order_id' => $so->id]);
                return $shipment;
            }

            if ($sourceType === 'quotation') {
                $quo = Quotation::with(['client', 'lines'])->findOrFail($sourceId);
                $client = $quo->client;
                if (!$client || !$client->hasValidSuratKuasa(30)) {
                    throw new \DomainException($client ? $client->suratKuasaFailureReason(30) : 'Klien tidak ditemukan.');
                }

                $shipment = Shipment::create([
                    'project_no' => $projectNo,
                    'client_id' => $quo->client_id,
                    'jenis_layanan' => $jenisLayanan,
                    'nomor_bl_awb' => trim($blNumber),
                    'pelabuhan_muat' => $quo->pelabuhan_asal,
                    'pelabuhan_bongkar' => $quo->pelabuhan_tujuan,
                    'kode_valuta' => 'IDR',
                    'ndbm_kurs' => 1,
                    'total_nilai_valuta' => (float) $quo->total_idr,
                    'total_nilai_idr' => (float) $quo->total_idr,
                    'status_tahap' => 'P01_INTAKE',
                ]);

                AuditLog::record('PULL_FROM_QUOTATION', 'Shipment', $shipment->id, null, ['quotation_id' => $quo->id]);
                return $shipment;
            }

            if ($sourceType === 'shipment') {
                $template = Shipment::with(['client', 'items'])->findOrFail($sourceId);
                $client = $template->client;
                if (!$client || !$client->hasValidSuratKuasa(30)) {
                    throw new \DomainException($client ? $client->suratKuasaFailureReason(30) : 'Klien tidak ditemukan.');
                }

                $shipment = Shipment::create([
                    'project_no' => $projectNo,
                    'client_id' => $template->client_id,
                    'shipping_vendor_id' => $template->shipping_vendor_id,
                    'jenis_layanan' => $template->jenis_layanan ?? $jenisLayanan,
                    'nomor_bl_awb' => trim($blNumber),
                    'pelabuhan_muat' => $template->pelabuhan_muat,
                    'pelabuhan_bongkar' => $template->pelabuhan_bongkar,
                    'kode_valuta' => $template->kode_valuta ?? 'USD',
                    'ndbm_kurs' => $template->ndbm_kurs ?? 15850,
                    'status_tahap' => 'P01_INTAKE',
                ]);

                foreach ($template->items as $idx => $item) {
                    ShipmentItem::create([
                        'shipment_id' => $shipment->id,
                        'nomor_urut' => $idx + 1,
                        'uraian_barang' => $item->uraian_barang,
                        'kode_hs' => $item->kode_hs,
                        'hs_confidence_score' => $item->hs_confidence_score,
                        'hs_legal_basis' => $item->hs_legal_basis,
                        'negara_asal' => $item->negara_asal,
                        'jumlah_kemasan' => $item->jumlah_kemasan,
                        'jenis_kemasan' => $item->jenis_kemasan,
                        'berat_netto' => $item->berat_netto,
                        'berat_bruto' => $item->berat_bruto,
                        'nilai_fob' => $item->nilai_fob,
                        'tarif_bm_persen' => $item->tarif_bm_persen,
                        'tarif_ppn_persen' => $item->tarif_ppn_persen,
                        'tarif_pph_persen' => $item->tarif_pph_persen,
                        'has_lartas' => $item->has_lartas,
                        'lartas_info' => $item->lartas_info,
                    ]);
                }

                AuditLog::record('CLONE_FROM_SHIPMENT', 'Shipment', $shipment->id, null, ['template_shipment_id' => $template->id]);
                return $shipment;
            }

            throw new \InvalidArgumentException("Tipe sumber data '{$sourceType}' tidak dikenali.");
        });
    }

    /**
     * Evaluasi Risiko & Mitigasi Human Error pada Proyek Shipment (0-100 Score).
     */
    public function assessShipmentRisk(Shipment $shipment): array
    {
        $shipment->loadMissing(['client', 'items', 'documents']);

        $gates = [];
        $criticalCount = 0;
        $highCount = 0;

        // Gate 1: Surat Kuasa PPJK Klien
        $skValid = $shipment->client && method_exists($shipment->client, 'hasValidSuratKuasa')
            ? $shipment->client->hasValidSuratKuasa(30)
            : !empty($shipment->client?->surat_kuasa_expired_at);
        if (!$skValid) {
            $criticalCount++;
        }
        $gates[] = [
            'code' => 'R01_SURAT_KUASA',
            'label' => 'Validitas Surat Kuasa PPJK (>=30 hari)',
            'severity' => $skValid ? 'OK' : 'CRITICAL',
            'passed' => $skValid,
            'detail' => $skValid ? 'Surat Kuasa klien aktif & valid.' : 'Surat Kuasa belum terdaftar atau masa berlaku < 30 hari.',
        ];

        // Gate 2: Anti-Duplikasi B/L
        $dupBl = !empty($shipment->nomor_bl_awb)
            ? Shipment::where('nomor_bl_awb', $shipment->nomor_bl_awb)->where('id', '!=', $shipment->id)->exists()
            : false;
        if ($dupBl) {
            $criticalCount++;
        }
        $gates[] = [
            'code' => 'R02_DUPLICATE_BL',
            'label' => 'Keunikan Nomor B/L / AWB',
            'severity' => $dupBl ? 'CRITICAL' : 'OK',
            'passed' => !$dupBl,
            'detail' => $dupBl ? "Nomor B/L {$shipment->nomor_bl_awb} terduplikasi di proyek lain." : 'Nomor B/L unik.',
        ];

        // Gate 3: Integritas Bobot & Nilai Valuta
        $bruto = (float) ($shipment->total_bruto ?? 0);
        $netto = (float) ($shipment->total_netto ?? 0);
        $weightOk = $bruto >= $netto;
        if (!$weightOk) {
            $criticalCount++;
        }
        $gates[] = [
            'code' => 'R03_WEIGHT_INTEGRITY',
            'label' => 'Akurasi Bobot (Bruto >= Netto)',
            'severity' => $weightOk ? 'OK' : 'CRITICAL',
            'passed' => $weightOk,
            'detail' => $weightOk ? "Bruto {$bruto} kg >= Netto {$netto} kg." : "Anomali: Netto ({$netto} kg) melebihi Bruto ({$bruto} kg).",
        ];

        // Gate 4: HS Code & Lartas
        $missingHs = $shipment->items->filter(fn ($it) => empty($it->kode_hs))->count();
        $hasLartas = $shipment->items->contains(fn ($it) => (bool) $it->has_lartas);
        if ($missingHs > 0 || $hasLartas) {
            $highCount++;
        }
        $gates[] = [
            'code' => 'R04_HS_LARTAS',
            'label' => 'Klasifikasi Pos Tarif HS & Lartas',
            'severity' => $missingHs > 0 ? 'HIGH' : ($hasLartas ? 'MEDIUM' : 'OK'),
            'passed' => $missingHs === 0,
            'detail' => $missingHs > 0
                ? "{$missingHs} item barang belum memiliki kode HS 8-digit."
                : ($hasLartas ? 'Terdapat item Lartas - pastikan izin PI/LS/SNI lengkap.' : 'Seluruh item memiliki kode HS valid.'),
        ];

        // Gate 5: Risiko Demurrage / Free Time
        $demurrageRisk = (bool) ($shipment->is_demurrage_warning ?? false);
        if ($demurrageRisk) {
            $highCount++;
        }
        $gates[] = [
            'code' => 'R05_DEMURRAGE',
            'label' => 'Kontrol Free Time & Demurrage',
            'severity' => $demurrageRisk ? 'HIGH' : 'OK',
            'passed' => !$demurrageRisk,
            'detail' => $demurrageRisk ? 'Sisa free time pelabuhan <= 2 hari, segera proses DO.' : 'Free time kontainer dalam batas aman.',
        ];

        $riskLevel = $criticalCount > 0 ? 'CRITICAL' : ($highCount > 0 ? 'HIGH' : 'LOW');
        $passedCount = collect($gates)->where('passed', true)->count();
        $readinessScore = (int) round(($passedCount / count($gates)) * 100);

        $currentStage = $shipment->status_tahap ?? 'P01_INTAKE';
        $nextStage = self::STAGE_ORDER[$currentStage] ?? null;

        return [
            'risk_level' => $riskLevel,
            'readiness_score' => $readinessScore,
            'critical_count' => $criticalCount,
            'high_count' => $highCount,
            'can_proceed' => $criticalCount === 0,
            'current_stage' => $currentStage,
            'next_stage' => $nextStage,
            'next_stage_label' => $nextStage ? (self::STAGE_LABELS[$nextStage] ?? $nextStage) : null,
            'gates' => $gates,
        ];
    }

    /**
     * Lanjutkan proyek ke tahap berikutnya secara berurutan (F16 Stage Jump wajib melalui StageJumpService).
     */
    public function advanceToNextStage(Shipment $shipment, ?string $targetStage = null, ?string $overrideReason = null): Shipment
    {
        if ($shipment->closed_at !== null) {
            throw new \DomainException('Proyek sudah ditutup dan tahapannya tidak dapat dimajukan kembali.');
        }

        $currentStage = $shipment->status_tahap ?? 'P01_INTAKE';
        $expectedNextStage = self::STAGE_ORDER[$currentStage] ?? null;

        // Fail-closed jika tahap saat ini bukan bagian dari alur berurutan STAGE_ORDER
        if ($expectedNextStage === null) {
            throw new \DomainException(
                "Tahap saat ini [{$currentStage}] tidak dapat dimajukan langsung melalui advance-stage. Gunakan alur operasional resmi atau pengajuan F16 Stage Jump."
            );
        }

        $nextStage = $targetStage ?: $expectedNextStage;

        if (!$nextStage || !array_key_exists($nextStage, self::STAGE_LABELS)) {
            throw new \DomainException("Proyek sudah berada di tahap akhir atau tahap tujuan [{$nextStage}] tidak valid.");
        }

        // Cegah bypass F16 Stage Jump: advanceStage tidak boleh melompati tahap berurutan
        if ($targetStage && $targetStage !== $expectedNextStage) {
            throw new \DomainException(
                "Lompat tahap langsung ke [{$targetStage}] ditolak. Gunakan pengajuan F16 Stage Jump yang memerlukan persetujuan Supervisor (R-DOC-SPV)."
            );
        }

        $risk = $this->assessShipmentRisk($shipment);
        if (!$risk['can_proceed']) {
            $user = auth()->user();
            $canOverride = $user && ($user->isSuperAdmin() || $user->hasAnyPermission(['document.approve', 'workflow.rollback_stage']));
            if (empty(trim((string) $overrideReason)) || !$canOverride) {
                $blockers = collect($risk['gates'])->where('severity', 'CRITICAL')->pluck('detail')->implode(' | ');
                throw new \DomainException("Mitigasi Risiko Memblokir Transisi: {$blockers}");
            }
        }

        $oldStage = $currentStage;
        $shipment->update(['status_tahap' => $nextStage]);

        AuditLog::record('ADVANCE_SHIPMENT_STAGE', 'Shipment', $shipment->id, ['status_tahap' => $oldStage], [
            'status_tahap' => $nextStage,
            'override_reason' => $overrideReason,
            'risk_level' => $risk['risk_level'],
        ]);

        return $shipment->fresh();
    }
}

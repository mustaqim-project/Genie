<?php

namespace App\Console\Commands;

use App\Models\CeisaDocument;
use App\Models\ShipmentEvent;
use App\Services\Tracking\LiveRadarTrackingService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

class SyncReleasedCeisaEtaCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ceisa:sync-released-eta
        {--jenis= : Filter jenis dokumen (20 untuk PIB, 30 untuk PEB)}
        {--nomor-aju= : Sinkronkan satu dokumen berdasarkan Nomor Aju tertentu}
        {--include-completed : Sertakan juga shipment yang sudah COMPLETED atau DELIVERED_POD}
        {--limit=200 : Batas maksimal dokumen per eksekusi}
        {--dry-run : Simulasi tanpa menyimpan perubahan ke database}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Auto-sync & update ETA/ATA realtime untuk semua dokumen PIB (BC 2.0) & PEB (BC 3.0) yang sudah rilis via Free Open APIs';

    /**
     * Execute the console command.
     */
    public function handle(LiveRadarTrackingService $radarService): int
    {
        $dryRun = (bool) $this->option('dry-run');
        $jenisFilter = trim((string) ($this->option('jenis') ?? ''));
        $nomorAjuFilter = trim((string) ($this->option('nomor-aju') ?? ''));
        $includeCompleted = (bool) $this->option('include-completed');
        $limit = max(1, (int) ($this->option('limit') ?: 200));

        $this->info('Memulai auto-sync ETA/ATA realtime dokumen PIB (BC 2.0) & PEB (BC 3.0) rilis' . ($dryRun ? ' [DRY-RUN]' : '') . '...');

        $query = CeisaDocument::query()
            ->with(['shipment' => fn ($q) => $q->withoutGlobalScope('client_access')->with('shippingVendor')]);

        if (in_array($jenisFilter, ['20', '30'], true)) {
            $query->where('jenis_dokumen', $jenisFilter);
        } else {
            $query->whereIn('jenis_dokumen', ['20', '30']);
        }

        if ($nomorAjuFilter !== '') {
            $query->where('nomor_aju', $nomorAjuFilter);
        } else {
            // Dokumen PIB/PEB yang sudah rilis (bukan draft/reject/pending/batal, atau sudah memiliki nomor daftar/SPPB/NPE/submitted)
            $query->where(function ($q) {
                $q->whereNotIn('status', ['DRAFT', 'REJECT', 'REJECTED', 'SUBMISSION_PENDING_RETRY', 'PENDING', 'CANCELLED', 'BATAL'])
                    ->orWhereNotNull('nomor_daftar')
                    ->orWhereNotNull('nomor_sppb_npe')
                    ->orWhereNotNull('submitted_at');
            });

            if (!$includeCompleted) {
                $query->where(function ($q) {
                    $q->whereHas('shipment', function ($sq) {
                        $sq->withoutGlobalScope('client_access')
                            ->whereNull('closed_at')
                            ->whereNotIn('status_tahap', ['COMPLETED', 'DELIVERED_POD']);
                    })->orWhere(function ($oq) {
                        $oq->whereDoesntHave('shipment', fn ($dq) => $dq->withoutGlobalScope('client_access'))
                            ->where('created_at', '>=', now()->subDays(90));
                    });
                });
            }
        }

        $documents = $query->orderByDesc('updated_at')->limit($limit)->get();
        $this->info("Ditemukan {$documents->count()} dokumen PIB/PEB rilis untuk disinkronkan.");

        $updatedCount = 0;
        $liveCount = 0;
        $arrivedCount = 0;
        $estimatedSkipped = 0;
        $skippedCount = 0;
        $failedCount = 0;

        foreach ($documents as $doc) {
            $payload = is_array($doc->raw_payload) ? $doc->raw_payload : [];
            $angkut = is_array($payload['pengangkut'][0] ?? null) ? $payload['pengangkut'][0] : [];
            $shipment = $doc->shipment;

            $caraAngkut = (string) ($angkut['kodeCaraAngkut'] ?? ($payload['kodeJenisPengangkutan'] ?? ($shipment?->is_air_freight ? '4' : '1')));
            $vesselName = trim((string) ($angkut['namaPengangkut'] ?? ($shipment?->nama_kapal ?? '')));
            $voyageNo = trim((string) ($angkut['nomorPengangkut'] ?? ($shipment?->voyage_no ?? '')));
            $pol = trim((string) ($payload['kodePelMuat'] ?? ($shipment?->pelabuhan_muat ?? '')));
            $pod = trim((string) ($payload['kodePelTujuan'] ?? ($payload['kodePelBongkar'] ?? ($shipment?->pelabuhan_bongkar ?? ($caraAngkut === '4' ? 'CGK' : 'IDTPP')))));

            if ($vesselName === '' && $voyageNo === '') {
                $skippedCount++;
                continue;
            }

            try {
                $res = $radarService->detectCarrierDetails([
                    'cara_angkut' => $caraAngkut,
                    'nama_sarana_pengangkut' => $vesselName,
                    'nomor_voyage' => $voyageNo,
                    'pelabuhan_muat' => $pol,
                    'pelabuhan_bongkar' => $pod,
                    'nomor_bl_awb' => $shipment?->nomor_bl_awb,
                    'shipment_id' => $shipment?->id,
                    'persist' => false,
                ]);
            } catch (\Throwable $e) {
                $failedCount++;
                $this->error(" -> [{$doc->nomor_aju}] Gagal deteksi: {$e->getMessage()}");
                continue;
            }

            if (empty($res['success'])) {
                $skippedCount++;
                continue;
            }

            $isLive = empty($res['is_estimated']);
            if ($isLive) {
                $liveCount++;
            }
            if (!empty($res['is_arrived'])) {
                $arrivedCount++;
            }

            $resolvedDateYmd = $res['arrival_date_ymd']
                ?? ($res['actual_arrival_date_ymd'] ?? ($res['eta_date_ymd'] ?? null));

            // Jangan timpa tanggal real dokumen/shipment jika hasil API hanyalah fallback estimasi rute
            if (!$isLive && $doc->tanggal_tiba !== null && (!$shipment || $shipment->eta_date !== null)) {
                $estimatedSkipped++;
                continue;
            }

            if ($dryRun) {
                $modeLabel = $isLive ? 'LIVE' : 'ESTIMATE';
                $this->line(" -> [DRY-RUN][{$modeLabel}] BC {$doc->jenis_dokumen} {$doc->nomor_aju}: ETA/ATA={$resolvedDateYmd} Flag=" . ($res['flag'] ?? '-'));
                $updatedCount++;
                continue;
            }

            $docDirty = false;
            if ($resolvedDateYmd && ($isLive || $doc->tanggal_tiba === null)) {
                $doc->tanggal_tiba = $resolvedDateYmd;
                if ((string) $doc->jenis_dokumen === '20') {
                    $payload['tanggalTiba'] = $resolvedDateYmd;
                }
                $docDirty = true;
            }

            if ($isLive && !empty($res['flag']) && preg_match('/^[A-Z]{2}$/', (string) $res['flag'])) {
                if (empty($payload['pengangkut'][0]['kodeBendera'])) {
                    $firstAngkut = is_array($payload['pengangkut'][0] ?? null) ? $payload['pengangkut'][0] : [
                        'seriPengangkut' => 1,
                        'kodeCaraAngkut' => $caraAngkut,
                        'namaPengangkut' => $vesselName,
                        'nomorPengangkut' => $voyageNo,
                    ];
                    $firstAngkut['kodeBendera'] = (string) $res['flag'];
                    $payload['pengangkut'] = is_array($payload['pengangkut'] ?? null) ? $payload['pengangkut'] : [];
                    $payload['pengangkut'][0] = $firstAngkut;
                    $docDirty = true;
                }
            }

            if ($isLive || empty($payload['live_tracking'])) {
                $payload['live_tracking'] = [
                    'source' => $res['source'] ?? null,
                    'status' => $res['status'] ?? null,
                    'is_arrived' => (bool) ($res['is_arrived'] ?? false),
                    'is_estimated' => !$isLive,
                    'eta_date' => $res['eta_date'] ?? null,
                    'actual_arrival_date' => $res['actual_arrival_date'] ?? null,
                    'arrival_date_ymd' => $resolvedDateYmd,
                    'flag' => $res['flag'] ?? null,
                    'imo' => $res['imo'] ?? null,
                    'mmsi' => $res['mmsi'] ?? null,
                    'lat' => $res['position']['lat'] ?? null,
                    'lon' => $res['position']['lon'] ?? null,
                    'synced_at' => now()->toIso8601String(),
                ];
                $doc->raw_payload = $payload;
                $docDirty = true;
            }

            if ($docDirty) {
                $doc->save();
            }

            $sDirty = false;
            if ($shipment) {
                if (!empty($res['eta_date']) && ($isLive || $shipment->eta_date === null)) {
                    try {
                        $shipment->eta_date = Carbon::parse((string) $res['eta_date']);
                        $sDirty = true;
                    } catch (\Throwable) {
                    }
                }
                if (!empty($res['actual_arrival_date']) && ($isLive || $shipment->actual_arrival_date === null)) {
                    try {
                        $shipment->actual_arrival_date = Carbon::parse((string) $res['actual_arrival_date']);
                        $sDirty = true;
                    } catch (\Throwable) {
                    }
                }
                if ($sDirty) {
                    $shipment->save();
                }

                if ($isLive && ($sDirty || $docDirty)) {
                    $this->recordDedupedEvent(
                        $shipment->id,
                        $shipment->status_tahap ?: 'DOC_COLLECTING',
                        !empty($res['is_arrived']) ? 'VESSEL_ARRIVED' : 'CRON_CEISA_ETA_SYNC',
                        "Auto-sync jam 07:00 BC {$doc->jenis_dokumen} ({$doc->nomor_aju}): " . ($res['explanation'] ?? ($res['eta_display'] ?? 'ETA diperbarui'))
                    );
                }
            }

            if ($docDirty || $sDirty) {
                $updatedCount++;
            }

            $this->info(" -> [BC {$doc->jenis_dokumen}] {$doc->nomor_aju}: " . ($res['status'] ?? 'OK') . " | ETA/ATA: " . ($resolvedDateYmd ?? '-') . ' (' . ($res['source'] ?? 'API') . ')');
        }

        $etaHighTodos = 0;
        if (!$dryRun) {
            $etaHighTodos = app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now());
        }

        $summary = [
            'total_checked' => $documents->count(),
            'updated' => $updatedCount,
            'live_hits' => $liveCount,
            'arrived' => $arrivedCount,
            'estimated_skipped' => $estimatedSkipped,
            'skipped' => $skippedCount,
            'failed' => $failedCount,
            'eta_high_todos' => $etaHighTodos,
            'dry_run' => $dryRun,
        ];

        Log::info('Cron ceisa:sync-released-eta selesai', $summary);
        $this->newLine();
        $this->info("Selesai! Diperiksa: {$documents->count()}, Diperbarui: {$updatedCount} (Live API: {$liveCount}, Sandar/Tiba: {$arrivedCount}, Skip Estimasi: {$estimatedSkipped}, Skip Kosong: {$skippedCount}, Gagal: {$failedCount}, To-Do ETA HIGH: {$etaHighTodos}).");

        return self::SUCCESS;
    }

    protected function recordDedupedEvent(string $shipmentId, string $currentStage, string $processCode, string $note): void
    {
        try {
            $alreadyLoggedToday = ShipmentEvent::where('shipment_id', $shipmentId)
                ->where('process_code', $processCode)
                ->whereDate('created_at', Carbon::today())
                ->exists();

            if ($alreadyLoggedToday) {
                return;
            }

            ShipmentEvent::create([
                'shipment_id' => $shipmentId,
                'process_code' => $processCode,
                'from_status' => $currentStage,
                'to_status' => $currentStage,
                'actor_id' => null,
                'note' => mb_substr($note, 0, 500),
                'created_at' => Carbon::now(),
            ]);
        } catch (\Throwable $e) {
            Log::warning('Gagal mencatat event cron ceisa:sync-released-eta: ' . $e->getMessage());
        }
    }
}

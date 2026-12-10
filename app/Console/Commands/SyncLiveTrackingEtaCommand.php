<?php

namespace App\Console\Commands;

use App\Models\Shipment;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Console\Command;

class SyncLiveTrackingEtaCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'tracking:sync-live-eta {--shipment= : ID atau nomor proyek pengapalan tertentu}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Deteksi otomatis realtime kedatangan (ETA & status sandar/ATA) kargo via Free Open APIs (OpenSky ADS-B & Marine AIS)';

    /**
     * Execute the console command.
     */
    public function handle(LiveRadarTrackingService $radarService): int
    {
        $this->info('Memulai sinkronisasi realtime kedatangan kargo via Free Radar APIs...');

        $query = Shipment::withoutGlobalScopes()
            ->with('shippingVendor')
            ->whereNull('closed_at')
            ->whereNull('actual_arrival_date')
            ->whereNotIn('status_tahap', ['COMPLETED', 'DELIVERED_POD'])
            ->where(function ($q) {
                $q->whereNotNull('nama_kapal')
                  ->orWhereNotNull('voyage_no')
                  ->orWhereNotNull('nomor_bl_awb');
            });

        $targetShipment = $this->option('shipment');
        if ($targetShipment) {
            $query->where(function ($q) use ($targetShipment) {
                $q->where('id', $targetShipment)
                  ->orWhere('project_no', $targetShipment);
            });
        }

        $shipments = $query->get();
        $this->info("Ditemukan {$shipments->count()} pengapalan aktif yang perlu dipantau.");

        $detectedCount = 0;
        $arrivedCount = 0;
        $defaultFreeDays = (int) (\App\Models\SystemSetting::get('demurrage_threshold_config', [])['default_free_time_days'] ?? 5);

        foreach ($shipments as $s) {
            $identifier = $s->project_no . ' (' . ($s->is_air_freight ? 'Air: ' . ($s->voyage_no ?: $s->nomor_bl_awb) : 'Sea: ' . ($s->nama_kapal ?: $s->voyage_no)) . ')';
            $this->line("Memeriksa {$identifier}...");

            try {
                $oldEta = $s->eta_date ? $s->eta_date->copy() : null;
                $res = $radarService->detectArrival($s);
                $s->refresh();

                $resolvedEta = $s->eta_date;
                if (!$resolvedEta && !empty($res['eta_date'])) {
                    $resolvedEta = \Carbon\Carbon::parse((string) $res['eta_date']);
                } elseif (!$resolvedEta && !empty($res['actual_arrival_date'])) {
                    $resolvedEta = \Carbon\Carbon::parse((string) $res['actual_arrival_date']);
                }

                if ($resolvedEta) {
                    $updates = ['eta_date' => $resolvedEta];
                    if ($s->free_time_expired_at && $oldEta) {
                        $freeDaysOffset = $oldEta->diffInDays($s->free_time_expired_at, false);
                        $updates['free_time_expired_at'] = $resolvedEta->copy()->addDays($freeDaysOffset);
                    } elseif (!$s->free_time_expired_at) {
                        $updates['free_time_expired_at'] = $resolvedEta->copy()->addDays($defaultFreeDays);
                    }
                    $s->update($updates);
                }

                $status = $res['status'] ?? 'OK';
                $eta = $res['eta_display'] ?? ($resolvedEta?->format('d/m/Y H:i') ?? '-');
                $source = $res['source'] ?? 'API';

                $this->info(" -> [{$status}] ETA/ATA: {$eta} (via {$source})");
                $detectedCount++;

                if (!empty($res['is_arrived'])) {
                    $arrivedCount++;
                    $this->warn(" -> Kargo telah terkonfirmasi SANDAR/TIBA (ATA)!");
                }
            } catch (\Throwable $e) {
                $this->error(" -> Gagal mendeteksi {$s->project_no}: " . $e->getMessage());
            }
        }

        $etaHighTodos = app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now());

        $this->newLine();
        $this->info("Selesai! {$detectedCount} pengapalan diperiksa ({$arrivedCount} terkonfirmasi tiba), {$etaHighTodos} To-Do ETA Alert HIGH disinkronkan.");

        return Command::SUCCESS;
    }
}

<?php

namespace App\Services\Shipment;

use App\Models\Shipment;
use App\Models\ShipmentStepLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class WorkflowStepKpiService
{
    /**
     * Definisi 11 Step Tim Dok (Drafter) sesuai SOP & KPI per step.
     *
     * @var array<int, array{number: int, code: string, title: string, target_minutes: int}>
     */
    public const DRAFTER_STEPS = [
        ['number' => 1,  'code' => 'DRAFTER_01_LEGAL_CUSTOMER',   'title' => 'Input Data Legal New Cust (NIB, NPWP, KTP, SK)', 'target_minutes' => 120],
        ['number' => 2,  'code' => 'DRAFTER_02_INPUT_GENERATE_PIB', 'title' => 'Input Data Impor & Generate PIB',               'target_minutes' => 240],
        ['number' => 3,  'code' => 'DRAFTER_03_CHECK_DRAFT',      'title' => 'Cek Hasil Generate PIB',                        'target_minutes' => 60],
        ['number' => 4,  'code' => 'DRAFTER_04_CLIENT_APPROVAL',  'title' => 'Kirim Approval ke Customer & Revisi (Email)',   'target_minutes' => 480],
        ['number' => 5,  'code' => 'DRAFTER_05_SUBMIT_CEISA',     'title' => 'Submit ke CEISA 4.0',                           'target_minutes' => 60],
        ['number' => 6,  'code' => 'DRAFTER_06_RECHECK_CEISA',    'title' => 'Cek Ulang Kesesuaian Hasil Submit CEISA',       'target_minutes' => 60],
        ['number' => 7,  'code' => 'DRAFTER_07_SUBMIT_PIB_FINAL', 'title' => 'Submit PIB Final',                              'target_minutes' => 60],
        ['number' => 8,  'code' => 'DRAFTER_08_BILLING_BPN',      'title' => 'Info Billing & Upload BPN ke Portal (Email)',   'target_minutes' => 480],
        ['number' => 9,  'code' => 'DRAFTER_09_CHANNEL_RESPONSE', 'title' => 'Respon Penjaluran Pabean',                      'target_minutes' => 120],
        ['number' => 10, 'code' => 'DRAFTER_10_DONE',             'title' => 'Done (Tim Dok Drafter)',                        'target_minutes' => 30],
        ['number' => 11, 'code' => 'DRAFTER_11_MONITOR_DOCS',     'title' => 'Pantau Proses & Upload Dokumen Tambahan / NPD', 'target_minutes' => 1440],
    ];

    /**
     * Definisi 9 Step Tim Dok (DO / Slim) sesuai SOP & KPI per step.
     *
     * @var array<int, array{number: int, code: string, title: string, target_minutes: int}>
     */
    public const DO_STEPS = [
        ['number' => 1, 'code' => 'DO_01_INTAKE_DRAFT',           'title' => 'Draft Impor & Data Customer Masuk',             'target_minutes' => 60],
        ['number' => 2, 'code' => 'DO_02_CHECK_SHIPPING_ACCOUNT', 'title' => 'Cek Akun Pelayaran Customer',                   'target_minutes' => 60],
        ['number' => 3, 'code' => 'DO_03_REQUEST_INV_DO',         'title' => 'Req Invoice DO ke Pelayaran (Push Email)',      'target_minutes' => 120],
        ['number' => 4, 'code' => 'DO_04_UPLOAD_INV_DO',          'title' => 'Download & Masukkan Invoice DO ke Sistem',      'target_minutes' => 240],
        ['number' => 5, 'code' => 'DO_05_REQUEST_PAYMENT',        'title' => 'Req Pembayaran DO (+ Attachment & Remark)',     'target_minutes' => 120],
        ['number' => 6, 'code' => 'DO_06_AWAIT_PAYMENT',          'title' => 'Menunggu Finance / Customer Membayar',          'target_minutes' => 480],
        ['number' => 7, 'code' => 'DO_07_UPLOAD_VALID_DO',        'title' => 'Upload Kembali Valid DO Resmi ke Sistem',       'target_minutes' => 120],
        ['number' => 8, 'code' => 'DO_08_DONE',                   'title' => 'Done (Tim DO)',                                 'target_minutes' => 30],
        ['number' => 9, 'code' => 'DO_09_MONITOR_EXTEND',         'title' => 'Pantau Proses & Req Perpanjang DO',             'target_minutes' => 1440],
    ];

    protected function isReady(): bool
    {
        return Schema::hasTable('shipment_step_logs');
    }

    /**
     * Pastikan 11 step DRAFTER dan 9 step DO tersedia untuk shipment.
     */
    public function ensureInitialized(Shipment $shipment): void
    {
        if (!$this->isReady()) {
            return;
        }

        $existing = ShipmentStepLog::where('shipment_id', $shipment->id)
            ->pluck('step_code')
            ->flip();

        $now = now();
        $rows = [];

        foreach ([
            ShipmentStepLog::TRACK_DRAFTER => self::DRAFTER_STEPS,
            ShipmentStepLog::TRACK_DO => self::DO_STEPS,
        ] as $track => $defs) {
            foreach ($defs as $def) {
                if ($existing->has($def['code'])) {
                    continue;
                }
                $rows[] = [
                    'id' => (string) Str::uuid(),
                    'shipment_id' => $shipment->id,
                    'track' => $track,
                    'step_number' => $def['number'],
                    'step_code' => $def['code'],
                    'step_title' => $def['title'],
                    'status' => ShipmentStepLog::STATUS_PENDING,
                    'actor_id' => $shipment->created_by_user_id,
                    'started_at' => null,
                    'completed_at' => null,
                    'target_sla_minutes' => $def['target_minutes'],
                    'duration_minutes' => null,
                    'sla_status' => null,
                    'revision_count' => 0,
                    'notes' => null,
                    'meta' => null,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (!empty($rows)) {
            ShipmentStepLog::insert($rows);
        }
    }

    public function startStep(
        Shipment $shipment,
        string $track,
        string $stepCode,
        ?string $actorId = null,
        ?string $note = null,
        string $status = ShipmentStepLog::STATUS_IN_PROGRESS
    ): ?ShipmentStepLog {
        if (!$this->isReady()) {
            return null;
        }

        $this->ensureInitialized($shipment);

        $log = ShipmentStepLog::where('shipment_id', $shipment->id)
            ->where('track', $track)
            ->where('step_code', $stepCode)
            ->first();

        if (!$log || $log->status === ShipmentStepLog::STATUS_COMPLETED) {
            return $log;
        }

        $updates = [
            'status' => $status,
            'started_at' => $log->started_at ?? now(),
        ];

        if ($actorId) {
            $updates['actor_id'] = $actorId;
        }
        if ($note !== null && $note !== '') {
            $updates['notes'] = $note;
        }

        $log->update($updates);

        return $log->fresh();
    }

    public function completeStep(
        Shipment $shipment,
        string $track,
        string $stepCode,
        ?string $actorId = null,
        ?string $note = null,
        bool $autoStartNext = true,
        ?array $meta = null
    ): ?ShipmentStepLog {
        if (!$this->isReady()) {
            return null;
        }

        $this->ensureInitialized($shipment);

        $log = ShipmentStepLog::where('shipment_id', $shipment->id)
            ->where('track', $track)
            ->where('step_code', $stepCode)
            ->first();

        if (!$log) {
            return null;
        }

        $now = now();
        $startedAt = $log->started_at;
        if (!$startedAt) {
            $prevCompletedAt = ShipmentStepLog::where('shipment_id', $shipment->id)
                ->where('track', $track)
                ->where('step_number', '<', $log->step_number)
                ->whereNotNull('completed_at')
                ->orderByDesc('step_number')
                ->value('completed_at');
            $startedAt = $prevCompletedAt ? \Carbon\Carbon::parse($prevCompletedAt) : $now;
        }
        $durationMinutes = max(0, (int) round($startedAt->diffInMinutes($now, true)));
        $targetMinutes = max(1, (int) $log->target_sla_minutes);

        $slaStatus = 'ON_TIME';
        if ($durationMinutes > $targetMinutes) {
            $slaStatus = 'LATE';
        } elseif ($durationMinutes >= (int) round($targetMinutes * 0.8)) {
            $slaStatus = 'WARNING';
        }

        $mergedMeta = array_merge(is_array($log->meta) ? $log->meta : [], $meta ?? []);

        $log->update([
            'status' => ShipmentStepLog::STATUS_COMPLETED,
            'actor_id' => $actorId ?? $log->actor_id ?? auth()->id(),
            'started_at' => $startedAt,
            'completed_at' => $now,
            'duration_minutes' => $durationMinutes,
            'sla_status' => $slaStatus,
            'notes' => $note ?? $log->notes,
            'meta' => !empty($mergedMeta) ? $mergedMeta : $log->meta,
        ]);

        if ($autoStartNext) {
            $next = ShipmentStepLog::where('shipment_id', $shipment->id)
                ->where('track', $track)
                ->where('step_number', $log->step_number + 1)
                ->first();

            if ($next && $next->status === ShipmentStepLog::STATUS_PENDING) {
                $next->update([
                    'status' => ShipmentStepLog::STATUS_IN_PROGRESS,
                    'started_at' => $now,
                ]);
            }
        }

        return $log->fresh();
    }

    public function incrementRevision(
        Shipment $shipment,
        string $track,
        string $stepCode,
        ?string $note = null,
        ?string $actorId = null,
        bool $reopenIfCompleted = true
    ): ?ShipmentStepLog {
        if (!$this->isReady()) {
            return null;
        }

        $this->ensureInitialized($shipment);

        $log = ShipmentStepLog::where('shipment_id', $shipment->id)
            ->where('track', $track)
            ->where('step_code', $stepCode)
            ->first();

        if (!$log) {
            return null;
        }

        $updates = [
            'revision_count' => ((int) $log->revision_count) + 1,
            'started_at' => $log->started_at ?? now(),
        ];

        if ($reopenIfCompleted && $log->status === ShipmentStepLog::STATUS_COMPLETED) {
            $updates['status'] = ShipmentStepLog::STATUS_IN_PROGRESS;
            $updates['completed_at'] = null;
        }
        if ($actorId) {
            $updates['actor_id'] = $actorId;
        }
        if ($note !== null && $note !== '') {
            $updates['notes'] = $note;
        }

        $log->update($updates);

        return $log->fresh();
    }

    /**
     * Hitung ringkasan & matriks KPI per step dan per staf untuk Dashboard/Report KPI.
     *
     * @return array<string, mixed>
     */
    public function calculateSummaryMetrics(
        ?string $dateFrom = null,
        ?string $dateTo = null,
        ?string $track = null,
        ?string $userId = null,
        ?string $shipmentId = null
    ): array {
        if (!$this->isReady()) {
            return [
                'overview' => [
                    'total_steps' => 0, 'completed' => 0, 'in_progress' => 0,
                    'on_time' => 0, 'warning' => 0, 'late' => 0,
                    'on_time_rate' => 0.0, 'avg_duration_minutes' => 0, 'total_revisions' => 0,
                ],
                'by_track' => ['DRAFTER' => [], 'DO' => []],
                'by_user' => [],
            ];
        }

        $query = ShipmentStepLog::with('actor')
            ->when($track && in_array($track, [ShipmentStepLog::TRACK_DRAFTER, ShipmentStepLog::TRACK_DO], true), fn ($q) => $q->where('track', $track))
            ->when($userId, fn ($q) => $q->where('actor_id', $userId))
            ->when($shipmentId, fn ($q) => $q->where('shipment_id', $shipmentId))
            ->when($dateFrom, fn ($q) => $q->whereDate('created_at', '>=', $dateFrom))
            ->when($dateTo, fn ($q) => $q->whereDate('created_at', '<=', $dateTo));

        $logs = $query->get();

        $completedLogs = $logs->where('status', ShipmentStepLog::STATUS_COMPLETED);
        $onTime = $completedLogs->where('sla_status', 'ON_TIME')->count();
        $warning = $completedLogs->where('sla_status', 'WARNING')->count();
        $late = $completedLogs->where('sla_status', 'LATE')->count();
        $completedCount = $completedLogs->count();

        $overview = [
            'total_steps' => $logs->count(),
            'completed' => $completedCount,
            'in_progress' => $logs->whereIn('status', [ShipmentStepLog::STATUS_IN_PROGRESS, ShipmentStepLog::STATUS_WAITING_EXTERNAL])->count(),
            'on_time' => $onTime,
            'warning' => $warning,
            'late' => $late,
            'on_time_rate' => $completedCount > 0 ? round((($onTime + $warning) / $completedCount) * 100, 1) : 100.0,
            'avg_duration_minutes' => $completedCount > 0 ? (int) round((float) $completedLogs->avg('duration_minutes')) : 0,
            'total_revisions' => (int) $logs->sum('revision_count'),
        ];

        $byTrack = [
            ShipmentStepLog::TRACK_DRAFTER => $this->aggregateTrackSteps($logs, ShipmentStepLog::TRACK_DRAFTER, self::DRAFTER_STEPS),
            ShipmentStepLog::TRACK_DO => $this->aggregateTrackSteps($logs, ShipmentStepLog::TRACK_DO, self::DO_STEPS),
        ];

        $userIds = $logs->pluck('actor_id')->filter()->unique()->values();
        $users = User::whereIn('id', $userIds)->get()->keyBy('id');

        $byUser = $logs->filter(fn ($l) => !empty($l->actor_id))
            ->groupBy('actor_id')
            ->map(function ($uLogs, $uid) use ($users) {
                $done = $uLogs->where('status', ShipmentStepLog::STATUS_COMPLETED);
                $doneCount = $done->count();
                $uOnTime = $done->whereIn('sla_status', ['ON_TIME', 'WARNING'])->count();
                $uLate = $done->where('sla_status', 'LATE')->count();
                $userModel = $users->get($uid);

                return [
                    'user_id' => $uid,
                    'user_name' => $userModel?->name ?? 'User',
                    'total_assigned' => $uLogs->count(),
                    'completed' => $doneCount,
                    'in_progress' => $uLogs->whereIn('status', [ShipmentStepLog::STATUS_IN_PROGRESS, ShipmentStepLog::STATUS_WAITING_EXTERNAL])->count(),
                    'on_time' => $uOnTime,
                    'late' => $uLate,
                    'on_time_rate' => $doneCount > 0 ? round(($uOnTime / $doneCount) * 100, 1) : 100.0,
                    'avg_duration_minutes' => $doneCount > 0 ? (int) round((float) $done->avg('duration_minutes')) : 0,
                    'total_revisions' => (int) $uLogs->sum('revision_count'),
                ];
            })
            ->sortByDesc('completed')
            ->values()
            ->all();

        return [
            'overview' => $overview,
            'by_track' => $byTrack,
            'by_user' => $byUser,
        ];
    }

    /**
     * @param \Illuminate\Support\Collection<int, ShipmentStepLog> $logs
     * @param array<int, array{number: int, code: string, title: string, target_minutes: int}> $definitions
     * @return array<int, array<string, mixed>>
     */
    protected function aggregateTrackSteps($logs, string $track, array $definitions): array
    {
        $trackLogs = $logs->where('track', $track)->groupBy('step_code');
        $rows = [];

        foreach ($definitions as $def) {
            $stepLogs = $trackLogs->get($def['code'], collect());
            $done = $stepLogs->where('status', ShipmentStepLog::STATUS_COMPLETED);
            $doneCount = $done->count();
            $onTime = $done->whereIn('sla_status', ['ON_TIME', 'WARNING'])->count();
            $late = $done->where('sla_status', 'LATE')->count();

            $rows[] = [
                'track' => $track,
                'step_number' => $def['number'],
                'step_code' => $def['code'],
                'step_title' => $def['title'],
                'target_sla_minutes' => $def['target_minutes'],
                'total_shipments' => $stepLogs->count(),
                'completed' => $doneCount,
                'in_progress' => $stepLogs->where('status', ShipmentStepLog::STATUS_IN_PROGRESS)->count(),
                'waiting_external' => $stepLogs->where('status', ShipmentStepLog::STATUS_WAITING_EXTERNAL)->count(),
                'pending' => $stepLogs->where('status', ShipmentStepLog::STATUS_PENDING)->count(),
                'on_time' => $onTime,
                'late' => $late,
                'on_time_rate' => $doneCount > 0 ? round(($onTime / $doneCount) * 100, 1) : 100.0,
                'avg_duration_minutes' => $doneCount > 0 ? (int) round((float) $done->avg('duration_minutes')) : 0,
                'max_duration_minutes' => $doneCount > 0 ? (int) ($done->max('duration_minutes') ?? 0) : 0,
                'total_revisions' => (int) $stepLogs->sum('revision_count'),
            ];
        }

        return $rows;
    }
}

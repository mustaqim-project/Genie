<?php

namespace App\Services\Tracking;

use App\Models\AttendanceLog;
use App\Models\Client;
use App\Models\Employee;
use App\Models\SalesmanLocationPing;
use App\Models\SalesOrder;
use App\Models\SalesTarget;
use App\Models\SalesVisit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class FieldTrackingService
{
    /**
     * Hitung jarak Haversine antara dua koordinat GPS (dalam meter).
     */
    public static function haversineMeters(float $lat1, float $lon1, float $lat2, float $lon2): float
    {
        $earthRadius = 6371000;
        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }

    /**
     * Tentukan mode presensi (OFFICE, CLIENT_SITE, FIELD) dan catat ping rute jika tim lapangan.
     */
    public function resolveFieldAttendanceMode(Employee $employee, float $lat, float $lng, bool $isWithinOfficeGeofence): array
    {
        if ($isWithinOfficeGeofence) {
            return ['mode' => 'OFFICE', 'client_id' => null];
        }

        if (!$employee->isFieldWorker()) {
            return ['mode' => 'OFFICE', 'client_id' => null];
        }

        // Cek apakah berada dalam radius 250m dari salah satu lokasi klien terdaftar
        $clients = Client::whereNotNull('latitude')->whereNotNull('longitude')->get(['id', 'latitude', 'longitude']);
        $nearestClientId = null;
        $nearestDist = 9999999;

        foreach ($clients as $client) {
            $dist = self::haversineMeters($lat, $lng, (float) $client->latitude, (float) $client->longitude);
            if ($dist < $nearestDist) {
                $nearestDist = $dist;
                $nearestClientId = $client->id;
            }
        }

        if ($nearestClientId && $nearestDist <= 250.0) {
            return ['mode' => 'CLIENT_SITE', 'client_id' => $nearestClientId];
        }

        return ['mode' => 'FIELD', 'client_id' => null];
    }

    /**
     * Catat ping lokasi saat tim lapangan melakukan Clock-In / Clock-Out.
     */
    public function recordAttendancePing(
        Employee $employee,
        string $kind,
        float $lat,
        float $lng,
        ?int $accuracyM = null,
        bool $isMock = false,
        ?string $clientId = null
    ): void {
        if (!$employee->user_id || !$employee->isFieldWorker()) {
            return;
        }

        SalesmanLocationPing::create([
            'sales_user_id' => $employee->user_id,
            'employee_id' => $employee->id,
            'latitude' => $lat,
            'longitude' => $lng,
            'accuracy_m' => $accuracyM,
            'is_mock_location' => $isMock,
            'activity_type' => $kind,
            'current_client_id' => $clientId,
            'recorded_at' => now(),
        ]);
    }

    /**
     * Daftar user tim sales / lapangan yang aktif untuk tracking.
     */
    public function getSalesTeamUsers(): Collection
    {
        $employeeUserIds = Employee::whereNotNull('user_id')
            ->where(function ($q) {
                $q->whereIn('work_mode', ['FIELD', 'HYBRID'])
                    ->orWhereIn('team', ['FIELD', 'SALES', 'TRAFFIC', 'DO']);
            })
            ->pluck('user_id')
            ->toArray();

        $visitUserIds = SalesVisit::distinct()->pluck('sales_user_id')->toArray();
        $targetUserIds = SalesTarget::distinct()->pluck('sales_user_id')->toArray();
        $pingUserIds = SalesmanLocationPing::distinct()->pluck('sales_user_id')->toArray();

        $allIds = array_values(array_unique(array_merge($employeeUserIds, $visitUserIds, $targetUserIds, $pingUserIds)));

        $users = User::whereIn('id', $allIds)->orderBy('name')->get();
        if ($users->isEmpty()) {
            $users = User::orderBy('name')->take(20)->get();
        }

        return $users;
    }

    /**
     * Data real-time posisi terakhir setiap salesman hari ini.
     */
    public function getLiveSalesmenStatus(?string $date = null): Collection
    {
        $targetDate = $date ? Carbon::parse($date)->toDateString() : now()->toDateString();
        $salesUsers = $this->getSalesTeamUsers();
        $employeesByUser = Employee::whereIn('user_id', $salesUsers->pluck('id'))->get()->keyBy('user_id');

        return $salesUsers->map(function (User $user) use ($targetDate, $employeesByUser) {
            $employee = $employeesByUser->get($user->id);

            $latestPing = SalesmanLocationPing::with('currentClient')
                ->where('sales_user_id', $user->id)
                ->whereDate('recorded_at', $targetDate)
                ->latest('recorded_at')
                ->first();

            $activeVisit = SalesVisit::with('client')
                ->where('sales_user_id', $user->id)
                ->whereDate('check_in_time', $targetDate)
                ->whereNull('check_out_time')
                ->latest('check_in_time')
                ->first();

            $latestVisit = SalesVisit::with('client')
                ->where('sales_user_id', $user->id)
                ->whereDate('check_in_time', $targetDate)
                ->latest('check_in_time')
                ->first();

            $clockIn = $employee
                ? AttendanceLog::where('employee_id', $employee->id)
                    ->whereDate('at', $targetDate)
                    ->where('kind', 'CLOCK_IN')
                    ->latest('at')
                    ->first()
                : null;

            $lat = $latestPing?->latitude ?? ($latestVisit ? (float) $latestVisit->latitude : $clockIn?->lat);
            $lng = $latestPing?->longitude ?? ($latestVisit ? (float) $latestVisit->longitude : $clockIn?->lng);
            $lastSeenAt = $latestPing?->recorded_at ?? $latestVisit?->check_in_time ?? $clockIn?->at;

            $status = 'OFFLINE';
            if ($activeVisit) {
                $status = 'AT_CLIENT';
            } elseif ($latestPing && $latestPing->recorded_at->diffInMinutes(now()) <= 30 && $targetDate === now()->toDateString()) {
                $status = $latestPing->activity_type === 'IDLE' ? 'IDLE' : 'ACTIVE';
            } elseif ($clockIn) {
                $status = 'CHECKED_IN';
            }

            $visitsToday = SalesVisit::where('sales_user_id', $user->id)
                ->whereDate('check_in_time', $targetDate)
                ->count();

            $dealsToday = SalesVisit::where('sales_user_id', $user->id)
                ->whereDate('check_in_time', $targetDate)
                ->where('result_status', 'DEAL_CLOSE')
                ->count();

            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'team' => $employee?->team ?? 'SALES',
                'work_mode' => $employee?->work_mode ?? 'FIELD',
                'status' => $status,
                'latitude' => $lat,
                'longitude' => $lng,
                'accuracy_m' => $latestPing?->accuracy_m ?? $clockIn?->accuracy_m,
                'speed_kmh' => $latestPing?->speed_kmh,
                'battery_level' => $latestPing?->battery_level,
                'is_mock_location' => (bool) ($latestPing?->is_mock_location ?? $clockIn?->is_mock_location ?? false),
                'last_seen_at' => $lastSeenAt?->toIso8601String(),
                'last_seen_human' => $lastSeenAt ? $lastSeenAt->format('H:i') : '-',
                'active_client' => $activeVisit?->client?->name ?? $latestPing?->currentClient?->name,
                'clock_in_at' => $clockIn?->at?->format('H:i'),
                'attendance_mode' => $clockIn?->attendance_mode,
                'visits_today' => $visitsToday,
                'deals_today' => $dealsToday,
            ];
        });
    }

    /**
     * Rute harian & riwayat kunjungan terurut untuk 1 salesman pada tanggal tertentu.
     */
    public function getDailyRoute(string $salesUserId, string $date): array
    {
        $user = User::findOrFail($salesUserId);
        $employee = Employee::where('user_id', $salesUserId)->first();

        $pings = SalesmanLocationPing::with('currentClient')
            ->where('sales_user_id', $salesUserId)
            ->whereDate('recorded_at', $date)
            ->orderBy('recorded_at')
            ->get();

        $visits = SalesVisit::with('client')
            ->where('sales_user_id', $salesUserId)
            ->whereDate('check_in_time', $date)
            ->orderBy('check_in_time')
            ->get();

        $attendances = $employee
            ? AttendanceLog::where('employee_id', $employee->id)
                ->whereDate('at', $date)
                ->orderBy('at')
                ->get()
            : collect();

        // Gabungkan semua titik koordinat kronologis untuk polyline & kalkulasi jarak tempuh
        $waypoints = collect();

        foreach ($attendances as $att) {
            if ($att->lat && $att->lng) {
                $waypoints->push([
                    'time' => $att->at->format('H:i:s'),
                    'timestamp' => $att->at->timestamp,
                    'type' => $att->kind,
                    'label' => $att->kind === 'CLOCK_IN' ? 'Absen Masuk (' . ($att->attendance_mode ?? 'FIELD') . ')' : 'Absen Pulang',
                    'lat' => (float) $att->lat,
                    'lng' => (float) $att->lng,
                    'detail' => $att->notes,
                ]);
            }
        }

        foreach ($pings as $ping) {
            $waypoints->push([
                'time' => $ping->recorded_at->format('H:i:s'),
                'timestamp' => $ping->recorded_at->timestamp,
                'type' => 'PING_' . $ping->activity_type,
                'label' => $ping->currentClient?->name ? 'Di ' . $ping->currentClient->name : 'GPS Ping (' . $ping->activity_type . ')',
                'lat' => (float) $ping->latitude,
                'lng' => (float) $ping->longitude,
                'detail' => $ping->speed_kmh ? "{$ping->speed_kmh} km/h" : null,
            ]);
        }

        foreach ($visits as $visit) {
            $waypoints->push([
                'time' => $visit->check_in_time->format('H:i:s'),
                'timestamp' => $visit->check_in_time->timestamp,
                'type' => 'VISIT_CHECK_IN',
                'label' => 'Kunjungan: ' . ($visit->client?->name ?? 'Klien'),
                'lat' => (float) $visit->latitude,
                'lng' => (float) $visit->longitude,
                'detail' => $visit->result_status . ($visit->is_out_of_radius ? ' [Luar Radius]' : ' [Valid]'),
            ]);
        }

        $sorted = $waypoints->sortBy('timestamp')->values();

        // Hitung total jarak tempuh (km) antar titik berurutan
        $totalDistanceMeters = 0.0;
        for ($i = 1; $i < $sorted->count(); $i++) {
            $prev = $sorted[$i - 1];
            $curr = $sorted[$i];
            $dist = self::haversineMeters($prev['lat'], $prev['lng'], $curr['lat'], $curr['lng']);
            // Filter noise GPS < 10m
            if ($dist >= 10.0) {
                $totalDistanceMeters += $dist;
            }
        }

        return [
            'user' => ['id' => $user->id, 'name' => $user->name],
            'date' => $date,
            'waypoints' => $sorted,
            'visits' => $visits,
            'total_distance_km' => round($totalDistanceMeters / 1000, 2),
            'total_visits' => $visits->count(),
            'total_duration_minutes' => (int) $visits->sum('duration_minutes'),
        ];
    }

    /**
     * Rekap Target & Pencapaian per Salesman untuk periode (tahun/bulan).
     */
    public function getTargetsAndAchievements(int $year, int $month): Collection
    {
        $salesUsers = $this->getSalesTeamUsers();
        $targets = SalesTarget::where('period_year', $year)
            ->where('period_month', $month)
            ->get()
            ->keyBy('sales_user_id');

        $startOfMonth = Carbon::create($year, $month, 1)->startOfMonth();
        $endOfMonth = $startOfMonth->copy()->endOfMonth();

        return $salesUsers->map(function (User $user) use ($targets, $startOfMonth, $endOfMonth) {
            $target = $targets->get($user->id);

            $visitsQuery = SalesVisit::where('sales_user_id', $user->id)
                ->whereBetween('check_in_time', [$startOfMonth, $endOfMonth]);

            $actualVisits = (clone $visitsQuery)->count();
            $actualDeals = (clone $visitsQuery)->where('result_status', 'DEAL_CLOSE')->count();
            $visitRevenue = (float) (clone $visitsQuery)->where('result_status', 'DEAL_CLOSE')->sum('deal_value_idr');

            $orderRevenue = (float) SalesOrder::where('created_by_user_id', $user->id)
                ->whereIn('status', ['CONFIRMED', 'CONVERTED_TO_SHIPMENT'])
                ->whereBetween('order_date', [$startOfMonth->toDateString(), $endOfMonth->toDateString()])
                ->sum('total_amount_idr');

            $actualRevenue = max($orderRevenue, $visitRevenue);
            $actualNewClients = (clone $visitsQuery)->distinct('client_id')->count('client_id');

            $targetRev = (float) ($target?->target_revenue_idr ?? 0);
            $targetVisits = (int) ($target?->target_visits ?? 0);
            $targetDeals = (int) ($target?->target_deals ?? 0);
            $targetNewClients = (int) ($target?->target_new_clients ?? 0);

            $revPct = $targetRev > 0 ? min(150, round(($actualRevenue / $targetRev) * 100, 1)) : ($actualRevenue > 0 ? 100.0 : 0.0);
            $visitPct = $targetVisits > 0 ? min(150, round(($actualVisits / $targetVisits) * 100, 1)) : ($actualVisits > 0 ? 100.0 : 0.0);
            $dealPct = $targetDeals > 0 ? min(150, round(($actualDeals / $targetDeals) * 100, 1)) : ($actualDeals > 0 ? 100.0 : 0.0);

            return [
                'sales_user_id' => $user->id,
                'name' => $user->name,
                'target_id' => $target?->id,
                'target_revenue_idr' => $targetRev,
                'actual_revenue_idr' => $actualRevenue,
                'revenue_pct' => $revPct,
                'target_visits' => $targetVisits,
                'actual_visits' => $actualVisits,
                'visits_pct' => $visitPct,
                'target_deals' => $targetDeals,
                'actual_deals' => $actualDeals,
                'deals_pct' => $dealPct,
                'target_new_clients' => $targetNewClients,
                'actual_new_clients' => $actualNewClients,
                'conversion_rate' => $actualVisits > 0 ? round(($actualDeals / $actualVisits) * 100, 1) : 0.0,
                'notes' => $target?->notes,
            ];
        })->sortByDesc('actual_revenue_idr')->values();
    }

    /**
     * Laporan Aktivitas Tim Lapangan (gabungan Absensi + Kunjungan + Deal + Jarak) dalam rentang tanggal.
     */
    public function getFieldActivityReport(string $startDate, string $endDate, ?string $salesUserId = null): Collection
    {
        $salesUsers = $this->getSalesTeamUsers();
        if ($salesUserId) {
            $salesUsers = $salesUsers->where('id', $salesUserId)->values();
        }

        $start = Carbon::parse($startDate)->startOfDay();
        $end = Carbon::parse($endDate)->endOfDay();
        $employeesByUser = Employee::whereIn('user_id', $salesUsers->pluck('id'))->get()->keyBy('user_id');

        return $salesUsers->map(function (User $user) use ($start, $end, $employeesByUser) {
            $employee = $employeesByUser->get($user->id);

            $visits = SalesVisit::where('sales_user_id', $user->id)
                ->whereBetween('check_in_time', [$start, $end])
                ->orderBy('check_in_time')
                ->get();

            $attendanceDays = 0;
            $fieldAttendanceDays = 0;
            if ($employee) {
                $clockIns = AttendanceLog::where('employee_id', $employee->id)
                    ->where('kind', 'CLOCK_IN')
                    ->whereBetween('at', [$start, $end])
                    ->get();
                $attendanceDays = $clockIns->groupBy(fn ($l) => $l->at->toDateString())->count();
                $fieldAttendanceDays = $clockIns->whereIn('attendance_mode', ['FIELD', 'CLIENT_SITE'])
                    ->groupBy(fn ($l) => $l->at->toDateString())
                    ->count();
            }

            $totalVisits = $visits->count();
            $completedVisits = $visits->whereNotNull('check_out_time')->count();
            $outOfRadiusVisits = $visits->where('is_out_of_radius', true)->count();
            $dealsClosed = $visits->where('result_status', 'DEAL_CLOSE')->count();
            $dealValue = (float) $visits->where('result_status', 'DEAL_CLOSE')->sum('deal_value_idr');
            $avgDuration = $completedVisits > 0
                ? round($visits->whereNotNull('duration_minutes')->avg('duration_minutes') ?? 0, 1)
                : 0;

            return [
                'sales_user_id' => $user->id,
                'name' => $user->name,
                'team' => $employee?->team ?? 'SALES',
                'work_mode' => $employee?->work_mode ?? 'FIELD',
                'attendance_days' => $attendanceDays,
                'field_attendance_days' => $fieldAttendanceDays,
                'total_visits' => $totalVisits,
                'completed_visits' => $completedVisits,
                'out_of_radius_visits' => $outOfRadiusVisits,
                'deals_closed' => $dealsClosed,
                'deal_value_idr' => $dealValue,
                'avg_duration_minutes' => $avgDuration,
                'conversion_rate' => $totalVisits > 0 ? round(($dealsClosed / $totalVisits) * 100, 1) : 0.0,
            ];
        });
    }
}

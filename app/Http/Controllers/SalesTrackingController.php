<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Employee;
use App\Models\SalesmanLocationPing;
use App\Models\SalesTarget;
use App\Services\Tracking\FieldTrackingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class SalesTrackingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view|crm.visit.manage', only: ['index', 'liveData', 'routeData', 'exportReport']),
            new Middleware('permission:crm.visit.manage|crm.deal', only: ['pingLocation']),
            new Middleware('permission:crm.visit.manage|crm.manage', only: ['storeTarget']),
        ];
    }

    /**
     * Enterprise Salesman Tracking Command Center
     */
    public function index(Request $request, FieldTrackingService $trackingService)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.view', 'crm.visit.manage'])),
            403
        );

        $user = auth()->user();
        $isManager = $user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR']) || $user->hasPermission('crm.manage');

        $tab = $request->get('tab', 'live');
        $date = $request->get('date', now()->toDateString());
        $startDate = $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = $request->get('end_date', now()->toDateString());
        $year = (int) $request->get('year', now()->year);
        $month = (int) $request->get('month', now()->month);

        $salesTeam = $isManager
            ? $trackingService->getSalesTeamUsers()
            : $trackingService->getSalesTeamUsers()->where('id', $user->id)->values();
        $selectedSalesId = $isManager
            ? $request->get('sales_user_id', $salesTeam->first()?->id)
            : $user->id;

        $liveSalesmen = $trackingService->getLiveSalesmenStatus($date);
        if (!$isManager) {
            $liveSalesmen = $liveSalesmen->where('user_id', $user->id)->values();
        }
        $dailyRoute = $selectedSalesId
            ? $trackingService->getDailyRoute($selectedSalesId, $date)
            : ['user' => null, 'date' => $date, 'waypoints' => collect(), 'visits' => collect(), 'total_distance_km' => 0, 'total_visits' => 0, 'total_duration_minutes' => 0];

        $targetsData = $trackingService->getTargetsAndAchievements($year, $month);
        if (!$isManager) {
            $targetsData = $targetsData->where('user_id', $user->id)->values();
        }
        $reportSalesId = $isManager ? $request->get('report_sales_id') : $user->id;
        $activityReport = $trackingService->getFieldActivityReport($startDate, $endDate, $reportSalesId);
        $clients = Client::whereNotNull('latitude')->whereNotNull('longitude')->get(['id', 'name', 'latitude', 'longitude']);

        $kpis = [
            'active_field' => $liveSalesmen->whereIn('status', ['ACTIVE', 'AT_CLIENT', 'CHECKED_IN'])->count(),
            'at_client' => $liveSalesmen->where('status', 'AT_CLIENT')->count(),
            'total_salesmen' => $liveSalesmen->count(),
            'visits_today' => $liveSalesmen->sum('visits_today'),
            'deals_today' => $liveSalesmen->sum('deals_today'),
            'mock_alerts' => $liveSalesmen->where('is_mock_location', true)->count(),
            'total_target_revenue' => $targetsData->sum('target_revenue_idr'),
            'total_actual_revenue' => $targetsData->sum('actual_revenue_idr'),
        ];

        return view('crm.sales_tracking_index', compact(
            'tab',
            'date',
            'startDate',
            'endDate',
            'year',
            'month',
            'salesTeam',
            'selectedSalesId',
            'liveSalesmen',
            'dailyRoute',
            'targetsData',
            'activityReport',
            'clients',
            'kpis'
        ));
    }

    /**
     * Endpoint Real-Time GPS Heartbeat / Ping dari perangkat salesman lapangan.
     */
    public function pingLocation(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.visit.manage', 'crm.deal'])),
            403
        );

        $validated = $request->validate([
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'speed_kmh' => 'nullable|numeric|min:0|max:400',
            'heading' => 'nullable|integer|min:0|max:360',
            'battery_level' => 'nullable|integer|min:0|max:100',
            'is_mock_location' => 'nullable|boolean',
            'activity_type' => 'nullable|in:IDLE,MOVING,AT_CLIENT',
            'current_client_id' => 'nullable|uuid|exists:clients,id',
        ]);

        $user = auth()->user();
        $employee = Employee::where('user_id', $user->id)->first();

        $ping = SalesmanLocationPing::create([
            'sales_user_id' => $user->id,
            'employee_id' => $employee?->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'accuracy_m' => $validated['accuracy_m'] ?? null,
            'speed_kmh' => $validated['speed_kmh'] ?? null,
            'heading' => $validated['heading'] ?? null,
            'battery_level' => $validated['battery_level'] ?? null,
            'is_mock_location' => (bool) ($validated['is_mock_location'] ?? false),
            'activity_type' => $validated['activity_type'] ?? 'MOVING',
            'current_client_id' => $validated['current_client_id'] ?? null,
            'recorded_at' => now(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Lokasi real-time berhasil diperbarui.',
            'ping' => $ping,
        ]);
    }

    /**
     * JSON API untuk auto-refresh Live Radar Map.
     */
    public function liveData(Request $request, FieldTrackingService $trackingService)
    {
        Gate::authorize('crm.view');
        $date = $request->get('date', now()->toDateString());
        $user = auth()->user();
        $isManager = $user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR']) || $user->hasPermission('crm.manage');
        $salesmen = $trackingService->getLiveSalesmenStatus($date);
        if (!$isManager) {
            $salesmen = $salesmen->where('user_id', $user->id);
        }

        return response()->json([
            'success' => true,
            'updated_at' => now()->format('H:i:s'),
            'salesmen' => $salesmen->values(),
        ]);
    }

    /**
     * JSON API untuk memuat rute harian & timeline kunjungan salesman.
     */
    public function routeData(Request $request, FieldTrackingService $trackingService)
    {
        Gate::authorize('crm.view');

        $validated = $request->validate([
            'sales_user_id' => 'required|uuid|exists:users,id',
            'date' => 'required|date',
        ]);

        $user = auth()->user();
        $isManager = $user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR']) || $user->hasPermission('crm.manage');
        if (!$isManager && (string) $validated['sales_user_id'] !== (string) $user->id) {
            abort(403, 'Akses ditolak: Anda hanya dapat melihat rute harian milik Anda sendiri.');
        }

        return response()->json([
            'success' => true,
            'route' => $trackingService->getDailyRoute($validated['sales_user_id'], $validated['date']),
        ]);
    }

    /**
     * Simpan / Perbarui Target Bulanan per Salesman.
     */
    public function storeTarget(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.visit.manage', 'crm.manage'])),
            403
        );

        $validated = $request->validate([
            'sales_user_id' => 'required|uuid|exists:users,id',
            'period_year' => 'required|integer|min:2024|max:2035',
            'period_month' => 'required|integer|min:1|max:12',
            'target_revenue_idr' => 'required|numeric|min:0',
            'target_visits' => 'required|integer|min:0',
            'target_new_clients' => 'nullable|integer|min:0',
            'target_deals' => 'required|integer|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        SalesTarget::updateOrCreate(
            [
                'sales_user_id' => $validated['sales_user_id'],
                'period_year' => $validated['period_year'],
                'period_month' => $validated['period_month'],
            ],
            [
                'target_revenue_idr' => $validated['target_revenue_idr'],
                'target_visits' => $validated['target_visits'],
                'target_new_clients' => $validated['target_new_clients'] ?? 0,
                'target_deals' => $validated['target_deals'],
                'notes' => $validated['notes'] ?? null,
                'created_by' => auth()->id(),
            ]
        );

        return redirect()->route('crm.sales-tracking.index', [
            'tab' => 'targets',
            'year' => $validated['period_year'],
            'month' => $validated['period_month'],
        ])->with('success', 'Target salesman berhasil disimpan.');
    }

    /**
     * Ekspor Laporan Aktivitas Tim Lapangan ke CSV (kompatibel Excel).
     */
    public function exportReport(Request $request, FieldTrackingService $trackingService)
    {
        Gate::authorize('crm.view');

        $user = auth()->user();
        $isManager = $user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR']) || $user->hasPermission('crm.manage');

        $startDate = (string) $request->get('start_date', now()->startOfMonth()->toDateString());
        $endDate = (string) $request->get('end_date', now()->toDateString());
        $reportSalesId = $isManager ? $request->get('report_sales_id') : $user->id;
        $rows = $trackingService->getFieldActivityReport($startDate, $endDate, $reportSalesId);

        $filename = \App\Services\Security\CsvSanitizer::sanitizeFilename("laporan-aktivitas-tim-lapangan_{$startDate}_sd_{$endDate}.csv");

        return response()->streamDownload(function () use ($rows, $startDate, $endDate) {
            $handle = fopen('php://output', 'w');
            // UTF-8 BOM agar Excel membaca karakter dengan benar
            fwrite($handle, "\xEF\xBB\xBF");
            fputcsv($handle, \App\Services\Security\CsvSanitizer::escapeRow(['Laporan Aktivitas Tim Lapangan', "Periode: {$startDate} s/d {$endDate}"]));
            fputcsv($handle, [
                'Nama Salesman',
                'Tim',
                'Mode Kerja',
                'Hari Hadir',
                'Hari Absen Lapangan',
                'Total Kunjungan',
                'Kunjungan Selesai',
                'Luar Radius (>200m)',
                'Deal Closed',
                'Nilai Deal (IDR)',
                'Rata-rata Durasi (Menit)',
                'Conversion Rate (%)',
            ]);

            foreach ($rows as $row) {
                fputcsv($handle, \App\Services\Security\CsvSanitizer::escapeRow([
                    $row['name'],
                    $row['team'],
                    $row['work_mode'],
                    $row['attendance_days'],
                    $row['field_attendance_days'],
                    $row['total_visits'],
                    $row['completed_visits'],
                    $row['out_of_radius_visits'],
                    $row['deals_closed'],
                    $row['deal_value_idr'],
                    $row['avg_duration_minutes'],
                    $row['conversion_rate'],
                ]));
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
        ]);
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\SalesTarget;
use App\Services\Tracking\FieldTrackingService;

class SalesTrackingManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'sales_tracking_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Salesman Tracking Enterprise: lacak lokasi real-time, rute harian salesman, target & pencapaian, laporan aktivitas tim lapangan, serta atur target bulanan.';
    }

    public function getCategory(): string
    {
        return 'CRM & Sales Tracking';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['live_status', 'daily_route', 'targets_summary', 'activity_report', 'set_target'],
                    'description' => 'Aksi yang dijalankan pada modul Salesman Tracking.',
                ],
                'sales_user_id' => ['type' => 'string', 'description' => 'UUID user salesman (untuk daily_route / set_target).'],
                'date' => ['type' => 'string', 'description' => 'Tanggal YYYY-MM-DD (default hari ini).'],
                'start_date' => ['type' => 'string', 'description' => 'Tanggal awal laporan aktivitas YYYY-MM-DD.'],
                'end_date' => ['type' => 'string', 'description' => 'Tanggal akhir laporan aktivitas YYYY-MM-DD.'],
                'year' => ['type' => 'integer', 'description' => 'Tahun target/pencapaian.'],
                'month' => ['type' => 'integer', 'description' => 'Bulan target/pencapaian (1-12).'],
                'target_revenue_idr' => ['type' => 'number', 'description' => 'Target omzet bulanan (IDR).'],
                'target_visits' => ['type' => 'integer', 'description' => 'Target jumlah kunjungan bulanan.'],
                'target_deals' => ['type' => 'integer', 'description' => 'Target jumlah deal closed.'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'live_status');
        $service = app(FieldTrackingService::class);
        $user = auth()->user();
        $isSalesManager = $user && ($user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR', 'R-ADM']) || $user->hasPermission('crm.manage'));

        if ($action === 'live_status') {
            $date = (string) ($arguments['date'] ?? now()->toDateString());
            $salesmen = $service->getLiveSalesmenStatus($date);
            if ($user && !$isSalesManager) {
                $salesmen = $salesmen->where('user_id', $user->id);
            }
            return ['success' => true, 'date' => $date, 'salesmen' => $salesmen->values()->toArray()];
        }

        if ($action === 'daily_route') {
            $userId = (string) ($arguments['sales_user_id'] ?? '');
            if ($userId === '') {
                return ['success' => false, 'message' => 'sales_user_id wajib diisi untuk daily_route.'];
            }
            if ($user && !$isSalesManager && $userId !== (string) $user->id) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Anda hanya dapat melihat rute harian milik Anda sendiri.');
            }
            $date = (string) ($arguments['date'] ?? now()->toDateString());
            return ['success' => true, 'route' => $service->getDailyRoute($userId, $date)];
        }

        if ($action === 'targets_summary') {
            $year = (int) ($arguments['year'] ?? now()->year);
            $month = (int) ($arguments['month'] ?? now()->month);
            $targets = $service->getTargetsAndAchievements($year, $month);
            if ($user && !$isSalesManager) {
                $targets = $targets->where('user_id', $user->id)->values();
            }
            return ['success' => true, 'year' => $year, 'month' => $month, 'targets' => $targets->toArray()];
        }

        if ($action === 'activity_report') {
            $start = (string) ($arguments['start_date'] ?? now()->startOfMonth()->toDateString());
            $end = (string) ($arguments['end_date'] ?? now()->toDateString());
            $salesUserId = ($user && !$isSalesManager) ? $user->id : ($arguments['sales_user_id'] ?? null);
            return ['success' => true, 'start_date' => $start, 'end_date' => $end, 'report' => $service->getFieldActivityReport($start, $end, $salesUserId)->toArray()];
        }

        if ($action === 'set_target') {
            if (!$isSalesManager) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Hanya Manager/CRM Admin yang dapat menetapkan target sales.');
            }
            $userId = (string) ($arguments['sales_user_id'] ?? '');
            if ($userId === '') {
                return ['success' => false, 'message' => 'sales_user_id wajib diisi untuk set_target.'];
            }
            $target = SalesTarget::updateOrCreate(
                [
                    'sales_user_id' => $userId,
                    'period_year' => (int) ($arguments['year'] ?? now()->year),
                    'period_month' => (int) ($arguments['month'] ?? now()->month),
                ],
                [
                    'target_revenue_idr' => (float) ($arguments['target_revenue_idr'] ?? 0),
                    'target_visits' => (int) ($arguments['target_visits'] ?? 0),
                    'target_deals' => (int) ($arguments['target_deals'] ?? 0),
                    'created_by' => auth()->id(),
                ]
            );
            return ['success' => true, 'target' => $target->toArray()];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}

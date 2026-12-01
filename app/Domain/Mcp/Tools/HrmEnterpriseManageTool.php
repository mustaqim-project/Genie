<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Services\Hrm\EnterpriseHrmService;

class HrmEnterpriseManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'hrm_enterprise_manage';
    }

    public function getDescription(): string
    {
        return 'Analitik SDM Enterprise: distribusi pegawai kantor vs lapangan, kepatuhan biometrik UU PDP, kontrak akan berakhir, serta rekapitulasi absensi/lembur/cuti bulanan.';
    }

    public function getCategory(): string
    {
        return 'SDM & Kepegawaian (HRM)';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['workforce_analytics', 'monthly_recap'],
                    'description' => 'Aksi analitik atau rekap bulanan HRM.',
                ],
                'year' => ['type' => 'integer', 'description' => 'Tahun rekap (default tahun ini).'],
                'month' => ['type' => 'integer', 'description' => 'Bulan rekap 1-12 (default bulan ini).'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'workforce_analytics');
        $service = app(EnterpriseHrmService::class);

        if ($action === 'workforce_analytics') {
            return ['success' => true, 'analytics' => $service->getWorkforceAnalytics()];
        }

        if ($action === 'monthly_recap') {
            $year = (int) ($arguments['year'] ?? now()->year);
            $month = (int) ($arguments['month'] ?? now()->month);
            return ['success' => true, 'year' => $year, 'month' => $month, 'recap' => $service->getMonthlyAttendanceRecap($year, $month)->toArray()];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}

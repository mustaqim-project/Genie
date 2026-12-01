<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Services\Accounting\EnterpriseFinanceService;
use Carbon\Carbon;

class AccountingReportsTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'accounting_reports';
    }

    public function getDescription(): string
    {
        return 'Laporan Akuntansi & Keuangan Enterprise: Neraca Saldo (Trial Balance), Aging Piutang Usaha (AR Aging), dan Aging Hutang Vendor (AP Aging).';
    }

    public function getCategory(): string
    {
        return 'Akuntansi & Pajak';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'report' => [
                    'type' => 'string',
                    'enum' => ['trial_balance', 'ar_aging', 'ap_aging'],
                    'description' => 'Jenis laporan akuntansi/keuangan.',
                ],
                'date_from' => ['type' => 'string', 'description' => 'Tanggal awal (YYYY-MM-DD).'],
                'date_to' => ['type' => 'string', 'description' => 'Tanggal akhir / cut-off (YYYY-MM-DD).'],
            ],
            'required' => ['report'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $report = (string) ($arguments['report'] ?? 'trial_balance');
        $service = app(EnterpriseFinanceService::class);
        $dateFrom = !empty($arguments['date_from']) ? Carbon::parse((string) $arguments['date_from'])->startOfDay() : now()->startOfYear();
        $dateTo = !empty($arguments['date_to']) ? Carbon::parse((string) $arguments['date_to'])->endOfDay() : now()->endOfDay();

        return match ($report) {
            'trial_balance' => ['success' => true, 'trial_balance' => $service->getTrialBalance($dateFrom, $dateTo)],
            'ar_aging' => ['success' => true, 'ar_aging' => $service->getArAgingSchedule($dateTo)],
            'ap_aging' => ['success' => true, 'ap_aging' => $service->getApAgingSchedule($dateTo)],
            default => ['success' => false, 'message' => "Laporan '{$report}' tidak dikenali."],
        };
    }
}

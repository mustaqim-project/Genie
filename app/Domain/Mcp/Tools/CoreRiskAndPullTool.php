<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Shipment;
use App\Services\Shipment\EnterpriseCoreService;

class CoreRiskAndPullTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'core_risk_and_pull';
    }

    public function getDescription(): string
    {
        return 'Kelola Core Bisnis Fleksibel: daftar sumber data sistem (Sales Order/Quotation/Clone), tarik data ke proyek baru, evaluasi risk management shipment, dan lanjutkan ke tahap berikutnya.';
    }

    public function getCategory(): string
    {
        return 'Operasional Pengapalan & Risiko';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['system_sources', 'pull_from_source', 'assess_risk', 'advance_stage'],
                    'description' => 'Aksi Core Bisnis.',
                ],
                'shipment_id' => ['type' => 'string', 'description' => 'UUID shipment (untuk assess_risk / advance_stage).'],
                'source_type' => ['type' => 'string', 'enum' => ['sales_order', 'quotation', 'shipment']],
                'source_id' => ['type' => 'string', 'description' => 'UUID sumber data (Sales Order, Quotation, atau Shipment template).'],
                'bl_number' => ['type' => 'string', 'description' => 'Nomor B/L / AWB baru.'],
                'type' => ['type' => 'string', 'enum' => ['IMPORT', 'EXPORT']],
                'target_stage' => ['type' => 'string', 'description' => 'Tahap tujuan (opsional, default tahap berikutnya).'],
                'override_reason' => ['type' => 'string', 'description' => 'Alasan tertulis jika ada gate risiko CRITICAL.'],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'system_sources');
        $service = app(EnterpriseCoreService::class);

        if ($action === 'system_sources') {
            return ['success' => true, 'sources' => $service->getSystemPullSources()];
        }

        if ($action === 'pull_from_source') {
            $shipment = $service->createShipmentFromSystemSource(
                (string) ($arguments['source_type'] ?? ''),
                (string) ($arguments['source_id'] ?? ''),
                (string) ($arguments['bl_number'] ?? ''),
                (string) ($arguments['type'] ?? 'IMPORT')
            );
            return ['success' => true, 'shipment' => $shipment->toArray()];
        }

        if ($action === 'assess_risk') {
            $shipment = Shipment::findOrFail((string) ($arguments['shipment_id'] ?? ''));
            return ['success' => true, 'risk' => $service->assessShipmentRisk($shipment)];
        }

        if ($action === 'advance_stage') {
            $shipment = Shipment::findOrFail((string) ($arguments['shipment_id'] ?? ''));
            $updated = $service->advanceToNextStage(
                $shipment,
                $arguments['target_stage'] ?? null,
                $arguments['override_reason'] ?? null
            );
            return ['success' => true, 'shipment' => $updated->toArray()];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}

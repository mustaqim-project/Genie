<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Services\MasterData\DynamicMasterService;
use Illuminate\Validation\ValidationException;

class MasterDataManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'master_data_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Master Data Dinamis GENIE (clients, warehouses, vendors, vendor_rates, master_cost_items, chart_of_accounts, cash_bank_accounts, tax_rules, ceisa_references, holidays, asset_categories): list, create, update, atau soft_delete.';
    }

    public function getCategory(): string
    {
        return 'Master Data & Konfigurasi Dinamis';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list', 'create', 'update', 'soft_delete'],
                ],
                'entity' => [
                    'type' => 'string',
                    'enum' => DynamicMasterService::SUPPORTED_ENTITIES,
                ],
                'id' => [
                    'type' => 'string',
                    'description' => 'UUID atau kode (untuk update / soft_delete).',
                ],
                'data' => [
                    'type' => 'object',
                    'description' => 'Payload field master data untuk create/update atau filter untuk list.',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Alasan penghapusan soft delete untuk AuditLog.',
                ],
            ],
            'required' => ['action', 'entity'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $service = app(DynamicMasterService::class);
        $action = strtolower(trim((string) ($arguments['action'] ?? 'list')));
        $entity = trim((string) ($arguments['entity'] ?? ''));
        $id = trim((string) ($arguments['id'] ?? ''));
        $data = is_array($arguments['data'] ?? null) ? $arguments['data'] : [];
        $reason = isset($arguments['reason']) ? (string) $arguments['reason'] : null;

        try {
            return match ($action) {
                'list' => ['success' => true, ...$service->list($entity, $data)],
                'create' => ['success' => true, ...$service->create($entity, $data)],
                'update' => $id === ''
                    ? ['success' => false, 'message' => 'Parameter id wajib diisi untuk update.']
                    : ['success' => true, ...$service->update($entity, $id, $data)],
                'soft_delete' => $id === ''
                    ? ['success' => false, 'message' => 'Parameter id wajib diisi untuk soft_delete.']
                    : ['success' => true, ...$service->softDelete($entity, $id, $reason)],
                default => ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."],
            };
        } catch (ValidationException $e) {
            return ['success' => false, 'message' => 'Validasi master data gagal.', 'errors' => $e->errors()];
        } catch (\DomainException|\InvalidArgumentException $e) {
            return ['success' => false, 'message' => $e->getMessage()];
        }
    }
}

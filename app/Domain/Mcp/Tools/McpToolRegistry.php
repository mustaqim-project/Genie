<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use InvalidArgumentException;

class McpToolRegistry
{
    /**
     * @var array<string, McpToolInterface>
     */
    protected array $tools = [];

    /**
     * @var array<string, string>
     */
    protected array $aliases = [
        'parse_packing_list' => 'customs_parse_packing_list',
        'check_hs_code' => 'customs_check_hs_code',
        'detect_shipment_customs' => 'customs_detect_shipment',
        'generate_customs_declaration' => 'customs_generate_declaration',
        'detect_shipment' => 'customs_detect_shipment',
        'generate_declaration' => 'customs_generate_declaration',
        'manage_pib' => 'customs_manage_bc20',
        'manage_peb' => 'customs_manage_bc30',
        'match_pib_peb_hs' => 'customs_match_product_hs',
        'match_product_hs' => 'customs_match_product_hs',
    ];

    public function __construct()
    {
        // 1. Kepabeanan & CEISA 4.0
        $this->register(new CustomsParsePackingListTool());
        $this->register(new CustomsCheckHsCodeTool());
        $this->register(new CustomsDetectShipmentTool());
        $this->register(new CustomsGenerateDeclarationTool());
        $this->register(new CustomsGetKursPajakTool());
        $this->register(new CustomsCheckCeisaStatusTool());
        $this->register(new CustomsAuditBc20Tool());
        $this->register(new CustomsAuditBc30Tool());
        $this->register(new CustomsManageBc20Tool());
        $this->register(new CustomsManageBc30Tool());
        $this->register(new CustomsMatchProductHsTool());

        // 2. Operasional Pengapalan (P01)
        $this->register(new ShipmentListProjectsTool());
        $this->register(new ShipmentGetDetailTool());
        $this->register(new ShipmentCreateProjectTool());
        $this->register(new ShipmentUpdateStatusTool());

        // 3. DO & Pelayaran
        $this->register(new DoManageWorkflowTool());

        // 4. Traffic & Truk Lapangan
        $this->register(new TrafficTrackContainersTool());
        $this->register(new TrafficAssignFleetTool());

        // 5. Keuangan, Piutang & Hutang
        $this->register(new FinanceGetSummaryTool());
        $this->register(new FinanceManageInvoiceTool());
        $this->register(new FinanceManageVendorBillTool());
        $this->register(new FinanceGetCashBankBalancesTool());
        $this->register(new FinanceRecordCashMutationTool());

        // 6. Akuntansi & Pajak
        $this->register(new AccountingGetProfitLossTool());
        $this->register(new TaxGetSummaryTool());

        // 7. CRM & Klien
        $this->register(new CrmSearchClientsTool());
        $this->register(new CrmSendWhatsappTool());

        // 8. SDM & Kepegawaian (HRM)
        $this->register(new HrmGetAttendanceSummaryTool());
        $this->register(new HrmGetPayrollSummaryTool());

        // 9. Approval, Tata Kelola & CRUD Actions
        $this->register(new McpApproveActionTool());
        $this->register(new McpListPendingApprovalsTool());
        $this->register(new McpDeleteRecordTool());

        // 10. Enterprise Expansion (Sales Tracking, Core Risk/Pull, Reports, HRM, Assets, Projects, Calendar, Settings)
        $this->register(new SalesTrackingManageTool());
        $this->register(new CoreRiskAndPullTool());
        $this->register(new AccountingReportsTool());
        $this->register(new HrmEnterpriseManageTool());
        $this->register(new AssetManageTool());
        $this->register(new ProjectAndTodoManageTool());
        $this->register(new CalendarManageTool());
        $this->register(new SystemSettingsManageTool());
        $this->register(new MasterDataManageTool());
    }

    public function register(McpToolInterface $tool): void
    {
        $this->tools[$tool->getName()] = $tool;
    }

    public function resolveCanonicalName(string $name): string
    {
        return $this->aliases[$name] ?? $name;
    }

    public function isAlias(string $name): bool
    {
        return isset($this->aliases[$name]);
    }

    public function hasTool(string $name): bool
    {
        $resolved = $this->resolveCanonicalName($name);
        return isset($this->tools[$resolved]);
    }

    public function getTool(string $name): McpToolInterface
    {
        $resolved = $this->resolveCanonicalName($name);
        if (!isset($this->tools[$resolved])) {
            throw new InvalidArgumentException("Tool MCP '{$name}' tidak ditemukan dalam katalog sistem GENIE.");
        }

        return $this->tools[$resolved];
    }

    /**
     * @return array<string, McpToolInterface>
     */
    public function getAllTools(): array
    {
        return $this->tools;
    }

    /**
     * Format skema seluruh tools sesuai spesifikasi Anthropic MCP (2024-11-05).
     *
     * @return array<int, array<string, mixed>>
     */
    public function getFormattedTools(bool $includeAliases = true): array
    {
        $formatted = [];
        foreach ($this->tools as $tool) {
            $formatted[] = [
                'name' => $tool->getName(),
                'description' => $tool->getDescription(),
                'category' => $tool->getCategory(),
                'inputSchema' => $this->normalizeInputSchema($tool->getInputSchema()),
            ];
        }

        if ($includeAliases) {
            // Include legacy aliases for backward compatibility in list
            foreach ($this->aliases as $alias => $target) {
                if (isset($this->tools[$target])) {
                    $targetTool = $this->tools[$target];
                    $formatted[] = [
                        'name' => $alias,
                        'description' => "[Legacy Alias] " . $targetTool->getDescription(),
                        'category' => $targetTool->getCategory(),
                        'inputSchema' => $this->normalizeInputSchema($targetTool->getInputSchema()),
                    ];
                }
            }
        }

        return $formatted;
    }

    /**
     * Normalisasi JSON Schema agar selalu valid menurut draft JSON Schema / OpenAI MCP Connector:
     * - properties kosong pada object diserialisasi sebagai {} (stdClass), bukan []
     * - setiap node array wajib memiliki definisi items
     *
     * @param  array<string, mixed>  $schema
     * @return array<string, mixed>
     */
    protected function normalizeInputSchema(array $schema): array
    {
        $type = $schema['type'] ?? null;

        if ($type === 'object') {
            if (array_key_exists('properties', $schema) && $schema['properties'] === []) {
                $schema['properties'] = new \stdClass();
            } elseif (isset($schema['properties']) && is_array($schema['properties'])) {
                foreach ($schema['properties'] as $propKey => $propSchema) {
                    if (is_array($propSchema)) {
                        $schema['properties'][$propKey] = $this->normalizeInputSchema($propSchema);
                    }
                }
            }
        }

        if ($type === 'array') {
            if (!isset($schema['items']) || !is_array($schema['items']) || $schema['items'] === []) {
                $schema['items'] = ['type' => 'object'];
            } else {
                $schema['items'] = $this->normalizeInputSchema($schema['items']);
            }
        }

        return $schema;
    }

    /**
     * Kelompokkan tools berdasarkan kategori fitur.
     */
    public function getToolsGroupedByCategory(): array
    {
        $grouped = [];
        foreach ($this->tools as $tool) {
            $cat = $tool->getCategory();
            if (!isset($grouped[$cat])) {
                $grouped[$cat] = [];
            }
            $grouped[$cat][] = $tool;
        }
        return $grouped;
    }
}

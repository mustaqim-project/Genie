<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Support;

use App\Domain\Mcp\Tools\McpToolRegistry;
use App\Models\AuditLog;
use App\Models\McpCallLog;
use App\Models\McpCredential;
use App\Models\User;
use App\Services\MasterData\DynamicMasterService;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

class McpAuthorizationAndRpcService
{
    public const PROTOCOL_VERSION = '2024-11-05';

    public const SUPPORTED_PROTOCOL_VERSIONS = [
        '2025-06-18',
        '2025-03-26',
        '2024-11-05',
    ];

    protected static ?McpCredential $activeCredential = null;

    public function __construct(
        protected McpToolRegistry $toolRegistry
    ) {
    }

    public static function getActiveCredential(): ?McpCredential
    {
        return static::$activeCredential;
    }

    /**
     * @return array<string, mixed>
     */
    public function getToolsPayload(?McpCredential $credential = null, ?User $user = null, bool $includeAliases = true): array
    {
        $allFormatted = $this->toolRegistry->getFormattedTools($includeAliases);
        $enforceFilter = $credential !== null || $user !== null;

        $visibleTools = $enforceFilter
            ? array_values(array_filter(
                $allFormatted,
                fn (array $tool): bool => $this->isToolVisibleToActor($credential, $user, (string) ($tool['name'] ?? ''))
            ))
            : $allFormatted;

        $canonicalCount = 0;
        foreach ($visibleTools as $t) {
            if (!$this->toolRegistry->isAlias((string) ($t['name'] ?? ''))) {
                $canonicalCount++;
            }
        }

        return [
            'tools' => $visibleTools,
            'server' => [
                'name' => 'GENIE AI Agent & Enterprise ERP MCP Server',
                'version' => '3.1.0',
                'ceisa_openapi_version' => 'v2.0',
                'status' => 'ONLINE',
                'total_tools' => $canonicalCount,
                'filtered_by_access' => $enforceFilter,
            ],
        ];
    }

    public function canExecuteToolAction(?McpCredential $credential, ?User $user, string $toolName, array $args = []): bool
    {
        if ($credential !== null) {
            $requiredScopes = $this->getRequiredScopesForTool($toolName, $args);
            if (!$credential->hasAnyScope($requiredScopes)) {
                return false;
            }
        }

        try {
            $requiredPermissions = $this->getRequiredPermissionsForTool($toolName, $args);
        } catch (\InvalidArgumentException) {
            return false;
        }

        if (!empty($requiredPermissions) && $user && !$user->isSuperAdmin()) {
            if (!$user->hasAnyPermission($requiredPermissions)) {
                return false;
            }
        }

        return true;
    }

    public function isToolVisibleToActor(?McpCredential $credential, ?User $user, string $toolName): bool
    {
        $canonical = $this->toolRegistry->resolveCanonicalName($toolName);

        $actionCandidates = match ($canonical) {
            'customs_manage_bc20', 'customs_manage_bc30' => [
                ['action' => 'list'],
                ['action' => 'create'],
                ['action' => 'update'],
                ['action' => 'match_hs_codes', 'apply' => true],
                ['action' => 'validate'],
                ['action' => 'sync_status'],
                ['action' => 'reopen_draft'],
                ['action' => 'clone_draft'],
                ['action' => 'delete_draft'],
            ],
            'customs_check_ceisa_status' => [
                [],
                ['sync_live' => true],
            ],
            'customs_match_product_hs' => [
                ['apply' => false],
                ['apply' => true],
            ],
            'do_manage_workflow' => [
                ['action' => 'check_status'],
                ['action' => 'request_do'],
                ['action' => 'release_do'],
            ],
            'finance_manage_invoice', 'finance_manage_vendor_bill' => [
                ['action' => 'list'],
                ['action' => 'create'],
                ['action' => 'mark_paid'],
            ],
            'hrm_enterprise_manage' => [
                ['action' => 'workforce_analytics'],
                ['action' => 'monthly_recap'],
                ['action' => 'update'],
            ],
            'sales_tracking_manage' => [
                ['action' => 'live_status'],
                ['action' => 'log_visit'],
            ],
            'core_risk_and_pull' => [
                ['action' => 'assess_risk'],
                ['action' => 'system_sources'],
                ['action' => 'advance_stage'],
            ],
            'asset_manage' => [
                ['action' => 'list'],
                ['action' => 'create'],
            ],
            'project_todo_manage' => [
                ['action' => 'list_projects'],
                ['action' => 'list_todos'],
                ['action' => 'create_project'],
                ['action' => 'update_todo_status'],
            ],
            'calendar_manage' => [
                ['action' => 'list_events'],
                ['action' => 'create_event'],
            ],
            'system_settings_manage' => [
                ['action' => 'ai_status'],
                ['action' => 'get_all'],
                ['action' => 'update_setting'],
            ],
            'mcp_approve_action' => [
                ['target_type' => 'CUSTOMS_DECLARATION'],
                ['target_type' => 'VENDOR_BILL'],
                ['target_type' => 'CLIENT_INVOICE'],
                ['target_type' => 'CASH_ADVANCE'],
                ['target_type' => 'LEAVE_REQUEST'],
                ['target_type' => 'AI_ACTION_QUEUE'],
            ],
            'mcp_delete_record' => [
                ['entity_type' => 'SHIPMENT'],
                ['entity_type' => 'INVOICE'],
                ['entity_type' => 'VENDOR_BILL'],
                ['entity_type' => 'CLIENT'],
            ],
            'master_data_manage' => array_merge(
                array_map(fn (string $e): array => ['action' => 'list', 'entity' => $e], DynamicMasterService::SUPPORTED_ENTITIES),
                array_map(fn (string $e): array => ['action' => 'create', 'entity' => $e], DynamicMasterService::SUPPORTED_ENTITIES)
            ),
            default => [[]],
        };

        foreach ($actionCandidates as $candidateArgs) {
            if ($this->canExecuteToolAction($credential, $user, $canonical, $candidateArgs)) {
                return true;
            }
        }

        return false;
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<int, string>
     */
    public function getRequiredScopesForTool(string $toolName, array $args = []): array
    {
        $action = strtolower(trim((string) ($args['action'] ?? '')));

        return match ($toolName) {
            // Customs (CEISA 4.0 & BTKI)
            'customs_check_hs_code', 'check_hs_code' => ['customs:read', 'customs:*', '*'],
            'customs_detect_shipment', 'detect_shipment', 'detect_shipment_customs' => ['customs:create', 'customs:write', 'customs:*', '*'],
            'customs_get_kurs_pajak' => ['customs:read', 'customs:*', '*'],
            'customs_check_ceisa_status' => !empty($args['sync_live'])
                ? ['customs:create', 'customs:update', 'customs:write', 'customs:submit', 'customs:*', '*']
                : ['customs:read', 'customs:*', '*'],
            'customs_audit_bc20', 'customs_audit_bc30' => ['customs:read', 'customs:*', '*'],
            'customs_parse_packing_list', 'parse_packing_list' => ['customs:create', 'customs:write', 'customs:*', '*'],
            'customs_generate_declaration', 'generate_customs_declaration', 'generate_declaration' => ['customs:create', 'customs:write', 'customs:*', '*'],
            'customs_manage_bc20', 'customs_manage_bc30', 'manage_pib', 'manage_peb' => match ($action !== '' ? $action : 'list') {
                'list', 'get', 'detail', 'audit' => ['customs:read', 'customs:*', '*'],
                'validate' => !empty($args['remote_check'])
                    ? ['customs:create', 'customs:update', 'customs:write', 'customs:*', '*']
                    : ['customs:read', 'customs:*', '*'],
                'match_hs_codes' => !empty($args['apply'])
                    ? ['customs:create', 'customs:update', 'customs:write', 'customs:*', '*']
                    : ['customs:read', 'customs:*', '*'],
                'create', 'clone_draft', 'clone' => ['customs:create', 'customs:write', 'customs:*', '*'],
                'update', 'edit', 'upsert_item', 'remove_item', 'reopen_draft', 'reopen' => ['customs:create', 'customs:update', 'customs:write', 'customs:*', '*'],
                'sync_status', 'sync' => ['customs:create', 'customs:update', 'customs:write', 'customs:submit', 'customs:*', '*'],
                'submit', 'send', 'submit_ceisa', 'submit_final', 'retry_submit', 'kirim', 'kirim_ceisa' => ['customs:submit', 'customs:write', 'customs:*', '*'],
                'delete_draft', 'delete' => ['customs:delete', 'governance:delete', 'customs:*', '*'],
                default => ['*'],
            },
            'customs_match_product_hs', 'match_pib_peb_hs', 'match_product_hs' => !empty($args['apply'])
                ? ['customs:create', 'customs:update', 'customs:write', 'customs:*', '*']
                : ['customs:read', 'customs:*', '*'],

            // Shipment Operasional
            'shipment_list_projects' => ['shipment:read', 'shipment:*', '*'],
            'shipment_get_detail' => ['shipment:read', 'shipment:*', '*'],
            'shipment_create_project' => ['shipment:create', 'shipment:write', 'shipment:*', '*'],
            'shipment_update_status' => ['shipment:update', 'shipment:write', 'shipment:*', '*'],

            // DO & Pelayaran
            'do_manage_workflow' => match ($action !== '' ? $action : 'check_status') {
                'check_status' => ['do:read', 'do:manage', 'do:write', 'do:*', '*'],
                default => ['do:manage', 'do:write', 'do:*', '*'],
            },

            // Traffic & Armada
            'traffic_track_containers' => ['traffic:read', 'traffic:*', '*'],
            'traffic_assign_fleet' => ['traffic:update', 'traffic:write', 'traffic:*', '*'],

            // Keuangan & Billing
            'finance_get_summary' => ['finance:read', 'finance:*', '*'],
            'finance_get_cash_bank_balances', 'cashbank_get_balances' => ['finance:read', 'finance:*', '*'],
            'finance_manage_invoice' => match ($action !== '' ? $action : 'list') {
                'list', 'get', 'project_expenses' => ['finance:read', 'finance:create', 'finance:write', 'finance:*', '*'],
                'mark_paid' => ['finance:pay', 'finance:write', 'finance:*', '*'],
                default => ['finance:create', 'finance:write', 'finance:*', '*'],
            },
            'finance_manage_vendor_bill' => match ($action !== '' ? $action : 'list') {
                'list', 'get' => ['finance:read', 'finance:create', 'finance:write', 'finance:*', '*'],
                'mark_paid' => ['finance:pay', 'finance:write', 'finance:*', '*'],
                default => ['finance:create', 'finance:write', 'finance:*', '*'],
            },
            'finance_record_cash_mutation', 'cashbank_record_mutation' => ['finance:create', 'finance:write', 'finance:*', '*'],

            // Akuntansi & Pajak (terpisah ketat dari finance:read agar tidak bocor lintas modul)
            'accounting_get_profit_loss' => ['accounting:read', 'accounting:*', '*'],
            'tax_get_summary' => ['tax:read', 'tax:*', '*'],

            // CRM & Notifikasi
            'crm_search_clients' => ['crm:read', 'crm:*', '*'],
            'crm_send_whatsapp' => ['crm:communicate', 'crm:write', 'crm:*', '*'],

            // HRM & Kepegawaian
            'hrm_get_attendance_summary' => ['hrm:read', 'hrm:*', '*'],
            'hrm_get_payroll_summary' => ['hrm:payroll', 'hrm:approve', 'hrm:*', '*'],
            'hrm_enterprise_manage' => match ($action) {
                'workforce_analytics', 'list', 'summary', 'get_summary', 'monthly_recap', '' => ['hrm:read', 'hrm:*', '*'],
                default => ['hrm:write', 'hrm:approve', 'hrm:*', '*'],
            },

            // Enterprise Expansion Tools (dipisahkan ketat antara aksi read dan write)
            'sales_tracking_manage' => match ($action) {
                'live_status', 'targets', 'targets_summary', 'daily_route', 'activity_report', 'summary', 'dashboard', '' => ['crm:sales', 'crm:write', 'crm:*', '*'],
                default => ['crm:write', 'crm:*', '*'],
            },
            'core_risk_and_pull' => match ($action) {
                'risk_overview', 'assess_risk', 'audit_summary', '' => ['shipment:read', 'shipment:*', '*'],
                'system_sources', 'pull_preview' => ['shipment:create', 'shipment:write', 'shipment:*', '*'],
                default => ['shipment:update', 'shipment:write', 'shipment:*', '*'],
            },
            'accounting_reports' => ['accounting:read', 'accounting:*', '*'],
            'asset_manage' => match ($action) {
                'list', 'summary', 'detail', '' => ['asset:read', 'asset:*', '*'],
                default => ['asset:write', 'asset:*', '*'],
            },
            'project_todo_manage' => match ($action) {
                'list', 'list_projects', 'list_todos', 'summary', '' => ['project:read', 'project:*', '*'],
                default => ['project:write', 'project:*', '*'],
            },
            'calendar_manage' => match ($action) {
                'list', 'list_events', 'upcoming', '' => ['calendar:read', 'calendar:*', '*'],
                default => ['calendar:write', 'calendar:*', '*'],
            },
            'system_settings_manage' => match ($action !== '' ? $action : 'get_all') {
                'get_all', 'ai_status' => ['settings:read', 'settings:*', '*'],
                default => ['settings:write', 'settings:*', '*'],
            },
            'master_data_manage' => match ($action !== '' ? $action : 'list') {
                'list' => ['master:read', 'master:*', '*'],
                default => ['master:write', 'master:*', '*'],
            },

            // Persetujuan / Governance Actions
            'mcp_list_pending_approvals' => ['approval:read', 'governance:approve', 'customs:approve', 'finance:approve', 'hrm:approve', 'ai:approve', '*'],
            'mcp_approve_action' => match (strtoupper(trim((string) ($args['target_type'] ?? '')))) {
                'CUSTOMS_DECLARATION' => ['customs:approve', 'governance:approve', '*'],
                'VENDOR_BILL', 'CLIENT_INVOICE', 'CASH_ADVANCE' => ['finance:approve', 'governance:approve', '*'],
                'LEAVE_REQUEST' => ['hrm:approve', 'governance:approve', '*'],
                'AI_ACTION_QUEUE' => ['ai:approve', 'governance:approve', '*'],
                default => ['governance:approve', '*'],
            },

            // Penghapusan Data / Void Record
            'mcp_delete_record' => match (strtoupper(trim((string) ($args['entity_type'] ?? '')))) {
                'SHIPMENT' => ['shipment:delete', 'governance:delete', '*'],
                'INVOICE', 'VENDOR_BILL' => ['finance:delete', 'governance:delete', '*'],
                'CLIENT' => ['crm:delete', 'governance:delete', '*'],
                default => ['governance:delete', '*'],
            },

            default => ['*'],
        };
    }

    /**
     * @param  array<string, mixed>  $args
     * @return array<int, string>
     */
    public function getRequiredPermissionsForTool(string $toolName, array $args = []): array
    {
        $action = strtolower(trim((string) ($args['action'] ?? '')));

        return match ($toolName) {
            'customs_check_hs_code', 'check_hs_code', 'customs_get_kurs_pajak',
            'customs_audit_bc20', 'customs_audit_bc30' => ['document.view'],
            'customs_check_ceisa_status' => !empty($args['sync_live'])
                ? ['document.edit', 'document.edit_after_ceisa', 'ceisa.submit']
                : ['document.view'],
            'customs_manage_bc20', 'customs_manage_bc30', 'manage_pib', 'manage_peb' => match ($action !== '' ? $action : 'list') {
                'list', 'get', 'detail', 'audit' => ['document.view'],
                'validate' => !empty($args['remote_check'])
                    ? ['document.edit', 'document.edit_after_ceisa', 'ceisa.submit']
                    : ['document.view'],
                'match_hs_codes' => !empty($args['apply']) ? ['document.edit'] : ['document.view'],
                'create', 'clone_draft', 'clone' => ['document.create', 'document.edit'],
                'update', 'edit', 'upsert_item', 'remove_item' => ['document.edit'],
                'reopen_draft', 'reopen' => ['document.edit_after_ceisa', 'document.edit'],
                'sync_status', 'sync' => ['document.edit', 'document.edit_after_ceisa', 'ceisa.submit'],
                'submit', 'send', 'submit_ceisa', 'submit_final', 'retry_submit', 'kirim', 'kirim_ceisa' => ['ceisa.submit', 'document.submit'],
                'delete_draft', 'delete' => ['document.delete', 'document.edit', 'setting.manage'],
                default => ['setting.manage'],
            },
            'customs_match_product_hs', 'match_pib_peb_hs', 'match_product_hs' => !empty($args['apply'])
                ? ['document.edit']
                : ['document.view'],
            'customs_parse_packing_list', 'parse_packing_list', 'customs_detect_shipment',
            'detect_shipment', 'detect_shipment_customs' => ['document.create', 'document.edit', 'document.verify'],
            'customs_generate_declaration', 'generate_customs_declaration', 'generate_declaration' => ['document.create', 'document.edit'],
            'shipment_list_projects', 'shipment_get_detail' => ['document.view', 'do.view', 'traffic.view'],
            'shipment_create_project' => ['document.create'],
            'shipment_update_status' => ['document.edit', 'do.manage', 'traffic.manage'],
            'do_manage_workflow' => match ($action !== '' ? $action : 'check_status') {
                'check_status' => ['do.view', 'do.manage', 'do.process', 'do.release'],
                'release_do' => ['do.release', 'do.manage'],
                default => ['do.manage', 'do.process', 'do.release'],
            },
            'traffic_track_containers' => ['traffic.view'],
            'traffic_assign_fleet' => ['traffic.manage', 'traffic.process'],
            'finance_get_summary', 'finance_get_cash_bank_balances', 'cashbank_get_balances' => ['finance.view'],
            'finance_manage_invoice' => match ($action !== '' ? $action : 'list') {
                'list', 'get', 'project_expenses' => ['finance.view', 'finance.invoice', 'finance.manage'],
                'mark_paid' => ['finance.pay', 'finance.manage'],
                default => ['finance.invoice', 'finance.manage'],
            },
            'finance_manage_vendor_bill' => match ($action !== '' ? $action : 'list') {
                'list', 'get' => ['finance.view', 'finance.bill', 'finance.manage'],
                'mark_paid' => ['finance.pay', 'finance.manage'],
                default => ['finance.bill', 'finance.manage'],
            },
            'finance_record_cash_mutation', 'cashbank_record_mutation' => ['finance.manage', 'accounting.manage'],
            'accounting_get_profit_loss', 'accounting_reports' => ['accounting.view'],
            'tax_get_summary' => ['accounting.view', 'finance.view'],
            'crm_search_clients' => ['crm.view'],
            'crm_send_whatsapp' => ['crm.manage'],
            'hrm_get_attendance_summary' => ['hrm.view'],
            'hrm_get_payroll_summary' => ['hrm.payroll', 'hrm.manage'],
            'hrm_enterprise_manage' => match ($action) {
                'workforce_analytics', 'list', 'summary', 'get_summary', 'monthly_recap', '' => ['hrm.view'],
                default => ['hrm.manage'],
            },
            'sales_tracking_manage' => match ($action) {
                'live_status', 'targets', 'targets_summary', 'daily_route', 'activity_report', 'summary', 'dashboard', '' => ['crm.view'],
                default => ['crm.manage'],
            },
            'core_risk_and_pull' => match ($action) {
                'risk_overview', 'assess_risk', 'audit_summary', '' => ['document.view'],
                'system_sources', 'pull_preview' => ['document.create', 'document.edit'],
                default => ['document.edit'],
            },
            'asset_manage' => match ($action) {
                'list', 'summary', 'detail', '' => ['hrm.view', 'accounting.view'],
                default => ['hrm.manage', 'setting.manage'],
            },
            'project_todo_manage' => match ($action) {
                'list', 'list_projects', 'list_todos', 'summary', '' => ['project.view', 'dashboard.view', 'document.view'],
                'update_todo_status' => ['project.manage', 'dashboard.view', 'document.view', 'hrm.portal'],
                default => ['project.manage', 'document.edit', 'setting.manage'],
            },
            'calendar_manage' => match ($action) {
                'list', 'list_events', 'upcoming', '' => ['dashboard.view', 'document.view', 'hrm.view', 'crm.view'],
                default => ['dashboard.view', 'document.edit', 'hrm.manage', 'crm.manage', 'project.manage'],
            },
            'system_settings_manage' => match ($action !== '' ? $action : 'get_all') {
                'ai_status' => ['setting.view', 'ai.view', 'setting.manage'],
                default => ['setting.manage'],
            },
            'master_data_manage' => app(DynamicMasterService::class)->requiredPermissions(
                (string) ($args['entity'] ?? 'clients'),
                $action === 'list' || $action === '' ? 'read' : 'write'
            ),
            'mcp_list_pending_approvals' => ['document.approve', 'finance.ap_approve', 'hrm.manage', 'ai.approve'],
            'mcp_approve_action' => match (strtoupper(trim((string) ($args['target_type'] ?? '')))) {
                'CUSTOMS_DECLARATION' => ['document.approve', 'ceisa.submit'],
                'VENDOR_BILL' => ['finance.ap_approve'],
                'CLIENT_INVOICE' => ['finance.manage', 'finance.invoice'],
                'CASH_ADVANCE' => ['finance.ap_approve', 'finance.manage'],
                'LEAVE_REQUEST' => ['hrm.manage'],
                'AI_ACTION_QUEUE' => ['ai.approve'],
                default => ['setting.manage'],
            },
            'mcp_delete_record' => match (strtoupper(trim((string) ($args['entity_type'] ?? '')))) {
                'SHIPMENT' => ['document.delete', 'document.edit', 'document.approve', 'setting.manage'],
                'INVOICE' => ['finance.manage', 'finance.invoice'],
                'VENDOR_BILL' => ['finance.ap_approve', 'finance.manage'],
                'CLIENT' => ['crm.manage', 'crm.deal'],
                default => ['setting.manage'],
            },
            default => ['setting.manage'],
        };
    }

    /**
     * Eksekusi satu pesan JSON-RPC 2.0 MCP (dipakai bersama HTTP /api/mcp/execute dan CLI php artisan mcp:serve).
     *
     * @param  array<string, mixed>  $rpcRequest
     * @return array{status:int, body:array<string,mixed>|null}
     */
    public function handleJsonRpc(
        array $rpcRequest,
        ?McpCredential $credential,
        ?User $user,
        string $idempotencyKey = '',
        string $providerLabel = 'mcp'
    ): array {
        $id = $rpcRequest['id'] ?? null;
        $method = $rpcRequest['method'] ?? (isset($rpcRequest['tool']) ? 'tools/call' : null);
        $params = is_array($rpcRequest['params'] ?? null) ? $rpcRequest['params'] : [];

        if (is_string($method) && str_starts_with($method, 'notifications/')) {
            return ['status' => 202, 'body' => null];
        }

        if ($method === 'initialize') {
            $requestedVersion = trim((string) ($params['protocolVersion'] ?? ''));
            if ($requestedVersion === '') {
                $negotiatedVersion = self::PROTOCOL_VERSION;
            } elseif (in_array($requestedVersion, self::SUPPORTED_PROTOCOL_VERSIONS, true)) {
                $negotiatedVersion = $requestedVersion;
            } else {
                $negotiatedVersion = self::SUPPORTED_PROTOCOL_VERSIONS[0];
            }

            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'protocolVersion' => $negotiatedVersion,
                        'serverInfo' => [
                            'name' => 'genie-customs-mcp',
                            'version' => '3.1.0',
                        ],
                        'capabilities' => [
                            'tools' => [
                                'listChanged' => false,
                            ],
                        ],
                        'instructions' => 'GENIE Customs & Enterprise ERP MCP Server. Gunakan customs_manage_bc20 / customs_manage_bc30 untuk kelola data lokal PIB (BC 2.0) & PEB (BC 3.0) termasuk create, edit/update, upsert_item, remove_item, dan validasi kepatuhan lokal; gunakan customs_match_product_hs (atau action=match_hs_codes) untuk mencocokkan pos tarif HS Code dengan produk di PIB/PEB. Kebijakan Wajib: MCP TIDAK diizinkan mengirim/submit data ke CEISA 4.0 — pengiriman ke CEISA wajib dilakukan secara manual oleh operator melalui web GENIE.',
                    ],
                ],
            ];
        }

        if ($method === 'ping') {
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => new \stdClass(),
                ],
            ];
        }

        if ($method === 'resources/list') {
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'resources' => [],
                    ],
                ],
            ];
        }

        if ($method === 'resources/templates/list') {
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'resourceTemplates' => [],
                    ],
                ],
            ];
        }

        if ($method === 'prompts/list') {
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'prompts' => [],
                    ],
                ],
            ];
        }

        if ($method === 'logging/setLevel') {
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => new \stdClass(),
                ],
            ];
        }

        if ($method === 'tools/list') {
            $toolsData = $this->getToolsPayload($credential, $user, false);
            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'tools' => $toolsData['tools'] ?? [],
                    ],
                ],
            ];
        }

        if ($method === 'tools/call') {
            $toolName = $params['name'] ?? ($rpcRequest['tool'] ?? null);
            $args = $params['arguments'] ?? ($rpcRequest['arguments'] ?? ($rpcRequest['params'] ?? []));

            if (!$toolName || !$this->toolRegistry->hasTool((string) $toolName)) {
                return [
                    'status' => 404,
                    'body' => [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'error' => [
                            'code' => -32601,
                            'message' => "Tool MCP '{$toolName}' tidak ditemukan dalam katalog sistem GENIE.",
                        ],
                    ],
                ];
            }

            $argsArray = is_array($args) ? $args : [];
            if ($credential !== null) {
                $requiredScopes = $this->getRequiredScopesForTool((string) $toolName, $argsArray);
                if (!$credential->hasAnyScope($requiredScopes)) {
                    $joinedScopes = implode(', ', $requiredScopes);
                    return [
                        'status' => 403,
                        'body' => [
                            'jsonrpc' => '2.0',
                            'id' => $id,
                            'error' => [
                                'code' => -32003,
                                'message' => "Forbidden: Token MCP '{$credential->name}' tidak memiliki izin yang diperlukan untuk mengeksekusi '{$toolName}'. Izin yang dibutuhkan: [{$joinedScopes}]. Silakan perbarui hak akses token di Pengaturan MCP GENIE.",
                            ],
                        ],
                    ];
                }
            }

            try {
                $requiredPermissions = $this->getRequiredPermissionsForTool((string) $toolName, $argsArray);
            } catch (\InvalidArgumentException $e) {
                return [
                    'status' => 422,
                    'body' => [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'error' => [
                            'code' => -32602,
                            'message' => $e->getMessage(),
                        ],
                    ],
                ];
            }
            if (!empty($requiredPermissions) && $user && !$user->isSuperAdmin()) {
                $hasUserPerm = false;
                foreach ($requiredPermissions as $perm) {
                    if ($user->hasPermission($perm)) {
                        $hasUserPerm = true;
                        break;
                    }
                }
                if (!$hasUserPerm) {
                    return [
                        'status' => 403,
                        'body' => [
                            'jsonrpc' => '2.0',
                            'id' => $id,
                            'error' => [
                                'code' => -32003,
                                'message' => "Forbidden: Akun pemilik token MCP tidak memiliki izin RBAC yang diperlukan untuk '{$toolName}'.",
                            ],
                        ],
                    ];
                }
            }

            if ($user) {
                Auth::setUser($user);
            }

            $cleanIdem = trim($idempotencyKey !== '' ? $idempotencyKey : (string) ($argsArray['idempotency_key'] ?? ''));
            $actionLower = strtolower(trim((string) ($argsArray['action'] ?? '')));
            $isReadAction = in_array($actionLower, ['list', 'get', 'detail', 'project_expenses', 'audit', 'ai_status', 'get_all', 'live_status', 'targets', 'targets_summary', 'daily_route', 'activity_report', 'summary', 'dashboard', 'system_sources', 'risk_overview', 'assess_risk', 'pull_preview', 'audit_summary', 'upcoming', 'monthly_recap', 'check_status', 'list_projects', 'list_todos', 'list_events', 'workforce_analytics'], true)
                || ($actionLower === 'validate' && empty($argsArray['remote_check']))
                || (
                    ($actionLower === 'match_hs_codes' || in_array((string) $toolName, ['customs_match_product_hs', 'match_pib_peb_hs', 'match_product_hs'], true))
                    && empty($argsArray['apply'])
                );
            $isWriteTool = (!preg_match('/^(get_|list_|read_|search_|check_|verify_|customs_audit_|customs_get_)/i', (string) $toolName)
                && !($toolName === 'customs_check_ceisa_status' && empty($argsArray['sync_live']))
                && !$isReadAction)
                || !empty($argsArray['sync_live'])
                || !empty($argsArray['remote_check']);

            if ($isWriteTool && $cleanIdem !== '') {
                try {
                    if (Schema::hasTable('mcp_idempotency_keys')) {
                        $idemQuery = DB::table('mcp_idempotency_keys')
                            ->where('idempotency_key', $cleanIdem)
                            ->where('tool_name', (string) $toolName);
                        if ($user?->id) {
                            $idemQuery->where('actor_user_id', $user->id);
                        }
                        $cachedKey = $idemQuery->first();
                        if ($cachedKey) {
                            $cachedResult = json_decode((string) $cachedKey->response_json, true) ?? [];
                            return [
                                'status' => 200,
                                'body' => [
                                    'jsonrpc' => '2.0',
                                    'id' => $id,
                                    'result' => [
                                        'content' => [
                                            ['type' => 'text', 'text' => json_encode($cachedResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE)],
                                        ],
                                        'structured_data' => $cachedResult,
                                        'idempotent_replay' => true,
                                        'isError' => isset($cachedResult['error']) || (($cachedResult['success'] ?? true) === false),
                                    ],
                                ],
                            ];
                        }
                    }
                } catch (\Throwable $e) {
                    Log::warning("Gagal membaca cache mcp_idempotency_keys [{$toolName}]: " . $e->getMessage());
                }
            }

            static::$activeCredential = $credential;
            try {
                $tool = $this->toolRegistry->getTool((string) $toolName);
                $toolResult = $tool->execute($argsArray);
            } catch (AuthorizationException $e) {
                return [
                    'status' => 403,
                    'body' => [
                        'jsonrpc' => '2.0',
                        'id' => $id,
                        'error' => [
                            'code' => -32003,
                            'message' => $e->getMessage() ?: 'Forbidden: Anda tidak memiliki otorisasi untuk mengeksekusi aksi ini.',
                        ],
                    ],
                ];
            } catch (\Throwable $e) {
                Log::error("MCP Tool Execution Error [{$toolName}]: " . $e->getMessage(), ['trace' => $e->getTraceAsString()]);
                $toolResult = [
                    'success' => false,
                    'error' => "Eksekusi tool '{$toolName}' gagal: " . $e->getMessage(),
                ];
            } finally {
                static::$activeCredential = null;
            }

            $hasToolError = isset($toolResult['error']) || (($toolResult['success'] ?? true) === false);

            if ($isWriteTool && !$hasToolError && $cleanIdem !== '' && Schema::hasTable('mcp_idempotency_keys')) {
                try {
                    DB::table('mcp_idempotency_keys')->insert([
                        'id' => (string) Str::uuid(),
                        'idempotency_key' => $cleanIdem,
                        'tool_name' => (string) $toolName,
                        'actor_user_id' => $user?->id,
                        'response_json' => json_encode($toolResult, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                        'created_at' => now(),
                    ]);
                } catch (\Throwable) {
                }
            }

            try {
                McpCallLog::create([
                    'credential_id' => $credential?->id,
                    'tool' => (string) $toolName,
                    'args' => $argsArray,
                    'result_status' => $hasToolError ? 'ERROR' : 'SUCCESS',
                    'provider' => $credential?->provider_hint ?? $providerLabel,
                    'created_at' => now(),
                ]);
                if ($isWriteTool) {
                    AuditLog::record(
                        "MCP_EXECUTE_{$toolName}",
                        $credential ? 'McpCredential' : 'User',
                        $credential?->id ?? $user?->id,
                        null,
                        ['tool' => $toolName, 'status' => $hasToolError ? 'ERROR' : 'SUCCESS'],
                        $user?->id
                    );
                }
            } catch (\Throwable $e) {
                Log::warning('Gagal mencatat MCP call log: ' . $e->getMessage());
            }

            return [
                'status' => 200,
                'body' => [
                    'jsonrpc' => '2.0',
                    'id' => $id,
                    'result' => [
                        'content' => [
                            [
                                'type' => 'text',
                                'text' => json_encode($toolResult, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE),
                            ],
                        ],
                        'structured_data' => $toolResult,
                        'isError' => $hasToolError,
                    ],
                ],
            ];
        }

        return [
            'status' => 400,
            'body' => [
                'jsonrpc' => '2.0',
                'id' => $id,
                'error' => [
                    'code' => -32600,
                    'message' => "Metode '{$method}' tidak didukung. Harap gunakan 'initialize', 'ping', 'tools/list', atau 'tools/call'.",
                ],
            ],
        ];
    }
}

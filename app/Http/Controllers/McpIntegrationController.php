<?php

namespace App\Http\Controllers;

use App\Http\Controllers\Api\McpCustomsAgentController;
use App\Models\McpCallLog;
use App\Models\McpCredential;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class McpIntegrationController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:ai.view|setting.view', only: ['index']),
            new Middleware('permission:ai.approve|setting.manage', except: ['index']),
        ];
    }
    protected McpCustomsAgentController $agentController;

    public function __construct(McpCustomsAgentController $agentController)
    {
        $this->agentController = $agentController;
    }

    /**
     * Halaman Hub Integrasi MCP Server & AI Agent Kepabeanan
     */
    public function index(Request $request)
    {
        $currentUser = auth()->user();
        $toolsResponse = $this->agentController->getToolsPayload(null, $currentUser);
        $tools = $toolsResponse['tools'] ?? [];
        $serverInfo = $toolsResponse['server'] ?? [
            'name' => 'GENIE Customs AI & BTKI MCP Server',
            'version' => '2.5.0',
            'ceisa_openapi_version' => 'v2.0',
            'status' => 'ONLINE',
        ];

        $streamableEndpoint = url('/api/mcp');
        $connectEndpointBase = url('/api/mcp/connect');
        $sseEndpoint = url('/api/mcp/sse');
        $executeEndpoint = url('/api/mcp/execute');
        $toolsEndpoint = url('/api/mcp/tools');
        $apiBaseUrl = url('/api/mcp');

        // Daftar Token Akses MCP (hanya pemilik atau SuperAdmin/Setting Manager)
        $canSeeAllMcp = $currentUser && ($currentUser->isSuperAdmin() || $currentUser->hasPermission('setting.manage'));

        $tokensQuery = McpCredential::with(['user.roles:id,code,name'])->latest();
        if (!$canSeeAllMcp && $currentUser) {
            $tokensQuery->where('user_id', $currentUser->id);
        }
        $tokens = $tokensQuery->get();
        $activeTokensCount = $tokens->filter(fn($t) => $t->isValid())->count();

        $assignableUsers = ($currentUser && $currentUser->isSuperAdmin())
            ? User::with('roles:id,code,name')->where('is_active', true)->orderBy('name')->get(['id', 'name', 'email'])
            : collect();

        // Audit Logs Pemanggilan MCP (scoped ke token user kecuali SuperAdmin/setting.manage)
        $logsQuery = McpCallLog::with('credential')->latest('created_at');
        $callsCountQuery = McpCallLog::whereMonth('created_at', now()->month)
            ->whereYear('created_at', now()->year);
        if (!$canSeeAllMcp && $currentUser) {
            $ownCredIds = $tokens->pluck('id');
            $logsQuery->whereIn('credential_id', $ownCredIds);
            $callsCountQuery->whereIn('credential_id', $ownCredIds);
        }
        $logs = $logsQuery->take(15)->get();
        $totalCallsThisMonth = $callsCountQuery->count();

        // Contoh teks Packing List otentik untuk 1-click testing di UI
        $samplePackingList = "INVOICE NO: HZ20240519 DATE: 19-05-2024
COMMODITY & PACKING LIST:
1. HYDRAULIC BREAKER DYB800 STRAIGHT TYPE 4 SET 8392 KGS CNY 229640.71
2. HYDRAULIC BREAKER THB140 1 SET 1998 KGS CNY 57410.18
3. HYDRAULIC BREAKER SPAREPART : CHISEL SB40 PLUS TYPE 5 PCE 80 KGS CNY 775.53
4. HYDRAULIC BREAKER SPAREPART : PIN ROD SB40 10 PCE 22 KGS CNY 186.13
5. HYDRAULIC BREAKER SPAREPART : SIDE BOLT SB40 10 PCE 13.32 KGS CNY 186.13
6. SBS WATERPROOFING MEMBRANE PE 10M*1M*3MM 80 ROLL 3200 KGS CNY 12408.54
7. PNEUMATIC PICK G10 5 UNT 44.5 KGS CNY 1137.45
8. PNEUMATIC PICK SPAREPART : CHISEL TYPE PLUS TPB60 20 PCE 59 KGS CNY 661.79
9. HAND PALLET (NYLON CASTER) 3T 1200*685 12 PALLET 869 KGS CNY 12932.92
10. HAND PALLET SPAREPART : OIL CYLINDER 2T 5 PCE 39.9 KGS CNY 853.09
11. BENDING MACHINE GW-50 2 PKG 626 KGS CNY 6100.87
12. STEEL BAR CUTTING MACHINE GQ50 2 PKG 976 KGS CNY 8272.36
13. ELECTRIC CONCRETE MIXER 180 2 CTN 100 KGS CNY 1902.64
14. FIBERGLASS MESH WATERPROOFING 120GR 1*50M 30 ROLL 180 KGS CNY 1473.51
15. PARANET 75% BLACK 100M*3M 300 KGM CNY 3412.35
16. TAMPING RAMMER GASOLINE TYPE 125 5 UNT 370 KGS CNY 10904.00
17. WEBBING SLING BELT YELLOW 3T*10M 65.7 KGM CNY 1290.80";

        $recentShipments = ($currentUser && ($currentUser->isSuperAdmin() || $currentUser->hasPermission('document.view')))
            ? Shipment::latest()->take(8)->get()
            : collect();

        return view('settings.integrations.mcp', compact(
            'tools',
            'serverInfo',
            'streamableEndpoint',
            'connectEndpointBase',
            'sseEndpoint',
            'executeEndpoint',
            'toolsEndpoint',
            'apiBaseUrl',
            'samplePackingList',
            'recentShipments',
            'tokens',
            'activeTokensCount',
            'assignableUsers',
            'logs',
            'totalCallsThisMonth'
        ));
    }

    /**
     * Buat Kunci Akses MCP baru untuk Klien AI (Claude / Cursor / Antigravity / dsb)
     */
    public function storeToken(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'           => ['required', 'string', 'max:100'],
            'provider_hint'  => ['required', 'string', 'in:all,claude,cursor,antigravity,openai,gemini,python,custom'],
            'target_user_id' => ['nullable', 'uuid', 'exists:users,id'],
            'scope_roles'    => ['required', 'array', 'min:1'],
            'scope_roles.*'  => ['string', 'max:50'],
            'expires_in'     => ['nullable', 'string', 'in:never,30_days,90_days,1_year'],
        ]);

        abort_unless(auth()->check(), 401);
        $user = auth()->user();

        $tokenOwner = $user;
        if ($user->isSuperAdmin() && !empty($validated['target_user_id'])) {
            $tokenOwner = User::with('roles.permissions')->findOrFail($validated['target_user_id']);
        }

        $allowedScopes = [
            '*', 'governance:approve', 'governance:delete', 'approval:read',
            'customs:read', 'customs:create', 'customs:update', 'customs:write', 'customs:submit', 'customs:approve', 'customs:delete', 'customs:*',
            'ceisa:submit',
            'shipment:read', 'shipment:create', 'shipment:update', 'shipment:write', 'shipment:delete', 'shipment:*',
            'do:read', 'do:manage', 'do:write', 'do:*',
            'traffic:read', 'traffic:update', 'traffic:write', 'traffic:*',
            'finance:read', 'finance:create', 'finance:pay', 'finance:write', 'finance:approve', 'finance:delete', 'finance:*',
            'accounting:read', 'accounting:*', 'tax:read', 'tax:*',
            'crm:read', 'crm:sales', 'crm:communicate', 'crm:write', 'crm:delete', 'crm:*',
            'hrm:read', 'hrm:payroll', 'hrm:write', 'hrm:approve', 'hrm:*',
            'asset:read', 'asset:write', 'asset:*',
            'project:read', 'project:write', 'project:*',
            'calendar:read', 'calendar:write', 'calendar:*',
            'settings:read', 'settings:write', 'settings:*',
            'master:read', 'master:write', 'master:*',
            'ai:approve',
        ];

        $requestedScopes = array_values(array_unique(array_map('trim', $validated['scope_roles'])));
        foreach ($requestedScopes as $scope) {
            if (!in_array($scope, $allowedScopes, true)) {
                abort(422, "Scope MCP '{$scope}' tidak valid.");
            }
        }

        if (!$tokenOwner->isSuperAdmin()) {
            $scopePermissionMap = [
                'customs:read' => ['document.view'],
                'customs:create' => ['document.create'],
                'customs:update' => ['document.edit'],
                'customs:write' => ['document.create', 'document.edit'],
                'customs:submit' => ['ceisa.submit', 'document.submit'],
                'customs:approve' => ['document.approve'],
                'customs:delete' => ['document.delete', 'document.edit'],
                'ceisa:submit' => ['ceisa.submit', 'document.submit'],
                'shipment:read' => ['document.view', 'do.view', 'traffic.view'],
                'shipment:create' => ['document.create'],
                'shipment:update' => ['document.edit', 'do.manage', 'traffic.manage'],
                'shipment:write' => ['document.create', 'document.edit'],
                'shipment:delete' => ['document.delete', 'document.edit'],
                'do:read' => ['do.view'],
                'do:manage' => ['do.manage', 'do.process', 'do.release'],
                'do:write' => ['do.manage', 'do.process'],
                'traffic:read' => ['traffic.view'],
                'traffic:update' => ['traffic.manage', 'traffic.process'],
                'traffic:write' => ['traffic.manage', 'traffic.process'],
                'finance:read' => ['finance.view'],
                'finance:create' => ['finance.invoice', 'finance.bill', 'finance.manage'],
                'finance:pay' => ['finance.pay', 'finance.manage'],
                'finance:write' => ['finance.manage'],
                'finance:approve' => ['finance.ap_approve'],
                'finance:delete' => ['finance.manage'],
                'accounting:read' => ['accounting.view', 'finance.view'],
                'tax:read' => ['accounting.view', 'finance.view'],
                'crm:read' => ['crm.view'],
                'crm:sales' => ['crm.view', 'crm.manage'],
                'crm:communicate' => ['crm.manage'],
                'crm:write' => ['crm.manage'],
                'crm:delete' => ['crm.manage', 'crm.deal'],
                'hrm:read' => ['hrm.view'],
                'hrm:payroll' => ['hrm.payroll', 'hrm.manage'],
                'hrm:write' => ['hrm.manage'],
                'hrm:approve' => ['hrm.manage'],
                'asset:read' => ['hrm.view', 'accounting.view'],
                'asset:write' => ['hrm.manage'],
                'project:read' => ['project.view', 'dashboard.view'],
                'project:write' => ['project.manage', 'document.edit'],
                'calendar:read' => ['dashboard.view', 'document.view', 'hrm.view', 'crm.view'],
                'calendar:write' => ['dashboard.view', 'document.edit', 'hrm.manage', 'crm.manage'],
                'approval:read' => ['document.approve', 'finance.ap_approve', 'hrm.manage', 'ai.approve'],
                'ai:approve' => ['ai.approve'],
                'settings:read' => ['setting.view', 'setting.manage'],
                'settings:write' => ['setting.manage'],
                'master:read' => ['crm.view', 'finance.view', 'accounting.view', 'document.view'],
                'master:write' => ['crm.manage', 'finance.manage', 'accounting.manage', 'setting.manage'],
            ];

            foreach ($requestedScopes as $scope) {
                if ($scope === '*' || str_ends_with($scope, ':*') || str_starts_with($scope, 'governance:')) {
                    abort(403, "Forbidden: Hanya SuperAdmin yang boleh mengikat token MCP dengan scope wildcard atau governance ({$scope}).");
                }
                $requiredPerms = $scopePermissionMap[$scope] ?? null;
                if (!$requiredPerms || !$tokenOwner->hasAnyPermission($requiredPerms)) {
                    abort(403, "Forbidden: Akun '{$tokenOwner->name}' tidak memiliki izin RBAC yang sesuai untuk scope '{$scope}'.");
                }
            }
        }

        $validated['scope_roles'] = $requestedScopes;

        $expiresAt = match ($validated['expires_in'] ?? 'never') {
            '30_days' => now()->addDays(30),
            '90_days' => now()->addDays(90),
            '1_year'  => now()->addYear(),
            default   => null,
        };

        $result = McpCredential::generateToken(
            user: $tokenOwner,
            name: $validated['name'],
            scopes: $validated['scope_roles'],
            providerHint: $validated['provider_hint'],
            expiresAt: $expiresAt
        );

        \App\Models\AuditLog::record(
            'MCP_TOKEN_CREATED',
            McpCredential::class,
            $result['model']->id,
            null,
            [
                'name' => $result['model']->name,
                'owner_user_id' => $tokenOwner->id,
                'owner_name' => $tokenOwner->name,
                'scopes' => $result['model']->scope_roles,
            ],
            $user->id
        );

        return redirect()
            ->route('settings.mcp')
            ->with('success', 'Token Akses MCP berhasil dibuat! Harap simpan token ini sekarang, token hanya ditampilkan satu kali.')
            ->with('plain_token', $result['token'])
            ->with('token_name', $result['model']->name);
    }

    /**
     * Cabut / Nonaktifkan Kunci Akses MCP
     */
    public function revokeToken(Request $request, string $id): RedirectResponse
    {
        $token = McpCredential::findOrFail($id);
        $user = auth()->user();
        abort_unless(
            $user && ($token->user_id === $user->id || $user->isSuperAdmin() || $user->hasPermission('setting.manage')),
            403,
            'Forbidden: Anda tidak berhak mencabut token MCP milik pengguna lain.'
        );

        $token->update(['revoked_at' => now()]);

        \App\Models\AuditLog::record(
            'MCP_TOKEN_REVOKED',
            McpCredential::class,
            $token->id,
            null,
            ['name' => $token->name, 'revoked_at' => now()->toIso8601String()],
            $user->id
        );

        return redirect()
            ->route('settings.mcp')
            ->with('success', "Akses token '{$token->name}' berhasil dicabut.");
    }
}

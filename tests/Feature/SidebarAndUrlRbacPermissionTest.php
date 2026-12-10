<?php

namespace Tests\Feature;

use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Tests\TestCase;

class SidebarAndUrlRbacPermissionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
    }

    private function createUserWithPermissions(string $email, array $permissionCodes): User
    {
        $role = Role::create([
            'code' => 'CUSTOM-' . strtoupper(substr(md5($email), 0, 6)),
            'name' => 'Custom Role ' . $email,
        ]);

        if (!empty($permissionCodes)) {
            $permIds = Permission::whereIn('code', $permissionCodes)->pluck('id')->all();
            $role->permissions()->sync($permIds);
        }

        $user = User::create([
            'name' => 'User ' . $email,
            'email' => $email,
            'password' => Hash::make('password'),
            'is_active' => true,
        ]);
        $user->roles()->sync([$role->id]);

        return $user;
    }

    private function extractSidebarNavHtml(string $fullHtml): string
    {
        preg_match('/<aside\b.*?<nav\b[^>]*>(.*?)<\/nav>/s', $fullHtml, $matches);
        return $matches[1] ?? '';
    }

    public function test_zero_permission_user_sees_only_todo_list_and_gets_403_on_all_other_sidebar_urls(): void
    {
        $user = $this->createUserWithPermissions('minimal.noperms@agungtrans.co.id', []);

        // To-Do List is the ONLY sidebar menu accessible without role permissions
        $todoRes = $this->actingAs($user)->get(route('todos.index'));
        $todoRes->assertStatus(200);

        $sidebarNav = $this->extractSidebarNavHtml($todoRes->getContent());
        $this->assertNotEmpty($sidebarNav);

        // To-Do List IS visible in sidebar
        $this->assertStringContainsString('To-Do List', $sidebarNav);
        $this->assertStringContainsString(route('todos.index'), $sidebarNav);

        // Every other group header and menu label shown in screenshots must be HIDDEN
        $hiddenLabels = [
            'Dashboard',
            'Approval Center',
            'Tracking 11 Pos',
            'Project Management',
            'Kalender &amp; Agenda',
            'Email Center',
            'Laporan 4 Divisi',
            'KPI Per Step',
            'Semua Proyek',
            'BC 2.0 (PIB Impor)',
            'BC 3.0 (PEB Ekspor)',
            'Referensi CEISA &amp; Gateway',
            'Mapping Batch Import',
            'DO Pelayaran',
            'Traffic &amp; Pelabuhan',
            'Piutang &amp; Invoice Klien',
            'Deposit Klien (Saldo)',
            'Laporan PnL per Job',
            'Hutang Vendor Pelayaran',
            'Expense &amp; Pencairan Kas',
            'Kas &amp; Rekening Bank',
            'Akuntansi &amp; Jurnal',
            'Depresiasi, Revaluasi &amp; RKAP',
            'Absen &amp; Portal (ESS)',
            'Karyawan, Absensi &amp; Shift',
            'Kontrak, Libur, PTKP &amp; Exit',
            'Proses Payroll Bulanan',
            'Penawaran (Quotation &amp; SO)',
            'Kunjungan Sales (GPS Log)',
            'Salesman Tracking (Enterprise)',
            'Kotak Masuk Terpadu',
            'WhatsApp WABA Cloud',
            'Media Sosial Multi-Channel',
            'Master Klien, PIC &amp; Gudang',
            'Vendor Pelayaran &amp; Truk',
            'Kamus HS Code Klien',
            'Master Akun (COA)',
            'Master Komponen Biaya',
            'Aturan Pajak &amp; Kurs CEISA',
            'Master Aset &amp; Kategori',
            'Pengaturan Sistem',
            'Pengaturan Modul &amp; Fitur',
            'Pengguna, WABA &amp; Sistem',
            'Master Peran &amp; Akses (RBAC)',
            'Template Surat &amp; Dokumen',
            'Akun Email Divisi (IMAP/SMTP)',
            'Recycle Bin &amp; Pemulihan',
            'Error Log &amp; Diagnostik',
            'MCP Server Protocol',
            'Asisten AI &amp; HS Code',
        ];

        foreach ($hiddenLabels as $label) {
            $this->assertStringNotContainsString($label, $sidebarNav, "Label [{$label}] should be hidden in sidebar for zero-permission user.");
        }

        // Every protected sidebar route & alias MUST return 403 Forbidden
        $protectedRoutes = [
            route('dashboard'),
            route('approvals.index'),
            route('core.tracking.index'),
            route('projects.index'),
            route('calendar.index'),
            route('email-center.index'),
            route('reports.division.index'),
            route('reports.workflow-kpi.index'),
            route('core.document.index'),
            route('bc20.index'),
            route('bc30.index'),
            route('config.index'),
            route('core.import.sources.index'),
            route('core.do.index'),
            route('do.index'),
            route('core.traffic.index'),
            route('traffic.index'),
            route('finance.invoices.index'),
            route('finance.deposits.index'),
            route('finance.pnl'),
            route('finance.bills.index'),
            route('finance.approvals'),
            route('finance.cash-bank.index'),
            route('accounting.index'),
            route('accounting.governance.index'),
            route('hrm.portal'),
            route('my-portal'),
            route('hrm.index'),
            route('hrm.ops.index'),
            route('hrm.payrolls.create'),
            route('crm.quotations.index'),
            route('crm.sales-visits.index'),
            route('crm.sales-tracking.index'),
            route('inbox.index'),
            route('whatsapp.index'),
            route('social-media.index'),
            route('crm.index'),
            route('vendors.index'),
            route('core.client-hs-codes.index'),
            route('accounting.coa.index'),
            route('finance.cost-items.index'),
            route('finance.tax.index'),
            route('assets.index'),
            route('setting.index'),
            route('setting.index', ['tab' => 'feature_modules']),
            route('settings.roles.index'),
            route('settings.templates.index'),
            route('email-center.accounts'),
            route('settings.recycle-bin.index'),
            route('settings.error-logs.index'),
            route('settings.mcp'),
            route('ai.index'),
        ];

        foreach ($protectedRoutes as $url) {
            $res = $this->actingAs($user)->get($url);
            $this->assertSame(
                403,
                $res->getStatusCode(),
                "Expected 403 Forbidden for [{$url}] when accessed without role permissions, got {$res->getStatusCode()}."
            );
        }
    }

    public function test_granular_role_isolation_matches_sidebar_and_blocks_hidden_urls(): void
    {
        // 1. User with ONLY hrm.portal sees Absen & Portal (ESS), blocked from admin HRM routes & other modules
        $essUser = $this->createUserWithPermissions('ess.only@agungtrans.co.id', ['hrm.portal']);
        $essRes = $this->actingAs($essUser)->get(route('hrm.portal'));
        $essRes->assertStatus(200);
        $essSidebar = $this->extractSidebarNavHtml($essRes->getContent());
        $this->assertStringContainsString('Absen &amp; Portal (ESS)', $essSidebar);
        $this->assertStringNotContainsString('Karyawan, Absensi &amp; Shift', $essSidebar);
        $this->assertStringNotContainsString('Proses Payroll Bulanan', $essSidebar);
        $this->assertStringNotContainsString('DO Pelayaran', $essSidebar);
        $this->actingAs($essUser)->get(route('hrm.index'))->assertStatus(403);
        $this->actingAs($essUser)->get(route('hrm.ops.index'))->assertStatus(403);
        $this->actingAs($essUser)->get(route('hrm.payrolls.create'))->assertStatus(403);
        $this->actingAs($essUser)->get(route('finance.invoices.index'))->assertStatus(403);

        // 2. User with ONLY document.view cannot see or access Mapping Batch Import (requires document.edit|setting.manage)
        $docViewer = $this->createUserWithPermissions('doc.viewer@agungtrans.co.id', ['document.view']);
        $docRes = $this->actingAs($docViewer)->get(route('bc20.index'));
        $docRes->assertStatus(200);
        $docSidebar = $this->extractSidebarNavHtml($docRes->getContent());
        $this->assertStringContainsString('BC 2.0 (PIB Impor)', $docSidebar);
        $this->assertStringNotContainsString('Mapping Batch Import', $docSidebar);
        $this->assertStringNotContainsString('Piutang &amp; Invoice Klien', $docSidebar);
        $this->actingAs($docViewer)->get(route('core.import.sources.index'))->assertStatus(403);
        $this->actingAs($docViewer)->get(route('finance.invoices.index'))->assertStatus(403);
        $this->actingAs($docViewer)->get(route('hrm.portal'))->assertStatus(403);

        // 3. User with ONLY do.view sees DO Pelayaran & allowed links, blocked from Traffic, Finance, Setting, Dokumen index
        $doUser = $this->createUserWithPermissions('do.only@agungtrans.co.id', ['do.view']);
        $doRes = $this->actingAs($doUser)->get(route('core.do.index'));
        $doRes->assertStatus(200);
        $doSidebar = $this->extractSidebarNavHtml($doRes->getContent());
        $this->assertStringContainsString('DO Pelayaran', $doSidebar);
        $this->assertStringNotContainsString('Traffic &amp; Pelabuhan', $doSidebar);
        $this->assertStringNotContainsString('Akuntansi &amp; Jurnal', $doSidebar);
        $this->actingAs($doUser)->get(route('core.traffic.index'))->assertStatus(403);
        $this->actingAs($doUser)->get(route('traffic.index'))->assertStatus(403);
        $this->actingAs($doUser)->get(route('accounting.index'))->assertStatus(403);
        $this->actingAs($doUser)->get(route('core.document.index'))->assertStatus(403);
        $this->actingAs($doUser)->get(route('setting.index'))->assertStatus(403);

        // 4. User with ONLY finance.view sees Finance, cannot access Accounting Governance or Setting
        $finOnly = $this->createUserWithPermissions('fin.only@agungtrans.co.id', ['finance.view']);
        $finRes = $this->actingAs($finOnly)->get(route('finance.invoices.index'));
        $finRes->assertStatus(200);
        $finSidebar = $this->extractSidebarNavHtml($finRes->getContent());
        $this->assertStringContainsString('Piutang &amp; Invoice Klien', $finSidebar);
        $this->assertStringNotContainsString('Depresiasi, Revaluasi &amp; RKAP', $finSidebar);
        $this->actingAs($finOnly)->get(route('accounting.index'))->assertStatus(403);
        $this->actingAs($finOnly)->get(route('accounting.governance.index'))->assertStatus(403);
        $this->actingAs($finOnly)->get(route('finance.deposits.index'))->assertStatus(200);

        // 5. User with ONLY setting.view sees setting views, blocked from setting.manage-only routes & CEISA config
        $settingViewer = $this->createUserWithPermissions('setting.viewer@agungtrans.co.id', ['setting.view']);
        $setRes = $this->actingAs($settingViewer)->get(route('setting.index'));
        $setRes->assertStatus(200);
        $setSidebar = $this->extractSidebarNavHtml($setRes->getContent());
        $this->assertStringContainsString('Master Peran &amp; Akses (RBAC)', $setSidebar);
        $this->assertStringContainsString('Error Log &amp; Diagnostik', $setSidebar);
        $this->assertStringNotContainsString('Akun Email Divisi (IMAP/SMTP)', $setSidebar);
        $this->assertStringNotContainsString('Recycle Bin &amp; Pemulihan', $setSidebar);
        $this->assertStringNotContainsString('Asisten AI &amp; HS Code', $setSidebar);
        $this->actingAs($settingViewer)->get(route('settings.roles.index'))->assertStatus(200);
        $this->actingAs($settingViewer)->get(route('settings.error-logs.index'))->assertStatus(200);
        $this->actingAs($settingViewer)->get(route('email-center.accounts'))->assertStatus(403);
        $this->actingAs($settingViewer)->get(route('settings.recycle-bin.index'))->assertStatus(403);
        $this->actingAs($settingViewer)->get(route('ai.index'))->assertStatus(403);
        $this->actingAs($settingViewer)->get(route('config.index'))->assertStatus(403);
    }
}

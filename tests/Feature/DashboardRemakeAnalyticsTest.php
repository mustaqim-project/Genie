<?php

namespace Tests\Feature;

use App\Models\AttendanceLog;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Models\VendorBill;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class DashboardRemakeAnalyticsTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;
    protected Client $clientA;
    protected Client $clientB;
    protected CashBankAccount $bca;
    protected CashBankAccount $mandiri;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
        $this->clientA = Client::firstOrFail();
        $this->clientB = Client::create([
            'name' => 'PT Klien Beta Logistik',
            'code' => 'BETA-' . strtoupper(Str::random(4)),
            'npwp' => '0199988877766655',
            'address' => 'Surabaya',
            'status' => 'ACTIVE',
        ]);
        $this->bca = CashBankAccount::where('bank', 'like', '%BCA%')->first() ?? CashBankAccount::firstOrFail();
        $this->mandiri = CashBankAccount::where('id', '!=', $this->bca->id)->first() ?? $this->bca;
    }

    public function test_1_dashboard_displays_pib_peb_completed_vs_running_and_treasury_with_filters(): void
    {
        // PIB: 1 selesai (SPPB), 1 berjalan (BILLING)
        CeisaDocument::create([
            'nomor_aju' => '000020AGO29220261215010001',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'Tanjung Priok',
            'status' => 'SPPB',
        ]);
        CeisaDocument::create([
            'nomor_aju' => '000020AGO29220261215010002',
            'jenis_dokumen' => '20',
            'kode_kantor' => '040300',
            'nama_kantor' => 'Tanjung Priok',
            'status' => 'BILLING',
        ]);
        // PEB: 1 selesai (NPE), 1 berjalan (DRAFT)
        CeisaDocument::create([
            'nomor_aju' => '000030AGO29220261215010003',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'Tanjung Priok',
            'status' => 'NPE',
        ]);
        CeisaDocument::create([
            'nomor_aju' => '000030AGO29220261215010004',
            'jenis_dokumen' => '30',
            'kode_kantor' => '040300',
            'nama_kantor' => 'Tanjung Priok',
            'status' => 'DRAFT',
        ]);

        // Treasury CashBank + AR Client A vs Client B + AP
        CashBankTransaction::create([
            'account_id' => $this->bca->id,
            'trx_date' => now()->toDateString(),
            'amount' => 25000000,
            'description' => 'Saldo Tes BCA',
        ]);
        if ($this->mandiri->id !== $this->bca->id) {
            CashBankTransaction::create([
                'account_id' => $this->mandiri->id,
                'trx_date' => now()->toDateString(),
                'amount' => 10000000,
                'description' => 'Saldo Tes Mandiri',
            ]);
        }

        ClientInvoice::create([
            'invoice_no' => 'INV-DASH-A1',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'client_id' => $this->clientA->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'jasa_ppjk_idr' => 7000000,
            'total_tagihan_idr' => 7000000,
            'sisa_tagihan_idr' => 7000000,
            'status' => 'UNPAID',
        ]);
        ClientInvoice::create([
            'invoice_no' => 'INV-DASH-B1',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'client_id' => $this->clientB->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(7)->toDateString(),
            'jasa_ppjk_idr' => 3000000,
            'total_tagihan_idr' => 3000000,
            'sisa_tagihan_idr' => 3000000,
            'status' => 'UNPAID',
        ]);

        $res = $this->actingAs($this->admin)->get(route('dashboard'));
        $res->assertOk()
            ->assertSee('Impor (PIB BC 2.0)')
            ->assertSee('Ekspor (PEB BC 3.0)')
            ->assertSee('Selesai')
            ->assertSee('Berjalan')
            ->assertSee('Total Saldo Kas &amp; Bank', false)
            ->assertSee('Total Piutang Klien (AR)')
            ->assertSee('Total Hutang Vendor (AP)');

        $customs = $res->viewData('customsSummary');
        $this->assertTrue($customs['enabled']);
        $this->assertGreaterThanOrEqual(1, $customs['pib_selesai']);
        $this->assertGreaterThanOrEqual(1, $customs['pib_berjalan']);
        $this->assertGreaterThanOrEqual(1, $customs['peb_selesai']);
        $this->assertGreaterThanOrEqual(1, $customs['peb_berjalan']);

        // Filter khusus Client B + Akun BCA
        $filtered = $this->actingAs($this->admin)->get(route('dashboard', [
            'fin_period' => 'this_month',
            'fin_client_id' => $this->clientB->id,
            'fin_account_id' => $this->bca->id,
        ]));
        $filtered->assertOk();
        $trFiltered = $filtered->viewData('treasuryStats');
        $this->assertEqualsWithDelta(3000000.0, (float) $trFiltered['ar_total'], 0.01);
        $this->assertSame(1, $trFiltered['ar_count']);
    }

    public function test_2_dashboard_displays_employee_attendance_late_and_leave_counts(): void
    {
        $emp = Employee::create([
            'nik' => 'EMP-DASH-' . rand(100, 999),
            'full_name' => 'Budi Santoso Operasional',
            'position' => 'Staf PPJK',
            'team' => 'DOKUMEN',
            'work_mode' => 'WFO',
            'start_date' => now()->subMonths(6)->toDateString(),
            'status' => 'ACTIVE',
        ]);

        AttendanceLog::create([
            'employee_id' => $emp->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->startOfDay()->addHours(9)->addMinutes(20),
            'late_minutes' => 20,
            'valid' => true,
        ]);
        AttendanceLog::create([
            'employee_id' => $emp->id,
            'kind' => 'CLOCK_IN',
            'at' => now()->subDay()->startOfDay()->addHours(9)->addMinutes(15),
            'late_minutes' => 15,
            'valid' => true,
        ]);
        LeaveRequest::create([
            'employee_id' => $emp->id,
            'kind' => 'IZIN_KELUARGA',
            'from_date' => now()->toDateString(),
            'to_date' => now()->toDateString(),
            'status' => 'APPROVED',
        ]);

        $res = $this->actingAs($this->admin)->get(route('dashboard', ['hrm_period' => 'this_month']));
        $res->assertOk()
            ->assertSee('Absensi Kepegawaian')
            ->assertSee('Budi Santoso Operasional')
            ->assertSee('2x (35 mnt)')
            ->assertSee('1x')
            ->assertSee(route('hrm.employees.show', $emp->id), false);
    }

    public function test_3_dashboard_displays_overdue_do_traffic_ar_ap_with_target_links_and_project_pnl(): void
    {
        $shpDoOverdue = Shipment::create([
            'project_no' => 'SHP-OVD-DO-01',
            'client_id' => $this->clientA->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-OVD-DO-01',
            'do_expired_at' => now()->subDays(3),
            'status_tahap' => 'DO_PROCESSING',
            'created_by_user_id' => $this->admin->id,
        ]);

        $shpTrfOverdue = Shipment::create([
            'project_no' => 'SHP-OVD-TRF-01',
            'client_id' => $this->clientA->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-OVD-TRF-01',
            'eta_date' => now()->subDays(4),
            'status_tahap' => 'CEISA_SUBMITTED',
            'created_by_user_id' => $this->admin->id,
        ]);

        // Project untuk PnL + Overdue AR + Overdue AP
        $shpPnl = Shipment::create([
            'project_no' => 'SHP-PNL-DASH-01',
            'client_id' => $this->clientA->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-PNL-01',
            'status_tahap' => 'INVOICED_P19',
            'created_by_user_id' => $this->admin->id,
        ]);

        $invOverdue = ClientInvoice::create([
            'invoice_no' => 'INV-OVD-DASH-01',
            'invoice_type' => ClientInvoice::TYPE_JASA,
            'shipment_id' => $shpPnl->id,
            'client_id' => $this->clientA->id,
            'tanggal' => now()->subDays(20)->toDateString(),
            'jatuh_tempo' => now()->subDays(5)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'total_tagihan_idr' => 10000000,
            'sisa_tagihan_idr' => 10000000,
            'status' => 'UNPAID',
        ]);

        $billOverdue = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'shipment_id' => $shpPnl->id,
            'ref_no' => 'VB-OVD-DASH-01',
            'amount' => 4000000,
            'due_date' => now()->subDays(2)->toDateString(),
            'status' => 'APPROVED',
        ]);

        $res = $this->actingAs($this->admin)->get(route('dashboard'));
        $res->assertOk()
            ->assertSee('SHP-OVD-DO-01')
            ->assertSee(route('core.do.index', ['search' => 'SHP-OVD-DO-01']), false)
            ->assertSee('SHP-OVD-TRF-01')
            ->assertSee(route('core.traffic.index', ['search' => 'SHP-OVD-TRF-01']), false)
            ->assertSee('INV-OVD-DASH-01')
            ->assertSee(route('finance.invoices.show', $invOverdue->id), false)
            ->assertSee('VB-OVD-DASH-01')
            ->assertSee(route('finance.bills.index', ['search' => 'VB-OVD-DASH-01']), false)
            ->assertSee('Profit &amp; Loss (PnL) per Project', false)
            ->assertSee('SHP-PNL-DASH-01')
            ->assertSee(route('core.document.show', $shpPnl->id), false);

        $pnlRows = collect($res->viewData('projectPnl')['rows'])->keyBy('project_no');
        $this->assertTrue($pnlRows->has('SHP-PNL-DASH-01'));
        $row = $pnlRows->get('SHP-PNL-DASH-01');
        $this->assertEqualsWithDelta(10000000.0, (float) $row['revenue'], 0.01);
        $this->assertEqualsWithDelta(4000000.0, (float) $row['cost'], 0.01);
        $this->assertEqualsWithDelta(6000000.0, (float) $row['profit'], 0.01);
        $this->assertEqualsWithDelta(60.0, (float) $row['margin_pct'], 0.1);
    }

    public function test_4_minimal_dashboard_user_does_not_leak_restricted_finance_hrm_or_overdue_sections(): void
    {
        $role = Role::create([
            'name' => 'Dashboard Only Role',
            'code' => 'DASH_ONLY_' . strtoupper(Str::random(4)),
        ]);
        $dashPerm = Permission::where('code', 'dashboard.view')->firstOrFail();
        $role->permissions()->attach($dashPerm->id);

        $basicUser = User::factory()->create();
        $basicUser->roles()->attach($role->id);

        $this->actingAs($basicUser)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSee('To-Do List Kegiatan Hari Ini')
            ->assertDontSee('Total Saldo Kas &amp; Bank', false)
            ->assertDontSee('Profit &amp; Loss (PnL) per Project', false)
            ->assertDontSee('Absensi Kepegawaian')
            ->assertDontSee('Daftar Jatuh Tempo &amp; Terlambat (Overdue)', false);
    }
}

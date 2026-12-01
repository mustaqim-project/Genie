<?php

namespace Tests\Feature;

use App\Models\AnnualBudget;
use App\Models\Asset;
use App\Models\AssetDepreciationLog;
use App\Models\AttendanceLog;
use App\Models\BankReconciliationBatch;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\CompanyDeed;
use App\Models\DoPaymentRequest;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\ExitClearance;
use App\Models\ExpenseRequest;
use App\Models\HsCode;
use App\Models\MessengerTask;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shareholder;
use App\Models\Shipment;
use App\Models\ShipmentItem;
use App\Models\SuratTugasPengeluaran;
use App\Models\TruckingPortalToken;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\Hrm\HrmPolicyCalculator;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use PhpOffice\PhpSpreadsheet\Spreadsheet;
use PhpOffice\PhpSpreadsheet\Writer\Xlsx;
use Tests\TestCase;

class MeetingBacklogOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private function makeAdminUser(array $permissionNames = []): User
    {
        $role = Role::firstOrCreate(
            ['code' => 'R-ADM'],
            ['name' => 'Administrator Sistem']
        );

        $permIds = [];
        foreach ($permissionNames as $pName) {
            $perm = Permission::firstOrCreate(
                ['code' => $pName],
                ['name' => $pName, 'module' => explode('.', $pName)[0] ?? 'core']
            );
            $permIds[] = $perm->id;
        }
        if (!empty($permIds)) {
            $role->permissions()->syncWithoutDetaching($permIds);
        }

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->attach($role->id);
        return $user;
    }

    private function actingAsAdmin(): User
    {
        $user = $this->makeAdminUser(['document.view', 'document.create', 'document.edit', 'document.verify', 'document.approve']);
        $this->actingAs($user);
        return $user;
    }

    public function test_modules_1_to_3_tax_invoice_split_pib_peb_review_guard_and_do_enhancements(): void
    {
        foreach ([
            ['code' => '1-1130', 'name' => 'Bank BCA', 'type' => 'ASSET'],
            ['code' => '1-1200', 'name' => 'Piutang Usaha Klien', 'type' => 'ASSET'],
            ['code' => '1-1300', 'name' => 'Piutang Talangan', 'type' => 'ASSET'],
            ['code' => '2-1600', 'name' => 'PPN Keluaran', 'type' => 'LIABILITY'],
            ['code' => '4-1100', 'name' => 'Pendapatan Jasa', 'type' => 'REVENUE'],
            ['code' => '4-1200', 'name' => 'Pendapatan Trucking', 'type' => 'REVENUE'],
            ['code' => '4-1300', 'name' => 'Pendapatan Handling', 'type' => 'REVENUE'],
        ] as $coa) {
            ChartOfAccount::create($coa);
        }
        CashBankAccount::create(['name' => 'BCA Utama', 'bank' => 'BCA', 'account_no' => '00112233', 'currency' => 'IDR']);

        $user = $this->makeAdminUser([
            'setting.manage', 'document.view', 'document.create', 'document.edit', 'document.verify',
            'document.approve', 'finance.view', 'finance.manage', 'finance.invoice', 'finance.pay',
            'do.view', 'do.process', 'do.release', 'do.manage',
        ]);
        $this->actingAs($user);

        // 1. Settings Tax + HRM Config
        $this->post('/setting/features', [
            'finance_default_payment_terms_days' => 30,
            'finance_ppn_rate_pct' => 11.0,
            'finance_ppn_jasa_rate_pct' => 1.1,
            'finance_pph23_rate_pct' => 2.0,
            'finance_pph_final_rate_pct' => 0.5,
            'hrm_grace_period_minutes' => 15,
            'hrm_late_fine_per_10m_idr' => 5000,
            'hrm_cutoff_day' => 25,
            'hrm_saturday_end_time' => '12:00',
            'hrm_saturday_incentive_idr' => 50000,
            'hrm_overtime_hourly_idr' => 10000,
            'hrm_overtime_meal_idr' => 15000,
            'crm_surat_kuasa_min_days' => 30,
            'crm_max_discount_without_approval_pct' => 10,
            'core_default_free_time_days' => 7,
            'sales_geofence_radius_m' => 200,
            'sales_ping_interval_sec' => 30,
        ])->assertRedirect();

        $client = Client::create([
            'code' => 'CL-MOD1',
            'name' => 'PT Maju Ekspor Impor',
            'nama_perusahaan' => 'PT Maju Ekspor Impor',
            'email' => 'client@maju.test',
            'is_active' => true,
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-MOD-001',
            'shipment_number' => 'SHP-MOD-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-998877',
            'status_tahap' => 'DO_PROCESSING',
            'created_by_user_id' => $user->id,
        ]);

        $item = ShipmentItem::create([
            'shipment_id' => $shipment->id,
            'nomor_urut' => 1,
            'kode_hs' => '8452.29.00',
            'uraian_barang' => 'Mesin Jahit Industri',
            'jumlah_kemasan' => 10,
            'jenis_kemasan' => 'CTN',
            'nilai_fob' => 10000,
        ]);

        // 2. Module 2: Send Review Link -> Billing Blocked until Approved -> Left/Right Comment -> Approve
        $this->post("/core/document/{$shipment->id}/review/send-email", [
            'recipient_email' => 'client@maju.test',
        ])->assertRedirect();

        $shipment->refresh();
        $this->assertNotNull($shipment->portal_token);
        $this->assertNotNull($shipment->doc_review_sent_at);

        // Billing blocked while pending review!
        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 5000000,
        ])->assertSessionHas('error');

        // Customer adds Left & Right comments on Item & Header
        $this->post("/portal/track/{$shipment->portal_token}/review/comment", [
            'section_key' => 'items',
            'side' => 'left',
            'shipment_item_id' => $item->id,
            'comment' => 'Cek ulang HS Code sisi kiri.',
        ])->assertRedirect();

        $this->post("/portal/track/{$shipment->portal_token}/review/comment", [
            'section_key' => 'items',
            'side' => 'right',
            'shipment_item_id' => $item->id,
            'comment' => 'Tarif BM sisi kanan mohon konfirmasi.',
        ])->assertRedirect();

        $this->assertSame('CHANGES_REQUESTED', $shipment->fresh()->doc_review_status);

        // Customer Approves Draft PIB
        $this->post("/portal/track/{$shipment->portal_token}/review/approve", [
            'signer_name' => 'Budi Santoso',
        ])->assertRedirect();

        $this->assertSame('APPROVED', $shipment->fresh()->doc_review_status);

        // Packing List Excel Import
        HsCode::create(['code' => '7308.90.00', 'description' => 'Baja Konstruksi Bolt', 'duty_bm' => 10, 'duty_ppn' => 11, 'duty_pph' => 2.5, 'satuan' => 'PCS']);
        $csvPl = UploadedFile::fake()->createWithContent('pl.csv', "Item,Keterangan,Qty\nBaja Konstruksi,Ukuran M12,200\n");
        $this->post("/core/document/{$shipment->id}/import-packing-list-excel", [
            'excel_file' => $csvPl,
        ])->assertSessionHas('success');
        $this->assertEquals(2, $shipment->items()->count());

        // 1B. Create Invoice Jasa + Invoice Rembes & verify PnL separation
        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'invoice_type' => 'JASA',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'hpp_idr' => 4000000,
            'pph_type' => 'PPH_23',
        ])->assertRedirect();

        $this->post('/finance/invoices/store', [
            'client_id' => $client->id,
            'shipment_id' => $shipment->id,
            'invoice_type' => 'REMBES',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'talangan_pabean_idr' => 25000000,
            'hpp_idr' => 25000000,
        ])->assertRedirect();

        $pnlRes = $this->get('/finance/pnl');
        $pnlRes->assertStatus(200);
        // Revisi: Rembes masuk ke Omzet (10,110,000 + 25,000,000 = 35,110,000) dan biaya dikeluarkan juga diperhitungkan (4M + 25M = 29M)!
        $pnlRes->assertViewHas('totalRevenue', fn ($val) => abs((float) $val - 35110000.0) < 10.0);
        $pnlRes->assertViewHas('totalRembes', fn ($val) => abs((float) $val - 25000000.0) < 10.0);
        $pnlRes->assertViewHas('totalGrossProfit', fn ($val) => abs((float) $val - 6110000.0) < 10.0);

        $invJasa = ClientInvoice::where('invoice_type', 'JASA')->firstOrFail();
        // Partial payment -> Revision
        $this->post("/finance/invoices/{$invJasa->id}/partial-pay", [
            'amount' => 3000000,
            'payment_date' => now()->toDateString(),
        ])->assertRedirect();
        $this->assertSame('PARTIALLY_PAID', $invJasa->fresh()->status);

        $this->post("/finance/invoices/{$invJasa->id}/revise", [
            'revision_reason' => 'Penyesuaian harga addendum',
        ])->assertRedirect();
        $this->assertTrue(ClientInvoice::where('parent_invoice_id', $invJasa->id)->exists());

        // 3. Module 3: DO ETA Edit + Flexible Upload + Download All PDF + Surat Tugas DO/SPJM + Payment Opsi 2
        $this->post("/core/do/{$shipment->id}/eta", ['eta_date' => '2026-12-10 10:00:00'])->assertRedirect();
        $this->post("/core/do/{$shipment->id}/documents", [
            'title' => 'Surat Pengantar DO Bebas',
            'file' => UploadedFile::fake()->create('do_scan.pdf', 5, 'application/pdf'),
        ])->assertRedirect();
        $this->get("/core/do/{$shipment->id}/download-all-pdf")->assertStatus(200);
        $this->get("/print/shipments/{$shipment->id}/surat-tugas-do")->assertStatus(200);
        $this->get("/print/shipments/{$shipment->id}/surat-tugas-spjm")->assertStatus(200);

        $this->post("/core/do/{$shipment->id}/payment-request", [
            'payment_option' => 'CLIENT_PAY',
            'amount_idr' => 4500000,
            'vendor_name' => 'Maersk Line',
            'bank_account_info' => 'Mandiri 1200012345',
        ])->assertRedirect();

        $doReq = DoPaymentRequest::firstOrFail();
        $this->post("/portal/track/{$shipment->portal_token}/do-payment/{$doReq->id}/proof", [
            'proof_file' => UploadedFile::fake()->create('bukti_do.pdf', 5, 'application/pdf'),
        ])->assertRedirect();
        $this->assertSame('PROOF_UPLOADED', $doReq->fresh()->status);
    }

    public function test_modules_4_to_7_recon_expense_traffic_hrm_and_accounting(): void
    {
        $user = $this->makeAdminUser([
            'finance.view', 'finance.manage', 'finance.pay', 'finance.bill', 'finance.ap_approve',
            'traffic.view', 'traffic.process', 'traffic.manage',
            'hrm.view', 'hrm.manage',
            'accounting.view', 'accounting.manage',
        ]);
        $this->actingAs($user);

        $bca = CashBankAccount::create(['name' => 'BCA Operasional', 'bank' => 'BCA', 'account_no' => '1234567890', 'currency' => 'IDR', 'is_active' => true]);
        $trx = CashBankTransaction::create([
            'account_id' => $bca->id,
            'trx_date' => '2026-12-01',
            'amount' => 15000000,
            'description' => 'Pelunasan Invoice Client',
            'reconciled' => false,
            'ref_type' => 'MANUAL',
        ]);
        // Opening balance for VendorBill payment
        CashBankTransaction::create([
            'account_id' => $bca->id,
            'trx_date' => '2026-12-01',
            'amount' => 50000000,
            'description' => 'Saldo Awal',
            'reconciled' => true,
        ]);

        // Module 4A: BCA XLSX Bank Reconciliation
        $spreadsheet = new Spreadsheet();
        $sheet = $spreadsheet->getActiveSheet();
        $sheet->fromArray([
            ['Tanggal', 'Keterangan', 'Kredit', 'Debit'],
            ['2026-12-01', 'TRSF INVA CLIENT', 15000000, 0],
            ['2026-12-02', 'BIAYA ADM BANK', 0, 25000],
        ], null, 'A1');
        $xlsxPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'bca_test.xlsx';
        (new Xlsx($spreadsheet))->save($xlsxPath);
        $xlsxFile = new UploadedFile($xlsxPath, 'bca_test.xlsx', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', null, true);

        $this->post('/finance/cash-bank/reconcile-center/import', [
            'bank_code' => 'BCA',
            'account_id' => $bca->id,
            'date_from' => '2026-12-01',
            'date_to' => '2026-12-31',
            'statement_file' => $xlsxFile,
        ])->assertRedirect();

        $batch = BankReconciliationBatch::firstOrFail();
        $this->assertSame(2, $batch->total_lines);
        $this->assertSame(1, $batch->matched_count);
        $this->assertTrue((bool) $trx->fresh()->reconciled);

        // Module 4B: VendorBill Partial AP + Expense Request Flow
        $bill = VendorBill::create([
            'vendor_type' => 'TRUCKING',
            'ref_no' => 'BILL-TRK-01',
            'amount' => 4000000,
            'due_date' => '2026-12-20',
            'status' => 'APPROVED',
        ]);
        $this->post("/finance/bills/{$bill->id}/pay", [
            'account_id' => $bca->id,
            'paid_at' => '2026-12-01',
            'amount' => 1500000,
        ])->assertRedirect();
        $this->assertSame('PARTIAL', $bill->fresh()->status);

        $this->post('/finance/expenses/store', [
            'requester_division' => 'TRAFFIC',
            'category' => 'LOLO',
            'description' => 'Biaya Lift Off Priok',
            'amount_idr' => 750000,
        ])->assertRedirect();
        $exp = ExpenseRequest::firstOrFail();
        $this->post("/finance/expenses/{$exp->id}/approve")->assertRedirect();
        $this->post("/finance/expenses/{$exp->id}/pay", ['account_id' => $bca->id])->assertRedirect();
        $this->assertSame('PAID', $exp->fresh()->status);

        // Module 5: Traffic Surat Tugas, Trucking Portal Sync to Shipment, Messenger
        $clientTrf = Client::create([
            'code' => 'CL-TRF',
            'name' => 'PT Klien Traffic',
            'nama_perusahaan' => 'PT Klien Traffic',
            'is_active' => true,
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-TRF-001',
            'shipment_number' => 'SHP-TRF-001',
            'client_id' => $clientTrf->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-TRF-001',
            'status_tahap' => 'TRAFFIC_SPPB',
            'created_by_user_id' => $user->id,
        ]);
        $this->post('/core/traffic/ops/surat-tugas', [
            'shipment_id' => $shipment->id,
            'transport_mode' => 'SEA',
            'cargo_type' => 'FCL',
            'tonnage_kg' => 18500,
            'warehouse_name' => 'Gudang Marunda',
        ])->assertRedirect();
        $this->assertSame(1, SuratTugasPengeluaran::count());

        $this->post('/core/traffic/ops/trucking-portal', [
            'shipment_id' => $shipment->id,
            'vendor_name' => 'PT Truk Nusantara',
        ])->assertRedirect();
        $trkToken = TruckingPortalToken::firstOrFail();
        $this->post("/trucking-portal/{$trkToken->token}", [
            'driver_name' => 'Pak Slamet',
            'driver_phone' => '08123456789',
            'truck_plate_number' => 'B 9999 TRK',
        ])->assertRedirect();
        $this->assertSame('Pak Slamet', $shipment->fresh()->driver_name);
        $this->assertSame('08123456789', $shipment->fresh()->driver_phone);

        $this->post('/core/traffic/ops/messenger', [
            'shipment_id' => $shipment->id,
            'task_type' => 'KIRIM',
            'destination' => 'Pelabuhan Priok',
            'document_item' => 'BL Asli',
        ])->assertRedirect();
        $mTask = MessengerTask::firstOrFail();
        $this->post("/core/traffic/ops/messenger/{$mTask->id}/complete", ['action_status' => 'DELIVERED'])->assertRedirect();
        $this->assertSame('DELIVERED', $mTask->fresh()->status);

        // Module 6: HRM Exact Policy Rules + Payroll + PKWT H-14 + Exit Clearance
        $emp = Employee::create([
            'nik' => 'EMP-001',
            'full_name' => 'Andi Pratama',
            'position' => 'Operasional',
            'team' => 'TRAFFIC',
            'base_salary' => 5000000,
            'status' => 'ACTIVE',
        ]);
        $calc = app(HrmPolicyCalculator::class);

        // 08:15 on 08:00 shift (15m grace) -> NOT late
        $onTime = $calc->evaluateClockInRules($emp, Carbon::parse('2026-12-01 08:15:00'), 'WFO', '08:00');
        $this->assertSame(0, $onTime['late_minutes']);
        $this->assertEquals(0.0, $onTime['late_fine_idr']);

        // 08:28 -> 13m excess past 15m grace -> ceil(13/10) = 2 steps -> Rp10.000
        $late = $calc->evaluateClockInRules($emp, Carbon::parse('2026-12-01 08:28:00'), 'WFO', '08:00');
        $this->assertSame(13, $late['late_minutes']);
        $this->assertEquals(10000.0, $late['late_fine_idr']);

        // Saturday 2026-12-05 WFO = Rp50.000 vs WFH = Rp0
        $satWfo = $calc->evaluateClockInRules($emp, Carbon::parse('2026-12-05 08:05:00'), 'WFO', '08:00');
        $this->assertTrue($satWfo['is_saturday_incentive']);
        $this->assertEquals(50000.0, $satWfo['saturday_incentive_idr']);

        $satWfh = $calc->evaluateClockInRules($emp, Carbon::parse('2026-12-05 08:05:00'), 'WFH', '08:00');
        $this->assertFalse($satWfh['is_saturday_incentive']);
        $this->assertEquals(0.0, $satWfh['saturday_incentive_idr']);

        // Overtime 3h = 3*10k + 15k meal = 45k
        $ot3 = $calc->calculateOvertimePay(3.0);
        $this->assertEquals(45000.0, $ot3['total_idr']);

        // Store overtime + Attendance inside Cut-off 2026-12 -> Generate PayrollRun
        OvertimeRequest::create([
            'employee_id' => $emp->id,
            'work_date' => '2026-12-10',
            'hours' => 3,
            'computed_incentive_idr' => 30000,
            'computed_meal_idr' => 15000,
            'status' => 'APPROVED',
        ]);
        AttendanceLog::create([
            'employee_id' => $emp->id,
            'kind' => 'CLOCK_IN',
            'at' => Carbon::parse('2026-12-05 08:05:00'),
            'work_location_mode' => 'WFO',
            'late_minutes' => 13,
            'late_fine_idr' => 10000,
            'is_saturday_incentive' => true,
            'saturday_incentive_idr' => 50000,
            'valid' => true,
        ]);

        $this->post('/hrm/payroll/generate', ['period' => '2026-12'])->assertRedirect();
        $run = PayrollRun::where('period', '2026-12')->firstOrFail();
        $slip = Payslip::where('run_id', $run->id)->where('employee_id', $emp->id)->firstOrFail();
        $this->assertTrue($slip->lines()->where('label', 'like', '%Lembur%')->exists());
        $this->assertTrue($slip->lines()->where('label', 'like', '%Hari Sabtu%')->exists());
        $this->assertTrue($slip->lines()->where('label', 'like', '%Denda Keterlambatan%')->exists());

        // PKWT H-14 + Exit Clearance
        EmploymentContract::create([
            'employee_id' => $emp->id,
            'number' => 'PKWT-H14-01',
            'kind' => 'PKWT',
            'start_date' => now()->subMonths(11)->toDateString(),
            'end_date' => now()->addDays(10)->toDateString(),
        ]);
        $this->get('/hrm/ops')->assertStatus(200)->assertSee('PKWT-H14-01');
        $this->post('/hrm/ops/exit-clearances', [
            'employee_id' => $emp->id,
            'resignation_date' => now()->toDateString(),
            'last_working_date' => now()->addDays(5)->toDateString(),
            'reason' => 'Resign Baik',
        ])->assertRedirect();
        $this->assertSame(1, ExitClearance::count());

        // Module 7: Accounting Governance — Depreciation, Akta/Shareholders, Independent Budget
        Asset::create([
            'code' => 'AST-001',
            'name' => 'Truk Hino Dutro',
            'category' => 'VEHICLE',
            'purchase_value' => 360000000,
            'salvage_value' => 0,
            'useful_life_years' => 5,
            'depreciation_method' => 'STRAIGHT_LINE',
            'status' => 'AVAILABLE',
        ]);
        $this->post('/accounting/governance/depreciate', ['period_ym' => '2026-12'])->assertRedirect();
        $this->assertSame(1, AssetDepreciationLog::where('period_ym', '2026-12')->count());
        $this->assertEquals(6000000.0, (float) AssetDepreciationLog::first()->depreciation_amount_idr);

        $this->post('/accounting/governance/deeds', [
            'deed_number' => 'Akta No. 08',
            'deed_title' => 'Akta Pendirian PT',
            'deed_date' => '2024-01-15',
            'notary_name' => 'Notaris Hendra SH',
            'paid_up_capital_idr' => 1000000000,
        ])->assertRedirect();
        $this->post('/accounting/governance/shareholders', [
            'shareholder_name' => 'Agung Wijaya',
            'share_count' => 700,
            'nominal_per_share_idr' => 1000000,
            'ownership_pct' => 70,
            'effective_date' => '2024-01-15',
        ])->assertRedirect();
        $this->post('/accounting/governance/budgets', [
            'budget_year' => 2026,
            'division' => 'Traffic',
            'cost_center_name' => 'BBM & Tol Armada',
            'planned_amount_idr' => 120000000,
        ])->assertRedirect();

        $this->assertSame(1, CompanyDeed::count());
        $this->assertSame(1, Shareholder::count());
        $this->assertSame(1, AnnualBudget::count());
    }

    public function test_document_review_page_renders_full_pib_and_peb_pdf_with_left_right_comments(): void
    {
        $user = $this->makeAdminUser(['document.view', 'document.create', 'document.edit', 'document.verify', 'document.approve']);
        $this->actingAs($user);
        $client = Client::create([
            'code' => 'CLI-PDF-01',
            'name' => 'PT Sinar Jaya Tekstil Indonesia',
            'npwp' => '01.234.567.8-011.000',
            'nib' => '9120001234567',
            'email' => 'import@sinarjaya.test',
            'is_active' => true,
        ]);

        $pibShipment = Shipment::create([
            'project_no' => 'SHP-PDF-PIB-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'WHLU-SHAPRIOK-98124',
            'pelabuhan_muat' => 'CNSHA',
            'pelabuhan_bongkar' => 'IDTPP',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16200,
            'total_nilai_valuta' => 25000,
            'total_bruto' => 8500,
            'total_netto' => 7800,
            'status_tahap' => 'DRAFT_REVIEW',
            'created_by_user_id' => $user->id,
        ]);

        $item1 = ShipmentItem::create([
            'shipment_id' => $pibShipment->id,
            'nomor_urut' => 1,
            'kode_hs' => '8452.29.00',
            'uraian_barang' => 'Mesin Jahit Industri High Speed',
            'jumlah_kemasan' => 100,
            'jenis_kemasan' => 'CTN',
            'berat_netto' => 4500,
            'nilai_fob' => 15000,
        ]);

        ShipmentItem::create([
            'shipment_id' => $pibShipment->id,
            'nomor_urut' => 2,
            'kode_hs' => '8452.90.90',
            'uraian_barang' => 'Komponen Sparepart Mesin Jahit',
            'jumlah_kemasan' => 50,
            'jenis_kemasan' => 'CTN',
            'berat_netto' => 3300,
            'nilai_fob' => 10000,
        ]);

        $this->post(route('core.document.review.comment', $pibShipment->id), [
            'section_key' => 'parties',
            'side' => 'left',
            'comment' => 'Mohon pastikan NPWP Importir di PDF sesuai akta terbaru.',
        ])->assertRedirect();

        $this->post(route('core.document.review.comment', $pibShipment->id), [
            'section_key' => 'items',
            'side' => 'right',
            'shipment_item_id' => $item1->id,
            'comment' => 'Konfirmasi nilai FOB item #1 pada draft.',
        ])->assertRedirect();

        $this->post(route('core.document.review.checklist', $pibShipment->id), [
            'item_key' => 'kantor_jenis',
            'status' => 'approved',
        ])->assertRedirect();

        $this->assertSame('approved', $pibShipment->fresh()->doc_review_checklist['kantor_jenis']['status'] ?? null);

        $this->get(route('core.document.review', $pibShipment->id))
            ->assertOk()
            ->assertSee('PEMBERITAHUAN IMPOR BARANG (PIB)')
            ->assertSee('LEMBAR LANJUTAN')
            ->assertSee('DATA PUNGUTAN IMPOR (37–44)')
            ->assertSee('Checklist')
            ->assertSee('HALAMAN 1 - DATA UTAMA')
            ->assertSee('Draft PIB')
            ->assertSee('Lampiran Pendukung')
            ->assertDontSee('Komentar Sisi Kiri')
            ->assertDontSee('Komentar Sisi Kanan')
            ->assertDontSee('+ Kiri')
            ->assertDontSee('+ Kanan')
            ->assertSee('Mohon pastikan NPWP Importir di PDF sesuai akta terbaru.')
            ->assertSee('Konfirmasi nilai FOB item #1 pada draft.');

        $pebShipment = Shipment::create([
            'project_no' => 'SHP-PDF-PEB-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'EKSPORT_BC30',
            'nomor_bl_awb' => 'EGLV-990182740',
            'pelabuhan_muat' => 'IDTPP',
            'pelabuhan_bongkar' => 'SGSIN',
            'kode_valuta' => 'USD',
            'ndbm_kurs' => 16250,
            'total_nilai_valuta' => 42000,
            'status_tahap' => 'DRAFT_REVIEW',
            'created_by_user_id' => $user->id,
        ]);

        ShipmentItem::create([
            'shipment_id' => $pebShipment->id,
            'nomor_urut' => 1,
            'kode_hs' => '0901.11.10',
            'uraian_barang' => 'Indonesian Arabica Green Coffee Beans',
            'jumlah_kemasan' => 300,
            'jenis_kemasan' => 'BAGS',
            'berat_netto' => 18000,
            'nilai_fob' => 42000,
        ]);

        $this->get(route('core.document.review', $pebShipment->id))
            ->assertOk()
            ->assertSee('PEMBERITAHUAN EKSPOR BARANG (PEB) — BC 3.0')
            ->assertSee('Indonesian Arabica Green Coffee Beans')
            ->assertSee('Checklist')
            ->assertSee('Draft PEB')
            ->assertSee('Lampiran Pendukung')
            ->assertDontSee('Komentar Sisi Kiri')
            ->assertDontSee('Komentar Sisi Kanan');
    }
}

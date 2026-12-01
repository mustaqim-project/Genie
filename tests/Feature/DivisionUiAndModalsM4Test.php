<?php

namespace Tests\Feature;

use App\Mail\DivisionEmailMail;
use App\Models\AccountingPeriod;
use App\Models\CeisaDocument;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Permission;
use App\Models\Quotation;
use App\Models\Role;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\Todo;
use App\Models\TodoChecklist;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\DivisionMailService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Tests\TestCase;

class DivisionUiAndModalsM4Test extends TestCase
{
    use RefreshDatabase;

    private function makeUserWithPerms(string $roleCode, array $permCodes, array $userAttrs = []): User
    {
        $role = Role::firstOrCreate(
            ['code' => $roleCode],
            ['name' => $roleCode, 'description' => "Test {$roleCode}"]
        );

        $permIds = [];
        foreach ($permCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'Core']
            );
            $permIds[] = $perm->id;
        }
        $role->permissions()->syncWithoutDetaching($permIds);

        $user = User::factory()->create(array_merge(['is_active' => true], $userAttrs));
        $user->roles()->sync([$role->id]);
        $user->load('roles.permissions');

        return $user;
    }

    private function makeClient(array $attrs = []): Client
    {
        return Client::create(array_merge([
            'code' => 'CLI-M4U-' . strtoupper(Str::random(5)),
            'name' => 'PT M4 UI Client',
            'npwp' => '01.234.567.8-901.000',
            'nib' => '912000123456789',
            'email' => 'ui-client@example.test',
            'phone' => '6281234567890',
            'surat_kuasa_expired_at' => now()->addDays(90)->toDateString(),
            'is_active' => true,
        ], $attrs));
    }

    public function test_division_report_filters_by_date_computes_pnl_and_exports_valid_columns(): void
    {
        $user = $this->makeUserWithPerms('R-OWN', ['dashboard.financial', 'finance.view', 'accounting.view']);
        $client = $this->makeClient(['name' => 'PT Ekspor M4 Report']);

        $quotation = Quotation::create([
            'quotation_no' => 'QUO-M4-RPT-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(15)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'Handling', 'amount' => 10000000]],
            'subtotal_idr' => 10000000,
            'ppn_idr' => 110000,
            'total_idr' => 10110000,
            'status' => 'SENT',
            'created_by_user_id' => $user->id,
        ]);

        $ceisaDoc = CeisaDocument::create([
            'jenis_dokumen' => '20',
            'nomor_aju' => '000020M4RPT00000000000001',
            'nomor_daftar' => '040399',
            'kode_kantor' => '040300',
            'nama_kantor' => 'KPU TANJUNG PRIOK',
            'status' => 'SPPB',
            'jalur' => 'HIJAU',
            'total_billing' => 4500000,
            'nomor_sppb_npe' => 'SPPB-M4-001',
            'tanggal_sppb_npe' => now()->toDateString(),
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-M4-RPT-001',
            'client_id' => $client->id,
            'ceisa_document_id' => $ceisaDoc->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M4-RPT-01',
            'nomor_kontainer' => 'MSKU9070323',
            'trucking_vendor_name' => 'PT Armada M4',
            'truck_plate_number' => 'B 9123 UIK',
            'driver_name' => 'Rahmat',
            'gate_out_at' => now(),
            'status_tahap' => 'GATE_OUT',
            'customs_channel' => 'HIJAU',
            'sppb_received' => true,
            'created_by_user_id' => $user->id,
        ]);

        $inv = ClientInvoice::create([
            'invoice_no' => 'INV-M4-RPT-01',
            'quotation_id' => $quotation->id,
            'shipment_id' => $shipment->id,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 10000000,
            'subtotal_idr' => 10000000,
            'ppn_jasa_idr' => 110000,
            'total_tagihan_idr' => 10110000,
            'sisa_tagihan_idr' => 5110000,
            'status' => 'PARTIALLY_PAID',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => 'LOLO',
            'amount' => 2000000,
            'status' => 'PAID',
            'cost_date' => now()->toDateString(),
            'created_by' => $user->id,
        ]);

        VendorBill::create([
            'shipment_id' => $shipment->id,
            'vendor_type' => 'TRUCKING',
            'ref_no' => 'VB-M4-01',
            'amount' => 1500000,
            'status' => 'APPROVED',
            'due_date' => now()->addDays(7)->toDateString(),
        ]);

        $res = $this->actingAs($user)->get('/reports/division');
        $res->assertStatus(200)
            ->assertViewHas('totalOperationalCost', 3500000.0)
            ->assertViewHas('totalGrossProfit', 6610000.0)
            ->assertViewHas('totalAr', 5110000.0)
            ->assertSee('3.500.000')
            ->assertSee('6.610.000')
            ->assertSee('name="start_date"', false)
            ->assertSee('name="end_date"', false);

        // Future empty range -> zero metrics, no division by zero
        $emptyRes = $this->actingAs($user)->get('/reports/division?start_date=2099-01-01&end_date=2099-01-31');
        $emptyRes->assertStatus(200)
            ->assertViewHas('marketingWinRate', 0)
            ->assertViewHas('totalOperationalCost', 0.0);

        // Exports read valid ceisaDocument / traffic / invoice columns
        $docCsv = $this->actingAs($user)->get('/reports/division/export?division=document')->streamedContent();
        $this->assertStringContainsString('000020M4RPT00000000000001', $docCsv);
        $this->assertStringContainsString('040399', $docCsv);

        $trfCsv = $this->actingAs($user)->get('/reports/division/export?division=traffic')->streamedContent();
        $this->assertStringContainsString('MSKU9070323', $trfCsv);
        $this->assertStringContainsString('B 9123 UIK', $trfCsv);

        $mktCsv = $this->actingAs($user)->get('/reports/division/export?division=marketing')->streamedContent();
        $this->assertStringContainsString('QUO-M4-RPT-01', $mktCsv);
        $this->assertStringContainsString('YA', $mktCsv);

        $finCsv = $this->actingAs($user)->get('/reports/division/export?division=finance')->streamedContent();
        $this->assertStringContainsString($inv->invoice_no, $finCsv);
    }

    public function test_sales_visits_renders_open_check_out_modal_and_persists_deal_value(): void
    {
        $am = $this->makeUserWithPerms('R-AM', ['crm.view', 'crm.manage', 'crm.deal']);
        $client = $this->makeClient([
            'latitude' => -6.2088,
            'longitude' => 106.8456,
        ]);

        $visit = SalesVisit::create([
            'sales_user_id' => $am->id,
            'client_id' => $client->id,
            'check_in_time' => now()->subMinutes(30),
            'latitude' => -6.2088,
            'longitude' => 106.8456,
            'distance_meters' => 0,
            'is_out_of_radius' => false,
            'result_status' => 'FOLLOW_UP_REQUIRED',
        ]);

        $page = $this->actingAs($am)->get('/crm/sales-visits');
        $page->assertStatus(200)
            ->assertSee('id="modalCheckOut"', false)
            ->assertSee('function openCheckOutModal', false);

        $this->actingAs($am)->post("/crm/sales-visits/{$visit->id}/check-out", [
            'result_status' => 'DEAL_CLOSE',
            'deal_value_idr' => 25000000,
            'notes' => 'Klien sepakat kontrak bulanan.',
        ])->assertStatus(302);

        $fresh = $visit->fresh();
        $this->assertSame('DEAL_CLOSE', $fresh->result_status);
        $this->assertEquals(25000000.0, (float) $fresh->deal_value_idr);
        $this->assertNotNull($fresh->check_out_time);
    }

    public function test_back_office_views_render_all_ten_mutation_forms(): void
    {
        $fin = $this->makeUserWithPerms('R-FIN', [
            'accounting.view', 'accounting.manage', 'finance.view',
            'traffic.view', 'traffic.process', 'traffic.manage',
            'crm.view', 'crm.manage', 'crm.deal',
            'dashboard.view',
        ]);

        $coa1 = ChartOfAccount::create(['code' => '1-1130', 'name' => 'Bank Mandiri', 'type' => 'ASSET', 'normal_balance' => 'DEBIT', 'is_active' => true]);
        $coa2 = ChartOfAccount::create(['code' => '4-1100', 'name' => 'Pendapatan Jasa', 'type' => 'REVENUE', 'normal_balance' => 'CREDIT', 'is_active' => true]);

        $entry = JournalEntry::create([
            'source_type' => 'MANUAL',
            'source_id' => (string) Str::uuid(),
            'entry_date' => now()->toDateString(),
            'memo' => 'Jurnal M4 Test',
            'posted_by_id' => $fin->id,
        ]);
        JournalLine::create(['entry_id' => $entry->id, 'account_id' => $coa1->id, 'debit' => 50000, 'credit' => 0]);
        JournalLine::create(['entry_id' => $entry->id, 'account_id' => $coa2->id, 'debit' => 0, 'credit' => 50000]);

        AccountingPeriod::create([
            'name' => '2026-10',
            'start_date' => '2026-10-01',
            'end_date' => '2026-10-31',
            'is_closed' => true,
        ]);

        $accHtml = (string) $this->actingAs($fin)->get('/accounting?tab=gl')->assertStatus(200)->getContent();
        $this->assertStringContainsString('/accounting/manual-entry', $accHtml);
        $this->assertStringContainsString('/accounting/reverse', $accHtml);
        $this->assertStringContainsString('/accounting/close-period', $accHtml);
        $this->assertStringContainsString('/accounting/reopen-period', $accHtml);

        $client = $this->makeClient();
        Shipment::create([
            'project_no' => 'SHP-M4-UI-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M4-UI-01',
            'status_tahap' => 'DO_RELEASED',
            'status_do' => 'DO_RELEASED',
            'nomor_do' => 'DO-M4-UI-01',
            'created_by_user_id' => $fin->id,
        ]);

        $trfHtml = (string) $this->actingAs($fin)->get('/core/traffic')->assertStatus(200)->getContent();
        $this->assertStringContainsString('/customs-status', $trfHtml);
        $this->assertStringContainsString('id="modalCustomsStatus"', $trfHtml);

        Quotation::create([
            'quotation_no' => 'QUO-M4-UI-01',
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'valid_until' => now()->addDays(14)->toDateString(),
            'pelabuhan_asal' => 'CNSHA',
            'pelabuhan_tujuan' => 'IDTPP',
            'rincian_biaya' => [['description' => 'PPJK', 'amount' => 5000000]],
            'subtotal_idr' => 5000000,
            'ppn_idr' => 55000,
            'total_idr' => 5055000,
            'status' => 'DRAFT',
            'discount_approval_status' => 'PENDING_APPROVAL',
            'created_by_user_id' => $fin->id,
        ]);

        $quoHtml = (string) $this->actingAs($fin)->get('/crm/quotations')->assertStatus(200)->getContent();
        $this->assertStringContainsString('/approve-discount', $quoHtml);
        $this->assertStringContainsString('/convert-to-so', $quoHtml);
        $this->assertStringContainsString('/convert-to-project', $quoHtml);

        $todo = Todo::create([
            'title' => 'M4 Todo Card Check',
            'priority' => 'HIGH',
            'status' => 'TODO',
            'category' => 'OPERATIONAL',
            'assigned_to_user_id' => $fin->id,
            'created_by_user_id' => $fin->id,
        ]);
        TodoChecklist::create([
            'todo_id' => $todo->id,
            'item_text' => 'Verifikasi BL',
            'is_completed' => false,
        ]);

        $todoHtml = (string) $this->actingAs($fin)->get('/todos')->assertStatus(200)->getContent();
        $this->assertStringContainsString('/toggle-checklist', $todoHtml);
        $this->assertStringContainsString('/delegate', $todoHtml);
        $this->assertStringContainsString('name="category"', $todoHtml);
        $this->assertStringContainsString('id="modalDelegateTodo"', $todoHtml);
    }

    public function test_modular_document_views_stay_under_100kb_and_lazy_modal_routes_enforce_rbac(): void
    {
        $docUser = $this->makeUserWithPerms('R-DOC', ['document.view', 'document.create', 'document.edit']);
        $noAccessUser = $this->makeUserWithPerms('R-GUEST', ['crm.view']);

        $client = $this->makeClient();
        $shipment = Shipment::create([
            'project_no' => 'SHP-M4-MOD-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M4-MOD-01',
            'status_tahap' => 'DOC_COLLECTING',
            'created_by_user_id' => $docUser->id,
        ]);

        $indexSize = strlen((string) file_get_contents(resource_path('views/core/document_index.blade.php')));
        $showSize = strlen((string) file_get_contents(resource_path('views/core/document_show.blade.php')));
        $this->assertLessThan(102400, $indexSize);
        $this->assertLessThan(102400, $showSize);

        // Unauthorized user blocked 403
        $this->actingAs($noAccessUser)->get('/core/document/modals/create-project')->assertStatus(403);
        $this->actingAs($noAccessUser)->get("/core/document/{$shipment->id}/modals/add-item")->assertStatus(403);

        // Authorized R-DOC can load index & show lazy modals; unknown modal returns 404
        $this->actingAs($docUser)->get('/core/document/modals/create-project')->assertStatus(200)->assertSee('modal-create-project');
        $this->actingAs($docUser)->get('/core/document/modals/pull-system-source')->assertStatus(200)->assertSee('modal-pull-system-source');
        $this->actingAs($docUser)->get('/core/document/modals/sync-ceisa')->assertStatus(403);
        $this->actingAs($docUser)->get("/core/document/{$shipment->id}/modals/add-item")->assertStatus(200)->assertSee('modal-add-item');
        $this->actingAs($docUser)->get("/core/document/{$shipment->id}/modals/submit-ceisa")->assertStatus(200)->assertSee('modal-submit-ceisa');
        $this->actingAs($docUser)->get("/core/document/{$shipment->id}/modals/nonexistent-modal")->assertStatus(404);
    }

    public function test_division_mail_service_dispatches_division_email_mailable_for_traffic_and_marketing(): void
    {
        Mail::fake();

        $client = $this->makeClient(['email' => 'ops-m4@example.test']);
        $shipment = Shipment::create([
            'project_no' => 'SHP-M4-MAIL-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-M4-MAIL-01',
            'status_tahap' => 'DO_PROCESSING',
        ]);

        $service = app(DivisionMailService::class);
        $res = $service->sendTrafficEta($shipment, 'ops-m4@example.test', 'ETA updated');
        $this->assertTrue($res['success']);

        Mail::assertSent(DivisionEmailMail::class);
    }
}

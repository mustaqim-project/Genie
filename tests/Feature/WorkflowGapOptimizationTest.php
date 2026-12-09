<?php

namespace Tests\Feature;

use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientShippingAccount;
use App\Models\DoDocument;
use App\Models\DoExtension;
use App\Models\DoPaymentRequest;
use App\Models\EmailAccount;
use App\Models\EmailMessage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShipmentDocument;
use App\Models\ShipmentStepLog;
use App\Models\ShippingVendor;
use App\Models\User;
use App\Services\Ceisa\CeisaDocumentService;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Email\EmailAccountService;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class WorkflowGapOptimizationTest extends TestCase
{
    use RefreshDatabase;

    private User $operator;
    private User $guest;
    private ShippingVendor $vendor;

    protected function setUp(): void
    {
        parent::setUp();

        Storage::fake('public');
        Storage::fake('private');
        Mail::fake();
        Http::fake();

        config([
            'ceisa.api.read_only' => false,
            'ceisa.api.mock_mode' => true,
        ]);

        app(EmailAccountService::class)->ensureDefaultAccounts();

        $permCodes = [
            'document.view', 'document.create', 'document.edit', 'document.verify', 'document.submit', 'document.manage',
            'do.view', 'do.process', 'do.release', 'do.manage',
            'crm.view', 'crm.manage',
            'finance.view', 'finance.create', 'finance.approve', 'finance.manage',
            'email.view', 'email.send', 'email.manage',
            'ceisa.view', 'ceisa.submit',
            'reports.view',
        ];

        $permIds = [];
        foreach ($permCodes as $code) {
            $permIds[] = Permission::firstOrCreate(['code' => $code], ['name' => $code, 'module' => 'Core'])->id;
        }

        $roleAll = Role::firstOrCreate(['code' => 'R-SUPER-GAP'], ['name' => 'Gap Test Admin']);
        $roleAll->permissions()->syncWithoutDetaching($permIds);

        $roleGuest = Role::firstOrCreate(['code' => 'R-GUEST-GAP'], ['name' => 'Guest Gap']);

        $this->operator = User::factory()->create(['name' => 'Drafter DO Operator', 'is_active' => true]);
        $this->operator->roles()->sync([$roleAll->id]);

        $this->guest = User::factory()->create(['name' => 'Unauthorized Guest', 'is_active' => true]);
        $this->guest->roles()->sync([$roleGuest->id]);

        $this->vendor = ShippingVendor::firstOrCreate(
            ['code' => 'MSK-GAP'],
            [
                'name' => 'MAERSK LINE GAP TEST',
                'email' => 'do.release@maersk-test.com',
                'pic_email' => 'do.release@maersk-test.com',
                'is_active' => true,
            ]
        );
    }

    public function test_tim_dok_drafter_11_steps_customer_billing_bpn_and_no_double_billing(): void
    {
        // STEP 1: Input Data Legal New Customer (KTP, NIB, NPWP, Surat Kuasa) via Quick Client di Tim Dok
        $resClient = $this->actingAs($this->operator)->post(route('core.document.quick-client'), [
            'name' => 'PT GAP MAJU JAYA',
            'client_type' => 'IMPORTIR_UMUM',
            'npwp' => '012345678901234',
            'nib' => '9120099887766',
            'email' => 'import@gapmaju.co.id',
            'phone' => '081234567890',
            'pic_name' => 'Hendra Wijaya',
            'surat_kuasa_expired_at' => now()->addDays(120)->format('Y-m-d'),
            'nib_file' => UploadedFile::fake()->create('nib.pdf', 120, 'application/pdf'),
            'npwp_file' => UploadedFile::fake()->create('npwp.pdf', 120, 'application/pdf'),
            'ktp_file' => UploadedFile::fake()->create('ktp_direktur.pdf', 120, 'application/pdf'),
            'surat_kuasa_file' => UploadedFile::fake()->create('surat_kuasa.pdf', 120, 'application/pdf'),
        ]);

        $resClient->assertRedirect();
        $resClient->assertSessionHas('success');

        $client = Client::where('name', 'PT GAP MAJU JAYA')->firstOrFail();
        $this->assertEquals('COMPLETE', $client->kyc_status);
        $this->assertEquals(100, $client->legal_completeness['score_pct']);
        $this->assertTrue($client->legal_completeness['has_ktp_file']);
        $this->assertTrue(in_array('KTP', $client->legal_completeness['uploaded_types'], true));

        // STEP 2: Buat Proyek Impor + Inisialisasi 11 Step Drafter & 9 Step DO
        $resCreate = $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-GAP-001',
            'vessel_name' => 'MV GAP PACIFIC',
            'voyage_number' => 'V101',
            'port_of_loading' => 'CNSHA',
            'port_of_discharge' => 'IDTPP',
            'total_kontainer' => 1,
            'nomor_kontainer' => 'MSKU1122334',
            'total_kemasan' => 100,
            'jenis_kemasan' => 'CTN',
            'total_bruto' => 5000,
            'total_netto' => 4500,
            'total_cif' => 20000,
            'currency' => 'USD',
            'ndbm_kurs' => 16000,
            'bl_file' => UploadedFile::fake()->create('bl.pdf', 100, 'application/pdf'),
            'invoice_file' => UploadedFile::fake()->create('inv.pdf', 100, 'application/pdf'),
            'packing_list_file' => UploadedFile::fake()->create('pl.pdf', 100, 'application/pdf'),
        ]);

        $resCreate->assertRedirect();
        $shipment = Shipment::where('nomor_bl_awb', 'BL-GAP-001')->firstOrFail();

        $this->assertEquals(20, ShipmentStepLog::where('shipment_id', $shipment->id)->count());
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_01_LEGAL_CUSTOMER',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // Verifikasi dokumen wajib + tambah item HS agar generate PIB lengkap
        foreach ($shipment->documents()->whereIn('jenis_dokumen', ['BL_AWB', 'INVOICE', 'PACKING_LIST'])->get() as $doc) {
            $this->actingAs($this->operator)->post(route('core.document.verify-document', [$shipment->id, $doc->id]));
        }
        $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'MESIN PENGEMASAN OTOMATIS',
            'kode_hs' => '8422.30.00',
            'jumlah_kemasan' => 100,
            'jenis_kemasan' => 'CTN',
            'berat_bruto' => 5000,
            'berat_netto' => 4500,
            'nilai_fob' => 20000,
            'tarif_bm_persen' => 5.0,
            'tarif_ppn_persen' => 11.0,
            'tarif_pph_persen' => 2.5,
        ]);

        $bc20 = app(CeisaHsCodeService::class)->generatePibOrPebFromPackingList($shipment->fresh());
        $this->assertNotNull($bc20);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_02_INPUT_GENERATE_PIB',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 3: Cek Hasil Generate PIB OK
        $resChecked = $this->actingAs($this->operator)->post(route('core.document.review.checked', $shipment->id), [
            'notes' => 'Draft HS Code dan CIF sudah dicek drafter',
        ]);
        $resChecked->assertRedirect();
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_03_CHECK_DRAFT',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 4: Kirim Approval ke Customer (+ PDF attachment + link portal) -> Revisi -> Approve Customer
        $resSendReview = $this->actingAs($this->operator)->post(route('core.document.review.send-email', $shipment->id), [
            'recipient_email' => 'import@gapmaju.co.id',
            'cc_emails' => 'supervisor@gapmaju.co.id',
        ]);
        $resSendReview->assertRedirect();
        $resSendReview->assertSessionHas('success');

        $reviewEmail = EmailMessage::where('linkable_id', $shipment->id)
            ->where('subject', 'like', '%Approval Draft%')
            ->latest()
            ->first();
        $this->assertNotNull($reviewEmail, 'Email Approval Draft PIB ke Customer harus tersimpan di Email Center');
        $this->assertGreaterThanOrEqual(1, $reviewEmail->attachments()->count(), 'Email approval wajib melampirkan PDF Draft PIB/PEB');
        $this->assertStringContainsString('#pib-review', $reviewEmail->body_html);

        // Customer meminta revisi internal / portal & approve via portal
        $shipment->refresh();
        $token = $shipment->portal_token;
        $this->assertNotEmpty($token);

        $this->actingAs($this->operator)->post(route('core.document.review.revision', $shipment->id), [
            'change_summary' => 'Penyesuaian berat bersih item #1 sesuai permintaan customer',
        ])->assertRedirect();

        $step4Log = ShipmentStepLog::where('shipment_id', $shipment->id)
            ->where('step_code', 'DRAFTER_04_CLIENT_APPROVAL')
            ->firstOrFail();
        $this->assertGreaterThanOrEqual(1, $step4Log->revision_count);

        $this->post(route('portal.review.approve', $token), [
            'approver_name' => 'Hendra Wijaya',
            'approver_title' => 'Import Manager PT Gap Maju',
            'agree_disclaimer' => '1',
        ])->assertRedirect();

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_04_CLIENT_APPROVAL',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 5 -> 6 -> 7: Submit Pra-Final -> Cek Ulang Kesesuaian -> Submit PIB Final
        $bc20->refresh();
        $this->actingAs($this->operator)->post(route('bc20.submit', $bc20->id))->assertRedirect();
        $bc20->refresh();
        $shipment->refresh();

        $this->assertEquals('SUBMITTED', $bc20->status);
        $this->assertEquals('PRE_CHECK', $shipment->ceisa_submitted_stage);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_05_SUBMIT_CEISA',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // Submit Final ditolak bila belum verifikasi Step 6
        $resPrematureFinal = $this->actingAs($this->operator)->post(route('bc20.submit-final', $bc20->id));
        $resPrematureFinal->assertSessionHas('error');

        // Step 6: Verifikasi Kesesuaian Hasil Submit CEISA
        $resVerify = $this->actingAs($this->operator)->post(route('bc20.verify-submission', $bc20->id), [
            'notes' => 'Nopen dan valuta CEISA cocok dengan PIB GENIE',
        ]);
        $resVerify->assertRedirect();
        $resVerify->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('VERIFIED', $shipment->ceisa_submitted_stage);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_06_RECHECK_CEISA',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // Step 7: Submit PIB Final (isFinal=true)
        $resFinal = $this->actingAs($this->operator)->post(route('bc20.submit-final', $bc20->id));
        $resFinal->assertRedirect();
        $resFinal->assertSessionHas('success');
        $shipment->refresh();
        $this->assertEquals('FINAL_SUBMITTED', $shipment->ceisa_submitted_stage);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_07_SUBMIT_PIB_FINAL',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 8: Info Billing ke Customer (+ PDF) & Customer Upload BPN via Portal -> No Double Billing
        $bc20->update([
            'kode_billing' => '820261209000999',
            'total_billing' => 15000000,
        ]);

        $resBillingEmail = $this->actingAs($this->operator)->post(route('core.document.send-billing-email', $shipment->id), [
            'recipient_email' => 'finance@gapmaju.co.id',
            'cc_emails' => 'import@gapmaju.co.id',
            'custom_notes' => 'Mohon bayar billing sebelum pukul 15:00 WIB dan unggah BPN pada tautan.',
        ]);
        $resBillingEmail->assertRedirect();
        $resBillingEmail->assertSessionHas('success');

        $billingEmail = EmailMessage::where('linkable_id', $shipment->id)
            ->where('subject', 'like', '%Billing%')
            ->latest()
            ->first();
        $this->assertNotNull($billingEmail);
        $this->assertGreaterThanOrEqual(1, $billingEmail->attachments()->count());
        $this->assertStringContainsString('#billing-bpn', $billingEmail->body_html);

        $resBpn = $this->post(route('portal.bpn.store', $token), [
            'bpn_number' => 'NTPN-GAP-20261209',
            'bpn_file' => UploadedFile::fake()->create('bpn_customer.pdf', 110, 'application/pdf'),
        ]);
        $resBpn->assertRedirect();
        $resBpn->assertSessionHas('success');

        $shipment->refresh();
        $this->assertEquals('CUSTOMER', $shipment->billing_payment_by);
        $this->assertEquals('NTPN-GAP-20261209', $shipment->billing_bpn_number);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_08_BILLING_BPN',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // Verifikasi Finance invoice tidak double-bill Pabean bila billing dibayar langsung Customer
        $invoice = app(ShipmentWorkflowService::class)->generateClientInvoice($shipment->fresh(), $this->operator->id);
        $this->assertInstanceOf(ClientInvoice::class, $invoice);
        $this->assertFalse(
            $invoice->lines()->where('line_kind', 'REMBES')->where('description', 'like', '%Talangan Bea Masuk%')->exists(),
            'Pajak PIB yang dibayar langsung oleh Customer tidak boleh ditagihkan lagi sebagai REMBES'
        );
        $this->assertEquals(0.0, (float) $invoice->talangan_pabean_idr);

        // STEP 9 -> 10 -> 11: Penjaluran, Drafter Done, & Upload Dokumen Tambahan CEISA
        $bc20->update([
            'status' => 'SPPB',
            'jalur_layanan' => 'HIJAU',
            'nomor_sppb' => 'SPPB-GAP-777',
            'tanggal_sppb' => now()->toDateString(),
        ]);
        app(CeisaDocumentService::class)->syncLinkedShipmentStage($bc20->fresh());

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_09_CHANNEL_RESPONSE',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        $this->actingAs($this->operator)->post(route('core.document.complete-drafter', $shipment->id), [
            'notes' => 'Semua tahapan Drafter SPPB tuntas',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_10_DONE',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        $resSupporting = $this->actingAs($this->operator)->post(route('core.document.upload-ceisa-supporting', $shipment->id), [
            'jenis_dokumen' => 'NPD (Nota Permintaan Data)',
            'seri_dokumen' => 2,
            'document_file' => UploadedFile::fake()->create('respon_npd.pdf', 150, 'application/pdf'),
            'push_to_ceisa' => true,
            'notes' => 'Respon susulan COA/Catalog barang',
        ]);
        $resSupporting->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('shipment_documents', [
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'ETC',
            'nama_file' => 'respon_npd.pdf',
        ]);

        // Verifikasi Step 11 tetap COMPLETED dengan revision_count tercatat (tidak kembali terbuka menjadi IN_PROGRESS)
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_11_MONITOR_DOCS',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
            'revision_count' => 1,
        ]);

        // Verifikasi portal mengenali #billing-bpn tab trigger & semua view render bersih
        $this->actingAs($this->operator)->get(route('core.document.index'))->assertStatus(200);
        $this->actingAs($this->operator)->get(route('core.document.show', $shipment->id))->assertStatus(200)->assertSee('KPI SLA Per Step');
        $this->actingAs($this->operator)->get(route('core.document.review', $shipment->id))->assertStatus(200);
        $this->actingAs($this->operator)->get(route('bc20.show', $bc20->id))->assertStatus(200)->assertSee('isFinal=true');
        $this->get(route('portal.track', $token))->assertStatus(200)->assertSee('NTPN-GAP-20261209')->assertSee('#billing-bpn');
        $this->actingAs($this->operator)->get(route('crm.index'))->assertStatus(200);
    }

    public function test_tim_do_9_steps_remark_attachments_finance_pnl_release_fix_and_extension(): void
    {
        $client = Client::create([
            'code' => 'CL-DO-GAP',
            'name' => 'PT OCEAN CARGO INDO',
            'email' => 'ap@oceancargo.co.id',
            'npwp' => '098765432109876',
            'nib' => '8120001122334',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-DO-GAP-001',
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-DO-9911',
            'status_tahap' => 'DO_PROCESSING',
            'status_do' => 'DO_PROCESSING',
            'do_expired_at' => now()->addDays(5),
        ]);

        // STEP 2: Cek Akun Pelayaran Customer
        $resAcc = $this->actingAs($this->operator)->post(route('core.do.shipping-account.store', $shipment->id), [
            'account_status' => 'AVAILABLE',
            'shipping_line_name' => 'MAERSK LINE GAP TEST',
            'account_code' => 'MSK-OCN-88',
            'account_email' => 'portal@oceancargo.co.id',
            'notes' => 'Akun e-DO aktif & terverifikasi',
        ]);
        $resAcc->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('client_shipping_accounts', [
            'client_id' => $client->id,
            'account_code' => 'MSK-OCN-88',
            'account_status' => 'ACTIVE',
        ]);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_02_CHECK_SHIPPING_ACCOUNT',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 3: Req Invoice DO via Email (Editable + Multi CC + PDF Surat Permohonan DO)
        $resDoEmail = $this->actingAs($this->operator)->post(route('core.do.send-email', $shipment->id), [
            'recipient_email' => 'do.release@maersk-test.com',
            'cc_emails' => 'team1@agungtrans.co.id, team2@agungtrans.co.id',
            'email_subject' => 'Custom Req Invoice DO BL-DO-9911',
            'email_body' => "Halo Tim DO Maersk,\nMohon rincian invoice DO untuk B/L BL-DO-9911.",
            'attach_do_letter' => 1,
        ]);
        $resDoEmail->assertRedirect()->assertSessionHas('success');

        $doReqEmail = EmailMessage::where('linkable_id', $shipment->id)
            ->where('subject', 'Custom Req Invoice DO BL-DO-9911')
            ->first();
        $this->assertNotNull($doReqEmail);
        $this->assertGreaterThanOrEqual(1, $doReqEmail->attachments()->count());
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_03_REQUEST_INV_DO',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 4: Download & Upload Invoice DO ke Sistem
        $resUploadInv = $this->actingAs($this->operator)->post(route('core.do.documents.store', $shipment->id), [
            'title' => 'Invoice DO Maersk #INV-DO-01',
            'doc_category' => 'INVOICE_DO',
            'file' => UploadedFile::fake()->createWithContent('invoice_do_maersk.pdf', '%PDF-1.4 Invoice DO Maersk #INV-DO-01'),
        ]);
        $resUploadInv->assertRedirect()->assertSessionHas('success');

        $invDoDoc = DoDocument::where('shipment_id', $shipment->id)
            ->where('doc_category', 'INVOICE_DO')
            ->firstOrFail();
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_04_UPLOAD_INV_DO',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 5: Req Pembayaran DO oleh CUSTOMER (+ Attachment Inv DO + CC Finance + Remark)
        $resClientPay = $this->actingAs($this->operator)->post(route('core.do.payment-request.store', $shipment->id), [
            'payment_option' => 'CLIENT_PAY',
            'amount_idr' => 4500000,
            'vendor_name' => 'MAERSK LINE GAP TEST',
            'bank_account_info' => 'BCA 1234567890 a/n PT MAERSK LINE INDONESIA',
            'recipient_email' => 'ap@oceancargo.co.id',
            'cc_emails' => 'spv.do@agungtrans.co.id',
            'existing_do_document_id' => $invDoDoc->id,
        ]);
        $resClientPay->assertRedirect()->assertSessionHas('success');

        $shipment->refresh();
        $this->assertTrue((bool) $shipment->do_paid_by_customer_remark);
        $payReqCustomer = DoPaymentRequest::where('shipment_id', $shipment->id)
            ->where('payment_option', 'CLIENT_PAY')
            ->firstOrFail();
        $this->assertStringContainsString('DO DIBAYAR LANGSUNG OLEH CUSTOMER', $payReqCustomer->paid_by_remark);
        $this->assertNotNull($payReqCustomer->email_sent_at);

        $custEmail = EmailMessage::where('linkable_id', $shipment->id)
            ->where('subject', 'like', '%DO DIBAYAR CUSTOMER%')
            ->first();
        $this->assertNotNull($custEmail, 'Email tagihan DO Customer dengan remark harus terkirim');
        $this->assertStringContainsString('DO DIBAYAR LANGSUNG OLEH CUSTOMER', $custEmail->body_html);
        $this->assertContains('ap@oceancargo.co.id', $custEmail->to_addresses ?? []);
        $finEmail = EmailAccount::where('code', 'finance')->value('email_address');
        if ($finEmail) {
            $this->assertContains(strtolower($finEmail), array_map('strtolower', $custEmail->cc_addresses ?? []));
        }
        $this->assertGreaterThanOrEqual(1, $custEmail->attachments()->count(), 'Email req pembayaran DO wajib melampirkan Invoice DO');

        // Verifikasi Finance P&L TIDAK menghitung tagihan CLIENT_PAY sebagai beban perusahaan (walau sudah PAID customer)
        $payReqCustomer->update(['status' => 'PAID', 'paid_at' => now()]);
        $resPnlBefore = $this->actingAs($this->operator)->get(route('finance.pnl'));
        $resPnlBefore->assertStatus(200);
        $this->assertEquals(0.0, (float) $resPnlBefore->viewData('totalCost'), 'DO dibayar customer tidak boleh masuk total biaya P&L perusahaan');

        // Buat juga pengajuan FINANCE_PAY untuk test approval finance & cost_do P&L
        $resFinPay = $this->actingAs($this->operator)->post(route('core.do.payment-request.store', $shipment->id), [
            'payment_option' => 'FINANCE_PAY',
            'amount_idr' => 1250000,
            'vendor_name' => 'MAERSK LINE GAP TEST',
            'existing_do_document_id' => $invDoDoc->id,
        ]);
        $resFinPay->assertRedirect();
        $finPayReq = DoPaymentRequest::where('shipment_id', $shipment->id)
            ->where('payment_option', 'FINANCE_PAY')
            ->firstOrFail();

        // STEP 6: Finance Membayar Pengajuan DO (SoD menolak self-approval pembuat request, disetujui Finance berbeda)
        $this->actingAs($this->operator)->post(route('finance.do-payments.pay', $finPayReq->id))
            ->assertRedirect()
            ->assertSessionHas('error');

        $finRole = Role::firstOrCreate(['code' => 'R-FIN'], ['name' => 'Finance Approver']);
        $finPerms = Permission::whereIn('code', ['finance.view', 'finance.approve', 'finance.manage'])->pluck('id')->all();
        $finRole->permissions()->syncWithoutDetaching($finPerms);
        $financeUser = User::factory()->create(['name' => 'Finance Approver Gap', 'is_active' => true]);
        $financeUser->roles()->sync([$finRole->id]);

        $this->actingAs($financeUser)->get(route('finance.do-payments.file', ['id' => $finPayReq->id, 'type' => 'invoice']))->assertStatus(200);

        $this->actingAs($financeUser)->post(route('finance.do-payments.pay', $finPayReq->id), [
            'proof_file' => UploadedFile::fake()->create('bukti_tf_do.pdf', 120, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $resPnlAfter = $this->actingAs($this->operator)->get(route('finance.pnl'));
        $resPnlAfter->assertStatus(200);
        $this->assertEquals(1250000.0, (float) $resPnlAfter->viewData('totalCost'));

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_06_AWAIT_PAYMENT',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 7 & 8: Verifikasi bug releaseDo() teratasi saat slot DO_ORIGINAL belum ada
        ShipmentDocument::where('shipment_id', $shipment->id)->where('jenis_dokumen', 'DO_ORIGINAL')->delete();
        $resRelease = $this->actingAs($this->operator)->post(route('core.do.release-do', $shipment->id), [
            'do_number' => 'DO-VALID-7788',
            'do_expired_at' => now()->addDays(6)->format('Y-m-d'),
            'do_file' => UploadedFile::fake()->create('valid_do_official.pdf', 160, 'application/pdf'),
        ]);
        $resRelease->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('shipment_documents', [
            'shipment_id' => $shipment->id,
            'jenis_dokumen' => 'DO_ORIGINAL',
            'status' => 'VERIFIED',
        ]);
        $this->assertDatabaseHas('do_documents', [
            'shipment_id' => $shipment->id,
            'doc_category' => 'VALID_DO',
        ]);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_07_UPLOAD_VALID_DO',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DO_08_DONE',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // STEP 9: Ajukan Perpanjangan DO & Upload Valid DO Perpanjangan
        $newExp = now()->addDays(14);
        $resExt = $this->actingAs($this->operator)->post(route('core.do.extensions.store', $shipment->id), [
            'requested_expired_at' => $newExp->format('Y-m-d H:i'),
            'reason' => 'Proses antrean gate out TPS',
            'recipient_email' => 'do.release@maersk-test.com',
            'cc_emails' => 'ops@oceancargo.co.id',
        ]);
        $resExt->assertRedirect()->assertSessionHas('success');

        $ext = DoExtension::where('shipment_id', $shipment->id)->firstOrFail();
        $this->assertEquals(1, $ext->extension_no);
        $this->assertEquals('REQUESTED', $ext->status);

        $this->actingAs($this->operator)->get(route('finance.approvals'))->assertStatus(200);

        $resExtComplete = $this->actingAs($this->operator)->post(route('core.do.extensions.complete', [$shipment->id, $ext->id]), [
            'approved_expired_at' => $newExp->format('Y-m-d H:i'),
            'nomor_do' => 'DO-EXTENDED-7788',
            'valid_do_file' => UploadedFile::fake()->create('valid_do_extended.pdf', 160, 'application/pdf'),
        ]);
        $resExtComplete->assertRedirect()->assertSessionHas('success');

        $ext->refresh();
        $shipment->refresh();
        $this->assertEquals('EXTENDED', $ext->status);
        $this->assertEquals('DO-EXTENDED-7788', $shipment->nomor_do);
        $this->assertDatabaseHas('do_documents', [
            'shipment_id' => $shipment->id,
            'doc_category' => 'EXTENSION_DO',
            'do_extension_id' => $ext->id,
        ]);

        // Verifikasi view Tim DO & Laporan Divisi render bersih tanpa tahapan Cek Akun Pelayaran & tanpa label Step pada menu
        $this->actingAs($this->operator)->get(route('core.do.index'))
            ->assertStatus(200)
            ->assertDontSee('Cek Akun Pelayaran')
            ->assertDontSee('(Step 2)')
            ->assertDontSee('(Step 3)')
            ->assertDontSee('(Step 5)')
            ->assertDontSee('(Step 9)')
            ->assertSee('DO DIBAYAR CUSTOMER')
            ->assertSee('Extend #1: EXTENDED');
        $this->actingAs($this->operator)->get(route('reports.division.index'))->assertStatus(200);
    }

    public function test_kpi_per_step_report_export_and_rbac_enforcement(): void
    {
        $client = Client::create([
            'code' => 'CL-KPI-01',
            'name' => 'PT KPI REPORT TEST',
            'email' => 'kpi@test.co.id',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-KPI-001',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-KPI-01',
            'status_tahap' => 'DOC_COLLECTING',
            'created_by_user_id' => $this->operator->id,
        ]);

        ShipmentStepLog::create([
            'shipment_id' => $shipment->id,
            'track' => ShipmentStepLog::TRACK_DRAFTER,
            'step_number' => 1,
            'step_code' => 'DRAFTER_01_LEGAL_CUSTOMER',
            'step_title' => 'Input Data Legal New Cust',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
            'actor_id' => $this->operator->id,
            'started_at' => now()->subMinutes(45),
            'completed_at' => now(),
            'target_sla_minutes' => 120,
            'duration_minutes' => 45,
            'sla_status' => 'ON_TIME',
        ]);

        $resIndex = $this->actingAs($this->operator)->get(route('reports.workflow-kpi.index'));
        $resIndex->assertStatus(200);
        $resIndex->assertSee('Input Data Legal New Cust');

        $resCsv = $this->actingAs($this->operator)->get(route('reports.workflow-kpi.export'));
        $resCsv->assertStatus(200);
        $this->assertStringContainsString('text/csv', (string) $resCsv->headers->get('Content-Type'));
        $csvBody = $resCsv->streamedContent();
        $this->assertStringContainsString('DRAFTER_01_LEGAL_CUSTOMER', $csvBody);

        // Guest tanpa izin wajib diblokir 403
        $this->actingAs($this->guest)->get(route('reports.workflow-kpi.index'))->assertStatus(403);
        $this->actingAs($this->guest)->post(route('core.document.quick-client'), ['name' => 'Blocked'])->assertStatus(403);
        $this->actingAs($this->guest)->post(route('core.do.shipping-account.store', $shipment->id), ['account_status' => 'AVAILABLE', 'shipping_line_name' => 'MSK'])->assertStatus(403);

        $ceisa = CeisaDocument::create([
            'nomor_aju' => '00002012345620261209000001',
            'jenis_dokumen' => '20',
            'status' => 'SUBMITTED',
        ]);
        $this->actingAs($this->guest)->post(route('bc20.verify-submission', $ceisa->id))->assertStatus(403);
        $this->actingAs($this->guest)->post(route('bc20.submit-final', $ceisa->id))->assertStatus(403);
    }

    public function test_audit_remediations_parallel_legal_pib_bc30_parity_kpi_filter_email_warning_and_rdo_access(): void
    {
        // 1. Paralel Data Legal Customer (NIB/NPWP/KTP) dengan penyusunan PIB/PEB oleh R-DOC
        $docRole = Role::firstOrCreate(['code' => 'R-DOC'], ['name' => 'Staff Dokumen']);
        $docRole->permissions()->syncWithoutDetaching(
            Permission::whereIn('code', ['document.view', 'document.create', 'document.edit', 'document.verify'])->pluck('id')->all()
        );
        $docUser = User::factory()->create(['name' => 'Drafter Paralel', 'is_active' => true]);
        $docUser->roles()->sync([$docRole->id]);

        $doRole = Role::firstOrCreate(['code' => 'R-DO'], ['name' => 'Staff DO']);
        $doRole->permissions()->syncWithoutDetaching(
            Permission::whereIn('code', ['do.view', 'do.manage', 'do.process', 'do.release'])->pluck('id')->all()
        );
        $doUser = User::factory()->create(['name' => 'DO Viewer', 'is_active' => true]);
        $doUser->roles()->sync([$doRole->id]);

        // Daftar klien baru cepat via crm.clients.store tanpa file KTP dulu (KYC masih PENDING)
        $resQuickCrm = $this->actingAs($docUser)->postJson(route('crm.clients.store'), [
            'name' => 'PT PARALEL LEGAL INDO',
            'nib' => '9120005556667',
            'npwp' => '019998887776665',
            'email' => 'ops@paralel.co.id',
            'surat_kuasa_expired_at' => now()->addDays(90)->format('Y-m-d'),
        ]);
        $resQuickCrm->assertStatus(200)->assertJsonPath('data.kyc_status', 'PENDING');
        $client = Client::findOrFail($resQuickCrm->json('data.id'));

        // Buat proyek impor & generate PIB SEBELUM legalitas file KTP/NIB/NPWP diunggah (paralel)
        $this->actingAs($docUser)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-PARALEL-01',
            'total_kontainer' => 1,
            'total_kemasan' => 50,
            'total_bruto' => 1200,
            'total_netto' => 1000,
            'total_cif' => 8000,
            'currency' => 'USD',
            'ndbm_kurs' => 16000,
        ])->assertRedirect();

        $shipment = Shipment::where('nomor_bl_awb', 'BL-PARALEL-01')->firstOrFail();
        $shipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'SPAREPART KONVEYOR',
            'kode_hs' => '84313990',
            'negara_asal' => 'JP',
            'jumlah_kemasan' => 50,
            'jenis_kemasan' => 'CTN',
            'berat_bruto' => 1200,
            'berat_netto' => 1000,
            'nilai_fob' => 8000,
            'tarif_bm_persen' => 5,
            'tarif_ppn_persen' => 11,
            'tarif_pph_persen' => 2.5,
        ]);

        // Generate PIB berjalan lancar walau DRAFTER_01_LEGAL_CUSTOMER belum COMPLETE
        $this->actingAs($docUser)->post(route('core.document.generate-pib-peb.post', $shipment->id))->assertRedirect();
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_02_INPUT_GENERATE_PIB',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_01_LEGAL_CUSTOMER',
            'status' => ShipmentStepLog::STATUS_IN_PROGRESS,
        ]);

        // Lengkapi legalitas KTP/NIB/NPWP oleh R-DOC dari halaman proyek -> otomatis melengkapi DRAFTER_01
        $this->actingAs($docUser)->post(route('core.document.client-legal.store', $shipment->id), [
            'ktp_file' => UploadedFile::fake()->create('ktp.pdf', 80, 'application/pdf'),
            'nib_file' => UploadedFile::fake()->create('nib.pdf', 80, 'application/pdf'),
            'npwp_file' => UploadedFile::fake()->create('npwp.pdf', 80, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertEquals('COMPLETE', $client->fresh()->kyc_status);
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $shipment->id,
            'step_code' => 'DRAFTER_01_LEGAL_CUSTOMER',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // R-DO boleh membuka detail proyek tanpa 403
        $this->actingAs($doUser)->get(route('core.document.show', $shipment->id))->assertStatus(200);

        // 2. Guard Step 5->6->7 menolak submitFinal langsung dari status DRAFT & Paritas Ekspor BC 3.0
        $draftBc20 = $shipment->fresh()->ceisaDocument;
        $this->actingAs($this->operator)->post(route('bc20.submit-final', $draftBc20->id))->assertSessionHas('error');

        $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'EXPORT',
            'bl_number' => 'BL-EXP-PARITY-01',
            'vessel_name' => 'MV EXPORT PARITY',
            'voyage_number' => 'V202',
            'port_of_loading' => 'IDTPP',
            'port_of_discharge' => 'SGSIN',
            'total_kontainer' => 1,
            'nomor_kontainer' => 'OOLU8899001',
            'total_kemasan' => 20,
            'jenis_kemasan' => 'CRATE',
            'total_bruto' => 800,
            'total_netto' => 700,
            'total_cif' => 6000,
            'currency' => 'USD',
            'ndbm_kurs' => 16000,
        ])->assertRedirect();
        $expShipment = Shipment::where('nomor_bl_awb', 'BL-EXP-PARITY-01')->firstOrFail();
        $expShipment->items()->create([
            'nomor_urut' => 1,
            'uraian_barang' => 'FURNITURE KAYU',
            'kode_hs' => '94036090',
            'negara_asal' => 'ID',
            'jumlah_kemasan' => 20,
            'jenis_kemasan' => 'CRATE',
            'berat_bruto' => 800,
            'berat_netto' => 700,
            'nilai_fob' => 6000,
        ]);
        $this->actingAs($this->operator)->post(route('core.document.generate-pib-peb.post', $expShipment->id))->assertRedirect();
        $bc30 = $expShipment->fresh()->ceisaDocument;
        $this->assertEquals('30', (string) $bc30->jenis_dokumen);

        // Lengkapi field wajib compliance ekspor BC 3.0 (Bank DHE, PKB, Dokumen 380) sebelum submit Step 5
        $expPayload = is_array($bc30->raw_payload) ? $bc30->raw_payload : [];
        $expPayload['bankDevisa'] = [['kodeBank' => '014', 'namaBank' => 'BANK CENTRAL ASIA']];
        $expPayload['kesiapanBarang'] = [[
            'kodeJenisBarang' => '1',
            'kodeJenisGudang' => '1',
            'namaPic' => 'Budi Ekspor',
            'nomorTelpPic' => '081234567890',
            'lokasiSiapPeriksa' => 'Kawasan Berikat Marunda',
            'tanggalPkb' => now()->addDay()->toDateString(),
        ]];
        if (empty($expPayload['dokumen'])) {
            $expPayload['dokumen'] = [
                ['seriDokumen' => 1, 'kodeDokumen' => '380', 'nomorDokumen' => 'INV-EXP-01', 'tanggalDokumen' => now()->toDateString()],
            ];
        }
        $bc30->update(['raw_payload' => $expPayload]);

        // BC 3.0 Step 5 -> 6 -> 7
        $this->actingAs($this->operator)->post(route('bc30.submit', $bc30->id))->assertRedirect()->assertSessionHas('success');
        $this->actingAs($docUser)->post(route('bc30.verify-submission', $bc30->id), ['notes' => 'PEB sesuai'])->assertRedirect()->assertSessionHas('success');
        $this->actingAs($this->operator)->post(route('bc30.submit-final', $bc30->id))->assertRedirect()->assertSessionHas('success');
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $expShipment->id,
            'step_code' => 'DRAFTER_07_SUBMIT_PIB_FINAL',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // 3. Portal #billing-bpn tampil saat billing_email_sent_at sudah dikirim walau kode_billing masih kosong, dan saat kode_billing terisi
        $bc30->update(['kode_billing' => null]);
        $expShipment->update(['billing_email_sent_at' => now()]);
        $expToken = $expShipment->generatePortalToken(7);
        $this->get(route('portal.track', $expToken))->assertStatus(200)->assertSee('id="billing-bpn"', false)->assertSee('Upload BPN Billing');

        $bc30->update(['kode_billing' => '82026999888777']);
        $this->get(route('portal.track', $expToken))->assertStatus(200)->assertSee('82026999888777')->assertSee('#billing-bpn');

        // 3b. CeisaDocumentSyncService melengkapi DRAFTER_09_CHANNEL_RESPONSE KPI saat respon penjaluran ditarik
        $this->mock(\App\Services\Ceisa\CeisaClientService::class, function ($mock) use ($bc30) {
            $mock->shouldReceive('send')->with('GET', '/status/' . $bc30->nomor_aju, [], $bc30->nomor_aju)->andReturn([
                'success' => true,
                'status_code' => 200,
                'data' => [
                    'status' => 'SPPB',
                    'jalur' => 'HIJAU',
                    'nomorDaftar' => '998877',
                    'tanggalDaftar' => now()->toDateString(),
                    'dataStatus' => [['kodeProses' => '400', 'waktuStatus' => now()->toIso8601String()]],
                    'dataRespon' => [['kodeRespon' => '2003', 'nomorRespon' => 'SPPB-SYNC-01', 'tanggalRespon' => now()->toDateString()]],
                ],
            ]);
        });
        $syncRes = app(\App\Services\Ceisa\CeisaDocumentSyncService::class)->syncByNomorAju($bc30->nomor_aju, false);
        $this->assertTrue((bool) ($syncRes['success'] ?? false), $syncRes['message'] ?? '');
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $expShipment->id,
            'step_code' => 'DRAFTER_09_CHANNEL_RESPONSE',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // 4. Filter shipment_id di laporan KPI benar-benar memfilter proyek
        $resFilteredKpi = $this->actingAs($this->operator)->get(route('reports.workflow-kpi.index', ['shipment_id' => $expShipment->id]));
        $resFilteredKpi->assertStatus(200)->assertSee('BL-EXP-PARITY-01');
        $metricsFiltered = $resFilteredKpi->viewData('metrics');
        $this->assertEquals(20, $metricsFiltered['overview']['total_steps']);

        // 5. Email gagal/akun DO nonaktif menghasilkan warning eksplisit (bukan fake success)
        EmailAccount::where('code', 'do')->update(['is_active' => false]);
        $resWarnDo = $this->actingAs($this->operator)->post(route('core.do.payment-request.store', $shipment->id), [
            'payment_option' => 'FINANCE_PAY',
            'amount_idr' => 500000,
            'vendor_name' => 'MSK',
        ]);
        $resWarnDo->assertRedirect()->assertSessionHas('warning')->assertSessionMissing('success');
    }

    public function test_do_dashboard_valid_do_expiry_alerts_and_extension_step3_kpi_loop(): void
    {
        $this->actingAs($this->operator)->post(route('core.document.quick-client'), [
            'name' => 'PT VALID DO MONITORING',
            'client_type' => 'IMPORTIR_UMUM',
            'npwp' => '887766554433221',
            'email' => 'do-monitor@test.co.id',
            'phone' => '081277766655',
            'pic_name' => 'Rina DO',
        ])->assertRedirect()->assertSessionHas('success');

        $client = Client::where('name', 'PT VALID DO MONITORING')->firstOrFail();

        $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-ALERT-CRITICAL-01',
        ])->assertRedirect();

        $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-VALID-SAFE-02',
        ])->assertRedirect();

        $expiringSoon = Shipment::where('nomor_bl_awb', 'BL-ALERT-CRITICAL-01')->firstOrFail();
        $safeShipment = Shipment::where('nomor_bl_awb', 'BL-VALID-SAFE-02')->firstOrFail();

        $expCriticalAt = now()->addHours(18)->startOfMinute();
        $expSafeAt = now()->addDays(10)->startOfMinute();

        $this->actingAs($this->operator)->post(route('core.do.release-do', $expiringSoon->id), [
            'do_number' => 'DO-ALERT-001',
            'do_expired_at' => $expCriticalAt->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->actingAs($this->operator)->post(route('core.do.release-do', $safeShipment->id), [
            'do_number' => 'DO-SAFE-002',
            'do_expired_at' => $expSafeAt->format('Y-m-d\TH:i'),
        ])->assertRedirect()->assertSessionHas('success');

        // Shipment DO Released tanpa tanggal do_expired_at wajib terhitung di missing_date_count dan bebas kolom virtual do_is_released pada SQL
        $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-MISSING-DO-DATE-03',
        ])->assertRedirect();
        $missingDateShipment = Shipment::where('nomor_bl_awb', 'BL-MISSING-DO-DATE-03')->firstOrFail();
        $missingDateShipment->update([
            'status_do' => 'DO_RELEASED',
            'status_tahap' => 'DO_RELEASED',
            'nomor_do' => 'DO-NODATE-003',
            'do_expired_at' => null,
        ]);

        // Dashboard DO wajib menampilkan tanggal Valid DO, alert kritis <= 24j, serta filter valid_do_status
        $executedSql = [];
        DB::listen(static function ($query) use (&$executedSql): void {
            $executedSql[] = $query->sql;
        });

        $resDash = $this->actingAs($this->operator)->get(route('core.do.index'));
        $resDash->assertStatus(200)
            ->assertSee('Monitoring Masa Berlaku Valid DO')
            ->assertSee($expiringSoon->project_no)
            ->assertSee('Valid DO s/d ' . $expCriticalAt->format('d/m/Y H:i'))
            ->assertSee('KRITIS')
            ->assertSee('id="do_docs_expired_at"', false);

        $this->assertGreaterThanOrEqual(1, (int) ($resDash->viewData('validDoSummary')['missing_date_count'] ?? 0));

        $resMissingFilter = $this->actingAs($this->operator)->get(route('core.do.index', ['valid_do_status' => 'missing_date']));
        $resMissingFilter->assertStatus(200);
        $missingIds = $resMissingFilter->viewData('shipments')->pluck('id')->all();
        $this->assertContains($missingDateShipment->id, $missingIds);
        $this->assertNotContains($safeShipment->id, $missingIds);

        foreach ($executedSql as $sql) {
            $this->assertStringNotContainsString('do_is_released', strtolower($sql));
        }

        $resExpiringFilter = $this->actingAs($this->operator)->get(route('core.do.index', ['valid_do_status' => 'expiring']));
        $resExpiringFilter->assertStatus(200);
        $filteredIds = $resExpiringFilter->viewData('shipments')->pluck('id')->all();
        $this->assertContains($expiringSoon->id, $filteredIds);
        $this->assertNotContains($safeShipment->id, $filteredIds);

        // Upload VALID_DO lewat modal berkas DO + tanggal Valid DO ikut memperbarui do_expired_at
        $updatedSafeExp = now()->addDays(14)->startOfMinute();
        $this->actingAs($this->operator)->post(route('core.do.documents.store', $safeShipment->id), [
            'title' => 'Valid DO Resmi Updated',
            'doc_category' => 'VALID_DO',
            'do_expired_at' => $updatedSafeExp->format('Y-m-d\TH:i'),
            'file' => UploadedFile::fake()->create('valid_do_safe.pdf', 80, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');
        $this->assertSame($updatedSafeExp->format('Y-m-d H:i'), $safeShipment->fresh()->do_expired_at?->format('Y-m-d H:i'));

        // SIKLUS PERPANJANGAN DO (Step 9 kembali ke Step 3 -> Step 4 -> Step 5 -> Step 6 -> Step 7 & 8)
        $requestedExtExp = now()->addDays(7)->startOfMinute();
        $this->actingAs($this->operator)->post(route('core.do.extensions.store', $expiringSoon->id), [
            'requested_expired_at' => $requestedExtExp->format('Y-m-d\TH:i'),
            'reason' => 'Proses SPJM belum selesai',
            'recipient_email' => 'do.release@maersk-test.com',
            'email_subject' => 'Permohonan Perpanjangan DO #1',
            'email_body' => 'Mohon terbitkan invoice perpanjangan DO.',
        ])->assertRedirect()->assertSessionHas('success');

        $ext = DoExtension::where('shipment_id', $expiringSoon->id)->latest('extension_no')->firstOrFail();

        $step3 = ShipmentStepLog::where('shipment_id', $expiringSoon->id)->where('step_code', 'DO_03_REQUEST_INV_DO')->firstOrFail();
        $this->assertEquals(ShipmentStepLog::STATUS_COMPLETED, $step3->status);
        $this->assertGreaterThanOrEqual(1, $step3->revision_count);

        $step4 = ShipmentStepLog::where('shipment_id', $expiringSoon->id)->where('step_code', 'DO_04_UPLOAD_INV_DO')->firstOrFail();
        $this->assertEquals(ShipmentStepLog::STATUS_WAITING_EXTERNAL, $step4->status);
        $this->assertGreaterThanOrEqual(1, $step4->revision_count);

        // Step 4 (siklus perpanjangan): Upload Invoice Perpanjangan DO
        $this->actingAs($this->operator)->post(route('core.do.documents.store', $expiringSoon->id), [
            'title' => 'Invoice Perpanjangan DO #1',
            'doc_category' => 'EXTENSION_INVOICE',
            'do_extension_id' => $ext->id,
            'file' => UploadedFile::fake()->create('inv_extend_1.pdf', 80, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $expiringSoon->id,
            'step_code' => 'DO_04_UPLOAD_INV_DO',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);
        $step5AfterInv = ShipmentStepLog::where('shipment_id', $expiringSoon->id)->where('step_code', 'DO_05_REQUEST_PAYMENT')->firstOrFail();
        $this->assertEquals(ShipmentStepLog::STATUS_IN_PROGRESS, $step5AfterInv->status);
        $this->assertGreaterThanOrEqual(1, $step5AfterInv->revision_count);

        // Step 5 (siklus perpanjangan): Request pembayaran perpanjangan DO ke Finance
        $this->actingAs($this->operator)->post(route('core.do.payment-request.store', $expiringSoon->id), [
            'payment_option' => 'FINANCE_PAY',
            'is_extension' => 1,
            'do_extension_id' => $ext->id,
            'amount_idr' => 1750000,
            'vendor_name' => 'MAERSK LINE GAP TEST',
            'bank_account_info' => 'BCA 0123456789',
            'notes' => 'Biaya perpanjangan DO 7 hari',
        ])->assertRedirect()->assertSessionHas('success');

        $extPayReq = DoPaymentRequest::where('shipment_id', $expiringSoon->id)->where('is_extension', true)->latest()->firstOrFail();
        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $expiringSoon->id,
            'step_code' => 'DO_05_REQUEST_PAYMENT',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);
        $step6Await = ShipmentStepLog::where('shipment_id', $expiringSoon->id)->where('step_code', 'DO_06_AWAIT_PAYMENT')->firstOrFail();
        $this->assertEquals(ShipmentStepLog::STATUS_WAITING_EXTERNAL, $step6Await->status);
        $this->assertGreaterThanOrEqual(1, $step6Await->revision_count);

        // Step 6 -> 7: Finance berbeda (SoD) membayar tagihan perpanjangan DO
        $finRole = Role::firstOrCreate(['code' => 'R-FIN'], ['name' => 'Finance Approver']);
        $finPerms = Permission::whereIn('code', ['finance.view', 'finance.approve', 'finance.manage'])->pluck('id')->all();
        $finRole->permissions()->syncWithoutDetaching($finPerms);
        $financeUser = User::factory()->create(['name' => 'Finance Approver Ext', 'is_active' => true]);
        $financeUser->roles()->sync([$finRole->id]);

        $this->actingAs($financeUser)->post(route('finance.do-payments.pay', $extPayReq->id), [
            'proof_file' => UploadedFile::fake()->create('bukti_extend.pdf', 80, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertDatabaseHas('shipment_step_logs', [
            'shipment_id' => $expiringSoon->id,
            'step_code' => 'DO_06_AWAIT_PAYMENT',
            'status' => ShipmentStepLog::STATUS_COMPLETED,
        ]);

        // Step 7 & 8: Selesaikan perpanjangan DO dengan Valid DO & tanggal baru
        $this->actingAs($this->operator)->post(route('core.do.extensions.complete', [$expiringSoon->id, $ext->id]), [
            'approved_expired_at' => $requestedExtExp->format('Y-m-d\TH:i'),
            'nomor_do' => 'DO-ALERT-001-EXT1',
            'valid_do_file' => UploadedFile::fake()->create('valid_do_ext1.pdf', 90, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $refreshedExp = $expiringSoon->fresh();
        $this->assertSame($requestedExtExp->format('Y-m-d H:i'), $refreshedExp->do_expired_at?->format('Y-m-d H:i'));
        $this->assertFalse((bool) $refreshedExp->is_demurrage_warning);
        $this->assertSame('DO-ALERT-001-EXT1', $refreshedExp->nomor_do);

        foreach (['DO_07_UPLOAD_VALID_DO', 'DO_08_DONE', 'DO_09_MONITOR_EXTEND'] as $doneCode) {
            $log = ShipmentStepLog::where('shipment_id', $expiringSoon->id)->where('step_code', $doneCode)->firstOrFail();
            $this->assertEquals(ShipmentStepLog::STATUS_COMPLETED, $log->status);
        }
    }

    public function test_do_schema_integrity_real_email_composer_and_pdf_fallback_fixes(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $client = Client::create([
            'code' => 'CL-DOSCHEMA',
            'name' => 'PT Skema DO Rapi',
            'email' => 'import@skemado.co.id',
            'client_type' => 'IMPORTIR_UMUM',
            'npwp' => '112233445566778',
            'surat_kuasa_file_path' => 'clients/legal/sk.pdf',
            'surat_kuasa_expired_at' => now()->addYear(),
            'is_active' => true,
        ]);

        $this->actingAs($this->operator)->post(route('core.document.store'), [
            'client_id' => $client->id,
            'shipping_vendor_id' => $this->vendor->id,
            'type' => 'IMPORT',
            'bl_number' => 'BL-DOSCHEMA-01',
            'nomor_kontainer' => 'TEMU-8877665',
            'total_kontainer' => 2,
        ])->assertRedirect();

        $shipment = Shipment::where('nomor_bl_awb', 'BL-DOSCHEMA-01')->firstOrFail();

        // UI DO wajib memuat komposer email asli (header, body, footer, multi-CC, attachments) & full-layout modal
        $this->actingAs($this->operator)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee('id="do_email_header"', false)
            ->assertSee('id="do_email_footer"', false)
            ->assertSee('id="do_email_attachments"', false)
            ->assertSee('Pratinjau Email Asli');

        // Kirim email DO dengan custom header, body, footer, multi-CC, BCC, & 2 file lampiran
        $this->actingAs($this->operator)->post(route('core.do.send-email', $shipment->id), [
            'recipient_email' => 'do.release@maersk-test.com',
            'cc_finance' => 0,
            'cc_emails' => 'pic1@skemado.co.id, pic2@skemado.co.id',
            'bcc_emails' => 'arsip@skemado.co.id',
            'email_header' => 'KOP HEADER CUSTOM DO TEST',
            'email_subject' => 'Permohonan DO Custom Real Email',
            'email_body' => 'Body email custom permintaan DO resmi.',
            'email_footer' => 'Footer TTD Tim DO Custom',
            'attach_do_letter' => 1,
            'attachments' => [
                UploadedFile::fake()->create('bl_copy.pdf', 60, 'application/pdf'),
                UploadedFile::fake()->create('surat_kuasa.pdf', 40, 'application/pdf'),
            ],
        ])->assertRedirect()->assertSessionHas('success');

        $fresh = $shipment->fresh();
        $this->assertSame('EMAIL_SENT', $fresh->status_do);
        $this->assertNotNull($fresh->do_requested_at);
        $this->assertNotNull($fresh->do_email_sent_at);

        $emailMsg = EmailMessage::where('linkable_id', (string) $shipment->id)->latest('created_at')->firstOrFail();
        $this->assertSame(['pic1@skemado.co.id', 'pic2@skemado.co.id'], $emailMsg->cc_addresses);
        $this->assertSame(['arsip@skemado.co.id'], $emailMsg->bcc_addresses);
        $this->assertStringContainsString('KOP HEADER CUSTOM DO TEST', (string) $emailMsg->body_html);
        $this->assertStringContainsString('Body email custom permintaan DO resmi.', (string) $emailMsg->body_html);
        $this->assertStringContainsString('Footer TTD Tim DO Custom', (string) $emailMsg->body_html);
        $this->assertGreaterThanOrEqual(3, $emailMsg->attachments()->count());

        // Upload INVOICE_DO -> status_do sinkron ke INVOICE_RECEIVED + bisa diunduh individual
        $this->actingAs($this->operator)->post(route('core.do.documents.store', $shipment->id), [
            'title' => 'Invoice Pelayaran Resmi',
            'doc_category' => 'INVOICE_DO',
            'file' => UploadedFile::fake()->create('invoice_do_real.pdf', 70, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('INVOICE_RECEIVED', $shipment->fresh()->status_do);
        $uploadedDoc = DoDocument::where('shipment_id', $shipment->id)->where('doc_category', 'INVOICE_DO')->firstOrFail();
        $this->actingAs($this->operator)->get(route('core.do.documents.download', [$shipment->id, $uploadedDoc->id]))->assertOk();

        // Soft-delete DoPaymentRequest tidak boleh membuat bentrok nomor DOP-* berikutnya
        $firstReq = DoPaymentRequest::create([
            'shipment_id' => $shipment->id,
            'request_no' => DoPaymentRequest::generateRequestNo(),
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 500000,
            'status' => 'PENDING',
        ]);
        $firstNo = $firstReq->request_no;
        $firstReq->delete();
        $nextNo = DoPaymentRequest::generateRequestNo();
        $this->assertNotSame($firstNo, $nextNo);

        // MCP DoManageWorkflowTool wajib menulis nilai ENUM status_do yang sah
        $mcpTool = app(\App\Domain\Mcp\Tools\DoManageWorkflowTool::class);
        $mcpReq = $mcpTool->execute(['shipment_id' => $shipment->id, 'action' => 'request_do']);
        $this->assertSame('EMAIL_SENT', $mcpReq['status_do']);
        $mcpPaid = $mcpTool->execute(['shipment_id' => $shipment->id, 'action' => 'mark_paid']);
        $this->assertSame('PAYMENT_SUBMITTED', $mcpPaid['status_do']);
        $mcpRel = $mcpTool->execute(['shipment_id' => $shipment->id, 'action' => 'release_do', 'nomor_do' => 'DO-MCP-99']);
        $this->assertSame('DO_RELEASED', $mcpRel['status_do']);

        // PDF Surat Permohonan DO harus memakai nomor kontainer asli & tidak boleh merender modal edit template saat mode isPdf=true
        $pdfHtml = view('pdf.do_request', ['shipment' => $shipment->fresh(['client', 'shippingVendor']), 'isPdf' => true])->render();
        $this->assertStringNotContainsString('Konfigurasi Template & Kalimat Surat DO', $pdfHtml);
        $this->assertStringContainsString('TEMU-8877665', $pdfHtml);
        $this->assertStringNotContainsString('MSKU-9182740', $pdfHtml);
    }
}

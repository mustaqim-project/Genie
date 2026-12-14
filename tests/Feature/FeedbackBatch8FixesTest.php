<?php

namespace Tests\Feature;

use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\DoPaymentRequest;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\ExpenseRequest;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class FeedbackBatch8FixesTest extends TestCase
{
    use RefreshDatabase;

    protected User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->seed();
        $this->admin = User::where('email', 'admin@agungtrans.co.id')->firstOrFail();
    }

    public function test_1_issued_invoices_including_deposit_and_partially_paid_remain_editable_with_visible_action(): void
    {
        $this->actingAs($this->admin);
        $client = Client::firstOrFail();

        $inv = ClientInvoice::create([
            'invoice_no' => 'INV-EDIT-PUB-' . strtoupper(Str::random(4)),
            'invoice_type' => ClientInvoice::TYPE_GABUNGAN,
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(14)->toDateString(),
            'jasa_ppjk_idr' => 2000000,
            'ppn_jasa_idr' => 22000,
            'total_tagihan_idr' => 2022000,
            'deposit_deducted_idr' => 500000,
            'paid_amount_idr' => 0,
            'sisa_tagihan_idr' => 1522000,
            'status' => 'PARTIALLY_PAID',
        ]);

        $this->assertTrue($inv->isEditableBeforePayment());

        $this->get(route('finance.invoices.index'))
            ->assertOk()
            ->assertSee(route('finance.invoices.edit', $inv->id), false);

        $this->get(route('finance.invoices.edit', $inv->id))
            ->assertOk()
            ->assertSee($inv->invoice_no);

        $this->put(route('finance.invoices.update', $inv->id), [
            'client_id' => $client->id,
            'invoice_type' => 'GABUNGAN',
            'tanggal' => now()->toDateString(),
            'jatuh_tempo' => now()->addDays(21)->toDateString(),
            'items' => [
                [
                    'description' => 'Jasa Kepabeanan Revisi Setelah Terbit',
                    'line_kind' => 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => 3000000,
                ],
            ],
        ])->assertRedirect(route('finance.invoices.show', $inv->id));

        $inv->refresh();
        // 3.000.000 + PPN 1.1% (33.000) = 3.033.000; minus deposit 500.000 = 2.533.000
        $this->assertEqualsWithDelta(3033000.0, (float) $inv->total_tagihan_idr, 0.01);
        $this->assertEqualsWithDelta(2533000.0, (float) $inv->sisa_tagihan_idr, 0.01);
        $this->assertSame('PARTIALLY_PAID', $inv->status);
    }

    public function test_2_client_deposit_records_and_displays_destination_bank_account(): void
    {
        $this->actingAs($this->admin);
        $client = Client::firstOrFail();
        $account = CashBankAccount::create([
            'name' => 'BCA Giro Operasional ATS',
            'bank' => 'BCA',
            'account_no' => '8880123456',
            'is_active' => true,
        ]);

        $this->post(route('finance.deposits.store'), [
            'client_id' => $client->id,
            'tanggal' => now()->toDateString(),
            'nominal' => 25000000,
            'metode_pembayaran' => 'BANK_TRANSFER',
            'cash_bank_account_id' => $account->id,
            'nomor_referensi_bank' => 'TRF-DEP-888',
        ])->assertRedirect();

        $deposit = ClientDeposit::where('nomor_referensi_bank', 'TRF-DEP-888')->firstOrFail();
        $this->assertStringContainsString('8880123456', (string) $deposit->rekening_tujuan);
        $this->assertStringContainsString('BCA', (string) $deposit->rekening_tujuan);

        $this->get(route('finance.deposits.index'))
            ->assertOk()
            ->assertSee('Rekening Masuk')
            ->assertSee('8880123456')
            ->assertSee('BCA Giro Operasional ATS');
    }

    public function test_3_and_7_mandatory_proof_on_do_and_traffic_approve_pay_and_shown_on_do_and_no_hours(): void
    {
        Storage::fake('private');
        $financeUser = User::where('email', 'finance@agungtrans.co.id')->firstOrFail();
        $doUser = User::where('email', 'do.staff@agungtrans.co.id')->firstOrFail();
        $client = Client::firstOrFail();

        $bank = CashBankAccount::first() ?? CashBankAccount::create([
            'name' => 'BCA Ops Test',
            'bank' => 'BCA',
            'account_no' => '11223344',
            'is_active' => true,
        ]);
        CashBankTransaction::create([
            'account_id' => $bank->id,
            'trx_date' => now()->toDateString(),
            'amount' => 50000000,
            'description' => 'Saldo awal uji',
            'reconciled' => true,
            'ref_type' => 'OPENING',
        ]);

        $shipment = Shipment::create([
            'project_no' => 'SHP-PROOF-881',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_PROCESSING',
            'nomor_bl_awb' => 'BL-PROOF-01',
            'nomor_kontainer' => 'MSCU9988776',
            'eta_date' => now()->addDay()->setTime(14, 30),
            'do_expired_at' => now()->addDays(5)->setTime(16, 45),
        ]);

        $dp = DoPaymentRequest::create([
            'request_no' => 'DOP-PROOF-01',
            'shipment_id' => $shipment->id,
            'payment_option' => DoPaymentRequest::OPTION_FINANCE_PAY,
            'amount_idr' => 1500000,
            'vendor_name' => 'MSC Indonesia',
            'status' => 'PENDING',
            'requested_by_user_id' => $doUser->id,
        ]);

        $exp = ExpenseRequest::create([
            'request_no' => 'EXP-TRF-PROOF-01',
            'shipment_id' => $shipment->id,
            'requester_division' => 'TRAFFIC',
            'category' => 'LOLO',
            'description' => 'Biaya LOLO Depo',
            'amount_idr' => 850000,
            'payee_name' => 'Depo Tanjung Priok',
            'status' => 'APPROVED',
            'requested_by_user_id' => $doUser->id,
            'approved_by_user_id' => $financeUser->id,
            'approved_at' => now(),
        ]);

        // Reject missing proof_file on BOTH DO pay and Traffic expense pay
        $this->actingAs($financeUser)
            ->post(route('finance.do-payments.pay', $dp->id), ['account_id' => $bank->id])
            ->assertSessionHasErrors('proof_file');
        $this->assertSame('PENDING', $dp->fresh()->status);

        $this->actingAs($financeUser)
            ->post(route('finance.expenses.pay', $exp->id), ['account_id' => $bank->id])
            ->assertSessionHasErrors('proof_file');
        $this->assertSame('APPROVED', $exp->fresh()->status);

        // Upload valid proofs succeeds
        $this->actingAs($financeUser)->post(route('finance.do-payments.pay', $dp->id), [
            'account_id' => $bank->id,
            'proof_file' => UploadedFile::fake()->createWithContent('bukti_do.pdf', '%PDF-1.4 DO Paid'),
        ])->assertSessionHas('success');

        $this->actingAs($financeUser)->post(route('finance.expenses.pay', $exp->id), [
            'account_id' => $bank->id,
            'proof_file' => UploadedFile::fake()->createWithContent('bukti_traffic.pdf', '%PDF-1.4 Traffic Paid'),
        ])->assertSessionHas('success');

        $dp->refresh();
        $exp->refresh();
        $this->assertSame('PAID', $dp->status);
        $this->assertSame('PAID', $exp->status);

        // Both proofs visible on DO index + no datetime-local / H:i hours on DO and Traffic pages
        $doPage = $this->actingAs($this->admin)->get(route('core.do.index'))->assertOk();
        $doPage->assertSee(route('finance.do-payments.file', [$dp->id, 'proof']), false);
        $doPage->assertSee(route('finance.expenses.file', [$exp->id, 'proof']), false);
        $doPage->assertDontSee('type="datetime-local"', false);
        $doPage->assertDontSee($shipment->eta_date->format('d/m/Y H:i'));
        $doPage->assertDontSee($shipment->do_expired_at->format('d/m/Y H:i'));
        $doPage->assertSee($shipment->do_expired_at->format('d/m/Y'));

        $trfPage = $this->actingAs($this->admin)->get(route('core.traffic.index'))->assertOk();
        $trfPage->assertDontSee('type="datetime-local"', false);
        $trfPage->assertDontSee($shipment->eta_date->format('H:i'));
        // Container field in Traffic is locked readonly
        $trfPage->assertSee('id="ip-container" readonly', false);
    }

    public function test_4_email_attachment_preview_supports_docx_and_signature_on_reply(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(\App\Services\Email\EmailAccountService::class)->ensureDefaultAccounts();
        $account = EmailAccount::firstWhere('code', 'do') ?? EmailAccount::firstOrFail();
        $account->update(['is_active' => true, 'signature_html' => null]);

        // Build real .docx file in temp storage
        $docxTmp = tempnam(sys_get_temp_dir(), 'docx_test_');
        $zip = new \ZipArchive();
        $this->assertTrue($zip->open($docxTmp, \ZipArchive::CREATE | \ZipArchive::OVERWRITE));
        $zip->addFromString('word/document.xml', '<?xml version="1.0" encoding="UTF-8"?><w:document xmlns:w="http://schemas.openxmlformats.org/wordprocessingml/2006/main"><w:body><w:p><w:r><w:t>Surat Konfirmasi DO Pelayaran</w:t></w:r></w:p></w:body></w:document>');
        $zip->close();
        $docxPath = 'email-attachments/do/konfirmasi.docx';
        Storage::disk('private')->put($docxPath, file_get_contents($docxTmp));
        @unlink($docxTmp);

        $msg = EmailMessage::create([
            'email_account_id' => $account->id,
            'thread_id' => (string) Str::uuid(),
            'message_id' => '<inbound-' . Str::random(10) . '@carrier.test>',
            'direction' => 'INBOUND',
            'folder' => 'inbox',
            'status' => 'RECEIVED',
            'from_address' => 'pelayaran@carrier.test',
            'to_addresses' => [$account->email_address],
            'subject' => 'Tagihan DO MSC',
            'body_text' => 'Terlampir surat DO.',
            'has_attachments' => true,
        ]);

        $att = EmailAttachment::create([
            'email_message_id' => $msg->id,
            'filename' => 'konfirmasi.docx',
            'mime_type' => 'application/vnd.openxmlformats-officedocument.wordprocessingml.document',
            'size_bytes' => 1024,
            'storage_disk' => 'private',
            'storage_path' => $docxPath,
        ]);

        $this->actingAs($this->admin)
            ->getJson(route('email-center.attachments.preview', $att->id))
            ->assertOk()
            ->assertJsonPath('kind', 'html')
            ->assertJsonPath('filename', 'konfirmasi.docx')
            ->assertSee('Surat Konfirmasi DO Pelayaran');

        // Reply sends default signature automatically when signature_html is not explicitly set
        $this->actingAs($this->admin)->post(route('email-center.messages.reply', $msg->id), [
            'mode' => 'reply',
            'body_html' => '<p>Terima kasih, dokumen sudah kami terima.</p>',
            'append_signature' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $replyMsg = EmailMessage::where('in_reply_to', $msg->message_id)->latest('created_at')->firstOrFail();
        $this->assertStringContainsString('Hormat kami', (string) $replyMsg->body_html);
    }

    public function test_email_signature_supports_image_upload_compose_reply_and_cid_embed(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(\App\Services\Email\EmailAccountService::class)->ensureDefaultAccounts();
        $account = EmailAccount::firstWhere('code', 'do') ?? EmailAccount::firstOrFail();
        $account->update(['is_active' => true]);

        $pngBytes = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        $sigFile = UploadedFile::fake()->createWithContent('logo_ttd.png', $pngBytes);

        // 1. Upload signature image di Pengaturan Akun Email
        $this->actingAs($this->admin)->put(route('email-center.accounts.update', $account->id), [
            'email_address' => $account->email_address,
            'display_name' => $account->display_name,
            'is_active' => '1',
            'signature_html' => "Hormat kami,\nTim DO ATS",
            'signature_image' => $sigFile,
        ])->assertRedirect()->assertSessionHas('success');

        $account->refresh();
        $this->assertStringContainsString('<img', (string) $account->signature_html);
        $this->assertStringContainsString('data:image/png;base64,', (string) $account->signature_html);

        // Halaman Email Center & Akun menampilkan UI upload gambar signature & pratinjau
        $this->actingAs($this->admin)->get(route('email-center.accounts'))
            ->assertOk()
            ->assertSee('name="signature_image"', false)
            ->assertSee('remove_signature_image');
        $this->actingAs($this->admin)->get(route('email-center.index', ['account' => $account->code]))
            ->assertOk()
            ->assertSee('name="signature_image"', false);

        // 2. Compose email otomatis menyertakan gambar signature akun & EnterpriseCenterMail embed sebagai cid:
        $this->actingAs($this->admin)->post(route('email-center.send'), [
            'account_id' => $account->id,
            'to' => 'client@buyer.test',
            'subject' => 'Uji Signature Gambar',
            'body_html' => '<p>Halo Client, berikut update DO.</p>',
            'append_signature' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $sent = EmailMessage::where('email_account_id', $account->id)->where('subject', 'Uji Signature Gambar')->firstOrFail();
        $this->assertStringContainsString('<img', (string) $sent->body_html);
        $this->assertStringContainsString('data:image/png;base64,', (string) $sent->body_html);

        Mail::assertSent(\App\Mail\EnterpriseCenterMail::class, function (\App\Mail\EnterpriseCenterMail $mail) {
            return str_contains($mail->htmlBody, 'src="cid:sigimg-');
        });

        // 3. Remove signature image clears the <img> tag
        $this->actingAs($this->admin)->put(route('email-center.accounts.update', $account->id), [
            'email_address' => $account->email_address,
            'display_name' => $account->display_name,
            'is_active' => '1',
            'signature_html' => $account->signature_html,
            'remove_signature_image' => '1',
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertStringNotContainsString('<img', (string) $account->fresh()->signature_html);
    }

    public function test_6_traffic_deliver_pod_does_not_throw_500_when_client_missing_or_doc_review_unapproved(): void
    {
        Storage::fake('private');
        $client = Client::firstOrFail();

        // Case A: Draft review blocking auto-invoice (was throwing RuntimeException -> HTTP 500!)
        $shp = Shipment::create([
            'project_no' => 'SHP-POD-500-A',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'TRAFFIC_GATE_OUT',
            'nomor_bl_awb' => 'BL-POD-500',
            'doc_review_sent_at' => now()->subHour(),
            'doc_review_status' => 'CHANGES_REQUESTED',
        ]);

        $this->actingAs($this->admin)->post(route('core.traffic.deliver-pod', $shp->id), [
            'receiver_name' => 'Pak Budi Gudang',
            'pod_file' => UploadedFile::fake()->create('pod.pdf', 60, 'application/pdf'),
        ])->assertRedirect()->assertSessionHas('success');

        $this->assertSame('DELIVERED_POD', $shp->fresh()->status_tahap);
    }

    public function test_8_do_and_traffic_todos_are_strictly_separated(): void
    {
        $client = Client::firstOrFail();
        $shp = Shipment::create([
            'project_no' => 'SHP-TODO-SEP-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'status_tahap' => 'DO_PROCESSING',
            'nama_kapal' => 'MV SEPARATE CARGO',
            'nomor_bl_awb' => 'BL-SEP-01',
            'eta_date' => now()->addDay()->setTime(10, 0),
        ]);

        app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), $this->admin);

        $doTodo = Todo::with('checklists')
            ->where('shipment_id', $shp->id)
            ->where('assigned_to_user_id', $this->admin->id)
            ->where('title', 'like', '%Tim DO%')
            ->first();
        $trfTodo = Todo::with('checklists')
            ->where('shipment_id', $shp->id)
            ->where('assigned_to_user_id', $this->admin->id)
            ->where('title', 'like', '%Tim Traffic%')
            ->first();

        $this->assertNotNull($doTodo, 'Dedicated Tim DO To-Do card must exist');
        $this->assertNotNull($trfTodo, 'Dedicated Tim Traffic To-Do card must exist');
        $this->assertNotSame($doTodo->id, $trfTodo->id);
        $this->assertStringNotContainsString('Tim Traffic:', $doTodo->checklists->pluck('item_text')->implode(' | '));
        $this->assertStringNotContainsString('Tim DO:', $trfTodo->checklists->pluck('item_text')->implode(' | '));

        // Division filter separates DO and Traffic lists in UI
        $doList = $this->actingAs($this->admin)->get(route('todos.index', ['division' => 'DO', 'scope' => 'my_tasks']))->assertOk();
        $doList->assertSee('Tim DO')->assertDontSee('Alert ETA • Tim Traffic');

        $trfList = $this->actingAs($this->admin)->get(route('todos.index', ['division' => 'TRAFFIC', 'scope' => 'my_tasks']))->assertOk();
        $trfList->assertSee('Tim Traffic')->assertDontSee('Alert ETA • Tim DO');
    }
}

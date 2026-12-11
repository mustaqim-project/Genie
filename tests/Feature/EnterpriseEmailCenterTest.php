<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\EmailAutomationLog;
use App\Models\EmailAutomationRule;
use App\Models\EmailMessage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\User;
use App\Services\DivisionMailService;
use App\Services\Email\EmailAccountService;
use App\Services\Email\EmailAutomationService;
use App\Services\Email\EmailCenterService;
use App\Services\Email\HtmlSanitizerService;
use App\Services\Email\NativeImapClient;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class EnterpriseEmailCenterTest extends TestCase
{
    use RefreshDatabase;

    private function makeUserWithPerms(string $roleCode, array $permCodes): User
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

        $user = User::factory()->create(['is_active' => true]);
        $user->roles()->sync([$role->id]);
        $user->load('roles.permissions');

        return $user;
    }

    public function test_isolated_accounts_rbac_sanitizer_templates_drafts_reply_threading_and_imap_sync(): void
    {
        Storage::fake('private');
        Mail::fake();

        $accountService = app(EmailAccountService::class);
        $accountService->ensureDefaultAccounts();

        $this->assertEquals(5, EmailAccount::count());
        foreach (['finance', 'document', 'traffic', 'hrm', 'do'] as $code) {
            $this->assertNotNull(EmailAccount::where('code', $code)->first());
        }

        // Verify password encryption at rest + hidden from serialization
        $finAccount = EmailAccount::where('code', 'finance')->firstOrFail();
        $finAccount->update(['smtp_password' => 'UltraSecretSmtpPass!99', 'imap_password' => 'UltraSecretImapPass!88']);
        $rawRow = DB::table('email_accounts')->where('id', $finAccount->id)->first();
        $this->assertNotSame('UltraSecretSmtpPass!99', $rawRow->smtp_password);
        $this->assertNotSame('UltraSecretImapPass!88', $rawRow->imap_password);
        $this->assertArrayNotHasKey('smtp_password', $finAccount->fresh()->toArray());
        $this->assertArrayNotHasKey('imap_password', $finAccount->fresh()->toArray());

        // Strict RBAC isolation per account
        $docUser = $this->makeUserWithPerms('R-DOC-ONLY', ['document.view']);
        $adminUser = $this->makeUserWithPerms('R-EMAIL-ADM', ['finance.view', 'document.view', 'traffic.view', 'hrm.view', 'do.view', 'setting.manage']);

        $this->actingAs($docUser)->get(route('email-center.index', ['account' => 'document']))->assertStatus(200);
        $this->actingAs($docUser)->get(route('email-center.index', ['account' => 'finance']))->assertStatus(403);
        $this->actingAs($docUser)->get(route('email-center.accounts'))->assertStatus(403);
        $this->actingAs($docUser)->post(route('email-center.send'), [
            'account_id' => $finAccount->id,
            'to' => 'target@example.com',
            'subject' => 'Cross account attempt',
            'body_html' => '<p>Blocked</p>',
        ])->assertStatus(403);

        // HTML Sanitizer strips XSS payloads while preserving safe markup
        $sanitizer = app(HtmlSanitizerService::class);
        $dirtyHtml = '<p onclick="evil()">Halo <strong>Klien</strong></p><script>alert(1)</script><a href="javascript:alert(2)" onerror="bad()">Klik</a><a href="https://genie.id">Aman</a>';
        $cleanHtml = $sanitizer->sanitize($dirtyHtml);
        $this->assertStringNotContainsString('<script', $cleanHtml);
        $this->assertStringNotContainsString('onclick', $cleanHtml);
        $this->assertStringNotContainsString('javascript:', $cleanHtml);
        $this->assertStringContainsString('<strong>Klien</strong>', $cleanHtml);
        $this->assertStringContainsString('https://genie.id', $cleanHtml);

        // Templates: {{var}} + {var}, secret scrubbing, seedDefaults + testSend endpoint
        DocumentTemplate::seedDefaults();
        $hrmTpl = DocumentTemplate::where('code', 'EMAIL_HRM_DEFAULT')->firstOrFail();
        $doTpl = DocumentTemplate::where('code', 'EMAIL_DO_DEFAULT')->firstOrFail();
        $this->assertNotNull(DocumentTemplate::where('code', 'EMAIL_REPLY_DEFAULT')->first());
        $this->assertNotNull(DocumentTemplate::where('code', 'EMAIL_APPROVAL_DEFAULT')->first());

        $rendered = $hrmTpl->render([
            'employee_name' => 'Budi Santoso',
            'smtp_password' => 'SHOULD_NEVER_PRINT',
        ]);
        $this->assertStringContainsString('Budi Santoso', $rendered['body']);
        $this->assertStringNotContainsString('SHOULD_NEVER_PRINT', $rendered['body']);
        $this->assertStringNotContainsString('{{', $rendered['body']);

        $this->actingAs($adminUser)
            ->post(route('settings.templates.test-send', $doTpl->id), [
                'recipient_email' => 'vendor-test@example.com',
                'account_code' => 'do',
            ])
            ->assertRedirect();
        $this->assertDatabaseHas('email_messages', [
            'status' => 'SENT',
            'template_id' => $doTpl->id,
        ]);

        // Draft create, update, send + Scheduled email & cancel_scheduled
        $docAccount = EmailAccount::where('code', 'document')->firstOrFail();
        $this->actingAs($docUser)->post(route('email-center.send'), [
            'account_id' => $docAccount->id,
            'to' => 'client@importer.co.id',
            'subject' => 'Draft PIB Awal',
            'body_html' => '<p>Isi awal</p>',
            'is_draft' => 1,
        ])->assertRedirect();

        $draft = EmailMessage::where('email_account_id', $docAccount->id)->where('status', 'DRAFT')->firstOrFail();
        $this->assertEquals('drafts', $draft->folder);

        $this->actingAs($docUser)->put(route('email-center.drafts.update', $draft->id), [
            'to' => 'client@importer.co.id',
            'subject' => 'Draft PIB Final',
            'body_html' => '<p>Isi final + <script>xss()</script></p>',
            'send_now' => 1,
        ])->assertRedirect();

        $sentDraft = $draft->fresh();
        $this->assertEquals('SENT', $sentDraft->status);
        $this->assertEquals('sent', $sentDraft->folder);
        $this->assertEquals('Draft PIB Final', $sentDraft->subject);
        $this->assertStringNotContainsString('<script', $sentDraft->body_html);

        // Scheduled future email + cancellation back to DRAFT
        $this->actingAs($docUser)->post(route('email-center.send'), [
            'account_id' => $docAccount->id,
            'to' => 'client@importer.co.id',
            'subject' => 'Jadwal PIB',
            'body_html' => '<p>Terkirim nanti</p>',
            'scheduled_at' => now()->addHours(3)->format('Y-m-d H:i:s'),
        ])->assertRedirect();
        $queued = EmailMessage::where('email_account_id', $docAccount->id)->where('status', 'QUEUED')->firstOrFail();

        $this->actingAs($docUser)->post(route('email-center.messages.action', $queued->id), [
            'action' => 'cancel_scheduled',
        ])->assertRedirect();
        $this->assertEquals('DRAFT', $queued->fresh()->status);
        $this->assertEquals('drafts', $queued->fresh()->folder);

        // Reply / Forward with RFC 5322 headers & attachment preservation + actions
        $centerService = app(EmailCenterService::class);
        $origMsg = $centerService->compose($docUser, $docAccount, [
            'to' => 'customs@client.co.id',
            'cc' => 'ops@client.co.id',
            'subject' => 'SPPB BC 2.0 Tersedia',
            'body_html' => '<p>Silakan cek lampiran SPPB.</p>',
        ], [UploadedFile::fake()->create('sppb.pdf', 12, 'application/pdf')]);

        $this->actingAs($docUser)->post(route('email-center.messages.reply', $origMsg->id), [
            'mode' => 'reply_all',
            'body_html' => '<p>Terima kasih, kami proses.</p>',
        ])->assertRedirect();

        $replied = EmailMessage::where('thread_id', $origMsg->thread_id)
            ->where('id', '!=', $origMsg->id)
            ->firstOrFail();
        $this->assertEquals($origMsg->message_id, $replied->in_reply_to);
        $this->assertStringContainsString($origMsg->message_id, $replied->references_header);
        $this->assertContains('ops@client.co.id', $replied->cc_addresses ?? []);

        $this->actingAs($docUser)->post(route('email-center.messages.reply', $origMsg->id), [
            'mode' => 'forward',
            'to' => 'partner@trucking.co.id',
            'body_html' => '<p>Teruskan ke armada.</p>',
            'forward_attachments' => 1,
        ])->assertRedirect();

        $forwarded = EmailMessage::where('subject', 'like', 'Fwd:%')
            ->where('email_account_id', $docAccount->id)
            ->latest()
            ->firstOrFail();
        $this->assertEquals(1, $forwarded->attachments()->count());

        $this->actingAs($docUser)->post(route('email-center.messages.action', $forwarded->id), ['action' => 'toggle_star'])->assertRedirect();
        $this->actingAs($docUser)->post(route('email-center.messages.action', $forwarded->id), ['action' => 'toggle_flag'])->assertRedirect();
        $this->actingAs($docUser)->post(route('email-center.messages.action', $forwarded->id), ['action' => 'archive'])->assertRedirect();
        $forwarded->refresh();
        $this->assertTrue($forwarded->is_starred);
        $this->assertTrue($forwarded->is_flagged);
        $this->assertEquals('archive', $forwarded->folder);

        // Pure-PHP MIME parser & IMAP sync deduplication + inbound thread matching
        $imapParser = app(NativeImapClient::class);
        $rawMime = "From: Importer <customs@client.co.id>\r\n"
            . "To: {$docAccount->email_address}\r\n"
            . "Subject: =?UTF-8?B?UmU6IFNQUCBCDQ==?= SPPB Reply\r\n"
            . "Message-ID: <reply-9001@client.co.id>\r\n"
            . "In-Reply-To: {$origMsg->message_id}\r\n"
            . "Content-Type: text/plain; charset=UTF-8\r\n\r\n"
            . "Terima kasih, SPPB sudah diterima.";
        $parsedMime = $imapParser->parseRawMimeMessage($rawMime);
        $this->assertEquals('customs@client.co.id', $parsedMime['from_address']);
        $this->assertEquals($origMsg->message_id, $parsedMime['in_reply_to']);

        $mockImap = $this->createMock(NativeImapClient::class);
        $mockImap->method('fetchRecentMessages')->willReturn([[
            'imap_uid' => '501',
            'imap_folder' => 'INBOX',
            'message_id' => '<inbound-501@client.co.id>',
            'in_reply_to' => $origMsg->message_id,
            'references_header' => $origMsg->message_id,
            'from_address' => 'customs@client.co.id',
            'from_name' => 'Importer Desk',
            'to_addresses' => [$docAccount->email_address],
            'cc_addresses' => [],
            'subject' => 'Re: SPPB BC 2.0 Tersedia',
            'body_html' => '<p>Sudah diterima<script>x()</script></p>',
            'body_text' => 'Sudah diterima',
            'attachments' => [[
                'filename' => 'tanda-terima.txt',
                'mime_type' => 'text/plain',
                'content' => 'OK',
                'is_inline' => false,
            ]],
        ]]);

        $docAccount->update(['is_imap_enabled' => true]);
        $firstSync = $centerService->syncImapInbox($docAccount, 25, $mockImap);
        $this->assertTrue($firstSync['success']);
        $this->assertEquals(1, $firstSync['synced']);

        $secondSync = $centerService->syncImapInbox($docAccount, 25, $mockImap);
        $this->assertTrue($secondSync['success']);
        $this->assertEquals(0, $secondSync['synced']);

        $inboundMsg = EmailMessage::where('message_id', '<inbound-501@client.co.id>')->firstOrFail();
        $this->assertEquals($origMsg->thread_id, $inboundMsg->thread_id);
        $this->assertStringNotContainsString('<script', $inboundMsg->body_html);
        $this->assertEquals(1, $inboundMsg->attachments()->count());
    }

    public function test_automation_guardrails_division_mail_mirroring_and_admin_endpoints(): void
    {
        Storage::fake('private');
        Mail::fake();
        DocumentTemplate::seedDefaults();

        $accountService = app(EmailAccountService::class);
        $accountService->ensureDefaultAccounts();

        $automationService = app(EmailAutomationService::class);
        $automationService->ensureDefaultRules();

        // All 11 seeded automation rules start inactive for safety
        $this->assertEquals(11, EmailAutomationRule::count());
        $this->assertEquals(0, EmailAutomationRule::where('is_active', true)->count());

        // Inactive rule produces zero dispatches
        $noLogs = $automationService->trigger('finance.invoice_issued', [
            'client_email' => 'ap@client.co.id',
            'client_name' => 'PT Maju',
            'invoice_no' => 'INV-001',
        ], 'INV-001');
        $this->assertCount(0, $noLogs);

        $admin = $this->makeUserWithPerms('R-EMAIL-FULL', [
            'finance.view', 'document.view', 'traffic.view', 'hrm.view', 'do.view', 'do.release', 'setting.manage', 'crm.view',
        ]);

        // Toggle requires_approval on FIN_INVOICE_ISSUED (true -> false) & test idempotency deduplication
        $finRule = EmailAutomationRule::where('code', 'FIN_INVOICE_ISSUED')->firstOrFail();
        $this->assertTrue($finRule->requires_approval);
        $finRule->update(['is_active' => true]);
        $this->actingAs($admin)->post(route('email-center.automations.toggle-approval', $finRule->id))->assertRedirect();
        $this->assertFalse($finRule->fresh()->requires_approval);

        $sentLogs = $automationService->trigger('finance.invoice_issued', [
            'client_email' => 'ap@client.co.id',
            'client_name' => 'PT Maju',
            'invoice_no' => 'INV-001',
        ], 'INV-001');
        $this->assertCount(1, $sentLogs);
        $this->assertEquals('SENT', $sentLogs[0]->status);

        $dupLogs = $automationService->trigger('finance.invoice_issued', [
            'client_email' => 'ap@client.co.id',
            'client_name' => 'PT Maju',
            'invoice_no' => 'INV-001',
        ], 'INV-001');
        $this->assertCount(0, $dupLogs);

        // Real DO release hook -> creates PENDING_APPROVAL -> approve immediately sends email!
        $doReleasedRule = EmailAutomationRule::where('code', 'DO_RELEASED_CONFIRM')->firstOrFail();
        $this->assertTrue($doReleasedRule->requires_approval);
        $doReleasedRule->update(['is_active' => true]);

        $client = Client::create([
            'code' => 'CLI-EMAIL-' . strtoupper(Str::random(4)),
            'name' => 'PT Nusantara Ekspor',
            'npwp' => '01.234.567.8-901.000',
            'nib' => '912000123456700',
            'email' => 'do-client@nusantara.co.id',
            'phone' => '628111222333',
            'surat_kuasa_expired_at' => now()->addDays(90)->toDateString(),
            'is_active' => true,
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-DO-APPR-01',
            'client_id' => $client->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'BL-APPR-01',
            'status_tahap' => 'DO_PROCESSING',
            'created_by_user_id' => $admin->id,
        ]);

        app(ShipmentWorkflowService::class)->releaseDo($shipment, [
            'do_number' => 'DO-APPR-2026',
            'do_expired_at' => now()->addDays(7)->toDateString(),
        ]);

        $doPendingLog = EmailAutomationLog::where('rule_id', $doReleasedRule->id)
            ->where('event_key', 'do.released:' . $shipment->id)
            ->firstOrFail();
        $this->assertEquals('PENDING_APPROVAL', $doPendingLog->status);

        $this->actingAs($admin)
            ->post(route('email-center.automations.approve-log', $doPendingLog->id))
            ->assertRedirect();
        $this->assertEquals('SENT', $doPendingLog->fresh()->status);
        $this->assertDatabaseHas('email_messages', [
            'linked_module' => 'do',
            'linkable_id' => (string) $shipment->id,
            'status' => 'SENT',
        ]);

        // Reject gate cancels PENDING_APPROVAL without sending
        $docApprovalRule = EmailAutomationRule::where('code', 'DOC_APPROVAL_REQUEST')->firstOrFail();
        $docApprovalRule->update(['is_active' => true]);
        $rejectLogs = $automationService->trigger('document.approval_required', [
            'client_email' => 'compliance@client.co.id',
            'document_number' => 'SHP-990',
        ], 'SHP-990');
        $this->assertEquals('PENDING_APPROVAL', $rejectLogs[0]->status);
        $this->actingAs($admin)
            ->post(route('email-center.automations.reject-log', $rejectLogs[0]->id))
            ->assertRedirect();
        $this->assertEquals('REJECTED', $rejectLogs[0]->fresh()->status);

        // DivisionMailService HRM notice + mirroring into Email Center
        $divMail = app(DivisionMailService::class);
        $hrmRes = $divMail->sendHrmNotice('pegawai@genie.co.id', 'Siti Aminah', 'Slip Gaji November', 'Berikut rincian gaji.');
        $this->assertTrue($hrmRes['success']);
        $this->assertDatabaseHas('email_messages', [
            'linked_module' => 'hrm',
            'subject' => 'Slip Gaji November',
            'status' => 'SENT',
        ]);

        // Admin views, account update, create disabled automation rule, toggle, thread history & contextual pages
        $this->actingAs($admin)->get(route('email-center.accounts'))->assertStatus(200);
        $this->actingAs($admin)->get(route('email-center.automations'))->assertStatus(200);
        $this->actingAs($admin)->get(route('email-center.thread-history', ['account_code' => 'hrm']))->assertStatus(200)->assertJson(['success' => true]);

        $doAccount = EmailAccount::where('code', 'do')->firstOrFail();
        $this->actingAs($admin)->put(route('email-center.accounts.update', $doAccount->id), [
            'email_address' => 'do-desk@genie-logistics.id',
            'display_name' => 'GENIE DO Pelayaran',
            'is_active' => 1,
        ])->assertRedirect();
        $this->assertEquals('do-desk@genie-logistics.id', $doAccount->fresh()->email_address);

        $this->actingAs($admin)->post(route('email-center.automations.store'), [
            'name' => 'Rule Baru Aman',
            'source_module' => 'do',
            'trigger_event' => 'do.custom_alert',
            'email_account_id' => $doAccount->id,
            'template_id' => DocumentTemplate::where('code', 'EMAIL_DO_DEFAULT')->value('id'),
            'recipient_mode' => 'custom',
            'custom_recipients' => 'pelayaran@line.co.id',
            'requires_approval' => 1,
        ])->assertRedirect();
        $createdRule = EmailAutomationRule::where('name', 'Rule Baru Aman')->firstOrFail();
        $this->assertFalse($createdRule->is_active);

        $this->actingAs($admin)->post(route('email-center.automations.toggle', $createdRule->id))->assertRedirect();
        $this->assertTrue($createdRule->fresh()->is_active);

        // Contextual pages render 200 without Blade errors
        $this->actingAs($admin)->get(route('finance.invoices.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('core.do.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('core.traffic.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('hrm.index'))->assertStatus(200);
        $this->actingAs($admin)->get(route('inbox.index'))->assertStatus(200);
    }

    public function test_setting_mom_config_and_email_center_accounts_stay_in_sync(): void
    {
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $admin = $this->makeUserWithPerms('R-SYNC-ADM', [
            'setting.view',
            'setting.manage',
            'finance.view',
            'document.view',
            'traffic.view',
            'hrm.view',
            'do.view',
        ]);

        // 1. Update akun finance via /email-center/accounts -> harus langsung tampil di /setting?tab=mom_config & SystemSetting
        $finAccount = EmailAccount::where('code', 'finance')->firstOrFail();
        $this->actingAs($admin)->put(route('email-center.accounts.update', $finAccount->id), [
            'email_address' => 'billing-sync@agungtranssolusindo.com',
            'display_name' => 'PT Agung Trans Solusindo Billing',
            'reply_to' => 'ap-sync@agungtranssolusindo.com',
            'is_active' => 1,
            'is_custom_smtp' => 1,
            'smtp_host' => 'smtp.zoho.com',
            'smtp_port' => 465,
            'smtp_encryption' => 'ssl',
            'smtp_username' => 'billing-sync@agungtranssolusindo.com',
            'smtp_password' => 'TopSecretPass!77',
        ])->assertRedirect();

        $this->assertSame('billing-sync@agungtranssolusindo.com', \App\Models\SystemSetting::get('email_finance_from_address'));
        $this->assertSame('smtp.zoho.com', \App\Models\SystemSetting::get('email_finance_smtp_host'));

        $settingPage = $this->actingAs($admin)->get(route('setting.index', ['tab' => 'mom_config']))->assertOk();
        $settingPage->assertSee('billing-sync@agungtranssolusindo.com');
        $settingPage->assertSee('PT Agung Trans Solusindo Billing');
        $settingPage->assertSee('smtp.zoho.com');
        $settingPage->assertDontSee('TopSecretPass!77');

        // 2. Simpan dari /setting/mom-config (dengan password kosong) -> EmailAccount terupdate & password lama tetap terjaga
        $this->actingAs($admin)->post(route('setting.mom-config.update'), [
            'email_accounts' => [
                'finance' => [
                    'from_address' => 'finance-mom@agungtranssolusindo.com',
                    'from_name' => 'Agung Trans Finance Updated',
                    'reply_to' => 'finance-mom@agungtranssolusindo.com',
                    'subject' => 'Tagihan Resmi Updated',
                    'smtp_custom' => '1',
                    'smtp_host' => 'mail.agungtranssolusindo.com',
                    'smtp_port' => 587,
                    'smtp_encryption' => 'tls',
                    'smtp_username' => 'finance-mom@agungtranssolusindo.com',
                    'smtp_password' => '',
                ],
                'hrm' => [
                    'from_address' => 'hrd-sync@agungtranssolusindo.com',
                    'from_name' => 'Agung Trans HRD',
                    'reply_to' => 'hrd-sync@agungtranssolusindo.com',
                    'smtp_host' => '',
                    'smtp_port' => 587,
                    'smtp_encryption' => 'tls',
                    'smtp_username' => '',
                    'smtp_password' => '',
                ],
            ],
        ])->assertRedirect(route('setting.index', ['tab' => 'mom_config']));

        $finAccount->refresh();
        $this->assertSame('finance-mom@agungtranssolusindo.com', $finAccount->email_address);
        $this->assertSame('Agung Trans Finance Updated', $finAccount->display_name);
        $this->assertSame('mail.agungtranssolusindo.com', $finAccount->smtp_host);
        $this->assertSame('TopSecretPass!77', $finAccount->smtp_password);
        $this->assertSame('Tagihan Resmi Updated', \App\Models\SystemSetting::get('email_finance_subject'));

        $hrmAccount = EmailAccount::where('code', 'hrm')->firstOrFail();
        $this->assertSame('hrd-sync@agungtranssolusindo.com', $hrmAccount->email_address);

        $accountsPage = $this->actingAs($admin)->get(route('email-center.accounts'))->assertOk();
        $accountsPage->assertSee('finance-mom@agungtranssolusindo.com');
        $accountsPage->assertSee('hrd-sync@agungtranssolusindo.com');

        // 3. Tambah akun custom di /email-center/accounts -> ikut muncul di /setting?tab=mom_config
        $this->actingAs($admin)->post(route('email-center.accounts.store'), [
            'code' => 'cs_ops',
            'name' => 'Customer Care Ops',
            'email_address' => 'cs-ops@agungtranssolusindo.com',
            'display_name' => 'Agung Trans CS Ops',
            'required_permission' => 'setting.view',
        ])->assertRedirect();

        $this->actingAs($admin)->get(route('setting.index', ['tab' => 'mom_config']))
            ->assertOk()
            ->assertSee('cs-ops@agungtranssolusindo.com')
            ->assertSee('Customer Care Ops');

        // 4. Endpoint test-smtp kini mendukung hrm / do / custom account code
        $this->actingAs($admin)->postJson(route('setting.test-smtp'), [
            'division' => 'hrm',
            'test_email' => 'hrd-sync@agungtranssolusindo.com',
            'is_custom_smtp' => false,
            'from_address' => 'hrd-sync@agungtranssolusindo.com',
            'from_name' => 'Agung Trans HRD',
        ])->assertOk()->assertJsonPath('success', true);
    }

    public function test_email_center_compose_supports_custom_header_footer_multi_cc_and_attachments(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $admin = $this->makeUserWithPerms('R-EC-COMP', [
            'do.view',
            'finance.view',
            'setting.view',
        ]);

        $doAccount = EmailAccount::where('code', 'do')->firstOrFail();

        $this->actingAs($admin)
            ->get(route('email-center.index', ['account' => 'do']))
            ->assertOk()
            ->assertSee('email_header')
            ->assertSee('email_footer')
            ->assertSee('Multi-CC')
            ->assertSee('Pratinjau Email Asli');

        $this->actingAs($admin)->post(route('email-center.send'), [
            'account_id' => $doAccount->id,
            'to' => 'vendor@shippingline.co.id',
            'cc' => 'fin@agungtranssolusindo.com, ops@agungtranssolusindo.com',
            'bcc' => 'audit@agungtranssolusindo.com',
            'subject' => 'Uji Email Client Asli',
            'email_header' => 'HEADER RESMI DIVISI DO',
            'body_html' => 'Isi pesan resmi dari komposer Email Center.',
            'email_footer' => 'FOOTER RESMI DIVISI DO & HOTLINE',
            'attachments' => [
                \Illuminate\Http\UploadedFile::fake()->create('inv_test.pdf', 45, 'application/pdf'),
                \Illuminate\Http\UploadedFile::fake()->create('packing_test.pdf', 30, 'application/pdf'),
            ],
        ])->assertRedirect();

        $sent = EmailMessage::where('subject', 'Uji Email Client Asli')->latest('created_at')->firstOrFail();
        $this->assertSame(['fin@agungtranssolusindo.com', 'ops@agungtranssolusindo.com'], $sent->cc_addresses);
        $this->assertSame(['audit@agungtranssolusindo.com'], $sent->bcc_addresses);
        $this->assertStringContainsString('HEADER RESMI DIVISI DO', (string) $sent->body_html);
        $this->assertStringContainsString('Isi pesan resmi dari komposer Email Center.', (string) $sent->body_html);
        $this->assertStringContainsString('FOOTER RESMI DIVISI DO &amp; HOTLINE', (string) $sent->body_html);
        $this->assertSame(2, $sent->attachments()->count());
    }

    public function test_email_account_can_be_deactivated_and_toggled_with_proper_guards(): void
    {
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $admin = $this->makeUserWithPerms('R-EC-TGL-ADM', [
            'setting.view',
            'setting.manage',
            'finance.view',
            'do.view',
        ]);
        $viewer = $this->makeUserWithPerms('R-EC-TGL-VIEW', [
            'finance.view',
        ]);

        $doAccount = EmailAccount::where('code', 'do')->firstOrFail();
        $doAccount->update([
            'is_active' => true,
            'is_imap_enabled' => true,
            'imap_host' => 'imap.example.test',
        ]);

        // 1. Permission guard: non-setting.manage cannot toggle
        $this->actingAs($viewer)
            ->postJson(route('email-center.accounts.toggle', $doAccount->id))
            ->assertStatus(403);

        // 2. PUT update without is_active (or is_active = 0) must deactivate the account
        $this->actingAs($admin)->put(route('email-center.accounts.update', $doAccount->id), [
            'email_address' => $doAccount->email_address,
            'display_name' => $doAccount->display_name,
            'is_active' => '0',
        ])->assertRedirect();
        $this->assertFalse((bool) $doAccount->fresh()->is_active);

        // 3. Inactive account blocks outbound send & IMAP sync
        $this->actingAs($admin)->post(route('email-center.send'), [
            'account_id' => $doAccount->id,
            'to' => 'client@example.com',
            'subject' => 'Harus ditolak saat nonaktif',
            'body_html' => '<p>Test</p>',
        ])->assertSessionHas('error');

        $syncRes = app(EmailCenterService::class)->syncImapInbox($doAccount->fresh());
        $this->assertFalse($syncRes['success']);
        $this->assertStringContainsString('sedang nonaktif', $syncRes['message']);

        // 4. Toggle via JSON AJAX reactivates (false -> true) then flips back (true -> false)
        $this->actingAs($admin)
            ->postJson(route('email-center.accounts.toggle', $doAccount->id))
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('is_active', true);
        $this->assertTrue((bool) $doAccount->fresh()->is_active);

        // 5. Toggle via standard POST form redirect flips back (true -> false)
        $this->actingAs($admin)
            ->post(route('email-center.accounts.toggle', $doAccount->id))
            ->assertRedirect();
        $this->assertFalse((bool) $doAccount->fresh()->is_active);

        // 6. Accounts page renders simplified Grouped Inset List UI & 1-click switch
        $this->actingAs($admin)
            ->get(route('email-center.accounts'))
            ->assertOk()
            ->assertSee('Akun Email Divisi')
            ->assertSee('role="switch"', false)
            ->assertSee(route('email-center.accounts.toggle', $doAccount->id), false);
    }
}

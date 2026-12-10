<?php

namespace Tests\Feature;

use App\Models\Client;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Permission;
use App\Models\Role;
use App\Models\Shipment;
use App\Models\ShippingVendor;
use App\Models\User;
use App\Services\Email\EmailAccountService;
use App\Services\Email\EmailCenterService;
use App\Services\Email\NativeImapClient;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\TestCase;

class WebmailGmailExperienceTest extends TestCase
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

    public function test_rich_html_compose_reply_with_bcc_and_xss_sanitization(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $trafficUser = $this->makeUserWithPerms('R-WEBMAIL-TRF', ['traffic.view']);
        $trafficAccount = EmailAccount::where('code', 'traffic')->firstOrFail();

        // 1. Rich HTML compose preserves safe formatting tags and strips XSS payloads
        $richHtml = '<p><strong>Pengiriman Gate Out</strong></p><ul><li>Nopol: B 9090 UEX</li></ul><p><a href="https://agungtranssolusindo.co.id">Lacak Kargo</a></p><script>alert("xss")</script>';
        $this->actingAs($trafficUser)
            ->post(route('email-center.send'), [
                'account_id' => $trafficAccount->id,
                'to' => 'warehouse@client.co.id',
                'cc' => 'ops@client.co.id, dispatch@client.co.id',
                'bcc' => 'audit@agungtrans.co.id',
                'subject' => 'Update Gate Out Rich Format',
                'body_html' => $richHtml,
            ])
            ->assertRedirect();

        $sentMsg = EmailMessage::where('email_account_id', $trafficAccount->id)
            ->where('subject', 'Update Gate Out Rich Format')
            ->firstOrFail();

        $this->assertStringContainsString('<strong>Pengiriman Gate Out</strong>', $sentMsg->body_html);
        $this->assertStringContainsString('<ul><li>Nopol: B 9090 UEX</li></ul>', $sentMsg->body_html);
        $this->assertStringContainsString('https://agungtranssolusindo.co.id', $sentMsg->body_html);
        $this->assertStringNotContainsString('<script>', $sentMsg->body_html);
        $this->assertSame(['audit@agungtrans.co.id'], $sentMsg->bcc_addresses);

        // 2. Plain text newlines are preserved as <br>
        $this->actingAs($trafficUser)
            ->post(route('email-center.send'), [
                'account_id' => $trafficAccount->id,
                'to' => 'driver@client.co.id',
                'subject' => 'Plain Text Newline Test',
                'body_html' => "Baris Pertama\nBaris Kedua",
            ])
            ->assertRedirect();

        $plainMsg = EmailMessage::where('email_account_id', $trafficAccount->id)
            ->where('subject', 'Plain Text Newline Test')
            ->firstOrFail();
        $this->assertStringContainsString('<br', $plainMsg->body_html);
        $this->assertStringContainsString('Baris Pertama', $plainMsg->body_html);
        $this->assertStringContainsString('Baris Kedua', $plainMsg->body_html);

        // 3. Reply preserves RFC 5322 threading & supports BCC
        $this->actingAs($trafficUser)
            ->post(route('email-center.messages.reply', $sentMsg->id), [
                'mode' => 'reply_all',
                'bcc' => 'manager@agungtrans.co.id',
                'body_html' => '<p><em>Sudah kami teruskan ke supir.</em></p>',
            ])
            ->assertRedirect();

        $replyMsg = EmailMessage::where('email_account_id', $trafficAccount->id)
            ->where('in_reply_to', $sentMsg->message_id)
            ->firstOrFail();
        $this->assertSame($sentMsg->thread_id, $replyMsg->thread_id);
        $this->assertSame(['manager@agungtrans.co.id'], $replyMsg->bcc_addresses);
        $this->assertStringContainsString('<em>Sudah kami teruskan ke supir.</em>', $replyMsg->body_html);
    }

    public function test_webmail_poll_bulk_actions_filters_ui_and_rbac_isolation(): void
    {
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $doUser = $this->makeUserWithPerms('R-WEBMAIL-DO', ['do.view']);
        $adminUser = $this->makeUserWithPerms('R-WEBMAIL-ADM', ['finance.view', 'document.view', 'traffic.view', 'hrm.view', 'do.view', 'setting.manage']);

        $doAccount = EmailAccount::where('code', 'do')->firstOrFail();
        $finAccount = EmailAccount::where('code', 'finance')->firstOrFail();

        $in2 = EmailMessage::create([
            'email_account_id' => $doAccount->id,
            'direction' => 'INBOUND',
            'folder' => 'inbox',
            'status' => 'RECEIVED',
            'thread_id' => (string) Str::uuid(),
            'from_address' => 'cs@cosco.com',
            'from_name' => 'COSCO Import',
            'to_addresses' => [$doAccount->email_address],
            'subject' => 'Revisi ETA Kapal',
            'body_html' => '<p>ETA mundur 1 hari.</p>',
            'body_text' => 'ETA mundur 1 hari.',
            'snippet' => 'ETA mundur 1 hari.',
            'is_read' => false,
            'has_attachments' => false,
            'received_at' => now()->subMinutes(5),
        ]);

        $in1 = EmailMessage::create([
            'email_account_id' => $doAccount->id,
            'direction' => 'INBOUND',
            'folder' => 'inbox',
            'status' => 'RECEIVED',
            'thread_id' => (string) Str::uuid(),
            'from_address' => 'cs@evergreen.com',
            'from_name' => 'Evergreen DO Desk',
            'to_addresses' => [$doAccount->email_address],
            'subject' => 'Invoice DO BL-9988',
            'body_html' => '<p>Silakan lunasi invoice DO terlampir.</p>',
            'body_text' => 'Silakan lunasi invoice DO terlampir.',
            'snippet' => 'Silakan lunasi invoice DO terlampir.',
            'is_read' => false,
            'has_attachments' => true,
            'received_at' => now(),
        ]);

        $finMsg = EmailMessage::create([
            'email_account_id' => $finAccount->id,
            'direction' => 'INBOUND',
            'folder' => 'inbox',
            'status' => 'RECEIVED',
            'thread_id' => (string) Str::uuid(),
            'from_address' => 'bank@bca.co.id',
            'to_addresses' => [$finAccount->email_address],
            'subject' => 'Mutasi Finance',
            'body_html' => '<p>Rahasia finance</p>',
            'is_read' => false,
            'received_at' => now(),
        ]);

        // Poll returns unread count for authorized account and blocks unauthorized account
        $this->actingAs($doUser)
            ->getJson(route('email-center.poll', ['account' => 'do', 'folder' => 'inbox']))
            ->assertOk()
            ->assertJsonPath('account_code', 'do')
            ->assertJsonPath('unread_inbox_count', 2)
            ->assertJsonPath('latest_message_id', $in1->id);

        $this->actingAs($doUser)
            ->getJson(route('email-center.poll', ['account' => 'finance']))
            ->assertStatus(403);

        // Bulk action rejects cross-account unauthorized message IDs with 403
        $this->actingAs($doUser)
            ->post(route('email-center.messages.bulk-action'), [
                'message_ids' => [$in1->id, $finMsg->id],
                'action' => 'archive',
            ])
            ->assertStatus(403);
        $this->assertSame('inbox', $finMsg->fresh()->folder);

        // Bulk action updates read & archive for authorized DO user
        $this->actingAs($doUser)
            ->postJson(route('email-center.messages.bulk-action'), [
                'message_ids' => [$in1->id, $in2->id],
                'action' => 'mark_read',
            ])
            ->assertOk()
            ->assertJsonPath('affected', 2);
        $this->assertTrue((bool) $in1->fresh()->is_read);
        $this->assertTrue((bool) $in2->fresh()->is_read);

        // Attachment filter & webmail UI elements render properly
        $this->actingAs($doUser)
            ->get(route('email-center.index', ['account' => 'do', 'folder' => 'inbox', 'filter' => 'attachments']))
            ->assertOk()
            ->assertSee('Invoice DO BL-9988')
            ->assertDontSee('Revisi ETA Kapal')
            ->assertSee('data-wysiwyg-cmd="bold"', false)
            ->assertSee('Auto-Sync (60d)')
            ->assertSee('Balas Semua')
            ->assertSee('Teruskan');

        // Accounts page renders 1-click Gmail/Hostinger/cPanel/Outlook/Zoho presets & IMAP inbox folder
        $this->actingAs($adminUser)
            ->get(route('email-center.accounts'))
            ->assertOk()
            ->assertSee('Gmail / Workspace')
            ->assertSee('Hostinger Webmail')
            ->assertSee('cPanel / Roundcube')
            ->assertSee('name="imap_inbox_folder"', false);
    }

    public function test_imap_mime_parser_handles_quoted_comma_names_and_inline_cid_attachments(): void
    {
        $rawMime = implode("\r\n", [
            'From: "PT Agung Trans, Tbk" <ops@agungtrans.co.id>',
            'To: "DO Desk, ATS" <do@agungtrans.co.id>',
            'Subject: Test Inline CID & Comma Display Name',
            'Message-ID: <cid-comma-test-01@agungtrans.co.id>',
            'MIME-Version: 1.0',
            'Content-Type: multipart/related; boundary="BOUND_RELATED"',
            '',
            '--BOUND_RELATED',
            'Content-Type: text/html; charset="UTF-8"',
            'Content-Transfer-Encoding: 7bit',
            '',
            '<p>Lihat gambar terlampir: <img src="cid:logo123@ats"></p>',
            '--BOUND_RELATED',
            'Content-Type: image/png; name="logo.png"',
            'Content-Transfer-Encoding: base64',
            'Content-ID: <logo123@ats>',
            '',
            'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==',
            '--BOUND_RELATED--',
        ]);

        $parsed = app(NativeImapClient::class)->parseRawMimeMessage($rawMime);

        $this->assertSame('ops@agungtrans.co.id', $parsed['from_address']);
        $this->assertSame('PT Agung Trans, Tbk', $parsed['from_name']);
        $this->assertSame(['do@agungtrans.co.id'], $parsed['to_addresses']);
        $this->assertCount(1, $parsed['attachments']);
        $this->assertSame('logo.png', $parsed['attachments'][0]['filename']);
        $this->assertTrue($parsed['attachments'][0]['is_inline']);
        $this->assertSame('logo123@ats', $parsed['attachments'][0]['content_id']);
    }

    public function test_cid_inline_images_mark_all_read_sidebar_badge_and_do_wysiwyg_compose(): void
    {
        Storage::fake('private');
        Mail::fake();
        app(EmailAccountService::class)->ensureDefaultAccounts();

        $doUser = $this->makeUserWithPerms('R-CID-DO', ['do.view', 'do.process', 'do.manage']);
        $finUser = $this->makeUserWithPerms('R-CID-FIN', ['finance.view']);
        $doAccount = EmailAccount::where('code', 'do')->firstOrFail();

        $msg = EmailMessage::create([
            'email_account_id' => $doAccount->id,
            'direction' => 'INBOUND',
            'folder' => 'inbox',
            'status' => 'RECEIVED',
            'thread_id' => (string) Str::uuid(),
            'from_address' => 'sender@cosco.com',
            'to_addresses' => [$doAccount->email_address],
            'subject' => 'BL Logo & Attachments',
            'body_html' => '<p>Logo: <img src="cid:logo123@ats"></p><script>evil()</script>',
            'is_read' => false,
            'has_attachments' => true,
            'received_at' => now(),
        ]);

        $png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg==');
        Storage::disk('private')->put('email-attachments/do/logo.png', $png);
        $pngAtt = EmailAttachment::create([
            'email_message_id' => $msg->id,
            'filename' => 'logo.png',
            'mime_type' => 'image/png',
            'size_bytes' => strlen($png),
            'storage_disk' => 'private',
            'storage_path' => 'email-attachments/do/logo.png',
            'content_id' => 'logo123@ats',
            'is_inline' => true,
        ]);

        Storage::disk('private')->put('email-attachments/do/unsafe.html', '<script>alert(1)</script>');
        $htmlAtt = EmailAttachment::create([
            'email_message_id' => $msg->id,
            'filename' => 'unsafe.html',
            'mime_type' => 'text/html',
            'size_bytes' => 24,
            'storage_disk' => 'private',
            'storage_path' => 'email-attachments/do/unsafe.html',
        ]);

        // 1. CID image URL rewritten cleanly before sanitizer
        $viewerHtml = app(EmailCenterService::class)->renderMessageHtmlForViewer($msg);
        $this->assertStringContainsString(route('email-center.attachments.inline', $pngAtt->id), $viewerHtml);
        $this->assertStringNotContainsString('<script', $viewerHtml);

        // 2. Inline endpoint serves safe PNG inline + nosniff, forces download on HTML, rejects unauthorized account
        $pngRes = $this->actingAs($doUser)->get(route('email-center.attachments.inline', $pngAtt->id));
        $pngRes->assertOk();
        $this->assertStringContainsString('inline', (string) $pngRes->headers->get('content-disposition'));
        $this->assertSame('nosniff', $pngRes->headers->get('x-content-options') ?? $pngRes->headers->get('x-content-type-options'));

        $htmlRes = $this->actingAs($doUser)->get(route('email-center.attachments.inline', $htmlAtt->id));
        $htmlRes->assertOk();
        $this->assertStringContainsString('attachment', (string) $htmlRes->headers->get('content-disposition'));

        $this->actingAs($finUser)->get(route('email-center.attachments.inline', $pngAtt->id))->assertStatus(403);

        // 3. Sidebar badge shows unread count & DO trigger links directly to folder=inbox before mark-all-read
        $this->actingAs($doUser)
            ->get(route('core.do.index'))
            ->assertOk()
            ->assertSee('data-do-wysiwyg-cmd="bold"', false)
            ->assertSee('Email Center DO')
            ->assertSee('folder=inbox', false);

        // 4. Mark all read works for authorized account and blocks unauthorized account
        $this->actingAs($finUser)->post(route('email-center.accounts.mark-all-read', 'do'))->assertStatus(403);
        $this->actingAs($doUser)->postJson(route('email-center.accounts.mark-all-read', 'do'))
            ->assertOk()
            ->assertJsonPath('updated', 1);
        $this->assertTrue((bool) $msg->fresh()->is_read);

        // 5. DO sendVendorEmail preserves rich HTML & strips XSS
        $client = Client::create([
            'code' => 'CLI-DO-RICH-01',
            'name' => 'PT Rich DO Client',
            'npwp' => '0123456789012345',
            'nib' => '9120001234567',
            'surat_kuasa_expired_at' => now()->addMonths(6)->toDateString(),
            'is_active' => true,
        ]);
        $vendor = ShippingVendor::create([
            'code' => 'SHP-RICH-01',
            'name' => 'Maersk Line',
            'vendor_type' => 'SHIPPING_LINE',
            'pic_email' => 'do@maersk-test.local',
            'is_active' => true,
        ]);
        $shipment = Shipment::create([
            'project_no' => 'SHP-DO-RICH-01',
            'client_id' => $client->id,
            'shipping_vendor_id' => $vendor->id,
            'jenis_layanan' => 'IMPORT_BC20',
            'nomor_bl_awb' => 'MAEU99112233',
            'status_tahap' => 'DO_PROCESSING',
            'created_by_user_id' => $doUser->id,
        ]);

        $this->actingAs($doUser)->post(route('core.do.send-email', $shipment->id), [
            'recipient_email' => 'do@maersk-test.local',
            'email_subject' => 'Request DO Rich HTML',
            'email_body' => '<p><strong>Mohon Rilis DO</strong></p><ul><li>BL: MAEU99112233</li></ul><script>xss()</script>',
        ])->assertRedirect();

        $doEmail = EmailMessage::where('email_account_id', $doAccount->id)
            ->where('subject', 'Request DO Rich HTML')
            ->firstOrFail();
        $this->assertStringContainsString('<strong>Mohon Rilis DO</strong>', $doEmail->body_html);
        $this->assertStringContainsString('<ul><li>BL: MAEU99112233</li></ul>', $doEmail->body_html);
        $this->assertStringNotContainsString('<script>', $doEmail->body_html);
    }
}

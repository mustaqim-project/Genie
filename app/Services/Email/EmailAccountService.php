<?php

namespace App\Services\Email;

use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\SystemSetting;
use App\Models\User;
use Illuminate\Mail\Mailer;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class EmailAccountService
{
    public function __construct(
        protected NativeImapClient $imapClient
    ) {
    }

    /**
     * Ensure the 5 isolated departmental email accounts exist (finance, document, traffic, hrm, do).
     */
    public function ensureDefaultAccounts(): void
    {
        if (!Schema::hasTable('email_accounts')) {
            return;
        }

        $definitions = [
            'finance' => [
                'name' => 'Finance & Penagihan',
                'default_email' => 'finance@genie-logistics.id',
                'default_display' => 'GENIE Finance & Penagihan',
                'required_permission' => 'finance.view',
                'default_template_code' => 'EMAIL_FINANCE_DEFAULT',
                'signature_html' => '<p>Hormat kami,<br><strong>Divisi Finance &amp; Penagihan — PT GENIE Logistik Indonesia</strong></p>',
            ],
            'document' => [
                'name' => 'Dokumen Kepabeanan (PIB/PEB)',
                'default_email' => 'dokumen@genie-logistics.id',
                'default_display' => 'GENIE Customs & Documentation',
                'required_permission' => 'document.view',
                'default_template_code' => 'EMAIL_DOCUMENT_DEFAULT',
                'signature_html' => '<p>Hormat kami,<br><strong>Divisi Dokumen &amp; Kepabeanan PPJK — PT GENIE Logistik Indonesia</strong></p>',
            ],
            'traffic' => [
                'name' => 'Traffic & Operasional Lapangan',
                'default_email' => 'traffic@genie-logistics.id',
                'default_display' => 'GENIE Traffic & Fleet Dispatch',
                'required_permission' => 'traffic.view',
                'default_template_code' => 'EMAIL_TRAFFIC_DEFAULT',
                'signature_html' => '<p>Hormat kami,<br><strong>Divisi Traffic &amp; Armada — PT GENIE Logistik Indonesia</strong></p>',
            ],
            'hrm' => [
                'name' => 'Kepegawaian (HRM & Rekrutmen)',
                'default_email' => 'hrm@genie-logistics.id',
                'default_display' => 'GENIE Human Resources Management',
                'required_permission' => 'hrm.view',
                'default_template_code' => 'EMAIL_HRM_DEFAULT',
                'signature_html' => '<p>Salam hangat,<br><strong>Divisi HRD &amp; Personalia — PT GENIE Logistik Indonesia</strong></p>',
            ],
            'do' => [
                'name' => 'Delivery Order (DO) Pelayaran',
                'default_email' => 'do@genie-logistics.id',
                'default_display' => 'GENIE Delivery Order Desk',
                'required_permission' => 'do.view',
                'default_template_code' => 'EMAIL_DO_DEFAULT',
                'signature_html' => '<p>Hormat kami,<br><strong>Tim Delivery Order &amp; Pelayaran — PT GENIE Logistik Indonesia</strong></p>',
            ],
        ];

        $hasSettings = Schema::hasTable('system_settings');
        $hasTemplates = Schema::hasTable('document_templates');

        foreach ($definitions as $code => $meta) {
            if (EmailAccount::where('code', $code)->exists()) {
                continue;
            }

            $fromAddr = $hasSettings
                ? (SystemSetting::get("email_{$code}_from_address") ?: $meta['default_email'])
                : $meta['default_email'];
            $fromName = $hasSettings
                ? (SystemSetting::get("email_{$code}_from_name") ?: $meta['default_display'])
                : $meta['default_display'];
            $replyTo = $hasSettings
                ? (SystemSetting::get("email_{$code}_reply_to") ?: $fromAddr)
                : $fromAddr;

            $isCustomSmtp = $hasSettings && (bool) SystemSetting::get("email_{$code}_smtp_custom", false);
            $smtpHost = $hasSettings ? (string) SystemSetting::get("email_{$code}_smtp_host", '') : '';
            $smtpPort = $hasSettings ? (int) SystemSetting::get("email_{$code}_smtp_port", 587) : 587;
            $smtpEnc = $hasSettings ? (string) SystemSetting::get("email_{$code}_smtp_encryption", 'tls') : 'tls';
            $smtpUser = $hasSettings ? (string) SystemSetting::get("email_{$code}_smtp_username", '') : '';
            $smtpPass = $hasSettings ? (string) SystemSetting::get("email_{$code}_smtp_password", '') : '';

            $tplId = $hasTemplates
                ? DocumentTemplate::where('code', $meta['default_template_code'])->value('id')
                : null;

            EmailAccount::create([
                'code' => $code,
                'name' => $meta['name'],
                'email_address' => $fromAddr,
                'display_name' => $fromName,
                'reply_to' => $replyTo,
                'signature_html' => $meta['signature_html'],
                'default_template_id' => $tplId,
                'required_permission' => $meta['required_permission'],
                'is_custom_smtp' => $isCustomSmtp,
                'smtp_host' => $smtpHost ?: null,
                'smtp_port' => $smtpPort ?: 587,
                'smtp_encryption' => $smtpEnc ?: 'tls',
                'smtp_username' => $smtpUser ?: null,
                'smtp_password' => $smtpPass ?: null,
                'smtp_timeout' => 15,
                'is_imap_enabled' => false,
                'imap_port' => 993,
                'imap_encryption' => 'ssl',
                'imap_inbox_folder' => 'INBOX',
                'imap_sent_folder' => 'Sent',
                'imap_timeout' => 15,
                'is_active' => true,
                'connection_status' => ($isCustomSmtp && $smtpHost !== '') ? 'CONFIGURED' : 'UNCONFIGURED',
            ]);
        }
    }

    /**
     * @return Collection<int, EmailAccount>
     */
    public function accessibleAccounts(User $user, bool $onlyActive = false): Collection
    {
        $this->ensureDefaultAccounts();

        $query = EmailAccount::query()->orderByRaw("CASE code WHEN 'finance' THEN 1 WHEN 'document' THEN 2 WHEN 'traffic' THEN 3 WHEN 'hrm' THEN 4 WHEN 'do' THEN 5 ELSE 9 END");
        if ($onlyActive) {
            $query->where('is_active', true);
        }

        return $query->get()->filter(fn (EmailAccount $acc) => $this->canAccessAccount($user, $acc))->values();
    }

    public function canAccessAccount(User $user, EmailAccount $account): bool
    {
        return $user->hasPermission($account->required_permission);
    }

    public function authorizeAccount(User $user, EmailAccount $account): void
    {
        if (!$this->canAccessAccount($user, $account)) {
            abort(403, "Anda tidak memiliki izin mengakses akun email [{$account->code}] ({$account->required_permission}).");
        }
    }

    public function findByCodeOrFail(string $code): EmailAccount
    {
        $this->ensureDefaultAccounts();

        return EmailAccount::where('code', strtolower(trim($code)))->firstOrFail();
    }

    /**
     * Build an isolated Mailer instance for the given EmailAccount without leaking config across divisions.
     *
     * @return \Illuminate\Contracts\Mail\Mailer|Mailer
     */
    public function buildSmtpMailer(EmailAccount $account, ?array $runtimeOverride = null)
    {
        $isCustom = $runtimeOverride['is_custom_smtp'] ?? $account->is_custom_smtp;
        $host = trim((string) ($runtimeOverride['smtp_host'] ?? $account->smtp_host ?? ''));
        $port = (int) ($runtimeOverride['smtp_port'] ?? $account->smtp_port ?? 587);
        $enc = strtolower((string) ($runtimeOverride['smtp_encryption'] ?? $account->smtp_encryption ?? 'tls'));
        $user = trim((string) ($runtimeOverride['smtp_username'] ?? $account->smtp_username ?? ''));
        $pass = (string) ($runtimeOverride['smtp_password'] ?? $account->smtp_password ?? '');
        $timeout = max(5, min(60, (int) ($runtimeOverride['smtp_timeout'] ?? $account->smtp_timeout ?? 15)));

        if ($isCustom && $host !== '' && $user !== '') {
            if (in_array($enc, ['none', 'null', ''], true)) {
                $enc = null;
            }
            $mailerName = 'email_acc_' . $account->code . '_' . substr(md5($host . '|' . $port . '|' . $user), 0, 8);
            config([
                "mail.mailers.{$mailerName}" => [
                    'transport' => 'smtp',
                    'scheme' => $enc === 'ssl' ? 'smtps' : ($enc === 'tls' ? 'smtp' : null),
                    'host' => $host,
                    'port' => $port ?: 587,
                    'encryption' => $enc,
                    'username' => $user,
                    'password' => $pass,
                    'timeout' => $timeout,
                    'local_domain' => env('MAIL_EHLO_DOMAIN'),
                ],
            ]);

            return Mail::mailer($mailerName);
        }

        return Mail::mailer(config('mail.default', 'log'));
    }

    public function testSmtp(EmailAccount $account, ?string $recipient = null, ?array $runtimeOverride = null): array
    {
        $to = trim((string) ($recipient ?: $account->email_address));
        if (!filter_var($to, FILTER_VALIDATE_EMAIL)) {
            return ['success' => false, 'message' => 'Alamat email tujuan pengujian tidak valid.'];
        }

        $fromAddr = trim((string) ($runtimeOverride['email_address'] ?? $account->email_address));
        $fromName = trim((string) ($runtimeOverride['display_name'] ?? $account->display_name));
        $replyTo = trim((string) ($runtimeOverride['reply_to'] ?? $account->reply_to ?? $fromAddr));

        try {
            $mailer = $this->buildSmtpMailer($account, $runtimeOverride);
            $mailer->raw(
                "Uji coba koneksi SMTP independen akun [{$account->name}].\nWaktu: " . now()->format('d/m/Y H:i:s') . " WIB\nSender: {$fromName} <{$fromAddr}>",
                function ($message) use ($to, $fromAddr, $fromName, $replyTo, $account): void {
                    $message->to($to)
                        ->from($fromAddr, $fromName)
                        ->replyTo($replyTo ?: $fromAddr)
                        ->subject("[GENIE Email Center] Uji Koneksi SMTP Akun {$account->name}");
                }
            );

            $account->update([
                'connection_status' => 'HEALTHY',
                'last_error' => null,
            ]);

            return [
                'success' => true,
                'message' => "Uji kirim SMTP akun [{$account->name}] ke {$to} berhasil.",
            ];
        } catch (\Throwable $e) {
            Log::warning("SMTP test failed for email account {$account->code}: " . $e->getMessage());
            $account->update([
                'connection_status' => 'ERROR',
                'last_error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'message' => 'Koneksi SMTP gagal: ' . $e->getMessage(),
            ];
        }
    }

    public function testImap(EmailAccount $account, ?array $runtimeOverride = null): array
    {
        $cfg = [
            'imap_host' => $runtimeOverride['imap_host'] ?? $account->imap_host,
            'imap_port' => (int) ($runtimeOverride['imap_port'] ?? $account->imap_port ?? 993),
            'imap_encryption' => $runtimeOverride['imap_encryption'] ?? $account->imap_encryption ?? 'ssl',
            'imap_username' => $runtimeOverride['imap_username'] ?? $account->imap_username,
            'imap_password' => ($runtimeOverride['imap_password'] ?? '') !== '' ? $runtimeOverride['imap_password'] : $account->imap_password,
            'imap_timeout' => (int) ($runtimeOverride['imap_timeout'] ?? $account->imap_timeout ?? 15),
        ];

        $result = $this->imapClient->testConnection($cfg);

        $account->update([
            'connection_status' => $result['success'] ? 'HEALTHY' : 'ERROR',
            'last_error' => $result['success'] ? null : $result['message'],
            'last_synced_at' => $result['success'] ? now() : $account->last_synced_at,
        ]);

        return $result;
    }
}

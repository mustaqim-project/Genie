<?php

namespace App\Services\Email;

use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\EmailAutomationLog;
use App\Models\EmailAutomationRule;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class EmailAutomationService
{
    public function __construct(
        protected EmailAccountService $accountService,
        protected EmailCenterService $emailCenterService
    ) {
    }

    /**
     * Seed default automation rules across all 5 integrations - safely INACTIVE by default.
     */
    public function ensureDefaultRules(): void
    {
        if (!Schema::hasTable('email_automation_rules') || !Schema::hasTable('email_accounts')) {
            return;
        }

        $this->accountService->ensureDefaultAccounts();
        $accounts = EmailAccount::all()->keyBy('code');

        $defaults = [
            ['code' => 'FIN_INVOICE_ISSUED', 'name' => 'Finance: Kirim Invoice Saat Diterbitkan', 'source_module' => 'finance', 'trigger_event' => 'finance.invoice_issued', 'account' => 'finance', 'template_code' => 'EMAIL_FINANCE_DEFAULT', 'requires_approval' => true],
            ['code' => 'FIN_PAYMENT_RECEIVED', 'name' => 'Finance: Konfirmasi Pembayaran Diterima', 'source_module' => 'finance', 'trigger_event' => 'finance.payment_received', 'account' => 'finance', 'template_code' => 'EMAIL_FINANCE_DEFAULT', 'requires_approval' => true],
            ['code' => 'FIN_VENDOR_BILL_APPROVED', 'name' => 'Finance: Kirim Notifikasi Tagihan Vendor Disetujui', 'source_module' => 'finance', 'trigger_event' => 'finance.vendor_bill_approved', 'account' => 'finance', 'template_code' => 'EMAIL_APPROVAL_DEFAULT', 'requires_approval' => false],
            ['code' => 'DOC_UPLOADED', 'name' => 'Document: Notifikasi Berkas Diunggah', 'source_module' => 'document', 'trigger_event' => 'document.uploaded', 'account' => 'document', 'template_code' => 'EMAIL_DOCUMENT_DEFAULT', 'requires_approval' => false],
            ['code' => 'DOC_APPROVAL_REQUEST', 'name' => 'Document: Permintaan Review / Approval Pabean', 'source_module' => 'document', 'trigger_event' => 'document.approval_required', 'account' => 'document', 'template_code' => 'EMAIL_APPROVAL_DEFAULT', 'requires_approval' => true],
            ['code' => 'TRF_STATUS_CHANGED', 'name' => 'Traffic: Notifikasi Perubahan Status & SPPB', 'source_module' => 'traffic', 'trigger_event' => 'traffic.status_changed', 'account' => 'traffic', 'template_code' => 'EMAIL_TRAFFIC_DEFAULT', 'requires_approval' => false],
            ['code' => 'TRF_COORDINATION_NOTICE', 'name' => 'Traffic: Koordinasi Pengeluaran Lapangan', 'source_module' => 'traffic', 'trigger_event' => 'traffic.coordination_needed', 'account' => 'traffic', 'template_code' => 'EMAIL_TRAFFIC_DEFAULT', 'requires_approval' => false],
            ['code' => 'HRM_ANNOUNCEMENT', 'name' => 'HRM: Pengumuman & Administrasi Karyawan', 'source_module' => 'hrm', 'trigger_event' => 'hrm.employee_notice', 'account' => 'hrm', 'template_code' => 'EMAIL_HRM_DEFAULT', 'requires_approval' => true],
            ['code' => 'HRM_LEAVE_UPDATED', 'name' => 'HRM: Pemberitahuan Status Cuti / Koreksi', 'source_module' => 'hrm', 'trigger_event' => 'hrm.leave_updated', 'account' => 'hrm', 'template_code' => 'EMAIL_HRM_DEFAULT', 'requires_approval' => false],
            ['code' => 'DO_REQUEST_CREATED', 'name' => 'DO: Permintaan Penebusan DO ke Pelayaran', 'source_module' => 'do', 'trigger_event' => 'do.requested', 'account' => 'do', 'template_code' => 'EMAIL_DO_DEFAULT', 'requires_approval' => true],
            ['code' => 'DO_RELEASED_CONFIRM', 'name' => 'DO: Konfirmasi Rilis Delivery Order Selesai', 'source_module' => 'do', 'trigger_event' => 'do.released', 'account' => 'do', 'template_code' => 'EMAIL_DO_DEFAULT', 'requires_approval' => true],
        ];

        $templates = Schema::hasTable('document_templates')
            ? DocumentTemplate::pluck('id', 'code')
            : collect();

        foreach ($defaults as $def) {
            if (EmailAutomationRule::where('code', $def['code'])->exists()) {
                continue;
            }
            $acc = $accounts->get($def['account']);
            if (!$acc) {
                continue;
            }

            EmailAutomationRule::create([
                'name' => $def['name'],
                'code' => $def['code'],
                'source_module' => $def['source_module'],
                'trigger_event' => $def['trigger_event'],
                'email_account_id' => $acc->id,
                'template_id' => $templates->get($def['template_code']),
                'recipient_mode' => 'entity_contact',
                'is_active' => false, // Always disabled until explicitly enabled & tested
                'requires_approval' => $def['requires_approval'],
                'max_retries' => 3,
                'rate_limit_per_hour' => 60,
            ]);
        }
    }

    /**
     * Evaluate active automation rules for an application event with idempotency, rate limiting, and approval safety.
     *
     * @return array<int, EmailAutomationLog>
     */
    public function trigger(string $event, array $context = [], ?string $entityId = null): array
    {
        if (!Schema::hasTable('email_automation_rules') || !Schema::hasTable('email_automation_logs')) {
            return [];
        }

        $rules = EmailAutomationRule::with(['account', 'template'])
            ->where('trigger_event', $event)
            ->where('is_active', true)
            ->get();

        $logs = [];
        foreach ($rules as $rule) {
            if (!$rule->account || !$rule->account->is_active || !$rule->template || !$rule->template->is_active) {
                $logs[] = $this->recordSkipped($rule, $event, $entityId, 'Sender account atau template tidak aktif/valid.');
                continue;
            }

            if (!$this->matchesConditions($rule->conditions_json ?? [], $context)) {
                continue;
            }

            $recipients = $this->resolveRecipients($rule, $context);
            if (empty($recipients)) {
                $logs[] = $this->recordSkipped($rule, $event, $entityId, 'Tidak ada alamat email penerima yang valid.');
                continue;
            }

            // Hourly rate-limit anti-flood guard
            $sentLastHour = EmailAutomationLog::where('rule_id', $rule->id)
                ->where('status', 'SENT')
                ->where('created_at', '>=', now()->subHour())
                ->count();
            if ($sentLastHour >= max(1, (int) $rule->rate_limit_per_hour)) {
                $logs[] = $this->recordSkipped($rule, $event, $entityId, "Batas pengiriman per jam ({$rule->rate_limit_per_hour}) tercapai.");
                continue;
            }

            // Deterministic idempotency check prevents duplicate sends & retry loops
            $idempotencyKey = sha1($rule->id . '|' . $event . '|' . ($entityId ?? '') . '|' . implode(',', $recipients));
            if (EmailAutomationLog::where('idempotency_key', $idempotencyKey)->exists()) {
                continue;
            }

            if ($rule->requires_approval) {
                $logs[] = EmailAutomationLog::create([
                    'rule_id' => $rule->id,
                    'event_key' => $entityId ? "{$event}:{$entityId}" : $event,
                    'idempotency_key' => $idempotencyKey,
                    'recipient' => implode(', ', $recipients),
                    'status' => 'PENDING_APPROVAL',
                    'attempts' => 0,
                    'payload_snapshot' => [
                        'recipients' => $recipients,
                        'variables' => $this->scrubContext($context),
                        'linkable_type' => $context['linkable_type'] ?? null,
                        'linkable_id' => $entityId,
                    ],
                ]);
                continue;
            }

            $logs[] = $this->dispatchRuleLog($rule, $recipients, $context, $event, $entityId, $idempotencyKey);
        }

        return $logs;
    }

    public function approvePendingLog(User $approver, EmailAutomationLog $log): EmailAutomationLog
    {
        if ($log->status !== 'PENDING_APPROVAL') {
            throw new \RuntimeException('Log otomasi ini tidak berstatus menunggu persetujuan.');
        }

        $rule = $log->rule()->with(['account', 'template'])->firstOrFail();
        $this->accountService->authorizeAccount($approver, $rule->account);

        $snapshot = $log->payload_snapshot ?? [];
        $recipients = $snapshot['recipients'] ?? $this->emailCenterService->normalizeEmailList($log->recipient);
        $vars = $snapshot['variables'] ?? [];

        return $this->dispatchExistingOrNew($rule, $recipients, $vars, $log, $approver);
    }

    public function rejectPendingLog(User $approver, EmailAutomationLog $log, ?string $reason = null): EmailAutomationLog
    {
        if ($log->status !== 'PENDING_APPROVAL') {
            throw new \RuntimeException('Log otomasi ini tidak berstatus menunggu persetujuan.');
        }

        $rule = $log->rule()->with('account')->firstOrFail();
        $this->accountService->authorizeAccount($approver, $rule->account);

        $log->update([
            'status' => 'REJECTED',
            'error_message' => $reason ?: "Ditolak oleh {$approver->name}.",
            'executed_at' => now(),
        ]);

        return $log->fresh();
    }

    protected function dispatchRuleLog(
        EmailAutomationRule $rule,
        array $recipients,
        array $context,
        string $event,
        ?string $entityId,
        string $idempotencyKey
    ): EmailAutomationLog {
        $log = EmailAutomationLog::create([
            'rule_id' => $rule->id,
            'event_key' => $entityId ? "{$event}:{$entityId}" : $event,
            'idempotency_key' => $idempotencyKey,
            'recipient' => implode(', ', $recipients),
            'status' => 'PENDING',
            'attempts' => 1,
            'payload_snapshot' => [
                'recipients' => $recipients,
                'variables' => $this->scrubContext($context),
                'linkable_type' => $context['linkable_type'] ?? null,
                'linkable_id' => $entityId,
            ],
        ]);

        return $this->dispatchExistingOrNew($rule, $recipients, $this->scrubContext($context), $log, auth()->user());
    }

    protected function dispatchExistingOrNew(
        EmailAutomationRule $rule,
        array $recipients,
        array $variables,
        EmailAutomationLog $log,
        ?User $actor = null
    ): EmailAutomationLog {
        try {
            $rendered = $rule->template->render($variables);
            $actingUser = $actor ?: User::where('is_active', true)->get()->first(
                fn (User $u) => $this->accountService->canAccessAccount($u, $rule->account)
            );
            if (!$actingUser) {
                throw new \RuntimeException("Tidak ada pengguna aktif dengan izin [{$rule->account->required_permission}] untuk mengeksekusi rule ini.");
            }

            $msg = $this->emailCenterService->compose($actingUser, $rule->account, [
                'to' => $recipients,
                'cc' => $rule->cc_recipients ?? [],
                'bcc' => $rule->bcc_recipients ?? [],
                'subject' => $rendered['subject'] ?: $rule->name,
                'body_html' => nl2br(e((string) ($rendered['body'] ?? ''))),
                'template_id' => $rule->template->id,
                'skip_template_render' => true,
                'append_signature' => true,
                'linked_module' => $rule->source_module,
                'linkable_type' => ($log->payload_snapshot['linkable_type'] ?? null),
                'linkable_id' => ($log->payload_snapshot['linkable_id'] ?? null),
            ]);

            $log->update([
                'email_message_id' => $msg->id,
                'status' => 'SENT',
                'attempts' => max(1, (int) $log->attempts),
                'error_message' => null,
                'executed_at' => now(),
            ]);
            $rule->update(['last_triggered_at' => now()]);
        } catch (\Throwable $e) {
            Log::warning("Email automation failed for rule {$rule->code}: " . $e->getMessage());
            $log->update([
                'status' => 'FAILED',
                'attempts' => ((int) $log->attempts) + 1,
                'error_message' => $e->getMessage(),
                'executed_at' => now(),
            ]);
        }

        return $log->fresh();
    }

    protected function recordSkipped(EmailAutomationRule $rule, string $event, ?string $entityId, string $reason): EmailAutomationLog
    {
        return EmailAutomationLog::create([
            'rule_id' => $rule->id,
            'event_key' => $entityId ? "{$event}:{$entityId}" : $event,
            'idempotency_key' => sha1('skip|' . $rule->id . '|' . $event . '|' . ($entityId ?? '') . '|' . microtime(true)),
            'status' => 'SKIPPED',
            'attempts' => 0,
            'error_message' => $reason,
            'executed_at' => now(),
        ]);
    }

    protected function matchesConditions(array $conditions, array $context): bool
    {
        foreach ($conditions as $key => $expected) {
            if ($expected === null || $expected === '') {
                continue;
            }
            if ((string) ($context[$key] ?? '') !== (string) $expected) {
                return false;
            }
        }

        return true;
    }

    /**
     * @return array<int, string>
     */
    protected function resolveRecipients(EmailAutomationRule $rule, array $context): array
    {
        $raw = match ($rule->recipient_mode) {
            'custom' => $rule->custom_recipients ?? [],
            default => $context['recipient_email'] ?? $context['client_email'] ?? $context['email'] ?? ($rule->custom_recipients ?? []),
        };

        return $this->emailCenterService->normalizeEmailList($raw);
    }

    protected function scrubContext(array $context): array
    {
        $clean = [];
        foreach ($context as $k => $v) {
            $lower = strtolower((string) $k);
            if (str_contains($lower, 'password') || str_contains($lower, 'token') || str_contains($lower, 'secret')) {
                continue;
            }
            if (is_scalar($v)) {
                $clean[$k] = $v;
            }
        }

        return $clean;
    }
}

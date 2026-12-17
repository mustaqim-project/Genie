<?php

namespace App\Services\Email;

use App\Mail\EnterpriseCenterMail;
use App\Models\AuditLog;
use App\Models\ClientInvoice;
use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailMessage;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class EmailCenterService
{
    public const MAX_ATTACHMENT_BYTES = 20971520; // 20 MB

    public function __construct(
        protected EmailAccountService $accountService,
        protected HtmlSanitizerService $sanitizer,
        protected NativeImapClient $imapClient
    ) {
    }

    /**
     * Send a new email, save a draft, or schedule an outbound email under a strictly isolated account.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile>  $uploadedFiles
     */
    public function compose(User $user, EmailAccount $account, array $payload, array $uploadedFiles = []): EmailMessage
    {
        $this->accountService->authorizeAccount($user, $account);

        $isDraft = !empty($payload['is_draft']);
        if (!$account->is_active && !$isDraft) {
            throw new \RuntimeException("Akun email [{$account->name}] sedang nonaktif.");
        }

        $toList = $this->normalizeEmailList($payload['to'] ?? []);
        $ccList = $this->normalizeEmailList($payload['cc'] ?? []);
        $bccList = $this->normalizeEmailList($payload['bcc'] ?? []);

        if (!$isDraft && empty($toList)) {
            throw new \InvalidArgumentException('Minimal satu alamat email penerima (To) valid harus diisi.');
        }

        $subject = trim((string) ($payload['subject'] ?? '(Tanpa Subjek)'));
        $rawHtml = $this->normalizeBodyHtml(
            (string) ($payload['body_html'] ?? ''),
            trim((string) ($payload['body_text'] ?? ''))
        );
        $plainText = trim((string) ($payload['body_text'] ?? ''));

        $templateId = !empty($payload['template_id']) ? (string) $payload['template_id'] : null;
        if ($templateId && empty($payload['skip_template_render'])) {
            $tpl = DocumentTemplate::find($templateId);
            if ($tpl) {
                $rendered = $tpl->render($payload['variables'] ?? []);
                if ($subject === '' || $subject === '(Tanpa Subjek)') {
                    $subject = (string) ($rendered['subject'] ?: $subject);
                }
                if (trim($rawHtml) === '' && !empty($rendered['body'])) {
                    $rawHtml = nl2br(e($rendered['body']));
                }
            }
        }

        $customHeader = trim((string) ($payload['email_header'] ?? ''));
        if ($customHeader !== '') {
            $headerContent = strip_tags($customHeader) !== $customHeader ? $customHeader : nl2br(e($customHeader));
            $rawHtml = '<div style="border-bottom:2px solid #0284c7;padding:12px 16px;background:#f8fafc;border-radius:8px 8px 0 0;margin-bottom:16px;font-size:13px;color:#0f172a;line-height:1.5;">'
                . $headerContent
                . '</div>'
                . $rawHtml;
        }

        $customFooter = trim((string) ($payload['email_footer'] ?? ''));
        $uploadedSigImgHtml = trim((string) ($payload['signature_image_html'] ?? ''));
        if ($customFooter !== '') {
            $footerContent = strip_tags($customFooter) !== $customFooter ? $customFooter : nl2br(e($customFooter));
            $rawHtml .= '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">'
                . '<div style="font-size:12px;color:#475569;line-height:1.5;">' . $footerContent
                . ($uploadedSigImgHtml !== '' ? $uploadedSigImgHtml : '')
                . '</div>';
        } elseif (!empty($payload['append_signature'])) {
            $sigHtml = $this->buildDefaultSignatureHtml($account);
            if ($uploadedSigImgHtml !== '') {
                $sigHtml = preg_replace('/<div class="email-signature-image"[^>]*>.*?<\/div>/is', '', $sigHtml) . $uploadedSigImgHtml;
            }
            if ($sigHtml !== '') {
                $rawHtml .= '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">' . $sigHtml;
            }
        } elseif ($uploadedSigImgHtml !== '') {
            $rawHtml .= '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">' . $uploadedSigImgHtml;
        }

        $safeHtml = $this->sanitizer->sanitize($rawHtml);
        if ($plainText === '') {
            $plainText = $this->sanitizer->toPlainText($safeHtml);
        }

        $scheduledAt = !empty($payload['scheduled_at']) ? \Carbon\Carbon::parse($payload['scheduled_at']) : null;
        $status = $isDraft ? 'DRAFT' : ($scheduledAt && $scheduledAt->isFuture() ? 'QUEUED' : 'SENT');
        $folder = $isDraft ? 'drafts' : 'sent';
        $messageId = $this->generateMessageId($account->email_address);
        $threadId = !empty($payload['thread_id']) ? (string) $payload['thread_id'] : (string) Str::uuid();

        [$linkType, $linkId, $linkedModule] = $this->resolveContextualLink($payload, $subject, $plainText, $account->code);

        $emailMessage = DB::transaction(function () use (
            $user, $account, $folder, $status, $messageId, $threadId, $payload,
            $toList, $ccList, $bccList, $subject, $safeHtml, $plainText,
            $linkedModule, $linkType, $linkId, $templateId, $scheduledAt, $uploadedFiles
        ) {
            $msg = EmailMessage::create([
                'email_account_id' => $account->id,
                'user_id' => $user->id,
                'direction' => 'OUTBOUND',
                'folder' => $folder,
                'status' => $status,
                'message_id' => $messageId,
                'in_reply_to' => $payload['in_reply_to'] ?? null,
                'references_header' => $payload['references_header'] ?? null,
                'thread_id' => $threadId,
                'from_address' => $account->email_address,
                'from_name' => $account->display_name,
                'reply_to' => $account->reply_to ?: $account->email_address,
                'to_addresses' => $toList,
                'cc_addresses' => $ccList,
                'bcc_addresses' => $bccList,
                'subject' => $subject,
                'body_html' => $safeHtml,
                'body_text' => $plainText,
                'snippet' => Str::limit($plainText, 200),
                'is_read' => true,
                'has_attachments' => count($uploadedFiles) > 0
                    || !empty($payload['stored_attachments'])
                    || !empty($payload['raw_attachments']),
                'linked_module' => $linkedModule,
                'linkable_type' => $linkType,
                'linkable_id' => $linkId,
                'template_id' => $templateId,
                'scheduled_at' => $scheduledAt,
            ]);

            $this->storeUploadedAttachments($msg, $account, $uploadedFiles);
            $this->storeExtraPayloadAttachments($msg, $account, $payload);

            return $msg->fresh('attachments');
        });

        if ($status === 'SENT') {
            $this->dispatchViaAccountSmtp($account, $emailMessage);
            AuditLog::record('EMAIL_SENT', 'EmailMessage', $emailMessage->id, null, [
                'account_code' => $account->code,
                'to' => $toList,
                'subject' => $subject,
            ], $user->id);
        } elseif ($status === 'DRAFT') {
            AuditLog::record('EMAIL_DRAFT_SAVED', 'EmailMessage', $emailMessage->id, null, [
                'account_code' => $account->code,
                'subject' => $subject,
            ], $user->id);
        }

        return $emailMessage->fresh('attachments');
    }

    /**
     * Reply, Reply All, or Forward while keeping Message-ID / In-Reply-To / References threading intact.
     *
     * @param  array<string, mixed>  $payload
     * @param  array<int, UploadedFile>  $uploadedFiles
     */
    public function replyOrForward(User $user, EmailMessage $original, string $mode, array $payload, array $uploadedFiles = []): EmailMessage
    {
        $account = $original->account()->firstOrFail();
        $this->accountService->authorizeAccount($user, $account);

        $mode = strtolower($mode);
        $isReply = in_array($mode, ['reply', 'reply_all'], true);

        $toList = $this->normalizeEmailList($payload['to'] ?? []);
        $ccList = $this->normalizeEmailList($payload['cc'] ?? []);

        if ($isReply && empty($toList)) {
            if ($original->direction === 'INBOUND') {
                $toList = array_values(array_filter([$original->reply_to ?: $original->from_address]));
            } else {
                $toList = $original->to_addresses ?? [];
            }

            if ($mode === 'reply_all') {
                $allParticipants = array_merge(
                    $original->to_addresses ?? [],
                    $original->cc_addresses ?? [],
                    $ccList
                );
                $exclude = array_map('strtolower', array_merge([$account->email_address], $toList));
                $ccList = array_values(array_unique(array_filter(
                    $allParticipants,
                    fn ($addr) => !in_array(strtolower((string) $addr), $exclude, true)
                )));
            }
        }

        $prefix = $isReply ? 'Re: ' : 'Fwd: ';
        $origSubj = (string) ($original->subject ?: 'Email');
        $subject = trim((string) ($payload['subject'] ?? ''));
        if ($subject === '') {
            $alreadyPrefixed = str_starts_with(strtolower($origSubj), strtolower(trim($prefix)));
            $subject = $alreadyPrefixed ? $origSubj : ($prefix . $origSubj);
        }

        $quotedDate = ($original->received_at ?: $original->sent_at ?: $original->created_at)?->format('d/m/Y H:i');
        $quotedHeader = $isReply
            ? "<br><br><blockquote style=\"border-left:2px solid #cbd5e1;padding-left:12px;color:#64748b;\">Pada {$quotedDate}, " . e($original->from_address) . " menulis:<br>" . ($original->body_html ?: nl2br(e((string) $original->body_text))) . "</blockquote>"
            : "<br><br><hr><div><strong>---------- Pesan Diteruskan ----------</strong><br>Dari: " . e($original->from_address) . "<br>Subjek: " . e($origSubj) . "<br><br>" . ($original->body_html ?: nl2br(e((string) $original->body_text))) . "</div>";

        $bodyHtml = $this->normalizeBodyHtml(
            (string) ($payload['body_html'] ?? ''),
            (string) ($payload['body_text'] ?? '')
        );
        if ($payload['append_signature'] ?? true) {
            $customReplySig = trim((string) ($payload['signature_html'] ?? ''));
            $uploadedSigImgHtml = trim((string) ($payload['signature_image_html'] ?? ''));
            $sigHtml = $customReplySig !== ''
                ? (strip_tags($customReplySig) !== $customReplySig ? $customReplySig : '<div style="font-size:12px;color:#475569;line-height:1.5;">' . nl2br(e($customReplySig)) . '</div>')
                : $this->buildDefaultSignatureHtml($account);
            if ($uploadedSigImgHtml !== '') {
                $sigHtml = preg_replace('/<div class="email-signature-image"[^>]*>.*?<\/div>/is', '', $sigHtml) . $uploadedSigImgHtml;
            } elseif ($customReplySig !== '' && !str_contains($sigHtml, '<img') && str_contains((string) $account->signature_html, '<img')) {
                if (preg_match('/<div class="email-signature-image"[^>]*>.*?<\/div>|<img[^>]+>/is', (string) $account->signature_html, $imgMatch)) {
                    $sigHtml .= $imgMatch[0];
                }
            }
            if ($sigHtml !== '') {
                $bodyHtml .= '<hr style="border:none;border-top:1px solid #e2e8f0;margin:16px 0;">' . $sigHtml;
            }
        }
        $bodyHtml .= $quotedHeader;

        $existingRefs = trim((string) ($original->references_header ?? ''));
        $origMsgId = trim((string) ($original->message_id ?? ''));
        $newRefs = $isReply
            ? trim($existingRefs . ' ' . $origMsgId)
            : '';

        $bccList = $this->normalizeEmailList($payload['bcc'] ?? []);

        $composePayload = array_merge($payload, [
            'to' => $toList,
            'cc' => $ccList,
            'bcc' => $bccList,
            'subject' => $subject,
            'body_html' => $bodyHtml,
            'body_text' => '',
            'append_signature' => false, // already appended above quote
            'signature_image_html' => '', // already embedded above quote
            'thread_id' => $isReply ? ($original->thread_id ?: $original->id) : (string) Str::uuid(),
            'in_reply_to' => $isReply ? ($original->message_id ?: null) : null,
            'references_header' => $newRefs !== '' ? $newRefs : null,
            'linked_module' => $payload['linked_module'] ?? $original->linked_module ?? $account->code,
            'linkable_type' => $payload['linkable_type'] ?? $original->linkable_type,
            'linkable_id' => $payload['linkable_id'] ?? $original->linkable_id,
        ]);

        $sent = $this->compose($user, $account, $composePayload, $uploadedFiles);

        if (!$isReply && !empty($payload['forward_attachments']) && $original->attachments()->exists()) {
            foreach ($original->attachments as $att) {
                EmailAttachment::create([
                    'email_message_id' => $sent->id,
                    'filename' => $att->filename,
                    'mime_type' => $att->mime_type,
                    'size_bytes' => $att->size_bytes,
                    'storage_disk' => $att->storage_disk,
                    'storage_path' => $att->storage_path,
                ]);
            }
            $sent->update(['has_attachments' => true]);
        }

        return $sent->fresh('attachments');
    }

    public function updateDraft(User $user, EmailMessage $draft, array $payload, array $uploadedFiles = []): EmailMessage
    {
        $account = $draft->account()->firstOrFail();
        $this->accountService->authorizeAccount($user, $account);

        if ($draft->status !== 'DRAFT' || $draft->folder !== 'drafts') {
            throw new \RuntimeException('Hanya pesan berstatus DRAFT yang dapat disunting.');
        }

        $normalizedHtml = $this->normalizeBodyHtml(
            (string) ($payload['body_html'] ?? $draft->body_html),
            (string) ($payload['body_text'] ?? '')
        );
        $safeHtml = $this->sanitizer->sanitize($normalizedHtml);
        $plainText = trim((string) ($payload['body_text'] ?? '')) ?: $this->sanitizer->toPlainText($safeHtml);

        $draft->update([
            'to_addresses' => array_key_exists('to', $payload) ? $this->normalizeEmailList($payload['to']) : $draft->to_addresses,
            'cc_addresses' => array_key_exists('cc', $payload) ? $this->normalizeEmailList($payload['cc']) : $draft->cc_addresses,
            'bcc_addresses' => array_key_exists('bcc', $payload) ? $this->normalizeEmailList($payload['bcc']) : $draft->bcc_addresses,
            'subject' => $payload['subject'] ?? $draft->subject,
            'body_html' => $safeHtml,
            'body_text' => $plainText,
            'snippet' => Str::limit($plainText, 200),
            'template_id' => $payload['template_id'] ?? $draft->template_id,
        ]);

        if (!empty($uploadedFiles)) {
            $this->storeUploadedAttachments($draft, $account, $uploadedFiles);
            $draft->update(['has_attachments' => true]);
        }

        return $draft->fresh('attachments');
    }

    protected function normalizeBodyHtml(string $rawHtml, string $plainText = ''): string
    {
        if (trim($rawHtml) !== '') {
            return strip_tags($rawHtml) === $rawHtml ? nl2br(e($rawHtml)) : $rawHtml;
        }
        if (trim($plainText) !== '') {
            return nl2br(e($plainText));
        }

        return '';
    }

    public function buildDefaultSignatureHtml(EmailAccount $account): string
    {
        $configured = trim((string) ($account->signature_html ?? ''));
        if ($configured !== '') {
            return strip_tags($configured) !== $configured
                ? $this->sanitizer->sanitize($configured)
                : '<div style="font-size:12px;color:#475569;line-height:1.5;">' . nl2br(e($configured)) . '</div>';
        }

        $company = (string) (\App\Support\CompanyProfile::get()['name'] ?? 'PT AGUNG TRANS SOLUSINDO');
        $display = trim((string) ($account->display_name ?: $account->name ?: 'Customer Service'));
        $email = trim((string) ($account->email_address ?? ''));

        return '<div class="email-signature" style="font-size:12px;color:#475569;line-height:1.55;">'
            . 'Hormat kami,<br>'
            . '<strong style="color:#0f172a;">' . e($display) . '</strong><br>'
            . e($company)
            . ($email !== '' ? '<br>Email: ' . e($email) : '')
            . '</div>';
    }

    public function sendDraft(User $user, EmailMessage $draft): EmailMessage
    {
        $account = $draft->account()->firstOrFail();
        $this->accountService->authorizeAccount($user, $account);

        if ($draft->status !== 'DRAFT') {
            throw new \RuntimeException('Pesan ini bukan draft yang siap dikirim.');
        }
        if (empty($draft->to_addresses)) {
            throw new \InvalidArgumentException('Alamat penerima (To) harus diisi sebelum mengirim draft.');
        }

        $draft->update([
            'folder' => 'sent',
            'status' => 'SENT',
            'message_id' => $draft->message_id ?: $this->generateMessageId($account->email_address),
        ]);

        $this->dispatchViaAccountSmtp($account, $draft->fresh('attachments'));

        return $draft->fresh('attachments');
    }

    public function dispatchScheduledMessage(EmailMessage $msg): EmailMessage
    {
        $account = $msg->account()->firstOrFail();
        if ($msg->status !== 'QUEUED') {
            return $msg;
        }

        $msg->update([
            'folder' => 'sent',
            'status' => 'SENT',
            'sent_at' => now(),
            'message_id' => $msg->message_id ?: $this->generateMessageId($account->email_address),
        ]);

        $this->dispatchViaAccountSmtp($account, $msg->fresh('attachments'));

        return $msg->fresh('attachments');
    }

    public function cancelScheduled(User $user, EmailMessage $msg): EmailMessage
    {
        $account = $msg->account()->firstOrFail();
        $this->accountService->authorizeAccount($user, $account);

        if ($msg->status !== 'QUEUED') {
            throw new \RuntimeException('Hanya pengiriman berstatus QUEUED yang dapat dibatalkan.');
        }

        $msg->update([
            'status' => 'DRAFT',
            'folder' => 'drafts',
            'scheduled_at' => null,
        ]);

        return $msg->fresh();
    }

    /**
     * Sync inbound messages from the account's isolated IMAP mailbox with UID & Message-ID deduplication.
     */
    public function syncImapInbox(EmailAccount $account, int $limit = 25, ?NativeImapClient $clientOverride = null): array
    {
        if (!$account->is_active && !$clientOverride) {
            return ['success' => false, 'synced' => 0, 'message' => "Akun email [{$account->name}] sedang nonaktif."];
        }
        if (!$account->is_imap_enabled && !$clientOverride) {
            return ['success' => false, 'synced' => 0, 'message' => "IMAP untuk akun [{$account->name}] belum diaktifkan."];
        }

        $client = $clientOverride ?? $this->imapClient;
        $folder = $account->imap_inbox_folder ?: 'INBOX';

        $maxUid = EmailMessage::where('email_account_id', $account->id)
            ->where('direction', 'INBOUND')
            ->whereNotNull('imap_uid')
            ->get()
            ->map(fn ($m) => ctype_digit((string) $m->imap_uid) ? (int) $m->imap_uid : 0)
            ->max();

        try {
            $cfg = [
                'imap_host' => $account->imap_host,
                'imap_port' => (int) ($account->imap_port ?: 993),
                'imap_encryption' => $account->imap_encryption ?: 'ssl',
                'imap_username' => $account->imap_username,
                'imap_password' => $account->imap_password,
                'imap_timeout' => (int) ($account->imap_timeout ?: 15),
            ];

            $rawMessages = $client->fetchRecentMessages($cfg, $folder, $limit, $maxUid ? (int) $maxUid : null);
            $inserted = 0;

            foreach ($rawMessages as $raw) {
                $uid = !empty($raw['imap_uid']) ? (string) $raw['imap_uid'] : null;
                $msgId = !empty($raw['message_id']) ? (string) $raw['message_id'] : null;

                $exists = EmailMessage::withTrashed()
                    ->where('email_account_id', $account->id)
                    ->where(function ($q) use ($uid, $msgId): void {
                        if ($uid !== null) {
                            $q->where('imap_uid', $uid);
                        }
                        if ($msgId !== null) {
                            $uid !== null ? $q->orWhere('message_id', $msgId) : $q->where('message_id', $msgId);
                        }
                    })
                    ->exists();

                if ($exists) {
                    continue;
                }

                $safeHtml = !empty($raw['body_html'])
                    ? $this->sanitizer->sanitize((string) $raw['body_html'])
                    : nl2br(e((string) ($raw['body_text'] ?? '')));
                $plainText = trim((string) ($raw['body_text'] ?? '')) ?: $this->sanitizer->toPlainText($safeHtml);

                $threadId = $this->resolveInboundThreadId($account, $raw['in_reply_to'] ?? null, $raw['references_header'] ?? null);
                [$linkType, $linkId, $linkedModule] = $this->resolveContextualLink([], (string) ($raw['subject'] ?? ''), $plainText, $account->code);

                $atts = $raw['attachments'] ?? [];
                $stored = DB::transaction(function () use ($account, $uid, $folder, $msgId, $raw, $threadId, $safeHtml, $plainText, $linkType, $linkId, $linkedModule, $atts) {
                    $em = EmailMessage::create([
                        'email_account_id' => $account->id,
                        'direction' => 'INBOUND',
                        'folder' => 'inbox',
                        'status' => 'RECEIVED',
                        'imap_uid' => $uid,
                        'imap_folder' => $folder,
                        'message_id' => $msgId,
                        'in_reply_to' => $raw['in_reply_to'] ?? null,
                        'references_header' => $raw['references_header'] ?? null,
                        'thread_id' => $threadId,
                        'from_address' => $raw['from_address'] ?? 'unknown@external.local',
                        'from_name' => $raw['from_name'] ?? null,
                        'reply_to' => $raw['reply_to'] ?? null,
                        'to_addresses' => $raw['to_addresses'] ?? [$account->email_address],
                        'cc_addresses' => $raw['cc_addresses'] ?? [],
                        'subject' => $raw['subject'] ?? '(Tanpa Subjek)',
                        'body_html' => $safeHtml,
                        'body_text' => $plainText,
                        'snippet' => Str::limit($plainText, 200),
                        'is_read' => false,
                        'has_attachments' => count($atts) > 0,
                        'linked_module' => $linkedModule,
                        'linkable_type' => $linkType,
                        'linkable_id' => $linkId,
                        'received_at' => $raw['received_at'] ?? now(),
                        'headers_json' => $raw['headers_json'] ?? null,
                    ]);

                    foreach ($atts as $att) {
                        $content = (string) ($att['content'] ?? '');
                        $safeName = Str::limit(preg_replace('/[^A-Za-z0-9._-]/', '_', basename((string) ($att['filename'] ?? 'attachment.bin'))) ?: 'attachment.bin', 140, '');
                        $path = 'email-attachments/' . $account->code . '/' . now()->format('Ym') . '/' . Str::uuid() . '_' . $safeName;
                        Storage::disk('private')->put($path, $content);

                        EmailAttachment::create([
                            'email_message_id' => $em->id,
                            'filename' => $safeName,
                            'mime_type' => $att['mime_type'] ?? 'application/octet-stream',
                            'size_bytes' => strlen($content),
                            'storage_disk' => 'private',
                            'storage_path' => $path,
                            'content_id' => $att['content_id'] ?? null,
                            'is_inline' => (bool) ($att['is_inline'] ?? false),
                        ]);
                    }

                    return $em;
                });

                if ($stored) {
                    $inserted++;
                }
            }

            $account->update([
                'connection_status' => 'HEALTHY',
                'last_error' => null,
                'last_synced_at' => now(),
                'last_received_at' => $inserted > 0 ? now() : $account->last_received_at,
            ]);

            return [
                'success' => true,
                'synced' => $inserted,
                'message' => "Sinkronisasi IMAP akun [{$account->name}] selesai: {$inserted} email masuk baru.",
            ];
        } catch (\Throwable $e) {
            Log::warning("IMAP sync failed for {$account->code}: " . $e->getMessage());
            $account->update([
                'connection_status' => 'ERROR',
                'last_error' => $e->getMessage(),
            ]);

            return [
                'success' => false,
                'synced' => 0,
                'message' => 'Gagal sinkronisasi IMAP: ' . $e->getMessage(),
            ];
        }
    }

    /**
     * Mirror a domain email sent outside the Composer UI (e.g. DivisionMailService / DO workflow) into Email Center history.
     */
    public function mirrorOutboundHistory(
        string $accountCode,
        string|array $to,
        string $subject,
        string $bodyTextOrHtml,
        ?string $linkedModule = null,
        ?string $linkableType = null,
        ?string $linkableId = null,
        ?string $attachmentName = null,
        ?string $attachmentContent = null
    ): ?EmailMessage {
        try {
            $account = $this->accountService->findByCodeOrFail($accountCode);
            $safeHtml = $this->sanitizer->sanitize($bodyTextOrHtml);
            $plainText = $this->sanitizer->toPlainText($safeHtml);

            $msg = EmailMessage::create([
                'email_account_id' => $account->id,
                'user_id' => auth()->id(),
                'direction' => 'OUTBOUND',
                'folder' => 'sent',
                'status' => 'SENT',
                'message_id' => $this->generateMessageId($account->email_address),
                'thread_id' => (string) Str::uuid(),
                'from_address' => $account->email_address,
                'from_name' => $account->display_name,
                'reply_to' => $account->reply_to ?: $account->email_address,
                'to_addresses' => $this->normalizeEmailList($to),
                'subject' => $subject,
                'body_html' => $safeHtml,
                'body_text' => $plainText,
                'snippet' => Str::limit($plainText, 200),
                'is_read' => true,
                'has_attachments' => !empty($attachmentName) && $attachmentContent !== null,
                'linked_module' => $linkedModule ?: $accountCode,
                'linkable_type' => $linkableType,
                'linkable_id' => $linkableId,
                'sent_at' => now(),
            ]);

            if (!empty($attachmentName) && $attachmentContent !== null) {
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($attachmentName)) ?: 'document.pdf';
                $path = 'email-attachments/' . $account->code . '/' . now()->format('Ym') . '/' . Str::uuid() . '_' . $safeName;
                Storage::disk('private')->put($path, $attachmentContent);
                EmailAttachment::create([
                    'email_message_id' => $msg->id,
                    'filename' => $safeName,
                    'mime_type' => 'application/pdf',
                    'size_bytes' => strlen($attachmentContent),
                    'storage_disk' => 'private',
                    'storage_path' => $path,
                ]);
            }

            $account->update(['last_sent_at' => now()]);

            return $msg;
        } catch (\Throwable $e) {
            Log::warning("Failed to mirror outbound email for {$accountCode}: " . $e->getMessage());

            return null;
        }
    }

    protected function dispatchViaAccountSmtp(EmailAccount $account, EmailMessage $message): void
    {
        $specs = $message->attachments->map(fn (EmailAttachment $att) => [
            'filename' => $att->filename,
            'mime_type' => $att->mime_type,
            'storage_disk' => $att->storage_disk,
            'storage_path' => $att->storage_path,
        ])->all();

        $mailable = new EnterpriseCenterMail(
            emailSubject: (string) $message->subject,
            htmlBody: (string) $message->body_html,
            textBody: (string) $message->body_text,
            fromAddress: $message->from_address,
            fromName: (string) ($message->from_name ?: $account->display_name),
            replyToAddress: $message->reply_to ?: $account->email_address,
            ccAddresses: $message->cc_addresses ?? [],
            bccAddresses: $message->bcc_addresses ?? [],
            customMessageId: $message->message_id,
            inReplyTo: $message->in_reply_to,
            referencesHeader: $message->references_header,
            attachmentSpecs: $specs
        );

        try {
            $mailer = $this->accountService->buildSmtpMailer($account);
            $mailer->to($message->to_addresses ?? [])->send($mailable);

            $message->update([
                'status' => 'SENT',
                'sent_at' => now(),
                'error_message' => null,
            ]);
            $account->update([
                'last_sent_at' => now(),
                'connection_status' => 'HEALTHY',
                'last_error' => null,
            ]);
        } catch (\Throwable $e) {
            $message->update([
                'status' => 'FAILED',
                'error_message' => $e->getMessage(),
            ]);
            $account->update([
                'connection_status' => 'ERROR',
                'last_error' => $e->getMessage(),
            ]);
            throw $e;
        }
    }

    /**
     * @param  array<int, UploadedFile>  $files
     */
    protected function storeUploadedAttachments(EmailMessage $message, EmailAccount $account, array $files): void
    {
        foreach ($files as $file) {
            if (!$file instanceof UploadedFile || !$file->isValid()) {
                continue;
            }
            $size = (int) ($file->getSize() ?: 0);
            if ($size > self::MAX_ATTACHMENT_BYTES) {
                throw new \InvalidArgumentException("Ukuran lampiran '{$file->getClientOriginalName()}' melebihi batas 20 MB.");
            }
            $safeName = Str::limit(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($file->getClientOriginalName())) ?: 'attachment.bin', 140, '');
            $dir = 'email-attachments/' . $account->code . '/' . now()->format('Ym');
            $storedPath = $file->storeAs($dir, Str::uuid() . '_' . $safeName, 'private');

            EmailAttachment::create([
                'email_message_id' => $message->id,
                'filename' => $safeName,
                'mime_type' => $file->getMimeType() ?: 'application/octet-stream',
                'size_bytes' => $size,
                'storage_disk' => 'private',
                'storage_path' => $storedPath,
            ]);
        }
    }

    /**
     * Lampirkan berkas tersimpan di Storage (stored_attachments) dan konten biner (raw_attachments).
     */
    protected function storeExtraPayloadAttachments(EmailMessage $message, EmailAccount $account, array $payload): void
    {
        $dir = 'email-attachments/' . $account->code . '/' . now()->format('Ym');

        foreach ((array) ($payload['stored_attachments'] ?? []) as $item) {
            if (!is_array($item) || empty($item['path'])) {
                continue;
            }
            $disk = (string) ($item['disk'] ?? 'private');
            $srcPath = ltrim((string) $item['path'], '/\\');
            if (str_contains($srcPath, '..') || !Storage::disk($disk)->exists($srcPath)) {
                continue;
            }
            $content = Storage::disk($disk)->get($srcPath);
            $size = strlen($content);
            if ($size === 0 || $size > self::MAX_ATTACHMENT_BYTES) {
                continue;
            }
            $rawName = (string) ($item['filename'] ?? basename($srcPath));
            $safeName = Str::limit(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawName)) ?: 'attachment.bin', 140, '');
            $destPath = $dir . '/' . Str::uuid() . '_' . $safeName;
            Storage::disk('private')->put($destPath, $content);

            $mime = (string) ($item['mime_type'] ?? '');
            if ($mime === '') {
                $mime = Storage::disk($disk)->mimeType($srcPath) ?: 'application/octet-stream';
            }

            EmailAttachment::create([
                'email_message_id' => $message->id,
                'filename' => $safeName,
                'mime_type' => $mime,
                'size_bytes' => $size,
                'storage_disk' => 'private',
                'storage_path' => $destPath,
            ]);
        }

        foreach ((array) ($payload['raw_attachments'] ?? []) as $item) {
            if (!is_array($item) || !isset($item['content']) || $item['content'] === '') {
                continue;
            }
            $content = (string) $item['content'];
            $size = strlen($content);
            if ($size > self::MAX_ATTACHMENT_BYTES) {
                continue;
            }
            $rawName = (string) ($item['filename'] ?? 'document.pdf');
            $safeName = Str::limit(preg_replace('/[^A-Za-z0-9._-]/', '_', basename($rawName)) ?: 'document.pdf', 140, '');
            $destPath = $dir . '/' . Str::uuid() . '_' . $safeName;
            Storage::disk('private')->put($destPath, $content);

            EmailAttachment::create([
                'email_message_id' => $message->id,
                'filename' => $safeName,
                'mime_type' => (string) ($item['mime_type'] ?? 'application/pdf'),
                'size_bytes' => $size,
                'storage_disk' => 'private',
                'storage_path' => $destPath,
            ]);
        }
    }

    public function renderMessageHtmlForViewer(EmailMessage $message): string
    {
        $raw = (string) ($message->body_html ?? '');
        if (trim($raw) === '') {
            return '';
        }

        $attachments = $message->relationLoaded('attachments')
            ? $message->attachments
            : $message->attachments()->get();

        if ($attachments->isNotEmpty()) {
            $cidMap = [];
            foreach ($attachments as $att) {
                $cid = strtolower(trim((string) ($att->content_id ?? ''), "<> \t\r\n"));
                if ($cid !== '') {
                    $cidMap[$cid] = route('email-center.attachments.inline', $att->id);
                }
            }

            if ($cidMap !== []) {
                $raw = preg_replace_callback(
                    '/src\s*=\s*(["\'])\s*cid:([^"\'\s>]+)\s*\1/i',
                    static function (array $matches) use ($cidMap): string {
                        $cidKey = strtolower(trim($matches[2], "<> \t\r\n"));
                        if (!isset($cidMap[$cidKey])) {
                            return $matches[0];
                        }
                        return 'src="' . e($cidMap[$cidKey]) . '"';
                    },
                    $raw
                ) ?? $raw;
            }
        }

        return $this->sanitizer->sanitize($raw);
    }

    /**
     * @return array<int, string>
     */
    public function normalizeEmailList(mixed $input): array
    {
        if (is_string($input)) {
            $parts = preg_split('/[,;\s]+/', trim($input)) ?: [];
        } elseif (is_array($input)) {
            $parts = $input;
        } else {
            return [];
        }

        $clean = [];
        foreach ($parts as $raw) {
            $email = strtolower(trim((string) $raw));
            if ($email !== '' && filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $clean[] = $email;
            }
        }

        return array_values(array_unique($clean));
    }

    protected function generateMessageId(string $emailAddress): string
    {
        $domain = str_contains($emailAddress, '@') ? explode('@', $emailAddress, 2)[1] : 'agungtranssolusindo.com';

        return '<' . Str::uuid() . '@' . $domain . '>';
    }

    protected function resolveInboundThreadId(EmailAccount $account, ?string $inReplyTo, ?string $references): string
    {
        $candidates = [];
        if (!empty($inReplyTo)) {
            $candidates[] = '<' . trim($inReplyTo, '<> ') . '>';
        }
        if (!empty($references)) {
            foreach (preg_split('/\s+/', trim($references)) ?: [] as $tok) {
                $t = trim($tok, '<> ');
                if ($t !== '') {
                    $candidates[] = "<{$t}>";
                }
            }
        }

        if (!empty($candidates)) {
            $parent = EmailMessage::where('email_account_id', $account->id)
                ->whereIn('message_id', $candidates)
                ->first();
            if ($parent) {
                return $parent->thread_id ?: $parent->id;
            }
        }

        return (string) Str::uuid();
    }

    /**
     * @return array{0: ?string, 1: ?string, 2: ?string}
     */
    protected function resolveContextualLink(array $payload, string $subject, string $bodyText, ?string $fallbackModule = null): array
    {
        if (!empty($payload['linkable_type']) && !empty($payload['linkable_id'])) {
            return [(string) $payload['linkable_type'], (string) $payload['linkable_id'], $payload['linked_module'] ?? $fallbackModule];
        }

        if (!empty($payload['shipment_id'])) {
            return [Shipment::class, (string) $payload['shipment_id'], $payload['linked_module'] ?? ($fallbackModule ?: 'document')];
        }

        $haystack = $subject . ' ' . $bodyText;
        if (preg_match('/\b(INV[-A-Z0-9]+)\b/i', $haystack, $m)) {
            $inv = ClientInvoice::where('invoice_no', $m[1])->first();
            if ($inv) {
                return [ClientInvoice::class, (string) $inv->id, $payload['linked_module'] ?? 'finance'];
            }
        }
        if (preg_match('/\b(SHP[-A-Z0-9]+)\b/i', $haystack, $m)) {
            $shp = Shipment::where('project_no', $m[1])->first();
            if ($shp) {
                return [Shipment::class, (string) $shp->id, $payload['linked_module'] ?? ($fallbackModule ?: 'document')];
            }
        }
        if (preg_match('/\b(QUO[-A-Z0-9]+)\b/i', $haystack, $m)) {
            $quo = Quotation::where('quotation_no', $m[1])->first();
            if ($quo) {
                return [Quotation::class, (string) $quo->id, $payload['linked_module'] ?? 'marketing'];
            }
        }

        return [null, null, $payload['linked_module'] ?? $fallbackModule];
    }
}

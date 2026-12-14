<?php

namespace App\Http\Controllers;

use App\Models\DocumentTemplate;
use App\Models\EmailAccount;
use App\Models\EmailAttachment;
use App\Models\EmailAutomationLog;
use App\Models\EmailAutomationRule;
use App\Models\EmailMessage;
use App\Services\Email\EmailAccountService;
use App\Services\Email\EmailAutomationService;
use App\Services\Email\EmailCenterService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;

class EmailCenterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware(
                'permission:email.view|email.send|finance.view|document.view|traffic.view|hrm.view|do.view|crm.view|setting.manage',
                only: ['index', 'downloadAttachment', 'inlineAttachment', 'poll', 'threadHistory']
            ),
            new Middleware(
                'permission:email.send|finance.view|document.view|traffic.view|hrm.view|do.view|crm.view|setting.manage',
                only: ['send', 'updateDraft', 'sendDraft', 'deleteDraft', 'reply', 'messageAction', 'bulkAction', 'syncAccount', 'markAllRead']
            ),
            new Middleware(
                'permission:email.manage|setting.manage',
                only: [
                    'accounts', 'storeAccount', 'updateAccount', 'toggleAccount', 'destroyAccount', 'testAccountSmtp', 'testAccountImap',
                    'automations', 'storeAutomation', 'updateAutomation', 'destroyAutomation', 'toggleAutomation',
                    'toggleAutomationApproval', 'approveAutomationLog', 'rejectAutomationLog',
                ]
            ),
        ];
    }

    public function __construct(
        protected EmailAccountService $accountService,
        protected EmailCenterService $centerService,
        protected EmailAutomationService $automationService
    ) {
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $accounts = $this->accountService->accessibleAccounts($user);
        if ($accounts->isEmpty()) {
            abort(403, 'Anda tidak memiliki izin mengakses akun email divisi mana pun.');
        }

        $requestedCode = strtolower(trim((string) $request->query('account', '')));
        if ($requestedCode !== '') {
            $explicitAccount = $this->accountService->findByCodeOrFail($requestedCode);
            $this->accountService->authorizeAccount($user, $explicitAccount);
            $activeAccount = $explicitAccount;
        } else {
            $activeAccount = $accounts->firstWhere('is_active', true) ?? $accounts->first();
        }

        $folder = strtolower((string) $request->query('folder', 'inbox'));
        $allowedFolders = ['inbox', 'sent', 'drafts', 'archive', 'trash', 'spam', 'unread', 'starred', 'flagged'];
        if (!in_array($folder, $allowedFolders, true)) {
            $folder = 'inbox';
        }

        $search = trim((string) $request->query('search', ''));
        $filter = strtolower(trim((string) $request->query('filter', '')));
        if (!in_array($filter, ['unread', 'attachments', 'starred'], true)) {
            $filter = '';
        }

        $msgQuery = EmailMessage::with('attachments')
            ->where('email_account_id', $activeAccount->id);

        if ($folder === 'unread') {
            $msgQuery->where('folder', 'inbox')->where('is_read', false);
        } elseif ($folder === 'starred') {
            $msgQuery->where('is_starred', true)->where('folder', '!=', 'trash');
        } elseif ($folder === 'flagged') {
            $msgQuery->where('is_flagged', true)->where('folder', '!=', 'trash');
        } else {
            $msgQuery->where('folder', $folder);
        }

        if ($filter === 'unread') {
            $msgQuery->where('is_read', false);
        } elseif ($filter === 'attachments') {
            $msgQuery->where('has_attachments', true);
        } elseif ($filter === 'starred') {
            $msgQuery->where('is_starred', true);
        }

        if ($search !== '') {
            $msgQuery->where(function ($q) use ($search): void {
                $q->where('subject', 'like', "%{$search}%")
                    ->orWhere('from_address', 'like', "%{$search}%")
                    ->orWhere('from_name', 'like', "%{$search}%")
                    ->orWhere('body_text', 'like', "%{$search}%")
                    ->orWhere('snippet', 'like', "%{$search}%")
                    ->orWhere('to_addresses', 'like', "%{$search}%");
            });
        }

        $messages = $msgQuery->latest()->paginate(20)->withQueryString();

        $selectedId = $request->query('message');
        $selectedMessage = null;
        if ($selectedId) {
            $selectedMessage = EmailMessage::with(['attachments', 'account'])
                ->where('email_account_id', $activeAccount->id)
                ->find($selectedId);
        } elseif ($messages->isNotEmpty()) {
            $selectedMessage = $messages->first();
        }

        if ($selectedMessage && !$selectedMessage->is_read) {
            $selectedMessage->update(['is_read' => true]);
        }

        $threadMessages = collect();
        if ($selectedMessage && $selectedMessage->thread_id) {
            $threadMessages = EmailMessage::with('attachments')
                ->where('email_account_id', $activeAccount->id)
                ->where('thread_id', $selectedMessage->thread_id)
                ->orderBy('created_at')
                ->get();
        }

        $folderCounts = $this->buildFolderCounts($activeAccount->id);
        $accountUnreadCounts = EmailMessage::selectRaw('email_account_id, COUNT(*) as unread_count')
            ->whereIn('email_account_id', $accounts->pluck('id'))
            ->where('folder', 'inbox')
            ->where('is_read', false)
            ->groupBy('email_account_id')
            ->pluck('unread_count', 'email_account_id')
            ->map(fn ($c) => (int) $c)
            ->all();

        $templates = DocumentTemplate::whereIn('category', ['EMAIL', 'REPLY', 'NOTIFICATION', 'APPROVAL'])
            ->where('is_active', true)
            ->orderByDesc('is_default')
            ->orderBy('division')
            ->orderBy('name')
            ->get();

        $pendingApprovalCount = EmailAutomationLog::where('status', 'PENDING_APPROVAL')
            ->whereIn('rule_id', EmailAutomationRule::whereIn('email_account_id', $accounts->pluck('id'))->pluck('id'))
            ->count();

        $prefillCompose = [
            'open' => $request->boolean('compose'),
            'to' => (string) $request->query('to', ''),
            'cc' => (string) $request->query('cc', ''),
            'subject' => (string) $request->query('subject', ''),
            'body' => (string) $request->query('body', ''),
            'linked_module' => (string) $request->query('linked_module', $activeAccount->code),
            'linkable_type' => (string) $request->query('linkable_type', ''),
            'linkable_id' => (string) $request->query('linkable_id', ''),
            'template_id' => (string) $request->query('template_id', ''),
        ];

        return view('email_center.index', compact(
            'accounts',
            'activeAccount',
            'folder',
            'filter',
            'search',
            'messages',
            'selectedMessage',
            'threadMessages',
            'folderCounts',
            'accountUnreadCounts',
            'templates',
            'prefillCompose',
            'pendingApprovalCount'
        ));
    }

    public function send(Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|uuid|exists:email_accounts,id',
            'to' => 'nullable|string',
            'cc' => 'nullable|string',
            'bcc' => 'nullable|string',
            'subject' => 'nullable|string|max:500',
            'email_header' => 'nullable|string|max:5000',
            'body_html' => 'nullable|string',
            'body_text' => 'nullable|string',
            'email_footer' => 'nullable|string|max:500000',
            'signature_image' => 'nullable|image|mimes:png,jpg,jpeg,webp,gif|max:2048',
            'template_id' => 'nullable|uuid|exists:document_templates,id',
            'append_signature' => 'nullable|boolean',
            'is_draft' => 'nullable|boolean',
            'scheduled_at' => 'nullable|date',
            'linked_module' => 'nullable|string|max:50',
            'linkable_type' => 'nullable|string|max:190',
            'linkable_id' => 'nullable|string|max:64',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,gif,doc,docx,xls,xlsx,csv,txt,zip,rar,ppt,pptx|max:20480',
        ]);

        $account = EmailAccount::findOrFail($validated['account_id']);
        $this->accountService->authorizeAccount($request->user(), $account);

        $signatureImageHtml = $request->hasFile('signature_image')
            ? $this->buildSignatureImageHtmlFromUpload($request->file('signature_image'))
            : '';

        try {
            $msg = $this->centerService->compose($request->user(), $account, [
                'to' => $validated['to'] ?? '',
                'cc' => $validated['cc'] ?? '',
                'bcc' => $validated['bcc'] ?? '',
                'subject' => $validated['subject'] ?? '',
                'email_header' => $validated['email_header'] ?? '',
                'body_html' => $validated['body_html'] ?? '',
                'body_text' => $validated['body_text'] ?? '',
                'email_footer' => $validated['email_footer'] ?? '',
                'signature_image_html' => $signatureImageHtml,
                'template_id' => $validated['template_id'] ?? null,
                'append_signature' => $request->boolean('append_signature', true),
                'is_draft' => $request->boolean('is_draft', false),
                'scheduled_at' => $validated['scheduled_at'] ?? null,
                'linked_module' => $validated['linked_module'] ?? $account->code,
                'linkable_type' => $validated['linkable_type'] ?? null,
                'linkable_id' => $validated['linkable_id'] ?? null,
                'skip_template_render' => !empty($validated['body_html']) || !empty($validated['body_text']),
            ], $request->file('attachments', []));

            $statusLabel = match ($msg->status) {
                'DRAFT' => 'Draft email berhasil disimpan.',
                'QUEUED' => 'Email dijadwalkan untuk pengiriman.',
                default => "Email berhasil dikirim melalui akun [{$account->email_address}].",
            };

            if ($request->wantsJson()) {
                return response()->json(['success' => true, 'message' => $statusLabel, 'email' => $msg]);
            }

            return redirect()->route('email-center.index', [
                'account' => $account->code,
                'folder' => $msg->folder,
                'message' => $msg->id,
            ])->with('success', $statusLabel);
        } catch (\Throwable $e) {
            if ($request->wantsJson()) {
                return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
            }

            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function updateDraft(Request $request, string $id)
    {
        $draft = EmailMessage::findOrFail($id);
        $this->accountService->authorizeAccount($request->user(), $draft->account()->firstOrFail());

        $validated = $request->validate([
            'to' => 'nullable|string',
            'cc' => 'nullable|string',
            'bcc' => 'nullable|string',
            'subject' => 'nullable|string|max:500',
            'body_html' => 'nullable|string',
            'body_text' => 'nullable|string',
            'template_id' => 'nullable|uuid|exists:document_templates,id',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,gif,doc,docx,xls,xlsx,csv,txt,zip,rar,ppt,pptx|max:20480',
        ]);

        $updated = $this->centerService->updateDraft($request->user(), $draft, $validated, $request->file('attachments', []));

        if ($request->boolean('send_now')) {
            $updated = $this->centerService->sendDraft($request->user(), $updated);

            return redirect()->route('email-center.index', [
                'account' => $updated->account->code,
                'folder' => 'sent',
                'message' => $updated->id,
            ])->with('success', 'Draft berhasil dikirim.');
        }

        return back()->with('success', 'Draft email diperbarui.');
    }

    public function sendDraft(Request $request, string $id)
    {
        $draft = EmailMessage::findOrFail($id);
        $sent = $this->centerService->sendDraft($request->user(), $draft);

        return redirect()->route('email-center.index', [
            'account' => $sent->account->code,
            'folder' => 'sent',
            'message' => $sent->id,
        ])->with('success', 'Draft berhasil dikirim.');
    }

    public function deleteDraft(Request $request, string $id)
    {
        $draft = EmailMessage::findOrFail($id);
        $account = $draft->account()->firstOrFail();
        $this->accountService->authorizeAccount($request->user(), $account);

        $draft->delete();

        return redirect()->route('email-center.index', ['account' => $account->code, 'folder' => 'drafts'])
            ->with('success', 'Draft email berhasil dihapus.');
    }

    public function reply(Request $request, string $id)
    {
        $original = EmailMessage::with(['account', 'attachments'])->findOrFail($id);
        $this->accountService->authorizeAccount($request->user(), $original->account);

        $validated = $request->validate([
            'mode' => 'required|string|in:reply,reply_all,forward',
            'to' => 'nullable|string',
            'cc' => 'nullable|string',
            'bcc' => 'nullable|string',
            'subject' => 'nullable|string|max:500',
            'body_html' => 'required|string',
            'forward_attachments' => 'nullable|boolean',
            'append_signature' => 'nullable|boolean',
            'signature_html' => 'nullable|string|max:500000',
            'signature_image' => 'nullable|image|mimes:png,jpg,jpeg,webp,gif|max:2048',
            'attachments.*' => 'nullable|file|mimes:pdf,jpg,jpeg,png,webp,gif,doc,docx,xls,xlsx,csv,txt,zip,rar,ppt,pptx|max:20480',
        ]);

        $signatureImageHtml = $request->hasFile('signature_image')
            ? $this->buildSignatureImageHtmlFromUpload($request->file('signature_image'))
            : '';

        try {
            $sent = $this->centerService->replyOrForward($request->user(), $original, $validated['mode'], [
                'to' => $validated['to'] ?? '',
                'cc' => $validated['cc'] ?? '',
                'bcc' => $validated['bcc'] ?? '',
                'subject' => $validated['subject'] ?? '',
                'body_html' => $validated['body_html'],
                'forward_attachments' => $request->boolean('forward_attachments', false),
                'append_signature' => $request->boolean('append_signature', true),
                'signature_html' => $validated['signature_html'] ?? '',
                'signature_image_html' => $signatureImageHtml,
            ], $request->file('attachments', []));

            return redirect()->route('email-center.index', [
                'account' => $original->account->code,
                'folder' => 'sent',
                'message' => $sent->id,
            ])->with('success', 'Balasan / teruskan email berhasil dikirim dalam thread yang sama.');
        } catch (\Throwable $e) {
            return back()->withInput()->with('error', $e->getMessage());
        }
    }

    public function messageAction(Request $request, string $id)
    {
        $msg = EmailMessage::findOrFail($id);
        $account = $msg->account()->firstOrFail();
        $this->accountService->authorizeAccount($request->user(), $account);

        $validated = $request->validate([
            'action' => 'required|string|in:toggle_read,toggle_star,toggle_flag,archive,trash,restore,cancel_scheduled',
        ]);

        switch ($validated['action']) {
            case 'toggle_read':
                $msg->update(['is_read' => !$msg->is_read]);
                break;
            case 'toggle_star':
                $msg->update(['is_starred' => !$msg->is_starred]);
                break;
            case 'toggle_flag':
                $msg->update(['is_flagged' => !$msg->is_flagged]);
                break;
            case 'archive':
                $msg->update(['folder' => 'archive']);
                break;
            case 'trash':
                $msg->update(['folder' => 'trash']);
                break;
            case 'restore':
                $msg->update(['folder' => $msg->direction === 'INBOUND' ? 'inbox' : 'sent']);
                break;
            case 'cancel_scheduled':
                $this->centerService->cancelScheduled($request->user(), $msg);
                break;
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'email' => $msg->fresh()]);
        }

        return back()->with('success', 'Status email berhasil diperbarui.');
    }

    public function bulkAction(Request $request)
    {
        $validated = $request->validate([
            'message_ids' => 'required|array|min:1',
            'message_ids.*' => 'uuid',
            'action' => 'required|string|in:mark_read,mark_unread,star,unstar,archive,trash,restore,delete_permanent',
        ]);

        $messages = EmailMessage::with('account')
            ->whereIn('id', $validated['message_ids'])
            ->get();

        foreach ($messages as $msg) {
            $this->accountService->authorizeAccount($request->user(), $msg->account);
        }

        $action = $validated['action'];
        $affected = 0;
        foreach ($messages as $msg) {
            switch ($action) {
                case 'mark_read':
                    $msg->update(['is_read' => true]);
                    break;
                case 'mark_unread':
                    $msg->update(['is_read' => false]);
                    break;
                case 'star':
                    $msg->update(['is_starred' => true]);
                    break;
                case 'unstar':
                    $msg->update(['is_starred' => false]);
                    break;
                case 'archive':
                    $msg->update(['folder' => 'archive']);
                    break;
                case 'trash':
                    $msg->update(['folder' => 'trash']);
                    break;
                case 'restore':
                    $msg->update(['folder' => $msg->direction === 'INBOUND' ? 'inbox' : 'sent']);
                    break;
                case 'delete_permanent':
                    $msg->delete();
                    break;
            }
            $affected++;
        }

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'affected' => $affected, 'action' => $action]);
        }

        return back()->with('success', "{$affected} email berhasil diperbarui.");
    }

    public function poll(Request $request)
    {
        $user = $request->user();
        $accounts = $this->accountService->accessibleAccounts($user);
        if ($accounts->isEmpty()) {
            abort(403, 'Anda tidak memiliki izin mengakses akun email divisi mana pun.');
        }

        $requestedCode = strtolower(trim((string) $request->query('account', '')));
        if ($requestedCode !== '') {
            $account = $this->accountService->findByCodeOrFail($requestedCode);
            $this->accountService->authorizeAccount($user, $account);
        } else {
            $account = $accounts->first();
        }

        $syncedCount = 0;
        $syncMessage = null;
        if ($request->boolean('sync') && $account->is_imap_enabled) {
            if (!$account->last_synced_at || $account->last_synced_at->lt(now()->subSeconds(45))) {
                $syncResult = $this->centerService->syncImapInbox($account, 25);
                $syncedCount = (int) ($syncResult['synced'] ?? 0);
                $syncMessage = $syncResult['message'] ?? null;
                $account->refresh();
            }
        }

        $folder = strtolower((string) $request->query('folder', 'inbox'));
        $allowedFolders = ['inbox', 'sent', 'drafts', 'archive', 'trash', 'spam', 'unread', 'starred', 'flagged'];
        if (!in_array($folder, $allowedFolders, true)) {
            $folder = 'inbox';
        }

        $latestQuery = EmailMessage::where('email_account_id', $account->id);
        if ($folder === 'unread') {
            $latestQuery->where('folder', 'inbox')->where('is_read', false);
        } elseif ($folder === 'starred') {
            $latestQuery->where('is_starred', true)->where('folder', '!=', 'trash');
        } elseif ($folder === 'flagged') {
            $latestQuery->where('is_flagged', true)->where('folder', '!=', 'trash');
        } else {
            $latestQuery->where('folder', $folder);
        }

        $folderCounts = $this->buildFolderCounts($account->id);
        $accountUnreadCounts = EmailMessage::selectRaw('email_account_id, COUNT(*) as unread_count')
            ->whereIn('email_account_id', $accounts->pluck('id'))
            ->where('folder', 'inbox')
            ->where('is_read', false)
            ->groupBy('email_account_id')
            ->pluck('unread_count', 'email_account_id')
            ->map(fn ($c) => (int) $c)
            ->all();

        return response()->json([
            'success' => true,
            'account_code' => $account->code,
            'synced_count' => $syncedCount,
            'sync_message' => $syncMessage,
            'last_synced_human' => $account->last_synced_at ? $account->last_synced_at->diffForHumans() : 'Belum',
            'folder_counts' => $folderCounts,
            'account_unread_counts' => $accountUnreadCounts,
            'latest_message_id' => $latestQuery->latest()->value('id'),
            'unread_inbox_count' => (int) ($folderCounts['unread'] ?? 0),
        ]);
    }

    private function buildFolderCounts(string $accountId): array
    {
        $baseCount = EmailMessage::where('email_account_id', $accountId);

        return [
            'inbox' => (clone $baseCount)->where('folder', 'inbox')->count(),
            'unread' => (clone $baseCount)->where('folder', 'inbox')->where('is_read', false)->count(),
            'sent' => (clone $baseCount)->where('folder', 'sent')->count(),
            'drafts' => (clone $baseCount)->where('folder', 'drafts')->count(),
            'starred' => (clone $baseCount)->where('is_starred', true)->where('folder', '!=', 'trash')->count(),
            'flagged' => (clone $baseCount)->where('is_flagged', true)->where('folder', '!=', 'trash')->count(),
            'archive' => (clone $baseCount)->where('folder', 'archive')->count(),
            'trash' => (clone $baseCount)->where('folder', 'trash')->count(),
            'spam' => (clone $baseCount)->where('folder', 'spam')->count(),
        ];
    }

    public function downloadAttachment(Request $request, string $id)
    {
        $att = EmailAttachment::with('message.account')->findOrFail($id);
        $this->accountService->authorizeAccount($request->user(), $att->message->account);

        if (!Storage::disk($att->storage_disk)->exists($att->storage_path)) {
            abort(404, 'Berkas lampiran tidak ditemukan.');
        }

        return Storage::disk($att->storage_disk)->download($att->storage_path, $att->filename);
    }

    public function inlineAttachment(Request $request, string $id)
    {
        $att = EmailAttachment::with('message.account')->findOrFail($id);
        $this->accountService->authorizeAccount($request->user(), $att->message->account);

        if (!Storage::disk($att->storage_disk)->exists($att->storage_path)) {
            abort(404, 'Berkas lampiran tidak ditemukan.');
        }

        $safeInlineMimes = [
            'image/png',
            'image/jpeg',
            'image/jpg',
            'image/gif',
            'image/webp',
            'application/pdf',
        ];
        $mime = strtolower(trim((string) $att->mime_type));
        if (!in_array($mime, $safeInlineMimes, true)) {
            return Storage::disk($att->storage_disk)->download($att->storage_path, $att->filename);
        }

        $fullPath = Storage::disk($att->storage_disk)->path($att->storage_path);
        $safeFilename = addslashes(basename((string) ($att->filename ?: 'attachment')));

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . $safeFilename . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, max-age=300',
        ]);
    }

    /**
     * Pratinjau aman lampiran email masuk (Gambar, PDF, Word .docx/.doc, Excel .xlsx/.csv, Text, ZIP).
     */
    public function previewAttachment(Request $request, string $id)
    {
        $att = EmailAttachment::with('message.account')->findOrFail($id);
        $this->accountService->authorizeAccount($request->user(), $att->message->account);

        if (!Storage::disk($att->storage_disk)->exists($att->storage_path)) {
            abort(404, 'Berkas lampiran tidak ditemukan.');
        }

        $fullPath = Storage::disk($att->storage_disk)->path($att->storage_path);
        $filename = (string) ($att->filename ?: basename($att->storage_path));
        $ext = strtolower(pathinfo($filename, PATHINFO_EXTENSION));
        $mime = strtolower(trim((string) $att->mime_type));
        $sizeKb = round(((int) ($att->size_bytes ?? @filesize($fullPath))) / 1024, 1);

        $imageMimes = ['image/png', 'image/jpeg', 'image/jpg', 'image/gif', 'image/webp'];
        $imageExts = ['png', 'jpg', 'jpeg', 'gif', 'webp'];
        $inlineUrl = route('email-center.attachments.inline', $att->id);
        $downloadUrl = route('email-center.attachments.download', $att->id);

        if (in_array($mime, $imageMimes, true) || in_array($ext, $imageExts, true)) {
            return response()->json([
                'kind' => 'image',
                'filename' => $filename,
                'mime_type' => $mime ?: 'image/' . ($ext === 'jpg' ? 'jpeg' : $ext),
                'size_kb' => $sizeKb,
                'inline_url' => $inlineUrl,
                'download_url' => $downloadUrl,
                'srcdoc' => '',
            ]);
        }

        if ($mime === 'application/pdf' || $ext === 'pdf') {
            return response()->json([
                'kind' => 'pdf',
                'filename' => $filename,
                'mime_type' => 'application/pdf',
                'size_kb' => $sizeKb,
                'inline_url' => $inlineUrl,
                'download_url' => $downloadUrl,
                'srcdoc' => '',
            ]);
        }

        $wrapPreviewHtml = static function (string $title, string $innerHtml): string {
            return '<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><style>'
                . 'body{margin:0;padding:18px 22px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:13px;line-height:1.6;color:#0f172a;background:#fff;}'
                . 'h1,h2,h3{margin:0 0 10px;color:#0f172a;} p{margin:0 0 10px;}'
                . 'table{width:100%;border-collapse:collapse;margin:12px 0;font-size:12px;}'
                . 'th,td{border:1px solid #cbd5e1;padding:6px 8px;text-align:left;vertical-align:top;}'
                . 'th{background:#f1f5f9;font-weight:600;}'
                . 'pre{white-space:pre-wrap;word-break:break-word;background:#f8fafc;border:1px solid #e2e8f0;padding:12px;border-radius:8px;font-size:12px;}'
                . '.sheet-title{font-weight:700;font-size:13px;color:#0284c7;margin:14px 0 6px;}'
                . '.muted{color:#64748b;font-size:12px;}'
                . '</style></head><body>' . $innerHtml . '</body></html>';
        };

        $kind = 'unsupported';
        $innerHtml = '';

        try {
            if ($ext === 'docx' && class_exists(\ZipArchive::class)) {
                $innerHtml = $this->renderDocxPreviewHtml($fullPath);
                $kind = 'html';
            } elseif (in_array($ext, ['xlsx', 'xls', 'csv', 'tsv'], true) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
                $innerHtml = $this->renderSpreadsheetPreviewHtml($fullPath, $ext);
                $kind = 'html';
            } elseif (in_array($ext, ['txt', 'log', 'md', 'json', 'xml', 'html', 'htm'], true) || str_starts_with($mime, 'text/')) {
                $raw = @file_get_contents($fullPath, false, null, 0, 262144);
                $text = is_string($raw) ? mb_convert_encoding($raw, 'UTF-8', 'UTF-8, ISO-8859-1') : '';
                $innerHtml = '<pre>' . e($text !== '' ? $text : '(File teks kosong)') . '</pre>';
                $kind = 'html';
            } elseif ($ext === 'rtf') {
                $raw = (string) (@file_get_contents($fullPath, false, null, 0, 262144) ?: '');
                $plain = trim((string) preg_replace(['/\{\\\\[^}]+\}/', '/\\\\[a-z]+\-?\d*\s?/', '/[{}]/'], ['', "\n", ''], $raw));
                $innerHtml = '<pre>' . e($plain !== '' ? $plain : '(Konten RTF tidak dapat dibaca)') . '</pre>';
                $kind = 'html';
            } elseif ($ext === 'doc') {
                $raw = (string) (@file_get_contents($fullPath, false, null, 0, 524288) ?: '');
                preg_match_all('/[\x20-\x7E\r\n\t]{6,}/', $raw, $asciiMatches);
                $chunks = array_values(array_filter($asciiMatches[0] ?? [], static function ($s) {
                    $t = trim($s);
                    return $t !== '' && !preg_match('/^(Microsoft|Root Entry|Word\.Document|SummaryInformation|DocumentSummaryInformation|CompObj|1Table)/i', $t);
                }));
                $extracted = trim(implode("\n", array_slice($chunks, 0, 250)));
                $innerHtml = $extracted !== ''
                    ? '<p class="muted">Pratinjau teks dari dokumen Word (.doc) lama:</p><pre>' . e($extracted) . '</pre>'
                    : '<p class="muted">Format Word biner (.doc) tidak memiliki blok teks yang dapat diekstrak. Silakan gunakan tombol Unduh Asli untuk membukanya di Microsoft Word / LibreOffice.</p>';
                $kind = 'html';
            } elseif ($ext === 'zip' && class_exists(\ZipArchive::class)) {
                $zip = new \ZipArchive();
                if ($zip->open($fullPath) === true) {
                    $items = '';
                    $max = min($zip->numFiles, 100);
                    for ($i = 0; $i < $max; $i++) {
                        $stat = $zip->statIndex($i);
                        if ($stat) {
                            $items .= '<tr><td>' . e((string) $stat['name']) . '</td><td>' . e(number_format(((int) ($stat['size'] ?? 0)) / 1024, 1) . ' KB') . '</td></tr>';
                        }
                    }
                    $zip->close();
                    $innerHtml = '<p class="muted">Daftar isi arsip ZIP (' . $max . ' item ditampilkan):</p>'
                        . '<table><thead><tr><th>Nama File</th><th>Ukuran</th></tr></thead><tbody>' . $items . '</tbody></table>';
                    $kind = 'html';
                }
            }
        } catch (\Throwable $e) {
            Log::warning('Attachment preview failed', ['attachment_id' => $att->id, 'error' => $e->getMessage()]);
            $innerHtml = '<p class="muted">Gagal merender pratinjau dokumen (' . e($e->getMessage()) . '). Gunakan tombol Unduh Asli di atas.</p>';
            $kind = 'html';
        }

        return response()->json([
            'kind' => $kind,
            'filename' => $filename,
            'mime_type' => $mime ?: 'application/octet-stream',
            'size_kb' => $sizeKb,
            'inline_url' => $inlineUrl,
            'download_url' => $downloadUrl,
            'srcdoc' => $innerHtml !== '' ? $wrapPreviewHtml($filename, $innerHtml) : '',
        ]);
    }

    protected function renderDocxPreviewHtml(string $fullPath): string
    {
        $zip = new \ZipArchive();
        if ($zip->open($fullPath) !== true) {
            return '<p class="muted">Berkas Word (.docx) tidak dapat dibuka.</p>';
        }

        $xmlContent = $zip->getFromName('word/document.xml');
        $zip->close();

        if (!is_string($xmlContent) || trim($xmlContent) === '') {
            return '<p class="muted">Isi dokumen Word (.docx) kosong atau rusak.</p>';
        }

        if (preg_match('/<!(?:DOCTYPE|ENTITY)/i', $xmlContent)) {
            return '<p class="muted">Dokumen XML ditolak oleh kebijakan keamanan.</p>';
        }

        $dom = new \DOMDocument();
        $prev = libxml_use_internal_errors(true);
        $loaded = @$dom->loadXML($xmlContent, LIBXML_NONET | LIBXML_NOERROR);
        libxml_clear_errors();
        libxml_use_internal_errors($prev);

        if (!$loaded || !$dom->documentElement) {
            return '<p class="muted">Struktur XML Word (.docx) tidak valid.</p>';
        }

        $xpath = new \DOMXPath($dom);
        $xpath->registerNamespace('w', 'http://schemas.openxmlformats.org/wordprocessingml/2006/main');
        $body = $xpath->query('//w:body')->item(0);
        if (!$body) {
            return '<p class="muted">Body dokumen Word tidak ditemukan.</p>';
        }

        $extractRuns = static function (\DOMNode $pNode) use ($xpath): string {
            $buf = '';
            foreach ($xpath->query('.//w:r', $pNode) as $run) {
                $txt = '';
                foreach ($xpath->query('.//w:t|.//w:tab|.//w:br', $run) as $leaf) {
                    if ($leaf->localName === 'tab') {
                        $txt .= '    ';
                    } elseif ($leaf->localName === 'br') {
                        $txt .= "\n";
                    } else {
                        $txt .= $leaf->textContent;
                    }
                }
                if ($txt === '') {
                    continue;
                }
                $escaped = nl2br(e($txt));
                $isBold = $xpath->query('./w:rPr/w:b[not(@w:val="0" or @w:val="false")]', $run)->length > 0;
                $isItalic = $xpath->query('./w:rPr/w:i[not(@w:val="0" or @w:val="false")]', $run)->length > 0;
                if ($isBold) {
                    $escaped = '<strong>' . $escaped . '</strong>';
                }
                if ($isItalic) {
                    $escaped = '<em>' . $escaped . '</em>';
                }
                $buf .= $escaped;
            }
            return $buf;
        };

        $out = '';
        foreach ($body->childNodes as $child) {
            if ($child->localName === 'p') {
                $styleNode = $xpath->query('./w:pPr/w:pStyle/@w:val', $child)->item(0);
                $styleVal = $styleNode ? strtolower((string) $styleNode->nodeValue) : '';
                $line = $extractRuns($child);
                if (trim(strip_tags($line)) === '') {
                    continue;
                }
                if (str_contains($styleVal, 'heading1') || $styleVal === 'title') {
                    $out .= '<h1>' . $line . '</h1>';
                } elseif (str_contains($styleVal, 'heading')) {
                    $out .= '<h3>' . $line . '</h3>';
                } else {
                    $out .= '<p>' . $line . '</p>';
                }
            } elseif ($child->localName === 'tbl') {
                $out .= '<table><tbody>';
                foreach ($xpath->query('./w:tr', $child) as $rowIdx => $tr) {
                    $out .= '<tr>';
                    $tag = $rowIdx === 0 ? 'th' : 'td';
                    foreach ($xpath->query('./w:tc', $tr) as $tc) {
                        $cellParts = [];
                        foreach ($xpath->query('./w:p', $tc) as $cp) {
                            $cpHtml = $extractRuns($cp);
                            if (trim(strip_tags($cpHtml)) !== '') {
                                $cellParts[] = $cpHtml;
                            }
                        }
                        $out .= '<' . $tag . '>' . implode('<br>', $cellParts) . '</' . $tag . '>';
                    }
                    $out .= '</tr>';
                }
                $out .= '</tbody></table>';
            }
        }

        return $out !== '' ? $out : '<p class="muted">Dokumen Word (.docx) tidak memiliki teks yang dapat ditampilkan.</p>';
    }

    protected function renderSpreadsheetPreviewHtml(string $fullPath, string $ext): string
    {
        $reader = \PhpOffice\PhpSpreadsheet\IOFactory::createReaderForFile($fullPath);
        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }
        $spreadsheet = $reader->load($fullPath);
        $html = '';
        $sheetCount = min($spreadsheet->getSheetCount(), 3);

        for ($s = 0; $s < $sheetCount; $s++) {
            $sheet = $spreadsheet->getSheet($s);
            $html .= '<div class="sheet-title">' . e($sheet->getTitle()) . '</div><table><tbody>';
            $rows = $sheet->toArray(null, true, true, false);
            $maxRows = min(count($rows), 150);
            for ($r = 0; $r < $maxRows; $r++) {
                $row = $rows[$r] ?? [];
                $maxCols = min(count($row), 20);
                $tag = $r === 0 ? 'th' : 'td';
                $html .= '<tr>';
                for ($c = 0; $c < $maxCols; $c++) {
                    $html .= '<' . $tag . '>' . e((string) ($row[$c] ?? '')) . '</' . $tag . '>';
                }
                $html .= '</tr>';
            }
            $html .= '</tbody></table>';
        }

        $spreadsheet->disconnectWorksheets();

        return $html !== '' ? $html : '<p class="muted">Spreadsheet kosong.</p>';
    }

    public function markAllRead(Request $request, string $code)
    {
        $account = $this->accountService->findByCodeOrFail($code);
        $this->accountService->authorizeAccount($request->user(), $account);

        $updated = EmailMessage::where('email_account_id', $account->id)
            ->where('folder', 'inbox')
            ->where('is_read', false)
            ->update(['is_read' => true]);

        if ($request->wantsJson()) {
            return response()->json(['success' => true, 'updated' => $updated]);
        }

        return back()->with('success', "{$updated} email masuk pada akun [{$account->name}] ditandai sudah dibaca.");
    }

    public function syncAccount(Request $request, string $code)
    {
        $account = $this->accountService->findByCodeOrFail($code);
        $this->accountService->authorizeAccount($request->user(), $account);

        $result = $this->centerService->syncImapInbox($account, 25);

        if ($request->wantsJson()) {
            return response()->json($result, $result['success'] ? 200 : 422);
        }

        return back()->with($result['success'] ? 'success' : 'error', $result['message']);
    }

    public function threadHistory(Request $request)
    {
        $accounts = $this->accountService->accessibleAccounts($request->user());
        $accountIds = $accounts->pluck('id')->all();

        $query = EmailMessage::with(['account:id,code,name,email_address', 'attachments:id,email_message_id,filename,size_bytes'])
            ->whereIn('email_account_id', $accountIds)
            ->latest();

        if ($request->filled('account_code')) {
            $acc = $accounts->firstWhere('code', strtolower((string) $request->query('account_code')));
            if ($acc) {
                $query->where('email_account_id', $acc->id);
            }
        }
        if ($request->filled('linkable_id')) {
            $query->where('linkable_id', (string) $request->query('linkable_id'));
        }
        if ($request->filled('linked_module')) {
            $query->where('linked_module', (string) $request->query('linked_module'));
        }

        return response()->json([
            'success' => true,
            'emails' => $query->limit(20)->get(),
        ]);
    }

    public function accounts(Request $request)
    {
        $this->accountService->ensureDefaultAccounts();
        $accounts = EmailAccount::orderByRaw("CASE code WHEN 'finance' THEN 1 WHEN 'document' THEN 2 WHEN 'traffic' THEN 3 WHEN 'hrm' THEN 4 WHEN 'do' THEN 5 ELSE 9 END")->get();
        $templates = DocumentTemplate::whereIn('category', ['EMAIL', 'REPLY', 'NOTIFICATION', 'APPROVAL'])
            ->where('is_active', true)
            ->orderBy('division')
            ->orderBy('name')
            ->get();

        return view('email_center.accounts', compact('accounts', 'templates'));
    }

    public function updateAccount(Request $request, string $id)
    {
        $account = EmailAccount::findOrFail($id);

        $validated = $request->validate([
            'email_address' => 'required|email|max:190',
            'display_name' => 'required|string|max:190',
            'reply_to' => 'nullable|email|max:190',
            'signature_html' => 'nullable|string|max:500000',
            'signature_image' => 'nullable|image|mimes:png,jpg,jpeg,webp,gif|max:2048',
            'remove_signature_image' => 'nullable|boolean',
            'default_template_id' => 'nullable|uuid|exists:document_templates,id',
            'is_active' => 'nullable|boolean',
            'is_custom_smtp' => 'nullable|boolean',
            'smtp_host' => 'nullable|string|max:190',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'smtp_username' => 'nullable|string|max:190',
            'smtp_password' => 'nullable|string|max:255',
            'smtp_timeout' => 'nullable|integer|min:5|max:60',
            'is_imap_enabled' => 'nullable|boolean',
            'imap_host' => 'nullable|string|max:190',
            'imap_port' => 'nullable|integer|min:1|max:65535',
            'imap_encryption' => 'nullable|string|in:ssl,tls,none',
            'imap_username' => 'nullable|string|max:190',
            'imap_password' => 'nullable|string|max:255',
            'imap_inbox_folder' => 'nullable|string|max:100',
            'imap_sent_folder' => 'nullable|string|max:100',
            'imap_timeout' => 'nullable|integer|min:5|max:60',
        ]);

        foreach (['smtp_host', 'imap_host'] as $hostField) {
            $hostVal = trim((string) ($validated[$hostField] ?? ''));
            if ($hostVal !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalHost($hostVal)) {
                return back()->withInput()->withErrors([
                    $hostField => "Host [{$hostVal}] ditolak oleh proteksi SSRF.",
                ]);
            }
        }

        $finalSignatureHtml = $this->mergeSignatureImageIntoHtml(
            $request->has('signature_html') ? ($validated['signature_html'] ?? '') : $account->signature_html,
            $request->file('signature_image'),
            $request->boolean('remove_signature_image', false),
            (string) ($validated['display_name'] ?: $account->name),
            (string) $validated['email_address']
        );

        $data = [
            'email_address' => $validated['email_address'],
            'display_name' => $validated['display_name'],
            'reply_to' => !empty($validated['reply_to']) ? $validated['reply_to'] : $validated['email_address'],
            'signature_html' => $finalSignatureHtml,
            'default_template_id' => $validated['default_template_id'] ?? null,
            'is_active' => $request->boolean('is_active', false),
            'is_custom_smtp' => $request->boolean('is_custom_smtp', false),
            'smtp_host' => $validated['smtp_host'] ?? null,
            'smtp_port' => (int) ($validated['smtp_port'] ?? 587),
            'smtp_encryption' => $validated['smtp_encryption'] ?? 'tls',
            'smtp_username' => $validated['smtp_username'] ?? null,
            'smtp_timeout' => (int) ($validated['smtp_timeout'] ?? 15),
            'is_imap_enabled' => $request->boolean('is_imap_enabled', false),
            'imap_host' => $validated['imap_host'] ?? null,
            'imap_port' => (int) ($validated['imap_port'] ?? 993),
            'imap_encryption' => $validated['imap_encryption'] ?? 'ssl',
            'imap_username' => $validated['imap_username'] ?? null,
            'imap_inbox_folder' => !empty($validated['imap_inbox_folder']) ? $validated['imap_inbox_folder'] : 'INBOX',
            'imap_sent_folder' => !empty($validated['imap_sent_folder']) ? $validated['imap_sent_folder'] : 'Sent',
            'imap_timeout' => (int) ($validated['imap_timeout'] ?? 15),
        ];

        if (!empty($validated['smtp_password'])) {
            $data['smtp_password'] = $validated['smtp_password'];
        }
        if (!empty($validated['imap_password'])) {
            $data['imap_password'] = $validated['imap_password'];
        }

        $account->update($data);
        $this->accountService->syncAccountToSystemSettings($account->fresh());

        return back()->with('success', "Konfigurasi akun email [{$account->name}] berhasil disimpan terisolasi.");
    }

    protected function buildSignatureImageHtmlFromUpload(?\Illuminate\Http\UploadedFile $file): string
    {
        if (!$file || !$file->isValid()) {
            return '';
        }

        $fullPath = $file->getRealPath();
        if (!$fullPath || !is_readable($fullPath)) {
            return '';
        }

        $allowedMimes = ['image/png', 'image/jpeg', 'image/gif', 'image/webp'];
        $mime = '';
        if (class_exists(\finfo::class)) {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            $mime = strtolower((string) (@$finfo->file($fullPath) ?: ''));
        }
        if ($mime === 'image/jpg') {
            $mime = 'image/jpeg';
        }
        if (!in_array($mime, $allowedMimes, true)) {
            return '';
        }

        $bytes = @file_get_contents($fullPath);
        if (!is_string($bytes) || $bytes === '') {
            return '';
        }

        // Perkecil resolusi lebar > 380px bila ekstensi GD tersedia agar ukuran email tetap ringan
        if (extension_loaded('gd') && function_exists('imagecreatefromstring') && $mime !== 'image/gif') {
            $srcImg = @imagecreatefromstring($bytes);
            if ($srcImg !== false) {
                $w = imagesx($srcImg);
                $h = imagesy($srcImg);
                if ($w > 380 && $h > 0) {
                    $newW = 380;
                    $newH = max(1, (int) round(($h / $w) * $newW));
                    $dstImg = imagecreatetruecolor($newW, $newH);
                    if ($mime === 'image/png' || $mime === 'image/webp') {
                        imagealphablending($dstImg, false);
                        imagesavealpha($dstImg, true);
                        $transparent = imagecolorallocatealpha($dstImg, 0, 0, 0, 127);
                        imagefill($dstImg, 0, 0, $transparent);
                    }
                    imagecopyresampled($dstImg, $srcImg, 0, 0, 0, 0, $newW, $newH, $w, $h);
                    ob_start();
                    if ($mime === 'image/png') {
                        imagepng($dstImg, null, 7);
                    } elseif ($mime === 'image/webp' && function_exists('imagewebp')) {
                        imagewebp($dstImg, null, 85);
                    } else {
                        imagejpeg($dstImg, null, 85);
                        $mime = 'image/jpeg';
                    }
                    $resized = ob_get_clean();
                    imagedestroy($dstImg);
                    if (is_string($resized) && $resized !== '') {
                        $bytes = $resized;
                    }
                }
                imagedestroy($srcImg);
            }
        }

        $b64 = base64_encode($bytes);
        return '<div class="email-signature-image" style="margin-top:8px;">'
            . '<img src="data:' . $mime . ';base64,' . $b64 . '" alt="Signature" style="max-width:260px;height:auto;">'
            . '</div>';
    }

    protected function mergeSignatureImageIntoHtml(
        ?string $rawHtml,
        ?\Illuminate\Http\UploadedFile $imageFile,
        bool $removeImage,
        string $displayName,
        string $emailAddress
    ): ?string {
        $sig = trim((string) ($rawHtml ?? ''));
        if ($sig !== '' && strip_tags($sig) === $sig) {
            $sig = '<div style="font-size:12px;color:#475569;line-height:1.5;">' . nl2br(e($sig)) . '</div>';
        }

        if ($removeImage && $sig !== '') {
            $sig = (string) preg_replace('/<div class="email-signature-image"[^>]*>.*?<\/div>/is', '', $sig);
            $sig = trim((string) preg_replace('/<img[^>]*>/is', '', $sig));
        }

        $imgBlock = $this->buildSignatureImageHtmlFromUpload($imageFile);
        if ($imgBlock !== '') {
            if ($sig === '') {
                $company = (string) (\App\Support\CompanyProfile::get()['name'] ?? 'PT AGUNG TRANS SOLUSINDO');
                $sig = '<div class="email-signature" style="font-size:12px;color:#475569;line-height:1.55;">'
                    . 'Hormat kami,<br>'
                    . '<strong style="color:#0f172a;">' . e($displayName) . '</strong><br>'
                    . e($company)
                    . ($emailAddress !== '' ? '<br>Email: ' . e($emailAddress) : '')
                    . '</div>';
            } else {
                $sig = (string) preg_replace('/<div class="email-signature-image"[^>]*>.*?<\/div>/is', '', $sig);
            }
            $sig .= $imgBlock;
        }

        if ($sig === '') {
            return null;
        }

        return app(\App\Services\Email\HtmlSanitizerService::class)->sanitize($sig);
    }

    public function toggleAccount(Request $request, string $id)
    {
        $account = EmailAccount::findOrFail($id);
        $newState = $request->has('is_active')
            ? $request->boolean('is_active')
            : !$account->is_active;

        $account->update(['is_active' => $newState]);
        $this->accountService->syncAccountToSystemSettings($account->fresh());

        $message = "Akun email [{$account->name}] sekarang " . ($newState ? 'AKTIF' : 'NONAKTIF') . '.';

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'is_active' => $newState,
                'message' => $message,
                'account' => [
                    'id' => $account->id,
                    'code' => $account->code,
                    'is_active' => $newState,
                ],
            ]);
        }

        return back()->with('success', $message);
    }

    public function testAccountSmtp(Request $request, string $id)
    {
        $account = EmailAccount::findOrFail($id);
        $overrideHost = trim((string) $request->input('smtp_host', ''));
        if ($overrideHost !== '') {
            if (!\App\Services\Security\SsrfGuard::isSafeExternalHost($overrideHost)) {
                return response()->json(['success' => false, 'message' => 'Host SMTP ditolak oleh proteksi SSRF.'], 422);
            }
            if (
                !empty($account->smtp_host)
                && strcasecmp($overrideHost, trim((string) $account->smtp_host)) !== 0
                && !$request->filled('smtp_password')
            ) {
                return response()->json(['success' => false, 'message' => 'Password SMTP baru wajib disertakan saat menguji host SMTP berbeda.'], 422);
            }
        }

        $override = array_filter([
            'is_custom_smtp' => $request->has('is_custom_smtp') ? $request->boolean('is_custom_smtp') : null,
            'smtp_host' => $request->input('smtp_host'),
            'smtp_port' => $request->input('smtp_port'),
            'smtp_encryption' => $request->input('smtp_encryption'),
            'smtp_username' => $request->input('smtp_username'),
            'smtp_password' => $request->input('smtp_password'),
            'email_address' => $request->input('email_address'),
            'display_name' => $request->input('display_name'),
            'reply_to' => $request->input('reply_to'),
        ], fn ($v) => $v !== null && $v !== '');

        $res = $this->accountService->testSmtp($account, $request->input('test_recipient'), $override ?: null);

        return response()->json($res, $res['success'] ? 200 : 422);
    }

    public function testAccountImap(Request $request, string $id)
    {
        $account = EmailAccount::findOrFail($id);
        $overrideHost = trim((string) $request->input('imap_host', ''));
        if ($overrideHost !== '') {
            if (!\App\Services\Security\SsrfGuard::isSafeExternalHost($overrideHost)) {
                return response()->json(['success' => false, 'message' => 'Host IMAP ditolak oleh proteksi SSRF.'], 422);
            }
            if (
                !empty($account->imap_host)
                && strcasecmp($overrideHost, trim((string) $account->imap_host)) !== 0
                && !$request->filled('imap_password')
            ) {
                return response()->json(['success' => false, 'message' => 'Password IMAP baru wajib disertakan saat menguji host IMAP berbeda.'], 422);
            }
        }

        $override = array_filter([
            'imap_host' => $request->input('imap_host'),
            'imap_port' => $request->input('imap_port'),
            'imap_encryption' => $request->input('imap_encryption'),
            'imap_username' => $request->input('imap_username'),
            'imap_password' => $request->input('imap_password'),
        ], fn ($v) => $v !== null && $v !== '');

        $res = $this->accountService->testImap($account, $override ?: null);

        return response()->json($res, $res['success'] ? 200 : 422);
    }

    public function automations()
    {
        $this->automationService->ensureDefaultRules();
        $rules = EmailAutomationRule::with(['account', 'template'])->orderBy('source_module')->orderBy('name')->get();
        $logs = EmailAutomationLog::with(['rule.account'])->latest()->limit(30)->get();
        $accounts = EmailAccount::orderBy('code')->get();
        $templates = DocumentTemplate::whereIn('category', ['EMAIL', 'REPLY', 'NOTIFICATION', 'APPROVAL'])
            ->where('is_active', true)
            ->orderBy('name')
            ->get();

        return view('email_center.automations', compact('rules', 'logs', 'accounts', 'templates'));
    }

    public function storeAccount(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:32|alpha_dash|unique:email_accounts,code',
            'name' => 'required|string|max:120',
            'email_address' => 'required|email|max:190',
            'display_name' => 'required|string|max:190',
            'required_permission' => 'required|string|max:80',
            'reply_to' => 'nullable|email|max:190',
            'is_custom_smtp' => 'nullable|boolean',
            'smtp_host' => 'nullable|string|max:190',
            'smtp_port' => 'nullable|integer|min:1|max:65535',
            'smtp_encryption' => 'nullable|string|in:tls,ssl,none',
            'smtp_username' => 'nullable|string|max:190',
            'smtp_password' => 'nullable|string|max:255',
            'is_imap_enabled' => 'nullable|boolean',
            'imap_host' => 'nullable|string|max:190',
            'imap_port' => 'nullable|integer|min:1|max:65535',
            'imap_encryption' => 'nullable|string|in:ssl,tls,none',
            'imap_username' => 'nullable|string|max:190',
            'imap_password' => 'nullable|string|max:255',
            'signature_html' => 'nullable|string|max:500000',
            'signature_image' => 'nullable|image|mimes:png,jpg,jpeg,webp,gif|max:2048',
            'is_active' => 'nullable|boolean',
        ]);

        foreach (['smtp_host', 'imap_host'] as $hostField) {
            $hostVal = trim((string) ($validated[$hostField] ?? ''));
            if ($hostVal !== '' && !\App\Services\Security\SsrfGuard::isSafeExternalHost($hostVal)) {
                return back()->withInput()->withErrors([
                    $hostField => "Host [{$hostVal}] ditolak oleh proteksi SSRF.",
                ]);
            }
        }

        $finalSignatureHtml = $this->mergeSignatureImageIntoHtml(
            $validated['signature_html'] ?? '',
            $request->file('signature_image'),
            false,
            (string) $validated['display_name'],
            (string) $validated['email_address']
        );

        $account = EmailAccount::create([
            'code' => strtolower(trim($validated['code'])),
            'name' => trim($validated['name']),
            'email_address' => trim($validated['email_address']),
            'display_name' => trim($validated['display_name']),
            'required_permission' => trim($validated['required_permission']),
            'reply_to' => $validated['reply_to'] ?? null,
            'is_custom_smtp' => $request->boolean('is_custom_smtp', false),
            'smtp_host' => $validated['smtp_host'] ?? null,
            'smtp_port' => $validated['smtp_port'] ?? 587,
            'smtp_encryption' => $validated['smtp_encryption'] ?? 'tls',
            'smtp_username' => $validated['smtp_username'] ?? null,
            'smtp_password' => $validated['smtp_password'] ?? null,
            'smtp_timeout' => 15,
            'is_imap_enabled' => $request->boolean('is_imap_enabled', false),
            'imap_host' => $validated['imap_host'] ?? null,
            'imap_port' => $validated['imap_port'] ?? 993,
            'imap_encryption' => $validated['imap_encryption'] ?? 'ssl',
            'imap_username' => $validated['imap_username'] ?? null,
            'imap_password' => $validated['imap_password'] ?? null,
            'imap_inbox_folder' => 'INBOX',
            'imap_sent_folder' => 'Sent',
            'imap_timeout' => 15,
            'signature_html' => $finalSignatureHtml,
            'is_active' => $request->boolean('is_active', true),
            'connection_status' => !empty($validated['smtp_host']) ? 'CONFIGURED' : 'UNCONFIGURED',
        ]);

        $this->accountService->syncAccountToSystemSettings($account);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $account]);
        }

        return back()->with('success', "Akun email baru [{$account->code}] ({$account->email_address}) berhasil ditambahkan.");
    }

    public function destroyAccount(string $id)
    {
        $account = EmailAccount::findOrFail($id);
        if (in_array($account->code, EmailAccount::CODES, true)) {
            $msg = "Akun bawaan divisi [{$account->code}] tidak dapat dihapus. Anda dapat menonaktifkannya lewat tombol Aktif/Nonaktif.";
            return request()->wantsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        $account->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Akun email dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Akun email [{$account->code}] dipindahkan ke Recycle Bin.");
    }

    public function storeAutomation(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:190',
            'source_module' => 'required|string|max:50',
            'trigger_event' => 'required|string|max:100',
            'email_account_id' => 'required|uuid|exists:email_accounts,id',
            'template_id' => 'required|uuid|exists:document_templates,id',
            'recipient_mode' => 'required|string|in:entity_contact,custom',
            'custom_recipients' => 'nullable|string',
            'cc_recipients' => 'nullable|string',
            'bcc_recipients' => 'nullable|string',
            'delay_minutes' => 'nullable|integer|min:0|max:10080',
            'rate_limit_per_hour' => 'nullable|integer|min:1|max:500',
            'requires_approval' => 'nullable|boolean',
        ]);

        EmailAutomationRule::create([
            'name' => $validated['name'],
            'code' => strtoupper($validated['source_module']) . '_' . strtoupper(uniqid()),
            'source_module' => $validated['source_module'],
            'trigger_event' => $validated['trigger_event'],
            'email_account_id' => $validated['email_account_id'],
            'template_id' => $validated['template_id'],
            'recipient_mode' => $validated['recipient_mode'],
            'custom_recipients' => $this->centerService->normalizeEmailList($validated['custom_recipients'] ?? ''),
            'cc_recipients' => $this->centerService->normalizeEmailList($validated['cc_recipients'] ?? ''),
            'bcc_recipients' => $this->centerService->normalizeEmailList($validated['bcc_recipients'] ?? ''),
            'delay_minutes' => (int) ($validated['delay_minutes'] ?? 0),
            'rate_limit_per_hour' => (int) ($validated['rate_limit_per_hour'] ?? 60),
            'requires_approval' => $request->boolean('requires_approval', false),
            'is_active' => false, // Created disabled intentionally for safe validation first
        ]);

        return back()->with('success', 'Aturan otomasi email baru berhasil dibuat (status awal Nonaktif hingga Anda uji dan aktifkan).');
    }

    public function toggleAutomation(string $id)
    {
        $rule = EmailAutomationRule::findOrFail($id);
        $rule->update(['is_active' => !$rule->is_active]);

        return back()->with('success', "Aturan '{$rule->name}' sekarang " . ($rule->is_active ? 'AKTIF' : 'NONAKTIF') . '.');
    }

    public function toggleAutomationApproval(string $id)
    {
        $rule = EmailAutomationRule::findOrFail($id);
        $rule->update(['requires_approval' => !$rule->requires_approval]);

        return back()->with('success', "Gate approval aturan '{$rule->name}' kini " . ($rule->requires_approval ? 'WAJIB APPROVAL (Approve = Langsung Kirim)' : 'LANGSUNG KIRIM OTOMATIS') . '.');
    }

    public function approveAutomationLog(Request $request, string $id)
    {
        $log = EmailAutomationLog::findOrFail($id);
        $updated = $this->automationService->approvePendingLog($request->user(), $log);

        return back()->with(
            $updated->status === 'SENT' ? 'success' : 'error',
            $updated->status === 'SENT'
                ? "Email otomasi berhasil disetujui dan langsung dikirim ke {$updated->recipient}."
                : "Gagal mengirim email otomasi: {$updated->error_message}"
        );
    }

    public function rejectAutomationLog(Request $request, string $id)
    {
        $log = EmailAutomationLog::findOrFail($id);
        $this->automationService->rejectPendingLog($request->user(), $log, $request->input('reason'));

        return back()->with('success', 'Antrian pengiriman email ditolak dan dibatalkan.');
    }

    public function updateAutomation(Request $request, string $id)
    {
        $rule = EmailAutomationRule::findOrFail($id);
        $validated = $request->validate([
            'name' => 'required|string|max:190',
            'source_module' => 'required|string|max:50',
            'trigger_event' => 'required|string|max:100',
            'email_account_id' => 'required|uuid|exists:email_accounts,id',
            'template_id' => 'required|uuid|exists:document_templates,id',
            'recipient_mode' => 'required|string|in:entity_contact,custom',
            'custom_recipients' => 'nullable|string',
            'rate_limit_per_hour' => 'nullable|integer|min:1|max:500',
            'requires_approval' => 'nullable|boolean',
        ]);

        $rule->update([
            'name' => $validated['name'],
            'source_module' => $validated['source_module'],
            'trigger_event' => $validated['trigger_event'],
            'email_account_id' => $validated['email_account_id'],
            'template_id' => $validated['template_id'],
            'recipient_mode' => $validated['recipient_mode'],
            'custom_recipients' => $this->centerService->normalizeEmailList($validated['custom_recipients'] ?? ''),
            'rate_limit_per_hour' => (int) ($validated['rate_limit_per_hour'] ?? $rule->rate_limit_per_hour),
            'requires_approval' => $request->boolean('requires_approval', $rule->requires_approval),
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $rule->fresh()]);
        }

        return back()->with('success', "Rule otomasi '{$rule->name}' diperbarui.");
    }

    public function destroyAutomation(string $id)
    {
        $rule = EmailAutomationRule::findOrFail($id);
        $rule->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Rule otomasi dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Rule otomasi '{$rule->name}' dipindahkan ke Recycle Bin.");
    }
}

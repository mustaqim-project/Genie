<?php

namespace App\Console\Commands;

use App\Models\EmailAccount;
use App\Services\Email\EmailAccountService;
use App\Services\Email\EmailCenterService;
use Illuminate\Console\Command;

class SyncEmailImapCommand extends Command
{
    protected $signature = 'email:sync-imap {--account= : Optional single account code (finance, document, traffic, hrm, do)} {--limit=25 : Max recent messages per folder}';

    protected $description = 'Synchronize inbound IMAP mailboxes cleanly across the 5 isolated departmental email accounts';

    public function handle(EmailAccountService $accountService, EmailCenterService $centerService): int
    {
        $accountService->ensureDefaultAccounts();
        $code = $this->option('account');
        $limit = max(1, min(100, (int) $this->option('limit')));

        $query = EmailAccount::where('is_active', true)->where('is_imap_enabled', true);
        if (!empty($code)) {
            $query->where('code', strtolower((string) $code));
        }

        $accounts = $query->get();
        if ($accounts->isEmpty()) {
            $this->info('Tidak ada akun email aktif dengan IMAP diaktifkan.');

            return self::SUCCESS;
        }

        foreach ($accounts as $acc) {
            $res = $centerService->syncImapInbox($acc, $limit);
            $this->line("[{$acc->code}] " . ($res['message'] ?? 'Selesai'));
        }

        return self::SUCCESS;
    }
}

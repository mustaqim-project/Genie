<?php

namespace App\Console\Commands;

use App\Models\EmailMessage;
use App\Services\Email\EmailCenterService;
use Illuminate\Console\Command;

class DispatchScheduledEmailsCommand extends Command
{
    protected $signature = 'email:dispatch-scheduled';
    protected $description = 'Kirim seluruh email terjadwal (QUEUED) yang telah memasuki waktu scheduled_at';

    public function handle(EmailCenterService $centerService): int
    {
        $due = EmailMessage::with('account')
            ->where('status', 'QUEUED')
            ->whereNotNull('scheduled_at')
            ->where('scheduled_at', '<=', now())
            ->get();

        $sent = 0;
        $failed = 0;

        foreach ($due as $msg) {
            if (!$msg->account || !$msg->account->is_active) {
                continue;
            }
            try {
                $centerService->dispatchScheduledMessage($msg);
                $sent++;
            } catch (\Throwable $e) {
                $failed++;
                $msg->update([
                    'status' => 'FAILED',
                    'error_message' => $e->getMessage(),
                ]);
            }
        }

        $this->info("Scheduled emails dispatched: {$sent} sent, {$failed} failed.");
        return self::SUCCESS;
    }
}

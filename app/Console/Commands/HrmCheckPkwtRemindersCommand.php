<?php

namespace App\Console\Commands;

use App\Models\EmploymentContract;
use App\Models\ErpNotification;
use App\Models\User;
use Illuminate\Console\Command;

class HrmCheckPkwtRemindersCommand extends Command
{
    protected $signature = 'hrm:check-pkwt-reminders {--days=14}';
    protected $description = 'Periksa kontrak PKWT pegawai yang mendekati jatuh tempo H-14 dan kirim notifikasi HR';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $expiring = EmploymentContract::with('employee')->expiringSoon($days)->get();

        $this->info("Ditemukan {$expiring->count()} kontrak PKWT berakhir dalam H-{$days}.");
        foreach ($expiring as $c) {
            $this->line("- {$c->number} ({$c->employee?->full_name}): {$c->end_date?->format('Y-m-d')}");
        }

        if ($expiring->isNotEmpty()) {
            $hrUsers = User::where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->whereIn('code', ['R-HR', 'R-OWN']))
                ->get();

            foreach ($hrUsers as $hrUser) {
                $alreadyNotified = ErpNotification::where('user_id', $hrUser->id)
                    ->where('type', 'PKWT_H14_REMINDER')
                    ->whereDate('created_at', now()->toDateString())
                    ->exists();

                if (!$alreadyNotified) {
                    ErpNotification::create([
                        'user_id' => $hrUser->id,
                        'type' => 'PKWT_H14_REMINDER',
                        'title' => "Reminder PKWT H-{$days}: {$expiring->count()} Kontrak Segera Berakhir",
                        'message' => $expiring->map(fn ($c) => ($c->employee?->full_name ?? '-') . " ({$c->number} s/d " . ($c->end_date?->format('d/m/Y') ?? '-') . ')')->implode(', '),
                        'link' => '/hrm/ops',
                    ]);
                }
            }
        }

        return self::SUCCESS;
    }
}

<?php

namespace App\Console\Commands;

use App\Models\EmploymentContract;
use Illuminate\Console\Command;

class HrmCheckPkwtRemindersCommand extends Command
{
    protected $signature = 'hrm:check-pkwt-reminders {--days=14}';
    protected $description = 'Periksa kontrak PKWT pegawai yang mendekati jatuh tempo H-14';

    public function handle(): int
    {
        $days = (int) $this->option('days');
        $expiring = EmploymentContract::with('employee')->expiringSoon($days)->get();

        $this->info("Ditemukan {$expiring->count()} kontrak PKWT berakhir dalam H-{$days}.");
        foreach ($expiring as $c) {
            $this->line("- {$c->number} ({$c->employee?->full_name}): {$c->end_date?->format('Y-m-d')}");
        }

        return self::SUCCESS;
    }
}

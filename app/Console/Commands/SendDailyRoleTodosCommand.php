<?php

namespace App\Console\Commands;

use App\Services\Todo\DailyRoleTodoService;
use Illuminate\Console\Command;

class SendDailyRoleTodosCommand extends Command
{
    /**
     * The name and signature of the console command.
     */
    protected $signature = 'todos:send-daily-briefing
        {--role= : Filter kode role tertentu (contoh: R-FIN, R-FLD, R-TRF)}
        {--user= : Filter user ID atau email tertentu}
        {--dry-run : Simulasi tanpa menyimpan To-Do atau mengirim Email/WhatsApp}
        {--force : Kirim ulang meskipun briefing hari ini sudah dikirim}';

    /**
     * The console command description.
     */
    protected $description = 'Otomatis membuat dan mengirimkan To-Do List kegiatan harian pukul 07:00 WIB ke setiap user sesuai job desk role akses.';

    public function handle(DailyRoleTodoService $service): int
    {
        $role = $this->option('role');
        $user = $this->option('user');
        $dryRun = (bool) $this->option('dry-run');
        $force = (bool) $this->option('force');

        $this->info('Menjalankan automasi Daily Role To-Do Briefing (07:00 WIB)...');

        $result = $service->dispatchForAllUsers(
            roleFilter: is_string($role) && $role !== '' ? $role : null,
            userFilter: is_string($user) && $user !== '' ? $user : null,
            dryRun: $dryRun,
            force: $force,
        );

        foreach ($result['details'] as $detail) {
            $roles = implode(',', $detail['roles'] ?? []);
            if ($detail['status'] === 'skipped') {
                $this->line(" - [SKIP] {$detail['name']} ({$roles}): {$detail['reason']}");
            } elseif ($detail['status'] === 'dry_run') {
                $this->line(" - [DRY-RUN] {$detail['name']} ({$roles}) -> {$detail['tasks_count']} tugas [Prioritas: {$detail['priority']}]");
            } else {
                $emailFlag = $detail['email_sent'] ? 'Email:OK' : 'Email:-';
                $waFlag = $detail['whatsapp_sent'] ? 'WA:OK' : 'WA:-';
                $this->info(" - [SENT] {$detail['name']} ({$roles}) -> {$detail['tasks_count']} tugas [{$emailFlag}, {$waFlag}]");
            }
        }

        $this->newLine();
        $this->info("Selesai: {$result['sent']} dikirim, {$result['skipped']} dilewati, {$result['todos_created']} kartu To-Do dibuat, {$result['emails_sent']} email terkirim, {$result['whatsapp_sent']} WhatsApp terkirim.");

        return self::SUCCESS;
    }
}

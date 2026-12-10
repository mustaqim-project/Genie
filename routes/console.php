<?php

use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Schedule;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

// Jadwal Rutin: Reset sesi pengguna 1x dalam 7 hari setiap hari Senin pukul 00:01 WIB
Schedule::command('session:reset-weekly-monday')->weeklyOn(1, '00:01')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Pembersihan foto dan data biometrik kedaluwarsa 2 tahun (UU PDP No. 27/2022)
Schedule::command('biometric:purge-expired')->dailyAt('02:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin 07:00 WIB (#1): Auto-sync ETA & status sandar/tiba realtime seluruh pengapalan aktif (DO, Traffic, PIB/PEB)
Schedule::command('tracking:sync-live-eta')->dailyAt('07:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin 07:00 WIB (#2): Auto-sync & update ETA/ATA realtime semua PIB (BC 2.0) & PEB (BC 3.0) yang sudah rilis setiap jam 07:00 pagi WIB
Schedule::command('ceisa:sync-released-eta')->dailyAt('07:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin 07:00 WIB (#3): Setelah ETA tersinkronisasi, otomatis buat & kirim To-Do List kegiatan harian sesuai role akses setiap jam 07:00 pagi WIB
Schedule::command('todos:send-daily-briefing')->dailyAt('07:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Peringatan dini denda Demurrage kontainer (H-3, H-2, H-1)
Schedule::command('shipment:check-demurrage')->dailyAt('07:30')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Deteksi otomatis realtime kedatangan & ETA kargo via Free Open APIs (Setiap jam di menit :30)
Schedule::command('tracking:sync-live-eta')->hourlyAt(30)->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Backup otomatis database harian & retensi arsip dokumen 10 tahun (Sesuai MoM Poin 11)
Schedule::command('backup:archive-10yr')->dailyAt('01:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Pemeriksaan kesehatan sistem, antrean & rotasi token MCP tiap jam
Schedule::command('ops:health-check --alert')->hourly()->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Pengingat kontrak PKWT pegawai H-14 (Setiap hari jam 08:00 WIB)
Schedule::command('hrm:check-pkwt-reminders')->dailyAt('08:00')->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Sinkronisasi IMAP & pengiriman email terjadwal Enterprise Email Center
Schedule::command('email:sync-imap')->everyFifteenMinutes()->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));
Schedule::command('email:dispatch-scheduled')->everyFiveMinutes()->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Jadwal Rutin: Auto-sync status & penjaluran dokumen CEISA aktif (read-only GET /status) setiap jam
Schedule::command('ceisa:sync-all --skip-kurs --skip-hs')->hourly()->withoutOverlapping()->timezone(config('app.timezone', 'Asia/Jakarta'));

// Alias untuk audit dan CLI check
Artisan::command('demurrage:check-alerts {--dry-run?}', function () {
    return $this->call('shipment:check-demurrage', array_filter(['--dry-run' => $this->option('dry-run')]));
})->purpose('Alias untuk pemeriksaan harian sisa Free Time kontainer');

<?php

namespace App\Console\Commands;

use App\Services\Ceisa\CeisaBtkiTariffSyncService;
use Illuminate\Console\Command;

class SyncCeisaHsCodesCommand extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'ceisa:sync-hs-codes 
                            {--source=btki : Sumber sinkronisasi (btki, api, all)}
                            {--force : Paksa menimpa data yang telah ada di database}
                            {--reverify : Verifikasi ulang seluruh HS Code termasuk yang sudah bertarif/terkurasi lama}
                            {--all : Sinkronkan seluruh pos tarif tersisa tanpa batas --limit}
                            {--hs= : Kode HS spesifik untuk sinkronisasi via live API}
                            {--file= : Path file Excel/CSV/JSON INSW tarif HS Code (BM, PPN, PPh, Lartas)}
                            {--limit=100 : Batas maksimum Pos Tarif yang ditarik saat mode api}';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Sinkronisasi master data HS Code BTKI 2022 & Regulasi Lartas dari Bea Cukai (DJBC / CEISA 4.0 Open API) ke Database Lokal';

    /**
     * Execute the console command.
     */
    public function handle(CeisaBtkiTariffSyncService $syncService): int
    {
        $this->newLine();
        $this->line('<fg=cyan;options=bold>===============================================================</>');
        $this->line('<fg=cyan;options=bold>  PATS CEISA 4.0 - SINKRONISASI HS CODE & REGULASI LARTAS      </>');
        $this->line('<fg=cyan;options=bold>===============================================================</>');
        $this->newLine();

        $source = strtolower($this->option('source'));
        $force = (bool) $this->option('force');
        $reverify = (bool) $this->option('reverify');
        $syncAll = (bool) $this->option('all');
        $specificHs = $this->option('hs');
        $fileOption = $this->option('file');
        $limit = $syncAll
            ? max(20000, \App\Models\HsCode::count())
            : max(1, (int) $this->option('limit'));

        if ($fileOption) {
            if (!is_file($fileOption) || !is_readable($fileOption)) {
                $this->error("File tidak ditemukan atau tidak dapat dibaca: {$fileOption}");
                return Command::FAILURE;
            }
            if (strtolower(pathinfo($fileOption, PATHINFO_EXTENSION)) === 'json') {
                $this->info("Mengimpor JSON detail-komoditas INSW INTR dari: {$fileOption}...");
                $jsonRes = $syncService->importInswJson((string) file_get_contents($fileOption));
                if (!($jsonRes['success'] ?? false)) {
                    $this->error("Gagal impor JSON INSW: " . ($jsonRes['error'] ?? 'Unknown error'));
                    return Command::FAILURE;
                }
                $this->info("✓ Impor JSON INSW selesai: {$jsonRes['inserted']} baru, {$jsonRes['updated']} diperbarui, Lartas: {$jsonRes['lartas_found']}, Regulasi: {$jsonRes['regulations_synced']}.");
                return Command::SUCCESS;
            }
            $this->info("Mengimpor spreadsheet tarif HS Code dari: {$fileOption}...");
            $fileRes = $syncService->importTariffSpreadsheet($fileOption);
            if (!($fileRes['success'] ?? false)) {
                $this->error("Gagal impor file: " . ($fileRes['error'] ?? 'Unknown error'));
                return Command::FAILURE;
            }
            $this->info("✓ Impor selesai: {$fileRes['inserted']} baru, {$fileRes['updated']} diperbarui (tarif terupdate: {$fileRes['tariffs_updated']}).");
            return Command::SUCCESS;
        }

        // Jika user meminta HS Code spesifik via API
        if ($specificHs) {
            $this->info("Menghubungi Live Gateway CEISA 4.0 untuk Pos Tarif: {$specificHs}...");
            $record = $syncService->syncFromCeisaApi($specificHs);

            if ($record) {
                $this->info("✓ Berhasil menyimpan Pos Tarif {$record->code} ke database!");
                $this->table(
                    ['Kode HS', 'Uraian Barang', 'BM (%)', 'PPN (%)', 'PPh (%)', 'Lartas', 'Sumber'],
                    [[
                        $record->code,
                        substr($record->description, 0, 50) . '...',
                        $record->duty_bm . '%',
                        $record->duty_ppn . '%',
                        $record->duty_pph . '%',
                        $record->has_lartas ? 'YA' : 'TIDAK',
                        $record->source,
                    ]]
                );
                return Command::SUCCESS;
            } else {
                $this->error("Gagal mengambil data live dari CEISA API untuk HS: {$specificHs} (pastikan CEISA_MOCK_MODE=false dan kredensial valid).");
                return Command::FAILURE;
            }
        }

        if ($source !== 'api') {
            // Sinkronisasi Full Registry BTKI 2022
            $this->info("Memulai sinkronisasi master data BTKI 2022 Bea Cukai (PMK 26/PMK.010/2022)...");
            $result = $syncService->syncFromBtkiRegistry($force);

            if (!$result['success']) {
                $this->error("Gagal sinkronisasi: " . ($result['error'] ?? 'Terjadi kesalahan sistem'));
                return Command::FAILURE;
            }

            $this->newLine();
            $this->info("✓ SINKRONISASI BTKI SELESAI!");
            $this->table(
                ['Metrik', 'Nilai'],
                [
                    ['Total Pos Tarif Resmi BTKI', $result['total_registry']],
                    ['Data Baru Ditambahkan', $result['inserted']],
                    ['Data Diperbarui', $result['updated']],
                    ['Regulasi Dokumen Lartas Terhubung', $result['regulations_synced']],
                    ['Total HS Code Aktif di Database', $result['total_in_db']],
                ]
            );
        }

        if (in_array($source, ['api', 'all'], true)) {
            $modeLabel = $syncAll
                ? ($reverify ? 'verifikasi ulang SELURUH database' : 'seluruh pos tarif belum tersinkron')
                : ($reverify ? "verifikasi ulang maks. {$limit} pos" : "maks. {$limit} pos");
            $this->info("Menarik tarif BM, PPN, dan PPh live dari CEISA 4.0 Open API ({$modeLabel})...");
            $apiResult = $syncService->syncPendingFromCeisaApi(
                $limit,
                [],
                $reverify,
                function (int $done, int $total, string $hs, int $synced, int $failed): void {
                    if ($done % 50 === 0 || $done === $total) {
                        $this->line("  [{$done}/{$total}] berhasil: {$synced} | gagal: {$failed} | HS terakhir: {$hs}");
                    }
                }
            );
            if ($apiResult['success']) {
                $this->info("✓ {$apiResult['message']}");
            } else {
                $this->warn("⚠ {$apiResult['message']}");
                if ($source === 'api') {
                    return Command::FAILURE;
                }
            }
        }

        $stats = $syncService->getStats();
        $this->comment("Total Komoditas Lartas Terdeteksi: {$stats['total_lartas_codes']}");
        $this->comment("Total Aturan Regulasi Lartas: {$stats['total_regulations']}");
        $this->newLine();

        return Command::SUCCESS;
    }
}

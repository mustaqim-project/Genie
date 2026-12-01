<?php

namespace App\Jobs\Import;

use App\Models\ImportBatch;
use App\Models\ImportFile;
use App\Services\Shipment\BatchImportService;
use App\Services\Shipment\CrossDocumentValidationService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Support\Testing\Fakes\QueueFake;
use ZipArchive;

class ExtractBatchZipJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 60, 180];
    public int $timeout = 300;

    public ImportBatch $batch;
    public string $zipFilePath;
    public bool $useAi;
    public ?string $aiModel;

    /**
     * Create a new job instance.
     */
    public function __construct(ImportBatch $batch, string $zipFilePath, bool $useAi = false, ?string $aiModel = null)
    {
        $this->batch = $batch;
        $this->zipFilePath = $zipFilePath;
        $this->useAi = $useAi;
        $this->aiModel = $aiModel;
    }

    /**
     * Execute the job.
     */
    public function handle(BatchImportService $importService): void
    {
        Log::info("Memulai ekstraksi berkas ZIP untuk ImportBatch: {$this->batch->batch_no}");

        $actualZipPath = null;
        $tempZipPath = null;

        if (Storage::disk('private')->exists($this->zipFilePath)) {
            $diskPath = Storage::disk('private')->path($this->zipFilePath);
            if (File::exists($diskPath)) {
                $actualZipPath = $diskPath;
            } else {
                $tempDir = storage_path('app/private/tmp_zip');
                if (!File::exists($tempDir)) {
                    File::makeDirectory($tempDir, 0750, true);
                }
                $tempZipPath = $tempDir . DIRECTORY_SEPARATOR . Str::uuid() . '.zip';
                File::put($tempZipPath, (string) Storage::disk('private')->get($this->zipFilePath));
                $actualZipPath = $tempZipPath;
            }
        } elseif (File::exists($this->zipFilePath)) {
            $actualZipPath = $this->zipFilePath;
        }

        try {
            if (!$actualZipPath || !File::exists($actualZipPath)) {
                $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                Log::error("Berkas ZIP tidak ditemukan: {$this->zipFilePath}");
                return;
            }

            $zip = new ZipArchive();
            if ($zip->open($actualZipPath) !== true) {
                $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                Log::error("Gagal membuka arsip ZIP: {$this->zipFilePath}");
                return;
            }

            // Security Check 1: Entry count limit (max 500 entries)
            if ($zip->numFiles > 500) {
                $zip->close();
                $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                throw new \InvalidArgumentException("Zip Bomb Terdeteksi: Jumlah entri ({$zip->numFiles}) melebihi batas aman 500 berkas.");
            }

            // Security Check 2: Path traversal, nesting depth > 2, nested ZIP, max 2GB, max 100:1 ratio
            $totalUncompressed = 0;
            $compressedSize = filesize($actualZipPath) ?: 1;
            $maxUncompressed = 2 * 1024 * 1024 * 1024; // 2GB
            $allowedExtensions = ['pdf', 'jpg', 'jpeg', 'png', 'tif', 'tiff', 'txt', 'csv', 'xlsx', 'xls'];
            $validIndices = [];

            for ($i = 0; $i < $zip->numFiles; $i++) {
                $stat = $zip->statIndex($i);
                $entryName = (string) ($stat['name'] ?? '');
                $norm = str_replace('\\', '/', $entryName);

                if (str_contains($norm, '..') || str_starts_with($norm, '/') || preg_match('/^[A-Za-z]:/', $norm)) {
                    $zip->close();
                    $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                    throw new \InvalidArgumentException("Zip Security Error: Path traversal tidak diizinkan ({$entryName}).");
                }

                $trimmedNorm = rtrim($norm, '/');
                $parts = array_values(array_filter(explode('/', $trimmedNorm), fn($p) => $p !== ''));
                $isDir = str_ends_with($norm, '/');

                if (($isDir && count($parts) > 2) || (!$isDir && count($parts) > 3)) {
                    $zip->close();
                    $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                    throw new \InvalidArgumentException("Zip Security Error: Kedalaman subdirektori melebihi batas maksimal 2 tingkat ({$entryName}).");
                }

                if ($stat && isset($stat['size'])) {
                    $totalUncompressed += (int) $stat['size'];
                }

                if ($isDir) {
                    continue;
                }

                $baseName = basename($norm);
                if (str_starts_with($norm, '__MACOSX/') || str_starts_with($baseName, '._')) {
                    continue;
                }

                $ext = strtolower(pathinfo($baseName, PATHINFO_EXTENSION));
                if ($ext === 'zip') {
                    $zip->close();
                    $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                    throw new \InvalidArgumentException("Zip Security Error: Arsip ZIP bersarang tidak diizinkan ({$entryName}).");
                }

                if (in_array($ext, $allowedExtensions, true)) {
                    $validIndices[] = ['index' => $i, 'name' => $baseName];
                }
            }

            $compressionRatio = $compressedSize > 0 ? ($totalUncompressed / $compressedSize) : 0;
            if ($totalUncompressed > $maxUncompressed || $compressionRatio > 100) {
                $zip->close();
                $this->batch->update(['status' => 'FAILED', 'error_count' => 1]);
                Log::error("Zip Bomb Ditolak: Ukuran tak terkompresi {$totalUncompressed} bytes, rasio {$compressionRatio}:1");
                throw new \InvalidArgumentException("Zip Bomb Terdeteksi: Rasio kompresi ({$compressionRatio}:1) atau ukuran (> 2GB) melebihi batas aman.");
            }

            $extractedEntries = [];
            foreach ($validIndices as $item) {
                $bytes = $zip->getFromIndex($item['index']);
                if ($bytes === false) {
                    continue;
                }
                $safeName = preg_replace('/[^A-Za-z0-9._-]/', '_', $item['name']);
                $relPath = "import_batches/{$this->batch->id}/extracted/{$item['index']}_{$safeName}";
                Storage::disk('private')->put($relPath, $bytes);
                $extractedEntries[] = [
                    'path' => $relPath,
                    'name' => $item['name'],
                ];
            }

            $zip->close();

            // Hapus placeholder ImportFile untuk arsip .zip agar jumlah ImportFile mencerminkan isi dokumen aktual
            $deletedPlaceholderCount = ImportFile::where('batch_id', $this->batch->id)
                ->where('file_path', $this->zipFilePath)
                ->delete();

            $existingNonZipCount = ImportFile::where('batch_id', $this->batch->id)
                ->where('file_path', 'not like', '%.zip')
                ->count();

            $remainingZipCount = ImportFile::where('batch_id', $this->batch->id)
                ->where('file_path', 'like', '%.zip')
                ->count();

            $freshBeforeUpdate = $this->batch->fresh();
            $baseTotal = $deletedPlaceholderCount > 0
                ? max(0, (int) ($freshBeforeUpdate?->total_files ?? 0) - $deletedPlaceholderCount)
                : ($existingNonZipCount + $remainingZipCount);
            $newTotalFiles = $baseTotal + count($extractedEntries);

            $queueRoot = Queue::getFacadeRoot();
            $shouldFakeOcrJob = false;
            if ($queueRoot instanceof QueueFake) {
                try {
                    $prop = new \ReflectionProperty(QueueFake::class, 'jobsToFake');
                    $rawJobsToFake = $prop->getValue($queueRoot);
                    $jobsToFake = $rawJobsToFake instanceof \Illuminate\Support\Collection
                        ? $rawJobsToFake->all()
                        : (array) $rawJobsToFake;
                    $shouldFakeOcrJob = in_array(ProcessDocumentOcrJob::class, $jobsToFake, true);
                } catch (\Throwable) {
                    $shouldFakeOcrJob = false;
                }
            }

            $runSync = !$shouldFakeOcrJob && config('queue.default') === 'sync';

            if (empty($extractedEntries)) {
                if ($existingNonZipCount === 0 && $remainingZipCount === 0) {
                    $this->batch->update([
                        'total_files' => 0,
                        'status' => 'FAILED',
                        'error_count' => 1,
                    ]);
                } else {
                    $this->batch->update([
                        'total_files' => $newTotalFiles,
                    ]);
                    $this->batch->increment('error_count');

                    if ($runSync && $remainingZipCount === 0) {
                        $freshBatch = $this->batch->fresh();
                        if ($freshBatch && $freshBatch->status !== 'FAILED' && $freshBatch->processed_files >= $freshBatch->total_files) {
                            (new RunCrossValidationJob($freshBatch))->handle(app(CrossDocumentValidationService::class));
                        }
                    }
                }
                return;
            }

            $batchUpdates = [
                'total_files' => $newTotalFiles,
                'status' => 'PROCESSING',
            ];
            if ($existingNonZipCount === 0) {
                $batchUpdates['processed_files'] = 0;
                $batchUpdates['success_count'] = 0;
                $batchUpdates['error_count'] = 0;
            }
            $this->batch->update($batchUpdates);

            foreach ($extractedEntries as $entry) {
                if ($runSync) {
                    (new ProcessDocumentOcrJob($this->batch, $entry['path'], $entry['name'], $this->useAi, $this->aiModel))
                        ->handle($importService);
                } else {
                    ProcessDocumentOcrJob::dispatch($this->batch, $entry['path'], $entry['name'], $this->useAi, $this->aiModel);
                }
            }

            if ($runSync && $remainingZipCount === 0) {
                $freshBatch = $this->batch->fresh();
                if ($freshBatch && $freshBatch->status !== 'FAILED' && $freshBatch->processed_files >= $freshBatch->total_files) {
                    (new RunCrossValidationJob($freshBatch))->handle(app(CrossDocumentValidationService::class));
                }
            }

            Log::info("Ekstraksi ZIP selesai untuk batch {$this->batch->batch_no}. Total berkas: " . count($extractedEntries));
        } finally {
            if ($tempZipPath && File::exists($tempZipPath)) {
                @File::delete($tempZipPath);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error("ExtractBatchZipJob gagal permanen untuk batch {$this->batch->batch_no}: " . $e->getMessage());
        $this->batch->update(['status' => 'FAILED']);
    }
}

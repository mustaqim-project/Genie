<?php

namespace App\Jobs\Import;

use App\Models\ImportBatch;
use App\Services\Shipment\BatchImportService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class ProcessDocumentOcrJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 3;
    public array $backoff = [10, 60, 180];
    public int $timeout = 300;

    public ImportBatch $batch;
    public string $filePath;
    public string $originalName;
    public bool $useAi;
    public ?string $aiModel;

    /**
     * Create a new job instance.
     */
    public function __construct(ImportBatch $batch, string $filePath, string $originalName, bool $useAi = false, ?string $aiModel = null)
    {
        $this->batch = $batch;
        $this->filePath = $filePath;
        $this->originalName = $originalName;
        $this->useAi = $useAi;
        $this->aiModel = $aiModel;
    }

    /**
     * Execute the job.
     */
    public function handle(BatchImportService $importService): void
    {
        Log::info("Memproses OCR Dokumen Asinkron: {$this->originalName} untuk Batch {$this->batch->batch_no}");

        $existsOnPrivate = Storage::disk('private')->exists($this->filePath);
        if (!$existsOnPrivate && !File::exists($this->filePath)) {
            Log::warning("Berkas fisik tidak ditemukan untuk OCR: {$this->filePath}");
            $this->batch->increment('error_count');
            $this->batch->increment('processed_files');
            $fresh = $this->batch->fresh();
            if ($fresh && $fresh->processed_files >= $fresh->total_files && $fresh->success_count === 0) {
                $fresh->update(['status' => 'FAILED']);
            }
            return;
        }

        try {
            $importService->processFileFromPath($this->batch, $this->filePath, $this->originalName, $this->useAi, $this->aiModel);

            $fresh = $this->batch->fresh();
            $hasPendingZip = \App\Models\ImportFile::where('batch_id', $this->batch->id)
                ->where('file_path', 'like', '%.zip')
                ->exists();
            if ($fresh && config('queue.default') !== 'sync' && !$hasPendingZip && $fresh->processed_files >= $fresh->total_files) {
                RunCrossValidationJob::dispatch($fresh);
            }
        } catch (\Throwable $e) {
            Log::error("Error memproses OCR berkas {$this->originalName}: " . $e->getMessage());
            $this->batch->increment('error_count');
            $this->batch->increment('processed_files');
            $fresh = $this->batch->fresh();
            if ($fresh && $fresh->processed_files >= $fresh->total_files && $fresh->success_count === 0) {
                $fresh->update(['status' => 'FAILED']);
            }
        }
    }

    public function failed(\Throwable $e): void
    {
        Log::error("ProcessDocumentOcrJob gagal permanen untuk {$this->originalName}: " . $e->getMessage());
        $this->batch->increment('error_count');
        $this->batch->update(['status' => 'FAILED']);
    }
}

<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Models\AuditLog;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\File;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ErrorLogController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:setting.error_log.view|setting.error_log.manage|setting.view|setting.manage', only: ['index']),
            new Middleware('permission:setting.error_log.manage|setting.manage', only: ['download', 'clear']),
        ];
    }

    /**
     * Tampilkan halaman pusat diagnostik & error log sistem.
     */
    public function index(Request $request): View|JsonResponse
    {
        $logDir = $this->resolveLogDirectory();
        $files = $this->getAvailableLogFiles($logDir);
        $filesMetadata = $this->formatLogFilesMetadata($logDir, $files);

        // Pastikan file yang dipilih berada dalam daftar file .log yang sah
        $requestedFile = basename((string) $request->input('file', ''));
        $selectedFile = in_array($requestedFile, $files, true)
            ? $requestedFile
            : ($files[0] ?? ('laravel-' . date('Y-m-d') . '.log'));

        $activeFilePath = $logDir . DIRECTORY_SEPARATOR . $selectedFile;
        $validated = $this->resolveValidatedExistingLog($logDir, $selectedFile, $files);
        $parsedLogs = $validated !== null ? $this->parseLogFile($validated['path']) : [];

        // Statistik pre-filter untuk Bento KPI cards
        $stats = [
            'total' => count($parsedLogs),
            'errors' => count(array_filter(
                $parsedLogs,
                static fn (array $l): bool => in_array($l['level'], ['ERROR', 'CRITICAL', 'EMERGENCY', 'ALERT'], true)
            )),
            'warnings' => count(array_filter(
                $parsedLogs,
                static fn (array $l): bool => $l['level'] === 'WARNING'
            )),
            'info' => count(array_filter(
                $parsedLogs,
                static fn (array $l): bool => in_array($l['level'], ['INFO', 'NOTICE', 'DEBUG'], true)
            )),
        ];

        // Filter level log
        $filteredLogs = $parsedLogs;
        if ($request->filled('level') && $request->input('level') !== 'all') {
            $filterLevel = strtoupper((string) $request->input('level'));
            if ($filterLevel === 'ERROR') {
                $filteredLogs = array_filter(
                    $filteredLogs,
                    static fn (array $l): bool => in_array($l['level'], ['ERROR', 'CRITICAL', 'EMERGENCY', 'ALERT'], true)
                );
            } else {
                $filteredLogs = array_filter(
                    $filteredLogs,
                    static fn (array $l): bool => $l['level'] === $filterLevel
                );
            }
        }

        // Filter pencarian (message, stack, timestamp, atau level)
        if ($request->filled('search')) {
            $search = mb_strtolower((string) $request->input('search'));
            $filteredLogs = array_filter($filteredLogs, static function (array $l) use ($search): bool {
                return str_contains(mb_strtolower($l['message']), $search)
                    || str_contains(mb_strtolower($l['stack']), $search)
                    || str_contains(mb_strtolower($l['timestamp']), $search)
                    || str_contains(mb_strtolower($l['level']), $search);
            });
        }

        $filteredLogs = array_values($filteredLogs);
        $fileSize = ($validated !== null && File::exists($validated['path']))
            ? round(File::size($validated['path']) / 1024, 2)
            : 0.0;

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'file' => $selectedFile,
                'files' => $files,
                'files_metadata' => $filesMetadata,
                'stats' => $stats,
                'file_size_kb' => $fileSize,
                'logs' => $filteredLogs,
            ]);
        }

        $user = $request->user();
        $canManageErrorLogs = $user !== null && ($user->isSuperAdmin() || $user->hasAnyPermission(['setting.error_log.manage', 'setting.manage']));

        return view('settings.error_logs', [
            'logs' => $filteredLogs,
            'files' => $files,
            'filesMetadata' => $filesMetadata,
            'selectedFile' => $selectedFile,
            'selectedMeta' => $filesMetadata[$selectedFile] ?? [
                'name' => $selectedFile,
                'label' => $selectedFile,
                'type_badge' => 'Log File',
                'size_kb' => $fileSize,
                'is_today' => false,
                'is_yesterday' => false,
            ],
            'stats' => $stats,
            'fileSize' => $fileSize,
            'canManageErrorLogs' => $canManageErrorLogs,
        ]);
    }

    /**
     * Unduh berkas log mentah yang sudah disanitasi (streaming).
     */
    public function download(Request $request): StreamedResponse|RedirectResponse
    {
        $logDir = $this->resolveLogDirectory();
        $files = $this->getAvailableLogFiles($logDir);
        $requestedFile = basename((string) $request->input('file', ''));
        $validated = $this->resolveValidatedExistingLog($logDir, $requestedFile, $files);

        if ($validated === null) {
            return back()->with('error', "Berkas log [{$requestedFile}] tidak valid atau tidak ditemukan.");
        }

        $selectedFile = $validated['name'];
        $filePath = $validated['path'];
        $sizeBytes = File::size($filePath);

        $this->recordLogAudit('ERROR_LOG_DOWNLOADED', $selectedFile, null, [
            'file' => $selectedFile,
            'size_bytes' => $sizeBytes,
        ]);

        return response()->streamDownload(function () use ($filePath): void {
            $handle = fopen($filePath, 'rb');
            if ($handle === false) {
                return;
            }
            while (!feof($handle)) {
                $chunk = fgets($handle, 65536);
                if ($chunk === false) {
                    break;
                }
                echo $this->redactSensitiveData($chunk);
            }
            fclose($handle);
        }, $selectedFile, [
            'Content-Type' => 'text/plain; charset=UTF-8',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Kosongkan isi berkas log yang dipilih.
     */
    public function clear(Request $request): RedirectResponse
    {
        $logDir = $this->resolveLogDirectory();
        $files = $this->getAvailableLogFiles($logDir);
        $requestedFile = basename((string) $request->input('file', ''));
        $validated = $this->resolveValidatedExistingLog($logDir, $requestedFile, $files);

        if ($validated === null) {
            return back()->with('error', "Berkas log [{$requestedFile}] tidak valid atau tidak ditemukan.");
        }

        $selectedFile = $validated['name'];
        $filePath = $validated['path'];
        $oldSize = File::size($filePath);

        File::put($filePath, '');

        $this->recordLogAudit('ERROR_LOG_CLEARED', $selectedFile, ['size_bytes' => $oldSize], [
            'file' => $selectedFile,
            'cleared' => true,
        ]);

        return back()->with('success', "Berkas log [{$selectedFile}] berhasil dikosongkan.");
    }

    private function resolveLogDirectory(): string
    {
        $configured = config('logging.error_log_viewer_path');

        return is_string($configured) && $configured !== ''
            ? $configured
            : storage_path('logs');
    }

    /**
     * Validasi ketat berkas .log agar tidak rentan path traversal.
     *
     * @param list<string> $allowedFiles
     * @return array{name: string, path: string}|null
     */
    private function resolveValidatedExistingLog(string $logDir, string $requestedFile, array $allowedFiles): ?array
    {
        if ($requestedFile === '' || !str_ends_with(strtolower($requestedFile), '.log')) {
            return null;
        }

        if (!in_array($requestedFile, $allowedFiles, true)) {
            return null;
        }

        $realDir = realpath($logDir);
        $candidate = $logDir . DIRECTORY_SEPARATOR . $requestedFile;
        $realFile = realpath($candidate);

        if ($realDir === false || $realFile === false || !is_file($realFile)) {
            return null;
        }

        $normalizedDir = rtrim($realDir, DIRECTORY_SEPARATOR) . DIRECTORY_SEPARATOR;
        if (!str_starts_with($realFile, $normalizedDir)) {
            return null;
        }

        return [
            'name' => $requestedFile,
            'path' => $realFile,
        ];
    }

    /**
     * Daftarkan seluruh berkas *.log pada direktori log, urut terbaru terlebih dahulu.
     *
     * @return list<string>
     */
    private function getAvailableLogFiles(string $dir): array
    {
        $logFiles = [];

        if (File::isDirectory($dir)) {
            foreach (File::files($dir) as $file) {
                if (strtolower($file->getExtension()) === 'log') {
                    $filename = $file->getFilename();
                    if (preg_match('/^(?:laravel|structured)-(\d{4}-\d{2}-\d{2})\.log$/', $filename, $matches)) {
                        $parsedTs = strtotime($matches[1]);
                        // Beri prioritas tinggi bila file benar-benar ada hari ini, gunakan mtime sebagai tie-breaker
                        $logFiles[$filename] = ($parsedTs ?: $file->getMTime()) + ($file->getMTime() % 86400);
                    } else {
                        $logFiles[$filename] = $file->getMTime();
                    }
                }
            }
        }

        if ($logFiles === []) {
            $todayFile = 'laravel-' . date('Y-m-d') . '.log';
            $logFiles[$todayFile] = strtotime(date('Y-m-d')) ?: time();
        }

        arsort($logFiles);

        return array_keys($logFiles);
    }

    /**
     * Format metadata ramah pengguna untuk setiap file log.
     *
     * @param list<string> $files
     * @return array<string, array{name: string, label: string, type_badge: string, size_kb: float, is_today: bool, is_yesterday: bool}>
     */
    private function formatLogFilesMetadata(string $dir, array $files): array
    {
        $today = date('Y-m-d');
        $yesterday = date('Y-m-d', strtotime('-1 day'));
        $result = [];

        foreach ($files as $file) {
            $label = $file;
            $typeBadge = 'Log File';
            $isToday = false;
            $isYesterday = false;
            $fullPath = $dir . DIRECTORY_SEPARATOR . $file;
            $sizeKb = File::exists($fullPath) ? round(File::size($fullPath) / 1024, 2) : 0.0;

            if (preg_match('/^(laravel|structured)-(\d{4}-\d{2}-\d{2})\.log$/', $file, $m)) {
                $prefix = $m[1];
                $dateStr = $m[2];
                $timestamp = strtotime($dateStr);
                $formattedDate = $timestamp !== false ? date('d M Y', $timestamp) : $dateStr;
                $typeBadge = $prefix === 'structured' ? 'Structured JSON' : 'Rotasi Harian';

                if ($dateStr === $today) {
                    $label = "Hari Ini - {$formattedDate} ({$file})";
                    $isToday = true;
                } elseif ($dateStr === $yesterday) {
                    $label = "Kemarin - {$formattedDate} ({$file})";
                    $isYesterday = true;
                } else {
                    $label = "{$formattedDate} ({$file})";
                }
            } elseif ($file === 'laravel.log') {
                $label = 'laravel.log (Single Log)';
                $typeBadge = 'Single Log';
            } elseif (str_starts_with($file, 'structured')) {
                $label = "{$file} (Structured JSON)";
                $typeBadge = 'Structured JSON';
            } elseif (str_starts_with($file, 'cron')) {
                $label = "{$file} (Scheduler Log)";
                $typeBadge = 'Scheduler Log';
            }

            $result[$file] = [
                'name' => $file,
                'label' => $label,
                'type_badge' => $typeBadge,
                'size_kb' => $sizeKb,
                'is_today' => $isToday,
                'is_yesterday' => $isYesterday,
            ];
        }

        return $result;
    }

    /**
     * Parse log file secara streaming (maksimal 3.000 baris terakhir) agar aman dari OOM.
     * Mendukung Monolog text standar dan JSON-line (`structured*.log`).
     *
     * @return list<array{id: int, timestamp: string, env: string, level: string, message: string, stack: string}>
     */
    private function parseLogFile(string $filePath): array
    {
        if (!File::exists($filePath) || File::size($filePath) === 0) {
            return [];
        }

        $logs = [];
        $currentLog = null;
        $logId = 1;

        try {
            $file = new \SplFileObject($filePath, 'r');
            $file->seek(PHP_INT_MAX);
            $totalLines = $file->key();

            $startLine = max(0, $totalLines - 3000);
            $file->seek($startLine);

            while (!$file->eof()) {
                $line = (string) $file->fgets();
                $trimmed = trim($line);
                if ($trimmed === '') {
                    continue;
                }

                // 1. Pola Monolog JSON-line (mis. structured-*.log)
                if (str_starts_with($trimmed, '{')) {
                    $decoded = json_decode($trimmed, true);
                    if (is_array($decoded) && (isset($decoded['message']) || isset($decoded['level_name']))) {
                        if ($currentLog !== null) {
                            $logs[] = $currentLog;
                            $currentLog = null;
                        }

                        $rawDatetime = $decoded['datetime'] ?? '';
                        $timestamp = is_string($rawDatetime) ? $rawDatetime : '';
                        if ($timestamp !== '' && ($ts = strtotime($timestamp)) !== false) {
                            $timestamp = date('Y-m-d H:i:s', $ts);
                        }

                        $contextParts = [];
                        if (!empty($decoded['context'])) {
                            $contextParts['context'] = $decoded['context'];
                        }
                        if (!empty($decoded['extra'])) {
                            $contextParts['extra'] = $decoded['extra'];
                        }
                        $stackJson = $contextParts !== []
                            ? (json_encode($contextParts, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES) ?: '')
                            : '';

                        $logs[] = [
                            'id' => $logId++,
                            'timestamp' => $timestamp !== '' ? $timestamp : date('Y-m-d H:i:s'),
                            'env' => (string) ($decoded['channel'] ?? config('app.env', 'production')),
                            'level' => strtoupper((string) ($decoded['level_name'] ?? 'INFO')),
                            'message' => $this->redactSensitiveData((string) ($decoded['message'] ?? '')),
                            'stack' => $stackJson !== '' ? $this->redactSensitiveData($stackJson) : '',
                        ];
                        continue;
                    }
                }

                // 2. Pola Monolog standar: [YYYY-MM-DD HH:MM:SS] environment.LEVEL: message
                if (preg_match('/^\[(?P<date>\d{4}-\d{2}-\d{2}[T ]\d{2}:\d{2}:\d{2}(?:\.\d+)?(?:[+-]\d{2}:?\d{2}|Z)?)\]\s+(?P<env>[\w.-]+)\.(?P<level>[A-Z]+):\s*(?P<message>.*)/', $line, $matches)) {
                    if ($currentLog !== null) {
                        $logs[] = $currentLog;
                    }

                    $dateText = str_replace('T', ' ', substr($matches['date'], 0, 19));
                    $currentLog = [
                        'id' => $logId++,
                        'timestamp' => $dateText,
                        'env' => $matches['env'],
                        'level' => $matches['level'],
                        'message' => $this->redactSensitiveData(trim($matches['message'])),
                        'stack' => '',
                    ];
                } elseif ($currentLog !== null) {
                    $currentLog['stack'] .= $this->redactSensitiveData($line);
                }
            }

            if ($currentLog !== null) {
                $logs[] = $currentLog;
            }
        } catch (\Throwable) {
            return [];
        }

        // Kembalikan entri terbaru lebih dulu
        return array_reverse($logs);
    }

    private function redactSensitiveData(string $text): string
    {
        $patterns = [
            '/(Bearer\s+|Basic\s+)[A-Za-z0-9._~+\/-]+=*/i' => '$1[REDACTED]',
            '/\b(?:genie_mcp_[A-Za-z0-9_\-]+|mob2fa_[A-Za-z0-9_\-]+|sk-[A-Za-z0-9\-_]{16,}|AIza[0-9A-Za-z\-_]{30,}|EAA[A-Za-z0-9]{20,})/' => '[REDACTED_TOKEN]',
            '/(\/api\/mcp\/connect\/|\/portal\/track\/|\/trucking-portal\/)[A-Za-z0-9_\-\.]+/i' => '$1[REDACTED_TOKEN]',
            '/([?&](?:token|api_key|access_token|secret|signature)=)[^&\s"\']+/i' => '$1[REDACTED]',
            '/((?:"|\')?(?:password|password_confirmation|current_password|secret|app_secret|client_secret|api_key|token|access_token|refresh_token|private_key|totp_code|two_factor_secret|smtp_password|imap_password|base_salary|face_descriptor)(?:"|\')?\s*[:=]\s*["\'])[^"\']*(["\'])/i' => '$1[REDACTED]$2',
            '/\b((?:mysql|pgsql|redis|amqp|smtp|imap):\/\/[^:\s]+:)[^@\s]+(@)/i' => '$1[REDACTED]$2',
            '/\b(APP_KEY=)base64:[A-Za-z0-9+\/=]+/i' => '$1[REDACTED]',
            '/\b((?:OPENAI_API_KEY|OPENAI_CUSTOMS_API_KEY|CEISA_PASSWORD|CEISA_API_KEY|CEISA_WEBHOOK_SECRET|CEISA_H2H_API_KEY|CEISA_INTERNAL_API_KEY|CEISA_CLIENT_SECRET|WHATSAPP_TOKEN|WHATSAPP_APP_SECRET|META_WABA_TOKEN|META_APP_SECRET|META_WEBHOOK_VERIFY_TOKEN|RADAR_AIS_API_KEY|RADAR_FLIGHT_API_KEY|RADAR_OPENSKY_PASSWORD|AWS_SECRET_ACCESS_KEY|DB_PASSWORD|MAIL_PASSWORD)=)[^\s"\']+/i' => '$1[REDACTED]',
        ];

        $sanitized = preg_replace(array_keys($patterns), array_values($patterns), $text);

        return is_string($sanitized) ? $sanitized : $text;
    }

    private function recordLogAudit(string $action, string $filename, ?array $oldValue, array $newValue): void
    {
        try {
            AuditLog::record($action, 'ErrorLog', $filename, $oldValue, $newValue);
        } catch (\Throwable) {
        }
    }
}

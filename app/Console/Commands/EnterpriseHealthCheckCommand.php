<?php

namespace App\Console\Commands;

use App\Models\AuditLog;
use App\Models\CeisaApiLog;
use App\Models\McpCredential;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;

class EnterpriseHealthCheckCommand extends Command
{
    protected $signature = 'ops:health-check {--json : Emit machine-readable JSON health report} {--alert : Log structured warnings/audit alerts when thresholds are exceeded}';

    protected $description = 'Enterprise operational health check: DB latency, queue backlog, failed jobs, CEISA error rate, 90-day MCP token rotation, and storage disk space';

    public function handle(): int
    {
        $dbStart = microtime(true);
        $dbOk = true;
        $dbError = null;
        try {
            DB::select('SELECT 1');
        } catch (\Throwable $e) {
            $dbOk = false;
            $dbError = $e->getMessage();
        }
        $dbLatencyMs = round((microtime(true) - $dbStart) * 1000, 2);

        $queuePending = ($dbOk && Schema::hasTable('jobs')) ? DB::table('jobs')->count() : 0;
        $failedJobs = ($dbOk && Schema::hasTable('failed_jobs')) ? DB::table('failed_jobs')->count() : 0;
        $failedThreshold = max(1, (int) config('security.failed_jobs_alert_threshold', 5));

        $ceisaTotal24h = 0;
        $ceisaErrors24h = 0;
        if ($dbOk && Schema::hasTable('ceisa_api_logs')) {
            $since = now()->subHours(24);
            $ceisaTotal24h = CeisaApiLog::where('created_at', '>=', $since)->count();
            $ceisaErrors24h = CeisaApiLog::where('created_at', '>=', $since)
                ->where(function ($q) {
                    $q->where('is_success', false)->orWhere('status_code', '>=', 500);
                })
                ->count();
        }
        $ceisaErrorRatePct = $ceisaTotal24h > 0 ? round(($ceisaErrors24h / $ceisaTotal24h) * 100, 2) : 0.0;

        $rotationDays = max(1, (int) config('security.mcp_rotation_days', 90));
        $mcpStaleTokensCount = ($dbOk && Schema::hasTable('mcp_credentials'))
            ? McpCredential::whereNull('revoked_at')
                ->where('created_at', '<=', now()->subDays($rotationDays))
                ->count()
            : 0;

        $freeBytes = @disk_free_space(storage_path());
        if ($freeBytes === false) {
            $freeBytes = @disk_free_space(base_path());
        }
        $diskFreeMb = $freeBytes !== false ? round($freeBytes / 1048576, 1) : null;
        $diskMinMb = max(1, (int) config('security.disk_free_min_mb', 512));
        $diskHealthy = $diskFreeMb === null ? true : ($diskFreeMb >= $diskMinMb);

        $alerts = [];
        if (!$dbOk) {
            $alerts[] = "Database connectivity check failed: {$dbError}";
        }
        if ($failedJobs >= $failedThreshold) {
            $alerts[] = "Failed queue jobs ({$failedJobs}) reached threshold ({$failedThreshold}).";
        }
        if (!$diskHealthy) {
            $alerts[] = "Storage free space ({$diskFreeMb} MB) below minimum ({$diskMinMb} MB).";
        }

        $warnings = [];
        if ($mcpStaleTokensCount > 0) {
            $warnings[] = "{$mcpStaleTokensCount} active MCP token(s) exceed {$rotationDays}-day rotation policy.";
        }
        if ($ceisaTotal24h >= 5 && $ceisaErrorRatePct >= 25.0) {
            $warnings[] = "High CEISA 24h API error rate: {$ceisaErrorRatePct}% ({$ceisaErrors24h}/{$ceisaTotal24h}).";
        }

        $healthy = $dbOk && ($failedJobs < $failedThreshold) && $diskHealthy;

        $payload = [
            'healthy' => $healthy,
            'checked_at' => now()->toIso8601String(),
            'database' => [
                'ok' => $dbOk,
                'latency_ms' => $dbLatencyMs,
                'error' => $dbError,
            ],
            'queue' => [
                'pending_jobs' => $queuePending,
                'failed_jobs' => $failedJobs,
                'alert_threshold' => $failedThreshold,
            ],
            'ceisa_24h' => [
                'total_requests' => $ceisaTotal24h,
                'error_requests' => $ceisaErrors24h,
                'error_rate_pct' => $ceisaErrorRatePct,
            ],
            'mcp_governance' => [
                'rotation_policy_days' => $rotationDays,
                'mcp_stale_tokens_count' => $mcpStaleTokensCount,
            ],
            'storage' => [
                'free_mb' => $diskFreeMb,
                'min_mb' => $diskMinMb,
                'ok' => $diskHealthy,
            ],
            'alerts' => $alerts,
            'warnings' => $warnings,
        ];

        if ($this->option('alert') && (!empty($alerts) || !empty($warnings))) {
            if (!empty($alerts)) {
                Log::channel('structured')->critical('enterprise.ops.health_alert', $payload);
            } else {
                Log::channel('structured')->warning('enterprise.ops.health_warning', $payload);
            }

            if ($dbOk && Schema::hasTable('audit_logs')) {
                try {
                    AuditLog::record(
                        action: 'OPS_HEALTH_ALERT',
                        objectType: 'System',
                        objectId: null,
                        oldValue: null,
                        newValue: [
                            'healthy' => $healthy,
                            'alerts' => $alerts,
                            'warnings' => $warnings,
                            'failed_jobs' => $failedJobs,
                            'mcp_stale_tokens_count' => $mcpStaleTokensCount,
                        ],
                        actorId: null,
                        actorType: 'SYSTEM'
                    );
                } catch (\Throwable) {
                    // Best-effort audit record
                }
            }
        }

        if ($this->option('json')) {
            $this->line(json_encode($payload, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES));
        } else {
            $this->info('GENIE ERP — Enterprise Operational Health Check');
            $this->table(
                ['Subsystem', 'Status', 'Metrics'],
                [
                    ['Database', $dbOk ? 'OK' : 'CRITICAL', "latency={$dbLatencyMs}ms"],
                    ['Queue & Jobs', $failedJobs < $failedThreshold ? 'OK' : 'CRITICAL', "pending={$queuePending}, failed={$failedJobs} (max {$failedThreshold})"],
                    ['CEISA 4.0 (24h)', 'INFO', "total={$ceisaTotal24h}, errors={$ceisaErrors24h} ({$ceisaErrorRatePct}%)"],
                    ['MCP Key Rotation', $mcpStaleTokensCount === 0 ? 'OK' : 'WARN', "stale(>{$rotationDays}d)={$mcpStaleTokensCount}"],
                    ['Storage Disk', $diskHealthy ? 'OK' : 'CRITICAL', ($diskFreeMb ?? 'n/a') . " MB free (min {$diskMinMb} MB)"],
                ]
            );
            foreach ($warnings as $w) {
                $this->warn($w);
            }
            foreach ($alerts as $a) {
                $this->error($a);
            }
        }

        return $healthy ? self::SUCCESS : self::FAILURE;
    }
}

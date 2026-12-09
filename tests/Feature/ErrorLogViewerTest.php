<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\AuditLog;
use App\Models\Permission;
use App\Models\Role;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\File;
use Tests\TestCase;

class ErrorLogViewerTest extends TestCase
{
    use RefreshDatabase;

    private string $tempLogDir;

    protected function setUp(): void
    {
        parent::setUp();

        $this->tempLogDir = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie-error-log-test-' . uniqid('', true);
        File::ensureDirectoryExists($this->tempLogDir);
        config()->set('logging.error_log_viewer_path', $this->tempLogDir);
    }

    protected function tearDown(): void
    {
        if (isset($this->tempLogDir) && File::isDirectory($this->tempLogDir)) {
            File::deleteDirectory($this->tempLogDir);
        }

        parent::tearDown();
    }

    private function createUserWithPermissions(string $roleCode, array $permCodes): User
    {
        $role = Role::firstOrCreate(
            ['code' => $roleCode],
            ['name' => "Role {$roleCode}", 'description' => "Test Role {$roleCode}"]
        );

        $permIds = [];
        foreach ($permCodes as $code) {
            $perm = Permission::firstOrCreate(
                ['code' => $code],
                ['name' => $code, 'module' => 'Test']
            );
            $permIds[] = $perm->id;
        }
        $role->permissions()->sync($permIds);

        $user = User::factory()->create([
            'is_active' => true,
            'password' => '$2y$04$92IXUNpkjO0rOQ5byMi.Ye4oKoEa3Ro9llC/.og/at2.uheWG/igi',
        ]);
        $user->roles()->sync([$role->id]);

        return $user->fresh('roles.permissions');
    }

    public function test_rbac_access_control_on_error_logs_endpoints(): void
    {
        $logFile = 'laravel-' . date('Y-m-d') . '.log';
        File::put($this->tempLogDir . DIRECTORY_SEPARATOR . $logFile, "[2026-12-09 10:00:00] local.ERROR: Sample error\n");

        // Guest redirected to login
        $this->get(route('settings.error-logs.index'))->assertRedirect(route('login'));

        // User without setting permissions gets 403
        $staff = $this->createUserWithPermissions('R-DOC', ['dashboard.view', 'document.view']);
        $this->actingAs($staff)->get(route('settings.error-logs.index'))->assertStatus(403);
        $this->actingAs($staff)->get(route('settings.error-logs.download', ['file' => $logFile]))->assertStatus(403);
        $this->actingAs($staff)->delete(route('settings.error-logs.clear'), ['file' => $logFile])->assertStatus(403);

        // User with setting.view can inspect index & sidebar menu, but cannot download or clear
        $viewer = $this->createUserWithPermissions('R-VIEWER', ['dashboard.view', 'setting.view']);
        $this->actingAs($viewer)
            ->get(route('settings.error-logs.index'))
            ->assertOk()
            ->assertSee('Pusat Diagnostik &amp; Error Log Sistem', false)
            ->assertSee('Error Log &amp; Diagnostik', false);
        $this->actingAs($viewer)->get(route('settings.error-logs.download', ['file' => $logFile]))->assertStatus(403);
        $this->actingAs($viewer)->delete(route('settings.error-logs.clear'), ['file' => $logFile])->assertStatus(403);

        // Admin / setting.manage can view, download, and clear
        $admin = $this->createUserWithPermissions('R-ADM', ['dashboard.view', 'setting.view', 'setting.manage']);
        $this->actingAs($admin)
            ->get(route('settings.error-logs.index'))
            ->assertOk()
            ->assertSee('Unduh Log')
            ->assertSee('Bersihkan');
        $this->actingAs($admin)->get(route('settings.error-logs.download', ['file' => $logFile]))->assertOk();
        $this->actingAs($admin)
            ->delete(route('settings.error-logs.clear'), ['file' => $logFile])
            ->assertRedirect()
            ->assertSessionHas('success');
    }

    public function test_parses_monolog_and_structured_json_logs_with_filters_and_redaction(): void
    {
        $todayFile = 'laravel-' . date('Y-m-d') . '.log';
        $structuredFile = 'structured-' . date('Y-m-d') . '.log';

        $monologContent = implode("\n", [
            '[2026-12-09 08:15:00] production.INFO: Sinkronisasi kurs CEISA selesai {"api_key":"secret-ceisa-key-999"}',
            '[2026-12-09 09:30:10] production.WARNING: Timeout koneksi mysql://root:supersecret123@127.0.0.1/genie pada job antrean',
            '[2026-12-09 10:45:22] production.ERROR: Gagal kirim PIB ke CEISA Authorization: Bearer abc.def.ghi123',
            '[stacktrace]',
            '#0 /app/Services/CeisaClientService.php(88): throwTimeout()',
            '#1 {main}',
        ]) . "\n";

        $structuredContent = json_encode([
            'message' => 'Webhook callback gagal diverifikasi',
            'context' => ['password' => 'hidden-pass-1', 'endpoint' => '/api/ceisa/callback'],
            'level' => 500,
            'level_name' => 'CRITICAL',
            'channel' => 'production',
            'datetime' => '2026-12-09T11:00:00.000000+07:00',
            'extra' => ['request_id' => 'req-42'],
        ]) . "\n";

        File::put($this->tempLogDir . DIRECTORY_SEPARATOR . $todayFile, $monologContent);
        File::put($this->tempLogDir . DIRECTORY_SEPARATOR . $structuredFile, $structuredContent);

        $admin = $this->createUserWithPermissions('R-ADM', ['dashboard.view', 'setting.view', 'setting.manage']);

        // JSON response checks stats, newest-first order, and secret redaction
        $res = $this->actingAs($admin)->getJson(route('settings.error-logs.index', ['file' => $todayFile]));
        $res->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('file', $todayFile)
            ->assertJsonPath('stats.total', 3)
            ->assertJsonPath('stats.errors', 1)
            ->assertJsonPath('stats.warnings', 1)
            ->assertJsonPath('stats.info', 1);

        $logs = $res->json('logs');
        $this->assertSame('ERROR', $logs[0]['level']);
        $this->assertStringContainsString('Bearer [REDACTED]', $logs[0]['message']);
        $this->assertStringNotContainsString('abc.def.ghi123', $logs[0]['message']);
        $this->assertStringContainsString('CeisaClientService.php', $logs[0]['stack']);

        $this->assertSame('WARNING', $logs[1]['level']);
        $this->assertStringContainsString('mysql://root:[REDACTED]@127.0.0.1/genie', $logs[1]['message']);
        $this->assertStringNotContainsString('supersecret123', $logs[1]['message']);

        $this->assertSame('INFO', $logs[2]['level']);
        $this->assertStringContainsString('"api_key":"[REDACTED]"', $logs[2]['message']);
        $this->assertStringNotContainsString('secret-ceisa-key-999', $logs[2]['message']);

        // Level filter
        $errFilter = $this->actingAs($admin)->getJson(route('settings.error-logs.index', [
            'file' => $todayFile,
            'level' => 'error',
        ]));
        $errFilter->assertOk()->assertJsonCount(1, 'logs');

        // Search filter
        $searchFilter = $this->actingAs($admin)->getJson(route('settings.error-logs.index', [
            'file' => $todayFile,
            'search' => 'mysql',
        ]));
        $searchFilter->assertOk()->assertJsonCount(1, 'logs');

        // Structured JSON log file parsing & redaction
        $structRes = $this->actingAs($admin)->getJson(route('settings.error-logs.index', [
            'file' => $structuredFile,
        ]));
        $structRes->assertOk()
            ->assertJsonPath('stats.total', 1)
            ->assertJsonPath('stats.errors', 1)
            ->assertJsonPath('logs.0.level', 'CRITICAL');
        $this->assertStringNotContainsString('hidden-pass-1', (string) $structRes->json('logs.0.stack'));
    }

    public function test_download_clear_audit_logs_and_path_traversal_protection(): void
    {
        $todayFile = 'laravel-' . date('Y-m-d') . '.log';
        $fullPath = $this->tempLogDir . DIRECTORY_SEPARATOR . $todayFile;
        $nonLogFile = $this->tempLogDir . DIRECTORY_SEPARATOR . 'notes.txt';

        File::put($fullPath, "[2026-12-09 12:00:00] local.ERROR: Failed with APP_KEY=base64:abcdef12345==\n");
        File::put($nonLogFile, 'should-not-be-touched');

        $admin = $this->createUserWithPermissions('R-ADM', ['dashboard.view', 'setting.view', 'setting.manage']);

        // Path traversal / non-log attempts must fail cleanly
        $this->actingAs($admin)
            ->get(route('settings.error-logs.download', ['file' => '../../.env']))
            ->assertRedirect()
            ->assertSessionHas('error');

        $this->actingAs($admin)
            ->delete(route('settings.error-logs.clear'), ['file' => 'notes.txt'])
            ->assertRedirect()
            ->assertSessionHas('error');
        $this->assertSame('should-not-be-touched', File::get($nonLogFile));

        // Valid download redacts secrets and records audit log
        $download = $this->actingAs($admin)->get(route('settings.error-logs.download', ['file' => $todayFile]));
        $download->assertOk();
        $downloadedBody = $download->streamedContent();
        $this->assertStringContainsString('APP_KEY=[REDACTED]', $downloadedBody);
        $this->assertStringNotContainsString('abcdef12345==', $downloadedBody);

        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ERROR_LOG_DOWNLOADED',
            'object_type' => 'ErrorLog',
            'object_id' => $todayFile,
        ]);

        // Valid clear truncates log file and records audit log
        $this->actingAs($admin)
            ->delete(route('settings.error-logs.clear'), ['file' => $todayFile])
            ->assertRedirect()
            ->assertSessionHas('success');

        $this->assertSame('', File::get($fullPath));
        $this->assertDatabaseHas('audit_logs', [
            'action' => 'ERROR_LOG_CLEARED',
            'object_type' => 'ErrorLog',
            'object_id' => $todayFile,
        ]);
        $this->assertGreaterThanOrEqual(2, AuditLog::where('object_type', 'ErrorLog')->count());
    }
}

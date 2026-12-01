<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\SystemSetting;

class SystemSettingsManageTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'system_settings_manage';
    }

    public function getDescription(): string
    {
        return 'Kelola Pengaturan Terpusat Sistem GENIE (Core, Sales Tracking, HRM, Finance, CRM, Google Calendar): baca seluruh parameter aktif atau perbarui parameter tertentu.';
    }

    public function getCategory(): string
    {
        return 'Pengaturan & Tata Kelola';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['get_all', 'update_setting'],
                ],
                'key' => ['type' => 'string', 'description' => 'Kunci pengaturan (misal: sales_geofence_radius_m).'],
                'value' => ['description' => 'Nilai pengaturan baru.'],
                'group' => ['type' => 'string', 'description' => 'Grup pengaturan (default: features).'],
            ],
            'required' => ['action'],
        ];
    }

    protected const WRITABLE_ALLOWLIST = [
        'sales_ping_interval_sec',
        'sales_geofence_radius_m',
        'sales_work_start_hour',
        'sales_work_end_hour',
        'google_calendar_sync_enabled',
        'ai_provider',
        'ai_default_model',
        'ai_timeout',
        'company_name',
        'app_timezone',
    ];

    public function execute(array $arguments = []): array
    {
        $action = (string) ($arguments['action'] ?? 'get_all');

        if ($action === 'get_all') {
            $grouped = SystemSetting::getAllGrouped();
            $redactRecursive = function (array $map) use (&$redactRecursive): array {
                foreach ($map as $k => $v) {
                    $keyStr = (string) $k;
                    $lowerKey = strtolower($keyStr);
                    if (
                        SystemSetting::isSecretKey($keyStr)
                        || str_contains($lowerKey, 'secret')
                        || str_contains($lowerKey, 'password')
                        || str_contains($lowerKey, 'token')
                        || str_contains($lowerKey, 'api_key')
                    ) {
                        $map[$k] = '******** (REDACTED)';
                    } elseif (is_array($v)) {
                        $map[$k] = $redactRecursive($v);
                    }
                }
                return $map;
            };
            return ['success' => true, 'settings' => is_array($grouped) ? $redactRecursive($grouped) : $grouped];
        }

        if ($action === 'update_setting') {
            $key = trim((string) ($arguments['key'] ?? ''));
            if ($key === '') {
                return ['success' => false, 'message' => 'Parameter key wajib diisi.'];
            }
            if (!in_array($key, self::WRITABLE_ALLOWLIST, true) || SystemSetting::isSecretKey($key)) {
                return ['success' => false, 'message' => "Pengaturan '{$key}' dilindungi dan tidak dapat diubah melalui MCP."];
            }
            $record = SystemSetting::set($key, $arguments['value'] ?? null, (string) ($arguments['group'] ?? 'features'));
            return ['success' => true, 'key' => $record->key, 'value' => SystemSetting::get($key)];
        }

        return ['success' => false, 'message' => "Aksi '{$action}' tidak dikenali."];
    }
}

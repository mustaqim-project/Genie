<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;

class SystemSetting extends Model
{
    use HasUuids, Auditable;

    protected $table = 'system_settings';

    /**
     * Kunci rahasia CEISA yang wajib dienkripsi at-rest sebelum disimpan ke database.
     *
     * @var array<int, string>
     */
    protected static array $encryptedKeys = [
        'ceisa_password',
        'ceisa_api_key',
        'ceisa_webhook_secret',
    ];

    protected $fillable = [
        'key',
        'value',
        'group',
        'description',
    ];

    public static function isSecretKey(string $key): bool
    {
        if (in_array($key, static::$encryptedKeys, true)) {
            return true;
        }

        return (bool) preg_match('/(?:_password|_secret|_api_key|_token|^ai_api_key$|^whatsapp_meta_config$)$/i', $key);
    }

    protected static function encryptIfSensitive(string $key, mixed $value): mixed
    {
        if (!static::isSecretKey($key) || $value === null || $value === '') {
            return $value;
        }

        if (is_string($value) && str_starts_with($value, 'enc::')) {
            return $value;
        }

        $str = is_string($value) ? $value : (json_encode($value) ?: '');
        return 'enc::' . Crypt::encryptString($str);
    }

    protected static function decryptIfNeeded(string $key, mixed $value): mixed
    {
        if (!static::isSecretKey($key) || !is_string($value) || !str_starts_with($value, 'enc::')) {
            return $value;
        }

        try {
            $decrypted = Crypt::decryptString(substr($value, 5));
            $decoded = json_decode($decrypted, true);
            return json_last_error() === JSON_ERROR_NONE && is_array($decoded) ? $decoded : $decrypted;
        } catch (\Throwable $e) {
            return null;
        }
    }

    /**
     * Dapatkan nilai pengaturan berdasarkan key
     */
    public static function get(string $key, mixed $default = null): mixed
    {
        return Cache::remember('system_setting_' . $key, 3600, function () use ($key, $default) {
            $record = static::where('key', $key)->first();
            if (!$record || $record->value === null) {
                return $default;
            }
            $decoded = json_decode($record->value, true);
            $val = json_last_error() === JSON_ERROR_NONE ? $decoded : $record->value;

            return static::decryptIfNeeded($key, $val);
        });
    }

    /**
     * Simpan atau perbarui nilai pengaturan
     */
    public static function set(string $key, mixed $value, string $group = 'general', ?string $description = null): static
    {
        $storedValue = static::encryptIfSensitive($key, $value);

        $record = static::updateOrCreate(
            ['key' => $key],
            [
                'value' => json_encode($storedValue),
                'group' => $group,
                'description' => $description,
            ]
        );

        Cache::forget('system_setting_' . $key);
        Cache::forget('all_system_settings');

        return $record;
    }

    /**
     * Ambil semua pengaturan yang dikelompokkan
     */
    public static function getAllGrouped(): array
    {
        return Cache::remember('all_system_settings', 3600, function () {
            return static::all()->mapWithKeys(function ($item) {
                $decoded = json_decode($item->value, true);
                $val = json_last_error() === JSON_ERROR_NONE ? $decoded : $item->value;

                return [$item->key => static::decryptIfNeeded($item->key, $val)];
            })->toArray();
        });
    }

    /**
     * Terapkan pengaturan database ke runtime Laravel config
     */
    public static function loadIntoConfig(): void
    {
        try {
            $settings = static::getAllGrouped();

            if (empty($settings)) {
                return;
            }

            // 1. Profil Entitas Perusahaan DJBC
            if (isset($settings['company_name'])) config(['ceisa.company.name' => $settings['company_name']]);
            if (isset($settings['company_nib'])) config(['ceisa.company.nib' => $settings['company_nib']]);
            if (isset($settings['company_npwp'])) config(['ceisa.company.npwp' => $settings['company_npwp']]);
            if (isset($settings['company_address'])) config(['ceisa.company.address' => $settings['company_address']]);
            if (isset($settings['company_kode_kantor'])) config(['ceisa.company.default_kode_kantor' => $settings['company_kode_kantor']]);
            if (isset($settings['company_id_perusahaan'])) config(['ceisa.company.id_perusahaan' => $settings['company_id_perusahaan']]);

            // 2. Parameter Gateway CEISA 4.0
            if (isset($settings['ceisa_env'])) config(['ceisa.api.env' => $settings['ceisa_env']]);
            if (isset($settings['ceisa_mock_mode'])) {
                config(['ceisa.api.mock_mode' => filter_var($settings['ceisa_mock_mode'], FILTER_VALIDATE_BOOLEAN)]);
            }
            if (isset($settings['ceisa_read_only'])) {
                config(['ceisa.api.read_only' => filter_var($settings['ceisa_read_only'], FILTER_VALIDATE_BOOLEAN)]);
            }
            if (isset($settings['ceisa_base_url'])) config(['ceisa.api.base_url' => $settings['ceisa_base_url']]);
            if (isset($settings['ceisa_auth_url'])) config(['ceisa.api.auth_url' => $settings['ceisa_auth_url']]);
            if (isset($settings['ceisa_refresh_token_url'])) config(['ceisa.api.refresh_token_url' => $settings['ceisa_refresh_token_url']]);
            if (isset($settings['ceisa_username'])) config(['ceisa.api.username' => $settings['ceisa_username']]);
            if (isset($settings['ceisa_password'])) config(['ceisa.api.password' => $settings['ceisa_password']]);
            if (isset($settings['ceisa_api_key'])) config(['ceisa.api.api_key' => $settings['ceisa_api_key']]);
            if (isset($settings['ceisa_application_id'])) config(['ceisa.api.application_id' => $settings['ceisa_application_id']]);
            if (isset($settings['ceisa_whatsapp_no'])) config(['ceisa.api.whatsapp_no' => $settings['ceisa_whatsapp_no']]);
            if (isset($settings['ceisa_webhook_secret'])) config(['ceisa.api.webhook_secret' => $settings['ceisa_webhook_secret']]);

            // 3. Kebijakan Sesi Keamanan Mingguan
            if (isset($settings['session_lifetime_minutes'])) {
                config(['session.lifetime' => (int) $settings['session_lifetime_minutes']]);
            }

            // 4. Konfigurasi Live Tracking Pelayaran (AIS) & Penerbangan (ADS-B / Flight API)
            if (isset($settings['radar_ais_provider']) && $settings['radar_ais_provider'] !== '') {
                config(['services.radar.ais_provider' => $settings['radar_ais_provider']]);
            }
            if (!empty($settings['radar_ais_api_url'])) {
                config(['services.radar.ais_api_url' => $settings['radar_ais_api_url']]);
            }
            if (!empty($settings['radar_ais_api_key'])) {
                config(['services.radar.ais_api_key' => $settings['radar_ais_api_key']]);
            }
            if (!empty($settings['radar_flight_api_url'])) {
                config(['services.radar.flight_api_url' => $settings['radar_flight_api_url']]);
            }
            if (!empty($settings['radar_flight_api_key'])) {
                config(['services.radar.flight_api_key' => $settings['radar_flight_api_key']]);
            }
            if (!empty($settings['radar_opensky_username'])) {
                config(['services.radar.opensky_username' => $settings['radar_opensky_username']]);
            }
            if (!empty($settings['radar_opensky_password'])) {
                config(['services.radar.opensky_password' => $settings['radar_opensky_password']]);
            }

            // 5. Konfigurasi AI Customs Gateway
            if (isset($settings['ai_endpoint']) && $settings['ai_endpoint'] !== '') {
                config(['ai.endpoint' => $settings['ai_endpoint']]);
            }
            if (!empty($settings['ai_api_key'])) {
                config(['ai.api_key' => $settings['ai_api_key']]);
            }
            if (isset($settings['ai_default_model']) && $settings['ai_default_model'] !== '') {
                config(['ai.default_model' => $settings['ai_default_model']]);
            }
            if (isset($settings['ai_timeout']) && (int) $settings['ai_timeout'] > 0) {
                config(['ai.timeout' => (int) $settings['ai_timeout']]);
            }
            if (isset($settings['ai_enabled'])) {
                config(['ai.enabled' => filter_var($settings['ai_enabled'], FILTER_VALIDATE_BOOLEAN)]);
            }
            if (isset($settings['ai_auto_enable'])) {
                config(['ai.auto_enable' => filter_var($settings['ai_auto_enable'], FILTER_VALIDATE_BOOLEAN)]);
            }
        } catch (\Throwable $e) {
            // Fail silently during initial migration or schema checks
        }
    }
}

<?php

namespace App\Traits;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;

trait Auditable
{
    public static function bootAuditable(): void
    {
        static::created(function (Model $model) {
            self::logModelActivity('CREATE', $model, null, $model->getAuditableAttributes());
        });

        static::updated(function (Model $model) {
            $dirty = $model->getDirty();
            if (empty($dirty)) {
                return;
            }

            $old = [];
            $new = [];
            foreach ($dirty as $key => $newValue) {
                if ($model->isAuditableAttribute($key)) {
                    $old[$key] = $model->redactAuditableValue($key, $model->getOriginal($key));
                    $new[$key] = $model->redactAuditableValue($key, $newValue);
                }
            }

            if (!empty($new)) {
                self::logModelActivity('UPDATE', $model, $old, $new);
            }
        });

        static::deleted(function (Model $model) {
            self::logModelActivity('DELETE', $model, $model->getAuditableAttributes(), null);
        });
    }

    protected static function logModelActivity(string $action, Model $model, ?array $old, ?array $new): void
    {
        try {
            AuditLog::record(
                action: $action,
                objectType: class_basename($model),
                objectId: $model->getKey() !== null ? (string) $model->getKey() : null,
                oldValue: $old,
                newValue: $new,
                actorId: auth()->id(),
                actorType: auth()->check() ? 'USER' : 'SYSTEM'
            );
        } catch (\Throwable $e) {
            // Jangan menghentikan transaksi utama jika audit logging mengalami kendala
            \Illuminate\Support\Facades\Log::warning("Gagal menulis audit log untuk " . class_basename($model) . ": " . $e->getMessage());
        }
    }

    public function getAuditableAttributes(): array
    {
        $redactAndKeep = ['base_salary'];
        $sensitiveFields = [
            'password', 'remember_token', 'token', 'token_hash', 'access_token', 'refresh_token',
            'secret', 'client_secret', 'app_secret', 'api_key', 'private_key',
            'two_factor_secret', 'two_factor_recovery_codes', 'smtp_password', 'imap_password',
            'encrypted_password', 'password_encrypted', 'face_data', 'face_descriptor',
            'biometric_data', 'portal_token', 'nik', 'nik_ktp', 'npwp', 'tax_id_npwp',
            'bank_account_number', 'bank_account_holder', 'no_rekening',
            'bpjs_tk_number', 'bpjs_kes_number', 'emergency_contact_phone', 'identity_no',
        ];
        $hidden = array_diff(
            array_merge($this->getHidden(), $sensitiveFields),
            $redactAndKeep
        );
        $attributes = $this->getAttributes();

        foreach ($hidden as $key) {
            unset($attributes[$key]);
        }

        foreach ($attributes as $key => $val) {
            $attributes[$key] = $this->redactAuditableValue($key, $val);
        }

        return $attributes;
    }

    public function isAuditableAttribute(string $key): bool
    {
        $sensitive = [
            'password', 'remember_token', 'token', 'token_hash', 'access_token', 'refresh_token',
            'secret', 'client_secret', 'app_secret', 'api_key', 'private_key',
            'two_factor_secret', 'two_factor_recovery_codes', 'smtp_password', 'imap_password',
            'encrypted_password', 'password_encrypted', 'face_data', 'face_descriptor',
            'biometric_data', 'portal_token', 'nik', 'nik_ktp', 'npwp', 'tax_id_npwp',
            'bank_account_number', 'bank_account_holder', 'no_rekening',
            'bpjs_tk_number', 'bpjs_kes_number', 'emergency_contact_phone', 'identity_no',
            'updated_at',
        ];

        if ($key === 'base_salary') {
            return true;
        }

        if (in_array($key, $this->getHidden(), true)) {
            return false;
        }

        return !in_array($key, $sensitive, true);
    }

    protected function redactAuditableValue(string $key, mixed $value): mixed
    {
        if ($value === null) {
            return null;
        }

        if ($key === 'base_salary' || preg_match('/password|secret|token|api_key|private_key|recovery_codes|face_descriptor|biometric/i', $key) === 1) {
            return '[REDACTED]';
        }

        if (
            $this instanceof \App\Models\SystemSetting
            && $key === 'value'
            && preg_match('/secret|password|token|api_key|key|whatsapp_meta_config/i', (string) ($this->key ?? ''))
        ) {
            return '[REDACTED]';
        }

        return $value;
    }
}

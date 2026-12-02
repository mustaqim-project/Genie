<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Schema;

class ShipmentStageSla extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'shipment_stage_slas';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'process_key',
        'service_type',
        'title',
        'target_hours',
        'warning_pct',
        'is_active',
    ];

    protected $casts = [
        'target_hours' => 'integer',
        'warning_pct' => 'integer',
        'is_active' => 'boolean',
    ];

    /**
     * In-request cache to avoid repeated SLA lookups during list/matrix rendering.
     *
     * @var array<string, array<string, array{target_hours: int, warning_pct: int, is_active: bool}>>|null
     */
    protected static ?array $cachedMap = null;

    public static function flushCache(): void
    {
        self::$cachedMap = null;
    }

    public static function ensureDefaultSlas(): void
    {
        if (!Schema::hasTable('shipment_stage_slas')) {
            return;
        }

        foreach (['IMPORT' => Shipment::STAGES_PIPELINE, 'EXPORT' => Shipment::STAGES_PIPELINE_EXPORT] as $svcType => $stages) {
            foreach ($stages as $stage) {
                if (self::where('process_key', $stage['key'])->where('service_type', $svcType)->exists()) {
                    continue;
                }

                self::create([
                    'process_key' => $stage['key'],
                    'service_type' => $svcType,
                    'title' => $stage['title'],
                    'target_hours' => (int) ($stage['sla_hours'] ?? 8),
                    'warning_pct' => 80,
                    'is_active' => true,
                ]);
            }
        }

        self::flushCache();
    }

    public static function getConfigMap(): array
    {
        if (self::$cachedMap !== null) {
            return self::$cachedMap;
        }

        if (!Schema::hasTable('shipment_stage_slas')) {
            return [];
        }

        $map = [];
        foreach (self::all() as $row) {
            $map[$row->service_type][$row->process_key] = [
                'target_hours' => (int) $row->target_hours,
                'warning_pct' => (int) $row->warning_pct,
                'is_active' => (bool) $row->is_active,
            ];
        }

        self::$cachedMap = $map;

        return $map;
    }
}

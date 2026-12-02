<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Holiday extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'holidays';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'date',
        'name',
        'kind',
        'is_port_holiday',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'date' => 'date',
        'is_port_holiday' => 'boolean',
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        static::creating(function (Holiday $model): void {
            if ($model->date) {
                $dateStr = $model->date instanceof Carbon ? $model->date->toDateString() : (string) $model->date;
                static::onlyTrashed()->whereDate('date', $dateStr)->forceDelete();
            }
        });
    }

    public static function isHoliday(Carbon|string $date): bool
    {
        $d = $date instanceof Carbon ? $date->toDateString() : Carbon::parse($date)->toDateString();

        return static::where('is_active', true)->whereDate('date', $d)->exists();
    }
}

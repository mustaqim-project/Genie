<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class TaxRule extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'tax_rules';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'tax_type',
        'rate_pct',
        'tax_base_description',
        'effective_from',
        'effective_until',
        'regulatory_reference',
        'calculation_method',
        'is_active',
    ];

    protected $casts = [
        'rate_pct' => 'decimal:4',
        'effective_from' => 'date',
        'effective_until' => 'date',
        'is_active' => 'boolean',
    ];

    public static function activeRate(string $taxType, ?string $asOfDate = null, float $fallback = 0.0): float
    {
        $date = $asOfDate ?: now()->toDateString();
        $rule = static::where('tax_type', $taxType)
            ->where('is_active', true)
            ->whereDate('effective_from', '<=', $date)
            ->where(function ($q) use ($date) {
                $q->whereNull('effective_until')->orWhereDate('effective_until', '>=', $date);
            })
            ->latest('effective_from')
            ->first();

        return $rule ? (float) $rule->rate_pct : $fallback;
    }
}

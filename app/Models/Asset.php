<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

class Asset extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'assets';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'category',
        'ownership_scope',
        'serial_or_cert_no',
        'location',
        'status',
        'condition',
        'purchase_value',
        'purchase_date',
        'useful_life_years',
        'depreciation_method',
        'salvage_value',
        'valuation_adjustment_idr',
        'maintenance_due_date',
        'insurance_expiry_date',
        'notes',
    ];

    protected function casts(): array
    {
        return [
            'purchase_value' => 'decimal:2',
            'salvage_value' => 'decimal:2',
            'valuation_adjustment_idr' => 'decimal:2',
            'purchase_date' => 'date',
            'maintenance_due_date' => 'date',
            'insurance_expiry_date' => 'date',
            'useful_life_years' => 'integer',
        ];
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(AssetAssignment::class, 'asset_id');
    }

    public function currentAssignment(): HasOne
    {
        return $this->hasOne(AssetAssignment::class, 'asset_id')->whereNull('returned_at');
    }

    public function depreciationLogs(): HasMany
    {
        return $this->hasMany(AssetDepreciationLog::class, 'asset_id')->orderByDesc('period_ym');
    }

    public function valuationLogs(): HasMany
    {
        return $this->hasMany(AssetValuationLog::class, 'asset_id')
            ->orderByDesc('valuation_date')
            ->orderByDesc('created_at');
    }

    public function scopeAvailable($query)
    {
        return $query->where('status', 'AVAILABLE');
    }

    public function scopeAssigned($query)
    {
        return $query->where('status', 'ASSIGNED');
    }

    public function scopeCompanyFacilities($query)
    {
        return $query->where('ownership_scope', 'COMPANY_FACILITY');
    }

    public function scopeEmployeeAssets($query)
    {
        return $query->where('ownership_scope', 'EMPLOYEE_ASSIGNABLE');
    }

    /**
     * Hitung Nilai Buku Saat Ini:
     * Nilai Perolehan - Akumulasi Penyusutan + Net Penyesuaian Revaluasi (Naik/Turun).
     */
    public function getBookValueAttribute(): float
    {
        $cost = (float) ($this->purchase_value ?? 0);
        $salvage = (float) ($this->salvage_value ?? 0);
        $lifeYears = max(1, (int) ($this->useful_life_years ?? 5));
        $revaluationDelta = (float) ($this->valuation_adjustment_idr ?? 0);

        if ($cost <= 0 || !$this->purchase_date) {
            return round(max(0.0, $cost + $revaluationDelta), 2);
        }

        // Tanah tidak mengalami penyusutan rutin, namun tetap bisa mengalami revaluasi naik/turun
        if ($this->category === 'LAND') {
            return round(max(0.0, $cost + $revaluationDelta), 2);
        }

        $monthsElapsed = max(0, (int) $this->purchase_date->diffInMonths(now()));
        $totalMonths = $lifeYears * 12;
        $depreciable = max(0.0, $cost - $salvage);
        $accumulated = min($depreciable, ($depreciable / $totalMonths) * $monthsElapsed);
        $baseBookValue = max($salvage, $cost - $accumulated);

        return round(max(0.0, $baseBookValue + $revaluationDelta), 2);
    }

    public function getFormattedValueAttribute(): string
    {
        return 'Rp ' . number_format((float) ($this->purchase_value ?? 0), 0, ',', '.');
    }
}

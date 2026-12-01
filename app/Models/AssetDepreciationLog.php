<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class AssetDepreciationLog extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'asset_depreciation_logs';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'asset_id',
        'period_ym',
        'method',
        'depreciation_amount_idr',
        'accumulated_depreciation_idr',
        'book_value_after_idr',
        'journal_entry_id',
        'created_by_user_id',
    ];

    protected $casts = [
        'depreciation_amount_idr' => 'decimal:2',
        'accumulated_depreciation_idr' => 'decimal:2',
        'book_value_after_idr' => 'decimal:2',
    ];

    public function asset()
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }
}

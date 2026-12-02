<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shareholder extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'shareholders';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'deed_id',
        'shareholder_name',
        'identity_no',
        'role_title',
        'share_count',
        'nominal_per_share_idr',
        'ownership_pct',
        'total_capital_idr',
        'effective_date',
        'is_active',
        'notes',
    ];

    protected $casts = [
        'share_count' => 'integer',
        'nominal_per_share_idr' => 'decimal:2',
        'ownership_pct' => 'decimal:2',
        'total_capital_idr' => 'decimal:2',
        'effective_date' => 'date',
        'is_active' => 'boolean',
    ];

    public function deed()
    {
        return $this->belongsTo(CompanyDeed::class, 'deed_id');
    }
}

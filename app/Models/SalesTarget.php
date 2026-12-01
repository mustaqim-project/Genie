<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SalesTarget extends Model
{
    use HasFactory, HasUuids, Auditable;

    protected $table = 'sales_targets';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'sales_user_id',
        'period_year',
        'period_month',
        'target_revenue_idr',
        'target_visits',
        'target_new_clients',
        'target_deals',
        'notes',
        'created_by',
    ];

    protected function casts(): array
    {
        return [
            'period_year' => 'integer',
            'period_month' => 'integer',
            'target_revenue_idr' => 'float',
            'target_visits' => 'integer',
            'target_new_clients' => 'integer',
            'target_deals' => 'integer',
        ];
    }

    public function salesUser(): BelongsTo
    {
        return $this->belongsTo(User::class, 'sales_user_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}

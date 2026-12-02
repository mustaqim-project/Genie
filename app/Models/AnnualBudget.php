<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class AnnualBudget extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'annual_budgets';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'budget_year',
        'division',
        'cost_center_name',
        'planned_amount_idr',
        'realized_amount_idr',
        'status',
        'notes',
        'created_by_user_id',
    ];

    protected $casts = [
        'budget_year' => 'integer',
        'planned_amount_idr' => 'decimal:2',
        'realized_amount_idr' => 'decimal:2',
    ];

    public function getRemainingBudgetIdrAttribute(): float
    {
        return max(0.0, (float) $this->planned_amount_idr - (float) $this->realized_amount_idr);
    }

    public function getUtilizationPctAttribute(): float
    {
        if ((float) $this->planned_amount_idr <= 0) {
            return 0.0;
        }
        return round(((float) $this->realized_amount_idr / (float) $this->planned_amount_idr) * 100, 1);
    }
}

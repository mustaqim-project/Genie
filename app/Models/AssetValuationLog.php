<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class AssetValuationLog extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'asset_valuation_logs';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'asset_id',
        'valuation_date',
        'direction',
        'valuation_mode',
        'book_value_before_idr',
        'adjustment_amount_idr',
        'book_value_after_idr',
        'counter_coa_id',
        'journal_entry_id',
        'reason',
        'appraisal_ref',
        'notes',
        'created_by_user_id',
    ];

    protected function casts(): array
    {
        return [
            'valuation_date' => 'date',
            'book_value_before_idr' => 'decimal:2',
            'adjustment_amount_idr' => 'decimal:2',
            'book_value_after_idr' => 'decimal:2',
        ];
    }

    public function asset(): BelongsTo
    {
        return $this->belongsTo(Asset::class, 'asset_id');
    }

    public function counterCoa(): BelongsTo
    {
        return $this->belongsTo(ChartOfAccount::class, 'counter_coa_id');
    }

    public function journalEntry(): BelongsTo
    {
        return $this->belongsTo(JournalEntry::class, 'journal_entry_id');
    }

    public function createdBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }
}

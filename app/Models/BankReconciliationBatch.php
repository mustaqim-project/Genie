<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankReconciliationBatch extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'bank_reconciliation_batches';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'account_id',
        'bank_code',
        'date_from',
        'date_to',
        'filename',
        'total_lines',
        'matched_count',
        'unmatched_count',
        'total_credit_idr',
        'total_debit_idr',
        'uploaded_by_user_id',
    ];

    protected $casts = [
        'date_from' => 'date',
        'date_to' => 'date',
        'total_lines' => 'integer',
        'matched_count' => 'integer',
        'unmatched_count' => 'integer',
        'total_credit_idr' => 'decimal:2',
        'total_debit_idr' => 'decimal:2',
    ];

    public function account()
    {
        return $this->belongsTo(CashBankAccount::class, 'account_id');
    }

    public function lines()
    {
        return $this->hasMany(BankStatementLine::class, 'batch_id')->orderBy('trx_date');
    }
}

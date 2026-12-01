<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class BankStatementLine extends Model
{
    use HasFactory, HasUuids;

    protected $table = 'bank_statement_lines';

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'batch_id',
        'bank_code',
        'trx_date',
        'description',
        'reference_no',
        'direction',
        'amount_idr',
        'balance_idr',
        'match_status',
        'matched_trx_id',
        'matched_ref_label',
    ];

    protected $casts = [
        'trx_date' => 'date',
        'amount_idr' => 'decimal:2',
        'balance_idr' => 'decimal:2',
    ];

    public function batch()
    {
        return $this->belongsTo(BankReconciliationBatch::class, 'batch_id');
    }

    public function matchedTransaction()
    {
        return $this->belongsTo(CashBankTransaction::class, 'matched_trx_id');
    }
}

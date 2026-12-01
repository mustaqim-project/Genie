<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class CashBankAccount extends Model
{
    use HasFactory, HasUuids, Auditable;

    protected $table = 'cash_bank_accounts';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'name',
        'bank',
        'account_no',
        'currency_id',
    ];

    public function transactions()
    {
        return $this->hasMany(CashBankTransaction::class, 'account_id')->orderBy('trx_date', 'desc');
    }

    public function vendorPayments()
    {
        return $this->hasMany(VendorPayment::class, 'account_id');
    }

    /**
     * Hitung Saldo Real-Time Rekening dari Seluruh Mutasi Masuk/Keluar
     */
    public function getCurrentBalanceAttribute(): float
    {
        if (array_key_exists('transactions_sum', $this->attributes)) {
            return (float) $this->attributes['transactions_sum'];
        }

        return (float) $this->transactions()->sum('amount');
    }
}

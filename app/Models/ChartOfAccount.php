<?php

namespace App\Models;

use App\Services\Accounting\AccountingService;
use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ChartOfAccount extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'chart_of_accounts';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'type', // ASSET, LIABILITY, EQUITY, REVENUE, EXPENSE
        'parent_id',
        'is_active',
        'description',
    ];

    protected $casts = [
        'is_active' => 'boolean',
    ];

    protected static function booted(): void
    {
        $flush = static fn () => AccountingService::flushCoaCache();

        static::creating(function (self $coa): void {
            $trashed = static::onlyTrashed()->where('code', $coa->code)->first();
            if ($trashed && !$trashed->journalLines()->exists()) {
                $trashed->forceDelete();
            }
        });

        static::saved($flush);
        static::deleted($flush);
    }

    public function parent()
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children()
    {
        return $this->hasMany(self::class, 'parent_id')->orderBy('code');
    }

    public function journalLines()
    {
        return $this->hasMany(JournalLine::class, 'account_id');
    }

    public function costItems()
    {
        return $this->hasMany(CostItem::class, 'account_id');
    }

    /**
     * Hitung Saldo Akun (Debit vs Credit sesuai Normal Balance)
     */
    public function getBalanceAttribute(): float
    {
        $debit = (float) $this->journalLines()->sum('debit');
        $credit = (float) $this->journalLines()->sum('credit');

        // Normal balance Debit: ASSET & EXPENSE
        if (in_array(strtoupper($this->type), ['ASSET', 'EXPENSE'])) {
            return $debit - $credit;
        }

        // Normal balance Kredit: LIABILITY, EQUITY, REVENUE
        return $credit - $debit;
    }

    /**
     * Label Kategori Akun
     */
    public function getTypeLabelAttribute(): string
    {
        return match (strtoupper($this->type)) {
            'ASSET' => 'Aset / Aktiva',
            'LIABILITY' => 'Kewajiban / Hutang',
            'EQUITY' => 'Ekuitas / Modal',
            'REVENUE' => 'Pendapatan Usaha',
            'EXPENSE' => 'Beban / Biaya HPP',
            default => $this->type,
        };
    }

    public function masterCostItems()
    {
        return $this->hasMany(MasterCostItem::class, 'account_id');
    }

    public function canBeDeleted(): bool
    {
        return !$this->journalLines()->exists() && !$this->children()->exists();
    }
}

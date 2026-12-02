<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class MasterCostItem extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected $table = 'master_cost_items';
    protected $keyType = 'string';
    public $incrementing = false;

    public const CATEGORIES = [
        'JASA_PPJK' => 'Jasa Pengurusan Kepabeanan (PPJK)',
        'PELAYARAN_DO' => 'Biaya Pelayaran & Delivery Order (DO)',
        'TRUCKING' => 'Trucking & Angkutan Darat',
        'REIMBURSABLE_CUSTOMS' => 'Talangan Bea Masuk & Pajak Impor',
        'HANDLING' => 'Terminal Handling / THC / Lift On-Off',
        'STORAGE' => 'Penumpukan TPS & Demurrage',
        'LAINNYA' => 'Biaya Operasional Lainnya',
    ];

    protected $fillable = [
        'code',
        'name',
        'category',
        'account_id',
        'default_unit',
        'default_price_idr',
        'is_taxable_ppn',
        'is_reimbursable',
        'is_active',
        'description',
    ];

    protected $casts = [
        'default_price_idr' => 'float',
        'is_taxable_ppn' => 'boolean',
        'is_reimbursable' => 'boolean',
        'is_active' => 'boolean',
    ];

    public function account()
    {
        return $this->belongsTo(ChartOfAccount::class, 'account_id');
    }
}

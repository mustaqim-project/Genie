<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class ClientInvoice extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    public const TYPE_JASA = 'JASA';
    public const TYPE_REMBES = 'REMBES';
    public const TYPE_GABUNGAN = 'GABUNGAN';

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_UNPAID = 'UNPAID';
    public const STATUS_PARTIALLY_PAID = 'PARTIALLY_PAID';
    public const STATUS_PAID = 'PAID';
    public const STATUS_OVERDUE = 'OVERDUE';
    public const STATUS_VOID = 'VOID';

    public const INVOICE_TYPES = [
        self::TYPE_JASA => 'Invoice Jasa (HPP, PPN & PPh)',
        self::TYPE_REMBES => 'Invoice Rembes (Cost-to-Cost)',
        self::TYPE_GABUNGAN => 'Invoice Gabungan (Jasa + Talangan)',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'invoice_no',
        'invoice_type',
        'shipment_id',
        'quotation_id',
        'client_id',
        'tanggal',
        'jatuh_tempo',
        'talangan_pabean_idr',
        'biaya_pelayaran_idr',
        'jasa_ppjk_idr',
        'biaya_trucking_idr',
        'subtotal_idr',
        'hpp_idr',
        'ppn_jasa_idr',
        'ppn_rate_pct',
        'pph_type',
        'pph_rate_pct',
        'pph_amount_idr',
        'total_tagihan_idr',
        'deposit_deducted_idr',
        'sisa_tagihan_idr',
        'paid_amount_idr',
        'status',
        'approval_status',
        'approved_by_id',
        'approved_at',
        'note_type',
        'revision_number',
        'parent_invoice_id',
        'revision_reason',
        'paid_at',
        'catatan_pembayaran',
        'proof_file_path',
        'created_by_user_id',
    ];

    protected $casts = [
        'tanggal' => 'date',
        'jatuh_tempo' => 'date',
        'paid_at' => 'datetime',
        'talangan_pabean_idr' => 'decimal:2',
        'biaya_pelayaran_idr' => 'decimal:2',
        'jasa_ppjk_idr' => 'decimal:2',
        'biaya_trucking_idr' => 'decimal:2',
        'subtotal_idr' => 'decimal:2',
        'hpp_idr' => 'decimal:2',
        'ppn_jasa_idr' => 'decimal:2',
        'ppn_rate_pct' => 'decimal:3',
        'pph_rate_pct' => 'decimal:3',
        'pph_amount_idr' => 'decimal:2',
        'total_tagihan_idr' => 'decimal:2',
        'deposit_deducted_idr' => 'decimal:2',
        'sisa_tagihan_idr' => 'decimal:2',
        'paid_amount_idr' => 'decimal:2',
        'revision_number' => 'integer',
    ];

    public function parentInvoice()
    {
        return $this->belongsTo(self::class, 'parent_invoice_id');
    }

    public function revisions()
    {
        return $this->hasMany(self::class, 'parent_invoice_id')->latest();
    }

    public function isRembes(): bool
    {
        return ($this->invoice_type ?? self::TYPE_JASA) === self::TYPE_REMBES;
    }

    public function isDraft(): bool
    {
        return strtoupper((string) $this->status) === self::STATUS_DRAFT;
    }

    public function hasAnyPayment(): bool
    {
        return $this->status === 'PAID'
            || $this->status === 'PARTIALLY_PAID'
            || (float) ($this->paid_amount_idr ?? 0) > 0
            || (float) ($this->deposit_deducted_idr ?? 0) > 0;
    }

    public function isEditableBeforePayment(): bool
    {
        return !$this->hasAnyPayment()
            && !in_array(strtoupper((string) $this->status), ['VOID', 'CANCELLED'], true)
            && strtoupper((string) ($this->note_type ?? 'INVOICE')) !== 'CREDIT_NOTE';
    }

    public function shipment()
    {
        return $this->belongsTo(Shipment::class);
    }

    public function quotation()
    {
        return $this->belongsTo(Quotation::class);
    }

    public function depositUsages()
    {
        return $this->hasMany(ClientDepositUsage::class, 'client_invoice_id');
    }

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    public function taxInvoices()
    {
        return $this->hasMany(ProjectTaxInvoice::class, 'client_invoice_id')->latest('tanggal_faktur');
    }

    public function lines()
    {
        return $this->hasMany(ClientInvoiceLine::class, 'invoice_id');
    }

    public function getInvoiceNumberAttribute()
    {
        return $this->attributes['invoice_no'] ?? null;
    }

    public function getInvoiceDateAttribute()
    {
        return $this->tanggal;
    }

    public function getDueDateAttribute()
    {
        return $this->jatuh_tempo;
    }

    public function getReimbursableAmountAttribute()
    {
        return $this->talangan_pabean_idr;
    }

    public function getTotalAmountAttribute()
    {
        return $this->total_tagihan_idr;
    }

    public static function generateInvoiceNo(): string
    {
        $prefix = 'INV-' . now()->format('Ym') . '-';
        $pattern = '/^' . preg_quote($prefix, '/') . '(\d+)$/';

        $maxSeq = 0;
        $existingNos = self::withTrashed()
            ->where('invoice_no', 'like', "{$prefix}%")
            ->pluck('invoice_no');

        foreach ($existingNos as $no) {
            if (preg_match($pattern, (string) $no, $m)) {
                $maxSeq = max($maxSeq, (int) $m[1]);
            }
        }

        $next = $maxSeq + 1;
        $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        while (self::withTrashed()->where('invoice_no', $candidate)->exists()) {
            $next++;
            $candidate = $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
        }

        return $candidate;
    }
}

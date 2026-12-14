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
        self::TYPE_REMBES => 'Debit Note / Rembes (Tanpa PPN)',
        self::TYPE_GABUNGAN => 'Invoice Jasa & Debit Note Rembes (1 Nomor)',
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

    public static function findActivePrimaryForShipment(string $shipmentId, ?string $ignoreInvoiceId = null, bool $lockForUpdate = false): ?self
    {
        $query = self::query()
            ->where('shipment_id', $shipmentId)
            ->whereNotIn('status', [self::STATUS_VOID, 'CANCELLED'])
            ->where(function ($q) {
                $q->whereNull('note_type')->orWhere('note_type', 'INVOICE');
            })
            ->when($ignoreInvoiceId, fn ($q) => $q->where('id', '!=', $ignoreInvoiceId))
            ->latest('created_at');

        if ($lockForUpdate) {
            $query->lockForUpdate();
        }

        return $query->first();
    }

    public function hasJasaItems(): bool
    {
        if ($this->isRembes()) {
            return false;
        }

        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get(['invoice_id', 'line_kind']);
        if ($lines->isNotEmpty()) {
            return $lines->contains(fn ($line) => strtoupper((string) ($line->line_kind ?? 'JASA')) !== 'REMBES');
        }

        return ((float) ($this->biaya_pelayaran_idr ?? 0)
            + (float) ($this->jasa_ppjk_idr ?? 0)
            + (float) ($this->biaya_trucking_idr ?? 0)) > 0;
    }

    public function hasRembesItems(): bool
    {
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get(['invoice_id', 'line_kind']);
        if ($lines->isNotEmpty()) {
            return $this->isRembes()
                || $lines->contains(fn ($line) => strtoupper((string) ($line->line_kind ?? 'JASA')) === 'REMBES');
        }

        return (float) ($this->talangan_pabean_idr ?? 0) > 0;
    }

    /**
     * Susun rincian baris & ringkasan nominal untuk tampilan/PDF Invoice (Semua, Jasa saja, atau Rembes saja).
     *
     * @return array<string, mixed>
     */
    public function buildPrintableBreakdown(string $scope = 'all'): array
    {
        $normalizedScope = strtolower(trim($scope));
        if (!in_array($normalizedScope, ['all', 'jasa', 'rembes'], true)) {
            $normalizedScope = 'all';
        }

        $invoiceNo = (string) ($this->invoice_number ?? $this->invoice_no ?? '-');
        $ppnRateNum = (float) ($this->ppn_rate_pct ?? 1.1);
        $ppnRateLabel = 'PPN ' . rtrim(rtrim(number_format($ppnRateNum, 2, '.', ''), '0'), '.') . '%';

        $allRows = [];
        $lines = $this->relationLoaded('lines') ? $this->lines : $this->lines()->get();
        if ($lines->isNotEmpty()) {
            foreach ($lines as $line) {
                $qtyLine = (float) ($line->qty ?? 1);
                $unitPrice = (float) ($line->unit_price_idr ?? ($qtyLine > 0 ? ((float) $line->amount / $qtyLine) : (float) $line->amount));
                $kind = ($this->isRembes() || strtoupper((string) ($line->line_kind ?? 'JASA')) === 'REMBES')
                    ? 'REMBES'
                    : 'JASA';
                $isTaxable = $kind !== 'REMBES' && (float) ($this->ppn_jasa_idr ?? 0) > 0;

                $allRows[] = [
                    'kind' => $kind,
                    'description' => (string) $line->description,
                    'qty' => $qtyLine,
                    'unit_price' => $unitPrice,
                    'tax_label' => $isTaxable ? $ppnRateLabel : '-',
                    'amount' => (float) $line->amount,
                ];
            }
        } else {
            $billingCode = $this->shipment?->ceisaDocument?->kode_billing ?? ($this->shipment?->billing_code ?? '-');
            $legacyCandidates = [
                [
                    'kind' => 'REMBES',
                    'description' => 'Bea Masuk & Pajak Impor - Billing MPN G3 No. ' . $billingCode,
                    'taxable' => false,
                    'amount' => (float) ($this->talangan_pabean_idr ?? 0),
                ],
                [
                    'kind' => 'JASA',
                    'description' => 'Penebusan Delivery Order (DO), THC, & Port Charges Pelayaran',
                    'taxable' => (float) ($this->ppn_jasa_idr ?? 0) > 0 && !$this->isRembes(),
                    'amount' => (float) ($this->biaya_pelayaran_idr ?? 0),
                ],
                [
                    'kind' => 'JASA',
                    'description' => 'Customs Clearance & Penanganan Dokumen',
                    'taxable' => (float) ($this->ppn_jasa_idr ?? 0) > 0 && !$this->isRembes(),
                    'amount' => (float) ($this->jasa_ppjk_idr ?? 0),
                ],
                [
                    'kind' => 'JASA',
                    'description' => 'Trucking Inland Transport Trailer',
                    'taxable' => (float) ($this->ppn_jasa_idr ?? 0) > 0 && !$this->isRembes(),
                    'amount' => (float) ($this->biaya_trucking_idr ?? 0),
                ],
            ];
            foreach ($legacyCandidates as $cand) {
                if ($cand['amount'] > 0) {
                    $allRows[] = [
                        'kind' => $cand['kind'],
                        'description' => $cand['description'],
                        'qty' => 1.0,
                        'unit_price' => $cand['amount'],
                        'tax_label' => $cand['taxable'] ? $ppnRateLabel : '-',
                        'amount' => $cand['amount'],
                    ];
                }
            }
        }

        $hasJasa = collect($allRows)->contains(fn ($r) => ($r['kind'] ?? 'JASA') === 'JASA');
        $hasRembes = collect($allRows)->contains(fn ($r) => ($r['kind'] ?? 'JASA') === 'REMBES');
        $isRembesDoc = ($normalizedScope === 'rembes') || ($this->isRembes() && $normalizedScope !== 'jasa');

        if ($normalizedScope === 'jasa') {
            $rows = array_values(array_filter($allRows, fn ($r) => ($r['kind'] ?? 'JASA') === 'JASA'));
            $subtotal = round((float) collect($rows)->sum('amount'), 2);
            $tax = $subtotal > 0 ? (float) ($this->ppn_jasa_idr ?? 0) : 0.0;
            $total = round($subtotal + $tax, 2);
            $depositDeducted = 0.0;
            $amountDue = $total;
            $documentTitle = "Invoice Jasa {$invoiceNo}";
            $filePrefix = 'INVOICE-JASA';
        } elseif ($normalizedScope === 'rembes') {
            $rows = array_values(array_map(
                static fn (array $r) => array_merge($r, ['tax_label' => '-']),
                array_filter($allRows, fn ($r) => ($r['kind'] ?? 'JASA') === 'REMBES')
            ));
            $subtotal = round((float) collect($rows)->sum('amount'), 2);
            $tax = 0.0;
            $total = $subtotal;
            $depositDeducted = 0.0;
            $amountDue = $total;
            $documentTitle = "Debit Note {$invoiceNo}";
            $filePrefix = 'DEBIT-NOTE';
        } else {
            $rows = $allRows;
            if (empty($rows)) {
                $rows[] = [
                    'kind' => $this->isRembes() ? 'REMBES' : 'JASA',
                    'description' => 'Biaya Layanan Pengiriman',
                    'qty' => 1.0,
                    'unit_price' => 0.0,
                    'tax_label' => '-',
                    'amount' => 0.0,
                ];
            }
            $allSum = round((float) collect($allRows)->sum('amount'), 2);
            $subtotal = (float) ($this->subtotal_idr ?? $allSum);
            $depositDeducted = (float) ($this->deposit_deducted_idr ?? 0);
            if ($isRembesDoc) {
                $rows = array_map(static fn (array $r) => array_merge($r, ['tax_label' => '-']), $rows);
                $tax = 0.0;
                $total = $subtotal;
                $amountDue = max(0.0, $total - $depositDeducted - (float) ($this->paid_amount_idr ?? 0));
            } else {
                $tax = (float) ($this->ppn_jasa_idr ?? 0);
                $total = (float) ($this->total_tagihan_idr ?? ($subtotal + $tax));
                $amountDue = (float) ($this->sisa_tagihan_idr ?? $total);
            }
            $documentTitle = $isRembesDoc ? "Debit Note {$invoiceNo}" : "Invoice {$invoiceNo}";
            $filePrefix = $isRembesDoc ? 'DEBIT-NOTE' : 'INVOICE';
        }

        return [
            'scope' => $normalizedScope,
            'is_rembes_document' => $isRembesDoc,
            'rows' => $rows,
            'has_jasa' => $hasJasa,
            'has_rembes' => $hasRembes,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'total' => $total,
            'deposit_deducted' => $depositDeducted,
            'amount_due' => $amountDue,
            'document_title' => $documentTitle,
            'file_prefix' => $filePrefix,
        ];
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

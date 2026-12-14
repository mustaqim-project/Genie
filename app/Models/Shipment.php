<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Shipment extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    public const WORK_STATUS_DRAFT = 'DRAFT';
    public const WORK_STATUS_PROSES = 'PROSES';
    public const WORK_STATUS_SELESAI = 'SELESAI';

    public const DO_FINISHED_STAGES = [
        'TRAFFIC_GATE_OUT',
        'GATE_OUT',
        'DELIVERED_POD',
        'DELIVERED',
        'INVOICED_P19',
        'COMPLETED',
        'P09_COMPLETED',
    ];

    public const TRAFFIC_FINISHED_STAGES = [
        'DELIVERED_POD',
        'DELIVERED',
        'INVOICED_P19',
        'COMPLETED',
        'P09_COMPLETED',
    ];

    public const TRAFFIC_IN_PROGRESS_STAGES = [
        'TRAFFIC_SPPB',
        'SPPB_RELEASED',
        'TRAFFIC_HOLD',
        'INSPECTION_CUSTOMS',
        'STUFFING',
        'GATE_IN_CY',
        'NPE_ISSUED',
        'VESSEL_DEPARTED',
        'TRAFFIC_GATE_OUT',
        'GATE_OUT',
        'DELIVERY',
        'ARRIVED',
        'P06_CUSTOMS_CLEARANCE',
        'P08_TRAFFIC_DELIVERY',
    ];

    protected static function booted()
    {
        static::addGlobalScope('client_access', function (\Illuminate\Database\Eloquent\Builder $builder) {
            if (auth()->check()) {
                $user = auth()->user();
                // Eksekutif, SuperAdmin, Manager, Tim Operasional (Dokumen/DO/Traffic/Finance/Accounting) bebas melihat semua shipment
                if (
                    $user->isSuperAdmin()
                    || $user->hasRole(['R-ADM', 'R-OWN', 'R-MGR', 'R-DOC', 'R-DOC-SPV', 'R-DO', 'R-TRF', 'R-FIN', 'R-SYS'])
                    || $user->hasAnyPermission([
                        'document.view', 'document.edit', 'document.edit_after_ceisa', 'workflow.rollback_stage',
                        'do.view', 'traffic.view',
                        'finance.view', 'finance.invoice', 'finance.bill', 'finance.pay', 'finance.manage',
                        'accounting.view', 'accounting.manage',
                    ])
                ) {
                    return;
                }

                // Peran lainnya hanya melihat shipment yang dia buat atau ditugaskan sebagai PIC
                $builder->where(function ($query) use ($user) {
                    $query->where('created_by_user_id', $user->id)
                          ->orWhereHas('pics', function ($aq) use ($user) {
                              $aq->where('user_id', $user->id);
                          });
                });
            }
        });
    }

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'project_no',
        'client_id',
        'jenis_layanan',
        'nomor_bl_awb',
        'tgl_bl_awb',
        'shipping_vendor_id',
        'nama_kapal',
        'voyage_no',
        'pelabuhan_muat',
        'pelabuhan_bongkar',
        'eta_date',
        'doc_received_at',
        'doc_completed_at',
        'etd_date',
        'actual_arrival_date',
        'total_kontainer',
        'nomor_kontainer',
        'total_kemasan',
        'jenis_kemasan',
        'total_bruto',
        'total_netto',
        'kode_valuta',
        'total_nilai_valuta',
        'ndbm_kurs',
        'total_nilai_idr',
        'free_time_days',
        'free_time_expired_at',
        'do_expired_at',
        'nomor_do',
        'status_do',
        'do_requested_at',
        'do_email_sent_at',
        'do_email_recipient',
        'ceisa_document_id',
        'status_tahap',
        'customs_channel',
        'trucking_vendor_reason',
        'trucking_vendor_name',
        'truck_plate_number',
        'driver_name',
        'driver_phone',
        'surat_jalan_number',
        'gate_out_at',
        'last_work_status',
        'odoo_synced',
        'physical_doc_archived',
        'spjm_received',
        'sppb_received',
        'npd_received',
        'dnp_received',
        'nhi_received',
        'spjm_ticket',
        'spjm_received_at',
        'inspection_scheduled_at',
        'old_seal_number',
        'new_seal_number',
        'invoice_jasa_no',
        'invoice_reimburse_no',
        'commodity_summary',
        'tps_location',
        'customs_hold_steps',
        'pod_signed_at',
        'delivery_date',
        'closed_at',
        'catatan',
        'portal_token',
        'portal_expires_at',
        'portal_last_accessed_at',
        'portal_duration_days',
        'doc_review_status',
        'doc_review_approved_by_type',
        'doc_review_approved_by_name',
        'doc_review_approved_at',
        'doc_review_sent_at',
        'doc_review_sent_by_id',
        'doc_review_revision',
        'doc_review_checklist',
        'ceisa_submitted_stage',
        'ceisa_verified_at',
        'ceisa_verified_by_id',
        'billing_payment_by',
        'billing_bpn_number',
        'billing_paid_at',
        'billing_bpn_file_path',
        'billing_email_sent_at',
        'do_shipping_account_checked_at',
        'do_shipping_account_checked_by_id',
        'do_shipping_account_status',
        'do_paid_by_customer_remark',
        'created_by_user_id',
    ];

    protected $hidden = [
        'portal_token',
    ];

    protected $casts = [
        'tgl_bl_awb' => 'date',
        'eta_date' => 'datetime',
        'doc_received_at' => 'date',
        'doc_completed_at' => 'date',
        'etd_date' => 'datetime',
        'actual_arrival_date' => 'datetime',
        'free_time_expired_at' => 'datetime',
        'do_expired_at' => 'datetime',
        'do_requested_at' => 'datetime',
        'do_email_sent_at' => 'datetime',
        'pod_signed_at' => 'datetime',
        'gate_out_at' => 'datetime',
        'delivery_date' => 'date',
        'spjm_received_at' => 'datetime',
        'inspection_scheduled_at' => 'datetime',
        'closed_at' => 'datetime',
        'portal_expires_at' => 'datetime',
        'portal_last_accessed_at' => 'datetime',
        'doc_review_approved_at' => 'datetime',
        'doc_review_sent_at' => 'datetime',
        'ceisa_verified_at' => 'datetime',
        'billing_paid_at' => 'datetime',
        'billing_email_sent_at' => 'datetime',
        'do_shipping_account_checked_at' => 'datetime',
        'do_paid_by_customer_remark' => 'boolean',
        'doc_review_revision' => 'integer',
        'doc_review_checklist' => 'array',
        'customs_hold_steps' => 'array',
        'odoo_synced' => 'boolean',
        'physical_doc_archived' => 'boolean',
        'spjm_received' => 'boolean',
        'sppb_received' => 'boolean',
        'npd_received' => 'boolean',
        'dnp_received' => 'boolean',
        'nhi_received' => 'boolean',
        'total_nilai_valuta' => 'decimal:2',
        'total_nilai_idr' => 'decimal:2',
        'ndbm_kurs' => 'decimal:2',
    ];

    public function client()
    {
        return $this->belongsTo(Client::class);
    }

    public function vendor()
    {
        return $this->belongsTo(ShippingVendor::class, 'shipping_vendor_id');
    }

    public function shippingVendor()
    {
        return $this->belongsTo(ShippingVendor::class, 'shipping_vendor_id');
    }

    public function documents()
    {
        return $this->hasMany(ShipmentDocument::class)->where('is_current', true);
    }

    public function allDocuments()
    {
        return $this->hasMany(ShipmentDocument::class);
    }

    public function items()
    {
        return $this->hasMany(ShipmentItem::class)->orderBy('nomor_urut');
    }

    public function itemCustomsDocuments()
    {
        return $this->hasMany(ShipmentItemDocument::class);
    }

    public function stageEntries()
    {
        return $this->hasMany(ShipmentStageEntry::class, 'shipment_id');
    }

    public function jumpRequests()
    {
        return $this->hasMany(ProjectJumpRequest::class, 'shipment_id');
    }

    public function getIsAllLartasDocumentsCompleteAttribute(): bool
    {
        $docs = $this->itemCustomsDocuments()->where('is_mandatory', true)->get();
        if ($docs->isEmpty()) {
            return true;
        }

        foreach ($docs as $doc) {
            if (!$doc->isCompleted()) {
                return false;
            }
        }

        return true;
    }

    /**
     * Hitung ringkasan status Lartas per barang dan dokumen
     */
    public function getLartasInfoAttribute(): array
    {
        $items = $this->items ?? collect();
        $totalProducts = $items->count();
        $lartasItems = [];
        $nonLartasItems = [];

        // Fallback ke ceisaDocument jika relasi item kosong tetapi ada ceisaDocument
        if ($totalProducts === 0 && $this->ceisaDocument) {
            return $this->ceisaDocument->lartas_info;
        }

        $hsService = app(\App\Services\Ceisa\CeisaHsCodeService::class);

        foreach ($items as $item) {
            $check = !empty($item->kode_hs) 
                ? $hsService->getTariffAndLartas((string)$item->kode_hs) 
                : ['has_lartas' => false, 'lartas' => 'Bebas Lartas'];

            $hasLartas = ($item->customsDocuments && $item->customsDocuments->count() > 0)
                || ($check['has_lartas'] ?? false);

            $itemData = [
                'id' => $item->id,
                'posTarif' => $item->kode_hs,
                'uraian' => $item->uraian_barang,
                'has_lartas' => $hasLartas,
                'lartas_info' => $check['lartas'] ?? ($hasLartas ? 'Wajib Dokumen Perizinan Lartas' : 'Bebas Lartas'),
            ];

            if ($hasLartas) {
                $lartasItems[] = $itemData;
            } else {
                $nonLartasItems[] = $itemData;
            }
        }

        return [
            'has_lartas' => count($lartasItems) > 0,
            'total_products' => $totalProducts,
            'lartas_count' => count($lartasItems),
            'non_lartas_count' => count($nonLartasItems),
            'lartas_items' => $lartasItems,
            'non_lartas_items' => $nonLartasItems,
            'primary_lartas' => count($lartasItems) > 0 ? $lartasItems[0]['lartas_info'] : 'Bebas Lartas (Non-Lartas)',
        ];
    }

    public function ceisaDocument()
    {
        return $this->belongsTo(CeisaDocument::class, 'ceisa_document_id');
    }

    public function invoice()
    {
        return $this->hasOne(ClientInvoice::class);
    }

    public function invoices()
    {
        return $this->hasMany(ClientInvoice::class);
    }

    public function costItems()
    {
        return $this->hasMany(CostItem::class);
    }

    public function vendorBills()
    {
        return $this->hasMany(VendorBill::class);
    }

    public function inspectionPhotos()
    {
        return $this->hasMany(InspectionPhoto::class, 'shipment_id')->orderBy('created_at');
    }

    public function operationCosts()
    {
        return $this->hasMany(ShipmentOperationCost::class, 'shipment_id')->orderBy('created_at');
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by_user_id');
    }

    /**
     * Relasi ke penugasan tim PIC per pos/tahap shipment.
     */
    public function pics()
    {
        return $this->hasMany(ShipmentPic::class, 'shipment_id');
    }

    /**
     * Relasi ke jejak audit / riwayat aktivitas pengerjaan shipment.
     */
    public function events()
    {
        return $this->hasMany(ShipmentEvent::class, 'shipment_id')->orderBy('created_at', 'desc');
    }

    public function getShipmentNumberAttribute()
    {
        return $this->attributes['project_no'] ?? null;
    }

    public function getBlNumberAttribute()
    {
        return $this->attributes['nomor_bl_awb'] ?? null;
    }

    public function getVesselNameAttribute()
    {
        return $this->attributes['nama_kapal'] ?? null;
    }

    public function getVoyageNumberAttribute()
    {
        return $this->attributes['voyage_no'] ?? null;
    }

    public function getPortOfLoadingAttribute()
    {
        return $this->attributes['pelabuhan_muat'] ?? null;
    }

    public function getPortOfDischargeAttribute()
    {
        return $this->attributes['pelabuhan_bongkar'] ?? null;
    }

    public function getCurrencyAttribute()
    {
        return $this->attributes['kode_valuta'] ?? 'USD';
    }

    public function getTotalCifAttribute()
    {
        return $this->attributes['total_nilai_valuta'] ?? 0;
    }

    public function getEtaAttribute()
    {
        return $this->eta_date;
    }

    public function getGateOutDateAttribute()
    {
        return $this->gate_out_at;
    }

    /**
     * Hitung sisa hari free time sebelum demurrage
     */
    public function getDaysLeftFreeTimeAttribute(): ?int
    {
        if (!$this->free_time_expired_at) {
            return null;
        }

        return (int) now()->diffInDays($this->free_time_expired_at, false);
    }

    /**
     * Cek apakah mendekati denda demurrage (<= 2 hari)
     */
    public function getIsDemurrageWarningAttribute(): bool
    {
        $days = $this->days_left_free_time;
        return $days !== null && $days <= 2;
    }

    /**
     * Cek kelengkapan dokumen wajib
     */
    public function isDocumentComplete(): bool
    {
        $mandatoryTypes = ['INVOICE', 'PACKING_LIST', 'BL_AWB'];
        $verifiedCount = $this->documents()
            ->whereIn('jenis_dokumen', $mandatoryTypes)
            ->where('status', 'VERIFIED')
            ->count();

        return $verifiedCount >= count($mandatoryTypes);
    }

    public function getDoIsReleasedAttribute(): bool
    {
        return !empty($this->nomor_do) || ($this->status_do ?? '') === 'DO_RELEASED' || ($this->status_tahap ?? '') === 'DO_RELEASED';
    }

    public function getDoNumberAttribute(): ?string
    {
        return $this->nomor_do;
    }

    public function getDaysUntilFreeTimeExpiresAttribute(): int
    {
        if ($this->free_time_expired_at) {
            return max(0, (int) now()->diffInDays($this->free_time_expired_at, false));
        }
        return (int) ($this->free_time_days ?? 7);
    }

    public function getTypeAttribute(): string
    {
        return ($this->attributes['jenis_layanan'] ?? 'IMPORT_BC20') === 'EKSPORT_BC30' ? 'EXPORT' : 'IMPORT';
    }

    public function getStatusAttribute(): string
    {
        return $this->attributes['status_tahap'] ?? 'DOC_COLLECTING';
    }

    public function getBillingCodeAttribute(): ?string
    {
        return $this->ceisaDocument?->kode_billing;
    }

    public function getDocumentCompletionRateAttribute(): int
    {
        $total = $this->documents()->count();
        if ($total === 0) {
            return 0;
        }
        $verified = $this->documents()->where('status', 'VERIFIED')->count();
        return (int) round(($verified / $total) * 100);
    }

    public function getIsAllMandatoryDocumentsVerifiedAttribute(): bool
    {
        $mandatory = ['INVOICE', 'PACKING_LIST', 'BL_AWB'];
        $count = $this->documents()
            ->whereIn('jenis_dokumen', $mandatory)
            ->where('status', 'VERIFIED')
            ->count();
        return $count >= count($mandatory);
    }

    /**
     * Audit Three-Way Matching (Commercial Invoice vs Packing List vs Bill of Lading)
     */
    public function getThreeWayMatchingAttribute(): array
    {
        $itemsFob = (float) $this->items()->sum('nilai_fob');
        $itemsBruto = (float) $this->items()->sum('berat_bruto');
        $itemsNetto = (float) $this->items()->sum('berat_netto');
        $itemsPackages = (int) $this->items()->sum('jumlah_kemasan');

        $cifDeclared = (float) ($this->total_nilai_valuta ?? 0);
        $brutoDeclared = (float) ($this->total_bruto ?? 0);
        $nettoDeclared = (float) ($this->total_netto ?? 0);
        $packagesDeclared = (int) ($this->total_kemasan ?? 0);

        // Jika items ada, bandingkan dengan declared shipment
        $valueMatch = $itemsFob <= 0 || abs($cifDeclared - $itemsFob) < 0.01;
        $weightMatch = $itemsBruto <= 0 || abs($brutoDeclared - $itemsBruto) < 1.0;
        $packagesMatch = $itemsPackages <= 0 || $packagesDeclared === $itemsPackages;

        $hasInvoice = $this->documents()->where('jenis_dokumen', 'INVOICE')->whereIn('status', ['UPLOADED', 'VERIFIED'])->exists();
        $hasPL = $this->documents()->where('jenis_dokumen', 'PACKING_LIST')->whereIn('status', ['UPLOADED', 'VERIFIED'])->exists();
        $hasBL = $this->documents()->where('jenis_dokumen', 'BL_AWB')->whereIn('status', ['UPLOADED', 'VERIFIED'])->exists();

        $allDocsPresent = $hasInvoice && $hasPL && $hasBL;
        $isFullyMatched = $allDocsPresent && $valueMatch && $weightMatch && $packagesMatch;

        return [
            'currency' => $this->kode_valuta ?? 'USD',
            'is_matched' => $isFullyMatched,
            'all_docs_present' => $allDocsPresent,
            'has_invoice' => $hasInvoice,
            'has_packing_list' => $hasPL,
            'has_bl' => $hasBL,
            'value_match' => $valueMatch,
            'weight_match' => $weightMatch,
            'packages_match' => $packagesMatch,
            'items_fob' => $itemsFob,
            'declared_cif' => $cifDeclared,
            'items_bruto' => $itemsBruto,
            'declared_bruto' => $brutoDeclared,
            'items_packages' => $itemsPackages,
            'declared_packages' => $packagesDeclared,
        ];
    }

    /**
     * Hitung Estimasi Pungutan Kepabeanan (Nilai Pabean, BM, PPN, PPh untuk Impor; Bea Keluar untuk Ekspor)
     */
    public function getEstimatedTaxesAttribute(): array
    {
        $ceisa = $this->relationLoaded('ceisaDocument') ? $this->ceisaDocument : $this->ceisaDocument()->first();
        $raw = is_array($ceisa?->raw_payload) ? $ceisa->raw_payload : [];

        $valuta = $this->kode_valuta ?: ($ceisa?->kode_valuta ?: ($raw['kodeValuta'] ?? 'USD'));
        $kurs = (float) ($this->ndbm_kurs ?: ($ceisa?->ndbm_kurs ?: ($raw['ndpbm'] ?? 0)));
        if ($kurs <= 0) {
            $rates = [
                'USD' => 15850.00,
                'EUR' => 17200.00,
                'CNY' => 2200.00,
                'JPY' => 105.00,
                'SGD' => 12100.00,
                'AUD' => 10400.00,
                'MYR' => 3600.00,
                'GBP' => 20200.00,
            ];
            $kurs = $rates[$valuta] ?? 15850.00;
        }

        $items = $this->relationLoaded('items') ? $this->items : $this->items()->get();
        $cifValuta = (float) ($this->total_nilai_valuta ?: ($ceisa?->total_nilai ?: ($raw['cif'] ?? ($raw['fob'] ?? 0))));
        if ($cifValuta <= 0 && $items->isNotEmpty()) {
            $cifValuta = (float) $items->sum('nilai_fob');
        }
        $cifIdr = (float) ($this->total_nilai_idr ?: ($ceisa?->total_nilai_idr ?: ($cifValuta * $kurs)));

        // Untuk Ekspor (BC 3.0 / PEB), tidak ada pungutan BM/PPN/PPh Impor; hanya Bea Keluar / PNBP jika tercatat
        if ($this->is_export) {
            $beaKeluar = (float) ($raw['bea_keluar'] ?? ($ceisa?->total_billing ?? 0));
            return [
                'kurs' => $kurs,
                'cif_valuta' => $cifValuta,
                'cif_idr' => round($cifIdr),
                'bea_masuk' => 0,
                'bea_keluar' => round($beaKeluar),
                'nilai_impor' => round($cifIdr),
                'ppn' => 0,
                'pph' => 0,
                'total_billing' => round($beaKeluar),
            ];
        }

        $totalBm = 0;
        $totalPpn = 0;
        $totalPph = 0;

        if ($items->isNotEmpty()) {
            foreach ($items as $it) {
                $itemCifIdr = (float) ($it->nilai_fob ?? 0) * $kurs;
                $bm = $itemCifIdr * (((float) ($it->tarif_bm_persen ?? 5.0)) / 100);
                $nilaiImpor = $itemCifIdr + $bm;
                $ppn = $nilaiImpor * (((float) ($it->tarif_ppn_persen ?? 11.0)) / 100);
                $pph = $nilaiImpor * (((float) ($it->tarif_pph_persen ?? 2.5)) / 100);

                $totalBm += $bm;
                $totalPpn += $ppn;
                $totalPph += $pph;
            }
        } elseif ($cifIdr > 0) {
            // Default rate estimasi bila belum ada rincian barang
            $totalBm = $cifIdr * 0.05;
            $nilaiImpor = $cifIdr + $totalBm;
            $totalPpn = $nilaiImpor * 0.11;
            $totalPph = $nilaiImpor * 0.025;
        }

        $totalBilling = $totalBm + $totalPpn + $totalPph;

        return [
            'kurs' => $kurs,
            'cif_valuta' => $cifValuta,
            'cif_idr' => round($cifIdr),
            'bea_masuk' => round($totalBm),
            'bea_keluar' => 0,
            'nilai_impor' => round($cifIdr + $totalBm),
            'ppn' => round($totalPpn),
            'pph' => round($totalPph),
            'total_billing' => round($totalBilling),
        ];
    }

    /**
     * Generator Nomor Project / Shipment Standar
     */
    public static function generateProjectNo(): string
    {
        $prefix = 'SHP-' . date('Ym') . '-';
        $existing = self::withoutGlobalScopes()->withTrashed()->where('project_no', 'like', "{$prefix}%")->pluck('project_no')->toArray();
        $maxNum = 0;
        foreach ($existing as $pNo) {
            $num = (int) substr($pNo, strlen($prefix));
            if ($num > $maxNum) {
                $maxNum = $num;
            }
        }

        return $prefix . str_pad($maxNum + 1, 4, '0', STR_PAD_LEFT);
    }

    /**
     * Hitung Status Prioritas Kerja (Urgent, High, Medium, Low) - Sesuai MoM Poin 10
     */
    public function getPriorityLevelAttribute(): string
    {
        $now = now();

        // 1. URGENT: Free time tinggal <= 1 hari, atau Overdue SLA, atau SPJM Hold > 24 Jam
        if ($this->free_time_expired_at && $this->free_time_expired_at->isPast()) {
            return 'URGENT';
        }
        if ($this->free_time_expired_at && $this->free_time_expired_at->diffInDays($now) <= 1) {
            return 'URGENT';
        }
        if ($this->customs_channel === 'MERAH' && $this->spjm_received && !$this->sppb_received) {
            return 'URGENT';
        }

        // 2. HIGH: Jalur Merah, atau Free Time sisa 2-3 hari, atau DO expired besok
        if ($this->customs_channel === 'MERAH' || $this->jalur === 'MERAH') {
            return 'HIGH';
        }
        if ($this->free_time_expired_at && $this->free_time_expired_at->diffInDays($now) <= 3) {
            return 'HIGH';
        }
        if ($this->do_expired_at && $this->do_expired_at->diffInDays($now) <= 1) {
            return 'HIGH';
        }

        // 3. MEDIUM: Kapal sudah tiba (ATA) atau ETA <= 2 hari ke depan
        if ($this->actual_arrival_date || ($this->eta_date && $this->eta_date->diffInDays($now) <= 2)) {
            return 'MEDIUM';
        }

        return 'LOW';
    }

    /**
     * Cek apakah pekerjaan mendekati atau melewati deadline (Overdue) - Sesuai MoM Poin 10
     */
    public function getIsOverdueAttribute(): bool
    {
        $now = now();
        if ($this->closed_at) {
            return false;
        }

        // Overdue jika free time kontainer sudah lewat
        if ($this->free_time_expired_at && $this->free_time_expired_at->lt($now)) {
            return true;
        }

        // Overdue jika DO expired lewat tapi kargo belum gate out
        if ($this->do_expired_at && $this->do_expired_at->lt($now) && !$this->gate_out_at && !$this->gate_out_date) {
            return true;
        }

        // Overdue jika SLA status model bernilai 'late'
        if (isset($this->sla_status) && $this->sla_status === 'late') {
            return true;
        }

        return false;
    }

    /**
     * Definisi 11 Tahapan Pipeline Operasional Genie - BC 2.0 (Impor - PIB)
     */
    public const STAGES_PIPELINE = [
        0 => ['key' => 'doc', 'title' => 'Dokumen Masuk', 'role' => 'R-DOC', 'role_name' => 'Staf Document', 'action' => 'Verifikasi dokumen impor (BL, Inv, PL, COO)', 'sla_hours' => 4],
        1 => ['key' => 'hs', 'title' => 'HS & Lartas', 'role' => 'R-DOC', 'role_name' => 'Staf Document', 'action' => 'Setujui HS code & skrining lartas', 'sla_hours' => 4],
        2 => ['key' => 'pib', 'title' => 'Dokumen Pabean', 'role' => 'R-DOC-SPV', 'role_name' => 'Supervisor Document', 'action' => 'Draft PIB & Submit ke CEISA 4.0', 'sla_hours' => 2],
        3 => ['key' => 'bill', 'title' => 'Billing Pabean', 'role' => 'R-FIN', 'role_name' => 'Finance', 'action' => 'Bayar billing BM & PDRI', 'sla_hours' => 4],
        4 => ['key' => 'do', 'title' => 'Pelayaran & DO', 'role' => 'R-DO', 'role_name' => 'Staf Delivery Order', 'action' => 'Penebusan DO Pelayaran', 'sla_hours' => 8],
        5 => ['key' => 'arr', 'title' => 'Kedatangan & Jalur', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Monitoring ETA & penetapan jalur', 'sla_hours' => 2],
        6 => ['key' => 'hold', 'title' => 'Hold & Notul', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Penyelesaian SPJM/Behandle/Notul', 'sla_hours' => 24],
        7 => ['key' => 'gate', 'title' => 'SPPB & Gate Out', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'SPPB terbit & gate out pelabuhan', 'sla_hours' => 4],
        8 => ['key' => 'send', 'title' => 'Pengiriman Truk', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Pengiriman kargo ke gudang importer', 'sla_hours' => 2],
        9 => ['key' => 'pod', 'title' => 'POD & Closing', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'POD surat jalan & pengembalian empty depo', 'sla_hours' => 24],
        10 => ['key' => 'inv', 'title' => 'Invoice Klien', 'role' => 'R-FIN', 'role_name' => 'Finance', 'action' => 'Penagihan reimbursement & jasa impor', 'sla_hours' => 24],
    ];

    /**
     * Definisi 11 Tahapan Pipeline Operasional Genie - BC 3.0 (Ekspor - PEB)
     */
    public const STAGES_PIPELINE_EXPORT = [
        0 => ['key' => 'doc', 'title' => 'Dokumen Masuk', 'role' => 'R-DOC', 'role_name' => 'Staf Document', 'action' => 'Verifikasi Booking, SI, Inv, PL, COO', 'sla_hours' => 4],
        1 => ['key' => 'hs', 'title' => 'HS & Lartas Ekspor', 'role' => 'R-DOC', 'role_name' => 'Staf Document', 'action' => 'HS Code & izin ekspor (ET/PE/LS)', 'sla_hours' => 4],
        2 => ['key' => 'pib', 'title' => 'Dokumen Pabean (PEB)', 'role' => 'R-DOC-SPV', 'role_name' => 'Supervisor Document', 'action' => 'Draft PEB & Submit ke CEISA 4.0', 'sla_hours' => 2],
        3 => ['key' => 'bill', 'title' => 'Billing Pabean', 'role' => 'R-FIN', 'role_name' => 'Finance', 'action' => 'Bayar Bea Keluar & PNBP Ekspor', 'sla_hours' => 4],
        4 => ['key' => 'do', 'title' => 'Stuffing & Pick-up Depo', 'role' => 'R-DO', 'role_name' => 'Staf DO / Traffic', 'action' => 'Pick-up kontainer kosong & stuffing gudang', 'sla_hours' => 8],
        5 => ['key' => 'arr', 'title' => 'Masuk Pelabuhan (CY)', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Gate in CY sebelum Port Closing Time', 'sla_hours' => 2],
        6 => ['key' => 'hold', 'title' => 'Periksa Fisik Ekspor', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Pemeriksaan fisik PPB/Karantina jika ada', 'sla_hours' => 24],
        7 => ['key' => 'gate', 'title' => 'NPE Terbit', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Terbit NPE resmi & izin muat kapal', 'sla_hours' => 4],
        8 => ['key' => 'send', 'title' => 'Pemuatan Kapal', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Loading on vessel & kapal berangkat', 'sla_hours' => 2],
        9 => ['key' => 'pod', 'title' => 'Final B/L & Closing', 'role' => 'R-TRF', 'role_name' => 'Staf Traffic', 'action' => 'Original B/L pelayaran terbit & tutup berkas', 'sla_hours' => 24],
        10 => ['key' => 'inv', 'title' => 'Invoice Klien', 'role' => 'R-FIN', 'role_name' => 'Finance', 'action' => 'Penagihan freight, handling & jasa ekspor', 'sla_hours' => 24],
    ];

    /**
     * Cek apakah shipment berjenis ekspor
     */
    public function getIsExportAttribute(): bool
    {
        return $this->type === 'EXPORT' 
            || $this->jenis_layanan === 'EKSPORT_BC30' 
            || ($this->ceisaDocument?->jenis_dokumen === '30');
    }

    /**
     * Dapatkan Pipeline 11 Pos sesuai konteks Impor vs Ekspor
     */
    public function getStagesPipelineAttribute(): array
    {
        $base = $this->is_export ? self::STAGES_PIPELINE_EXPORT : self::STAGES_PIPELINE;
        $svcType = $this->is_export ? 'EXPORT' : 'IMPORT';
        $slaMap = ShipmentStageSla::getConfigMap()[$svcType] ?? [];

        if (empty($slaMap)) {
            return $base;
        }

        foreach ($base as $idx => $meta) {
            if (isset($slaMap[$meta['key']])) {
                $base[$idx]['sla_hours'] = $slaMap[$meta['key']]['is_active']
                    ? $slaMap[$meta['key']]['target_hours']
                    : 0;
            }
        }

        return $base;
    }

    /**
     * Hitung Indeks Tahap Pipeline Saat Ini (0 sampai 11)
     */
    public function getStageIndexAttribute(): int
    {
        if ($this->closed_at !== null || in_array($this->status_tahap, ['INVOICED_P19', 'COMPLETED'])) {
            return 11; // Selesai Penuh
        }

        return match ($this->status_tahap) {
            'DOC_COLLECTING', 'DRAFT', 'DOCUMENT_RECEIVED', 'P01_INTAKE' => 0,
            'DOC_READY', 'P02_DOCS_VERIFIED' => 1,
            'HS_DETECTED', 'DRAFT_REVIEW', 'P03_HS_DETECTED', 'P04_CEISA_DRAFT' => 2,
            'CEISA_SUBMITTED', 'BILLING_ISSUED', 'P05_CEISA_SUBMITTED' => 3,
            'BILLING_PAID', 'DO_PROCESSING', 'STUFFING', 'P07_DO_RELEASE' => 4,
            'DO_RELEASED', 'ARRIVED', 'GATE_IN', 'GATE_IN_CY', 'P06_CUSTOMS_CLEARANCE' => 5,
            'TRAFFIC_HOLD', 'INSPECTION_CUSTOMS', 'PPB_INSPECTION' => 6,
            'TRAFFIC_SPPB', 'SPPB_RELEASED', 'NPE_ISSUED', 'NPE_RELEASED' => 7,
            'TRAFFIC_GATE_OUT', 'GATE_OUT', 'VESSEL_DEPARTED', 'VESSEL_LOADING', 'P08_TRAFFIC_DELIVERY' => 8,
            'DELIVERY', 'DELIVERED', 'ATD_DEPARTED' => 9,
            'DELIVERED_POD', 'FINAL_BL_ISSUED' => 10,
            'P09_COMPLETED' => 11,
            default => 0,
        };
    }

    /**
     * Matriks Checklist 7 Dokumen (Gaya Sheet TRACKING DOK ATRANS)
     */
    public function getTrackingChecklistAttribute(): array
    {
        $docs = $this->relationLoaded('documents') ? $this->documents : $this->documents()->get();
        $isExport = $this->type === 'EXPORT';

        $slots = $isExport
            ? [
                'INVOICE' => 'INV',
                'PACKING_LIST' => 'PL',
                'BOOKING_RECEIPT' => 'BKG',
                'BL_AWB' => 'BL',
                'COO_FORME' => 'COO',
                'PERIJINAN_LARTAS' => 'LRT',
                'ETC' => 'ETC',
            ]
            : [
                'BL_AWB' => 'BL',
                'INVOICE' => 'INV',
                'PACKING_LIST' => 'PL',
                'COO_FORME' => 'COO',
                'SC_PO' => 'SC/PO',
                'INSURANCE' => 'INS',
                'ETC' => 'ETC',
            ];

        $result = [];
        foreach ($slots as $code => $short) {
            $doc = $docs->firstWhere('jenis_dokumen', $code);
            $done = $doc && in_array($doc->status, ['UPLOADED', 'VERIFIED'], true);
            $result[$code] = [
                'code' => $code,
                'label' => $short,
                'checked' => $done,
                'verified' => $doc && $doc->status === 'VERIFIED',
                'status' => $doc?->status ?? 'MISSING',
                'doc_id' => $doc?->id,
                'file_name' => $doc?->nama_file,
            ];
        }

        return $result;
    }

    /**
     * Ringkasan Respon CEISA (SPJM, SPPB/NPE, NPD, DNP, NHI) dari DB + API CEISA
     */
    public function getCustomsResponsesAttribute(): array
    {
        $ceisa = $this->ceisaDocument;
        $status = strtoupper((string) ($ceisa?->status ?? ''));
        $jalur = strtoupper((string) ($this->customs_channel ?? $ceisa?->jalur ?? ''));

        $spjm = (bool) $this->spjm_received
            || $jalur === 'MERAH'
            || str_contains($status, 'SPJM')
            || str_contains($status, 'PPB')
            || str_contains($status, 'PEMERIKSAAN');

        $sppb = (bool) $this->sppb_received
            || !empty($ceisa?->nomor_sppb_npe)
            || in_array($status, ['SPPB', 'NPE', 'GATE_OUT', 'SELESAI'], true);

        if ($this->is_export) {
            return [
                'NPE' => $sppb,
                'PPB' => $spjm,
                'PKBE' => (bool) ($this->customs_hold_steps['pkbe'] ?? false) || str_contains($status, 'PKBE'),
                'SPPB' => $sppb,
                'SPJM' => $spjm,
                'NPD' => false,
                'DNP' => false,
                'NHI' => false,
            ];
        }

        return [
            'SPJM' => $spjm,
            'SPPB' => $sppb,
            'NPD' => (bool) $this->npd_received || str_contains($status, 'NPD'),
            'DNP' => (bool) $this->dnp_received || str_contains($status, 'DNP'),
            'NHI' => (bool) $this->nhi_received || str_contains($status, 'NHI'),
        ];
    }

    /**
     * Cek Status Pos Spesifik (0 s.d. 10): 'done', 'cur', 'skip', 'waiting'
     */
    public function getStageStatus(int $index): string
    {
        $currentIdx = $this->stage_index;

        // Pos 6 (Hold & notul) dilewati otomatis saat Jalur Hijau (khusus impor)
        if ($index === 6 && !$this->is_export && $this->is_hold_skipped) {
            return 'skip';
        }

        if ($currentIdx > $index) {
            return 'done';
        }

        if ($currentIdx === $index && $currentIdx < 11) {
            return 'cur';
        }

        return 'waiting';
    }

    /**
     * Status SLA Operasional: 'ok' (Aman), 'warn' (SLA 80%), 'late' (Terlewat)
     */
    public function getSlaStatusAttribute(): string
    {
        if ($this->stage_index >= 11) {
            return 'ok';
        }

        $pipeline = $this->stages_pipeline;
        $stageMeta = $pipeline[$this->stage_index] ?? null;
        $targetHours = $stageMeta['sla_hours'] ?? 8;

        $elapsedHours = $this->updated_at ? max(0, $this->updated_at->diffInHours(now())) : 0;

        if ($elapsedHours > $targetHours) {
            return 'late';
        }

        if ($elapsedHours >= ($targetHours * 0.8)) {
            return 'warn';
        }

        return 'ok';
    }

    public function getSlaLabelAttribute(): string
    {
        return match ($this->sla_status) {
            'late' => 'SLA Terlewat',
            'warn' => 'SLA 80%',
            default => 'SLA Aman',
        };
    }

    /**
     * Peta Relasi PIC per Pos/Tahap (eager-load friendly)
     */
    public function getStagePicsMapAttribute(): array
    {
        $map = [];
        $pics = $this->relationLoaded('pics')
            ? $this->pics
            : $this->pics()->with(['user.employee', 'backup.employee'])->get();

        foreach ($pics as $pic) {
            $map[$pic->process_code] = $pic;
        }

        return $map;
    }

    /**
     * Cek Apakah Tahap Hold Dilewati Otomatis (Smart Skip Jalur Hijau)
     */
    public function getIsHoldSkippedAttribute(): bool
    {
        return strtoupper($this->customs_channel ?? '') === 'HIJAU';
    }

    /**
     * Dapatkan Metadata Tahap Aktif
     */
    public function getCurrentStageMetaAttribute(): array
    {
        $idx = $this->stage_index;
        if ($idx >= 11) {
            return [
                'key' => 'done',
                'title' => 'Selesai & Lunas',
                'role' => 'R-FIN',
                'role_name' => 'Finance',
                'action' => 'Shipment Selesai',
                'sla_hours' => 0,
            ];
        }

        $pipeline = $this->stages_pipeline;
        return $pipeline[$idx] ?? $pipeline[0];
    }

    /**
     * Cek apakah portal klien masih aktif berdasarkan timer
     */
    public function isPortalActive(): bool
    {
        return !empty($this->portal_token) && $this->portal_expires_at && $this->portal_expires_at->isFuture();
    }

    /**
     * Dapatkan status portal klien (ACTIVE, EXPIRED, NOT_CONFIGURED)
     */
    public function getPortalStatusAttribute(): string
    {
        if (empty($this->portal_token) || !$this->portal_expires_at) {
            return 'NOT_CONFIGURED';
        }

        return $this->portal_expires_at->isFuture() ? 'ACTIVE' : 'EXPIRED';
    }

    /**
     * Generate token portal unik baru dengan durasi timer tertentu
     */
    public function generatePortalToken(int $durationDays = 7): string
    {
        $token = 'TRK-' . strtoupper(\Illuminate\Support\Str::random(6)) . '-' . date('Ymd') . '-' . strtoupper(\Illuminate\Support\Str::random(8));
        $expiresAt = now()->addDays($durationDays);
        $this->update([
            'portal_token' => $token,
            'portal_expires_at' => $expiresAt,
            'portal_duration_days' => $durationDays,
        ]);

        if ($this->client_id && \Illuminate\Support\Facades\Schema::hasTable('client_portal_tokens')) {
            $tokenHash = hash('sha256', $token);
            $existing = \Illuminate\Support\Facades\DB::table('client_portal_tokens')
                ->where('token_hash', $tokenHash)
                ->first();

            if ($existing) {
                \Illuminate\Support\Facades\DB::table('client_portal_tokens')
                    ->where('id', $existing->id)
                    ->update([
                        'client_id' => $this->client_id,
                        'expires_at' => $expiresAt,
                        'revoked_at' => null,
                        'updated_at' => now(),
                    ]);
            } else {
                \Illuminate\Support\Facades\DB::table('client_portal_tokens')->insert([
                    'id' => (string) \Illuminate\Support\Str::uuid(),
                    'client_id' => $this->client_id,
                    'token_hash' => $tokenHash,
                    'expires_at' => $expiresAt,
                    'revoked_at' => null,
                    'last_used_at' => null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }
        }

        return $token;
    }

    /**
     * URL Portal Klien untuk Shipment ini
     */
    public function getPortalUrlAttribute(): ?string
    {
        if (empty($this->portal_token)) {
            return null;
        }

        return route('portal.track', $this->portal_token);
    }

    /**
     * Nomor Aju Kepabeanan CEISA 4.0 (26 digit) atau fallback project_no
     */
    public function getNomorAjuAttribute(): string
    {
        return $this->ceisaDocument?->nomor_aju ?? $this->project_no;
    }

    /**
     * Cek apakah alur shipment telah mencapai atau melewati tahap Billing Kepabeanan.
     * Setelah billing terbit, dokumen pabean terkunci dari perubahan atau rollback draft.
     */
    public function isBillingLocked(): bool
    {
        return in_array($this->status_tahap, [
            'BILLING_ISSUED', 'BILLING_PAID', 'DO_PROCESSING', 'DO_RELEASED',
            'ARRIVED', 'TRAFFIC_HOLD', 'TRAFFIC_SPPB', 'SPPB_RELEASED', 'NPE_ISSUED', 'TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERY', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED'
        ]) 
        || !empty($this->billing_code) 
        || ($this->ceisaDocument && $this->ceisaDocument->isBillingLocked());
    }

    /**
     * Cek apakah proyek pengapalan masih berstatus DRAFT dan aman dihapus
     * beserta seluruh aset dokumen fisiknya.
     */
    public function isDraftDeletable(): bool
    {
        if ($this->isBillingLocked()) {
            return false;
        }

        $ceisaDoc = $this->ceisaDocument;
        if (!empty($this->nomor_daftar) || !empty($this->no_do) || !empty($ceisaDoc?->nomor_daftar) || !empty($ceisaDoc?->nomor_sppb_npe)) {
            return false;
        }

        $ceisaStatus = strtoupper((string) ($ceisaDoc?->status ?? ''));
        if ($ceisaStatus !== '' && !in_array($ceisaStatus, ['DRAFT', 'REJECT', 'REJECTED', 'SUBMISSION_PENDING_RETRY', 'PENDING'], true)) {
            return false;
        }

        return in_array($this->status_tahap, [
            'DOC_COLLECTING',
            'DOC_READY',
            'HS_DETECTED',
            'DRAFT_REVIEW',
            'CEISA_DRAFT',
        ], true);
    }

    /**
     * Cek apakah moda transportasi adalah Udara / Penerbangan (Air Freight)
     */
    public function getIsAirFreightAttribute(): bool
    {
        $bl = strtoupper($this->attributes['nomor_bl_awb'] ?? '');
        $carrier = strtoupper($this->attributes['nama_kapal'] ?? '');
        $voyage = strtoupper($this->attributes['voyage_no'] ?? '');
        $pol = strtoupper($this->attributes['pelabuhan_muat'] ?? '');
        $pod = strtoupper($this->attributes['pelabuhan_bongkar'] ?? '');

        if (str_contains($bl, 'AWB') || preg_match('/^\d{3}[-\s]?\d{7,8}$/', $bl)) {
            return true;
        }

        if (preg_match('/\b(FLIGHT|AIR|AIRWAYS|AIRLINE|AIRLINES|GARUDA|LION|BATIK|SINGAPORE AIRLINES|CATHAY|EMIRATES|QATAR|BOEING|AIRBUS|LUFTHANSA|FEDEX|CARGOLUX)\b/', $carrier)) {
            return true;
        }

        if (preg_match('/^(GA|SQ|MH|CX|EK|QR|CI|KE|JL|NH|TR|QZ|JT|ID|SJ|QG|LH|KL|AF|BA|TK|SV|FX|5X)[-\s]?\d{2,4}$/', $voyage)) {
            return true;
        }

        if (str_contains($pol, 'AIRPORT') || str_contains($pod, 'AIRPORT') || str_contains($pol, 'BANDARA') || str_contains($pod, 'BANDARA')) {
            return true;
        }

        return false;
    }

    /**
     * Tautan Pelacakan Langsung (Live Radar Pelayaran & Penerbangan)
     */
    public function getTrackingLinksAttribute(): array
    {
        $vessel = trim($this->attributes['nama_kapal'] ?? '');
        $voyage = trim($this->attributes['voyage_no'] ?? '');
        $blAwb = trim($this->attributes['nomor_bl_awb'] ?? '');
        $vendor = $this->shippingVendor;
        $vendorName = strtoupper($vendor?->name ?? $vessel);
        $isAir = $this->is_air_freight;

        $links = [];

        if ($isAir) {
            $flightNo = $voyage ?: $vessel;
            $cleanFlight = preg_replace('/[^A-Za-z0-9]/', '', $flightNo);

            if ($cleanFlight) {
                $links['flightradar24'] = [
                    'name' => 'Flightradar24',
                    'url' => 'https://www.flightradar24.com/data/flights/' . urlencode($cleanFlight),
                    'icon' => 'plane',
                    'badge' => 'Live Radar',
                ];
                $links['flightaware'] = [
                    'name' => 'FlightAware',
                    'url' => 'https://www.flightaware.com/live/flight/' . urlencode($cleanFlight),
                    'icon' => 'globe',
                    'badge' => 'Flight Info',
                ];
            }

            if ($blAwb) {
                $cleanAwb = preg_replace('/[^0-9]/', '', $blAwb);
                $links['aircargo'] = [
                    'name' => 'Air Cargo Tracking',
                    'url' => 'https://www.track-trace.com/aircargo',
                    'icon' => 'box',
                    'badge' => 'AWB Cargo',
                ];
            }
        } else {
            $cleanVessel = preg_replace('/[^\w\s-]/', '', $vessel);
            if ($cleanVessel) {
                $links['marinetraffic'] = [
                    'name' => 'MarineTraffic AIS',
                    'url' => 'https://www.marinetraffic.com/en/ais/index/search/all/keyword:' . urlencode($cleanVessel),
                    'icon' => 'anchor',
                    'badge' => 'Satelit AIS',
                ];
                $links['vesselfinder'] = [
                    'name' => 'VesselFinder',
                    'url' => 'https://www.vesselfinder.com/vessels?name=' . urlencode($cleanVessel),
                    'icon' => 'navigation',
                    'badge' => 'Ship Position',
                ];
            }

            if ($vendor?->portal_url) {
                $links['carrier_portal'] = [
                    'name' => $vendor->name . ' Portal',
                    'url' => $vendor->portal_url,
                    'icon' => 'external-link',
                    'badge' => 'Official Portal',
                ];
            } elseif (str_contains($vendorName, 'MAERSK')) {
                $links['carrier_portal'] = [
                    'name' => 'Maersk Tracking',
                    'url' => $blAwb ? 'https://www.maersk.com/tracking/' . urlencode($blAwb) : 'https://www.maersk.com/tracking',
                    'icon' => 'external-link',
                    'badge' => 'Maersk Line',
                ];
            } elseif (str_contains($vendorName, 'MSC')) {
                $links['carrier_portal'] = [
                    'name' => 'MSC Tracking',
                    'url' => $blAwb ? 'https://www.msc.com/en/track-a-shipment?reference=' . urlencode($blAwb) : 'https://www.msc.com/en/track-a-shipment',
                    'icon' => 'external-link',
                    'badge' => 'MSC Official',
                ];
            } elseif (str_contains($vendorName, 'ONE') || str_contains($vendorName, 'OCEAN NETWORK')) {
                $links['carrier_portal'] = [
                    'name' => 'ONE Line Tracking',
                    'url' => $blAwb ? 'https://ecomm.one-line.com/one-ecom/manage-shipment/cargo-tracking?trackingNumber=' . urlencode($blAwb) : 'https://ecomm.one-line.com/one-ecom/manage-shipment/cargo-tracking',
                    'icon' => 'external-link',
                    'badge' => 'ONE Line',
                ];
            } elseif (str_contains($vendorName, 'CMA')) {
                $links['carrier_portal'] = [
                    'name' => 'CMA CGM Tracking',
                    'url' => 'https://www.cma-cgm.com/ebusiness/tracking/search?SearchBy=BL&SearchValue=' . urlencode($blAwb),
                    'icon' => 'external-link',
                    'badge' => 'CMA CGM',
                ];
            } elseif (str_contains($vendorName, 'EVERGREEN')) {
                $links['carrier_portal'] = [
                    'name' => 'Evergreen Tracking',
                    'url' => 'https://www.shipmentlink.com/servlet/TTrn_Tracking',
                    'icon' => 'external-link',
                    'badge' => 'ShipmentLink',
                ];
            } elseif (str_contains($vendorName, 'WAN HAI')) {
                $links['carrier_portal'] = [
                    'name' => 'Wan Hai Tracking',
                    'url' => 'https://www.wanhai.com/views/cargoTrack/cargoTrack.xhtml',
                    'icon' => 'external-link',
                    'badge' => 'Wan Hai Lines',
                ];
            }

            if ($blAwb) {
                $links['tracktrace'] = [
                    'name' => 'Universal Container Track',
                    'url' => 'https://www.track-trace.com/container',
                    'icon' => 'box',
                    'badge' => 'B/L / Kontainer',
                ];
            }
        }

        return $links;
    }

    /**
     * Batas tanggal akhir H-1 untuk penentuan Alert HIGH ETA & masuk To-Do List.
     */
    public static function etaHighAlertCutoff(?\Carbon\CarbonInterface $referenceDate = null): \Carbon\Carbon
    {
        $base = $referenceDate ? \Carbon\Carbon::parse($referenceDate) : now();

        return $base->copy()->addDay()->endOfDay();
    }

    /**
     * Ambil ringkasan Alert ETA 2 tipe (HIGH <= H-1, MEDIUM >= H-2) serta daftar item prioritasnya
     * untuk digunakan bersama oleh modul DO maupun Traffic.
     *
     * @param  array<int, string>  $activeStatuses
     * @param  callable|null  $scopeFilter
     * @return array{summary:array{high_count:int,medium_count:int,total_alert_count:int},items:\Illuminate\Support\Collection}
     */
    public static function buildEtaAlertMonitoringData(array $activeStatuses, int $limit = 8, ?callable $scopeFilter = null): array
    {
        $cutoffHigh = self::etaHighAlertCutoff();

        $baseQuery = self::withoutGlobalScopes()
            ->whereNull('closed_at')
            ->whereNull('actual_arrival_date')
            ->whereNotNull('eta_date')
            ->whereIn('status_tahap', $activeStatuses);

        if ($scopeFilter !== null) {
            $scopeFilter($baseQuery);
        }

        $highCount = (clone $baseQuery)->where('eta_date', '<=', $cutoffHigh)->count();
        $mediumCount = (clone $baseQuery)->where('eta_date', '>', $cutoffHigh)->count();

        $items = (clone $baseQuery)
            ->with(['client', 'shippingVendor'])
            ->orderByRaw('CASE WHEN eta_date <= ? THEN 0 ELSE 1 END', [$cutoffHigh->toDateTimeString()])
            ->orderBy('eta_date')
            ->limit($limit)
            ->get();

        return [
            'summary' => [
                'high_count' => $highCount,
                'medium_count' => $mediumCount,
                'total_alert_count' => $highCount + $mediumCount,
            ],
            'items' => $items,
        ];
    }

    /**
     * Terapkan filter alert_level ETA ('HIGH' <= H-1 atau 'MEDIUM' >= H-2) ke query Shipment.
     */
    public static function applyEtaAlertFilter($query, ?string $alertLevel): void
    {
        $level = strtoupper(trim((string) $alertLevel));
        if (!in_array($level, ['HIGH', 'MEDIUM'], true)) {
            return;
        }

        $cutoffHigh = self::etaHighAlertCutoff();
        $query->whereNull('actual_arrival_date')->whereNotNull('eta_date');
        if ($level === 'HIGH') {
            $query->where('eta_date', '<=', $cutoffHigh);
        } else {
            $query->where('eta_date', '>', $cutoffHigh);
        }
    }

    /**
     * Informasi Status ETA, Kedatangan Terkini & Level Alert 2 Tipe (HIGH <= H-1 + To-Do, MEDIUM >= H-2)
     */
    public function getEtaStatusInfoAttribute(): array
    {
        if ($this->actual_arrival_date) {
            return [
                'status' => 'ARRIVED',
                'label' => 'SANDAR / TIBA',
                'alert_level' => null,
                'alert_label' => null,
                'h_label' => 'TIBA',
                'days_until_eta' => null,
                'in_todo' => false,
                'color' => 'emerald',
                'badge_class' => 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/30',
                'date_formatted' => $this->actual_arrival_date->format('d/m/Y H:i'),
                'detail' => 'ATA: ' . $this->actual_arrival_date->format('d M Y, H:i'),
                'is_arrived' => true,
            ];
        }

        if ($this->eta_date) {
            $todayStart = now()->startOfDay();
            $eta = $this->eta_date;
            $etaDayStart = $eta->copy()->startOfDay();
            $daysRemaining = (int) $todayStart->diffInDays($etaDayStart, false);

            if ($daysRemaining === 0) {
                return [
                    'status' => 'TODAY',
                    'label' => 'TIBA HARI INI',
                    'alert_level' => 'HIGH',
                    'alert_label' => 'ALERT HIGH',
                    'h_label' => 'H-0 (HARI INI)',
                    'days_until_eta' => 0,
                    'in_todo' => true,
                    'color' => 'rose',
                    'badge_class' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/35 animate-pulse',
                    'date_formatted' => $eta->format('d/m/Y H:i'),
                    'detail' => 'HIGH • ETA Hari Ini (' . $eta->format('H:i') . ')',
                    'is_arrived' => false,
                ];
            }

            if ($daysRemaining < 0) {
                $daysPast = abs($daysRemaining);
                return [
                    'status' => 'OVERDUE',
                    'label' => 'OVERDUE',
                    'alert_level' => 'HIGH',
                    'alert_label' => 'ALERT HIGH',
                    'h_label' => 'OVERDUE H+' . $daysPast,
                    'days_until_eta' => $daysRemaining,
                    'in_todo' => true,
                    'color' => 'rose',
                    'badge_class' => 'bg-rose-500/15 text-rose-700 dark:text-rose-400 border border-rose-500/30',
                    'date_formatted' => $eta->format('d/m/Y H:i'),
                    'detail' => 'HIGH • Lewat ' . $daysPast . ' hari',
                    'is_arrived' => false,
                ];
            }

            if ($daysRemaining === 1) {
                return [
                    'status' => 'H_MINUS_1',
                    'label' => 'ETA H-1 (BESOK)',
                    'alert_level' => 'HIGH',
                    'alert_label' => 'ALERT HIGH',
                    'h_label' => 'H-1',
                    'days_until_eta' => 1,
                    'in_todo' => true,
                    'color' => 'rose',
                    'badge_class' => 'bg-rose-500/15 text-rose-700 dark:text-rose-300 border border-rose-500/35',
                    'date_formatted' => $eta->format('d/m/Y H:i'),
                    'detail' => 'HIGH • H-1 Besok (' . $eta->format('d M Y, H:i') . ')',
                    'is_arrived' => false,
                ];
            }

            return [
                'status' => 'SCHEDULED',
                'label' => 'DALAM PERJALANAN',
                'alert_level' => 'MEDIUM',
                'alert_label' => 'ALERT MEDIUM',
                'h_label' => 'H-' . $daysRemaining,
                'days_until_eta' => $daysRemaining,
                'in_todo' => false,
                'color' => 'amber',
                'badge_class' => 'bg-amber-500/15 text-amber-800 dark:text-amber-300 border border-amber-500/35',
                'date_formatted' => $eta->format('d/m/Y H:i'),
                'detail' => 'MEDIUM • H-' . $daysRemaining . ' (' . $eta->format('d M Y') . ')',
                'is_arrived' => false,
            ];
        }

        if ($this->etd_date) {
            return [
                'status' => 'ETD_SCHEDULED',
                'label' => 'ETD EKSPOR',
                'alert_level' => null,
                'alert_label' => null,
                'h_label' => '-',
                'days_until_eta' => null,
                'in_todo' => false,
                'color' => 'indigo',
                'badge_class' => 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300 border border-indigo-500/25',
                'date_formatted' => $this->etd_date->format('d/m/Y'),
                'detail' => 'ETD ' . $this->etd_date->format('d M Y'),
                'is_arrived' => false,
            ];
        }

        return [
            'status' => 'UNKNOWN',
            'label' => 'BELUM DISET',
            'alert_level' => null,
            'alert_label' => null,
            'h_label' => '-',
            'days_until_eta' => null,
            'in_todo' => false,
            'color' => 'slate',
            'badge_class' => 'bg-black/5 dark:bg-white/10 text-black/50 dark:text-white/50 border border-black/10 dark:border-white/10',
            'date_formatted' => '-',
            'detail' => 'Jadwal belum ditentukan',
            'is_arrived' => false,
        ];
    }

    public function reviewComments()
    {
        return $this->hasMany(DocumentReviewComment::class, 'shipment_id')->orderBy('created_at');
    }

    public function doDocuments()
    {
        return $this->hasMany(DoDocument::class, 'shipment_id')->latest();
    }

    public function doPaymentRequests()
    {
        return $this->hasMany(DoPaymentRequest::class, 'shipment_id')->latest();
    }

    public function expenseRequests()
    {
        return $this->hasMany(ExpenseRequest::class, 'shipment_id')->latest();
    }

    public function stepLogs()
    {
        return $this->hasMany(ShipmentStepLog::class, 'shipment_id')
            ->orderBy('track')
            ->orderBy('step_number');
    }

    public function doExtensions()
    {
        return $this->hasMany(DoExtension::class, 'shipment_id')->orderByDesc('extension_no');
    }

    public function taxInvoices()
    {
        return $this->hasMany(ProjectTaxInvoice::class, 'shipment_id')->latest('tanggal_faktur');
    }

    public function isBillingPaid(): bool
    {
        return !empty($this->billing_paid_at)
            || in_array((string) $this->status_tahap, ['BILLING_PAID', 'DO_PROCESSING', 'DO_RELEASED', 'TRAFFIC_SPPB', 'SPPB_RELEASED', 'TRAFFIC_HOLD', 'TRAFFIC_GATE_OUT', 'GATE_OUT', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED'], true)
            || strtoupper((string) ($this->ceisaDocument?->status_billing ?? '')) === 'PAID';
    }

    public function isDocReviewApproved(): bool
    {
        return ($this->doc_review_status ?? 'PENDING') === 'APPROVED';
    }

    public function requiresDocReviewApprovalBlocking(): bool
    {
        if ($this->isDocReviewApproved()) {
            return false;
        }

        if ($this->doc_review_sent_at !== null || ($this->doc_review_status ?? 'PENDING') === 'CHANGES_REQUESTED') {
            return true;
        }

        if ($this->reviewComments()->where('status', 'OPEN')->exists()) {
            return true;
        }

        return (bool) \App\Models\SystemSetting::get('document_require_review_approval', false);
    }

    /**
     * Terapkan filter status pekerjaan DO ('DRAFT', 'PROSES', 'SELESAI') secara NULL-safe.
     */
    public static function applyDoWorkStatusFilter($query, ?string $workStatus): void
    {
        $status = strtoupper(trim((string) $workStatus));
        if (!in_array($status, [self::WORK_STATUS_DRAFT, self::WORK_STATUS_PROSES, self::WORK_STATUS_SELESAI], true)) {
            return;
        }

        $isDoDone = static function ($q): void {
            $q->where(fn ($sq) => $sq->whereNotNull('status_do')->where('status_do', 'DO_RELEASED'))
                ->orWhere(fn ($sq) => $sq->whereNotNull('status_tahap')->where('status_tahap', 'DO_RELEASED'))
                ->orWhere(fn ($sq) => $sq->whereNotNull('nomor_do')->where('nomor_do', '!=', ''))
                ->orWhereNotNull('closed_at')
                ->orWhere(fn ($sq) => $sq->whereNotNull('status_tahap')->whereIn('status_tahap', self::DO_FINISHED_STAGES));
        };

        $hasDoActivity = static function ($q): void {
            $q->where(fn ($sq) => $sq->whereNotNull('status_do')->whereIn('status_do', ['DO_REQUESTED', 'EMAIL_SENT', 'WAITING_INVOICE', 'WAITING_PAYMENT', 'DO_PROCESSING']))
                ->orWhere(fn ($sq) => $sq->whereNotNull('status_tahap')->whereIn('status_tahap', ['DO_PROCESSING', 'DO_REQUESTED', 'P07_DO_RELEASE']))
                ->orWhereNotNull('do_email_sent_at')
                ->orWhereNotNull('do_requested_at')
                ->orWhereHas('doDocuments')
                ->orWhereHas('doPaymentRequests')
                ->orWhereHas('doExtensions');
        };

        if ($status === self::WORK_STATUS_SELESAI) {
            $query->where($isDoDone);
            return;
        }

        if ($status === self::WORK_STATUS_PROSES) {
            $query->whereNot($isDoDone)->where($hasDoActivity);
            return;
        }

        $query->whereNot($isDoDone)->whereNot($hasDoActivity);
    }

    public function getDoWorkStatusAttribute(): string
    {
        if (
            $this->status_do === 'DO_RELEASED'
            || $this->status_tahap === 'DO_RELEASED'
            || ((string) ($this->nomor_do ?? '') !== '')
            || $this->closed_at !== null
            || in_array((string) $this->status_tahap, self::DO_FINISHED_STAGES, true)
        ) {
            return self::WORK_STATUS_SELESAI;
        }

        $hasDoDocs = $this->relationLoaded('doDocuments') ? $this->doDocuments->isNotEmpty() : $this->doDocuments()->exists();
        $hasDoPayments = $this->relationLoaded('doPaymentRequests') ? $this->doPaymentRequests->isNotEmpty() : $this->doPaymentRequests()->exists();
        $hasDoExtensions = $this->relationLoaded('doExtensions') ? $this->doExtensions->isNotEmpty() : $this->doExtensions()->exists();

        if (
            in_array((string) $this->status_do, ['DO_REQUESTED', 'EMAIL_SENT', 'WAITING_INVOICE', 'WAITING_PAYMENT', 'DO_PROCESSING'], true)
            || in_array((string) $this->status_tahap, ['DO_PROCESSING', 'DO_REQUESTED', 'P07_DO_RELEASE'], true)
            || $this->do_email_sent_at !== null
            || $this->do_requested_at !== null
            || $hasDoDocs
            || $hasDoPayments
            || $hasDoExtensions
        ) {
            return self::WORK_STATUS_PROSES;
        }

        return self::WORK_STATUS_DRAFT;
    }

    public function getDoWorkStatusMetaAttribute(): array
    {
        return self::workStatusMeta($this->do_work_status);
    }

    /**
     * Terapkan filter status pekerjaan Traffic ('DRAFT', 'PROSES', 'SELESAI') secara NULL-safe.
     */
    public static function applyTrafficWorkStatusFilter($query, ?string $workStatus): void
    {
        $status = strtoupper(trim((string) $workStatus));
        if (!in_array($status, [self::WORK_STATUS_DRAFT, self::WORK_STATUS_PROSES, self::WORK_STATUS_SELESAI], true)) {
            return;
        }

        $isTrafficDone = static function ($q): void {
            $q->whereNotNull('closed_at')
                ->orWhereNotNull('pod_signed_at')
                ->orWhere(fn ($sq) => $sq->whereNotNull('status_tahap')->whereIn('status_tahap', self::TRAFFIC_FINISHED_STAGES));
        };

        $hasTrafficActivity = static function ($q): void {
            $q->where(fn ($sq) => $sq->whereNotNull('status_tahap')->whereIn('status_tahap', self::TRAFFIC_IN_PROGRESS_STAGES))
                ->orWhereNotNull('gate_out_at')
                ->orWhere(fn ($sq) => $sq->whereNotNull('truck_plate_number')->where('truck_plate_number', '!=', ''))
                ->orWhere(fn ($sq) => $sq->whereNotNull('surat_jalan_number')->where('surat_jalan_number', '!=', ''))
                ->orWhere(fn ($sq) => $sq->whereNotNull('spjm_received')->where('spjm_received', true))
                ->orWhere(fn ($sq) => $sq->whereNotNull('sppb_received')->where('sppb_received', true))
                ->orWhere(fn ($sq) => $sq->whereNotNull('npd_received')->where('npd_received', true))
                ->orWhere(fn ($sq) => $sq->whereNotNull('dnp_received')->where('dnp_received', true))
                ->orWhere(fn ($sq) => $sq->whereNotNull('nhi_received')->where('nhi_received', true))
                ->orWhere(fn ($sq) => $sq->whereNotNull('customs_channel')->whereIn('customs_channel', ['KUNING', 'MERAH', 'HOLD']))
                ->orWhereHas('inspectionPhotos')
                ->orWhereHas('operationCosts')
                ->orWhereHas('expenseRequests');
        };

        if ($status === self::WORK_STATUS_SELESAI) {
            $query->where($isTrafficDone);
            return;
        }

        if ($status === self::WORK_STATUS_PROSES) {
            $query->whereNot($isTrafficDone)->where($hasTrafficActivity);
            return;
        }

        $query->whereNot($isTrafficDone)->whereNot($hasTrafficActivity);
    }

    public function getTrafficWorkStatusAttribute(): string
    {
        if (
            $this->closed_at !== null
            || $this->pod_signed_at !== null
            || in_array((string) $this->status_tahap, self::TRAFFIC_FINISHED_STAGES, true)
        ) {
            return self::WORK_STATUS_SELESAI;
        }

        $hasPhotos = $this->relationLoaded('inspectionPhotos') ? $this->inspectionPhotos->isNotEmpty() : $this->inspectionPhotos()->exists();
        $hasCosts = $this->relationLoaded('operationCosts') ? $this->operationCosts->isNotEmpty() : $this->operationCosts()->exists();
        $hasExpenses = $this->relationLoaded('expenseRequests') ? $this->expenseRequests->isNotEmpty() : $this->expenseRequests()->exists();

        if (
            in_array((string) $this->status_tahap, self::TRAFFIC_IN_PROGRESS_STAGES, true)
            || $this->gate_out_at !== null
            || ((string) ($this->truck_plate_number ?? '') !== '')
            || ((string) ($this->surat_jalan_number ?? '') !== '')
            || (bool) $this->spjm_received
            || (bool) $this->sppb_received
            || (bool) $this->npd_received
            || (bool) $this->dnp_received
            || (bool) $this->nhi_received
            || in_array(strtoupper((string) ($this->customs_channel ?? '')), ['KUNING', 'MERAH', 'HOLD'], true)
            || $hasPhotos
            || $hasCosts
            || $hasExpenses
        ) {
            return self::WORK_STATUS_PROSES;
        }

        return self::WORK_STATUS_DRAFT;
    }

    public function getTrafficWorkStatusMetaAttribute(): array
    {
        return self::workStatusMeta($this->traffic_work_status);
    }

    public static function workStatusMeta(string $status): array
    {
        return match (strtoupper(trim($status))) {
            self::WORK_STATUS_SELESAI => [
                'code' => self::WORK_STATUS_SELESAI,
                'label' => 'Selesai',
                'badge_class' => 'bg-emerald-50 text-emerald-700 border border-emerald-200/80 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800/60',
                'dot_class' => 'bg-emerald-500',
            ],
            self::WORK_STATUS_PROSES => [
                'code' => self::WORK_STATUS_PROSES,
                'label' => 'Di Proses',
                'badge_class' => 'bg-amber-50 text-amber-800 border border-amber-200/80 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800/60',
                'dot_class' => 'bg-amber-500',
            ],
            default => [
                'code' => self::WORK_STATUS_DRAFT,
                'label' => 'Draft',
                'badge_class' => 'bg-slate-100 text-slate-700 border border-slate-200/80 dark:bg-white/[0.08] dark:text-slate-200 dark:border-white/10',
                'dot_class' => 'bg-slate-400',
            ],
        };
    }
}



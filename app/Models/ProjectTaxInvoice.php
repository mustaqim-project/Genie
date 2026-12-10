<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\SoftDeletes;

class ProjectTaxInvoice extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    public const DIRECTION_KELUARAN = 'KELUARAN';
    public const DIRECTION_MASUKAN = 'MASUKAN';

    public const STATUS_DRAFT = 'DRAFT';
    public const STATUS_READY_UPLOAD = 'READY_UPLOAD';
    public const STATUS_UPLOADED_CORETAX = 'UPLOADED_CORETAX';
    public const STATUS_APPROVED_DJP = 'APPROVED_DJP';
    public const STATUS_REPORTED_SPT = 'REPORTED_SPT';
    public const STATUS_REPLACED = 'REPLACED';

    public const REPORTING_STATUSES = [
        self::STATUS_DRAFT => 'Draft Faktur Pajak',
        self::STATUS_READY_UPLOAD => 'Siap Upload Coretax',
        self::STATUS_UPLOADED_CORETAX => 'Terunggah ke Coretax',
        self::STATUS_APPROVED_DJP => 'Approved DJP (e-Faktur Sah)',
        self::STATUS_REPORTED_SPT => 'Dilaporkan SPT Masa PPN',
        self::STATUS_REPLACED => 'Diganti / Pembetulan',
    ];

    public const KODE_TRANSAKSI_OPTIONS = [
        '04' => '04 - DPP Nilai Lain (Jasa Forwarding / PMK 71/2022)',
        '01' => '01 - Penyerahan Normal Non-Pemungut PPN',
        '02' => '02 - Penyerahan ke Bendaharawan Pemerintah',
        '03' => '03 - Penyerahan ke Pemungut PPN Lainnya (BUMN)',
        '07' => '07 - PPN Tidak Dipungut (Kawasan Berikat / FTZ)',
        '08' => '08 - PPN Dibebaskan',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'shipment_id',
        'client_invoice_id',
        'tax_direction',
        'faktur_kode_transaksi',
        'nomor_faktur_pajak',
        'tanggal_faktur',
        'masa_pajak',
        'tahun_pajak',
        'npwp_lawan_transaksi',
        'nama_lawan_transaksi',
        'dpp_idr',
        'dpp_nilai_lain_idr',
        'ppn_idr',
        'ppnbm_idr',
        'reporting_status',
        'reported_at',
        'coretax_reference',
        'efaktur_file_path',
        'efaktur_file_name',
        'efaktur_mime_type',
        'efaktur_file_size_kb',
        'coretax_parsed_meta',
        'notes',
        'recorded_by_user_id',
        'reported_by_user_id',
    ];

    protected $casts = [
        'tanggal_faktur' => 'date',
        'reported_at' => 'datetime',
        'dpp_idr' => 'decimal:2',
        'dpp_nilai_lain_idr' => 'decimal:2',
        'ppn_idr' => 'decimal:2',
        'ppnbm_idr' => 'decimal:2',
        'tahun_pajak' => 'integer',
        'efaktur_file_size_kb' => 'integer',
        'coretax_parsed_meta' => 'array',
    ];

    public function shipment(): BelongsTo
    {
        return $this->belongsTo(Shipment::class, 'shipment_id');
    }

    public function clientInvoice(): BelongsTo
    {
        return $this->belongsTo(ClientInvoice::class, 'client_invoice_id');
    }

    public function recorder(): BelongsTo
    {
        return $this->belongsTo(User::class, 'recorded_by_user_id');
    }

    public function reporter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reported_by_user_id');
    }

    public function getStatusLabelAttribute(): string
    {
        return self::REPORTING_STATUSES[$this->reporting_status] ?? (string) $this->reporting_status;
    }
}

<?php

namespace App\Models;

use App\Traits\Auditable;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;

class Client extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    public const CLIENT_TYPES = [
        'IMPORTIR_UMUM' => 'Importir Umum (API-U)',
        'IMPORTIR_PRODUSEN' => 'Importir Produsen (API-P)',
        'EKSPORTIR' => 'Eksportir Resmi',
        'IMPORTIR_EKSPORTIR' => 'Importir & Eksportir',
        'PPJK_PARTNER' => 'Mitra PPJK / Forwarder',
    ];

    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'code',
        'name',
        'npwp',
        'nib',
        'client_type',
        'email',
        'phone',
        'pic_name',
        'address',
        'city',
        'latitude',
        'longitude',
        'surat_kuasa_expired_at',
        'credit_limit_idr',
        'payment_terms_days',
        'notes',
        'is_active',
    ];

    protected $casts = [
        'latitude' => 'float',
        'longitude' => 'float',
        'surat_kuasa_expired_at' => 'date',
        'credit_limit_idr' => 'float',
        'payment_terms_days' => 'integer',
        'is_active' => 'boolean',
    ];

    public function getClientTypeLabelAttribute(): string
    {
        return self::CLIENT_TYPES[$this->client_type ?? 'IMPORTIR_UMUM'] ?? 'Importir Umum (API-U)';
    }

    /**
     * Alias atribut nama_perusahaan untuk kompatibilitas MoM ERP
     */
    public function getNamaPerusahaanAttribute(): string
    {
        return $this->name ?? '';
    }

    public function shipments()
    {
        return $this->hasMany(Shipment::class);
    }

    public function quotations()
    {
        return $this->hasMany(Quotation::class);
    }

    public function invoices()
    {
        return $this->hasMany(ClientInvoice::class);
    }

    public function deposits()
    {
        return $this->hasMany(ClientDeposit::class)->latest('tanggal');
    }

    public function depositUsages()
    {
        return $this->hasMany(ClientDepositUsage::class)->latest('tanggal');
    }

    public function hsCodes()
    {
        return $this->hasMany(ClientHsCode::class)->latest('created_at');
    }

    public function contacts()
    {
        return $this->hasMany(CrmContact::class, 'client_id')->orderByDesc('is_primary')->orderBy('name');
    }

    public function warehouses()
    {
        return $this->hasMany(ClientWarehouse::class, 'client_id')->orderByDesc('is_default')->orderBy('name');
    }

    public function getSaldoDepositAktifAttribute(): float
    {
        return (float) $this->deposits()->where('status', 'CONFIRMED')->sum('saldo_sisa');
    }

    /**
     * Hitung sisa hari masa berlaku Surat Kuasa PPJK dalam hari kalender.
     */
    public function suratKuasaRemainingDays(): ?int
    {
        if (!$this->surat_kuasa_expired_at) {
            return null;
        }

        return (int) Carbon::today()->diffInDays($this->surat_kuasa_expired_at->copy()->startOfDay(), false);
    }

    /**
     * BR-03: Klien wajib aktif dan memiliki Surat Kuasa PPJK yang berlaku minimal $minDays hari kalender.
     */
    public function hasValidSuratKuasa(int $minDays = 30): bool
    {
        if (!$this->is_active || !$this->surat_kuasa_expired_at) {
            return false;
        }

        $remaining = $this->suratKuasaRemainingDays();
        return $remaining !== null && $remaining >= $minDays;
    }

    /**
     * Pesan penolakan standar BR-03 untuk ditampilkan ke pengguna/API.
     */
    public function suratKuasaFailureReason(int $minDays = 30): string
    {
        if (!$this->is_active) {
            return "Klien [{$this->name}] berstatus NON-AKTIF. Pembukaan quotation atau proyek shipment baru diblokir.";
        }

        if (!$this->surat_kuasa_expired_at) {
            return "Surat kuasa PPJK klien [{$this->name}] belum terdaftar. Lengkapi surat kuasa (masa berlaku minimal {$minDays} hari kalender) sebelum melanjutkan.";
        }

        $remaining = $this->suratKuasaRemainingDays() ?? -1;
        $expDate = $this->surat_kuasa_expired_at->format('d/m/Y');

        if ($remaining < 0) {
            return "Surat kuasa PPJK klien [{$this->name}] telah kedaluwarsa pada {$expDate}. Pembukaan quotation atau proyek shipment baru diblokir (BR-03).";
        }

        return "Masa berlaku Surat Kuasa PPJK klien [{$this->name}] tersisa {$remaining} hari (berakhir {$expDate}), kurang dari batas minimum {$minDays} hari kalender (BR-03).";
    }
}

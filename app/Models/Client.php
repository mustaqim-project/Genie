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
        'kyc_status',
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

    public function shippingAccounts()
    {
        return $this->hasMany(ClientShippingAccount::class, 'client_id')->latest();
    }

    /**
     * Ringkasan berkas legalitas tersimpan di private vault (NIB, NPWP, KTP, Surat Kuasa, Akta/SK).
     *
     * @return array<int, array{filename: string, doc_type: string}>
     */
    public function getLegalFilesMetaAttribute(): array
    {
        try {
            $files = \Illuminate\Support\Facades\Storage::disk('private')->files("clients/{$this->id}");
        } catch (\Throwable) {
            return [];
        }

        return collect($files)->map(function (string $path) {
            $name = basename($path);
            $lower = strtolower($name);
            $type = 'LAINNYA';
            if (str_starts_with($lower, 'nib_')) {
                $type = 'NIB';
            } elseif (str_starts_with($lower, 'npwp_')) {
                $type = 'NPWP';
            } elseif (str_starts_with($lower, 'ktp_')) {
                $type = 'KTP';
            } elseif (str_starts_with($lower, 'surat_kuasa_')) {
                $type = 'SURAT_KUASA';
            } elseif (str_starts_with($lower, 'akta_sk_')) {
                $type = 'AKTA_SK';
            } elseif (str_starts_with($lower, 'api_')) {
                $type = 'API';
            }

            return ['filename' => $name, 'doc_type' => $type];
        })->values()->all();
    }

    /**
     * Audit kelengkapan KYC legal customer baru (NIB, NPWP, KTP, Surat Kuasa).
     *
     * @return array<string, mixed>
     */
    public function getLegalCompletenessAttribute(): array
    {
        $uploadedTypes = collect($this->legal_files_meta)->pluck('doc_type')->unique()->all();
        $hasNpwp = !empty($this->npwp);
        $hasNib = !empty($this->nib);
        $hasKtpFile = in_array('KTP', $uploadedTypes, true);
        $hasNpwpFile = in_array('NPWP', $uploadedTypes, true);
        $hasNibFile = in_array('NIB', $uploadedTypes, true);
        $hasSkFile = in_array('SURAT_KUASA', $uploadedTypes, true);
        $hasValidSkDate = $this->hasValidSuratKuasa(30);

        $scoreParts = [$hasNpwp, $hasNib, $hasKtpFile || $hasNpwpFile || $hasNibFile, $hasValidSkDate];
        $completed = count(array_filter($scoreParts));

        return [
            'has_npwp' => $hasNpwp,
            'has_nib' => $hasNib,
            'has_ktp_file' => $hasKtpFile,
            'has_npwp_file' => $hasNpwpFile,
            'has_nib_file' => $hasNibFile,
            'has_surat_kuasa_file' => $hasSkFile,
            'has_akta_file' => in_array('AKTA_SK', $uploadedTypes, true),
            'has_api_file' => in_array('API', $uploadedTypes, true),
            'has_valid_surat_kuasa' => $hasValidSkDate,
            'is_complete' => $hasNpwp && $hasNib && $hasKtpFile && $hasValidSkDate,
            'score_pct' => (int) round(($completed / 4) * 100),
            'uploaded_types' => $uploadedTypes,
            'missing_items' => array_values(array_filter([
                !$hasNpwp ? 'Nomor NPWP' : null,
                !$hasNib ? 'Nomor NIB' : null,
                !$hasKtpFile ? 'Scan KTP PIC/Direktur' : null,
                !$hasValidSkDate ? 'Masa Berlaku Surat Kuasa PPJK' : null,
            ])),
        ];
    }

    /**
     * Simpan berkas legalitas customer dari request (mendukung 6 field spesifik, doc_type + file/files[], serta extra_legal_files[]).
     *
     * @return array<int, string> Daftar nama file yang tersimpan
     */
    public function storeLegalFilesFromRequest(\Illuminate\Http\Request $request): array
    {
        $saved = [];
        $disk = \Illuminate\Support\Facades\Storage::disk('private');

        $fieldMap = [
            'nib_file' => 'nib',
            'npwp_file' => 'npwp',
            'ktp_file' => 'ktp',
            'surat_kuasa_file' => 'surat_kuasa',
            'akta_sk_file' => 'akta_sk',
            'api_file' => 'api',
        ];

        $storeOne = function (\Illuminate\Http\UploadedFile $file, string $prefix) use ($disk, &$saved): void {
            if (!$file->isValid()) {
                return;
            }
            $ext = strtolower($file->getClientOriginalExtension() ?: 'pdf');
            $filename = $prefix . '_' . time() . '_' . \Illuminate\Support\Str::random(4) . '.' . $ext;
            $disk->putFileAs("clients/{$this->id}", $file, $filename);
            $saved[] = $filename;
        };

        foreach ($fieldMap as $field => $prefix) {
            if ($request->hasFile($field)) {
                $uploaded = $request->file($field);
                $items = is_array($uploaded) ? $uploaded : [$uploaded];
                foreach ($items as $file) {
                    if ($file instanceof \Illuminate\Http\UploadedFile) {
                        $storeOne($file, $prefix);
                    }
                }
            }
        }

        if ($request->filled('doc_type')) {
            $prefix = strtolower((string) $request->input('doc_type'));
            if ($request->hasFile('file')) {
                $uploaded = $request->file('file');
                $items = is_array($uploaded) ? $uploaded : [$uploaded];
                foreach ($items as $file) {
                    if ($file instanceof \Illuminate\Http\UploadedFile) {
                        $storeOne($file, $prefix);
                    }
                }
            }
            if ($request->hasFile('files')) {
                foreach ((array) $request->file('files') as $file) {
                    if ($file instanceof \Illuminate\Http\UploadedFile) {
                        $storeOne($file, $prefix);
                    }
                }
            }
        }

        if ($request->hasFile('extra_legal_files')) {
            foreach ((array) $request->file('extra_legal_files') as $file) {
                if (!$file instanceof \Illuminate\Http\UploadedFile) {
                    continue;
                }
                $origBase = pathinfo((string) $file->getClientOriginalName(), PATHINFO_FILENAME);
                $slug = \Illuminate\Support\Str::slug($origBase, '_');
                $slug = substr($slug ?: 'dokumen', 0, 32);
                $storeOne($file, 'lainnya_' . $slug);
            }
        }

        return $saved;
    }

    /**
     * Perbarui status KYC dan sinkronkan KPI Step 1 (DRAFTER_01_LEGAL_CUSTOMER) pada seluruh proyek aktif klien
     * tanpa mengganggu / memblokir penyusunan PIB/PEB (Step 2) yang berjalan paralel.
     */
    public function syncDrafterLegalKpiAcrossShipments(?string $actorId = null): string
    {
        $status = $this->refreshKycStatus();
        $isComplete = (bool) ($this->legal_completeness['is_complete'] ?? false);

        try {
            $kpi = app(\App\Services\Shipment\WorkflowStepKpiService::class);
            $activeShipments = $this->shipments()->whereNull('closed_at')->get();

            foreach ($activeShipments as $shipment) {
                $kpi->ensureInitialized($shipment);
                if ($isComplete) {
                    $kpi->completeStep(
                        $shipment,
                        \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                        'DRAFTER_01_LEGAL_CUSTOMER',
                        $actorId,
                        'Legalitas customer lengkap (NIB, NPWP, KTP, Surat Kuasa).'
                    );
                } else {
                    $kpi->startStep(
                        $shipment,
                        \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                        'DRAFTER_01_LEGAL_CUSTOMER',
                        $actorId,
                        'Pembaruan data legalitas customer (berjalan paralel dengan PIB/PEB).'
                    );
                }
            }
        } catch (\Throwable) {
        }

        return $status;
    }

    public function refreshKycStatus(): string
    {
        $comp = $this->legal_completeness;
        $status = $comp['is_complete']
            ? 'COMPLETE'
            : (($this->surat_kuasa_expired_at && !$this->hasValidSuratKuasa(1)) ? 'EXPIRED' : 'PENDING');

        if ($this->kyc_status !== $status) {
            $this->updateQuietly(['kyc_status' => $status]);
        }

        return $status;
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

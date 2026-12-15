<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;

class CeisaDocument extends Model
{
    use HasFactory, HasUuids, SoftDeletes, Auditable;

    protected static function booted(): void
    {
        $flushKpiCache = static function (): void {
            Cache::forget('ceisa_lartas_kpi_20');
            Cache::forget('ceisa_lartas_kpi_30');
        };

        static::saved($flushKpiCache);
        static::deleted($flushKpiCache);
    }

    protected $table = 'ceisa_documents';
    protected $keyType = 'string';
    public $incrementing = false;

    protected $fillable = [
        'nomor_aju',
        'jenis_dokumen',
        'nomor_daftar',
        'tanggal_daftar',
        'kode_kantor',
        'nama_kantor',
        'ceisa_header_id',
        'status',
        'status_description',
        'jalur',
        'kode_valuta',
        'ndbm_kurs',
        'total_nilai',
        'total_nilai_idr',
        'total_bruto',
        'total_netto',
        'total_kemasan',
        'total_kontainer',
        'total_barang',
        'nama_perusahaan_lokal',
        'npwp_perusahaan_lokal',
        'nama_mitra_luar_negeri',
        'negara_mitra_luar_negeri',
        'nomor_bc11',
        'tanggal_bc11',
        'pos_bc11',
        'subpos_bc11',
        'kode_tutup_pu',
        'kode_tps',
        'tanggal_tiba',
        'pic_pembuat',
        'telepon_pembuat',
        'lokasi_siap_periksa',
        'tanggal_periksa',
        'bank_kode',
        'bank_nama',
        'is_schema_valid',
        'schema_validation_message',
        'version_number',
        'payload_sha256',
        'submitted_at',
        'submitted_by',
        'retry_count',
        'last_correlation_id',
        'kode_billing',
        'total_billing',
        'tgl_jatuh_tempo_billing',
        'status_billing',
        'nomor_sppb_npe',
        'tanggal_sppb_npe',
        'raw_payload',
        'last_response',
    ];

    protected $casts = [
        'tanggal_daftar' => 'date',
        'tanggal_bc11' => 'date',
        'tanggal_tiba' => 'date',
        'tanggal_periksa' => 'date',
        'is_schema_valid' => 'boolean',
        'version_number' => 'integer',
        'retry_count' => 'integer',
        'submitted_at' => 'datetime',
        'tgl_jatuh_tempo_billing' => 'datetime',
        'tanggal_sppb_npe' => 'datetime',
        'ndbm_kurs' => 'decimal:2',
        'total_nilai' => 'decimal:2',
        'total_nilai_idr' => 'decimal:2',
        'total_bruto' => 'decimal:4',
        'total_netto' => 'decimal:4',
        'raw_payload' => 'array',
        'last_response' => 'array',
    ];

    public function logs()
    {
        return $this->hasMany(CeisaApiLog::class, 'nomor_aju', 'nomor_aju')->orderByDesc('created_at');
    }

    public function versions()
    {
        return $this->hasMany(CeisaDocumentVersion::class, 'ceisa_document_id')->orderByDesc('version_number');
    }

    public function shipment()
    {
        return $this->hasOne(Shipment::class, 'ceisa_document_id')->withoutGlobalScope('client_access');
    }

    public function ensureShipment(): Shipment
    {
        return app(\App\Services\Shipment\ShipmentWorkflowService::class)->ensureShipmentForCeisaDocument($this);
    }

    public function getPayloadAttribute(): array
    {
        return $this->raw_payload ?? [];
    }

    public function getJenisDokumenLabelAttribute(): string
    {
        return match ($this->jenis_dokumen) {
            '20' => 'BC 2.0 (Impor / PIB)',
            '30' => 'BC 3.0 (Ekspor / PEB)',
            default => 'BC ' . $this->jenis_dokumen,
        };
    }

    public function getStatusBadgeClassAttribute(): string
    {
        return match ($this->status) {
            'DRAFT' => 'bg-slate-100 text-slate-700 dark:bg-slate-800 dark:text-slate-300',
            'SUBMITTED', 'TERKIRIM', 'PROSES' => 'bg-blue-100 text-blue-700 dark:bg-blue-900/30 dark:text-blue-400',
            'BILLING' => 'bg-amber-100 text-amber-700 dark:bg-amber-900/30 dark:text-amber-400',
            'JALUR_HIJAU', 'SPPB', 'NPE' => 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-400',
            'JALUR_KUNING' => 'bg-yellow-100 text-yellow-700 dark:bg-yellow-900/30 dark:text-yellow-400',
            'JALUR_MERAH' => 'bg-rose-100 text-rose-700 dark:bg-rose-900/30 dark:text-rose-400',
            'SUBMISSION_PENDING_RETRY' => 'bg-orange-100 text-orange-700 dark:bg-orange-950/50 dark:text-orange-300 border border-orange-300/60',
            'REJECT' => 'bg-red-100 text-red-700 dark:bg-red-900/30 dark:text-red-400',
            default => 'bg-gray-100 text-gray-700 dark:bg-gray-800 dark:text-gray-300',
        };
    }

    public function getStatusTerakhirAttribute(): ?string
    {
        return $this->status_description ?? $this->status;
    }

    /**
     * Get per-application-lifecycle HS Code Lartas cache (auto-isolated across tests & Octane workers).
     *
     * @return array<string, array{has_lartas: bool, lartas: ?string}>
     */
    protected static function getLartasHsCache(): array
    {
        return app()->bound('ceisa.lartas_hs_cache') ? app('ceisa.lartas_hs_cache') : [];
    }

    /**
     * @param array<string, array{has_lartas: bool, lartas: ?string}> $cache
     */
    protected static function setLartasHsCache(array $cache): void
    {
        app()->instance('ceisa.lartas_hs_cache', $cache);
    }

    /**
     * Batch-preload Lartas metadata from hs_codes table for a collection of CeisaDocuments (1 SQL query total).
     */
    public static function preloadLartasCache(iterable $documents): void
    {
        $cache = self::getLartasHsCache();
        $codes = [];
        foreach ($documents as $doc) {
            $rawPayload = $doc->raw_payload;
            if (is_string($rawPayload)) {
                $rawPayload = json_decode($rawPayload, true);
            }
            $barangList = is_array($rawPayload['barang'] ?? null) ? $rawPayload['barang'] : [];
            foreach ($barangList as $b) {
                if (!is_array($b)) {
                    continue;
                }
                $pos = preg_replace('/[^0-9]/', '', (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kode_hs'] ?? ''))));
                if ($pos !== '' && !isset($cache[$pos])) {
                    $codes[$pos] = true;
                }
            }
        }

        if (empty($codes)) {
            return;
        }

        $uniqueCodes = array_keys($codes);
        try {
            $dbRows = \App\Models\HsCode::query()
                ->whereIn(\Illuminate\Support\Facades\DB::raw("REPLACE(REPLACE(REPLACE(code, '.', ''), ' ', ''), '-', '')"), $uniqueCodes)
                ->get(['code', 'has_lartas', 'lartas_desc']);

            foreach ($dbRows as $row) {
                $clean = preg_replace('/[^0-9]/', '', (string) $row->code);
                $cache[$clean] = [
                    'has_lartas' => (bool) $row->has_lartas,
                    'lartas' => $row->lartas_desc ?: ($row->has_lartas ? 'Wajib Perizinan K/L' : 'Bebas Lartas'),
                ];
            }
        } catch (\Throwable $e) {
            // Abaikan jika tabel hs_codes belum tersedia
        }

        try {
            $hsService = app(\App\Services\Ceisa\CeisaHsCodeService::class);
            foreach ($uniqueCodes as $cleanCode) {
                if (!isset($cache[$cleanCode])) {
                    try {
                        $tariff = $hsService->getTariffAndLartas($cleanCode, false);
                        $cache[$cleanCode] = [
                            'has_lartas' => !empty($tariff['has_lartas']),
                            'lartas' => $tariff['lartas'] ?? null,
                        ];
                    } catch (\Throwable $e) {
                        $cache[$cleanCode] = [
                            'has_lartas' => false,
                            'lartas' => 'Bebas Lartas',
                        ];
                    }
                }
            }
        } catch (\Throwable $e) {
            // Abaikan kegagalan inisialisasi service agar halaman index tetap terbuka
        }

        self::setLartasHsCache($cache);
    }

    /**
     * Dapatkan analisis dan status lartas produk pada dokumen ini.
     *
     * @return array<string, mixed>
     */
    public function getLartasInfoAttribute(): array
    {
        $rawPayload = $this->raw_payload;
        if (is_string($rawPayload)) {
            $rawPayload = json_decode($rawPayload, true);
        }
        $barang = is_array($rawPayload['barang'] ?? null) ? $rawPayload['barang'] : [];
        $totalBarang = count($barang);
        $lartasBarang = [];
        $nonLartasBarang = [];

        $cache = self::getLartasHsCache();
        $missingCodes = [];
        foreach ($barang as $b) {
            if (!is_array($b)) {
                continue;
            }
            $pos = preg_replace('/[^0-9]/', '', (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kode_hs'] ?? ''))));
            if ($pos !== '' && empty($b['has_lartas']) && !isset($cache[$pos])) {
                $missingCodes[] = $pos;
            }
        }
        if (!empty($missingCodes)) {
            self::preloadLartasCache([$this]);
            $cache = self::getLartasHsCache();
        }

        foreach ($barang as $b) {
            if (!is_array($b)) {
                continue;
            }
            $pos = preg_replace('/[^0-9]/', '', (string) ($b['posTarif'] ?? ($b['hs_code'] ?? ($b['kode_hs'] ?? ''))));
            $uraian = $b['uraian'] ?? ($b['uraian_barang'] ?? ($b['description'] ?? 'Barang'));

            $hasLartas = !empty($b['has_lartas']) || (($b['pernyataanLartas'] ?? 'T') === 'Y');
            $lartasDesc = $b['lartas'] ?? ($b['lartas_info'] ?? null);

            if ($pos !== '' && isset($cache[$pos])) {
                if (!empty($cache[$pos]['has_lartas'])) {
                    $hasLartas = true;
                    $lartasDesc = $lartasDesc ?: ($cache[$pos]['lartas'] ?? 'Wajib Perizinan K/L');
                }
            }

            $itemData = [
                'pos' => $pos,
                'uraian' => $uraian,
                'has_lartas' => $hasLartas,
                'lartas' => $lartasDesc ?: 'Bebas Lartas',
            ];

            if ($hasLartas) {
                $lartasBarang[] = $itemData;
            } else {
                $nonLartasBarang[] = $itemData;
            }
        }

        return [
            'has_lartas' => count($lartasBarang) > 0,
            'total_products' => $totalBarang,
            'lartas_count' => count($lartasBarang),
            'non_lartas_count' => count($nonLartasBarang),
            'lartas_items' => $lartasBarang,
            'non_lartas_items' => $nonLartasBarang,
            'primary_lartas' => count($lartasBarang) > 0 ? ($lartasBarang[0]['lartas'] ?? 'Wajib Perizinan K/L') : null,
        ];
    }

    /**
     * Cek apakah dokumen telah mencapai tahap Billing atau sesudahnya (Terkunci & Tidak Dapat Diedit).
     * Dokumen yang telah terbit Billing MPN G3 atau SPPB/NPE terkunci secara fiskal & hukum di DJBC.
     */
    public function isBillingLocked(): bool
    {
        if (
            in_array(strtoupper((string) $this->status), ['REJECT', 'REJECTED'], true)
            && empty($this->kode_billing)
            && empty($this->nomor_sppb_npe)
        ) {
            return false;
        }

        return in_array($this->status, ['BILLING', 'SPPB', 'NPE', 'JALUR_HIJAU', 'JALUR_KUNING', 'JALUR_MERAH'])
            || !empty($this->kode_billing)
            || !empty($this->nomor_sppb_npe)
            || ($this->shipment && (
                in_array($this->shipment->status_tahap, [
                    'BILLING_ISSUED', 'BILLING_PAID', 'DO_PROCESSING', 'DO_RELEASED',
                    'ARRIVED', 'TRAFFIC_HOLD', 'SPPB_RELEASED', 'GATE_OUT', 'DELIVERY', 'DELIVERED_POD', 'COMPLETED'
                ]) || !empty($this->shipment->billing_code)
            ));
    }

    /**
     * Cek apakah dokumen ini merupakan hasil penarikan (Tarik Data) langsung dari CEISA API,
     * bukan dibuat dari formulir lokal GENIE.
     */
    public function isFromCeisaPull(): bool
    {
        // 0. Penanda eksplisit dokumen hasil tarik data CEISA (tetap akurat meski staf melengkapi raw_payload)
        if (is_array($this->raw_payload) && (($this->raw_payload['_source'] ?? null) === 'CEISA_PULL')) {
            return true;
        }

        // 0b. Dokumen yang disusun dan disubmit dari GENIE tidak boleh pernah melewati kunci fiskal Billing/SPPB/NPE
        if (!empty($this->submitted_at) || !empty($this->submitted_by)) {
            return false;
        }

        // 0c. Dokumen dengan daftar barang lengkap buatan form GENIE (bukan stub tarik CEISA)
        if (is_array($this->raw_payload) && !empty($this->raw_payload['barang'])) {
            return false;
        }

        // 1. Memiliki last_response dari CEISA namun raw_payload kosong atau minimal
        if (!empty($this->last_response)) {
            if (empty($this->raw_payload)) {
                return true;
            }
            if (isset($this->last_response['dataStatus']) || isset($this->last_response['dataRespon']) || isset($this->last_response['nomorAju'])) {
                return true;
            }
        }

        // 2. Jika shipment dibuat otomatis tanpa user pembuat manual dan status langsung billing/SPPB
        if ($this->shipment && (empty($this->shipment->created_by_user_id) || str_starts_with($this->shipment->nomor_bl_awb ?? '', 'BL-'))) {
            if ($this->isBillingLocked() && empty($this->raw_payload)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Cek apakah data dokumen ini boleh diedit di GENIE:
     * - Jika DRAFT/belum billing: BISA diedit.
     * - Jika SUDAH BILLING/SPPB/NPE tapi asalnya dari TARIK CEISA: BISA diedit untuk kelengkapan operasional & DO di GENIE.
     * - Jika SUDAH BILLING/SPPB/NPE dan asalnya dari GENIE: TERKUNCI (hanya view/inspeksi).
     */
    public function canEditData(): bool
    {
        if (!$this->isBillingLocked()) {
            return true;
        }

        return $this->isFromCeisaPull();
    }

    /**
     * Cek apakah dokumen ini boleh disubmit ulang ke CEISA API:
     * Jika sudah terbit Billing / SPPB / NPE resmi, TIDAK BISA disubmit ulang ke CEISA apapun asalnya.
     */
    public function canSubmitCeisa(): bool
    {
        if ($this->isBillingLocked()) {
            return false;
        }

        return in_array(
            strtoupper((string) $this->status),
            ['DRAFT', 'REJECT', 'SUBMISSION_PENDING_RETRY', 'SIAP_KIRIM', ''],
            true
        );
    }

    /**
     * Cek apakah dokumen CEISA masih dapat diedit.
     */
    public function isEditable(): bool
    {
        return in_array($this->status, ['DRAFT', 'REJECT', 'REJECTED', 'SUBMISSION_PENDING_RETRY', 'PENDING'], true);
    }

    /**
     * Cek apakah dokumen CEISA masih berstatus DRAFT/REJECT dan aman dihapus.
     */
    public function isDraftDeletable(): bool
    {
        if ($this->isBillingLocked()) {
            return false;
        }

        if (!empty($this->nomor_daftar) || !empty($this->nomor_sppb_npe)) {
            return false;
        }

        return in_array(strtoupper((string) $this->status), ['DRAFT', 'REJECT', 'REJECTED', 'SUBMISSION_PENDING_RETRY', 'PENDING'], true);
    }
}


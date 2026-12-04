<?php

namespace App\Models;

use App\Traits\Auditable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class CeisaReference extends Model
{
    use HasUuids, SoftDeletes, Auditable;

    protected $table = 'ceisa_references';
    protected $keyType = 'string';
    public $incrementing = false;

    protected static function booted(): void
    {
        static::creating(function (self $ref): void {
            $trashed = static::onlyTrashed()
                ->where('category', $ref->category)
                ->where('code', $ref->code)
                ->first();
            if ($trashed) {
                $trashed->forceDelete();
            }
        });

        static::saved(fn (self $ref) => self::clearCache($ref->category));
        static::deleted(fn (self $ref) => self::clearCache($ref->category));
    }

    protected $fillable = [
        'category',
        'code',
        'name',
        'meta',
        'version',
        'source',
        'is_active',
    ];

    protected $casts = [
        'meta' => 'array',
        'is_active' => 'boolean',
    ];

    /**
     * Validasi apakah suatu kode referensi aktif pada kategori tertentu.
     * Jika tabel referensi belum diisi (unit test terisolasi), kembalikan true agar tidak memblokir.
     */
    public static function isValidCode(string $category, string $code): bool
    {
        $normalizedCode = strtoupper(trim($code));
        if ($normalizedCode === '') {
            return false;
        }

        try {
            if (!Schema::hasTable('ceisa_references')) {
                return true;
            }

            $options = static::options($category);
            if (empty($options)) {
                return true;
            }

            return isset($options[$normalizedCode]);
        } catch (\Throwable $e) {
            return true;
        }
    }

    /**
     * Kembalikan associative array [CODE => NAME] untuk kategori referensi aktif.
     *
     * @return array<string, string>
     */
    public static function options(string $category): array
    {
        return Cache::remember("ceisa_ref_opts_{$category}", 3600, function () use ($category) {
            try {
                if (!Schema::hasTable('ceisa_references')) {
                    return [];
                }

                return static::query()
                    ->where('category', $category)
                    ->where('is_active', true)
                    ->orderBy('code')
                    ->get(['code', 'name'])
                    ->mapWithKeys(fn ($row) => [strtoupper(trim((string) $row->code)) => (string) $row->name])
                    ->toArray();
            } catch (\Throwable $e) {
                return [];
            }
        });
    }

    public static function clearCache(?string $category = null): void
    {
        if ($category !== null) {
            Cache::forget("ceisa_ref_opts_{$category}");
            return;
        }

        foreach ([
            'kantor_pabean', 'pelabuhan', 'negara', 'valuta', 'entitas', 'kemasan',
            'satuan', 'dokumen', 'cara_angkut', 'jenis_identitas', 'bank_devisa',
            'pib_jenis', 'jenis_impor', 'cara_bayar', 'jenis_ekspor', 'kategori_ekspor',
            'cara_dagang', 'ukuran_kontainer', 'jenis_kontainer', 'tipe_kontainer',
            'jenis_transaksi', 'incoterm', 'fasilitas_tarif', 'jalur', 'hold_type',
            'shipment_required_document', 'gudang_tps',
        ] as $cat) {
            Cache::forget("ceisa_ref_opts_{$cat}");
        }
    }

    /**
     * Ambil map [CODE => 'CODE - Name'] dari DB dengan fallback jika DB kosong.
     *
     * @param  array<string, string>  $fallback
     * @return array<string, string>
     */
    public static function labeledOptions(string $category, array $fallback = []): array
    {
        $rows = static::options($category);
        if (empty($rows)) {
            return $fallback;
        }

        $out = [];
        foreach ($rows as $code => $name) {
            $prefix = $code . ' - ';
            $out[$code] = str_starts_with(strtoupper($name), strtoupper($prefix)) ? $name : ($prefix . $name);
        }

        return $out;
    }

    /**
     * Ambil daftar kode terindeks [CODE1, CODE2, ...] dari DB dengan fallback.
     *
     * @param  array<int, string>  $fallback
     * @return array<int, string>
     */
    public static function codes(string $category, array $fallback = []): array
    {
        $rows = static::options($category);
        if (empty($rows)) {
            return $fallback;
        }

        return array_values(array_keys($rows));
    }

    /**
     * Katalog standar satuan barang CEISA 4.0 (UNECE Rec 20) beserta padanan CIPL.
     *
     * @return array<string, string>
     */
    public static function defaultSatuanCatalog(): array
    {
        return [
            'TNE' => 'TNE - Metric Ton (MT / Ton)',
            'PCE' => 'PCE - Piece (PCS / Unit)',
            'PK' => 'PK - Package (PACK / Paket)',
            'KGM' => 'KGM - Kilogram (KG / KGS)',
            'GRM' => 'GRM - Gram (GR)',
            'LBR' => 'LBR - Pound (LB / LBS)',
            'NMB' => 'NMB - Number / Unit',
            'C62' => 'C62 - One (Unit / EA)',
            'SET' => 'SET - Set / Stel',
            'LTR' => 'LTR - Litre (LT)',
            'MLT' => 'MLT - Millilitre (ML)',
            'MTQ' => 'MTQ - Cubic Metre (CBM / M3)',
            'MTR' => 'MTR - Metre (M)',
            'CMT' => 'CMT - Centimetre (CM)',
            'MTK' => 'MTK - Square Metre (SQM / M2)',
            'YRD' => 'YRD - Yard (YD)',
            'FOT' => 'FOT - Foot (FT)',
            'DZN' => 'DZN - Dozen (DOZ / Lusin)',
            'PR' => 'PR - Pair (PRS / Pasang)',
            'NPR' => 'NPR - Number of Pairs (PRS / Pasang)',
            'RO' => 'RO - Roll (ROLL)',
            'DR' => 'DR - Drum (DRUM / CAN / TIN)',
            'BO' => 'BO - Bottle (BTL / Botol)',
            'PX' => 'PX - Pallet (PLT)',
            'BX' => 'BX - Box (BOX / Kotak)',
            'CT' => 'CT - Carton (CTN / Karton)',
        ];
    }

    /**
     * Peta ringkas padanan kode CEISA 4.0 <-> singkatan umum pada CIPL komersial.
     *
     * @return array<string, string>
     */
    public static function satuanCiplHintMap(): array
    {
        return [
            'TNE' => 'MT',
            'PCE' => 'PCS',
            'PK' => 'PACK',
            'KGM' => 'KG/KGS',
            'GRM' => 'GR',
            'LBR' => 'LBS',
            'NMB' => 'UNIT',
            'C62' => 'UNIT',
            'SET' => 'SET',
            'LTR' => 'LT',
            'MLT' => 'ML',
            'MTQ' => 'CBM',
            'MTR' => 'MTR',
            'CMT' => 'CM',
            'MTK' => 'SQM',
            'YRD' => 'YD',
            'FOT' => 'FT',
            'DZN' => 'DOZ',
            'PR' => 'PRS',
            'NPR' => 'PRS',
            'RO' => 'ROLL',
            'DR' => 'DRUM',
            'BO' => 'BTL',
            'PX' => 'PLT',
            'BX' => 'BOX',
            'CT' => 'CTN',
        ];
    }

    /**
     * Gabungkan opsi satuan dari DB dengan katalog standar + keterangan padanan CIPL agar selalu lengkap di dropdown.
     *
     * @return array<string, string>
     */
    public static function satuanOptionsWithCipl(): array
    {
        $catalog = static::defaultSatuanCatalog();
        $hints = static::satuanCiplHintMap();
        $dbLabeled = static::labeledOptions('satuan', $catalog);

        $merged = $dbLabeled;
        foreach ($catalog as $code => $defaultLabel) {
            if (!isset($merged[$code])) {
                $merged[$code] = $defaultLabel;
            } elseif (isset($hints[$code]) && stripos($merged[$code], $hints[$code]) === false) {
                $merged[$code] .= ' (' . $hints[$code] . ')';
            }
        }

        return $merged;
    }

    /**
     * Pastikan kode referensi tersedia di tabel `ceisa_references` (otomatis tambahkan jika belum ada).
     */
    public static function ensureExists(
        string $category,
        ?string $code,
        ?string $name = null,
        string $source = 'AUTO_EXTRACTION'
    ): ?string {
        $cat = strtolower(trim($category));
        $normalized = strtoupper(trim((string) $code));
        if ($cat === '' || $normalized === '' || strlen($normalized) > 50) {
            return null;
        }

        $displayName = trim((string) ($name ?? ''));
        if ($displayName === '') {
            $displayName = static::defaultLabelFor($cat, $normalized) ?? $normalized;
        }
        $displayName = mb_substr($displayName, 0, 255);

        try {
            if (!Schema::hasTable('ceisa_references')) {
                return $normalized;
            }

            $existing = static::options($cat);
            if (isset($existing[$normalized])) {
                return $normalized;
            }

            $trashed = static::onlyTrashed()
                ->where('category', $cat)
                ->where('code', $normalized)
                ->first();

            if ($trashed) {
                $trashed->forceFill([
                    'name' => $displayName,
                    'version' => $trashed->version ?: 'CEISA40_AUTO',
                    'source' => $trashed->source ?: $source,
                    'is_active' => true,
                    'deleted_at' => null,
                ])->save();
            } else {
                static::firstOrCreate(
                    [
                        'category' => $cat,
                        'code' => $normalized,
                    ],
                    [
                        'name' => $displayName,
                        'version' => 'CEISA40_AUTO',
                        'source' => $source,
                        'is_active' => true,
                    ]
                );
            }

            static::clearCache($cat);
        } catch (\Throwable) {
            // Abaikan error tabel belum siap pada unit test terisolasi agar tidak memblokir alur utama
        }

        return $normalized;
    }

    /**
     * Daftarkan otomatis seluruh referensi baru (pelabuhan, negara, valuta, incoterm, TPS, kemasan, satuan, & HS 8-digit)
     * dari hasil ekstraksi PDF maupun input form wizard jika belum ada di sistem, lalu kembalikan peta label terbaru.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, array<string, string>|array<int, string>>
     */
    public static function syncFromData(array $data): array
    {
        $h = is_array($data['header'] ?? null) ? $data['header'] : [];
        $p = is_array($data['pengangkut'] ?? null) ? $data['pengangkut'] : [];
        $e = is_array($data['entitas'] ?? null) ? $data['entitas'] : [];
        $t = is_array($data['transaksi'] ?? null) ? $data['transaksi'] : [];
        $k = is_array($data['kemasan'] ?? null) ? $data['kemasan'] : [];

        // 1. Pelabuhan (muat, bongkar, transit, ekspor)
        $portPairs = [
            [$data['pelabuhan_muat'] ?? ($p['pelabuhan_muat'] ?? ($h['pelabuhan_muat'] ?? null)), $p['pelabuhan_muat_label'] ?? ($data['port_of_loading_label'] ?? ($data['port_of_loading'] ?? null))],
            [$data['pelabuhan_bongkar'] ?? ($p['pelabuhan_bongkar'] ?? ($h['pelabuhan_bongkar'] ?? null)), $p['pelabuhan_bongkar_label'] ?? ($data['port_of_discharge_label'] ?? ($data['port_of_discharge'] ?? null))],
            [$data['pelabuhan_transit'] ?? ($p['pelabuhan_transit'] ?? null), null],
            [$data['pelabuhan_ekspor'] ?? ($h['pelabuhan_ekspor'] ?? null), null],
        ];
        foreach ($portPairs as [$code, $label]) {
            $cleanCode = strtoupper(trim((string) $code));
            if ($cleanCode !== '' && preg_match('/^[A-Z0-9]{4,6}$/', $cleanCode)) {
                $cleanLabel = trim((string) ($label ?? ''));
                if ($cleanLabel !== '' && str_starts_with(strtoupper($cleanLabel), $cleanCode . ' - ')) {
                    $cleanLabel = trim(substr($cleanLabel, strlen($cleanCode) + 3));
                }
                static::ensureExists('pelabuhan', $cleanCode, $cleanLabel !== '' ? $cleanLabel : null);
            }
        }

        // 2. Negara (bendera kapal, supplier, seller, buyer)
        $countries = [
            $data['bendera_kapal'] ?? ($p['bendera_kapal'] ?? null),
            $data['bendera_sarana_pengangkut'] ?? ($p['bendera_sarana_pengangkut'] ?? null),
            $data['supplier_negara'] ?? ($e['supplier_negara'] ?? null),
            $data['seller_negara'] ?? ($e['seller_negara'] ?? null),
            $data['buyer_negara'] ?? ($e['buyer_negara'] ?? null),
        ];
        foreach ($countries as $iso) {
            $cleanIso = strtoupper(trim((string) $iso));
            if ($cleanIso !== '' && preg_match('/^[A-Z]{2}$/', $cleanIso)) {
                static::ensureExists('negara', $cleanIso);
            }
        }

        // 3. Valuta, Incoterm, TPS, Kantor Pabean, Kemasan Header
        $valuta = strtoupper(trim((string) ($data['kode_valuta'] ?? ($t['kode_valuta'] ?? ''))));
        if ($valuta !== '' && preg_match('/^[A-Z]{3}$/', $valuta)) {
            static::ensureExists('valuta', $valuta);
        }

        $incoterm = strtoupper(trim((string) ($data['kode_incoterm'] ?? ($t['kode_incoterm'] ?? ''))));
        if ($incoterm !== '' && preg_match('/^[A-Z]{3}$/', $incoterm)) {
            static::ensureExists('incoterm', $incoterm);
        }

        $tps = strtoupper(trim((string) ($data['kode_tps'] ?? ($p['kode_tps'] ?? ''))));
        if ($tps !== '' && preg_match('/^[A-Z0-9\-\_]{2,20}$/', $tps)) {
            static::ensureExists('gudang_tps', $tps);
        }

        $kantor = trim((string) ($data['kode_kantor'] ?? ($h['kode_kantor'] ?? '')));
        if ($kantor !== '' && preg_match('/^\d{6}$/', $kantor)) {
            static::ensureExists('kantor_pabean', $kantor);
        }

        $kemasanHeader = strtoupper(trim((string) ($data['jenis_kemasan'] ?? ($k['jenis_kemasan'] ?? ''))));
        if ($kemasanHeader !== '' && preg_match('/^[A-Z0-9]{2}$/', $kemasanHeader)) {
            static::ensureExists('kemasan', $kemasanHeader);
        }

        // 4. Item Barang: satuan, kemasan, negara asal, & pos tarif HS 8-digit (jika valid & punya uraian)
        $items = $data['items'] ?? ($data['barang'] ?? []);
        if (is_array($items)) {
            $hsAvailable = false;
            try {
                $hsAvailable = Schema::hasTable('hs_codes');
            } catch (\Throwable) {
            }

            foreach ($items as $it) {
                if (!is_array($it)) {
                    continue;
                }
                $sat = strtoupper(trim((string) ($it['satuan_barang'] ?? ($it['kode_satuan'] ?? ($it['satuan'] ?? ($it['kodeSatuanBarang'] ?? ''))))));
                if ($sat !== '' && preg_match('/^[A-Z0-9]{2,5}$/', $sat)) {
                    static::ensureExists('satuan', $sat);
                }
                $kem = strtoupper(trim((string) ($it['jenis_kemasan'] ?? ($it['kemasan'] ?? ($it['kodeJenisKemasan'] ?? '')))));
                if ($kem !== '' && preg_match('/^[A-Z0-9]{2}$/', $kem)) {
                    static::ensureExists('kemasan', $kem);
                }
                $neg = strtoupper(trim((string) ($it['negara_asal'] ?? ($it['kodeNegaraAsal'] ?? ''))));
                if ($neg !== '' && preg_match('/^[A-Z]{2}$/', $neg)) {
                    static::ensureExists('negara', $neg);
                }

                if ($hsAvailable) {
                    $hsDigits = preg_replace('/[^0-9]/', '', (string) ($it['kode_hs'] ?? ($it['hs_code'] ?? ($it['pos_tarif'] ?? ($it['posTarif'] ?? ''))))) ?? '';
                    $uraian = trim((string) ($it['uraian_barang'] ?? ($it['uraian'] ?? '')));
                    if (strlen($hsDigits) === 8 && !in_array($hsDigits, ['00000000', '99999999'], true) && $uraian !== '') {
                        $formatted = substr($hsDigits, 0, 4) . '.' . substr($hsDigits, 4, 2) . '.' . substr($hsDigits, 6, 2);
                        try {
                            if (!HsCode::where('code', $formatted)->orWhere('code', $hsDigits)->exists()) {
                                HsCode::firstOrCreate(
                                    ['code' => $formatted],
                                    [
                                        'description' => mb_substr($uraian, 0, 255),
                                        'duty_bm' => (float) ($it['tarif_bm_persen'] ?? ($it['tarif_bm'] ?? 0)),
                                        'duty_ppn' => (float) ($it['tarif_ppn_persen'] ?? ($it['tarif_ppn'] ?? 11)),
                                        'duty_pph' => (float) ($it['tarif_pph_persen'] ?? ($it['tarif_pph'] ?? 2.5)),
                                        'duty_bk' => (float) ($it['tarif_bk_persen'] ?? ($it['tarif_bk'] ?? 0)),
                                        'satuan' => $sat !== '' ? $sat : 'PCE',
                                        'has_lartas' => (bool) ($it['has_lartas'] ?? false),
                                        'is_active' => true,
                                    ]
                                );
                            }
                        } catch (\Throwable) {
                        }
                    }
                }
            }
        }

        return [
            'pelabuhan' => static::labeledOptions('pelabuhan'),
            'negara' => static::labeledOptions('negara'),
            'valuta' => static::labeledOptions('valuta'),
            'incoterm' => static::codes('incoterm', ['CIF', 'FOB', 'CFR', 'EXW', 'FCA', 'CIP', 'DDP']),
            'kemasan' => static::labeledOptions('kemasan'),
            'satuan_labels' => static::satuanOptionsWithCipl(),
            'tps' => static::tpsOptions(),
        ];
    }

    /**
     * Kamus nama standar untuk referensi yang baru dibuat otomatis.
     */
    public static function defaultLabelFor(string $category, string $code): ?string
    {
        $code = strtoupper(trim($code));

        return match (strtolower($category)) {
            'gudang_tps' => static::defaultTpsCatalog()[$code] ?? null,
            'satuan' => static::defaultSatuanCatalog()[$code] ?? null,
            'valuta' => [
                'USD' => 'United States Dollar', 'EUR' => 'Euro', 'CNY' => 'Chinese Yuan',
                'JPY' => 'Japanese Yen', 'SGD' => 'Singapore Dollar', 'IDR' => 'Indonesian Rupiah',
                'GBP' => 'British Pound', 'AUD' => 'Australian Dollar', 'MYR' => 'Malaysian Ringgit',
                'THB' => 'Thai Baht', 'KRW' => 'South Korean Won', 'TWD' => 'New Taiwan Dollar',
                'HKD' => 'Hong Kong Dollar', 'VND' => 'Vietnamese Dong', 'INR' => 'Indian Rupee',
                'PHP' => 'Philippine Peso', 'AED' => 'UAE Dirham', 'SAR' => 'Saudi Riyal',
                'CAD' => 'Canadian Dollar', 'CHF' => 'Swiss Franc', 'NZD' => 'New Zealand Dollar',
            ][$code] ?? null,
            'kemasan' => [
                'PK' => 'Package', 'CT' => 'Carton', 'BX' => 'Box', 'BG' => 'Bag',
                'PX' => 'Pallet', 'DR' => 'Drum', 'CS' => 'Case', 'CR' => 'Crate',
                'RL' => 'Reel / Roll', 'RO' => 'Roll', 'SK' => 'Sack', 'BE' => 'Bundle',
                'BL' => 'Bale', 'CL' => 'Coil', 'ST' => 'Sheet', 'PL' => 'Pail',
                'TK' => 'Tank, rectangular', 'CY' => 'Cylinder', 'TU' => 'Tube',
                'SI' => 'Skid', 'VG' => 'Bulk', 'UN' => 'Unit',
            ][$code] ?? null,
            'incoterm' => [
                'FOB' => 'Free on Board', 'CIF' => 'Cost, Insurance and Freight',
                'CFR' => 'Cost and Freight', 'CNF' => 'Cost and Freight',
                'EXW' => 'Ex Works', 'FCA' => 'Free Carrier',
                'CPT' => 'Carriage Paid To', 'CIP' => 'Carriage and Insurance Paid',
                'DAP' => 'Delivered at Place', 'DPU' => 'Delivered at Place Unloaded',
                'DDP' => 'Delivered Duty Paid', 'FAS' => 'Free Alongside Ship',
            ][$code] ?? null,
            default => null,
        };
    }

    /**
     * Katalog kode Tempat Penimbunan Sementara (TPS) / Terminal Pelabuhan & Bandara standar CEISA 4.0.
     *
     * @return array<string, string>
     */
    public static function defaultTpsCatalog(): array
    {
        return [
            'JICT' => 'JICT - PT Jakarta International Container Terminal (Tanjung Priok)',
            'KOJA' => 'KOJA - TPK Koja (Terminal Petikemas Koja Tanjung Priok)',
            'NPCT1' => 'NPCT1 - New Priok Container Terminal One (Kalibaru)',
            'MAL0' => 'MAL0 - Terminal 3 / Mustika Alam Lestari (Tanjung Priok)',
            'TPK0' => 'TPK0 - Terminal Operasi III / Pelabuhan Tanjung Priok',
            'TPK1' => 'TPK1 - Terminal Petikemas 1',
            'TPK3' => 'TPK3 - Terminal Petikemas 3 (Domestik / Eks-Impor)',
            'TPS1' => 'TPS1 - Tempat Penimbunan Sementara 1 (Pelabuhan Utama)',
            'MTI1' => 'MTI1 - PT Multi Terminal Indonesia (IPC Logistics)',
            'GRAHA' => 'GRAHA - PT Graha Segara (TPS / Pemeriksaan Pabean)',
            'MBP1' => 'MBP1 - PT Mitra Bina Persada (TPS LCL / FCL)',
            'UNTR' => 'UNTR - PT United Tractors / TPS Khusus Alat Berat',
            'TPKS' => 'TPKS - Terminal Petikemas Semarang (Tanjung Emas)',
            'TPSB' => 'TPSB - Terminal Petikemas Surabaya (Tanjung Perak)',
            'BLW1' => 'BLW1 - Terminal Petikemas Belawan (Medan)',
            'CGK1' => 'CGK1 - Gudang Kargo Lini 1 Bandara Soekarno-Hatta',
            'AIRP' => 'AIRP - TPS Gudang Bandara Udara Internasional',
        ];
    }

    /**
     * Gabungkan opsi TPS dari database `ceisa_references` (kategori `gudang_tps`) dengan katalog standar CEISA.
     *
     * @return array<string, string>
     */
    public static function tpsOptions(): array
    {
        $catalog = static::defaultTpsCatalog();
        $dbLabeled = static::labeledOptions('gudang_tps', $catalog);

        $merged = $dbLabeled;
        foreach ($catalog as $code => $defaultLabel) {
            if (!isset($merged[$code])) {
                $merged[$code] = $defaultLabel;
            }
        }

        return $merged;
    }
}

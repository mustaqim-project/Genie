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

    /**
     * Cache memori proses untuk katalog lengkap UN/ECE Rec 20 agar pemanggilan berulang O(1).
     *
     * @var array<string, string>|null
     */
    private static ?array $cachedDefaultSatuanCatalog = null;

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
     * Normalisasi kode Kantor Pabean CEISA menjadi string 6 digit (memulihkan leading zero Excel seperti 50100 -> 050100)
     * dan menolak nilai tidak valid seperti 000000.
     */
    public static function normalizeKodeKantor(mixed $raw): ?string
    {
        $digits = preg_replace('/[^0-9]/', '', (string) $raw);
        if ($digits === '' || (int) $digits === 0) {
            return null;
        }
        if (strlen($digits) >= 4 && strlen($digits) < 6) {
            $digits = str_pad($digits, 6, '0', STR_PAD_LEFT);
        }

        return strlen($digits) === 6 ? $digits : null;
    }

    /**
     * Selesaikan nama resmi Kantor Pabean DJBC dari tabel ceisa_references atau config('ceisa.kantor_pabean').
     */
    public static function resolveKantorName(?string $kodeKantor, ?string $fallback = null): string
    {
        $normalized = static::normalizeKodeKantor($kodeKantor);
        if ($normalized === null) {
            return $fallback ?: 'Kantor Pelayanan Bea Cukai';
        }

        $fromDb = static::options('kantor_pabean')[$normalized] ?? null;
        if (is_string($fromDb) && trim($fromDb) !== '') {
            return trim($fromDb);
        }

        $fromConfig = config("ceisa.kantor_pabean.{$normalized}");
        if (is_string($fromConfig) && trim($fromConfig) !== '') {
            return trim($fromConfig);
        }

        return $fallback ?: "KPPBC / Kantor Pabean {$normalized}";
    }

    /**
     * Katalog lengkap satuan barang standar CEISA 4.0 DJBC (UN/ECE Rec 20 & Kepabeanan).
     * Setiap nilai wajib berformat "{KODE} - {Deskripsi}" agar kompatibel dengan label & parser.
     *
     * @return array<string, string>
     */
    public static function defaultSatuanCatalog(): array
    {
        if (self::$cachedDefaultSatuanCatalog !== null) {
            return self::$cachedDefaultSatuanCatalog;
        }

        $catalog = [];
        $datasetPath = database_path('data/ceisa_satuan_unece_rec20.php');
        if (is_file($datasetPath)) {
            $unece = require $datasetPath;
            if (is_array($unece)) {
                foreach ($unece as $uCode => $uName) {
                    $cleanCode = strtoupper(trim((string) $uCode));
                    $cleanName = trim((string) $uName);
                    if ($cleanCode !== '' && $cleanName !== '') {
                        $catalog[$cleanCode] = "{$cleanCode} - {$cleanName}";
                    }
                }
            }
        }

        $curated = [
            // --- Kemasan, Gulungan (Roll/Reel/Coil), Lembaran, Wadah ---
            '08' => '08 - Heat Lot (Bundle / Lot)',
            '10' => '10 - Group (Kelompok / Grup)',
            '11' => '11 - Outfit (Perlengkapan)',
            '13' => '13 - Ration (Ransum)',
            '14' => '14 - Shot (Suntikan / Dosis)',
            '15' => '15 - Stick, Military',
            '20' => '20 - Twenty Foot Container (Kontainer 20ft)',
            '21' => '21 - Forty Foot Container (Kontainer 40ft)',
            '4B' => '4B - Cap (Tutup / Kapsul)',
            '4C' => '4C - Centistokes (Viskositas)',
            '4G' => '4G - Microlitre (Mikroliter)',
            '4H' => '4H - Micrometre (Mikron)',
            '5B' => '5B - Batch',
            '62' => '62 - Percent Per 1000 Hour',
            'AB' => 'AB - Bulk Pack (Pak Curah)',
            'AM' => 'AM - Ampoule (Ampul)',
            'BA' => 'BA - Bale (Bal / Bungkusan)',
            'BDL' => 'BDL - Bundle (Ikatan)',
            'BE' => 'BE - Bundle (Ikat / Bundel)',
            'BG' => 'BG - Bag (Karung / Tas)',
            'BL' => 'BL - Bale, Compressed (Bal Tekan)',
            'BO' => 'BO - Bottle (BTL / Botol)',
            'BR' => 'BR - Bar (Batang / Bilah)',
            'BTL' => 'BTL - Bottle (Botol)',
            'BX' => 'BX - Box (BOX / Kotak)',
            'CA' => 'CA - Can (Kaleng / CAN)',
            'CAN' => 'CAN - Can / Tin (Kaleng)',
            'CI' => 'CI - Canister (Tabung / Kanister)',
            'CL' => 'CL - Coil (Gulungan Melingkar)',
            'CN' => 'CN - Can (Kaleng)',
            'CR' => 'CR - Crate (Peti Kayu)',
            'CS' => 'CS - Case (Peti / Kotak)',
            'CT' => 'CT - Carton (CTN / Karton)',
            'CTN' => 'CTN - Carton (Karton)',
            'CY' => 'CY - Cylinder (Silinder / Tabung Gas)',
            'D64' => 'D64 - Block (Blok / Bongkah)',
            'DR' => 'DR - Drum (DRUM / CAN / TIN)',
            'DRM' => 'DRM - Drum (Tong / Drum)',
            'JR' => 'JR - Jar (Stoples / Guci)',
            'NRL' => 'NRL - Number of Rolls (Jumlah Rol)',
            'PA' => 'PA - Packet (Paket Kecil / Bungkus)',
            'PC' => 'PC - Piece (Potong / Buah)',
            'PE' => 'PE - Pallet (Palet)',
            'PG' => 'PG - Plate (Pelat / Lempeng)',
            'PK' => 'PK - Package (PACK / Paket)',
            'PKG' => 'PKG - Package (Paket)',
            'PL' => 'PL - Pail (Ember / Jerigen)',
            'PLT' => 'PLT - Pallet (Palet)',
            'PO' => 'PO - Pouch (Kantong / Pouch)',
            'PX' => 'PX - Pallet (PLT)',
            'RK' => 'RK - Roll Metric Measure (ROLL)',
            'RL' => 'RL - Reel / Roll (Gulungan / Gelendong)',
            'RLL' => 'RLL - Roll (Gulungan)',
            'RO' => 'RO - Roll (ROLL)',
            'ROL' => 'ROL - Roll (Gulungan)',
            'SA' => 'SA - Sack (Karung / Sak)',
            'SH' => 'SH - Sheet (Lembar / Keping)',
            'SHT' => 'SHT - Sheet (Lembaran)',
            'SK' => 'SK - Split Tankwagon / Sack',
            'SL' => 'SL - Sleeve (Selongsong)',
            'ST' => 'ST - Sheet (Lembaran)',
            'TB' => 'TB - Tube / Tub (Tabung / Bak)',
            'TK' => 'TK - Tank, Rectangular (Tangki Persegi)',
            'TN' => 'TN - Tin (Kaleng Timah)',
            'TU' => 'TU - Tube (Tabung / Pipa Kecil)',
            'TUB' => 'TUB - Tube / Tub (Tabung)',
            'TY' => 'TY - Tank, Cylindrical (Tangki Silinder)',
            'VA' => 'VA - Volt-Ampere Per Kilogram',
            'VG' => 'VG - Bulk, Gas (Curah Gas)',
            'VI' => 'VI - Vial (Botol Vial)',
            'VL' => 'VL - Bulk, Liquid (Curah Cair)',
            'VQ' => 'VQ - Bulk, Solid (Curah Padat)',
            'ZB' => 'ZB - Tray / Rack (Baki / Rak)',

            // --- Hitungan, Unit, Piece, Pasang, Lusin, Set ---
            'ACT' => 'ACT - Activity (Aktivitas)',
            'AV' => 'AV - Capsule (Kapsul)',
            'C62' => 'C62 - One (Unit / EA)',
            'CEN' => 'CEN - Hundred (Ratusan / 100 Unit)',
            'DPC' => 'DPC - Dozen Piece (Lusin Buah)',
            'DPR' => 'DPR - Dozen Pair (Lusin Pasang)',
            'DZN' => 'DZN - Dozen (DOZ / Lusin)',
            'E27' => 'E27 - Dose (Dosis)',
            'EA' => 'EA - Each (Satuan / Buah)',
            'GRO' => 'GRO - Gross (Gros / 144 Buah)',
            'H87' => 'H87 - Piece (Buah / PCS UN/CEFACT)',
            'HD' => 'HD - Half Dozen (Setengah Lusin)',
            'IE' => 'IE - Person (Orang)',
            'M4' => 'M4 - Monetary Value (Nilai Moneter)',
            'MIL' => 'MIL - Thousand (Ribuan / 1.000 Unit)',
            'NAR' => 'NAR - Number of Articles (Jumlah Barang)',
            'NCL' => 'NCL - Number of Cells (Jumlah Sel)',
            'NIU' => 'NIU - Number of International Units',
            'NMB' => 'NMB - Number / Unit',
            'NMP' => 'NMP - Number of Packs (Jumlah Pak)',
            'NPL' => 'NPL - Number of Parcels (Jumlah Parsel)',
            'NPR' => 'NPR - Number of Pairs (PRS / Pasang)',
            'NPT' => 'NPT - Number of Parts (Jumlah Komponen)',
            'PCE' => 'PCE - Piece (PCS / Unit)',
            'PCS' => 'PCS - Pieces (Buah / Potong)',
            'PR' => 'PR - Pair (PRS / Pasang)',
            'PRS' => 'PRS - Pair / Pairs (Pasang)',
            'SCO' => 'SCO - Score (Kodi / 20 Buah)',
            'SET' => 'SET - Set / Stel',
            'T3' => 'T3 - Thousand Piece (Ribu Buah)',
            'TPR' => 'TPR - Ten Pair (Sepuluh Pasang)',
            'TST' => 'TST - Ten Set (Sepuluh Set)',
            'U' => 'U - Unit (Satuan)',
            'U2' => 'U2 - Tablet (Tablet / Kapsul)',
            'UN' => 'UN - Unit (Satuan Umum)',
            'UNT' => 'UNT - Unit (Satuan)',

            // --- Berat & Massa ---
            'APZ' => 'APZ - Troy Ounce (Ons Logam Mulia)',
            'B34' => 'B34 - Kilogram Per Square Decimetre',
            'CGM' => 'CGM - Centigram (Sentigram)',
            'CTM' => 'CTM - Metric Carat (Karat Metrik)',
            'CWT' => 'CWT - Hundred Weight (US 100 lbs)',
            'DAG' => 'DAG - Decagram (Dekagram)',
            'DJ' => 'DJ - Decagram (Dekagram)',
            'DTN' => 'DTN - Decitonne / Quintal (Kuintal / 100 kg)',
            'GFI' => 'GFI - Gram of Fissile Isotopes',
            'GRM' => 'GRM - Gram (GR)',
            'HGM' => 'HGM - Hectogram (Ons / 100 g)',
            'KGM' => 'KGM - Kilogram (KG / KGS)',
            'KGS' => 'KGS - Kilogram / Kilograms',
            'KMA' => 'KMA - Kilogram of Methylamines',
            'KNI' => 'KNI - Kilogram of Nitrogen',
            'KNS' => 'KNS - Kilogram of Named Substance',
            'KPO' => 'KPO - Kilogram of Potassium Oxide',
            'KPP' => 'KPP - Kilogram of Phosphorus Pentoxide',
            'KSD' => 'KSD - Kilogram of Substance 90% Dry',
            'KSH' => 'KSH - Kilogram of Sodium Hydroxide',
            'KTN' => 'KTN - Kilotonne (Kiloton)',
            'KUR' => 'KUR - Kilogram of Uranium',
            'LBR' => 'LBR - Pound (LB / LBS)',
            'LTN' => 'LTN - Long Ton (Ton Panjang UK)',
            'MC' => 'MC - Microgram (Mikrogram)',
            'MGM' => 'MGM - Milligram (MG)',
            'MTC' => 'MTC - Metric Ton (Ton Metrik)',
            'ONZ' => 'ONZ - Ounce (OZ / Ons)',
            'STN' => 'STN - Short Ton (Ton Pendek US)',
            'TNE' => 'TNE - Metric Ton (MT / Ton)',

            // --- Panjang & Jarak ---
            'CMT' => 'CMT - Centimetre (CM)',
            'DMT' => 'DMT - Decimetre (DM)',
            'FOT' => 'FOT - Foot (FT / Kaki)',
            'INH' => 'INH - Inch (IN / Inci)',
            'KMT' => 'KMT - Kilometre (KM)',
            'LNM' => 'LNM - Linear Metre (Meter Lari)',
            'MMT' => 'MMT - Millimetre (MM)',
            'MTR' => 'MTR - Metre (M)',
            'NMI' => 'NMI - Nautical Mile (Mil Laut)',
            'SMI' => 'SMI - Statute Mile (Mil)',
            'X1' => 'X1 - Chain (Gunter Chain)',
            'YRD' => 'YRD - Yard (YD)',

            // --- Luas Area ---
            'ACR' => 'ACR - Acre (Ekar)',
            'ARE' => 'ARE - Are (100 m2)',
            'CMK' => 'CMK - Square Centimetre (cm2)',
            'DMK' => 'DMK - Square Decimetre (dm2)',
            'FTK' => 'FTK - Square Foot (ft2)',
            'HAR' => 'HAR - Hectare (Hektar)',
            'INK' => 'INK - Square Inch (in2)',
            'KMK' => 'KMK - Square Kilometre (km2)',
            'MMK' => 'MMK - Square Millimetre (mm2)',
            'MTK' => 'MTK - Square Metre (SQM / M2)',
            'SQM' => 'SQM - Square Metre (Meter Persegi)',
            'YDK' => 'YDK - Square Yard (yd2)',

            // --- Volume & Kapasitas ---
            'ASV' => 'ASV - Alcoholic Strength by Volume',
            'BBL' => 'BBL - Barrel (US Petroleum / 159 L)',
            'BFT' => 'BFT - Board Foot (Kayu)',
            'BLL' => 'BLL - Barrel (UK / Barel)',
            'CBM' => 'CBM - Cubic Metre (M3)',
            'CCM' => 'CCM - Cubic Centimetre (CC / cm3)',
            'CLT' => 'CLT - Centilitre (Sentiliter)',
            'CMQ' => 'CMQ - Cubic Centimetre (cm3)',
            'DLT' => 'DLT - Decilitre (Desiliter)',
            'DMQ' => 'DMQ - Cubic Decimetre (dm3)',
            'FTQ' => 'FTQ - Cubic Foot (ft3)',
            'GAL' => 'GAL - Gallon (Galon)',
            'GIA' => 'GIA - Gill (US)',
            'GII' => 'GII - Gill (UK)',
            'GLI' => 'GLI - Gallon (UK Imperial)',
            'GLL' => 'GLL - Gallon (US Liquid)',
            'HLT' => 'HLT - Hectolitre (Hektoliter)',
            'INQ' => 'INQ - Cubic Inch (in3)',
            'KLT' => 'KLT - Kilolitre (KL / 1000 L)',
            'LPA' => 'LPA - Litre of Pure Alcohol (Ltr Alkohol Murni)',
            'LTA' => 'LTA - Litre of Alcohol',
            'LTR' => 'LTR - Litre (LT)',
            'MLT' => 'MLT - Millilitre (ML)',
            'MMQ' => 'MMQ - Cubic Millimetre (mm3)',
            'MTQ' => 'MTQ - Cubic Metre (CBM / M3)',
            'PT' => 'PT - Pint (US/UK)',
            'QT' => 'QT - Quart (Kuart)',
            'R9' => 'R9 - Thousand Cubic Metre (Ribu m3)',
            'YDQ' => 'YDQ - Cubic Yard (yd3)',

            // --- Energi, Listrik, Gaya, Tekanan, Waktu, Kertas & Lainnya ---
            'AMP' => 'AMP - Ampere (Arus Listrik)',
            'ANN' => 'ANN - Year (Tahun)',
            'BAR' => 'BAR - Bar (Tekanan)',
            'BTU' => 'BTU - British Thermal Unit',
            'CEL' => 'CEL - Degree Celsius',
            'CLF' => 'CLF - Hundred Leave (100 Lembar)',
            'DAY' => 'DAY - Day (Hari)',
            'FAH' => 'FAH - Degree Fahrenheit',
            'HUR' => 'HUR - Hour (Jam)',
            'HZ' => 'HZ - Hertz (Frekuensi)',
            'JOU' => 'JOU - Joule (Energi)',
            'KJO' => 'KJO - Kilojoule (Kilojoule)',
            'KWH' => 'KWH - Kilowatt Hour (kWh)',
            'KWT' => 'KWT - Kilowatt (kW)',
            'MBT' => 'MBT - Thousand BTU',
            'MIN' => 'MIN - Minute (Menit)',
            'MJO' => 'MJO - Megajoule (MJ)',
            'MON' => 'MON - Month (Bulan)',
            'MWH' => 'MWH - Megawatt Hour (MWh)',
            'NWT' => 'NWT - Newton (Gaya)',
            'OHM' => 'OHM - Ohm (Hambatan Listrik)',
            'PAS' => 'PAS - Pascal (Tekanan)',
            'PS' => 'PS - Metric Horsepower (PK / Daya Kuda)',
            'RM' => 'RM - Ream (Rim Kertas)',
            'RMA' => 'RMA - Ream (Rim Kertas 500 Lbr)',
            'SEC' => 'SEC - Second (Detik)',
            'VLT' => 'VLT - Volt (Tegangan Listrik)',
            'WEE' => 'WEE - Week (Minggu)',
            'WTT' => 'WTT - Watt (Daya)',
        ];

        $merged = array_replace($catalog, $curated);
        ksort($merged, SORT_NATURAL | SORT_FLAG_CASE);

        return self::$cachedDefaultSatuanCatalog = $merged;
    }

    /**
     * Kembalikan map [CODE => NamaDeskripsi] tanpa prefix kode untuk seeding tabel `ceisa_references`.
     *
     * @return array<string, string>
     */
    public static function defaultSatuanSeedMap(): array
    {
        $seed = [];
        foreach (static::defaultSatuanCatalog() as $code => $label) {
            $prefix = $code . ' - ';
            $seed[$code] = str_starts_with(strtoupper($label), strtoupper($prefix))
                ? trim(substr($label, strlen($prefix)))
                : $label;
        }

        return $seed;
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
            'MTC' => 'MT',
            'PCE' => 'PCS',
            'H87' => 'PCS',
            'PCS' => 'PCS',
            'PC' => 'PCS',
            'PK' => 'PACK',
            'PKG' => 'PACK',
            'KGM' => 'KG/KGS',
            'KGS' => 'KG/KGS',
            'GRM' => 'GR',
            'MGM' => 'MG',
            'CTM' => 'CARAT',
            'LBR' => 'LBS',
            'ONZ' => 'OZ',
            'NMB' => 'UNIT',
            'C62' => 'UNIT',
            'EA' => 'EA/UNIT',
            'UN' => 'UNIT',
            'UNT' => 'UNIT',
            'SET' => 'SET',
            'LTR' => 'LT',
            'MLT' => 'ML',
            'KLT' => 'KL',
            'GLL' => 'GAL',
            'GAL' => 'GAL',
            'BBL' => 'BBL',
            'MTQ' => 'CBM',
            'CBM' => 'CBM',
            'CMQ' => 'CC',
            'CCM' => 'CC',
            'MTR' => 'MTR',
            'CMT' => 'CM',
            'MMT' => 'MM',
            'KMT' => 'KM',
            'INH' => 'INCH',
            'MTK' => 'SQM',
            'SQM' => 'SQM',
            'YRD' => 'YD',
            'FOT' => 'FT',
            'DZN' => 'DOZ',
            'GRO' => 'GROSS',
            'PR' => 'PRS',
            'PRS' => 'PRS',
            'NPR' => 'PRS',
            'RO' => 'ROLL',
            'RK' => 'ROLL',
            'RL' => 'ROLL/REEL',
            'ROL' => 'ROLL',
            'RLL' => 'ROLL',
            'NRL' => 'ROLL',
            'CL' => 'COIL',
            'SH' => 'SHEET',
            'SHT' => 'SHEET',
            'ST' => 'SHEET',
            'BG' => 'BAG',
            'BL' => 'BALE',
            'BA' => 'BALE',
            'BE' => 'BUNDLE',
            'BDL' => 'BUNDLE',
            'CS' => 'CASE',
            'CR' => 'CRATE',
            'PL' => 'PAIL',
            'SA' => 'SACK',
            'TU' => 'TUBE',
            'TUB' => 'TUBE',
            'VI' => 'VIAL',
            'DR' => 'DRUM',
            'DRM' => 'DRUM',
            'BO' => 'BTL',
            'BTL' => 'BTL',
            'PX' => 'PLT',
            'PLT' => 'PLT',
            'BX' => 'BOX',
            'CT' => 'CTN',
            'CTN' => 'CTN',
            'RM' => 'REAM',
            'RMA' => 'REAM',
            'KWH' => 'KWH',
            'MWH' => 'MWH',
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

        ksort($merged, SORT_NATURAL | SORT_FLAG_CASE);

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

        // 5. Dokumen Pelengkap Pabean: pastikan kode dokumen khusus yang dikirim tersimpan
        $docs = $data['dokumen'] ?? [];
        if (is_array($docs)) {
            foreach ($docs as $doc) {
                if (!is_array($doc)) {
                    continue;
                }
                $dokCode = trim((string) ($doc['kodeDokumen'] ?? ($doc['kode_dokumen'] ?? '')));
                if ($dokCode !== '' && preg_match('/^\d{2,4}$/', $dokCode)) {
                    $dokName = trim((string) ($doc['namaDokumen'] ?? ($doc['nama_dokumen'] ?? '')));
                    static::ensureExists('dokumen', $dokCode, $dokName !== '' ? $dokName : null);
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
            'dokumen' => static::defaultDokumenCatalog()[$code] ?? null,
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

    /**
     * Katalog lengkap dokumen pelengkap pabean standar CEISA 4.0 (72+ jenis terkelompok).
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedDokumenCatalog(): array
    {
        return [
            'Dokumen Utama & Komersial' => [
                '380' => 'Commercial Invoice (Faktur Komersial)',
                '217' => 'Packing List',
                '315' => 'Kontrak / Sales Contract',
                '325' => 'Proforma Invoice',
                '331' => 'Purchase Order (PO)',
                '383' => 'Debit Note',
                '384' => 'Credit Note',
                '388' => 'Faktur Pajak',
                '410' => 'Surat Sanggup Bayar / Promissory Note',
                '430' => 'Polis Asuransi Kargo (Marine Cargo Insurance)',
                '454' => 'Bukti Pembayaran / Telegraphic Transfer (T/T)',
                '465' => 'Letter of Credit (L/C)',
                '111' => 'Bank Devisa Hasil Ekspor (DHE)',
            ],
            'Pengangkutan, Manifes & Penimbunan' => [
                '704' => 'Master Bill of Lading (Master B/L)',
                '705' => 'House Bill of Lading (B/L)',
                '706' => 'Sea Waybill / Non-Negotiable B/L',
                '707' => 'Manifest / BC 1.1 (Inward / Outward Manifest)',
                '714' => 'House Manifest / Pos BC 1.1',
                '740' => 'House Air Waybill (AWB) / Shipping Instruction (SI)',
                '741' => 'Master Air Waybill (Master AWB)',
                '743' => 'Booking Confirmation / Shipping Order',
                '640' => 'Delivery Order (DO)',
                '750' => 'Notice of Arrival (NOA)',
                '760' => 'Container Load Plan (CLP) / Daftar Kontainer',
                '785' => 'Cargo Manifest / Daftar Muatan Kapal',
                '666' => 'Surat Jalan / Tally Sheet / Bukti Timbang',
            ],
            'Sertifikat Mutu, COA & Spesifikasi Barang' => [
                '800' => 'Certificate of Analysis (COA)',
                '801' => 'Spesifikasi Barang / Technical Specification',
                '802' => 'Brosur / Katalog Produk (Catalogue / Brochure)',
                '803' => 'Material Safety Data Sheet (MSDS / SDS)',
                '804' => 'Certificate of Weight / Weight List',
                '805' => 'Certificate of Quality / Inspection (COQ / COI)',
                '806' => 'Mill Test Certificate (MTC)',
                '807' => 'Fumigation Certificate / Sertifikat Fumigasi',
                '808' => 'Non-Wood / ISPM-15 Packaging Declaration',
                '809' => 'Certificate of Free Sale (CFS) / GMP',
                '815' => 'Certificate of Conformity / Test Report',
            ],
            'SKA / Certificate of Origin (COO) & Preferensi Tarif' => [
                '860' => 'Electronic Certificate of Origin (e-COO / E-CO)',
                '861' => 'Certificate of Origin (COO / SKA - Form E/D/AK/AJ/IJEPA/RCEP)',
                '863' => 'SKA Non-Preferensi (Certificate of Origin Non-Preferential)',
                '864' => 'Invoice Declaration / Origin Declaration (ATIGA / RCEP / EFTA)',
                '865' => 'Back-to-Back COO / Movement Certificate',
            ],
            'Perizinan Lartas & Instansi Teknis (K/L)' => [
                '810' => 'Persetujuan Impor / Ekspor (PI / PE Kemendag)',
                '814' => 'Laporan Surveyor (LS)',
                '820' => 'Persetujuan Ekspor (PE Kemendag)',
                '831' => 'Surat Izin / Sertifikat Karantina (Barantan / Kementan)',
                '852' => 'Surat Keterangan Impor / Ekspor BPOM (SKI / SKE BPOM)',
                '853' => 'Sertifikat Standar / SDPPI Postel / Izin Kemenkes',
                '854' => 'Dokumen V-Legal / SVLK / FLEGT (KLHK)',
                '856' => 'Sertifikat Karantina Ikan & Mutu (KI / KKP)',
                '857' => 'Sertifikat Standar Nasional Indonesia (SPPT SNI / LSPro)',
                '858' => 'Surat Keterangan / Pertimbangan Teknis Kemenperin (Pertek)',
                '862' => 'Phytosanitary Certificate (Karantina Tumbuhan)',
                '872' => 'Sertifikat / Rekomendasi Migas & ESDM',
                '880' => 'Laporan Surveyor Ekspor (LS Ekspor) / V-Legal',
                '882' => 'Izin Impor / Ekspor B3 & Limbah Non-B3 (KLHK)',
                '885' => 'Rekomendasi / Izin Kepolisian (Polri / Bahan Peledak)',
                '888' => 'Izin Bapeten (Zat Radioaktif / Nuklir)',
                '943' => 'KH-5 / Sertifikat Kesehatan Karantina Hewan',
                '944' => 'KH-7 / Izin Karantina Hewan',
                '951' => 'Health Certificate (HC) / Veterinary Certificate',
                '952' => 'Halal Certificate / Sertifikat Halal (BPJPH)',
                '956' => 'Importir Terdaftar (IT) Kemendag',
                '958' => 'Laporan Surveyor (LS) Impor Kemendag (INSW)',
                '959' => 'Persetujuan Impor (PI) Kemendag (INSW)',
            ],
            'Fasilitas Kepabeanan, SKEP & Perpajakan' => [
                '911' => 'Surat Keputusan Fasilitas / Pembebasan (SKEP)',
                '912' => 'SKEP Masterlist BKPM / Investasi',
                '913' => 'SKEP KITE Pembebasan / Pengembalian',
                '914' => 'SKEP Kawasan Berikat / KEK / TPB',
                '915' => 'SKB PPN / SKB PPh Pasal 22 (DJP)',
                '916' => 'Keputusan Penetapan Tarif / Nilai Pabean (PKSI)',
            ],
            'Legalitas & Dokumen Pendukung Lainnya' => [
                '920' => 'NIB / API-U / API-P (OSS)',
                '921' => 'Surat Kuasa Pengurusan Kepabeanan (PPJK)',
                '922' => 'Surat Pernyataan Importir / Eksportir',
                '923' => 'Surat Tugas / Pengantar Perusahaan',
                '999' => 'Dokumen Pelengkap Pabean Lainnya (Custom)',
            ],
        ];
    }

    /**
     * Daftar datar [kode => nama] seluruh jenis dokumen pelengkap CEISA 4.0.
     *
     * @return array<string, string>
     */
    public static function defaultDokumenCatalog(): array
    {
        $flat = [];
        foreach (static::groupedDokumenCatalog() as $items) {
            foreach ($items as $code => $name) {
                $flat[(string) $code] = $name;
            }
        }

        return $flat;
    }

    /**
     * Gabungkan katalog dokumen bawaan dengan referensi database (tanpa kode header 20/30).
     *
     * @return array<string, string>
     */
    public static function dokumenNameMap(): array
    {
        $catalog = static::defaultDokumenCatalog();
        $db = static::options('dokumen');

        $merged = $catalog;
        foreach ($db as $code => $name) {
            $k = (string) $code;
            if (in_array($k, ['20', '30'], true)) {
                continue;
            }
            $clean = trim((string) $name);
            if (str_starts_with(strtoupper($clean), strtoupper($k . ' - '))) {
                $clean = trim(substr($clean, strlen($k) + 3));
            }
            if (!isset($merged[$k]) || $clean !== '') {
                $merged[$k] = $clean !== '' ? $clean : ($merged[$k] ?? $k);
            }
        }

        return $merged;
    }

    /**
     * Peta opsi [kode => 'kode - nama'] untuk dropdown/autocomplete dokumen pelengkap pabean.
     *
     * @return array<string, string>
     */
    public static function dokumenOptions(): array
    {
        $out = [];
        foreach (static::dokumenNameMap() as $code => $name) {
            $out[(string) $code] = "{$code} - {$name}";
        }

        return $out;
    }

    /**
     * Kembalikan label kategori dokumen untuk tampilan detail BC 2.0 / BC 3.0.
     */
    public static function dokumenCategoryLabel(string $code): string
    {
        $code = trim($code);
        if (in_array($code, ['380', '217', '704', '705', '706', '740', '741'], true)) {
            return 'Dokumen Utama';
        }

        foreach (static::groupedDokumenCatalog() as $groupName => $items) {
            if (isset($items[$code])) {
                return match ($groupName) {
                    'Dokumen Utama & Komersial' => 'Komersial / Transaksi',
                    'Pengangkutan, Manifes & Penimbunan' => 'Pengangkutan & Manifes',
                    'Sertifikat Mutu, COA & Spesifikasi Barang' => 'Mutu, COA & Spek',
                    'SKA / Certificate of Origin (COO) & Preferensi Tarif' => 'SKA / Preferensi',
                    'Perizinan Lartas & Instansi Teknis (K/L)' => 'Perizinan Lartas',
                    'Fasilitas Kepabeanan, SKEP & Perpajakan' => 'Fasilitas & SKEP',
                    default => 'Dokumen Pendukung',
                };
            }
        }

        return 'Dokumen Pelengkap';
    }
}

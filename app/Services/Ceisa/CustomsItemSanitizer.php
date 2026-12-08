<?php

namespace App\Services\Ceisa;

use App\Models\CeisaReference;

/**
 * Sanitasi uraian barang dan pemformatan label satuan standar CEISA 4.0 (PIB & PEB).
 * Memastikan token satuan komersial/kemasan tidak bocor masuk ke uraian barang,
 * tanpa merusak nama produk sah seperti "DIESEL GENERATOR SET" atau "POWER SUPPLY UNIT".
 */
class CustomsItemSanitizer
{
    /**
     * Singkatan satuan/kemasan komersial yang tidak ambigu jika berdiri di akhir uraian.
     */
    private const UNAMBIGUOUS_TRAILING_UNITS = [
        'PCS', 'PC', 'PCE', 'CTN', 'CTNS', 'PKG', 'PKGS', 'PK',
        'KGS', 'KG', 'KGM', 'MT', 'M/T', 'TNE', 'BTL', 'BTLS',
        'PLT', 'PLTS', 'DZN', 'DOZ', 'PRS', 'CBM', 'MTQ', 'SQM',
        'MTK', 'NOS', 'EA', 'UNT', 'MTR', 'LTR', 'MLT', 'GRM',
        'LBR', 'C62', 'NMB', 'YRD', 'FOT', 'CMT', 'RL', 'DR',
    ];

    /**
     * Kata satuan bahasa Inggris yang dapat menjadi bagian nama benda sah jika berdiri tanpa angka/pemisah
     * (mis. "DIESEL GENERATOR SET", "POWER SUPPLY UNIT", "GEAR BOX", "LUNCH BOX").
     */
    private const AMBIGUOUS_WORD_UNITS = [
        'UNIT', 'UNITS', 'SET', 'SETS', 'BOX', 'BOXES', 'BAG', 'BAGS',
        'ROLL', 'ROLLS', 'DRUM', 'DRUMS', 'CAN', 'CANS', 'BAR', 'BARS',
        'CASE', 'CASES', 'SHEET', 'SHEETS', 'TUBE', 'TUBES', 'COIL', 'COILS',
        'PAIR', 'PAIRS', 'PACK', 'PACKS', 'CARTON', 'CARTONS', 'PIECE', 'PIECES',
        'BOTTLE', 'BOTTLES', 'PALLET', 'PALLETS', 'BALE', 'BALES',
        'SACK', 'SACKS', 'BUNDLE', 'BUNDLES', 'CRATE', 'CRATES', 'PAIL', 'PAILS',
        'LITER', 'LITERS', 'LITRE', 'LITRES', 'METER', 'METERS', 'METRE', 'METRES',
        'KILO', 'KILOS', 'KILOGRAM', 'KILOGRAMS', 'METRIC TON', 'METRIC TONS', 'TON', 'TONS', 'TONNE',
        'DOZEN', 'DOZENS', 'YARD', 'YARDS', 'FEET', 'FOOT', 'GRAM', 'GRAMS', 'POUND', 'POUNDS',
        'BUAH', 'BIJI', 'LEMBAR', 'BATANG', 'KOTAK', 'KARUNG', 'KARTON', 'LUSIN', 'PASANG', 'BOTOL', 'KALENG',
    ];

    /**
     * Simbol satuan CJK yang dapat muncul langsung setelah angka/uraian.
     */
    private const CJK_UNITS = ['个', '個', '件', '箱', '套', '卷', '巻', '桶', '袋', '包', '吨', '噸', '公斤', '千克', '台', '部', '支', '张', '枚', '打', '瓶'];

    /**
     * Bersihkan uraian barang dari kebocoran qty/satuan di bagian akhir, sambil mempertahankan
     * token nama/spesifikasi produk yang sah.
     *
     * @return array{uraian: string, detected_unit: ?string, detected_qty: ?float}
     */
    public static function sanitizeUraianAndUnit(string $rawDesc, ?string $existingUnit = null): array
    {
        $original = trim((string) preg_replace('/\s+/u', ' ', $rawDesc));
        if ($original === '') {
            return [
                'uraian' => '',
                'detected_unit' => self::normalizeNullableUnit($existingUnit),
                'detected_qty' => null,
            ];
        }

        $working = $original;
        $detectedUnit = null;
        $detectedQty = null;

        $allWordUnits = array_merge(self::UNAMBIGUOUS_TRAILING_UNITS, self::AMBIGUOUS_WORD_UNITS);
        usort($allWordUnits, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $allUnitAlt = implode('|', array_map(fn (string $u) => preg_quote($u, '/'), $allWordUnits));

        $unambigSorted = self::UNAMBIGUOUS_TRAILING_UNITS;
        usort($unambigSorted, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $unambigAlt = implode('|', array_map(fn (string $u) => preg_quote($u, '/'), $unambigSorted));

        $ambigSorted = self::AMBIGUOUS_WORD_UNITS;
        usort($ambigSorted, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $ambigAlt = implode('|', array_map(fn (string $u) => preg_quote($u, '/'), $ambigSorted));

        $cjkAlt = implode('|', array_map(fn (string $u) => preg_quote($u, '/'), self::CJK_UNITS));

        // Lakukan maksimal 3 iterasi untuk membersihkan pola beruntun seperti "10 CTNS 200 PCS" atau "200 PCS (CTN)"
        for ($pass = 0; $pass < 3; $pass++) {
            $before = $working;

            // 1. Pola berpemisah eksplisit di akhir: "(PCS)", "[SET]", "/PCS", "@UNIT", "- CTN", ", KGS", "PER PCS"
            $delimRegex = '/(?:\s*[\(\[]\s*(' . $allUnitAlt . '|' . $cjkAlt . ')\s*[\)\]]|\s*(?:\/|@|,|-|\bPER\b)\s*(' . $allUnitAlt . '|' . $cjkAlt . '))\.?\s*$/iu';
            if (preg_match($delimRegex, $working, $m)) {
                $unitFound = trim((string) ($m[1] ?: ($m[2] ?? '')));
                $candidate = trim(substr($working, 0, -strlen($m[0])));
                if ($candidate !== '') {
                    $working = $candidate;
                    if ($detectedUnit === null && $unitFound !== '') {
                        $detectedUnit = mb_strtoupper($unitFound, 'UTF-8');
                    }
                    continue;
                }
            }

            // 2. Pola "<qty> <unit>" (termasuk CJK) di akhir: "WIDGET ABC 200 PCS", "COFFEE 300 BAGS", "PIPE 100 x PCS"
            $qtyUnitRegex = '/^(.*?)(?:[\s,;:\-\/]+)\(?([0-9]+(?:[.,][0-9]+)*)\s*[x\*×]?\s*(?:(' . $allUnitAlt . ')\b|(' . $cjkAlt . '))\)?\.?\s*$/iu';
            if (preg_match($qtyUnitRegex, $working, $m)) {
                $candidate = trim($m[1]);
                $rawNum = trim($m[2]);
                $unitFound = trim((string) ($m[3] ?: ($m[4] ?? '')));
                if ($candidate !== '' && !preg_match('/^(?:NO\.?|MODEL|TYPE|SERI|LOT|SIZE|GRADE)$/i', $candidate)) {
                    $working = $candidate;
                    $detectedUnit = $detectedUnit ?? mb_strtoupper($unitFound, 'UTF-8');
                    $detectedQty = $detectedQty ?? self::parseNumber($rawNum);
                    continue;
                }
            }

            // 2b. Pola "<unit> <qty>" di akhir: "STEEL BOLT M10 PCS 500" atau "BRACKET UNIT: 25"
            $unitQtyRegex = '/^(.*?)(?:[\s,;:\-\/]+)\b(' . $allUnitAlt . ')\b\s*[:\-]?\s*([0-9]+(?:[.,][0-9]+)*)\s*$/iu';
            if (preg_match($unitQtyRegex, $working, $m)) {
                $candidate = trim($m[1]);
                $unitFound = trim($m[2]);
                $rawNum = trim($m[3]);
                if ($candidate !== '') {
                    $working = $candidate;
                    $detectedUnit = $detectedUnit ?? mb_strtoupper($unitFound, 'UTF-8');
                    $detectedQty = $detectedQty ?? self::parseNumber($rawNum);
                    continue;
                }
            }

            // 3. Singkatan satuan teknis yang tidak ambigu di ujung uraian: "STEEL PIPE PCS", "WIDGET ABC KGS."
            $unambigRegex = '/^(.*?)(?:[\s,;:\-\/]+)\b(' . $unambigAlt . ')\b\.?\s*$/iu';
            if (preg_match($unambigRegex, $working, $m)) {
                $candidate = trim($m[1]);
                $unitFound = trim($m[2]);
                if ($candidate !== '' && mb_strlen($candidate, 'UTF-8') >= 2) {
                    $working = $candidate;
                    $detectedUnit = $detectedUnit ?? mb_strtoupper($unitFound, 'UTF-8');
                    continue;
                }
            }

            // 4. Satuan CJK berdiri di akhir
            $cjkRegex = '/^(.*?)\s*(' . $cjkAlt . ')\s*$/u';
            if (preg_match($cjkRegex, $working, $m)) {
                $candidate = trim($m[1]);
                if ($candidate !== '') {
                    $working = $candidate;
                    $detectedUnit = $detectedUnit ?? trim($m[2]);
                    continue;
                }
            }

            // 5. Kata satuan Inggris ambigu hanya dihapus jika didahului pemisah eksplisit (-, /, ,, :, tab, atau >=2 spasi)
            // Note: gunakan rawDesc sebelum collapse? Di sini $working sudah collapsed, jadi pemisah tanda baca -, /, ,, : masih ada.
            $ambigSepRegex = '/^(.*?)(?:\s*[-\/,;:]\s*)\b(' . $ambigAlt . ')\b\.?\s*$/iu';
            if (preg_match($ambigSepRegex, $working, $m)) {
                $candidate = trim($m[1]);
                if ($candidate !== '') {
                    $working = $candidate;
                    $detectedUnit = $detectedUnit ?? mb_strtoupper(trim($m[2]), 'UTF-8');
                    continue;
                }
            }

            if ($working === $before) {
                break;
            }
        }

        // Juga cek pemisah tab atau >=2 spasi di input mentah sebelum collapse (mis. "HYDRAULIC PUMP  UNIT")
        if (preg_match('/^(.*?)(?:\t|\s{2,})\b(' . $ambigAlt . ')\b\.?\s*$/iu', trim($rawDesc), $rawSepMatch)) {
            $rawCandidate = trim((string) preg_replace('/\s+/u', ' ', $rawSepMatch[1]));
            if ($rawCandidate !== '' && mb_strlen($rawCandidate, 'UTF-8') < mb_strlen($working, 'UTF-8')) {
                $working = $rawCandidate;
                $detectedUnit = $detectedUnit ?? mb_strtoupper(trim($rawSepMatch[2]), 'UTF-8');
            }
        }

        // Bersihkan sisa tanda baca menggantung di ujung
        $working = trim($working, " \t\n\r\0\x0B,-/:;");
        $working = trim((string) preg_replace('/\s+/u', ' ', $working));

        if ($working === '') {
            $working = $original;
        }

        return [
            'uraian' => $working,
            'detected_unit' => self::normalizeNullableUnit($existingUnit) ?? $detectedUnit,
            'detected_qty' => $detectedQty,
        ];
    }

    /**
     * Format kode satuan CEISA menjadi label bersih tanpa duplikasi, mis. "PCE" -> "PCE (Piece)".
     * Menghindari tampilan duplikat seperti "PCE (PCE)".
     */
    public static function formatSatuanLabel(?string $code): string
    {
        $clean = mb_strtoupper(trim((string) ($code ?? '')), 'UTF-8');
        if ($clean === '') {
            $clean = 'PCE';
        }

        $catalog = CeisaReference::defaultSatuanCatalog();
        if (isset($catalog[$clean])) {
            $rawLabel = $catalog[$clean];
            // Ubah "PCE - Piece (PCS / Unit)" => ambil "Piece"
            if (preg_match('/^[A-Z0-9]+\s*-\s*([^\(]+)/i', $rawLabel, $m)) {
                $shortName = trim($m[1]);
                if ($shortName !== '' && strcasecmp($shortName, $clean) !== 0) {
                    return "{$clean} ({$shortName})";
                }
            }
        }

        $extraNames = [
            'C62' => 'Unit',
            'NMB' => 'Unit',
            'PK' => 'Package',
            'CT' => 'Carton',
            'BX' => 'Box',
            'BG' => 'Bag',
            'BL' => 'Bale',
            'CS' => 'Case',
            'CR' => 'Crate',
            'CL' => 'Coil',
            'BE' => 'Bundle',
            'PL' => 'Pail',
            'ST' => 'Sheet',
            'TU' => 'Tube',
            'BR' => 'Bar',
            'RO' => 'Roll',
            'DR' => 'Drum',
            'BO' => 'Bottle',
            'PX' => 'Pallet',
            'PR' => 'Pair',
            'NPR' => 'Pair',
            'DZN' => 'Dozen',
            'KGM' => 'Kilogram',
            'TNE' => 'Metric Ton',
            'LTR' => 'Litre',
            'MLT' => 'Millilitre',
            'MTR' => 'Metre',
            'CMT' => 'Centimetre',
            'MTQ' => 'Cubic Metre',
            'MTK' => 'Square Metre',
            'SET' => 'Set',
            'GRM' => 'Gram',
            'LBR' => 'Pound',
            'YRD' => 'Yard',
            'FOT' => 'Foot',
        ];

        if (isset($extraNames[$clean]) && strcasecmp($extraNames[$clean], $clean) !== 0) {
            return "{$clean} ({$extraNames[$clean]})";
        }

        return $clean;
    }

    private static function normalizeNullableUnit(?string $unit): ?string
    {
        $u = mb_strtoupper(trim((string) ($unit ?? '')), 'UTF-8');
        return $u !== '' ? $u : null;
    }

    private static function parseNumber(string $raw): float
    {
        $s = trim($raw);
        if (str_contains($s, ',') && str_contains($s, '.')) {
            if (strrpos($s, ',') > strrpos($s, '.')) {
                $s = str_replace('.', '', $s);
                $s = str_replace(',', '.', $s);
            } else {
                $s = str_replace(',', '', $s);
            }
        } elseif (str_contains($s, ',')) {
            $s = preg_match('/^\d{1,3}(,\d{3})+$/', $s)
                ? str_replace(',', '', $s)
                : str_replace(',', '.', $s);
        }

        return (float) $s;
    }
}

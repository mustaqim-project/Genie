<?php

namespace App\Services\Shipment\Extraction;

use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\ShippingVendor;
use App\Models\TaxRule;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Ceisa\CeisaKursService;
use App\Services\Ceisa\CustomsItemSanitizer;
use App\Services\Security\DocumentUploadGuard;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

trait ParsesCargoAndCommercialTrait
{
    /**
     * Parsing angka terlokalisasi (format US "17,540.000" maupun Eropa/ID "150.980,12" / "15328,00").
     */
    public function parseLocalizedNumber(string $raw): float
    {
        $s = (string) preg_replace('/[^0-9,\.\-]/', '', trim($raw));
        if ($s === '' || $s === '-' || $s === '.' || $s === ',') {
            return 0.0;
        }
        // Format Eropa/ID dengan pemisah ribuan titik & opsional koma desimal: 150.980,12 atau 4.500
        if (preg_match('/^\d{1,3}(\.\d{3})+(,\d{1,4})?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
            return (float) $s;
        }
        // Format koma desimal tanpa pemisah ribuan: 285,12 atau 15328,00 atau 67,020
        if (preg_match('/^\d+,\d{1,4}$/', $s)) {
            return (float) str_replace(',', '.', $s);
        }
        // Format US dengan pemisah ribuan koma: 17,540.000 atau 21,570.00
        if (preg_match('/^\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            return (float) str_replace(',', '', $s);
        }

        return (float) str_replace(',', '', $s);
    }

    /**
     * Deteksi Kemasan, Merek Kemasan (Marks & Numbers), dan Berat (Gross / Netto) multi-bahasa.
     */
    protected function detectPackagingAndWeights(string $text): array
    {
        $kemasan = 0;
        $jenis = null;
        $merk = null;
        $bruto = 0.0;
        $netto = 0.0;

        // Pola tabel ringkasan Packing List 5 kolom: "TOTAL 1167 6648 67,020 15328,00 17540,00" atau "... 15328,00 17540,00TOTAL"
        if (preg_match('/(?:\bTOTAL\s+(\d+)\s+[0-9\.,]+\s+[0-9\.,]+|^\s*(\d+)\s+[0-9\.,]+\s+[0-9\.,]+)\s+([0-9\.,]+)\s+([0-9\.,]+)(?:\s*TOTAL\b|\b)/im', $text, $plTot)) {
            $kemasan = (int) ($plTot[1] !== '' ? $plTot[1] : $plTot[2]);
            $nwCand = $this->parseLocalizedNumber($plTot[3]);
            $gwCand = $this->parseLocalizedNumber($plTot[4]);
            if ($nwCand > 0 && $gwCand >= $nwCand) {
                $netto = $nwCand;
                $bruto = $gwCand;
            }
        }

        if ($kemasan === 0 && preg_match('/Total\s+[\d\.]+\s+(\d+)\s+([0-9\.]+)/i', $text, $totMatch)) {
            $kemasan = (int) $totMatch[1];
            $wtCombined = $totMatch[2];

            if (preg_match('/^(\d{5})(\d{5}\.\d{2})$/', $wtCombined, $wtM)) {
                $netto = (float) $wtM[1];
                $bruto = (float) $wtM[2];
            } elseif (preg_match('/^(\d{4,6})\s+(\d{4,6}\.\d{2})$/', $wtCombined, $wtM)) {
                $netto = (float) $wtM[1];
                $bruto = (float) $wtM[2];
            }
        }

        if (preg_match('/(?:TOTAL\s+(?:NO\.?\s*OF\s*)?(?:PACKAGES|CARTONS|KEMASAN|PALLETS)|NO\.?\s*OF\s+(?:PACKAGES|PKGS)|JUMLAH\s+KEMASAN|PACKAGES|KEMASAN|KOLI|总件数|总箱数|件数|箱数|総梱包数|총포장수|PACKSTÜCKE|COLIS|BULTOS)[ \t:：#\-]+([0-9][0-9,\.]*)(?!\s*KGS?\b)(?:[ \t]+([A-Z]{2,12}|箱|件|包|托))?/iu', $text, $pm)) {
            $candKemasan = (int) round($this->parseLocalizedNumber($pm[1]));
            if ($candKemasan > 0 && $candKemasan <= 500000) {
                $kemasan = $candKemasan;
            }
            if (!empty($pm[2])) {
                $jenis = $this->normalizeKemasanCode($pm[2]);
            }
        } elseif ($kemasan === 0 && preg_match('/\b(\d{1,6})\s*(PACKAGES|CARTONS|CTNS|PKGS|PACKS|PALLETS|BAGS|BOXES|DRUMS|CRATES|ROLLS|REELS|CASES|SACKS|SACK|BALES|BALE|COILS|COIL|SHEETS|SHEET|PAILS|PAIL|BUNDLES|BUNDLE|CYLINDERS|TUBES|SKIDS|KOLI|SAK|PETI|DUS|件|箱|包|托)(?=$|\s|[\p{P}])/iu', $text, $pm)) {
            $candKemasan = (int) $pm[1];
            if ($candKemasan > 0 && $candKemasan <= 500000) {
                $kemasan = $candKemasan;
                $jenis = $this->normalizeKemasanCode($pm[2]);
            }
        }

        // Deteksi Merek / Marks & Numbers (misal: "N/M", "NO MARK", "SHIPPING MARKS: ABC")
        if (preg_match('/(?:SHIPPING\s+MARKS?|MARKS?\s*(?:&|AND)?\s*(?:NUMBERS?|NO\.?S?)|MEREK\s+KEMASAN|MEREK|MERK|唛头|荷印|화인|MARQUES|MARKIERUNG)[\s:：#\-]+([^\r\n]{1,60})/iu', $text, $mkM)) {
            $candMk = trim($mkM[1]);
            if ($candMk !== '' && !preg_match('/^(?:\(\d+\)|QUANTITY|KIND|DESCRIPTION|WEIGHT|CONTAINER)/i', $candMk)) {
                $merk = mb_substr($candMk, 0, 50);
            }
        } elseif (preg_match('/(?:^|\n)\s*(N\/M|NO\s+MARKS?)\s*(?:$|\n)/im', $text, $nmM)) {
            $merk = strtoupper(trim($nmM[1])) === 'NO MARK' ? 'N/M' : strtoupper(trim($nmM[1]));
        }

        if (preg_match('/(?:GROSS\s*WEIGHT|G\.?W\.?|T\.?G\.?W\.?|BERAT\s+KOTOR|BRUTO|毛重|総重量|총중량|BRUTTOGEWICHT|POIDS\s+BRUT|PESO\s+BRUTO)[\s:：#\-]+([0-9][0-9\.,]{0,18})(?!\s*(?:CBM|M3|M³|CU\.?M)\b)/iu', $text, $matches)) {
            $brutoVal = $this->parseLocalizedNumber($matches[1]);
            if ($brutoVal > 0) {
                $bruto = $brutoVal;
            }
        } elseif ($bruto <= 0 && preg_match('/\b([0-9][0-9,\.]{2,15})\s*KGS?\b/i', $text, $matches)) {
            $brutoVal = $this->parseLocalizedNumber($matches[1]);
            if ($brutoVal > 0) {
                $bruto = $brutoVal;
            }
        }

        if (preg_match('/(?:NET\s*WEIGHT|N\.?W\.?|T\.?N\.?W\.?|BERAT\s+BERSIH|NETTO|净重|正味重量|순중량|NETTOGEWICHT|POIDS\s+NET|PESO\s+NETO)[\s:：#\-]+([0-9][0-9\.,]{0,18})/iu', $text, $matches)) {
            $nettoVal = $this->parseLocalizedNumber($matches[1]);
            if ($nettoVal > 0) {
                $netto = $nettoVal;
            }
        }

        return [
            'total_kemasan' => $kemasan,
            'jenis_kemasan' => $jenis ?? 'PK',
            'merk_kemasan' => $merk ?? 'N/M',
            'total_bruto' => $bruto,
            'total_netto' => $netto,
        ];
    }

    /**
     * Deteksi Nilai Komersial, Incoterm, Asuransi, Freight & Valuta dari Dokumen (Invoice / Packing List)
     */
    public function detectCommercialValues(string $text, bool $isExport = false): array
    {
        $currency = null;
        $nonCurrencyWords = [
            'FOB', 'CIF', 'CFR', 'CNF', 'EXW', 'FCA', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP', 'FAS',
            'PCS', 'PCE', 'PKG', 'KGS', 'KGM', 'TNE', 'LTR', 'MTR', 'SET', 'DOZ', 'CTN', 'BOX',
            'BAG', 'PDF', 'QTY', 'TTL', 'TAX', 'VAT', 'INV', 'BLN', 'AWB', 'POD', 'POL', 'ETA',
            'ETD', 'NO', 'SUM', 'NET', 'GRO',
        ];

        if (preg_match('/(?:CURRENCY|VALUTA|MATA\s+UANG|币种|货币|通貨|통화|WÄHRUNG|DEVISE|MONEDA)[\s:：#\.\-]+([A-Z]{3})/iu', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/\b(?:TOTAL\s*AMOUNT|TOTAL\s*FOB|TOTAL\s*CIF|FOB|CIF)[\s\S]{0,40}?\(([A-Z]{3})\)/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/\(([A-Z]{3})\)\s*(?:FOB|CIF|TOTAL|AMOUNT)/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        } elseif (preg_match('/(?:TOTAL\s*FOB|TOTAL\s*CIF|TOTAL\s*AMOUNT|INVOICE\s*TOTAL|TOTAL)[\s:#\-]+([A-Z]{3})\b/i', $text, $m)) {
            $cand = strtoupper($m[1]);
            if (!in_array($cand, $nonCurrencyWords, true)) {
                $currency = $cand;
            }
        }

        if (!$currency) {
            if (preg_match('/\b(CNY|RMB|YUAN)\b/i', $text) || str_contains($text, '¥')) {
                $currency = preg_match('/\b(JPY|JAPAN|TOKYO|OSAKA|YEN)\b/i', $text) ? 'JPY' : 'CNY';
            } elseif (preg_match('/\b(EUR|EURO)\b/i', $text) || str_contains($text, '€')) {
                $currency = 'EUR';
            } elseif (preg_match('/\b(SGD|SINGAPORE DOLLAR)\b/i', $text) || str_contains($text, 'S$')) {
                $currency = 'SGD';
            } elseif (preg_match('/\b(JPY|YEN)\b/i', $text)) {
                $currency = 'JPY';
            } elseif (preg_match('/\b(GBP|POUND)\b/i', $text) || str_contains($text, '£')) {
                $currency = 'GBP';
            } elseif (preg_match('/\b(AUD|AUSTRALIAN DOLLAR)\b/i', $text) || str_contains($text, 'A$')) {
                $currency = 'AUD';
            } elseif (preg_match('/\b(MYR|RINGGIT)\b/i', $text)) {
                $currency = 'MYR';
            } elseif (preg_match('/\b(THB|BAHT)\b/i', $text)) {
                $currency = 'THB';
            } elseif (preg_match('/\b(KRW|WON)\b/i', $text)) {
                $currency = 'KRW';
            } elseif (preg_match('/\b(TWD|NTD)\b/i', $text)) {
                $currency = 'TWD';
            } elseif (preg_match('/\b(HKD)\b/i', $text)) {
                $currency = 'HKD';
            } elseif (preg_match('/\b(VND)\b/i', $text)) {
                $currency = 'VND';
            } elseif (preg_match('/\b(IDR|RUPIAH)\b/i', $text) || str_contains($text, 'Rp')) {
                $currency = 'IDR';
            } else {
                $currency = 'USD';
            }
        }
        CeisaReference::ensureExists('valuta', $currency);

        // Deteksi Incoterm dari CeisaReference 'incoterm' + standar perdagangan internasional
        $incoterm = null;
        $incotermOpts = CeisaReference::options('incoterm');
        $allowedIncoterms = array_values(array_unique(array_merge(
            array_keys($incotermOpts),
            ['CIF', 'FOB', 'CFR', 'CNF', 'EXW', 'FCA', 'CPT', 'CIP', 'DAP', 'DPU', 'DDP', 'FAS']
        )));
        if (preg_match('/(?:INCOTERM|TRADE\s+TERM|TERMS\s+OF\s+DELIVERY|TERM|SYARAT\s+PENYERAHAN|贸易术语|贸易条款|価格条件|인코텀즈)[\s:：#\-]+(' . implode('|', $allowedIncoterms) . ')\b/iu', $text, $im)) {
            $incoterm = strtoupper($im[1]);
            CeisaReference::ensureExists('incoterm', $incoterm);
        }

        $totalValue = 0.0;
        $totalFob = 0.0;
        $freight = 0.0;
        $insurance = 0.0;
        $matchedLabelIsFob = false;

        if (preg_match('/(?:TOTAL[ \t]*FOB|FOB[ \t]*VALUE|NILAI\s+FOB)[ \t:：#¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{1,18})/iu', $text, $fobM)) {
            $totalFob = $this->parseLocalizedNumber($fobM[1]);
            $matchedLabelIsFob = true;
            if (!$incoterm) {
                $incoterm = 'FOB';
            }
        }

        if (preg_match('/(?:TOTAL[ \t]*(?:AMOUNT|CIF|VALUE|INVOICE)|INVOICE[ \t]*TOTAL|GRAND[ \t]*TOTAL|NILAI\s+(?:TOTAL|INVOICE|CIF)|HARGA\s+TOTAL|总金额|合计金额|合计|総額|합계|GESAMTBETRAG|MONTANT\s+TOTAL|IMPORTE\s+TOTAL)[ \t:：#¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{1,18})/iu', $text, $totM)) {
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif ($totalFob > 0) {
            $totalValue = $totalFob;
        } elseif (preg_match('/\bTOTAL\b[^\r\n]{0,40}?(?:¥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)[ \t]*([0-9][0-9\.,]{1,18})/iu', $text, $totM)) {
            // Pola total tabel Invoice dengan simbol/kode valuta di depan angka: "TOTAL 1167 6.648 ¥ 150.980,12"
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif (preg_match('/\bTOTAL\b[^\r\n]{0,40}?([0-9][0-9\.,]{1,18})[ \t]*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)/iu', $text, $totM)) {
            // Pola total tabel Invoice dengan simbol valuta di belakang angka: "TOTAL 1167 6.648 150.980,12 ¥"
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        } elseif (preg_match_all('/([0-9][0-9\.,]{1,18})[ \t]*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR)(?=[\s\S]{0,60}?\bTOTAL\b)/iu', $text, $allTotM) && !empty($allTotM[1])) {
            // Pola total PDF Smalot di mana angka total muncul 1-2 baris di atas kata "TOTAL" (ambil yang paling dekat sebelum TOTAL)
            $totalValue = $this->parseLocalizedNumber((string) end($allTotM[1]));
        } elseif (preg_match('/(?<!\w)TOTAL(?!\s*(?:PACKAGES|CARTONS|NET|GROSS|BRUTO|NETTO|WEIGHT|QTY|QUANTITY|KEMASAN|KONTAINER|CONTAINER|NUMBER))[ \t:#¥￥\$\€\£A-Za-z]{0,12}([0-9]{2,}[0-9\.,]*)/iu', $text, $totM)) {
            $totalValue = $this->parseLocalizedNumber($totM[1]);
        }

        if (preg_match('/(?:OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|ONGKOS\s+ANGKUT|BIAYA\s+ANGKUT|运费|運賃|운임|FRACHT|FRET|FLETE)[\s:：#Â¥¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{0,18})/iu', $text, $frM)) {
            $freight = $this->parseLocalizedNumber($frM[1]);
        }

        if (preg_match('/(?:MARINE\s*INSURANCE|INSURANCE\s*(?:FEE|COST|AMOUNT|PREMIUM)?|ASURANSI|保险费|保険料|보험료|VERSICHERUNG|ASSURANCE|SEGURO)[\s:：#Â¥¥\$\€\£A-Za-z]*?([0-9][0-9\.,]{0,18})/iu', $text, $insM)) {
            $insurance = $this->parseLocalizedNumber($insM[1]);
        }

        if ($totalFob <= 0 && $totalValue > 0) {
            if ($incoterm === 'FOB' || $matchedLabelIsFob) {
                $totalFob = $totalValue;
            } elseif ($freight > 0 && $totalValue >= ($freight + $insurance)) {
                $totalFob = round($totalValue - $freight - $insurance, 2);
            } else {
                $totalFob = $totalValue;
            }
        }

        if ($totalValue <= 0 && $totalFob > 0) {
            $totalValue = round($totalFob + $freight + $insurance, 2);
        }

        if (!$incoterm) {
            $incoterm = ($freight > 0 && $insurance > 0) ? 'CIF' : ($freight > 0 ? 'CFR' : 'FOB');
        }

        // Dapatkan Kurs Pajak Resmi NDBM dari CeisaKursService
        $kurs = null;
        try {
            $kursInfo = $this->kursService->getActiveKurs($currency);
            $kurs = isset($kursInfo['nilai_kurs']) ? (float) $kursInfo['nilai_kurs'] : null;
        } catch (\Throwable) {
            $kurs = null;
        }
        $kurs = $kurs ?? ($currency === 'IDR' ? 1.0 : 0.0);

        return [
            'currency' => $currency,
            'incoterm' => $incoterm,
            'value' => $totalValue,
            'fob' => $totalFob,
            'freight' => $freight,
            'insurance' => $insurance,
            'kurs' => $kurs,
        ];
    }

    /**
     * Deteksi Rincian Seluruh Item Barang Kargo & Pos Tarif HS Code BTKI 2022
     * Secara default berjalan 100% tanpa AI (rule-based + BTKI database).
     *
     * @param  string|null  $packingText  Segmen Packing List terpisah agar tidak memicu duplikasi item dengan Invoice.
     */
    public function detectCargoItems(string $text, string $jenisLayanan, array $packages, array $commercial, ?string $aiModel = null, bool $useAi = false, ?string $packingText = null): array
    {
        // 0. Hanya panggil AI Gateway jika user mengaktifkan mode AI secara eksplisit
        if ($useAi) {
            try {
                /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
                $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
                $aiMatch = $aiService->matchPackingList($text, $aiModel, $jenisLayanan);
                if ($aiMatch['success'] && !empty($aiMatch['items'])) {
                    return $this->deduplicateCargoItems($aiMatch['items'])['items'];
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning("AI matchPackingList fallback to rule-based: " . $e->getMessage());
            }
        }

        $rawLines = explode("\n", $text);
        $lines = $this->mergeWrappedItemLines($rawLines);
        $packingLines = ($packingText !== null && trim($packingText) !== '')
            ? $this->mergeWrappedItemLines(explode("\n", $packingText))
            : $lines;
        $invoiceItems = [];
        $packingItems = [];
        $defaultPpnRate = TaxRule::activeRate('PPN_UMUM', null, 11.0);
        $isExport = ($jenisLayanan === 'EKSPORT_BC30');
        $defaultOriginCountry = $isExport ? 'ID' : strtoupper(trim((string) ($commercial['exporter_country'] ?? '')));
        $defaultPkgCode = $this->normalizeKemasanCode($packages['jenis_kemasan'] ?? 'PK');

        // 1. Ekstraksi Item dari Tabel Commercial Invoice (Mendapatkan Uraian, Qty, Satuan Asli, Harga Satuan, HS Code opsional, dan Total FOB)
        $currToken = '(?:[Â¥¥￥\$\€\£₩元円원]|US\$|S\$|A\$|RM|Rp|\b(?:CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR)\b)';
        $hasInvoicePriceHeader = (bool) preg_match(
            '/(?:UNIT\s*PRICE|TOTAL\s*AMOUNT|HARGA\s*SATUAN|JUMLAH\s*HARGA|单价|單價|金额|總金額|总价|単価|金額|合計金額|단가|금액|EINZELPREIS|GESAMTPREIS|PRIX\s*UNITAIRE|MONTANT|PRECIO\s*UNITARIO|IMPORTE)/iu',
            $text
        );

        $lineCount = count($lines);
        $inNonInvoiceSection = false;
        foreach ($lines as $lineIdx => $line) {
            $trimmed = trim((string) preg_replace('/\s*\|\s*/', ' ', trim($line)));
            if ($trimmed === '') {
                continue;
            }

            // Deteksi batas antar dokumen pada berkas gabungan agar baris Packing List / COO / B/L tidak menimpa atau menduplikasi item Invoice
            if (preg_match('/^(?:---\s*FILE:.*\((?:PL|COO|BL)\)|(?:PACKING\s+LIST|WEIGHT\s+LIST|CERTIFICATE\s+OF\s+ORIGIN|BILL\s+OF\s+LADING|OVERLEAF\s+NOTES)\s*$)/iu', $trimmed)) {
                if (!empty($invoiceItems)) {
                    $inNonInvoiceSection = true;
                    continue;
                }
            } elseif (preg_match('/^(?:---\s*FILE:.*\(INV\)|(?:COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|TAX\s+INVOICE)\s*$)/iu', $trimmed)) {
                $inNonInvoiceSection = false;
            }
            if ($inNonInvoiceSection) {
                continue;
            }

            // Abaikan baris ringkasan ocean freight / asuransi / total
            if (preg_match('/\b(OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|INSURANCE|TOTAL|SUBTOTAL|AMOUNT\s+DUE|GRAND\s+TOTAL)\b|总计|合計|합계/iu', $trimmed)) {
                continue;
            }

            $hasCurrencyMarker = strpos($trimmed, '¥') !== false
                || strpos($trimmed, '￥') !== false
                || strpos($trimmed, '$') !== false
                || strpos($trimmed, '€') !== false
                || strpos($trimmed, '£') !== false
                || strpos($trimmed, '₩') !== false
                || (bool) preg_match('/\b(CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR|RM)\b|[元円원]/iu', $trimmed);

            // Jika baris memiliki simbol/kode mata uang, atau berada di bawah header harga Invoice (dan bukan baris 3-angka CBM/NW/GW Packing List)
            $isPackingThreeNumericTail = (bool) preg_match('/\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}$/', $trimmed) && !$hasCurrencyMarker;

            if ($hasCurrencyMarker || ($hasInvoicePriceHeader && !$isPackingThreeNumericTail)) {
                // Dukung nomor urut "1 ", "1. ", "1) " serta simbol valuta sebelum/sesudah angka
                $rowRegex = '/^(\d{1,3})[\.\)]?\s+([\p{L}\p{N}].*?)\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?$/iu';
                if (preg_match($rowRegex, $trimmed, $outer)) {
                    $no = (int) $outer[1];
                    if ($no >= 1 && $no <= 300) {
                        $content = trim($outer[2]);
                        $numA = $this->parseLocalizedNumber($outer[3]);
                        $numB = $this->parseLocalizedNumber($outer[4]);
                        $trailingCurrencyReversed = (bool) preg_match('/[Â¥¥￥\$\€\£₩元円원]\s*$/u', $trimmed);
                        $unitPrice = $trailingCurrencyReversed ? min($numA, $numB) : $numA;
                        $totalPrice = $trailingCurrencyReversed ? max($numA, $numB) : $numB;
                        $explicitHs = null;

                        if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)?([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                            $explicitHs = $hsM[1];
                            $content = trim(str_replace($hsM[0], '', $content));
                        } elseif (preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]+([0-9Oo]{2})[\.\s]+([0-9Oo]{2})\b/i', $content, $hsSpaced)) {
                            $d1 = str_ireplace(['O', 'o'], '0', $hsSpaced[1]);
                            $d2 = str_ireplace(['O', 'o'], '0', $hsSpaced[2]);
                            $d3 = str_ireplace(['O', 'o'], '0', $hsSpaced[3]);
                            $explicitHs = "{$d1}.{$d2}.{$d3}";
                            $content = trim(str_replace($hsSpaced[0], '', $content));
                        }
                        // Cek baris lanjutan tepat di bawah baris item (mis. HS CODE: 8412.21.00 atau SPEC/MODEL tanpa nomor urut)
                        if ($explicitHs === null && ($lineIdx + 1) < $lineCount) {
                            $nextLine = trim((string) $lines[$lineIdx + 1]);
                            if (
                                $nextLine !== ''
                                && !preg_match('/^\d{1,3}[\.\)]?\s+/', $nextLine)
                                && preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]*([0-9Oo]{2})[\.\s]*([0-9Oo]{2})\b/i', $nextLine, $nextHs)
                            ) {
                                $d1 = str_ireplace(['O', 'o'], '0', $nextHs[1]);
                                $d2 = str_ireplace(['O', 'o'], '0', $nextHs[2]);
                                $d3 = str_ireplace(['O', 'o'], '0', $nextHs[3]);
                                $explicitHs = "{$d1}.{$d2}.{$d3}";
                            }
                        }
                        $content = trim((string) preg_replace('/\(\s*\)/', '', $content));

                        $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, $unitPrice, $totalPrice);

                        $invoiceItems[$no] = [
                            'no' => $no,
                            'desc' => $parsedUnitQty['desc'],
                            'pkg' => $parsedUnitQty['pkg'],
                            'qty' => $parsedUnitQty['qty'],
                            'unit' => $parsedUnitQty['unit'],
                            'unit_price' => $unitPrice,
                            'fob_total' => $totalPrice,
                            'explicit_hs' => $explicitHs,
                        ];
                    }
                } elseif (
                    $hasCurrencyMarker
                    && preg_match('/^(\d{1,3})[\.\)]?\s+([\p{L}\p{N}].*?)\s+(?:(?:FOB|CIF|CNF|CFR)\s+)?' . $currToken . '\s*([0-9][0-9\.,]*)$/iu', $trimmed, $singleOuter)
                ) {
                    $no = (int) $singleOuter[1];
                    if ($no >= 1 && $no <= 300) {
                        $content = trim($singleOuter[2]);
                        $totalPrice = $this->parseLocalizedNumber($singleOuter[3]);
                        $explicitHs = null;
                        $inlineNw = null;
                        $inlineGw = null;

                        if (preg_match('/\bN\.?W\.?\s*[:\.]?\s*([0-9][0-9\.,]*)\s*(?:KGS?|MT)?/i', $content, $nwM)) {
                            $inlineNw = $this->parseLocalizedNumber($nwM[1]);
                            $content = trim(str_replace($nwM[0], ' ', $content));
                        }
                        if (preg_match('/\bG\.?W\.?\s*[:\.]?\s*([0-9][0-9\.,]*)\s*(?:KGS?|MT)?/i', $content, $gwM)) {
                            $inlineGw = $this->parseLocalizedNumber($gwM[1]);
                            $content = trim(str_replace($gwM[0], ' ', $content));
                        }
                        if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)?([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                            $explicitHs = $hsM[1];
                            $content = trim(str_replace($hsM[0], ' ', $content));
                        }
                        $content = trim((string) preg_replace('/\b[0-9][0-9\.,]*\s*(?:KGS?|KG|CBM)\b/i', ' ', $content));
                        $content = trim((string) preg_replace('/\s+/', ' ', $content));

                        $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, 0.0, $totalPrice);
                        $qty = max(1.0, (float) ($parsedUnitQty['qty'] ?? 1.0));
                        $invoiceItems[$no] = [
                            'no' => $no,
                            'desc' => $parsedUnitQty['desc'],
                            'pkg' => $parsedUnitQty['pkg'],
                            'qty' => $qty,
                            'unit' => $parsedUnitQty['unit'],
                            'unit_price' => $qty > 0 ? round($totalPrice / $qty, 4) : $totalPrice,
                            'fob_total' => $totalPrice,
                            'explicit_hs' => $explicitHs,
                        ];
                        if (($inlineNw !== null || $inlineGw !== null) && !isset($packingItems[$no])) {
                            $nwVal = (float) ($inlineNw ?? $inlineGw ?? 0.0);
                            $gwVal = max($nwVal, (float) ($inlineGw ?? $nwVal));
                            $packingItems[$no] = [
                                'desc' => $parsedUnitQty['desc'],
                                'nw' => $nwVal,
                                'gw' => $gwVal,
                            ];
                        }
                    }
                } elseif (
                    $hasInvoicePriceHeader
                    && preg_match('/^(\d{1,3})[\.\)]?\s+([\p{L}\p{N}].*?)\s+([0-9][0-9\.,]*)\s+(PCS|PC|SET|SETS|UNIT|UNITS|KG|KGS|MT|TON|CTN|CTNS|BOX|PKG|PKGS|BAG|BAGS|DRUM|ROLL|MTR|LTR|PAIR|DOZ|EA|PCE|C62|KGM|NMB)\s+(?:(?:' . $currToken . ')\s*)?([0-9][0-9\.,]*)$/iu', $trimmed, $qtyAmtM)
                ) {
                    $no = (int) $qtyAmtM[1];
                    if ($no >= 1 && $no <= 300) {
                        $desc = trim($qtyAmtM[2]);
                        $qty = max(1.0, $this->parseLocalizedNumber($qtyAmtM[3]));
                        $unit = strtoupper(trim($qtyAmtM[4]));
                        $totalPrice = $this->parseLocalizedNumber($qtyAmtM[5]);
                        $explicitHs = null;

                        if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)?([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $desc, $hsM)) {
                            $explicitHs = $hsM[1];
                            $desc = trim(str_replace($hsM[0], ' ', $desc));
                        }
                        $desc = trim((string) preg_replace('/\s+/', ' ', $desc));

                        $invoiceItems[$no] = [
                            'no' => $no,
                            'desc' => $desc,
                            'pkg' => 0,
                            'qty' => $qty,
                            'unit' => $unit,
                            'unit_price' => $qty > 0 ? round($totalPrice / $qty, 4) : $totalPrice,
                            'fob_total' => $totalPrice,
                            'explicit_hs' => $explicitHs,
                        ];
                    }
                }
            }
        }

        // 1b. Fallback baris Invoice TANPA nomor urut (contoh: "HYDRAULIC BREAKER DYB800 4 SET USD 500.00 USD 2000.00")
        if (empty($invoiceItems)) {
            $invoiceItems = $this->extractUnnumberedInvoiceItems($lines, $currToken, $hasInvoicePriceHeader);
        }

        // 2. Ekstraksi Item dari Tabel Packing List (Mendapatkan Netto & Bruto per baris jika tersedia)
        $inPackingTotalFooter = false;
        foreach ($packingLines as $line) {
            $trimmed = trim((string) preg_replace('/\s*\|\s*/', ' ', trim($line)));
            if (empty($trimmed)) continue;

            if (preg_match('/^(?:TOTAL\s+(?:PACKAGES|CARTONS|WEIGHT|GROSS|NET|\d)|GRAND\s+TOTAL)\b/i', $trimmed)) {
                $inPackingTotalFooter = true;
                continue;
            }
            if ($inPackingTotalFooter) {
                continue;
            }

            if (preg_match('/^(\d{1,3})[\.\)]?\s+([A-Za-z].*?)\s+(\d+)\s+([0-9\.,]+)\s+([A-Z]{1,6})\s+[0-9\.,]+\s+([0-9\.,]+)\s+([0-9\.,]+)$/i', $trimmed, $m)) {
                // Pola 7-kolom Packing List: "<no> <desc> <pkg> <qty> <unit> <cbm> <netto> <bruto>"
                $no = (int) $m[1];
                if ($no >= 1 && $no <= 300) {
                    $plDesc = trim($m[2]);
                    $plHs = null;
                    if (preg_match('/\b([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/', $plDesc, $hsM)) {
                        $plHs = $hsM[1];
                        $plDesc = trim(str_replace($hsM[0], '', $plDesc));
                    }
                    $nw = $this->parseLocalizedNumber($m[6]);
                    $gw = $this->parseLocalizedNumber($m[7]);
                    $packingItems[$no] = [
                        'desc' => $plDesc,
                        'pkg' => (int) $m[3],
                        'qty' => $this->parseLocalizedNumber($m[4]),
                        'unit' => strtoupper(trim($m[5])),
                        'nw' => $nw,
                        'gw' => max($nw, $gw),
                        'explicit_hs' => $plHs,
                    ];
                }
            } elseif (preg_match('/^(\d{1,3})[\.\)]?\s+([A-Za-z].*?)\s+([\d,\.]+)\s+([\d,\.]+)$/', $trimmed, $m)) {
                $no = (int) $m[1];
                if ($no >= 1 && $no <= 300) {
                    $nw = $this->parseLocalizedNumber($m[3]);
                    $gw = $this->parseLocalizedNumber($m[4]);
                    if ($gw > 0 || $nw > 0) {
                        $plParsed = $this->extractInvoiceQuantityAndUnit(trim($m[2]));
                        $plDescClean = CustomsItemSanitizer::sanitizeUraianAndUnit($plParsed['desc'], $plParsed['unit']);
                        $packingItems[$no] = [
                            'desc' => $plDescClean['uraian'],
                            'pkg' => $plParsed['pkg'],
                            'qty' => $plParsed['qty'] > 0 && $plParsed['unit'] !== null ? $plParsed['qty'] : null,
                            'unit' => $plDescClean['detected_unit'] ?? $plParsed['unit'],
                            'nw' => $nw,
                            'gw' => max($nw, $gw),
                        ];
                    }
                }
            }
        }

        // 2b. Fallback baris Packing List 7-kolom tanpa nomor urut
        if (empty($packingItems)) {
            $plNo = 1;
            foreach ($packingLines as $line) {
                $trimmed = trim($line);
                if ($trimmed === '' || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL)\b/i', $trimmed)) {
                    continue;
                }
                if (preg_match('/^([\p{L}][^\r\n]{2,120}?)\s+(\d+)\s+([0-9\.,]+)\s+([A-Z]{1,6})\s+[0-9\.,]+\s+([0-9\.,]+)\s+([0-9\.,]+)$/iu', $trimmed, $m)) {
                    $plDesc = trim($m[1]);
                    if (preg_match('/^(?:DESCRIPTION|ITEM|COMMODITY|MARKS|PORT|VESSEL|CONTAINER|DATE|INVOICE)\b/i', $plDesc)) {
                        continue;
                    }
                    $nw = $this->parseLocalizedNumber($m[5]);
                    $gw = $this->parseLocalizedNumber($m[6]);
                    $packingItems[$plNo++] = [
                        'desc' => $plDesc,
                        'pkg' => (int) $m[2],
                        'qty' => $this->parseLocalizedNumber($m[3]),
                        'unit' => strtoupper(trim($m[4])),
                        'nw' => $nw,
                        'gw' => max($nw, $gw),
                    ];
                    if ($plNo > 300) {
                        break;
                    }
                }
            }
        }

        // 3. Jika berhasil mengekstrak baris terstruktur (Invoice utama, atau fallback baris lengkap Packing List)
        if (!empty($invoiceItems)) {
            $detectedItems = [];
            ksort($invoiceItems);

            $totalInvFob = array_sum(array_map(fn ($r) => max(0.0, (float) $r['fob_total']), $invoiceItems));
            $headerNetto = max(0.0, (float) ($packages['total_netto'] ?? 0));
            $headerBruto = max(0.0, (float) ($packages['total_bruto'] ?? 0));
            $itemCount = max(1, count($invoiceItems));

            foreach ($invoiceItems as $no => $inv) {
                $desc = $inv['desc'];
                $qty = $inv['qty'];
                $fob = $inv['fob_total'];
                $share = $totalInvFob > 0 ? ($fob / $totalInvFob) : (1.0 / $itemCount);

                $plRow = $packingItems[$no] ?? $this->findMatchingPackingItem($desc, $packingItems);

                $nw = isset($plRow['nw'])
                    ? (float) $plRow['nw']
                    : ($headerNetto > 0 ? round($headerNetto * $share, 2) : 0.0);
                $gw = isset($plRow['gw'])
                    ? (float) $plRow['gw']
                    : ($headerBruto > 0 ? round($headerBruto * $share, 2) : ($nw > 0 ? $nw : 0.0));

                // Klasifikasi otomatis ke BTKI 2022 (prioritaskan HS eksplisit jika ada di dokumen atau di Packing List)
                $explicitHs = $inv['explicit_hs'] ?? ($plRow['explicit_hs'] ?? null);
                $classified = $explicitHs
                    ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                    : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);

                $rawCiplUnit = trim((string) ($inv['unit'] ?? ($plRow['unit'] ?? '')));
                $sanitizedDesc = CustomsItemSanitizer::sanitizeUraianAndUnit((string) $desc, $rawCiplUnit !== '' ? $rawCiplUnit : null);
                $cleanDesc = $sanitizedDesc['uraian'] !== '' ? $sanitizedDesc['uraian'] : (string) $desc;
                $effectiveRawUnit = $rawCiplUnit !== '' ? $rawCiplUnit : (string) ($sanitizedDesc['detected_unit'] ?? '');
                $satuanBarang = $this->normalizeSatuanCode(
                    $effectiveRawUnit !== '' ? $effectiveRawUnit : null,
                    (string) ($classified['satuan'] ?? 'PCE')
                );

                $detectedItems[] = [
                    'nomor_urut' => $no,
                    'uraian_barang' => strtoupper($cleanDesc),
                    'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                    'hs_confidence_score' => $classified['confidence_score'] ?? 0.98,
                    'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                    'negara_asal' => mb_substr($defaultOriginCountry, 0, 10),
                    'jumlah_kemasan' => $plRow['pkg'] ?? $inv['pkg'] ?? max(1, (int) round($qty)),
                    'jumlah_satuan' => (float) $qty,
                    'jenis_kemasan' => $defaultPkgCode,
                    'satuan_barang' => $satuanBarang,
                    'satuan_cipl' => $effectiveRawUnit !== '' ? mb_strtoupper($effectiveRawUnit, 'UTF-8') : null,
                    'berat_netto' => $nw,
                    'berat_bruto' => $gw,
                    'nilai_fob' => $fob,
                    'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                    'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                    'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                    'has_lartas' => $classified['has_lartas'] ?? false,
                    'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                    'required_documents' => $classified['required_documents'] ?? [],
                    'has_explicit_hs' => $explicitHs !== null,
                ];
            }

            return $detectedItems;
        }

        $packingItemsWithDesc = array_filter($packingItems, fn ($p) => !empty($p['desc']));
        if (!empty($packingItemsWithDesc)) {
            $detectedItems = [];
            ksort($packingItemsWithDesc);
            $totalNw = array_sum(array_map(fn ($r) => max(0.0, (float) ($r['nw'] ?? 0)), $packingItemsWithDesc));
            $headerFob = max(0.0, (float) ($commercial['value'] ?? 0));
            $itemCount = max(1, count($packingItemsWithDesc));

            foreach ($packingItemsWithDesc as $no => $pl) {
                $desc = $pl['desc'];
                $nw = (float) ($pl['nw'] ?? 0);
                $gw = (float) ($pl['gw'] ?? 0);
                $share = $totalNw > 0 ? ($nw / $totalNw) : (1.0 / $itemCount);
                $explicitHs = $pl['explicit_hs'] ?? null;
                $classified = $explicitHs
                    ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                    : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);

                $rawPlUnit = trim((string) ($pl['unit'] ?? ''));
                $sanitizedPl = CustomsItemSanitizer::sanitizeUraianAndUnit((string) $desc, $rawPlUnit !== '' ? $rawPlUnit : null);
                $cleanPlDesc = $sanitizedPl['uraian'] !== '' ? $sanitizedPl['uraian'] : (string) $desc;
                $effectivePlUnit = $rawPlUnit !== '' ? $rawPlUnit : (string) ($sanitizedPl['detected_unit'] ?? '');
                $detectedItems[] = [
                    'nomor_urut' => $no,
                    'uraian_barang' => strtoupper($cleanPlDesc),
                    'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                    'hs_confidence_score' => $classified['confidence_score'] ?? 0.94,
                    'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                    'negara_asal' => mb_substr($defaultOriginCountry, 0, 10),
                    'jumlah_kemasan' => (int) ($pl['pkg'] ?? 1),
                    'jumlah_satuan' => (float) ($pl['qty'] ?? $pl['pkg'] ?? 1),
                    'jenis_kemasan' => $defaultPkgCode,
                    'satuan_barang' => $this->normalizeSatuanCode($effectivePlUnit !== '' ? $effectivePlUnit : null, (string) ($classified['satuan'] ?? 'PCE')),
                    'satuan_cipl' => $effectivePlUnit !== '' ? mb_strtoupper($effectivePlUnit, 'UTF-8') : null,
                    'berat_netto' => $nw,
                    'berat_bruto' => $gw,
                    'nilai_fob' => $headerFob > 0 ? round($headerFob * $share, 2) : 0.0,
                    'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                    'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                    'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                    'has_lartas' => $classified['has_lartas'] ?? false,
                    'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                    'required_documents' => $classified['required_documents'] ?? [],
                ];
            }

            return $detectedItems;
        }

        // 4. Parser tabel generik terstruktur (CSV/Excel/Tab-delimited/Pipe) tanpa AI
        $genericRows = $this->parseGenericStructuredRows($lines, $jenisLayanan, $packages, $commercial);
        if (!empty($genericRows)) {
            return $genericRows;
        }

        // 5. Tidak ada baris item terstruktur yang ditemukan - jangan fabrikasi item dummy
        return [];
    }

    /**
     * Ekstrak baris item Commercial Invoice yang tidak memiliki nomor urut di awal baris.
     *
     * @param  array<int, string>  $lines
     * @return array<int, array<string, mixed>>
     */
    protected function extractUnnumberedInvoiceItems(array $lines, string $currToken, bool $hasInvoicePriceHeader): array
    {
        $items = [];
        $seq = 1;
        $inNonInvoiceSection = false;
        $rowRegex = '/^([\p{L}][^\r\n]{2,140}?)\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?\s+(?:' . $currToken . '\s*)?([0-9][0-9\.,]*)(?:\s*' . $currToken . ')?$/iu';

        foreach ($lines as $line) {
            $trimmed = trim((string) $line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^(?:---\s*FILE:.*\((?:PL|COO|BL)\)|(?:PACKING\s+LIST|WEIGHT\s+LIST|CERTIFICATE\s+OF\s+ORIGIN|BILL\s+OF\s+LADING|OVERLEAF\s+NOTES)\s*$)/iu', $trimmed)) {
                if (!empty($items)) {
                    $inNonInvoiceSection = true;
                    continue;
                }
            } elseif (preg_match('/^(?:---\s*FILE:.*\(INV\)|(?:COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|TAX\s+INVOICE)\s*$)/iu', $trimmed)) {
                $inNonInvoiceSection = false;
            }
            if ($inNonInvoiceSection) {
                continue;
            }
            if (preg_match('/\b(OCEAN\s*FREIGHT|AIR\s*FREIGHT|FREIGHT|INSURANCE|TOTAL|SUBTOTAL|AMOUNT\s+DUE|GRAND\s+TOTAL|INVOICE\s*NO|BL\s*NO|B\/L|BILL\s+OF\s+LADING|VESSEL|VOYAGE|PORT\s+OF|SHIPPER|CONSIGNEE|IMPORTER|EXPORTER|BANK|SWIFT|ACCOUNT|TAX\s*ID|NPWP)\b|总计|合計|합계/iu', $trimmed)) {
                continue;
            }

            $hasCurrencyMarker = strpos($trimmed, '¥') !== false
                || strpos($trimmed, '￥') !== false
                || strpos($trimmed, '$') !== false
                || strpos($trimmed, '€') !== false
                || strpos($trimmed, '£') !== false
                || strpos($trimmed, '₩') !== false
                || (bool) preg_match('/\b(CNY|RMB|USD|EUR|SGD|JPY|AUD|GBP|MYR|KRW|IDR|RM)\b|[元円원]/iu', $trimmed);
            $isPackingThreeNumericTail = (bool) preg_match('/\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}\s+\d+[,\.]\d{1,3}$/', $trimmed) && !$hasCurrencyMarker;

            if (!$hasCurrencyMarker && !($hasInvoicePriceHeader && !$isPackingThreeNumericTail)) {
                continue;
            }

            if (!preg_match($rowRegex, $trimmed, $m)) {
                $singleRowRegex = '/^([\p{L}\p{N}][^\r\n]{2,160}?)\s+(?:(?:FOB|CIF|CNF|CFR)\s+)?' . $currToken . '\s*([0-9][0-9\.,]*)$/iu';
                if (!$hasCurrencyMarker || !preg_match($singleRowRegex, $trimmed, $sm)) {
                    continue;
                }
                $m = [$sm[0], $sm[1], '0', $sm[2]];
            }

            $content = trim($m[1]);
            if (preg_match('/^\d{1,3}[\.\)]?\s/', $content) || (preg_match('/:/', $content) && !preg_match('/\bHS\s*CODE\b/i', $content))) {
                // Hindari salah tangkap baris metadata key:value (seperti "DATE: 2026-01-01 100 200")
                if (!preg_match('/\b(PCS|PC|SET|SETS|UNT|UNIT|KG|KGS|MT|ROLL|ROLLS|CTN|CTNS|PK|PKG|BOX|BAG|DRUM|LTR|MTR)\b/i', $content)) {
                    continue;
                }
            }

            $numA = $this->parseLocalizedNumber($m[2]);
            $numB = $this->parseLocalizedNumber($m[3]);
            $trailingCurrencyReversed = (bool) preg_match('/[Â¥¥￥\$\€\£₩元円원]\s*$/u', $trimmed);
            $unitPrice = $trailingCurrencyReversed ? min($numA, $numB) : $numA;
            $totalPrice = $trailingCurrencyReversed ? max($numA, $numB) : $numB;
            if ($totalPrice <= 0) {
                continue;
            }

            $explicitHs = null;
            if (preg_match('/(?:\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*)([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM)) {
                $explicitHs = $hsM[1];
                $content = trim(str_replace($hsM[0], ' ', $content));
            } elseif (preg_match('/\b([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})\b/i', $content, $hsM2)) {
                $explicitHs = $hsM2[1];
                $content = trim(str_replace($hsM2[0], ' ', $content));
            } elseif (preg_match('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*([0-9Oo]{4})[\.\s]+([0-9Oo]{2})[\.\s]+([0-9Oo]{2})\b/i', $content, $hsSpaced)) {
                $d1 = str_ireplace(['O', 'o'], '0', $hsSpaced[1]);
                $d2 = str_ireplace(['O', 'o'], '0', $hsSpaced[2]);
                $d3 = str_ireplace(['O', 'o'], '0', $hsSpaced[3]);
                $explicitHs = "{$d1}.{$d2}.{$d3}";
                $content = trim(str_replace($hsSpaced[0], ' ', $content));
            }
            $content = trim((string) preg_replace('/\b[0-9][0-9\.,]*\s*(?:KGS?|KG|CBM)\b|\b(?:NW|GW|N\.W\.|G\.W\.)\s*[:\.]?\s*[0-9][0-9\.,]*\b/i', ' ', $content));
            $content = trim((string) preg_replace('/\s+/', ' ', $content));

            $parsedUnitQty = $this->extractInvoiceQuantityAndUnit($content, $unitPrice, $totalPrice);
            // Untuk baris tanpa nomor urut, pastikan memiliki satuan / kuantitas yang masuk akal atau hitungan harga konsisten
            if ($parsedUnitQty['unit'] === null && $unitPrice > 0 && abs(($parsedUnitQty['qty'] * $unitPrice) - $totalPrice) > max(1.0, $totalPrice * 0.1)) {
                continue;
            }

            $items[$seq] = [
                'no' => $seq,
                'desc' => $parsedUnitQty['desc'],
                'pkg' => $parsedUnitQty['pkg'],
                'qty' => $parsedUnitQty['qty'],
                'unit' => $parsedUnitQty['unit'],
                'unit_price' => $unitPrice,
                'fob_total' => $totalPrice,
                'explicit_hs' => $explicitHs,
            ];
            $seq++;
            if ($seq > 200) {
                break;
            }
        }

        return $items;
    }

    /**
     * Parsing dan pencocokan Packing List dari UploadedFile, path berkas, atau teks mentah.
     *
     * @param \Illuminate\Http\UploadedFile|string $fileOrContent
     * @param string $direction
     * @param string|null $model
     * @param bool|string $useAi  true (strict AI), false (100% offline), 'auto' (AI jika tersedia, fallback offline)
     * @return array<string, mixed>
     */
    public function parsePackingListContent(UploadedFile|string $fileOrContent, string $direction = 'IMPORT_BC20', ?string $model = null, bool|string $useAi = true): array
    {
        $this->ensurePdfParserAutoloaded();
        $text = '';
        if ($fileOrContent instanceof UploadedFile) {
            $text = $this->extractTextFromFile($fileOrContent);
        } elseif (is_string($fileOrContent)) {
            if (file_exists($fileOrContent)) {
                $text = $this->extractTextFromFile($fileOrContent);
            } else {
                $text = $fileOrContent;
            }
        }

        return $this->parsePackingListText($text, $direction, $model, $useAi);
    }

    /**
     * Parsing teks mentah Packing List dan mencocokkan pos tarif HS Code BTKI 2022.
     *
     * @param string $rawText
     * @param string $direction
     * @param string|null $model
     * @param bool|string $useAi  true (fail-closed AI), false (100% offline), 'auto' (AI jika tersedia, fallback offline)
     * @return array<string, mixed>
     */
    public function parsePackingListText(string $rawText, string $direction = 'IMPORT_BC20', ?string $model = null, bool|string $useAi = true): array
    {
        if (empty(trim($rawText))) {
            return [
                'success' => false,
                'message' => 'Konten teks packing list kosong.',
            ];
        }

        $modeStr = is_bool($useAi) ? ($useAi ? 'true' : 'false') : strtolower(trim((string) $useAi));
        if ($modeStr === 'false' || $modeStr === '0' || $modeStr === 'off') {
            return $this->parsePackingListOffline($rawText, $direction);
        }

        if ($modeStr === 'auto') {
            if (!$this->isAiServiceAvailable()) {
                return $this->parsePackingListOffline($rawText, $direction);
            }
            try {
                /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
                $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
                $result = $aiService->matchPackingList($rawText, $model, $direction);
                if (!empty($result['success'])) {
                    $result['extraction_mode'] = 'AI_HYBRID';
                    return $result;
                }
                $aiWarning = $result['error'] ?? $result['message'] ?? 'AI gagal memproses, dialihkan ke Rule Engine Tanpa-AI.';
                $offline = $this->parsePackingListOffline($rawText, $direction);
                if (empty($offline['items'])) {
                    $offline['success'] = false;
                    $offline['message'] = $aiWarning;
                }
                $offline['ai_warning'] = $aiWarning;
                return $offline;
            } catch (\Throwable $e) {
                $aiWarning = 'AI error (' . $e->getMessage() . '), dialihkan ke Rule Engine Tanpa-AI.';
                $offline = $this->parsePackingListOffline($rawText, $direction);
                if (empty($offline['items'])) {
                    $offline['success'] = false;
                    $offline['message'] = $aiWarning;
                }
                $offline['ai_warning'] = $aiWarning;
                return $offline;
            }
        }

        /** @var \App\Services\Ai\OpenAiCustomsService $aiService */
        $aiService = app(\App\Services\Ai\OpenAiCustomsService::class);
        $result = $aiService->matchPackingList($rawText, $model, $direction);

        if (empty($result['success'])) {
            return [
                'success' => false,
                'message' => $result['error'] ?? $result['message'] ?? 'Gateway AI gagal memproses packing list.',
                'error' => $result['error'] ?? null,
            ];
        }

        return $result;
    }

    /**
     * Ekstraksi & pencocokan HS Code BTKI 2022 Packing List 100% offline tanpa AI.
     *
     * @return array<string, mixed>
     */
    protected function parsePackingListOffline(string $rawText, string $direction = 'IMPORT_BC20'): array
    {
        $isExport = str_contains(strtoupper($direction), 'EXPORT') || str_contains(strtoupper($direction), 'EKSPORT') || str_contains(strtoupper($direction), '30');
        $jenisLayanan = $isExport ? 'EKSPORT_BC30' : 'IMPORT_BC20';

        $packages = $this->detectPackagingAndWeights($rawText);
        $commercial = $this->detectCommercialValues($rawText, $isExport);
        $exporter = $this->detectExporter($rawText, $isExport);
        $localClient = $this->detectLocalClientCandidate($rawText, $isExport);
        $commercial['exporter_country'] = $exporter['country'] ?? ($isExport ? 'ID' : null);

        $invHeader = $this->detectInvoiceHeader($rawText);
        $ports = $this->detectPorts($rawText, $isExport);
        $items = $this->detectCargoItems($rawText, $jenisLayanan, $packages, $commercial, null, false);

        $hasAnyLartas = false;
        $allDocs = [];
        foreach ($items as $it) {
            if (!empty($it['has_lartas'])) {
                $hasAnyLartas = true;
            }
            foreach (($it['required_documents'] ?? []) as $d) {
                $code = is_array($d) ? ($d['kode'] ?? $d['code'] ?? md5(json_encode($d))) : (string) $d;
                $allDocs[$code] = $d;
            }
        }

        $totalKemasan = collect($items)->sum(fn ($i) => (int) ($i['jumlah_kemasan'] ?? 0)) ?: (int) ($packages['total_kemasan'] ?? 0);
        $totalBruto = round((float) (collect($items)->sum(fn ($i) => (float) ($i['berat_bruto'] ?? 0)) ?: ($packages['total_bruto'] ?? 0)), 2);
        $totalNetto = round((float) (collect($items)->sum(fn ($i) => (float) ($i['berat_netto'] ?? 0)) ?: ($packages['total_netto'] ?? 0)), 2);
        $totalFob = round((float) (collect($items)->sum(fn ($i) => (float) ($i['nilai_fob'] ?? 0)) ?: ($commercial['fob'] ?? $commercial['value'] ?? 0)), 2);

        return [
            'success' => true,
            'extraction_mode' => 'RULE_ENGINE_NO_AI',
            'detected_type' => $isExport ? 'EXPORT' : 'IMPORT',
            'direction' => $jenisLayanan,
            'shipper_name' => $isExport ? ($localClient['name'] ?? null) : ($exporter['name'] ?? null),
            'consignee_name' => $isExport ? ($exporter['name'] ?? null) : ($localClient['name'] ?? null),
            'invoice_number' => $invHeader['number'] ?? null,
            'port_of_loading' => $ports['pol'] ?? $ports['pol_code'] ?? null,
            'port_of_discharge' => $ports['pod'] ?? $ports['pod_code'] ?? null,
            'analysis_summary' => 'Ekstraksi & klasifikasi BTKI 2022 dijalankan secara lokal menggunakan Rule Engine Offline (Tanpa AI).',
            'items_count' => count($items),
            'items' => $items,
            'totals' => [
                'total_kemasan' => $totalKemasan,
                'total_bruto' => $totalBruto,
                'total_netto' => $totalNetto,
                'total_fob' => $totalFob,
                'currency' => $commercial['currency'] ?? 'USD',
            ],
            'has_lartas' => $hasAnyLartas,
            'required_customs_documents' => array_values($allDocs),
        ];
    }

    /**
     * Gabungkan baris item tabel Invoice/Packing List yang terbungkus 2 hingga 4 baris saat parsing PDF/OCR.
     *
     * @param  array<int, string>  $rawLines
     * @return array<int, string>
     */
    protected function mergeWrappedItemLines(array $rawLines): array
    {
        $merged = [];
        $count = count($rawLines);
        $i = 0;

        while ($i < $count) {
            $cur = trim((string) $rawLines[$i]);
            if ($cur === '') {
                $merged[] = $rawLines[$i];
                $i++;
                continue;
            }

            if (
                preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $cur)
                && !preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $cur)
            ) {
                $combined = $cur;
                $consumed = 1;
                while (($i + $consumed) < $count && $consumed <= 3) {
                    $next = trim((string) $rawLines[$i + $consumed]);
                    if (
                        $next === ''
                        || preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $next)
                        || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL|COMMERCIAL\s+INVOICE|PACKING\s+LIST|BILL\s+OF\s+LADING|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER)\b/iu', $next)
                    ) {
                        break;
                    }
                    $combined .= ' ' . $next;
                    $consumed++;
                    if (preg_match('/[0-9][0-9\.,]*\s*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|KGS?|PCS|MT|CTN|PK)$/iu', $next)
                        || preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $combined)) {
                        break;
                    }
                }
                if ($consumed > 1 && preg_match('/[0-9][0-9\.,]*\s*(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|KGS?|PCS|MT|CTN|PK)/iu', $combined)) {
                    $merged[] = $combined;
                    $i += $consumed;
                    continue;
                }
            }

            // Juga dukung baris item tanpa nomor urut yang terpecah menjadi 2-4 baris sebelum baris HS CODE / harga
            if (
                preg_match('/^[\p{L}][\p{L}0-9\s\-\/\(\),\.]{3,90}$/u', $cur)
                && !str_contains($cur, ':')
                && !preg_match('/^(?:BILL\s+OF\s+LADING|COMMERCIAL\s+INVOICE|PACKING\s+LIST|TOTAL|SUBTOTAL|GRAND\s+TOTAL|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER|NOTIFY|PORT|VESSEL|VOYAGE|CONTAINER|DATE|UNIT\s+PRICE|DESCRIPTION|COMMODITY)\b/iu', $cur)
                && !preg_match('/(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR|[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$)/iu', $cur)
            ) {
                $combined = $cur;
                $consumed = 1;
                $foundPriceTail = false;
                while (($i + $consumed) < $count && $consumed <= 3) {
                    $next = trim((string) $rawLines[$i + $consumed]);
                    if (
                        $next === ''
                        || preg_match('/^\d{1,3}[\.\)]?\s+[\p{L}]/u', $next)
                        || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND\s+TOTAL|COMMERCIAL\s+INVOICE|PACKING\s+LIST|BILL\s+OF\s+LADING|CONSIGNEE|SHIPPER|EXPORTER|IMPORTER|DATE|PORT\s+OF)\b/iu', $next)
                        || (str_contains($next, ':') && !preg_match('/\bHS\s*CODE\b/i', $next))
                    ) {
                        break;
                    }
                    $combined .= ' ' . $next;
                    $consumed++;
                    if (preg_match('/(?:¥|￥|\$|€|£|USD|CNY|RMB|EUR|SGD|JPY|IDR).*[0-9]/iu', $next)
                        || preg_match('/\s+[0-9][0-9\.,]*\s+[0-9][0-9\.,]*$/', $next)) {
                        $foundPriceTail = true;
                        break;
                    }
                }
                if ($foundPriceTail && $consumed > 1) {
                    $merged[] = $combined;
                    $i += $consumed;
                    continue;
                }
            }

            $merged[] = $rawLines[$i];
            $i++;
        }

        return $merged;
    }

    /**
     * Pencocokan fuzzy baris Packing List berdasarkan token uraian barang saat nomor baris berbeda dari Invoice.
     *
     * @param  array<int, array<string, mixed>>  $packingItems
     * @return array<string, mixed>|null
     */
    protected function findMatchingPackingItem(string $invoiceDesc, array $packingItems): ?array
    {
        $tokens = array_values(array_filter(preg_split('/[^A-Z0-9]+/', strtoupper($invoiceDesc)) ?: [], fn ($t) => strlen($t) >= 2));
        if (empty($tokens)) {
            return null;
        }

        $best = null;
        $bestScore = 0;
        foreach ($packingItems as $pl) {
            $plDesc = strtoupper(trim((string) ($pl['desc'] ?? '')));
            if ($plDesc === '') {
                continue;
            }
            $matches = 0;
            foreach ($tokens as $tok) {
                if (str_contains($plDesc, $tok)) {
                    $matches++;
                }
            }
            $score = (int) round(($matches / count($tokens)) * 100);
            if ($score >= 60 && $score > $bestScore) {
                $bestScore = $score;
                $best = $pl;
            }
        }

        return $best;
    }

    /**
     * Terapkan Kamus HS Code per Klien (client_hs_codes) untuk komoditas rutin yang belum memiliki HS eksplisit dari dokumen.
     *
     * @param  array<int, array<string, mixed>>  $items
     * @return array<int, array<string, mixed>>
     */
    protected function applyClientHsDictionary(array $items, string $clientId, bool $isExport): array
    {
        try {
            $clientHsList = ClientHsCode::with('hsCode')
                ->where('client_id', $clientId)
                ->get();
        } catch (\Throwable) {
            return $items;
        }

        if ($clientHsList->isEmpty()) {
            return $items;
        }

        foreach ($items as &$item) {
            if (!empty($item['has_explicit_hs'])) {
                continue;
            }
            $desc = mb_strtolower(trim((string) ($item['uraian_barang'] ?? '')), 'UTF-8');
            if ($desc === '') {
                continue;
            }
            foreach ($clientHsList as $ch) {
                $clientDesc = mb_strtolower(trim((string) ($ch->uraian_barang_client ?? '')), 'UTF-8');
                if ($clientDesc !== '' && ($desc === $clientDesc || str_contains($desc, $clientDesc) || str_contains($clientDesc, $desc))) {
                    if ($ch->hsCode?->code) {
                        $item['kode_hs'] = $ch->hsCode->code;
                        $item['hs_confidence_score'] = 1.0;
                        $item['hs_legal_basis'] = 'Kamus HS Code Klien (BTKI 2022)';
                        if (!empty($ch->negara_asal_default) && !$isExport && empty($item['negara_asal'])) {
                            $item['negara_asal'] = strtoupper((string) $ch->negara_asal_default);
                        }
                        $item['tarif_bm_persen'] = (float) ($ch->tarif_bm_persen ?? $ch->hsCode->duty_bm ?? $item['tarif_bm_persen'] ?? 0.0);
                        $item['tarif_ppn_persen'] = (float) ($ch->tarif_ppn_persen ?? $ch->hsCode->duty_ppn ?? $item['tarif_ppn_persen'] ?? 11.0);
                        $item['tarif_pph_persen'] = (float) ($ch->tarif_pph_persen ?? $ch->hsCode->duty_pph ?? $item['tarif_pph_persen'] ?? 2.5);
                        if ($ch->hsCode->has_lartas !== null) {
                            $item['has_lartas'] = (bool) $ch->hsCode->has_lartas;
                            $item['lartas_info'] = $ch->hsCode->lartas_desc ?: ($item['has_lartas'] ? 'Lartas Terdaftar' : 'Non-Lartas');
                        }
                    }
                    break;
                }
            }
        }
        unset($item);

        return $items;
    }

    /**
     * Normalisasi, deduplikasi, perbaikan typo OCR, dan validasi format + checksum ISO 6346 nomor kontainer.
     */
    protected function normalizeAndValidateContainers(string $rawNumbers): array
    {
        $stripped = (string) preg_replace('/\([^)]*\)/', ' ', strtoupper(trim($rawNumbers)));
        $tokens = preg_split('/[\s,;|\/]+/', $stripped) ?: [];
        $unique = [];
        $invalid = [];
        $checksumValid = [];
        $checksumInvalid = [];

        foreach ($tokens as $token) {
            $clean = preg_replace('/[^A-Z0-9]/', '', $token) ?? '';
            if ($clean === '' || strlen($clean) < 10) {
                continue;
            }
            if (strlen($clean) === 11 && !preg_match('/^[A-Z]{4}\d{7}$/', $clean)) {
                $prefix4 = strtr(substr($clean, 0, 4), ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B', '2' => 'Z']);
                $digits7 = strtr(substr($clean, 4, 7), ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
                $repaired = $prefix4 . $digits7;
                if (preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $repaired) && $this->isValidIso6346Checksum($repaired)) {
                    $clean = $repaired;
                }
            }

            if (preg_match('/^[A-Z]{4}\d{7}$/', $clean)) {
                $unique[$clean] = $clean;
                if ($this->isValidIso6346Checksum($clean)) {
                    $checksumValid[$clean] = $clean;
                } else {
                    $checksumInvalid[$clean] = $clean;
                }
            } else {
                $invalid[$clean] = $clean;
            }
        }

        return [
            'valid_numbers' => array_values($unique),
            'invalid_numbers' => array_values($invalid),
            'checksum_valid_numbers' => array_values($checksumValid),
            'checksum_invalid_numbers' => array_values($checksumInvalid),
        ];
    }

    /**
     * Verifikasi check digit ISO 6346 (digit ke-11) untuk nomor peti kemas 11 karakter.
     */
    protected function isValidIso6346Checksum(string $containerNo): bool
    {
        if (!preg_match('/^[A-Z]{4}\d{7}$/', $containerNo)) {
            return false;
        }
        $letterValues = [
            'A' => 10, 'B' => 12, 'C' => 13, 'D' => 14, 'E' => 15, 'F' => 16, 'G' => 17,
            'H' => 18, 'I' => 19, 'J' => 20, 'K' => 21, 'L' => 23, 'M' => 24, 'N' => 25,
            'O' => 26, 'P' => 27, 'Q' => 28, 'R' => 29, 'S' => 30, 'T' => 31, 'U' => 32,
            'V' => 34, 'W' => 35, 'X' => 36, 'Y' => 37, 'Z' => 38,
        ];
        $weightedSum = 0;
        for ($i = 0; $i < 10; $i++) {
            $ch = $containerNo[$i];
            $val = $i < 4 ? ($letterValues[$ch] ?? 0) : (int) $ch;
            $weightedSum += $val * (1 << $i);
        }
        $expected = ($weightedSum % 11) % 10;

        return $expected === (int) $containerNo[10];
    }

    /**
     * Peta kamus multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, IT) satuan barang ke kode CEISA.
     *
     * @return array<string, string>
     */
    protected function getInvoiceUnitMap(): array
    {
        return [
            'MT' => 'TNE', 'M/T' => 'TNE', 'METRIC TON' => 'TNE', 'METRIC TONS' => 'TNE',
            'TON' => 'TNE', 'TONS' => 'TNE', 'TONNE' => 'TNE', 'TONNEN' => 'TNE', 'TNE' => 'TNE',
            '吨' => 'TNE', '噸' => 'TNE', 'トン' => 'TNE', '톤' => 'TNE',
            'KG' => 'KGM', 'KGS' => 'KGM', 'KGM' => 'KGM', 'KILO' => 'KGM', 'KILOS' => 'KGM',
            'KILOGRAM' => 'KGM', 'KILOGRAMS' => 'KGM', '千克' => 'KGM', '公斤' => 'KGM', 'キロ' => 'KGM', '킬로그램' => 'KGM',
            'GR' => 'GRM', 'GRM' => 'GRM', 'GRAM' => 'GRM', 'GRAMS' => 'GRM', '克' => 'GRM', 'グラム' => 'GRM', '그램' => 'GRM',
            'LB' => 'LBR', 'LBS' => 'LBR', 'POUND' => 'LBR', 'POUNDS' => 'LBR', 'LBR' => 'LBR', '磅' => 'LBR',
            'PCS' => 'PCE', 'PC' => 'PCE', 'PCE' => 'PCE', 'PIECE' => 'PCE', 'PIECES' => 'PCE',
            'UNIT' => 'PCE', 'UNITS' => 'PCE', 'UNT' => 'PCE', 'EA' => 'PCE', 'EACH' => 'PCE',
            'NMB' => 'PCE', 'NOS' => 'PCE', 'C62' => 'PCE', 'BUAH' => 'PCE', 'BIJI' => 'PCE',
            'LEMBAR' => 'PCE', 'BATANG' => 'PCE', 'BTG' => 'PCE', 'KEPING' => 'PCE', 'POTONG' => 'PCE',
            'HELAI' => 'PCE', 'EKOR' => 'PCE', '个' => 'PCE', '個' => 'PCE', '件' => 'PCE', '枚' => 'PCE',
            '本' => 'PCE', '台' => 'PCE', '部' => 'PCE', '支' => 'PCE', '条' => 'PCE', '张' => 'PCE',
            '顆' => 'PCE', '粒' => 'PCE', '개' => 'PCE', '개입' => 'PCE', 'STCK' => 'PCE', 'STK' => 'PCE',
            'STÜCK' => 'PCE', 'STUCK' => 'PCE', 'PIÈCE' => 'PCE', 'PIÈCES' => 'PCE', 'PZA' => 'PCE',
            'PZ' => 'PCE', 'PEZZO' => 'PCE', 'PEZZI' => 'PCE', 'UND' => 'PCE', 'UNID' => 'PCE',
            'PACK' => 'PK', 'PACKS' => 'PK', 'PK' => 'PK', 'PKG' => 'PK', 'PKGS' => 'PK',
            'PACKAGE' => 'PK', 'PACKAGES' => 'PK', 'PAK' => 'PK', 'PAKS' => 'PK', 'PAKET' => 'PK',
            'PAQUET' => 'PK', 'PAQUETE' => 'PK', 'PACCO' => 'PK', '包' => 'PK', 'パック' => 'PK', '팩' => 'PK',
            'CTN' => 'CT', 'CTNS' => 'CT', 'CARTON' => 'CT', 'CARTONS' => 'CT', 'CT' => 'CT',
            'KARTON' => 'CT', 'DUS' => 'CT', 'DOS' => 'CT', 'KOLI' => 'CT', '箱' => 'CT',
            'カートン' => 'CT', '박스' => 'CT', '상자' => 'CT', 'CAJA' => 'CT', 'CAJAS' => 'CT', 'CARTONE' => 'CT',
            'BOX' => 'BX', 'BOXES' => 'BX', 'BX' => 'BX', 'KOTAK' => 'BX', 'PETI' => 'BX', '盒' => 'BX', 'ボックス' => 'BX',
            'BAG' => 'BG', 'BAGS' => 'BG', 'BG' => 'BG', 'KARUNG' => 'BG', 'SAK' => 'BG', 'KANTONG' => 'BG',
            '袋' => 'BG', 'バッグ' => 'BG', '포대' => 'BG',
            'SET' => 'SET', 'SETS' => 'SET', 'STEL' => 'SET', 'SETEL' => 'SET', '套' => 'SET',
            '組' => 'SET', 'セット' => 'SET', '세트' => 'SET', 'JUEGO' => 'SET', 'SATZ' => 'SET',
            'LTR' => 'LTR', 'LT' => 'LTR', 'LITER' => 'LTR', 'LITERS' => 'LTR', 'LITRE' => 'LTR', 'LITRES' => 'LTR',
            '升' => 'LTR', 'リットル' => 'LTR', '리터' => 'LTR',
            'ML' => 'MLT', 'MLT' => 'MLT', 'MILLILITER' => 'MLT', '毫升' => 'MLT',
            'MTR' => 'MTR', 'METER' => 'MTR', 'METERS' => 'MTR', 'METRE' => 'MTR', 'METRES' => 'MTR',
            '米' => 'MTR', 'メートル' => 'MTR', '미터' => 'MTR',
            'CM' => 'CMT', 'CMT' => 'CMT',
            'YD' => 'YRD', 'YDS' => 'YRD', 'YARD' => 'YRD', 'YARDS' => 'YRD', 'YRD' => 'YRD', '码' => 'YRD', 'ヤード' => 'YRD',
            'FT' => 'FOT', 'FOT' => 'FOT', 'FEET' => 'FOT', 'FOOT' => 'FOT', '英尺' => 'FOT',
            'CBM' => 'MTQ', 'M3' => 'MTQ', 'MTQ' => 'MTQ', 'CUBIC METER' => 'MTQ', '立方米' => 'MTQ', '立米' => 'MTQ',
            'SQM' => 'MTK', 'M2' => 'MTK', 'MTK' => 'MTK', 'SQUARE METER' => 'MTK', '平方米' => 'MTK', '平米' => 'MTK',
            'ROLL' => 'RO', 'ROLLS' => 'RO', 'RL' => 'RO', 'RO' => 'RO', 'ROL' => 'RO', 'GULUNG' => 'RO', 'GULUNGAN' => 'RO',
            '卷' => 'RO', '巻' => 'RO', '롤' => 'RO',
            'DRUM' => 'DR', 'DRUMS' => 'DR', 'DR' => 'DR', 'TONG' => 'DR', 'KALENG' => 'DR', 'TIN' => 'DR', 'TINS' => 'DR',
            'CAN' => 'DR', 'CANS' => 'DR', '桶' => 'DR', 'ドラム' => 'DR', '드럼' => 'DR',
            'BOTTLE' => 'BO', 'BOTTLES' => 'BO', 'BTL' => 'BO', 'BOTOL' => 'BO', '瓶' => 'BO',
            'PALLET' => 'PX', 'PALLETS' => 'PX', 'PLT' => 'PX', 'PAL' => 'PX', 'PX' => 'PX', 'PALET' => 'PX',
            'DOZ' => 'DZN', 'DZ' => 'DZN', 'DZN' => 'DZN', 'DOZEN' => 'DZN', 'DOZENS' => 'DZN', 'LUSIN' => 'DZN', 'LSN' => 'DZN',
            '打' => 'DZN', 'ダース' => 'DZN', '다스' => 'DZN',
            'PRS' => 'NPR', 'PR' => 'NPR', 'PAIR' => 'NPR', 'PAIRS' => 'NPR', 'NPR' => 'NPR', 'PASANG' => 'NPR', 'PSG' => 'NPR',
            '双' => 'NPR', '雙' => 'NPR', '足' => 'NPR', '켤레' => 'NPR', 'PAAR' => 'NPR', 'PAR' => 'NPR',
            'BALE' => 'BL', 'BALES' => 'BL', 'SACK' => 'BG', 'SACKS' => 'BG',
            'SHEET' => 'ST', 'SHEETS' => 'ST', 'BUNDLE' => 'BE', 'BUNDLES' => 'BE',
            'CASE' => 'CS', 'CASES' => 'CS', 'CRATE' => 'CR', 'CRATES' => 'CR',
            'COIL' => 'CL', 'COILS' => 'CL', 'PAIL' => 'PL', 'PAILS' => 'PL',
            'TUBE' => 'TU', 'TUBES' => 'TU', 'BAR' => 'BR', 'BARS' => 'BR',
        ];
    }

    /**
     * Ekstrak Uraian, Kemasan, Qty, dan Satuan Asli dari segmen tengah baris item Invoice multi-bahasa.
     *
     * @return array{desc: string, pkg: ?int, qty: float, unit: ?string}
     */
    protected function extractInvoiceQuantityAndUnit(string $content, float $unitPrice = 0.0, float $totalPrice = 0.0): array
    {
        $unitKeys = array_keys($this->getInvoiceUnitMap());
        usort($unitKeys, fn (string $a, string $b) => mb_strlen($b) <=> mb_strlen($a));
        $unitAlt = implode('|', array_map(fn (string $k) => preg_quote($k, '/'), $unitKeys));

        $finalize = function (string $desc, ?int $pkg, float $qty, ?string $unit): array {
            $sanitized = CustomsItemSanitizer::sanitizeUraianAndUnit($desc, $unit);
            return [
                'desc' => $sanitized['uraian'],
                'pkg' => $pkg,
                'qty' => $qty,
                'unit' => $sanitized['detected_unit'] ?? $unit,
            ];
        };

        // 0. "<desc> <packages> <pkgUnit> <qty> <unit>" (contoh: "WIDGET ABC 10 CTNS 200 PCS")
        if (preg_match('/^(.*?)\s+(\d+)\s*(?:' . $unitAlt . ')\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')(?=$|\s|[\p{P}])/iu', $content, $m)) {
            return $finalize(
                trim($m[1]),
                (int) $m[2],
                $this->resolveInvoiceQtyWithPriceCheck($m[3], $unitPrice, $totalPrice),
                strtoupper(trim($m[4]))
            );
        }

        // 1. "<desc> <packages> <qty> <unit>" (contoh: "JOSS PAPER 317 7,920 MT" / "PARAFFIN OIL 750 4.500 PCS" / "BARANG 20 100件")
        if (preg_match('/^(.*?)\s+(\d+)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')(?=$|\s|[\p{P}])/iu', $content, $m)) {
            return $finalize(
                trim($m[1]),
                (int) $m[2],
                $this->resolveInvoiceQtyWithPriceCheck($m[3], $unitPrice, $totalPrice),
                strtoupper(trim($m[4]))
            );
        }

        // 2. "<desc> <qty> <unit> <packages>" (jika Qty & Unit berada di depan jumlah kemasan)
        if (preg_match('/^(.*?)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')\s+(\d+)$/iu', $content, $m)) {
            return $finalize(
                trim($m[1]),
                (int) $m[4],
                $this->resolveInvoiceQtyWithPriceCheck($m[2], $unitPrice, $totalPrice),
                strtoupper(trim($m[3]))
            );
        }

        // 3. "<desc> <qty> <unit>" (tanpa kolom packages terpisah)
        if (preg_match('/^(.*?)\s+([0-9][0-9\.,]*)\s*(' . $unitAlt . ')(?=$|\s|[\p{P}])/iu', $content, $m)) {
            return $finalize(
                trim($m[1]),
                null,
                $this->resolveInvoiceQtyWithPriceCheck($m[2], $unitPrice, $totalPrice),
                strtoupper(trim($m[3]))
            );
        }

        // 3b. "<desc> (<unit>) <qty>" / "<desc> /<unit> <qty>" / "<desc> <unambiguous_unit> <qty>" (urutan terbalik)
        $strictReversedUnits = 'PCS|PC|PCE|CTN|CTNS|PKG|PKGS|PK|KGS|KG|KGM|MT|M\/T|TNE|BTL|BTLS|PLT|PLTS|DZN|DOZ|PRS|CBM|MTQ|SQM|MTK|NOS|EA|UNT|MTR|LTR|MLT|GRM|LBR|C62|NMB|YRD|FOT';
        if (preg_match('/^(.*?)\s*(?:[\(\[\/]\s*(' . $unitAlt . ')\s*[\)\]]?|\b(' . $strictReversedUnits . '))\s+([0-9][0-9\.,]*)$/iu', $content, $m)) {
            $unitFound = strtoupper(trim((string) ($m[2] ?: ($m[3] ?? ''))));
            return $finalize(
                trim($m[1]),
                null,
                $this->resolveInvoiceQtyWithPriceCheck($m[4], $unitPrice, $totalPrice),
                $unitFound !== '' ? $unitFound : null
            );
        }

        // 4. Fallback: hanya angka Qty di akhir segmen tengah
        if (preg_match('/^(.*?)(?:[\t\s]+)(\d+(?:[.,]\d+)?)$/', $content, $qm)) {
            return $finalize(
                trim($qm[1]),
                null,
                $this->resolveInvoiceQtyWithPriceCheck($qm[2], $unitPrice, $totalPrice),
                null
            );
        }

        return $finalize(trim($content), null, 1.0, null);
    }

    /**
     * Disambiguasi angka 3-digit berpemisah koma/titik (misal "1,500" = 1500 US vs 1.500 EU, "7,920" = 7.92 MT)
     * menggunakan verifikasi silang Harga Satuan × Qty ≈ Total Amount apabila tersedia.
     */
    protected function resolveInvoiceQtyWithPriceCheck(string $rawQty, float $unitPrice, float $totalPrice): float
    {
        $parsed = $this->parseLocalizedNumber($rawQty);
        $clean = trim($rawQty);

        if ($unitPrice > 0.0 && $totalPrice > 0.0 && preg_match('/^\d{1,3}([,\.])\d{3}$/', $clean, $m)) {
            $sep = $m[1];
            $altVal = $sep === ','
                ? (float) str_replace(',', '', $clean)
                : (float) $clean;

            if ($altVal > 0.0 && abs($altVal - $parsed) > 1e-6) {
                $errParsed = abs(($parsed * $unitPrice) - $totalPrice) / max(1.0, $totalPrice);
                $errAlt = abs(($altVal * $unitPrice) - $totalPrice) / max(1.0, $totalPrice);
                if ($errAlt <= 0.02 && $errParsed > 0.15) {
                    return $altVal;
                }
            }
        }

        return $parsed;
    }

    /**
     * Normalisasi satuan barang ke kode standar CEISA (TNE, KGM, PCE, PK, CT, SET, LTR, MTR, dll.).
     */
    protected function normalizeSatuanCode(?string $rawUnit, string $fallback = 'PCE'): string
    {
        $u = mb_strtoupper(trim((string) ($rawUnit ?? '')), 'UTF-8');
        if ($u === '') {
            $res = mb_strtoupper(trim($fallback), 'UTF-8') ?: 'PCE';
            CeisaReference::ensureExists('satuan', $res);
            return $res;
        }

        $map = $this->getInvoiceUnitMap();
        $res = $map[$u] ?? mb_substr($u, 0, 5);
        if (preg_match('/^[A-Z0-9]{2,5}$/', $res)) {
            CeisaReference::ensureExists('satuan', $res);
        }

        return $res;
    }

    /**
     * Normalisasi uraian barang untuk pencocokan duplikasi lintas dokumen (Invoice vs Packing List vs COO/Form E).
     */
    protected function canonicalizeCargoDescription(string $desc): string
    {
        $clean = strtoupper(trim($desc));
        $clean = (string) preg_replace('/^\d{1,3}[\.\)\-]\s*/', '', $clean);
        $clean = (string) preg_replace('/\bHS\s*(?:CODE)?\s*[:\.\-#]*\s*[0-9]{4}(?:\.?[0-9]{2}){1,2}\b/i', ' ', $clean);
        $clean = (string) preg_replace('/\b(?:USD|CNY|RMB|EUR|SGD|JPY|IDR|AUD|GBP|MYR|KRW)\s*[0-9][0-9,\.]*\b/i', ' ', $clean);
        $clean = (string) preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $clean);
        $clean = (string) preg_replace('/\s+/', ' ', trim($clean));

        return $clean;
    }

    /**
     * Hitung kemiripan token uraian barang (Jaccard / containment pada token bermakna >= 2 karakter).
     */
    protected function cargoDescriptionSimilarity(string $canonA, string $canonB): float
    {
        if ($canonA === '' || $canonB === '') {
            return 0.0;
        }
        if ($canonA === $canonB) {
            return 1.0;
        }
        $stopWords = ['PCS', 'PC', 'PCE', 'SET', 'SETS', 'UNIT', 'UNITS', 'KG', 'KGS', 'KGM', 'CTN', 'CTNS', 'PKG', 'PKGS', 'PK', 'ROLL', 'ROLLS', 'RO', 'BOX', 'BAG', 'PLT', 'LOT', 'THE', 'AND', 'FOR', 'WITH', 'OF', 'IN', 'TO'];
        $tokensA = array_values(array_unique(array_filter(
            explode(' ', $canonA),
            static fn (string $t) => strlen($t) >= 2 && !in_array($t, $stopWords, true)
        )));
        $tokensB = array_values(array_unique(array_filter(
            explode(' ', $canonB),
            static fn (string $t) => strlen($t) >= 2 && !in_array($t, $stopWords, true)
        )));

        if (empty($tokensA) || empty($tokensB)) {
            return 0.0;
        }

        $intersect = count(array_intersect($tokensA, $tokensB));
        $minCount = min(count($tokensA), count($tokensB));
        $unionCount = count(array_unique(array_merge($tokensA, $tokensB)));

        $jaccard = $unionCount > 0 ? ($intersect / $unionCount) : 0.0;
        $containment = ($minCount >= 2) ? ($intersect / $minCount) : $jaccard;

        return max($jaccard, $containment * 0.95);
    }

    /**
     * Gabungkan field kaya dari item duplikat ke item utama tanpa kehilangan data bobot/HS/nilai.
     *
     * @param  array<string, mixed>  $base
     * @param  array<string, mixed>  $dup
     * @return array<string, mixed>
     */
    protected function mergeDuplicateCargoItem(array $base, array $dup): array
    {
        $baseFob = (float) ($base['nilai_fob'] ?? 0);
        $dupFob = (float) ($dup['nilai_fob'] ?? 0);
        if ($baseFob <= 0 && $dupFob > 0) {
            $base['nilai_fob'] = $dupFob;
        }

        if ((float) ($base['berat_netto'] ?? 0) <= 0 && (float) ($dup['berat_netto'] ?? 0) > 0) {
            $base['berat_netto'] = (float) $dup['berat_netto'];
        }
        if ((float) ($base['berat_bruto'] ?? 0) <= 0 && (float) ($dup['berat_bruto'] ?? 0) > 0) {
            $base['berat_bruto'] = (float) $dup['berat_bruto'];
        }
        if ((float) ($base['jumlah_satuan'] ?? 0) <= 0 && (float) ($dup['jumlah_satuan'] ?? 0) > 0) {
            $base['jumlah_satuan'] = (float) $dup['jumlah_satuan'];
        }
        if ((int) ($base['jumlah_kemasan'] ?? 0) <= 0 && (int) ($dup['jumlah_kemasan'] ?? 0) > 0) {
            $base['jumlah_kemasan'] = (int) $dup['jumlah_kemasan'];
        }

        $baseHs = preg_replace('/[^0-9]/', '', (string) ($base['kode_hs'] ?? ''));
        $dupHs = preg_replace('/[^0-9]/', '', (string) ($dup['kode_hs'] ?? ''));
        if (strlen($dupHs) > strlen($baseHs)) {
            $base['kode_hs'] = $dup['kode_hs'];
            foreach (['tarif_bm_persen', 'tarif_ppn_persen', 'tarif_pph_persen', 'has_lartas', 'lartas_info', 'hs_legal_basis'] as $tKey) {
                if (array_key_exists($tKey, $dup)) {
                    $base[$tKey] = $dup[$tKey];
                }
            }
        }
        if (empty($base['satuan_cipl']) && !empty($dup['satuan_cipl'])) {
            $base['satuan_cipl'] = $dup['satuan_cipl'];
        }
        if (empty($base['negara_asal']) && !empty($dup['negara_asal'])) {
            $base['negara_asal'] = $dup['negara_asal'];
        }

        return $base;
    }

    /**
     * Deduplikasi item kargo lintas dokumen (Invoice + Packing List + COO/Form E + AI Bundle)
     * agar tidak terjadi penginputan ganda, sambil menjaga urutan asli Invoice & menggabungkan data terkaya.
     */
    public function deduplicateCargoItems(array $items): array
    {
        if (count($items) <= 1) {
            return ['items' => array_values($items), 'duplicates_removed' => 0];
        }

        $merged = [];
        $meta = [];
        $duplicatesRemoved = 0;

        foreach ($items as $item) {
            if (!is_array($item)) {
                continue;
            }
            $descRaw = (string) ($item['uraian_barang'] ?? $item['uraian'] ?? '');
            $canonDesc = $this->canonicalizeCargoDescription($descRaw);
            $hsKey = preg_replace('/[^0-9]/', '', (string) ($item['kode_hs'] ?? $item['pos_tarif'] ?? ''));
            $fobVal = round((float) ($item['nilai_fob'] ?? $item['fob'] ?? 0), 2);
            $qtyVal = round((float) ($item['jumlah_satuan'] ?? $item['jumlah'] ?? 0), 3);
            $pkgVal = (int) ($item['jumlah_kemasan'] ?? 0);

            $matchedIdx = null;
            $itemFromPl = !empty($item['__from_packing_list']);
            foreach ($merged as $idx => $existing) {
                $exMeta = $meta[$idx];
                $sameCanon = ($canonDesc !== '' && $canonDesc === $exMeta['canon']);
                $fobBothPositive = ($fobVal > 0 && $exMeta['fob'] > 0);
                $sameFob = $fobBothPositive && abs($fobVal - $exMeta['fob']) <= max(0.05, $exMeta['fob'] * 0.002);
                $oneFobZero = ($fobVal <= 0 || $exMeta['fob'] <= 0);
                $oneFromPacking = ($itemFromPl || $exMeta['from_pl']);
                $sameQty = ($qtyVal > 0 && $exMeta['qty'] > 0 && abs($qtyVal - $exMeta['qty']) <= 0.01);
                $samePkg = ($pkgVal > 0 && $exMeta['pkg'] > 0 && $pkgVal === $exMeta['pkg']);
                $hsCompatible = ($hsKey === '' || $exMeta['hs'] === '' || $hsKey === $exMeta['hs']
                    || str_starts_with($hsKey, substr($exMeta['hs'], 0, 6))
                    || str_starts_with($exMeta['hs'], substr($hsKey, 0, 6)));

                // Tier 1: Uraian kanonik sama persis + (FOB sama / salah satu 0 / berasal dari PL / qty+pkg identik & HS kompatibel)
                if ($sameCanon && ($sameFob || $oneFobZero || $oneFromPacking || (($sameQty || $samePkg) && $hsCompatible))) {
                    $matchedIdx = $idx;
                    break;
                }

                // Tier 2: Kemiripan token tinggi (>= 0.82) pada uraian + kondisi kompatibel atau salah satu dari Packing List
                if ($canonDesc !== '' && $exMeta['canon'] !== '' && strlen($canonDesc) >= 5 && strlen($exMeta['canon']) >= 5) {
                    $sim = $this->cargoDescriptionSimilarity($canonDesc, $exMeta['canon']);
                    if ($sim >= 0.82 && ($sameFob || $oneFobZero || $oneFromPacking || ($sameQty && $samePkg && $hsCompatible))) {
                        $matchedIdx = $idx;
                        break;
                    }
                }
            }

            if ($matchedIdx !== null) {
                $duplicatesRemoved++;
                $merged[$matchedIdx] = $this->mergeDuplicateCargoItem($merged[$matchedIdx], $item);
                $meta[$matchedIdx]['fob'] = round((float) ($merged[$matchedIdx]['nilai_fob'] ?? $merged[$matchedIdx]['fob'] ?? 0), 2);
                $meta[$matchedIdx]['hs'] = preg_replace('/[^0-9]/', '', (string) ($merged[$matchedIdx]['kode_hs'] ?? $merged[$matchedIdx]['pos_tarif'] ?? ''));
                continue;
            }

            $merged[] = $item;
            $meta[] = [
                'canon' => $canonDesc,
                'hs' => $hsKey,
                'fob' => $fobVal,
                'qty' => $qtyVal,
                'pkg' => $pkgVal,
                'from_pl' => $itemFromPl,
            ];
        }

        $reindexed = [];
        $idx = 1;
        foreach ($merged as $m) {
            $m['nomor_urut'] = $idx++;
            $reindexed[] = $m;
        }

        return ['items' => $reindexed, 'duplicates_removed' => $duplicatesRemoved];
    }

    /**
     * Parser tabel item generik dari CSV, Excel (tab/comma separated), atau teks PDF multi-kolom tanpa AI.
     *
     * @return array<int,array<string,mixed>>
     */
    protected function parseGenericStructuredRows(array $lines, string $jenisLayanan, array $packages, array $commercial): array
    {
        $items = [];
        $idx = 1;
        $headerMap = [];
        $unitMap = $this->getInvoiceUnitMap();
        $inNonInvoiceSection = false;

        foreach ($lines as $line) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                continue;
            }
            if (preg_match('/^(?:---\s*FILE:.*\((?:PL|COO|BL)\)|(?:PACKING\s+LIST|WEIGHT\s+LIST|CERTIFICATE\s+OF\s+ORIGIN|BILL\s+OF\s+LADING|OVERLEAF\s+NOTES)\s*$)/iu', $trimmed)) {
                if (!empty($items)) {
                    $inNonInvoiceSection = true;
                    continue;
                }
            } elseif (preg_match('/^(?:---\s*FILE:.*\(INV\)|(?:COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|TAX\s+INVOICE)\s*$)/iu', $trimmed)) {
                $inNonInvoiceSection = false;
            }
            if ($inNonInvoiceSection || preg_match('/^(?:TOTAL|SUBTOTAL|GRAND|---)/i', $trimmed)) {
                continue;
            }
            // Abaikan baris alamat / header kotak B/L agar tidak dianggap item kargo saat B/L diproses terpisah
            if (preg_match('/\b(?:STREET|ROAD|DISTRICT|PROVINCE|PROVINSI|DESA|KELURAHAN|KECAMATAN|KODE\s+POS|JALAN|RAYA|AVENUE|EVERGREEN\s+SHIPPING|SHIPPING\s+AGENCY|BILL\s+OF\s+LADING|OCEAN\s+VESSEL|PORT\s+OF|ATTACHED\s+LIST|TERMS\s+OF\s+BILL)\b/iu', $trimmed)) {
                continue;
            }

            // Deteksi pemisah CSV / Pipe / Tab / Multi-Space (pdftotext -layout & WinRT spatial OCR)
            $cols = [];
            if (substr_count($trimmed, "\t") >= 2) {
                $cols = array_map('trim', explode("\t", $trimmed));
            } elseif (substr_count($trimmed, '|') >= 2) {
                $cols = array_map('trim', explode('|', $trimmed));
            } elseif (substr_count($trimmed, ';') >= 2) {
                $cols = array_map('trim', explode(';', $trimmed));
            } elseif (preg_match_all('/,(?!\d{2,3}(?:\s|$))/', $trimmed) >= 2) {
                $cols = array_map('trim', str_getcsv($trimmed));
            } else {
                if (preg_match('/^(?:INVOICE|BL|B\/L|DATE|ETA|ETD|PORT|VESSEL|VOYAGE|SHIPPER|CONSIGNEE|IMPORTER|EXPORTER|NOTIFY|PAGE)\b\s*[:#]/iu', $trimmed)) {
                    continue;
                }
                $spaceCols = preg_split('/\s{2,}/u', $trimmed) ?: [];
                $isTableHeader = (bool) preg_match('/^(?:NO\.?|ITEM|POS|SEQ|DESCRIPTION|URAIAN|COMMODITY|GOODS|品名|品目|품명)\b/iu', $trimmed);
                if (count($spaceCols) >= 3 && ($isTableHeader || !empty($headerMap) || preg_match('/\d/', (string) end($spaceCols)))) {
                    $cols = array_map('trim', $spaceCols);
                }
            }

            if (count($cols) < 3) {
                continue;
            }

            // Deteksi baris header multi-bahasa untuk pemetaan kolom QTY, UNIT/SATUAN, DESCRIPTION, AMOUNT
            if (preg_match('/^(?:NO\.?|ITEM|POS|序号|番号|번호|DESCRIPTION|URAIAN|品名|品目|품명)/iu', $trimmed)) {
                foreach ($cols as $cIdx => $hRaw) {
                    $h = mb_strtolower(trim($hRaw), 'UTF-8');
                    if (preg_match('/^(?:desc|uraian|goods|commodity|nama\s*barang|品名|货物|品目|품명|waren|désignation|descrip)/u', $h)) {
                        $headerMap['desc'] = $cIdx;
                    } elseif (preg_match('/^(?:qty|quantity|jumlah(?!\s*(?:kemasan|harga))|kuantitas|数量|數量|수량|menge|quantit|cantidad)/u', $h)) {
                        $headerMap['qty'] = $cIdx;
                    } elseif (preg_match('/^(?:unit|uom|satuan|单位|單位|単位|단위|einheit|unit[ée]|unidad)/u', $h)) {
                        $headerMap['unit'] = $cIdx;
                    } elseif (preg_match('/^(?:pkg|pack|packages|kemasan|ctn|ctns|件数|箱数|梱包|포장)/u', $h)) {
                        $headerMap['pkg'] = $cIdx;
                    } elseif (preg_match('/^(?:total|amount|total\s*amount|total\s*price|nilai|harga\s*total|金额|总价|金額|금액|betrag|montant|importe)/u', $h)) {
                        $headerMap['amount'] = $cIdx;
                    }
                }
                continue;
            }

            // Jika kolom terpetakan dari header, baca langsung dari kolom QTY & SATUAN Invoice
            $desc = isset($headerMap['desc'], $cols[$headerMap['desc']]) ? trim($cols[$headerMap['desc']]) : null;
            $explicitHs = null;
            $detectedUnit = isset($headerMap['unit'], $cols[$headerMap['unit']]) ? trim($cols[$headerMap['unit']]) : null;
            $explicitQty = isset($headerMap['qty'], $cols[$headerMap['qty']]) ? $this->parseLocalizedNumber($cols[$headerMap['qty']]) : null;
            $explicitPkg = isset($headerMap['pkg'], $cols[$headerMap['pkg']]) ? (int) round($this->parseLocalizedNumber($cols[$headerMap['pkg']])) : null;
            $explicitAmount = isset($headerMap['amount'], $cols[$headerMap['amount']]) ? $this->parseLocalizedNumber($cols[$headerMap['amount']]) : null;

            $numbers = [];
            foreach ($cols as $cIdx => $col) {
                $trimmedCol = trim($col);
                if (!$explicitHs && preg_match('/^([0-9]{4}\.[0-9]{2}\.[0-9]{2}|[0-9]{8})$/', $trimmedCol, $hm)) {
                    $explicitHs = $hm[1];
                    continue;
                }
                $upperCol = mb_strtoupper($trimmedCol, 'UTF-8');
                if (!$detectedUnit && isset($unitMap[$upperCol])) {
                    $detectedUnit = $upperCol;
                    continue;
                }
                if (!$detectedUnit && preg_match('/^([0-9][0-9\.,]*)\s*([^\d\s,\.]{1,12})$/u', $trimmedCol, $qum)) {
                    $candUnit = mb_strtoupper(trim($qum[2]), 'UTF-8');
                    if (isset($unitMap[$candUnit])) {
                        $detectedUnit = $candUnit;
                        if ($explicitQty === null) {
                            $explicitQty = $this->parseLocalizedNumber($qum[1]);
                        }
                        continue;
                    }
                }
                $isPureNumericCell = (bool) preg_match('/^(?:(?:USD|EUR|SGD|JPY|CNY|RMB|IDR|AUD|GBP|MYR|KRW|RM|US\$|S\$|A\$|Rp|[¥￥\$\€\£₩])\s*)?[+\-]?\d[\d,\.]*(?:\s*(?:USD|EUR|SGD|JPY|CNY|RMB|IDR|AUD|GBP|MYR|KRW|RM|US\$|S\$|A\$|Rp|[¥￥\$\€\£₩]))?$/iu', $trimmedCol);
                $cleanNum = $isPureNumericCell ? (preg_replace('/[^\d,\.\-]/', '', $trimmedCol) ?? '') : '';
                if ($cleanNum !== '' && preg_match('/\d/', $cleanNum)) {
                    $numbers[] = $this->parseLocalizedNumber($cleanNum);
                } elseif (!$desc && preg_match('/[\p{L}]{2,}/u', $trimmedCol) && !preg_match('/^\d+$/', $trimmedCol)) {
                    $desc = $trimmedCol;
                }
            }

            if (!$desc || (empty($numbers) && $explicitQty === null)) {
                continue;
            }

            // Jika kolom pertama adalah nomor urut item dan ada >= 2 angka, angka pertama adalah nomor urut
            if (is_numeric($cols[0]) && count($numbers) >= 2 && (int) $cols[0] === $idx) {
                array_shift($numbers);
            }

            $qty = ($explicitQty !== null && $explicitQty > 0) ? $explicitQty : max(1.0, (float) ($numbers[0] ?? 1));
            $fob = ($explicitAmount !== null && $explicitAmount > 0)
                ? $explicitAmount
                : (count($numbers) >= 2 ? (float) end($numbers) : round(($commercial['value'] ?? 0) / max(1, count($lines)), 2));
            $nw = count($numbers) >= 3 ? (float) $numbers[1] : round(max(0, ($packages['total_netto'] ?? 0) / 10), 2);
            $gw = max($nw, count($numbers) >= 4 ? (float) $numbers[2] : round($nw * 1.05, 2));

            $classified = $explicitHs
                ? $this->hsCodeService->getTariffAndLartas(preg_replace('/[^0-9]/', '', $explicitHs))
                : $this->hsCodeService->classifyCommodity($desc, $jenisLayanan);
            $defaultPpnRate = TaxRule::activeRate('PPN_UMUM', null, 11.0);
            $originCountry = ($jenisLayanan === 'EKSPORT_BC30')
                ? 'ID'
                : strtoupper(trim((string) ($commercial['exporter_country'] ?? '')));

            $sanitizedTab = CustomsItemSanitizer::sanitizeUraianAndUnit((string) $desc, $detectedUnit);
            $cleanTabDesc = $sanitizedTab['uraian'] !== '' ? $sanitizedTab['uraian'] : (string) $desc;
            $detectedUnit = $detectedUnit ?: $sanitizedTab['detected_unit'];

            $items[] = [
                'nomor_urut' => $idx++,
                'uraian_barang' => strtoupper($cleanTabDesc),
                'kode_hs' => mb_substr((string) ($explicitHs ?: ($classified['code'] ?? '')), 0, 20) ?: null,
                'hs_confidence_score' => $classified['confidence_score'] ?? 0.90,
                'hs_legal_basis' => mb_substr((string) ($classified['legal'] ?? 'Rule Engine BTKI 2022'), 0, 250),
                'negara_asal' => mb_substr($originCountry, 0, 10),
                'jumlah_kemasan' => $explicitPkg ?: max(1, (int) round($qty)),
                'jumlah_satuan' => (float) $qty,
                'jenis_kemasan' => $this->normalizeKemasanCode($packages['jenis_kemasan'] ?? 'PK'),
                'satuan_barang' => $this->normalizeSatuanCode($detectedUnit, (string) ($classified['satuan'] ?? 'PCE')),
                'satuan_cipl' => ($detectedUnit !== null && trim((string) $detectedUnit) !== '') ? mb_strtoupper(trim((string) $detectedUnit), 'UTF-8') : null,
                'berat_netto' => $nw,
                'berat_bruto' => $gw,
                'nilai_fob' => $fob,
                'tarif_bm_persen' => $classified['bm'] ?? 0.0,
                'tarif_ppn_persen' => $classified['ppn'] ?? $defaultPpnRate,
                'tarif_pph_persen' => $classified['pph'] ?? 2.5,
                'has_lartas' => $classified['has_lartas'] ?? false,
                'lartas_info' => $classified['lartas'] ?? 'Non-Lartas',
                'required_documents' => $classified['required_documents'] ?? [],
            ];

            if ($idx > 200) {
                break;
            }
        }

        return $items;
    }

}

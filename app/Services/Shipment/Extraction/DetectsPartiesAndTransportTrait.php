<?php

namespace App\Services\Shipment\Extraction;

use App\Models\CeisaReference;
use App\Models\Client;
use App\Models\ClientHsCode;
use App\Models\ShippingVendor;
use App\Models\TaxRule;
use App\Services\Ceisa\CeisaHsCodeService;
use App\Services\Ceisa\CeisaKursService;
use App\Services\Security\DocumentUploadGuard;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Str;

trait DetectsPartiesAndTransportTrait
{
    /**
     * Penjaga agar tidak ada lagi deteksi otomatis Import vs Export.
     */
    protected function detectIsExport(string $text, array $fileNames): bool
    {
        throw new \LogicException('Deteksi otomatis Import/Export dinonaktifkan; pilih IMPORT atau EXPORT secara eksplisit.');
    }

    /**
     * Ekstrak kandidat nama, NPWP/Tax ID, alamat, email, PIC, dan telepon perusahaan Indonesia dari teks dokumen.
     *
     * @return array{name:?string,npwp:?string,address:?string,email:?string,pic_name:?string,phone:?string}
     */
    protected function detectLocalClientCandidate(string $text, bool $isExport = false): array
    {
        $extractedName = null;
        $extractedNpwp = null;
        $extractedAddress = null;
        $extractedEmail = null;
        $extractedPic = null;
        $extractedPhone = null;

        // 1. NPWP / TAX ID (mendukung 15-16 digit dipisah spasi/titik/strip, misal: "TAX ID : 0076 2299 7044 8000")
        if (preg_match('/(?:NPWP|TAX\s*ID)\s*[:\s#\-]*([0-9][0-9\.\-\s]{13,22}[0-9])/i', $text, $npwpMatch)) {
            $digits = preg_replace('/[^0-9]/', '', $npwpMatch[1]);
            if (strlen($digits) >= 15 && strlen($digits) <= 16) {
                $extractedNpwp = $digits;
            }
        }

        $roleLabel = $isExport
            ? '(?:EXPORTER(?:\'S)?|SHIPPER(?:\s*\/\s*EXPORTER)?|CONSIGNOR|PEMILIK\s+BARANG|EKSPORTIR|PENGIRIM|发货人|發貨人|托运人|荷送人|송하인|ABSENDER|EXP[ÉE]DITEUR|EXPEDIDOR|MITTENTE)'
            : '(?:IMPORTER|CONSIGNEE(?:\s*\([^)]*\))?|NOTIFY\s+PARTY(?:\s*\([^)]*\))?|IMPORTIR|PENERIMA|收货人|收貨人|荷受人|수하인|EMPF[ÄA]NGER|DESTINATAIRE|CONSIGNATARIO|ONTVANGER)';
        $ignoreCarrierPattern = '/\b(SHIPPING\s+AGENCY|FREIGHT\s+FORWARD|LOGISTICS\s+AGENCY|MARITIME\s+AGENCY|EVERGREEN\s+SHIPPING)\b/i';
        $stripRightColBox = static fn (string $line): string => trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+[^\r\n]*$/', '', $line));

        // 2a. Satu baris: "CONSIGNEE: PT ..."
        if (preg_match('/' . $roleLabel . '[\s:：#\-]*((?:PT|CV|UD|FA|KOPERASI|YAYASAN|PERUM|PD)\.?\s+[^\r\n]{3,100})/iu', $text, $impMatch)) {
            $cand = $stripRightColBox($impMatch[1]);
            $cand = trim((string) preg_replace('/\s+(?:JLN|JL\.|KOMPLEK|ALAMAT|NPWP|TAX\s*ID|TELP|PHONE|FAX).*$/i', '', $cand));
            if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                $extractedName = $cand;
            }
        }

        // 2b. Multi-baris kotak B/L & Invoice: "(3) Consignee(complete name and address)  (6) Export References\nPT KILAHUMA SEMESTA ABADI  (7) Forwarding..."
        if (!$extractedName && preg_match_all('/' . $roleLabel . '[^\r\n]*([\r\n]+(?:[^\r\n]+[\r\n]*){1,6})/iu', $text, $blockMatches)) {
            foreach ($blockMatches[1] as $block) {
                foreach (preg_split('/\r?\n/', $block) ?: [] as $bLine) {
                    $trimmedLine = $stripRightColBox(trim($bLine));
                    if (preg_match('/^((?:PT|CV|UD|FA|KOPERASI|YAYASAN|PERUM|PD)\.?\s+[A-Z0-9\s\.&,\-]{3,100})$/i', $trimmedLine, $lm)) {
                        $cand = trim((string) preg_replace('/\s+(?:JLN|JL\.|KOMPLEK|ALAMAT|NPWP|TAX\s*ID|TELP|PHONE|FAX).*$/i', '', $lm[1]));
                        if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                            $extractedName = $cand;
                            break 2;
                        }
                    }
                }
            }
        }

        // 2c. Fallback baris PT/CV non-carrier
        if (!$extractedName && preg_match_all('/^((?:PT|CV)\.?\s+[A-Z0-9\s\.&,\-]{4,100})$/mi', $text, $ptLines)) {
            foreach ($ptLines[1] as $candLine) {
                $cand = $stripRightColBox(trim($candLine));
                if ($cand !== '' && !preg_match($ignoreCarrierPattern, $cand)) {
                    $extractedName = $cand;
                    break;
                }
            }
        }

        // 3. Alamat multi-baris di bawah nama perusahaan
        if ($extractedName) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $collecting = false;
            $addrLines = [];
            foreach ($lines as $rawL) {
                $t = trim($rawL);
                if (!$collecting && str_contains(strtoupper($t), strtoupper($extractedName))) {
                    $collecting = true;
                    continue;
                }
                if ($collecting) {
                    if ($t === '' || preg_match('/^(?:NPWP|TAX\s*ID|EMAIL|PIC|SAME\s+AS|BL#|B\/L|INVOICE|VESSEL|PORT|DATE|\*+\s*TAX|SHIPPER|NOTIFY)/i', $t)) {
                        break;
                    }
                    $addrLines[] = rtrim($t, ' *');
                    if (count($addrLines) >= 4) {
                        break;
                    }
                }
            }
            if (!empty($addrLines)) {
                $extractedAddress = trim((string) preg_replace('/\s+/', ' ', implode(' ', $addrLines)));
            }
        }

        if (preg_match('/EMAIL\s*[:\s]+([A-Z0-9._%+\-]+@[A-Z0-9.\-]+\.[A-Z]{2,})/i', $text, $em)) {
            $extractedEmail = strtolower(trim($em[1]));
        }
        if (preg_match('/PIC\s*[:\s]+([A-Za-z\.\s]{2,40}?)(?:\s+(\+?\d[\d\s\-]{7,18})|\r|\n|$)/i', $text, $pm)) {
            $extractedPic = trim($pm[1]);
            if (!empty($pm[2])) {
                $extractedPhone = trim($pm[2]);
            }
        }

        return [
            'name' => $extractedName ?: null,
            'npwp' => $extractedNpwp ?: null,
            'address' => $extractedAddress ?: null,
            'email' => $extractedEmail ?: null,
            'pic_name' => $extractedPic ?: null,
            'phone' => $extractedPhone ?: null,
        ];
    }

    /**
     * Deteksi Klien Importir / Eksportir dari dokumen (hanya mencocokkan klien existing, tidak pernah auto-create).
     */
    protected function detectClient(string $text, ?string $selectedClientId, bool $isExport = false): ?Client
    {
        // 1. Jika pengguna telah memilih klien secara spesifik
        if ($selectedClientId) {
            $client = Client::find($selectedClientId);
            if ($client) {
                return $client;
            }
        }

        $upper = strtoupper((string) preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9\s]/i', ' ', $text)));
        $candidate = $this->detectLocalClientCandidate($text, $isExport);
        $extractedName = $candidate['name'];
        $extractedNpwp = $candidate['npwp'];

        $allClients = Client::query()
            ->orderByDesc('is_active')
            ->get(['id', 'name', 'npwp', 'address', 'email', 'pic_name', 'phone', 'is_active']);

        // 2. Cari di database lokal berdasarkan NPWP atau Nama
        if ($extractedNpwp) {
            $cleanNpwpDigits = preg_replace('/[^0-9]/', '', $extractedNpwp);
            $existing = $allClients->first(function ($c) use ($cleanNpwpDigits) {
                return !empty($c->npwp) && preg_replace('/[^0-9]/', '', $c->npwp) === $cleanNpwpDigits;
            });
            if ($existing) {
                return $existing;
            }
        }

        if ($extractedName) {
            $cleanName = strtoupper((string) preg_replace('/\s+/', ' ', trim(preg_replace('/[^A-Z0-9\s]/i', ' ', $extractedName))));
            if ($cleanName !== '') {
                $existing = $allClients->first(function ($c) use ($cleanName) {
                    $dbClean = strtoupper((string) preg_replace('/\s+/', ' ', trim(preg_replace('/[^A-Z0-9\s]/i', ' ', $c->name))));
                    return $dbClean !== '' && (str_contains($dbClean, $cleanName) || str_contains($cleanName, $dbClean));
                });
                if ($existing) {
                    return $existing;
                }
            }
        }

        // 3. Pencocokan klien existing berdasarkan kemunculan nama di teks
        foreach ($allClients as $c) {
            $nameClean = trim((string) preg_replace('/\s+/', ' ', preg_replace('/[^A-Z0-9\s]/i', ' ', strtoupper($c->name))));
            if ($nameClean !== '' && strlen($nameClean) >= 4 && str_contains($upper, $nameClean)) {
                return $c;
            }
        }

        return null;
    }

    /**
     * Deteksi Eksportir / Supplier Asing (BC 2.0) atau Buyer / Consignee Asing (BC 3.0)
     * dengan dukungan label & nama negara/kota multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, NL, IT).
     */
    protected function detectExporter(string $text, bool $isExport = false): array
    {
        $name = null;
        $address = null;
        $country = null;

        $isFormOrCarrierNoise = function (string $v): bool {
            $t = trim($v);
            if ($t === '' || mb_strlen($t) < 3) {
                return true;
            }
            // Baris nomor/angka saja atau garis tanda tangan
            if (preg_match('/^[\d\W_]+$/u', $t)) {
                return true;
            }
            if (preg_match('/^(?:\(\d+\)|FORM\s+NO|DOCUMENT\s+NO|EXPORT\s+REF|FORWARDING\s+AGENT|POINT\s+AND\s+COUNTRY|PRE\-?CARRIAGE|PLACE\s+OF|OCEAN\s+VESSEL|PORT\s+OF|PARTICULARS|CONTAINER\s+NO|QUANTITY\s+AND|DESCRIPTION\s+OF|MEASUREMENT|GROSS\s+WEIGHT|NET\s+WEIGHT|TOTAL\s+NUMBER|FREIGHT\s*&|REVENUE\s+TONS|SERVICE\s+TYPE|LADEN\s+ON|OVERLEAF|CONDITIONS|TO\s+ORDER|TO\s+THE\s+ORDER|SAME\s+AS|AS\s+PER|COMPLETE\s+NAME|INVOICE\s+NO|DATE\s*:|PACKING\s+LIST|COMMERCIAL\s+INVOICE|PROFORMA\s+INVOICE|BILL\s+OF\s+LADING|SHIPPER\'S\s+LOAD|EXPORTER\'S\s+BUSINESS|PRODUCTS\s+CONSIGNED|DECLARATION\s+BY|CERTIFICATION\b|BY_+|M\.?V\.?\s+|ATTACHED\s+LIST)/iu', $t)) {
                return true;
            }
            if (preg_match('/\b(?:B\/L\s*NO\.?|ATTACHED\s+LIST|PAGE\s*:\s*\d|JAKARTA\s+OFFICE|BRANCH\s+OFFICE)\b/iu', $t) || preg_match('/^\s*\([^)]+\)\s*$/u', $t)) {
                return true;
            }
            // Hindari perusahaan pelayaran / forwarder sebagai pengirim barang
            if (preg_match('/(?:EVERGREEN\s+(?:SHIPPING|MARINE|LINE)|MAERSK\s+LINE|COSCO\s+SHIPPING|CMA\s+CGM|HAPAG[\-\s]LLOYD|MSC\s+MEDITERRANEAN|ONE\s*\(?OCEAN\s+NETWORK|YANG\s+MING|WAN\s+HAI|OOCL\b|SAMUDERA\s+INDONESIA|MERATUS|SHIPPING\s+AGENCY)/iu', $t)) {
                return true;
            }

            return false;
        };

        $isAddressLineOnly = function (string $v): bool {
            return (bool) preg_match('/\b(?:BUILDING|FLOORS?|JL\.|JALAN|STREET|ROAD|RD\.|AVENUE|AVE\.|KAV\.|ROOM\s+\d|SUITE\s+\d|DISTRICT|PROVINCE|PROVINSI|KODE\s+POS|KELURAHAN|KECAMATAN)\b/iu', $v);
        };

        $isValidPartnerCandidate = function (string $cand, bool $isExport) use ($isFormOrCarrierNoise, $isAddressLineOnly): bool {
            $t = trim($cand);
            if ($isFormOrCarrierNoise($t)) {
                return false;
            }
            if ($isAddressLineOnly($t) && !preg_match('/(?:CO\.,?\s*LTD|LIMITED|INC\.?|CORP\.?|GMBH|PTE\.?\s*LTD|LLC|S\.A\.|B\.V\.|SDN\.?\s*BHD|有限公司|株式会社|주식회사)/iu', $t)) {
                return false;
            }
            // Untuk BC 2.0 (impor), pengirim adalah pihak luar negeri -> abaikan PT/CV lokal Indonesia
            if (!$isExport && preg_match('/^(?:PT|CV|UD|PD|KOPERASI|YAYASAN)\.?\s+/iu', $t)) {
                return false;
            }
            if (!$isExport && preg_match('/\bINDONESIA\b/iu', $t)) {
                return false;
            }
            // Harus mengandung setidaknya 2 huruf (Latin atau CJK/Hangul)
            if (!preg_match('/[\p{L}]{2,}/u', $t)) {
                return false;
            }

            return true;
        };

        // 1. Pencocokan label multi-bahasa inline ("SHIPPER: ..." / "发货人：..." / "PENGIRIM: ...")
        $inlinePattern = $isExport
            ? '/(?:CONSIGNEE(?:\s*\(complete[^)]*\))?|BUYER|PURCHASER|IMPORTER|APPLICANT|BILL\s+TO|SOLD\s+TO|SHIP\s+TO|DELIVER\s+TO|PENERIMA|IMPORTIR|PEMBELI|TUJUAN\s+PENGIRIMAN|收货人|收貨人|买方|買方|进口商|進口商|客户|購買方|荷受人|輸入者|買主|受取人|수하인|수입자|매수인|구매자|EMPFÄNGER|EINFÜHRER|KÄUFER|DESTINATAIRE|IMPORTATEUR|ACHETEUR|CONSIGNATARIO|IMPORTADOR|COMPRADOR|IMPORTATORE|ACQUIRENTE|GEADRESSEERDE)\s*[:：\-]\s*(?:NO\s*[:：]\s*[^\r\n]+[\r\n]+)?([^\r\n]+)/iu'
            : '/(?:EXPORTER(?:\'S\s+BUSINESS\s+NAME)?|SHIPPER(?:\s*[\/&]\s*EXPORTER|\s+OR\s+EXPORTER)?|CONSIGNOR|SUPPLIER|SELLER|VENDOR|MANUFACTURER|SOLD\s+BY|BENEFICIARY|PENGIRIM|EKSPORTIR|PEMASOK|PENJUAL|PRODUSEN|NAMA\s+(?:PENGIRIM|EKSPORTIR|PEMASOK)|发货人|發貨人|托运人|托運人|出口商|出口方|出口企业|卖方|賣方|供应商|供應商|供货商|供貨商|出货人|荷送人|輸出者|荷主|売主|供給者|発送人|송하인|수출자|공급자|매도인|판매자|VERSENDER|AUSFÜHRER|ABSENDER|LIEFERANT|VERKÄUFER|EXPÉDITEUR|EXPORTATEUR|VENDEUR|FOURNISSEUR|REMITENTE|EXPORTADOR|PROVEEDOR|VENDEDOR|SPEDITORE|ESPORTATORE|FORNITORE|AFZENDER)\s*[:：\-]\s*(?:NO\s*[:：]\s*[^\r\n]+[\r\n]+)?([^\r\n]+)/iu';

        if (preg_match_all($inlinePattern, $text, $inlineMatches)) {
            foreach ($inlineMatches[1] as $rawCand) {
                $cand = trim((string) preg_replace('/\s{2,}.*$/', '', trim($rawCand)));
                // Hapus sisa sub-label kotak bersebelahan di PDF (misal "(5) Document No.", "INVOICE NO : AC2026...")
                $cand = trim((string) preg_replace('/\s*\(\d{1,2}\)\s+.*$/iu', '', $cand));
                $cand = trim((string) preg_replace('/\b(?:INVOICE\s*NO|DOCUMENT\s*NO|B\/L\s*NO|DATE|TAX\s*ID)\b.*$/iu', '', $cand));
                if ($cand !== '' && $isValidPartnerCandidate($cand, $isExport)) {
                    $name = $cand;
                    break;
                }
            }
        }

        // 2. Pencocokan blok multi-baris tepat setelah label header kotak (hentikan jika masuk kotak bernomor lain seperti (3), (14), (20))
        if (!$name) {
            $blockPattern = $isExport
                ? '/(?:CONSIGNEE|PRODUCTS\s+CONSIGNED\s+TO|BUYER|IMPORTER|PENERIMA|IMPORTIR|PEMBELI|收货人|收貨人|荷受人|수하인)[^\r\n]*((?:[\r\n]+[^\r\n]+){1,4})/iu'
                : '/(?:SHIPPER\s*[\/&]\s*EXPORTER|SHIPPER\s+OR\s+EXPORTER|PRODUCTS\s+CONSIGNED\s+FROM|EXPORTER\'?S?\s+BUSINESS\s+NAME|PENGIRIM\s*[\/&]?\s*EKSPORTIR|发货人|出口商|荷送人|輸出者|송하인|수출자)[^\r\n]*((?:[\r\n]+[^\r\n]+){1,4})/iu';

            if (preg_match_all($blockPattern, $text, $blockMatches)) {
                foreach ($blockMatches[1] as $blockBody) {
                    foreach (preg_split('/\r?\n/', $blockBody) ?: [] as $bLine) {
                        $cand = trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+.*$/iu', '', trim($bLine)));
                        if ($cand === '') {
                            continue;
                        }
                        // Jika langsung masuk kotak formulir lain (mis. "(3) Consignee", "(14) Ocean Vessel", "(20) Description"), hentikan scan blok ini
                        if (preg_match('/^(?:\(\d+\)|CONSIGNEE|OCEAN\s+VESSEL|PORT\s+OF|PARTICULARS|DESCRIPTION\s+OF\s+GOODS)/iu', $cand)) {
                            break;
                        }
                        if ($isValidPartnerCandidate($cand, $isExport)) {
                            $name = $cand;
                            break 2;
                        }
                    }
                }
            }
        }

        // 3. Fallback tata letak PDF terpisah (Smalot PdfParser pada Evergreen B/L & Kop Commercial Invoice/Packing List)
        if (!$name && !$isExport) {
            $lines = preg_split('/\r?\n/', $text) ?: [];

            // 3a. Nama perusahaan berakhiran badan hukum internasional (mendukung Latin & CJK/KR serta spasi awal)
            $corpSuffixPattern = '/^\s*([^\r\n]{4,110}?(?:CO\.,?\s*LTD\.?|CO\.?\s*LIMITED|PTE\.?\s*LTD\.?|SDN\.?\s*BHD\.?|PTY\.?\s*LTD\.?|LIMITED|INC\.?|CORP\.?|CORPORATION|GMBH|AG|KG|LLC|L\.L\.C\.|LLP|PLC|B\.V\.|N\.V\.|S\.A\.S\.?|S\.A\.R\.L\.?|S\.R\.L\.?|S\.L\.|SP\.?\s*Z\s*O\.O\.?|K\.K\.|BHD\.?|BERHAD|有限公司|股份有限公司|株式会社|有限会社|주식회사|유한회사))(?:\s|$)/iu';

            foreach ($lines as $idx => $rawLine) {
                $cleanRow = trim((string) preg_replace('/\s{2,}\(\d{1,2}\)\s+.*$/iu', '', $rawLine));
                if (preg_match($corpSuffixPattern, $cleanRow, $cm)) {
                    $cand = trim($cm[1]);
                    if ($isValidPartnerCandidate($cand, $isExport)) {
                        $name = $cand;
                        break;
                    }
                }
            }

            // 3b. Kop di atas judul COMMERCIAL INVOICE / PACKING LIST / PROFORMA INVOICE jika belum terdeteksi
            if (!$name) {
                foreach ($lines as $idx => $rawLine) {
                    if (preg_match('/^\s*(?:COMMERCIAL\s+INVOICE|PACKING\s+LIST|PROFORMA\s+INVOICE)\s*$/iu', $rawLine)) {
                        for ($back = 1; $back <= 3 && ($idx - $back) >= 0; $back++) {
                            $cand = trim((string) $lines[$idx - $back]);
                            if ($isValidPartnerCandidate($cand, $isExport) && !preg_match('/\b(?:STREET|ROAD|AVE|AVENUE|FLOOR|ROOM|DISTRICT|NO\.\s*\d|ZIP|CODE|TEL|FAX|EMAIL)\b/iu', $cand)) {
                                $name = $cand;
                                break 2;
                            }
                        }
                    }
                }
            }
        }

        // 4. Ekstrak alamat dari 1..4 baris tepat di bawah nama entitas (cek semua kemunculan jika ada di kop/kotak lain)
        if ($name) {
            $escapedName = preg_quote($name, '/');
            if (preg_match_all('/^[ \t]*' . $escapedName . '[ \t]*\r?\n((?:[^\r\n]+(?:\r?\n|$)){1,4})/imu', $text, $addrMatches)) {
                foreach ($addrMatches[1] as $block) {
                    $addrLines = [];
                    foreach (preg_split('/\r?\n/', $block) ?: [] as $aLine) {
                        $t = trim($aLine);
                        if (
                            $t === ''
                            || preg_match('/^(?:DATE|BL#|B\/L|AWB|INVOICE|IMPORTER|CONSIGNEE|SHIPPER|PORT|VESSEL|PT\b|CV\b|COMMERCIAL\s+INVOICE|PACKING\s+LIST|TAX\s+ID|NPWP|EMAIL|PIC\b|TEL\b|FAX\b|NO\.?\s+DESCRIPTION|\d+\s+[A-Z])/iu', $t)
                            || $isFormOrCarrierNoise($t)
                        ) {
                            break;
                        }
                        $addrLines[] = $t;
                    }
                    $cleanAddr = trim((string) preg_replace('/\s+/', ' ', implode(' ', $addrLines)));
                    if (mb_strlen($cleanAddr) > 6 && (!$address || mb_strlen($cleanAddr) > mb_strlen($address))) {
                        $address = mb_substr($cleanAddr, 0, 500);
                    }
                }
            }
        }

        // 5. Prioritaskan resolusi negara dari alamat/nama mitra dahulu sebelum memindai teks dokumen lain
        if ($address || $name) {
            $country = $this->resolveCountryFromText(trim(($name ?? '') . ' ' . ($address ?? '')));
        }
        if (!$country && preg_match('/(?:COUNTRY\s+OF\s+(?:ORIGIN|DESTINATION)|ORIGIN\s+COUNTRY|ISSUED\s+IN|BUYER\s+COUNTRY|NEGARA\s+ASAL|原产国|原産地|원산지)[\s:：#\-]+([^\r\n]{2,60})/iu', $text, $cm)) {
            $country = $this->resolveCountryFromText($cm[1]);
        }
        if (!$country && !$isExport) {
            // Hapus bagian prepaid/collect & cabang agen pelayaran serta INDONESIA agar tidak salah deteksi (misal "PREPAID AT HONG KONG")
            $foreignText = (string) preg_replace([
                '/\bINDONESIA\b/iu',
                '/(?:OCEAN\s+)?FREIGHT\s+PREPAID\s+AT\s+[^\r\n]+/iu',
                '/\(\d+\)\s*PREPAID\s+AT\s*[\r\n]+[^\r\n]+/iu',
                '/PREPAID\s+AT[\s:]+HONG\s+KONG/iu',
                '/EVERGREEN\s+SHIPPING\s+AGENCY[^\r\n]+/iu',
            ], ' ', $text);
            $country = $this->resolveCountryFromText($foreignText);
        }

        return [
            'name' => $name ? mb_substr($name, 0, 255) : null,
            'address' => $address,
            'country' => $country,
        ];
    }

    /**
     * Resolusi kode negara ISO-2 multi-bahasa dari CeisaReference 'negara' serta alias internasional & kota dagang.
     */
    protected function resolveCountryFromText(string $text): ?string
    {
        $raw = trim($text);
        $upper = mb_strtoupper($raw, 'UTF-8');
        if ($upper === '') {
            return null;
        }

        $negaraOpts = CeisaReference::options('negara');
        if (preg_match('/^\s*([A-Z]{2})\s*$/', $upper, $exactIso)) {
            if (empty($negaraOpts) || isset($negaraOpts[$exactIso[1]])) {
                return $exactIso[1];
            }
        }

        // Alias multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES, NL, ISO-3)
        $commonAliases = [
            "PEOPLE'S REPUBLIC OF CHINA" => 'CN',
            'P.R. CHINA' => 'CN',
            'PR CHINA' => 'CN',
            'PRC' => 'CN',
            'TIONGKOK' => 'CN',
            'REPUBLIK RAKYAT TIONGKOK' => 'CN',
            'CINA' => 'CN',
            'RRT' => 'CN',
            'CHN' => 'CN',
            '中国' => 'CN',
            '中華人民共和國' => 'CN',
            '中华人民共和国' => 'CN',
            '中國' => 'CN',
            '중국' => 'CN',
            'UNITED STATES OF AMERICA' => 'US',
            'UNITED STATES' => 'US',
            'AMERIKA SERIKAT' => 'US',
            'U.S.A' => 'US',
            'USA' => 'US',
            '美国' => 'US',
            '美國' => 'US',
            '미국' => 'US',
            'UNITED KINGDOM' => 'GB',
            'INGGRIS' => 'GB',
            'BRITANIA RAYA' => 'GB',
            'GBR' => 'GB',
            '英国' => 'GB',
            '英國' => 'GB',
            'REPUBLIC OF KOREA' => 'KR',
            'SOUTH KOREA' => 'KR',
            'KOREA SELATAN' => 'KR',
            'KOREA' => 'KR',
            'KOR' => 'KR',
            '韩国' => 'KR',
            '韓國' => 'KR',
            '대한민국' => 'KR',
            '한국' => 'KR',
            'JAPAN' => 'JP',
            'JEPANG' => 'JP',
            'JPN' => 'JP',
            '日本' => 'JP',
            '일본' => 'JP',
            'TAIWAN' => 'TW',
            'TWN' => 'TW',
            '台湾' => 'TW',
            '台灣' => 'TW',
            '대만' => 'TW',
            'SINGAPORE' => 'SG',
            'SINGAPURA' => 'SG',
            'SGP' => 'SG',
            '新加坡' => 'SG',
            'シンガポール' => 'SG',
            '싱가포르' => 'SG',
            'MALAYSIA' => 'MY',
            'MYS' => 'MY',
            '马来西亚' => 'MY',
            '馬來西亞' => 'MY',
            'VIET NAM' => 'VN',
            'VIETNAM' => 'VN',
            'VNM' => 'VN',
            'THAILAND' => 'TH',
            'THA' => 'TH',
            '德国' => 'DE',
            '德國' => 'DE',
            'DEUTSCHLAND' => 'DE',
            'JERMAN' => 'DE',
            'GERMANY' => 'DE',
            'DEU' => 'DE',
            'NETHERLANDS' => 'NL',
            'NEDERLAND' => 'NL',
            'BELANDA' => 'NL',
            'NLD' => 'NL',
            '荷兰' => 'NL',
            'FRANCE' => 'FR',
            'FRANKREICH' => 'FR',
            'PRANCIS' => 'FR',
            'PERANCIS' => 'FR',
            'FRA' => 'FR',
            'ITALY' => 'IT',
            'ITALIA' => 'IT',
            'ITA' => 'IT',
            'SPAIN' => 'ES',
            'ESPANA' => 'ES',
            'ESPAÑA' => 'ES',
            'SPANYOL' => 'ES',
            'AUSTRALIA' => 'AU',
            'AUS' => 'AU',
            'INDIA' => 'IN',
            'IND' => 'IN',
            'HONG KONG' => 'HK',
            'HKG' => 'HK',
            '香港' => 'HK',
            '홍콩' => 'HK',
            'INDONESIA' => 'ID',
            'IDN' => 'ID',
        ];
        foreach ($commonAliases as $alias => $iso2) {
            $isNonAscii = preg_match('/[^\x00-\x7F]/', $alias) === 1;
            $matched = $isNonAscii
                ? mb_stripos($raw, $alias, 0, 'UTF-8') !== false
                : (bool) preg_match('/\b' . preg_quote($alias, '/') . '\b/iu', $upper);
            if ($matched) {
                CeisaReference::ensureExists('negara', $iso2);
                return $iso2;
            }
        }

        // Cocokkan nama negara dari tabel CeisaReference ('China', 'Japan', 'Singapore', dll.)
        $matches = [];
        foreach ($negaraOpts as $iso2 => $countryName) {
            $cleanCountry = strtoupper(trim((string) preg_replace('/\s*\(.*?\)\s*/', '', (string) $countryName)));
            if ($cleanCountry !== '' && strlen($cleanCountry) >= 4 && preg_match('/\b' . preg_quote($cleanCountry, '/') . '\b/i', $upper)) {
                $matches[$iso2] = strlen($cleanCountry);
            }
        }

        if (!empty($matches)) {
            arsort($matches);
            return (string) array_key_first($matches);
        }

        // Fallback kota industri / pelabuhan utama pada blok alamat pengirim
        $cityMap = [
            'HANGZHOU' => 'CN', 'GUANGZHOU' => 'CN', 'SHANGHAI' => 'CN', 'NINGBO' => 'CN',
            'SHENZHEN' => 'CN', 'QINGDAO' => 'CN', 'XIAMEN' => 'CN', 'YIWU' => 'CN',
            'FOSHAN' => 'CN', 'DONGGUAN' => 'CN', 'SUZHOU' => 'CN', 'WENZHOU' => 'CN',
            'TIANJIN' => 'CN', 'DALIAN' => 'CN', 'BEIJING' => 'CN', 'ZHEJIANG' => 'CN',
            'GUANGDONG' => 'CN', 'JIANGSU' => 'CN', 'FUJIAN' => 'CN', 'SHANDONG' => 'CN',
            'TOKYO' => 'JP', 'OSAKA' => 'JP', 'YOKOHAMA' => 'JP', 'NAGOYA' => 'JP', 'KOBE' => 'JP',
            'SEOUL' => 'KR', 'BUSAN' => 'KR', 'INCHEON' => 'KR',
            'TAIPEI' => 'TW', 'TAICHUNG' => 'TW', 'KAOHSIUNG' => 'TW',
            'BANGKOK' => 'TH', 'LAEM CHABANG' => 'TH',
            'HO CHI MINH' => 'VN', 'HAIPHONG' => 'VN', 'HANOI' => 'VN',
            'PORT KLANG' => 'MY', 'KUALA LUMPUR' => 'MY', 'PENANG' => 'MY',
            'MUMBAI' => 'IN', 'NHAVA SHEVA' => 'IN', 'CHENNAI' => 'IN', 'NEW DELHI' => 'IN',
        ];
        foreach ($cityMap as $city => $iso2) {
            if (preg_match('/\b' . preg_quote($city, '/') . '\b/i', $upper)) {
                CeisaReference::ensureExists('negara', $iso2);
                return $iso2;
            }
        }

        return null;
    }

    public function matchShippingVendorFromText(string $text): ?ShippingVendor
    {
        return $this->detectShippingVendor($text, []);
    }

    /**
     * Deteksi Vendor Pelayaran / Maskapai secara dinamis dari tabel ShippingVendor.
     */
    protected function detectShippingVendor(string $text, array $fileNames): ?ShippingVendor
    {
        $vendors = ShippingVendor::where('is_active', true)->get();
        if ($vendors->isEmpty()) {
            return null;
        }

        $upper = strtoupper($text . ' ' . implode(' ', $fileNames));

        // 1. Prioritas utama: cocokan langsung kode atau nama ShippingVendor aktif di DB
        foreach ($vendors as $v) {
            $code = strtoupper(trim((string) $v->code));
            $name = strtoupper(trim((string) $v->name));
            if ($code !== '' && strlen($code) >= 2 && preg_match('/\b' . preg_quote($code, '/') . '\b/', $upper)) {
                return $v;
            }
            if ($name !== '' && strlen($name) >= 4 && str_contains($upper, $name)) {
                return $v;
            }
            $coreWords = array_values(array_filter(
                preg_split('/[\s\-\.,()]+/', $name) ?: [],
                fn ($w) => strlen($w) >= 4 && !in_array($w, ['LINE', 'LINES', 'SHIPPING', 'CONTAINER', 'CARGO', 'CORP', 'LTD'], true)
            ));
            if (!empty($coreWords) && preg_match('/\b' . preg_quote($coreWords[0], '/') . '\b/', $upper)) {
                return $v;
            }
        }

        // 2. Fallback SCAC prefix kontainer/BL standar ISO ke record DB vendor
        $scacAliases = [
            'EGSU' => 'EVERGREEN',
            'EGLV' => 'EVERGREEN',
            'WHLU' => 'WHL',
            'WAN HAI' => 'WHL',
            'MSKU' => 'MAERSK',
            'ONEY' => 'OCEAN NETWORK EXPRESS',
            'COSU' => 'COSCO',
            'SITU' => 'SITC',
            'CMAU' => 'CMA',
            'MSCU' => 'MSC',
        ];
        foreach ($scacAliases as $scac => $targetToken) {
            if (str_contains($upper, $scac)) {
                foreach ($vendors as $v) {
                    if (str_contains(strtoupper((string) $v->name), $targetToken) || str_contains(strtoupper((string) $v->code), $targetToken)) {
                        return $v;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Nomor B/L atau AWB (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectBlNumber(string $text, array $fileNames, ?ShippingVendor $vendor): ?string
    {
        if (preg_match('/BL#\s*([A-Z0-9\-\/]{6,25})/i', $text, $matches)) {
            return trim($matches[1]);
        }

        // Format Evergreen / liner B/L di header tabel atau terpisah kolom: "(25) B/L NO. ... \n EGLV \n 147601906067" atau "B/L NO. EGLV147601906067"
        if (preg_match('/\bB\/?L\s*NO\.?[\s:：#\-]+(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU)[A-Z0-9\-\/]{6,22}\b/i', $text, $matches)
            && preg_match('/\bB\/?L\s*NO\.?[\s:：#\-]+([A-Z]{4}[0-9]{7,18})\b/i', $text, $mFull)) {
            return strtoupper(trim($mFull[1]));
        }

        if (preg_match('/\b(?:MASTER\s+B\/?L|HOUSE\s+B\/?L|OCEAN\s+B\/?L|BILL\s+OF\s+LADING|MASTER\s+AWB|HOUSE\s+AWB|MAWB|HAWB|AIR\s+WAYBILL|SEA\s+WAYBILL|WAYBILL|NOMOR\s+B\/?L|NO\.?\s*B\/?L|KONOSEMEN|CONOSEMEN|B\/?L|AWB|提单号|提單號|运单号|B\/L番号|船荷証券番号|선하증권번호|KONNOSSEMENT[\-\s]*NR|FRACHTBRIEF|N°?\s*(?:DE\s+)?CONNAISSEMENT|CONOCIMIENTO)\s*(?:NO\.?|NUMBER|NR\.?|N°|号|番号|번호)?[\s:：#\-]+([A-Z0-9\-\/]{6,25})/iu', $text, $matches)) {
            $cand = trim($matches[1]);
            if (!preg_match('/^(?:DATE|OF|ISSUED|SHIPPED|NO|NUMBER|IS|TANGGAL|ORIGINAL|THREE|TWO|ONE)$/i', $cand)) {
                return $cand;
            }
        }

        // Kotak (25) B/L NO. dengan kolom horizontal di sebelahnya: ambil SCAC + nomor pada 1-3 baris berikutnya
        if (preg_match('/\(\d{1,2}\)\s*B\/?L\s*NO\.?[^\r\n]*\r?\n([^\r\n]*\r?\n[^\r\n]*)/i', $text, $boxM)) {
            $boxBlock = $boxM[1];
            if (preg_match('/\b(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU|OOLL|YMLU|ZIMU|HDMU|KMTC)\b[\s\S]{0,60}?\b([0-9]{8,16})\b/i', $boxBlock, $sm)) {
                return strtoupper($sm[1]) . $sm[2];
            }
        }

        // Kotak (5) Document No. di baris bawahnya (misal "147601906067")
        if (preg_match('/\(\d{1,2}\)\s*DOCUMENT\s+NO\.?[^\r\n]*(?:\r?\n\s*){1,3}([A-Z0-9\-]{8,22})\b/i', $text, $docNoM)) {
            $candDocNo = trim($docNoM[1]);
            if (!preg_match('/^(?:EXPORT|FORWARDING|REFERENCES|COMPLETE)$/i', $candDocNo)) {
                return $candDocNo;
            }
        }

        // Format Evergreen / liner SCAC prefix terpisah baris (contoh: "EGLV\n147601906067")
        if (preg_match('/\b(EGLV|COSU|MAEU|MSKU|WHLU|ONEY|CMAU|HLCU|SITU)\s*[\r\n]+\s*([0-9]{8,16})\b/i', $text, $matches)) {
            return strtoupper($matches[1]) . $matches[2];
        }

        foreach ($fileNames as $fn) {
            if (preg_match('/(?:BL|AWB|MAWB|HAWB)[_\-]([A-Z0-9\-]{5,22})/i', $fn, $matches)) {
                return trim($matches[1]);
            }
        }

        return null;
    }

    /**
     * Deteksi Tanggal B/L / AWB secara terpisah dari Tanggal Invoice (multi-bahasa).
     */
    protected function detectBlDate(string $text): ?string
    {
        if (preg_match('/(?:B\/?L\s+DATE|AWB\s+DATE|DATE\s+OF\s+ISSUE|ISSUED\s+DATE|SHIPPED\s+ON\s+BOARD(?:\s+DATE)?|LADEN\s+ON\s+BOARD|TANGGAL\s+B\/?L|TGL\.?\s*B\/?L|TANGGAL\s+TERBIT|签发日期|装船日期|発行日|船積日|발행일|선적일|AUSSTELLUNGSDATUM|DATE\s+D\'ÉMISSION|FECHA\s+DE\s+EMISIÓN)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $parsed = $this->parseFlexibleDate($m[1]);
            if ($parsed) {
                return $parsed;
            }
        }
        if (preg_match('/(?:GUANGZHOU|SHANGHAI|NINGBO|QINGDAO|SHENZHEN|TOKYO|YOKOHAMA|SINGAPORE|JAKARTA)[A-Z,\s]*([A-Z]{3}\.\s*\d{1,2},\s*\d{4})/i', $text, $m)) {
            return $this->parseFlexibleDate($m[1]);
        }

        return null;
    }

    /**
     * Parsing tanggal dari berbagai format dokumen ekspor-impor (termasuk format CJK YYYY年MM月DD日).
     */
    protected function parseFlexibleDate(?string $raw): ?string
    {
        $clean = trim((string) $raw);
        if ($clean === '') {
            return null;
        }
        // Format tanggal CJK/KR: "2026年11月28日" / "2026년 11월 28일"
        if (preg_match('/(\d{4})\s*[年년]\s*(\d{1,2})\s*[月월]\s*(\d{1,2})\s*[日일]?/u', $clean, $cjkM)) {
            return sprintf('%04d-%02d-%02d', (int) $cjkM[1], (int) $cjkM[2], (int) $cjkM[3]);
        }
        // Normalisasi nama bulan Indonesia -> Inggris
        $idMonths = [
            'JANUARI' => 'JANUARY', 'FEBRUARI' => 'FEBRUARY', 'MARET' => 'MARCH', 'MEI' => 'MAY',
            'JUNI' => 'JUNE', 'JULI' => 'JULY', 'AGUSTUS' => 'AUGUST', 'OKTOBER' => 'OCTOBER', 'DESEMBER' => 'DECEMBER',
        ];
        $clean = str_ireplace(array_keys($idMonths), array_values($idMonths), $clean);
        // Normalisasi "NOV.28,2026" atau "NOV. 07, 2026" -> "NOV 28, 2026"
        $clean = (string) preg_replace('/\b([A-Za-z]{3,9})\.\s*(\d{1,2}),\s*(\d{4})\b/', '$1 $2, $3', $clean);
        // Potong sisa teks setelah pola tanggal
        if (preg_match('/(\d{4}[-\/\.]\d{1,2}[-\/\.]\d{1,2}|\d{1,2}[-\/]\d{1,2}[-\/]\d{2,4}|\d{1,2}\s+[A-Za-z]{3,9}\s+\d{4}|[A-Za-z]{3,9}\s+\d{1,2},?\s*\d{4})/i', $clean, $m)) {
            $dateStr = str_replace(['/', '.'], '-', trim($m[1]));
            if (preg_match('/^\d{2}-\d{2}-\d{4}$/', $dateStr)) {
                try {
                    return Carbon::createFromFormat('d-m-Y', $dateStr)->format('Y-m-d');
                } catch (\Throwable) {
                }
            }
            try {
                return Carbon::parse($dateStr)->format('Y-m-d');
            } catch (\Throwable) {
                return null;
            }
        }

        return null;
    }

    /**
     * Deteksi Nomor & Tanggal Commercial Invoice (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES, IT).
     */
    protected function detectInvoiceHeader(string $text): array
    {
        $number = null;
        $date = null;

        if (preg_match('/(?:COMMERCIAL\s+INVOICE\s*(?:NO\.?|NUMBER)|PROFORMA\s+INVOICE\s*(?:NO\.?|NUMBER)|INVOICE\s*(?:NO\.?|NUMBER)|INV\.?\s*NO\.?|NOMOR\s+(?:INVOICE|FAKTUR)|NO\.?\s*(?:INVOICE|FAKTUR)|FAKTUR\s*NO\.?|发票号码|发票号|発票番号|請求書番号|송장번호|인보이스\s*번호|RECHNUNG(?:SNUMMER|\s*NR\.?)|FACTURE\s*N°?|FACTURA\s*N°?|FATTURA\s*N\.?)[\s:：#\-\|]+([A-Z0-9\-\/]{4,30})/iu', $text, $m)) {
            $cand = trim($m[1]);
            if (!preg_match('/^(?:DATE|TANGGAL|OF|NO)$/i', $cand)) {
                $number = $cand;
            }
        } elseif (preg_match('/(?:^|\n)\s*NO\.?[\s:：#\-]+([A-Z0-9\-\/]{5,25})/iu', $text, $m)) {
            $number = trim($m[1]);
        }

        if (preg_match('/(?:INVOICE\s+DATE|TANGGAL\s+(?:INVOICE|FAKTUR)|TGL\.?\s*(?:INVOICE|FAKTUR)|开票日期|发票日期|発行日|請求日|발행일|RECHNUNGSDATUM|DATE\s+DE\s+FACTURE|FECHA\s+DE\s+FACTURA)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $date = $this->parseFlexibleDate($m[1]);
        }
        if (!$date && preg_match('/\b(?:DATE|TANGGAL|TGL|FECHA|DATUM|日期|日付|날짜)[\s:：#\-]+([^\r\n]{6,32})/iu', $text, $m)) {
            $date = $this->parseFlexibleDate($m[1]);
        }

        return [
            'number' => $number,
            'date' => $date,
        ];
    }

    /**
     * Deteksi Nomor & Tanggal Packing List (mendukung dokumen P/L khusus maupun CIPL yang memakai Invoice No).
     *
     * @param  array{number: ?string, date: ?string}  $invoiceInfo
     * @return array{number: ?string, date: ?string}
     */
    protected function detectPackingListHeader(string $packingText, array $invoiceInfo = []): array
    {
        $number = null;
        $date = null;
        $trim = trim($packingText);

        if ($trim !== '') {
            if (preg_match('/(?:PACKING\s+LIST\s*(?:NO\.?|NUMBER)|P\/?L\s*(?:NO\.?|NUMBER)|P\.L\.?\s*NO\.?|NOMOR\s+PACKING\s+LIST|PACKING\s*NO\.?|装箱单号|梱包明細番号)[\s:：#\-]+([A-Z0-9\-\/]{4,30})/iu', $trim, $m)) {
                $cand = trim($m[1]);
                if (!preg_match('/^(?:DATE|TANGGAL|OF|NO)$/i', $cand)) {
                    $number = $cand;
                }
            }
            if (!$number) {
                $plInv = $this->detectInvoiceHeader($trim);
                if (!empty($plInv['number'])) {
                    $number = $plInv['number'];
                }
                if (!empty($plInv['date'])) {
                    $date = $plInv['date'];
                }
            } else {
                $plInv = $this->detectInvoiceHeader($trim);
                if (!empty($plInv['date'])) {
                    $date = $plInv['date'];
                }
            }
        }

        if (!$number && ($trim !== '' || !empty($invoiceInfo['number']))) {
            $number = $invoiceInfo['number'] ?? null;
        }
        if (!$date) {
            $date = $invoiceInfo['date'] ?? null;
        }

        return [
            'number' => $number,
            'date' => $date,
        ];
    }

    /**
     * Deteksi Kapal / Flight & Voyage (multi-bahasa: EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectVesselAndVoyage(string $text, ?ShippingVendor $vendor): array
    {
        $isNoiseOrClause = static function (string $cand): bool {
            $u = strtoupper(trim($cand));
            if ($u === '' || strlen($u) < 3) {
                return true;
            }
            if (preg_match('/^(?:PROVIDER|NO\.?(?:\s|$)|AND|NAME|\(\d+\)|COPY|NON[\-\s]*NEGOTIABLE|ORIGINAL|SURRENDERED|CLEAN\s+ON\s+BOARD|LADEN\s+ON\s+BOARD|PRE[\-\s]*CARRIAGE|PORT\s+OF(?:\s+(?:LOADING|DISCHARGE|RECEIPT|DELIVERY))?|PLACE\s+OF(?:\s+(?:RECEIPT|DELIVERY))?|ONWARD(?:\s+INLAND)?|EXPORT(?:\s+REFERENCES)?|BILL\s+OF\s+LADING|VOY(?:AGE)?\.?\s*(?:NO\.?)?)$/i', $u)) {
                return true;
            }
            if (preg_match('/^PROVIDER\b/i', $u)) {
                return true;
            }
            return (bool) preg_match('/\b(VESSEL\s+PROVIDER|AS\s+AGENT\s+FOR|DOING\s+BUSINESS\s+AS|CONTRACTED\s+SEPARATELY|APPARENT\s+GOOD\s+ORDER|RECEIVED\s+BY\s+THE|MERCHANTS?\s+ENTIRELY|TERMS\s+AND\s+CONDITIONS|FREIGHT\s+PREPAID|HEREBY\s+AGREE|SHIPPER\'?S?\s+LOAD|ONWARD\s+INLAND\s+ROUTING)\b/i', $u);
        };

        $stripWatermarkAndBoxPrefix = static function (string $raw): string {
            $s = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE|ORIGINAL)\b/i', ' ', $raw));
            $s = trim((string) preg_replace('/^\(\d+\)\s*/', '', $s));
            return trim((string) preg_replace('/\s+/', ' ', $s));
        };

        $line = null;
        $stripVesselPrefixOnLine = false;

        // 1. Cari berdasarkan label multi-bahasa (OCEAN VESSEL, VESSEL / VOY, NAMA KAPAL, 船名, 本船名, 선박명, NAVIRE, SCHIFFSNAME, BUQUE)
        // Catatan: hindari "CARRIER" telanjang maupun "Vessel Provider" di blok tanda tangan agen B/L
        $vesselLabelPattern = '/(?:OCEAN\s+VESSEL(?:\s*(?:NAME|VOY(?:AGE)?\.?\s*(?:NO\.?)?|\/\s*VOY(?:AGE)?\.?\s*(?:NO\.?)?))?|MOTHER\s+VESSEL|FEEDER\s+VESSEL|VESSEL(?!\s+PROVIDER\b)(?:\s*(?:NAME|VOY(?:AGE)?\.?\s*(?:NO\.?)?|\/\s*VOY(?:AGE)?\.?\s*(?:NO\.?)?))?|SHIP\s*VIA|CARRIER\s+NAME|FLIGHT\s*(?:NO\.?)?|NAMA\s+KAPAL|KAPAL\s*(?:\/\s*VOY)?|SARANA\s+PENGANGKUT|船名|本船名|本船|船名航次|선박명|선명|SCHIFFSNAME|NAVIRE|NOM\s+DU\s+NAVIRE|BUQUE)[\s:：#\/\.\-]+([^\r\n]+)/iu';
        if (preg_match_all($vesselLabelPattern, $text, $allMatches, PREG_OFFSET_CAPTURE)) {
            foreach ($allMatches[1] as $rawMatch) {
                $rawCand = trim((string) preg_replace('/\s*\([A-Z]?\d{1,2}[A-Z]?\)\s*.*$/i', '', $rawMatch[0]));
                $cand = trim((string) preg_replace('/^(?:VOY(?:AGE)?\.?\s*(?:NO\.?)?)\b[\s:：\.\-]*/i', '', $rawCand));
                $cand = $stripWatermarkAndBoxPrefix($cand);
                if (!$isNoiseOrClause($cand)) {
                    $line = $cand;
                    break;
                }
            }
        }

        // 1b. Jika label berada di baris sendiri dan nilai kapal berada 1-3 baris di bawahnya (layout box B/L)
        if (!$line) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $cnt = count($lines);
            for ($i = 0; $i < $cnt; $i++) {
                $cur = trim($lines[$i]);
                if (preg_match('/^(?:\(\d+\)\s*)?(?:OCEAN\s+VESSEL(?:\s+VOY\.?\s*NO\.?)?|VESSEL\s*(?:NAME|\/\s*VOY)?|NAMA\s+KAPAL|SARANA\s+PENGANGKUT|船名|本船名|선박명)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 3, $cnt - 1); $j++) {
                        $nextRaw = trim((string) preg_replace('/\s*\([A-Z]?\d{1,2}[A-Z]?\)\s*.*$/i', '', $lines[$j]));
                        $nextClean = $stripWatermarkAndBoxPrefix($nextRaw);
                        if ($nextClean === '' || $isNoiseOrClause($nextClean)) {
                            continue;
                        }
                        if (preg_match('/^(?:M\.?\s*V\.?\s+|K\.?\s*M\.?\s+)?[A-Z][A-Z0-9\s\.\-]{2,35}\s+(?:V\.?\d+[A-Z0-9\-]*|\d{3,5}[-\/]?[A-Z0-9]{1,5})$/i', $nextClean)) {
                            $line = $nextClean;
                            $stripVesselPrefixOnLine = true;
                            break 2;
                        }
                    }
                }
            }
        }

        // 2. Pola "M.V. EVER BEFIT 1219-083A ..." (sering ada di B/L Attachment atau LADEN ON BOARD)
        if (!$line && preg_match('/\b(?:M\.?\s*V\.?|K\.?\s*M\.?|M\.?\s*T\.?|S\.?\s*S\.?)\s+([A-Z][A-Z0-9\s\.\-]{3,42}?)(?=\s+(?:B\/L|VOY(?:AGE)?\.?\s*NO|PAGE|ATTACHED|COPY|NON[\-\s]*NEGOTIABLE)\b|\r|\n|$)/mi', $text, $matches)) {
            $candMv = $stripWatermarkAndBoxPrefix($matches[1]);
            if (!$isNoiseOrClause($candMv)) {
                $line = $candMv;
                $stripVesselPrefixOnLine = true;
            }
        }

        // 3. Pola Carrier ternama + Voyage
        if (!$line && preg_match('/\b((?:EVER|MAERSK|COSCO|WAN\s+HAI|SITC|CMA|MSC|OOCL|ONE|YANG\s+MING|HYUNDAI|HMM|HAPAG|ZIM|KMTC|PIL|SINOKOR|SAMUDERA|MERATUS|TANTO|SPIL|RCL|HEUNG[\-\s]?A)\s+[A-Z]{2,20}\s+(?:V\.?)?[0-9]{2,5}[-\/]?[A-Z0-9]*)\b/i', $text, $matches)) {
            $line = trim($matches[1]);
        }

        // 4. Pola generik baris B/L "<NAMA KAPAL> <VOYAGE>" (tanpa hardcoded nama pelayaran, opsional diikuti pelabuhan di sebelah kanan)
        if (!$line) {
            foreach (preg_split('/\r?\n/', $text) ?: [] as $rawVLine) {
                $cleanedLine = $stripWatermarkAndBoxPrefix($rawVLine);
                $cleanedLine = trim((string) preg_replace('/\s+(?:B\/L\s*NO\.?|PAGE\s*\d+|ATTACHED).*$/i', '', $cleanedLine));
                // Buang nama pelabuhan/negara yang menempel di sisi kanan kolom PDF (misal "EVER BEFIT 1219-083A NANSHA,CHINA")
                $cleanedLine = trim((string) preg_replace('/\s+[A-Z]{4,}(?:[\s,]+[A-Z]{4,})+$/i', '', $cleanedLine));
                $cleanedLine = trim((string) preg_replace('/\s+[A-Z]{4,},[A-Z]{3,}$/i', '', $cleanedLine));
                if (preg_match('/^(?:M\.?\s*V\.?\s+|K\.?\s*M\.?\s+)?([A-Z][A-Z0-9\s\.\-]{3,30}?)\s+(V\.?\d+[A-Z0-9\-]*|\d{3,5}[-\/][A-Z0-9]{1,5}|\d{3,4}[ENSW])$/', $cleanedLine, $gv)) {
                    $candShip = trim($gv[1]);
                    if (!$isNoiseOrClause($candShip) && !preg_match('/^(?:NO|TAX|KODE|ROOM|GRAHA|JL|JALAN|STREET|FLOOR|BLOCK|FORM|PAGE|PT|CV|CONTAINER|SEAL|BL|INV|AC|EGSU|EGLV|DATE|NOV|DEC|JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT)\b/i', $candShip) && !preg_match('/\d{4,}/', $candShip)) {
                        $line = $cleanedLine;
                        $stripVesselPrefixOnLine = true;
                        break;
                    }
                }
            }
        }

        if ($line) {
            if ($stripVesselPrefixOnLine) {
                $line = trim((string) preg_replace('/^(?:M\.?\s*V\.?|K\.?\s*M\.?|M\.?\s*T\.?|S\.?\s*S\.?)\s+/i', '', $line));
            }
            $line = trim((string) preg_replace('/\s+(?:B\/L\s*NO\.?|PAGE|ATTACHED).*$/i', '', $line));
            $line = trim((string) preg_replace('/\s+[A-Z]{4,},[A-Z]{3,}$/i', '', $line));
            $line = trim((string) preg_replace('/(\s+(?:V\.?[0-9A-Z\-]+|\d{3,5}[-\/]?[A-Z0-9]{1,5}))\s+(?:NANSHA|GUANGZHOU|SHANGHAI|NINGBO|QINGDAO|SHENZHEN|YANTIAN|SHEKOU|XIAMEN|JAKARTA|SURABAYA|SINGAPORE|TOKYO|BUSAN|HONG\s+KONG)(?:[,\.\s]+[A-Z]+)*$/i', '$1', $line));

            if (preg_match('/^(.+?)\s+(?:\/?\s*(?:VOY(?:AGE)?\.?\s*(?:NO\.?)?|航次|항차|FAHRT)[\s:：#\-]*)(.+)$/iu', $line, $vm)) {
                return [
                    'name' => trim($vm[1]),
                    'voyage' => trim($vm[2]),
                ];
            }
            if (preg_match('/^(.+?)\s+(V\.?[0-9A-Z\-]+|\d{3,5}[-\/]?[A-Z0-9]{1,5})$/i', $line, $vm)) {
                return [
                    'name' => trim($vm[1]),
                    'voyage' => trim($vm[2]),
                ];
            }
            $voyage = null;
            if (preg_match('/\b(?:VOYAGE\s*(?:NO\.?)?|VOY\.?\s*NO\.?|NO\.?\s*VOYAGE|PERJALANAN|航次|항차|FAHRT)[\s:：#\-]+([A-Z0-9\-\/\.]{2,20})/iu', $text, $voyM)) {
                $candVoy = trim($voyM[1]);
                if (preg_match('/\d/', $candVoy) && !preg_match('/^(?:NO|PORT|LOADING|PRE|OCEAN|CARRIAGE|\(\d+\))$/i', $candVoy)) {
                    $voyage = $candVoy;
                }
            }
            return [
                'name' => $line,
                'voyage' => $voyage,
            ];
        }

        return [
            'name' => null,
            'voyage' => null,
        ];
    }

    /**
     * Deteksi Kode Negara Bendera Kapal / Sarana Pengangkut (2 huruf ISO) hanya bila tertera eksplisit di dokumen.
     */
    protected function detectVesselFlag(string $text, ?ShippingVendor $vendor = null, ?string $vesselName = null, array $ports = [], bool $isExport = false): ?string
    {
        $negaraOpts = CeisaReference::options('negara');
        $isValidNegara = static fn (?string $iso): bool => $iso !== null && $iso !== '' && (empty($negaraOpts) || isset($negaraOpts[strtoupper($iso)]));

        if (preg_match('/\b(?:FLAG(?:\s+OF\s+(?:VESSEL|SHIP|REGISTRY))?|VESSEL\s+FLAG|SHIP\s+FLAG|NATIONALITY\s+OF\s+SHIP|PORT\s+OF\s+REGISTRY|BENDERA(?:\s+KAPAL)?|船籍|国籍|선적국)\s*[:：#\-\s]+([A-Za-z\p{L}\s\.]{2,40})/iu', $text, $fm)) {
            $resolved = $this->resolveCountryFromText($fm[1]);
            if ($isValidNegara($resolved)) {
                return strtoupper((string) $resolved);
            }
        }

        if (preg_match('/\b(?:FLYING\s+THE|UNDER\s+THE|VESSEL\s+REGISTERED\s+IN)\s+([A-Z\s\.]{2,35}?)(?:\s+FLAG|\b)/iu', $text, $fm)) {
            $resolved = $this->resolveCountryFromText($fm[1]);
            if ($isValidNegara($resolved)) {
                return strtoupper((string) $resolved);
            }
        }

        // Tangkap kode bendera dalam tanda kurung tepat di samping nama kapal (contoh: "MV EVER BEFIT (SG)" atau "EVER BEFIT [PA]")
        if ($vesselName) {
            if (preg_match('/[\(\[]([A-Z]{2})[\)\]]/', $vesselName, $vInlineM)) {
                $candIso = strtoupper($vInlineM[1]);
                if ($isValidNegara($candIso)) {
                    return $candIso;
                }
            }
            $baseVessel = trim((string) preg_replace('/[\(\[][^)\]]*[\)\]]/', '', $vesselName));
            $vEsc = preg_quote($baseVessel, '/');
            if ($vEsc !== '' && preg_match('/\b' . $vEsc . '\s*(?:[0-9A-Z\-\/]+\s*)?[\(\[]([A-Z]{2})[\)\]]/i', $text, $vm)) {
                $candIso = strtoupper($vm[1]);
                if ($isValidNegara($candIso)) {
                    return $candIso;
                }
            }
        }

        return null;
    }

    /**
     * Peta kota/pelabuhan utama dunia (EN, ID, ZH, JA, KO, EU, US, ASEAN) ke UN/LOCODE 5-karakter standar CEISA.
     *
     * @return array<string, string>
     */
    protected function getMajorPortKeywordMap(): array
    {
        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $nanshaCode = isset($pelabuhanOpts['CNNSA']) && !isset($pelabuhanOpts['CNNSH']) ? 'CNNSA' : 'CNNSH';

        return [
            'NANSHA' => $nanshaCode,
            '南沙' => $nanshaCode,
            'GUANGZHOU' => 'CNCAN',
            '广州' => 'CNCAN',
            'HUANGPU' => 'CNCAN',
            'YANTIAN' => 'CNYTN',
            '盐田' => 'CNYTN',
            'SHEKOU' => isset($pelabuhanOpts['CNSHK']) ? 'CNSHK' : 'CNSZX',
            '蛇口' => isset($pelabuhanOpts['CNSHK']) ? 'CNSHK' : 'CNSZX',
            'SHENZHEN' => isset($pelabuhanOpts['CNSZX']) ? 'CNSZX' : 'CNYTN',
            '深圳' => isset($pelabuhanOpts['CNSZX']) ? 'CNSZX' : 'CNYTN',
            'SHANGHAI' => 'CNSHA',
            '上海' => 'CNSHA',
            'NINGBO' => 'CNNGB',
            '宁波' => 'CNNGB',
            'QINGDAO' => 'CNTAO',
            '青岛' => 'CNTAO',
            'XIAMEN' => 'CNXMN',
            '厦门' => 'CNXMN',
            'TIANJIN' => 'CNTXG',
            'XINGANG' => 'CNTXG',
            '天津' => 'CNTXG',
            'DALIAN' => isset($pelabuhanOpts['CNDLC']) ? 'CNDLC' : 'CNTXG',
            'HONG KONG' => 'HKHKG',
            'HONGKONG' => 'HKHKG',
            '香港' => 'HKHKG',
            'SINGAPORE' => 'SGSIN',
            '新加坡' => 'SGSIN',
            'JURONG' => isset($pelabuhanOpts['SGJUR']) ? 'SGJUR' : 'SGSIN',
            'PORT KLANG' => 'MYPKG',
            'PELABUHAN KLANG' => 'MYPKG',
            'TANJUNG PELEPAS' => 'MYTPP',
            'BUSAN' => 'KRPUS',
            'PUSAN' => 'KRPUS',
            '부산' => 'KRPUS',
            'INCHEON' => isset($pelabuhanOpts['KRINC']) ? 'KRINC' : 'KRPUS',
            '인천' => isset($pelabuhanOpts['KRINC']) ? 'KRINC' : 'KRPUS',
            'TOKYO' => 'JPTYO',
            '東京' => 'JPTYO',
            'YOKOHAMA' => 'JPYOK',
            '横浜' => 'JPYOK',
            'OSAKA' => 'JPOSA',
            '大阪' => 'JPOSA',
            'KOBE' => isset($pelabuhanOpts['JPKOB']) ? 'JPKOB' : 'JPUKB',
            '神戸' => isset($pelabuhanOpts['JPKOB']) ? 'JPKOB' : 'JPUKB',
            'NAGOYA' => isset($pelabuhanOpts['JPNGO']) ? 'JPNGO' : 'JPYOK',
            'KAOHSIUNG' => 'TWKHH',
            '高雄' => 'TWKHH',
            'KEELUNG' => isset($pelabuhanOpts['TWKEL']) ? 'TWKEL' : 'TWKHH',
            'TAICHUNG' => isset($pelabuhanOpts['TWTXG']) ? 'TWTXG' : 'TWKHH',
            'HO CHI MINH' => 'VNSGN',
            'CAT LAI' => 'VNSGN',
            'HAIPHONG' => isset($pelabuhanOpts['VNHPH']) ? 'VNHPH' : 'VNSGN',
            'LAEM CHABANG' => 'THLCH',
            'BANGKOK' => 'THBKK',
            'NHAVA SHEVA' => 'INNSA',
            'JNPT' => 'INNSA',
            'MUMBAI' => 'INNSA',
            'JEBEL ALI' => 'AEJEA',
            'DUBAI' => 'AEJEA',
            'ROTTERDAM' => 'NLRTM',
            'HAMBURG' => 'DEHAM',
            'ANTWERP' => 'BEANR',
            'FELIXSTOWE' => 'GBFXT',
            'LOS ANGELES' => 'USLAX',
            'LONG BEACH' => 'USLGB',
            'NEW YORK' => 'USNYC',
            'SYDNEY' => 'AUSYD',
            'MELBOURNE' => 'AUMEL',
            'TANJUNG PRIOK' => 'IDTPP',
            'JAKARTA' => 'IDTPP',
            'SOEKARNO-HATTA' => 'IDCGK',
            'TANJUNG PERAK' => 'IDSUB',
            'SURABAYA' => 'IDSUB',
            'TANJUNG EMAS' => 'IDSRG',
            'SEMARANG' => 'IDSRG',
            'BELAWAN' => 'IDBLW',
            'MEDAN' => 'IDBLW',
            'BATU AMPAR' => 'IDBTH',
            'BATAM' => 'IDBTH',
            'MAKASSAR' => 'IDMAK',
            'PANJANG' => 'IDPNJ',
            'BALIKPAPAN' => 'IDBPN',
            'BITUNG' => 'IDBIT',
        ];
    }

    /**
     * Resolusi pelabuhan ke UN/LOCODE 5-karakter standar CEISA dari tabel CeisaReference 'pelabuhan'.
     * Jika pelabuhan dari PDF belum ada di sistem, otomatis dibuatkan & disimpan ke CeisaReference.
     *
     * @return array{code:?string,name:?string}
     */
    protected function resolvePortFromReference(?string $rawText, ?bool $isLocalHint = null): array
    {
        $clean = trim((string) $rawText);
        if ($clean === '') {
            return ['code' => null, 'name' => null];
        }

        // Bersihkan prefiks nomor kotak B/L & label noise (mis. "(15) PORT OF LOADING: QINZHOU, CHINA")
        $clean = trim((string) preg_replace('/^(?:\(\d+\)\s*)+/', '', $clean));
        $clean = trim((string) preg_replace('/^(?:PORT\s+OF\s+(?:LOADING|DISCHARGE)|FINAL\s+DESTINATION|PLACE\s+OF\s+DELIVERY|PELABUHAN\s+(?:MUAT|BONGKAR|TUJUAN))[\s:：#\-]*/iu', '', $clean));
        $clean = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE|CY\/CY|FCL\/FCL|LCL\/LCL)\b/i', '', $clean));
        $clean = trim((string) preg_replace('/\s+/', ' ', $clean), " \t\n\r\0\x0B,;:-");

        if ($clean === '') {
            return ['code' => null, 'name' => null];
        }

        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $upper = strtoupper($clean);

        $formatDisplayName = function (string $txt): string {
            $t = trim((string) preg_replace('/\s+/', ' ', $txt));
            $t = str_replace(',', ', ', $t);
            $t = trim((string) preg_replace('/\s*,\s*/', ', ', $t));
            return mb_convert_case(mb_strtolower($t, 'UTF-8'), MB_CASE_TITLE, 'UTF-8');
        };

        $nonPortFiveLetterWords = [
            'CHINA', 'JAPAN', 'KOREA', 'INDIA', 'ITALY', 'SPAIN', 'QATAR', 'CHILE', 'EGYPT',
            'CARGO', 'TOTAL', 'PLACE', 'PORTS', 'GOODS', 'TRADE', 'OCEAN', 'LINES', 'TERMS',
            'ORDER', 'FINAL', 'BOARD', 'GROSS', 'WORLD', 'NORTH', 'SOUTH', 'SHANG', 'FIRST',
            'OTHER', 'SHALL', 'UNDER', 'LOCAL', 'WATER', 'STATE', 'TRANS', 'VESEL', 'EMPTY',
        ];

        // 1. Cek apakah ada UN/LOCODE 5 karakter yang SUDAH dikenal di database CeisaReference (misal CNCAN, IDTPP, CNFOC)
        if (preg_match_all('/\b([A-Z]{5})\b/', $upper, $codeMatches)) {
            foreach ($codeMatches[1] as $candCode) {
                if (isset($pelabuhanOpts[$candCode])) {
                    return ['code' => $candCode, 'name' => $pelabuhanOpts[$candCode]];
                }
            }
        }

        // 2. Prioritaskan pelabuhan laut Jakarta Tanjung Priok ('IDTPP') dibanding 'IDJKT' saat menyebut 'JAKARTA'
        if (str_contains($upper, 'JAKARTA') && !str_contains($upper, 'CGK') && !str_contains($upper, 'SOEKARNO')) {
            $name = $pelabuhanOpts['IDTPP'] ?? 'Tanjung Priok, Jakarta';
            CeisaReference::ensureExists('pelabuhan', 'IDTPP', $name);
            return ['code' => 'IDTPP', 'name' => $name];
        }

        // 3. Peta keyword pelabuhan global utama (tambahkan ke DB bila kode belum ada di ceisa_references)
        foreach ($this->getMajorPortKeywordMap() as $kw => $portCode) {
            if (str_contains($upper, $kw)) {
                $name = $pelabuhanOpts[$portCode] ?? $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $portCode, $name);
                return ['code' => $portCode, 'name' => $name];
            }
        }

        foreach ($pelabuhanOpts as $code => $portLabel) {
            $cleanLabel = strtoupper(preg_replace('/\s*\(.*?\)\s*/', '', (string) $portLabel));
            $parts = preg_split('/[,\/\-]+/', $cleanLabel) ?: [];
            foreach ($parts as $part) {
                $token = trim($part);
                if (strlen($token) >= 4 && !in_array($token, ['CHINA', 'JAPAN', 'INDONESIA', 'SINGAPORE', 'MALAYSIA', 'USA', 'THAILAND', 'VIETNAM', 'INDIA', 'PORT', 'CODE ALT'], true)) {
                    if (str_contains($upper, $token)) {
                        return ['code' => $code, 'name' => $portLabel];
                    }
                }
            }
        }

        // 4. Jika label eksplisit masih diawali UN/LOCODE 5 karakter baru (tidak diikuti koma nama negara seperti "TOKYO, JAPAN" / bukan kata alamat)
        $isAddressOrEntityNoise = (bool) preg_match('/\b(?:BUILDING|FLOOR|FLOORS|PLAZA|TOWER|JALAN|JL|STREET|ST|ROAD|RD|AVENUE|AVE|SUITE|ROOM|OFFICE|AGENCY|LIMITED|LTD|CORP|INC|COMPANY|PT|CV|NPWP|TEL|FAX|EMAIL|WWW|HTTP|BANK|BRANCH)\b/i', $upper);
        if (
            !$isAddressOrEntityNoise
            && preg_match('/^\s*([A-Z]{2}[A-Z0-9]{3})(?:\s+(?:[A-Z]|$)|$)/', $upper, $m)
            && !in_array($m[1], $nonPortFiveLetterWords, true)
            && !str_contains($upper, $m[1] . ',')
        ) {
            $prefix2 = substr($m[1], 0, 2);
            $negaraOpts = CeisaReference::options('negara');
            if (preg_match('/\d/', $m[1]) || isset($negaraOpts[$prefix2])) {
                $display = $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $m[1], $display);
                return ['code' => $m[1], 'name' => $display];
            }
        }

        // 5. Pelabuhan baru dari PDF yang belum terdaftar di database maupun kamus -> buat kode UN/LOCODE deterministik & daftarkan otomatis
        if (
            !$isAddressOrEntityNoise
            && strlen($clean) <= 75
            && preg_match('/[A-Z]{3,}/', $upper)
            && !preg_match('/[A-Z]{3}[UJZ]\s*\d{6}/', $upper)
            && !preg_match('/\b(?:TO\s+ORDER|AS\s+ARRANGED|SAME\s+AS|CONSIGNEE|SHIPPER|NOTIFY|UNKNOWN|TBN|NONE|VESSEL|VOYAGE|BILL\s+OF\s+LADING|PREPAID|COLLECT|FREIGHT|WEIGHT|MEASUREMENT|PACKAGES|CONTAINER|SEAL|MARKS|DESCRIPTION|JAN|FEB|MAR|APR|MAY|JUN|JUL|AUG|SEP|OCT|NOV|DEC|KG|KGS|MT|USD|CNY|RMB|CBM|FOB|CIF|CFR)\b/i', $upper)
            && !preg_match('/^\d+/', $upper)
        ) {
            $countryIso = $this->resolveCountryFromText($clean);
            if ($countryIso === null && $isLocalHint === true) {
                $countryIso = 'ID';
            }
            $prefix = ($countryIso && preg_match('/^[A-Z]{2}$/', $countryIso)) ? $countryIso : 'ZZ';

            $cityPart = preg_split('/[,\/\(\)]+/', $upper)[0] ?? $upper;
            $cityPart = trim((string) preg_replace('/\b(?:PORT|SEAPORT|HARBOUR|HARBOR|AIRPORT|TERMINAL|PT|CITY|PELABUHAN|BANDARA)\b/i', '', $cityPart));
            $cityLetters = preg_replace('/[^A-Z]/', '', $cityPart) ?? '';
            if (strlen($cityLetters) >= 3) {
                $consonants = preg_replace('/[AEIOU]/', '', substr($cityLetters, 1)) ?? '';
                $city3 = strtoupper(substr($cityLetters[0] . $consonants . substr($cityLetters, 1), 0, 3));
                $candCode = $prefix . str_pad($city3, 3, 'X');
                if (isset($pelabuhanOpts[$candCode])) {
                    $alt3 = strtoupper(substr($cityLetters, 0, 3));
                    $candAlt = $prefix . str_pad($alt3, 3, 'X');
                    if (!isset($pelabuhanOpts[$candAlt])) {
                        $candCode = $candAlt;
                    } else {
                        for ($ch = ord('A'); $ch <= ord('Z'); $ch++) {
                            $try = $prefix . substr($city3, 0, 2) . chr($ch);
                            if (!isset($pelabuhanOpts[$try])) {
                                $candCode = $try;
                                break;
                            }
                        }
                    }
                }
                $display = $formatDisplayName($clean);
                CeisaReference::ensureExists('pelabuhan', $candCode, $display);
                return ['code' => $candCode, 'name' => $display];
            }
        }

        return ['code' => null, 'name' => $clean];
    }

    /**
     * Pemetaan dinamis Pelabuhan Indonesia ke Kantor Pabean DJBC 6-digit dari CeisaReference.
     */
    protected function resolveKantorByPort(?string $portCode): ?string
    {
        $port = strtoupper(trim((string) $portCode));
        if ($port === '' || !str_starts_with($port, 'ID')) {
            return null;
        }

        $kantorOpts = CeisaReference::options('kantor_pabean');
        $pelabuhanOpts = CeisaReference::options('pelabuhan');
        $portLabel = strtoupper((string) ($pelabuhanOpts[$port] ?? ''));

        $cityHints = [
            'IDTPP' => ['TANJUNG PRIOK', '040300'],
            'IDJKT' => ['TANJUNG PRIOK', '040300'],
            'IDMRD' => ['MARUNDA', '160200'],
            'IDCGK' => ['SOEKARNO-HATTA', '050100'],
            'IDSUB' => ['TANJUNG PERAK', '070100'],
            'IDSRG' => ['TANJUNG EMAS', '060100'],
            'IDTES' => ['TANJUNG EMAS', '060100'],
            'IDBLW' => ['BELAWAN', '010700'],
            'IDBTH' => ['BATAM', '020400'],
            'IDBPD' => ['BATAM', '020400'],
            'IDSAM' => ['SAMARINDA', '100500'],
            'IDBPN' => ['BALIKPAPAN', '100300'],
            'IDBDJ' => ['BANJARMASIN', '100100'],
            'IDMAK' => ['MAKASSAR', '110100'],
            'IDDPS' => ['NGURAH RAI', '080100'],
            'IDBEN' => ['NGURAH RAI', '080100'],
            'IDPNK' => ['PONTIANAK', '090100'],
            'IDPLM' => ['PALEMBANG', '030100'],
            'IDPNJ' => ['BANDAR LAMPUNG', '030700'],
            'IDDUM' => ['DUMAI', '020900'],
            'IDBIT' => ['BITUNG', '111100'],
        ];

        $hint = $cityHints[$port] ?? null;
        if ($hint) {
            if (!empty($kantorOpts)) {
                foreach ($kantorOpts as $kCode => $kName) {
                    if (str_contains(strtoupper((string) $kName), $hint[0])) {
                        return $kCode;
                    }
                }
            }
            return $hint[1];
        }

        if ($portLabel !== '' && !empty($kantorOpts)) {
            $cityToken = trim((string) strtok($portLabel, ','));
            if (strlen($cityToken) >= 4) {
                foreach ($kantorOpts as $kCode => $kName) {
                    if (str_contains(strtoupper((string) $kName), $cityToken)) {
                        return $kCode;
                    }
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Pelabuhan Muat, Bongkar, & Kantor Pabean standar UN/LOCODE CEISA.
     */
    protected function detectPorts(string $text, bool $isExport): array
    {
        $pol = null;
        $polCode = null;
        $pod = null;
        $podCode = null;
        $delivery = null;

        $isBoxNoise = fn (string $v): bool => (bool) preg_match(
            '/^(?:\(\d+\)|ONWARD\s+INLAND|PLACE\s+OF\s+DELIVERY|FINAL\s+DESTINATION|PRE\-?CARRIAGE|EXPORT\s+REFERENCES|FREIGHT\s*&?\s*CHARGES|PORT\s+OF\s+|MERCHANTS?\s+ENTIRELY|COPY|NON[\-\s]*NEGOTIABLE|MEGA\s+PLAZA|SHIPPING\s+AGENCY|BUILDING|JL\.?\s)/i',
            trim($v)
        );

        // Gunakan \bPOL\b / \bPOD\b agar tidak salah menangkap kata seperti POLICY / TRIPOD, dan periksa semua kemunculan
        if (preg_match_all('/(?:PORT\s+OF\s+LOADING|\bPOL\b|AIRPORT\s+OF\s+DEPARTURE|PELABUHAN\s+MUAT|PORT\s+D\'EMBARQUEMENT|PUERTO\s+DE\s+CARGA|VERLADEHAFEN|装运港|装货港|起运港|積出港|선적항)[ \t:：#\-]+([^\r\n]+)/iu', $text, $polMatches)) {
            foreach ($polMatches[1] as $rawCand) {
                $rawPol = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $rawCand));
                if ($rawPol === '' || $isBoxNoise($rawPol)) {
                    continue;
                }
                $resolved = $this->resolvePortFromReference($rawPol, $isExport);
                if ($resolved['code']) {
                    $polCode = $resolved['code'];
                    $pol = $polCode;
                    break;
                } elseif (!$pol) {
                    $pol = Str::limit($rawPol, 50, '');
                }
            }
        }

        if (preg_match_all('/(?:PORT\s+OF\s+DISCHARGE|\bPOD\b|AIRPORT\s+OF\s+DESTINATION|FINAL\s+DESTINATION|PELABUHAN\s+(?:BONGKAR|TUJUAN)|PORT\s+DE\s+DÉCHARGEMENT|PUERTO\s+DE\s+DESCARGA|LÖSCHHAFEN|卸货港|目的港|到着港|揚地|양하항|도착항)[ \t:：#\-]+([^\r\n]+)/iu', $text, $podMatches)) {
            foreach ($podMatches[1] as $rawCand) {
                $rawPod = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $rawCand));
                if ($rawPod === '' || $isBoxNoise($rawPod)) {
                    continue;
                }
                $resolved = $this->resolvePortFromReference($rawPod, !$isExport);
                if ($resolved['code']) {
                    $podCode = $resolved['code'];
                    $pod = $podCode;
                    break;
                } elseif (!$pod) {
                    $pod = Str::limit($rawPod, 50, '');
                }
            }
        }

        // Lookahead 1-2 baris di bawah label B/L box "(15) Port of Loading" atau "(16)/(17) Port of Discharge"
        if (!$polCode || !$podCode) {
            $lines = preg_split('/\r?\n/', $text) ?: [];
            $cnt = count($lines);
            for ($i = 0; $i < $cnt; $i++) {
                $cur = trim($lines[$i]);
                if (!$polCode && preg_match('/^(?:\(\d+\)\s*)?(?:PORT\s+OF\s+LOADING|PELABUHAN\s+MUAT|装运港|起运港|선적항)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 2, $cnt - 1); $j++) {
                        $candLine = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $lines[$j]));
                        if ($candLine === '' || $isBoxNoise($candLine)) {
                            continue;
                        }
                        $resolved = $this->resolvePortFromReference($candLine, $isExport);
                        if ($resolved['code']) {
                            $polCode = $resolved['code'];
                            $pol = $polCode;
                            break;
                        }
                    }
                }
                if (!$podCode && preg_match('/^(?:\(\d+\)\s*)?(?:PORT\s+OF\s+DISCHARGE|PELABUHAN\s+(?:BONGKAR|TUJUAN)|卸货港|目的港|양하항)\b/iu', $cur)) {
                    for ($j = $i + 1; $j <= min($i + 2, $cnt - 1); $j++) {
                        $candLine = trim((string) preg_replace('/\b(?:COPY|NON[\-\s]*NEGOTIABLE)\b/i', '', $lines[$j]));
                        if ($candLine === '' || $isBoxNoise($candLine)) {
                            continue;
                        }
                        $resolved = $this->resolvePortFromReference($candLine, !$isExport);
                        if ($resolved['code']) {
                            $podCode = $resolved['code'];
                            $pod = $podCode;
                            break;
                        }
                    }
                }
            }
        }

        if (preg_match('/(?:PLACE\s+OF\s+DELIVERY|DELIVERY\s+PLACE|TEMPAT\s+PENYERAHAN|交货地|受渡地|인도지)[ \t:：#\-]+([^\r\n]+)/iu', $text, $m)) {
            $rawDel = trim($m[1]);
            if (!$isBoxNoise($rawDel)) {
                $delivery = Str::limit($rawDel, 100, '');
            }
        }

        // Cek pola rute eksplisit (misal Form E Box 3: "FROM NANSHA, CHINA TO JAKARTA, INDONESIA")
        if ((!$polCode || !$podCode) && preg_match('/\bFROM\s+([A-Z\s,\-\.]{3,45}?)\s+TO\s+([A-Z\s,\-\.]{3,45}?)(?:\s+BY\s+(?:SEA|AIR|VESSEL|TRUCK)|\r|\n|$)/i', $text, $routeM)) {
            if (!$polCode) {
                $rPol = $this->resolvePortFromReference($routeM[1], $isExport);
                if ($rPol['code']) {
                    $polCode = $rPol['code'];
                    $pol = $polCode;
                }
            }
            if (!$podCode) {
                $rPod = $this->resolvePortFromReference($routeM[2], !$isExport);
                if ($rPod['code']) {
                    $podCode = $rPod['code'];
                    $pod = $podCode;
                }
            }
        }

        // Jika header tidak menyebut POL/POD secara eksplisit, cocokkan dari kamus pelabuhan utama & CeisaReference (bersihkan baris Prepaid/Issue/Office agar tidak bocor)
        if (!$polCode || !$podCode) {
            $cleanedForPort = (string) preg_replace([
                '/(?:OCEAN\s+)?FREIGHT\s+PREPAID\s+AT[^\r\n]*/iu',
                '/\(\d+\)\s*PREPAID\s+AT\s*[\r\n]+[^\r\n]*/iu',
                '/PREPAID\s+AT[\s:]+[^\r\n]*/iu',
                '/PLACE\s+OF\s+B\(?S?\)?\/L\s+ISSUE[^\r\n]*/iu',
                '/SHIPPING\s+AGENCY[^\r\n]*/iu',
                '/MEGA\s+PLAZA\s+BUILDING[^\r\n]*/iu',
            ], ' ', $text);
            $upper = mb_strtoupper($cleanedForPort, 'UTF-8');
            foreach ($this->getMajorPortKeywordMap() as $kw => $portCode) {
                if (!str_contains($upper, $kw)) {
                    continue;
                }
                $isIdPort = str_starts_with($portCode, 'ID');
                if ($isExport) {
                    if ($isIdPort && !$polCode) {
                        $polCode = $portCode;
                        $pol = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    } elseif (!$isIdPort && !$podCode) {
                        $podCode = $portCode;
                        $pod = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    }
                } else {
                    if (!$isIdPort && !$polCode) {
                        $polCode = $portCode;
                        $pol = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    } elseif ($isIdPort && !$podCode) {
                        $podCode = $portCode;
                        $pod = $portCode;
                        CeisaReference::ensureExists('pelabuhan', $portCode, ucwords(strtolower($kw)));
                    }
                }
            }

            $pelabuhanOpts = CeisaReference::options('pelabuhan');
            foreach ($pelabuhanOpts as $code => $label) {
                $isIdPort = str_starts_with($code, 'ID');
                $matched = str_contains($upper, $code);
                if (!$matched) {
                    $primaryCity = strtoupper(trim((string) strtok(preg_replace('/\s*\(.*?\)\s*/', '', (string) $label), ',')));
                    if (strlen($primaryCity) >= 5 && str_contains($upper, $primaryCity)) {
                        $matched = true;
                    }
                }
                if (!$matched) {
                    continue;
                }

                if ($isExport) {
                    if ($isIdPort && !$polCode) {
                        $polCode = $code;
                        $pol = $code;
                    } elseif (!$isIdPort && !$podCode) {
                        $podCode = $code;
                        $pod = $code;
                    }
                } else {
                    if (!$isIdPort && !$polCode) {
                        $polCode = $code;
                        $pol = $code;
                    } elseif ($isIdPort && !$podCode) {
                        $podCode = $code;
                        $pod = $code;
                    }
                }
            }
        }

        $localIdPort = $isExport ? $polCode : $podCode;
        $kodeKantor = $this->resolveKantorByPort($localIdPort);

        return [
            'pol' => $pol,
            'pol_code' => $polCode,
            'pod' => $pod,
            'pod_code' => $podCode,
            'kode_kantor' => $kodeKantor,
            'pod_delivery' => $delivery,
        ];
    }

    /**
     * Deteksi Kode Cara Pengangkutan CEISA ('1' Laut, '4' Udara).
     */
    protected function detectTransportMode(string $text, array $fileNames, array $ports, ?string $blNumber): string
    {
        $upper = strtoupper($text . ' ' . implode(' ', $fileNames) . ' ' . ($blNumber ?? ''));
        $airPorts = ['IDCGK', 'IDDPS', 'SOEKARNO-HATTA', 'SOETTA', 'NGURAH RAI'];
        $pol = strtoupper((string) ($ports['pol_code'] ?? $ports['pol'] ?? ''));
        $pod = strtoupper((string) ($ports['pod_code'] ?? $ports['pod'] ?? ''));

        if (
            preg_match('/\b(MAWB|HAWB|AWB|AIR\s+WAYBILL|AIRFREIGHT|FLIGHT\s+NO)\b/i', $upper)
            || in_array($pol, $airPorts, true)
            || in_array($pod, $airPorts, true)
        ) {
            return '4';
        }

        return '1';
    }

    /**
     * Ekstrak detail kontainer terstruktur (nomor, ukuran, jenis, tipe) untuk BC 2.0 & BC 3.0.
     *
     * @param  array<int, string>  $containerNumbers
     * @return array<int, array<string, string>>
     */
    protected function buildContainerDetails(array $containerNumbers, string $text): array
    {
        $upper = strtoupper($text);
        $defaultSize = '40';
        $defaultType = '8'; // HC
        $defaultJenis = preg_match('/\b(?:LCL\/LCL|LCL|CFS\/CFS)\b/', $upper) ? 'L' : 'F';

        if (preg_match('/\b20\s*(?:FT|\'|GP|DC|DV|DRY)\b/', $upper)) {
            $defaultSize = '20';
            $defaultType = '1';
        } elseif (preg_match('/\b45\s*(?:FT|\'|HC|HQ|H)\b/', $upper)) {
            $defaultSize = '45';
            $defaultType = '8';
        } elseif (preg_match('/\b40\s*(?:FT|\'|GP|DC|DV|DRY)\b/', $upper) && !preg_match('/\b40\s*(?:H|HC|HQ|HIGH|HI-CUBE)\b/', $upper)) {
            $defaultSize = '40';
            $defaultType = '1';
        } elseif (preg_match('/\b40\s*(?:RF|RH|REEFER)\b/', $upper)) {
            $defaultSize = '40';
            $defaultType = '4';
        }

        $rows = [];
        foreach (array_values($containerNumbers) as $idx => $num) {
            $size = $defaultSize;
            $type = $defaultType;
            if (preg_match('/' . preg_quote($num, '/') . '[^\r\n]{0,40}?\b(20|40|45)\s*(?:\'?\s*(GP|DC|DV|HC|HQ|H|RF|RH|OT|FR|TK))?\b/i', $upper, $cm)) {
                $size = $cm[1];
                $suf = strtoupper((string) ($cm[2] ?? ''));
                $type = match (true) {
                    in_array($suf, ['H', 'HC', 'HQ'], true) => '8',
                    in_array($suf, ['RF', 'RH'], true) => '4',
                    $suf === 'OT' => '3',
                    $suf === 'FR' => '4',
                    $suf === 'TK' => '5',
                    default => '1',
                };
            }
            $rows[] = [
                'seri' => $idx + 1,
                'nomor' => $num,
                'ukuran' => $size,
                'jenis' => $defaultJenis,
                'tipe' => $type,
            ];
        }

        return $rows;
    }

    /**
     * Normalisasi kode jenis kemasan ke standar CEISA 2-huruf dari CeisaReference 'kemasan'.
     */
    public function normalizeKemasanCode(?string $raw): string
    {
        $val = strtoupper(trim((string) $raw));
        if ($val === '') {
            return 'PK';
        }

        $aliasMap = [
            'CTN' => 'CT',
            'CTNS' => 'CT',
            'CARTON' => 'CT',
            'CARTONS' => 'CT',
            'PKG' => 'PK',
            'PKGS' => 'PK',
            'PACKAGE' => 'PK',
            'PACKAGES' => 'PK',
            'PLT' => 'PX',
            'PALLET' => 'PX',
            'PALLETS' => 'PX',
            'BOX' => 'BX',
            'BOXES' => 'BX',
            'BAG' => 'BG',
            'BAGS' => 'BG',
            'DRUM' => 'DR',
            'DRUMS' => 'DR',
            'CASE' => 'CS',
            'CASES' => 'CS',
            'CRATE' => 'CR',
            'CRATES' => 'CR',
            'ROLL' => 'RL',
            'REEL' => 'RL',
            'PCS' => 'PK',
            'TANK' => 'TK',
            'TANKS' => 'TK',
            'CYLINDER' => 'CY',
            'CYLINDERS' => 'CY',
            'BUNDLE' => 'BE',
            'BUNDLES' => 'BE',
            'BALE' => 'BL',
            'BALES' => 'BL',
            'COIL' => 'CL',
            'COILS' => 'CL',
            'SHEET' => 'ST',
            'SHEETS' => 'ST',
            'SACK' => 'SK',
            'SACKS' => 'SK',
            'PAIL' => 'PL',
            'PAILS' => 'PL',
            'BUCKET' => 'PL',
            'TUBE' => 'TU',
            'TUBES' => 'TU',
            'SKID' => 'SI',
            'BULK' => 'VG',
            'PCE' => 'PK',
            'UNIT' => 'UN',
            'UNITS' => 'UN',
        ];

        $mapped = $aliasMap[$val] ?? $val;
        $code = strlen($mapped) === 2 ? $mapped : substr($mapped, 0, 2);
        if (!preg_match('/^[A-Z0-9]{2}$/', $code)) {
            return 'PK';
        }

        CeisaReference::ensureExists('kemasan', $code);
        return $code;
    }

    /**
     * Deteksi Tanggal Estimasi Kedatangan (ETA) multi-bahasa (EN, ID, ZH, JA, KO, DE, FR, ES).
     */
    protected function detectEtaDate(string $text, ?string $invoiceDate = null): ?Carbon
    {
        $datePattern = '([0-9]{4}[\-\/\.][0-9]{2}[\-\/\.][0-9]{2}|[0-9]{2}[\-\/\.][0-9]{2}[\-\/\.][0-9]{4}|[0-9]{1,2}[\s\-\.]+[A-Za-z]{3,9}[\s,]+[0-9]{4}|[A-Za-z]{3,9}[\s\.]+[0-9]{1,2}[\s,]+[0-9]{4})';
        if (preg_match('/\b(?:ETA|ESTIMATED\s+(?:TIME\s+OF\s+)?ARRIVAL|ARRIVAL\s+DATE|PERKIRAAN\s+TIBA|TANGGAL\s+TIBA|TGL\.?\s*TIBA|预计到港(?:日期)?|到着予定日|입항예정일|도착예정일|ANKUNFTSDATUM|DATE\s+D\'ARRIVÉE|FECHA\s+DE\s+LLEGADA)[\s:：#\-]+' . $datePattern . '/iu', $text, $matches)) {
            $parsed = $this->parseFlexibleDate($matches[1]);
            if ($parsed) {
                try {
                    return Carbon::parse($parsed);
                } catch (\Throwable) {
                }
            }
        }

        return null;
    }

    /**
     * Deteksi Data Kontainer dari Teks dan Nama Berkas (mendukung format ISO 6346 dengan spasi, strip, atau slash ukuran).
     */
    protected function detectContainers(string $text, array $fileNames, ?ShippingVendor $vendor): array
    {
        $allSource = strtoupper($text . ' ' . implode(' ', $fileNames));
        $numbers = [];

        // Prioritaskan ISO 6346 kategori resmi (U=freight container, J=detachable equipment, Z=trailer/chassis)
        // termasuk variasi dengan spasi/strip: EGSU-0469334, EGSU 046933 4, EGSU0469334/40H, EGSU046933440HC
        if (preg_match_all('/(?<![A-Z0-9])([A-Z]{3}[UJZ])[\s\-]?([0-9]{6})[\s\-]?([0-9])(?![0-9])/', $allSource, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $code = $m[1] . $m[2] . $m[3];
                $numbers[$code] = $code;
            }
        }

        if (empty($numbers) && preg_match_all('/(?<![A-Z0-9])([A-Z]{4})[\s\-]?([0-9]{7})(?![0-9])/', $allSource, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $m) {
                $code = $m[1] . $m[2];
                $numbers[$code] = $code;
            }
        }

        // Deteksi & perbaiki typo OCR pada nomor kontainer (mis. 'O'->'0', 'I'/'L'->'1', 'S'->'5', 'B'->'8') hanya bila lulus check digit ISO 6346
        if (preg_match_all('/(?<![A-Z0-9])([A-Z0-9]{3}[UJZ])[\s\-]?([0-9OQDISBZL]{6,7})(?![A-Z0-9])/', $allSource, $ocrContMatches, PREG_SET_ORDER)) {
            foreach ($ocrContMatches as $m) {
                $rawCode = $m[1] . $m[2];
                if (strlen($rawCode) !== 11 || preg_match('/^[A-Z]{4}\d{7}$/', $rawCode)) {
                    continue;
                }
                $prefix4 = strtr(substr($rawCode, 0, 4), ['0' => 'O', '1' => 'I', '5' => 'S', '8' => 'B', '2' => 'Z']);
                $digits7 = strtr(substr($rawCode, 4, 7), ['O' => '0', 'Q' => '0', 'D' => '0', 'I' => '1', 'L' => '1', 'Z' => '2', 'S' => '5', 'B' => '8']);
                $repaired = $prefix4 . $digits7;
                if (preg_match('/^[A-Z]{3}[UJZ]\d{7}$/', $repaired) && $this->isValidIso6346Checksum($repaired)) {
                    $numbers[$repaired] = $repaired;
                }
            }
        }

        $uniqueNumbers = array_values($numbers);
        if (!empty($uniqueNumbers)) {
            return [
                'count' => count($uniqueNumbers),
                'numbers' => implode(', ', $uniqueNumbers),
            ];
        }

        return [
            'count' => 0,
            'numbers' => null,
        ];
    }

}

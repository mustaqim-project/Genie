<?php

namespace App\Services\Finance;

use App\Models\ClientInvoice;
use App\Models\ProjectTaxInvoice;
use App\Models\SystemSetting;
use Illuminate\Support\Collection;

class CoretaxXmlExportService
{
    /**
     * Hasilkan XML resmi Coretax DJP (skema TaxInvoiceBulk / TaxInvoice.xsd)
     * dari daftar ClientInvoice (Faktur Keluaran PPN Jasa).
     *
     * @param  iterable<int, ClientInvoice>  $invoices
     * @param  array{vat_rate?: float|int, trx_code?: string, service_code?: string, unit_code?: string, seller_tin?: string, seller_tku_suffix?: string}  $options
     * @return array{xml: string, invoice_count: int, total_dpp: float, total_other_tax_base: float, total_vat: float, warnings: array<int, string>}
     */
    public function buildFromClientInvoices(iterable $invoices, array $options = []): array
    {
        $vatRate = $this->resolveVatRate($options['vat_rate'] ?? 12);
        $defaultTrxCode = $this->normalizeTrxCode((string) ($options['trx_code'] ?? '04'));
        $serviceCode = trim((string) ($options['service_code'] ?? '000000')) ?: '000000';
        $unitCode = trim((string) ($options['unit_code'] ?? 'UM.0033')) ?: 'UM.0033';
        $sellerTin = $this->resolveSellerTin($options['seller_tin'] ?? null);
        $sellerIdtku = $this->resolveSellerIdtku($sellerTin, $options['seller_tku_suffix'] ?? null);

        $records = [];
        $warnings = [];

        if ($sellerTin === '0000000000000000') {
            $warnings[] = 'NPWP Perusahaan (Seller TIN) belum diisi pada Pengaturan Perusahaan; sementara diisi 0000000000000000.';
        }

        foreach ($invoices as $invoice) {
            if (!$invoice instanceof ClientInvoice) {
                continue;
            }

            if (in_array((string) $invoice->status, [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'], true)) {
                continue;
            }

            $lines = $this->extractInvoiceServiceLines($invoice, $serviceCode, $unitCode, $vatRate, $defaultTrxCode);
            if ($lines === []) {
                continue;
            }

            $client = $invoice->client;
            $rawBuyerNpwp = (string) ($client?->npwp ?? '');
            $buyerDoc = $this->resolveBuyerIdentity($rawBuyerNpwp);

            if ($buyerDoc['tin'] === '0000000000000000' && $buyerDoc['document'] === 'TIN') {
                $warnings[] = "Invoice {$invoice->invoice_no}: NPWP klien " . ($client?->name ?? '-') . ' belum lengkap/valid.';
            }

            $trxCode = $defaultTrxCode;
            $taxInvoiceOpt = ((int) ($invoice->revision_number ?? 0) > 0) ? 'Replacement' : 'Normal';
            $invoiceDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->format('Y-m-d');

            $records[] = [
                'TaxInvoiceDate' => $invoiceDate,
                'TaxInvoiceOpt' => $taxInvoiceOpt,
                'TrxCode' => $trxCode,
                'AddInfo' => '',
                'CustomDoc' => '',
                'CustomDocMonthYear' => '',
                'RefDesc' => (string) $invoice->invoice_no,
                'FacilityStamp' => '',
                'SellerIDTKU' => $sellerIdtku,
                'BuyerTin' => $buyerDoc['tin'],
                'BuyerDocument' => $buyerDoc['document'],
                'BuyerCountry' => 'IDN',
                'BuyerDocumentNumber' => $buyerDoc['document_number'],
                'BuyerName' => $this->cleanText($client?->name ?: 'KLIEN UMUM', 150),
                'BuyerAdress' => $this->cleanText($client?->address ?: ($client?->city ?: 'Indonesia'), 300),
                'BuyerEmail' => $this->cleanText((string) ($client?->email ?? ''), 120),
                'BuyerIDTKU' => $buyerDoc['idtku'],
                'GoodServices' => $lines,
            ];
        }

        return $this->compileXmlResult($sellerTin, $records, $warnings);
    }

    /**
     * Hasilkan XML resmi Coretax DJP (skema TaxInvoiceBulk / TaxInvoice.xsd)
     * dari catatan ProjectTaxInvoice berarah KELUARAN.
     *
     * @param  iterable<int, ProjectTaxInvoice>  $taxInvoices
     * @param  array{vat_rate?: float|int, service_code?: string, unit_code?: string, seller_tin?: string, seller_tku_suffix?: string}  $options
     * @return array{xml: string, invoice_count: int, total_dpp: float, total_other_tax_base: float, total_vat: float, warnings: array<int, string>}
     */
    public function buildFromProjectTaxInvoices(iterable $taxInvoices, array $options = []): array
    {
        $vatRate = $this->resolveVatRate($options['vat_rate'] ?? 12);
        $serviceCode = trim((string) ($options['service_code'] ?? '000000')) ?: '000000';
        $unitCode = trim((string) ($options['unit_code'] ?? 'UM.0033')) ?: 'UM.0033';
        $sellerTin = $this->resolveSellerTin($options['seller_tin'] ?? null);
        $sellerIdtku = $this->resolveSellerIdtku($sellerTin, $options['seller_tku_suffix'] ?? null);

        $records = [];
        $warnings = [];

        if ($sellerTin === '0000000000000000') {
            $warnings[] = 'NPWP Perusahaan (Seller TIN) belum diisi pada Pengaturan Perusahaan; sementara diisi 0000000000000000.';
        }

        foreach ($taxInvoices as $pti) {
            if (!$pti instanceof ProjectTaxInvoice) {
                continue;
            }
            if ($pti->tax_direction !== ProjectTaxInvoice::DIRECTION_KELUARAN) {
                continue;
            }

            $taxBase = round((float) $pti->dpp_idr, 2);
            $vat = round((float) $pti->ppn_idr, 2);
            if ($taxBase <= 0 && $vat <= 0) {
                continue;
            }

            $trxCode = $this->normalizeTrxCode((string) ($pti->faktur_kode_transaksi ?: '04'));
            $otherTaxBase = $this->resolveOtherTaxBase($taxBase, $vat, $vatRate, $trxCode, (float) $pti->dpp_nilai_lain_idr);
            $stlg = round((float) ($pti->ppnbm_idr ?? 0), 2);

            $client = $pti->clientInvoice?->client ?? $pti->shipment?->client;
            $rawBuyerNpwp = (string) ($pti->npwp_lawan_transaksi ?: ($client?->npwp ?? ''));
            $buyerDoc = $this->resolveBuyerIdentity($rawBuyerNpwp);

            $refDesc = trim((string) ($pti->clientInvoice?->invoice_no ?: ($pti->shipment?->project_no ?: ($pti->nomor_faktur_pajak ?: $pti->id))));
            $serviceName = $pti->clientInvoice
                ? "Jasa Pengurusan Transportasi & Kepabeanan ({$pti->clientInvoice->invoice_no})"
                : ($pti->shipment ? "Jasa Pengurusan Transportasi Project {$pti->shipment->project_no}" : 'Jasa Pengurusan Transportasi & Kepabeanan');

            $records[] = [
                'TaxInvoiceDate' => $pti->tanggal_faktur ? $pti->tanggal_faktur->format('Y-m-d') : now()->format('Y-m-d'),
                'TaxInvoiceOpt' => $pti->reporting_status === ProjectTaxInvoice::STATUS_REPLACED ? 'Replacement' : 'Normal',
                'TrxCode' => $trxCode,
                'AddInfo' => '',
                'CustomDoc' => '',
                'CustomDocMonthYear' => '',
                'RefDesc' => $this->cleanText($refDesc, 150),
                'FacilityStamp' => '',
                'SellerIDTKU' => $sellerIdtku,
                'BuyerTin' => $buyerDoc['tin'],
                'BuyerDocument' => $buyerDoc['document'],
                'BuyerCountry' => 'IDN',
                'BuyerDocumentNumber' => $buyerDoc['document_number'],
                'BuyerName' => $this->cleanText($pti->nama_lawan_transaksi ?: ($client?->name ?: 'KLIEN UMUM'), 150),
                'BuyerAdress' => $this->cleanText($client?->address ?: ($client?->city ?: 'Indonesia'), 300),
                'BuyerEmail' => $this->cleanText((string) ($client?->email ?? ''), 120),
                'BuyerIDTKU' => $buyerDoc['idtku'],
                'GoodServices' => [[
                    'Opt' => 'B',
                    'Code' => $serviceCode,
                    'Name' => $this->cleanText($serviceName, 250),
                    'Unit' => $unitCode,
                    'Price' => $this->formatNumber($taxBase),
                    'Qty' => '1',
                    'TotalDiscount' => '0',
                    'TaxBase' => $this->formatNumber($taxBase),
                    'OtherTaxBase' => $this->formatNumber($otherTaxBase),
                    'VATRate' => $this->formatNumber($vatRate, true),
                    'VAT' => $this->formatNumber($vat),
                    'STLGRate' => '0',
                    'STLG' => $this->formatNumber($stlg),
                    '_raw_tax_base' => $taxBase,
                    '_raw_other_tax_base' => $otherTaxBase,
                    '_raw_vat' => $vat,
                ]],
            ];
        }

        return $this->compileXmlResult($sellerTin, $records, $warnings);
    }

    /**
     * Pecah komponen jasa kena PPN dari ClientInvoice menjadi baris GoodService Coretax.
     * Biaya talangan pabean (pass-through) sengaja dikecualikan sesuai PMK 71/2022.
     *
     * @return array<int, array<string, mixed>>
     */
    private function extractInvoiceServiceLines(
        ClientInvoice $invoice,
        string $serviceCode,
        string $unitCode,
        float $vatRate,
        string $trxCode
    ): array {
        $components = [
            ['label' => 'Jasa Pengurusan Kepabeanan (PPJK)', 'amount' => round((float) $invoice->jasa_ppjk_idr, 2)],
            ['label' => 'Jasa Angkutan Darat / Trucking', 'amount' => round((float) $invoice->biaya_trucking_idr, 2)],
            ['label' => 'Jasa Pengurusan Transportasi / Pelayaran (Freight)', 'amount' => round((float) $invoice->biaya_pelayaran_idr, 2)],
        ];

        $activeLines = array_values(array_filter($components, fn (array $c): bool => $c['amount'] > 0));
        $totalVat = round((float) $invoice->ppn_jasa_idr, 2);

        if ($activeLines === [] || $totalVat <= 0) {
            return [];
        }

        $totalDpp = array_sum(array_column($activeLines, 'amount'));
        if ($totalDpp <= 0) {
            return [];
        }

        $result = [];
        $allocatedVat = 0.0;
        $lineCount = count($activeLines);

        foreach ($activeLines as $index => $line) {
            $taxBase = $line['amount'];
            $isLast = ($index === $lineCount - 1);

            $lineVat = $isLast
                ? round($totalVat - $allocatedVat, 2)
                : round($totalVat * ($taxBase / $totalDpp), 2);
            $allocatedVat = round($allocatedVat + $lineVat, 2);

            $otherTaxBase = $this->resolveOtherTaxBase($taxBase, $lineVat, $vatRate, $trxCode);

            $result[] = [
                'Opt' => 'B',
                'Code' => $serviceCode,
                'Name' => $this->cleanText("{$line['label']} ({$invoice->invoice_no})", 250),
                'Unit' => $unitCode,
                'Price' => $this->formatNumber($taxBase),
                'Qty' => '1',
                'TotalDiscount' => '0',
                'TaxBase' => $this->formatNumber($taxBase),
                'OtherTaxBase' => $this->formatNumber($otherTaxBase),
                'VATRate' => $this->formatNumber($vatRate, true),
                'VAT' => $this->formatNumber($lineVat),
                'STLGRate' => '0',
                'STLG' => '0',
                '_raw_tax_base' => $taxBase,
                '_raw_other_tax_base' => $otherTaxBase,
                '_raw_vat' => $lineVat,
            ];
        }

        return $result;
    }

    /**
     * Hitung OtherTaxBase (DPP Nilai Lain) agar konsisten dengan validasi Coretax:
     * round(OtherTaxBase * VATRate / 100) === VAT.
     */
    private function resolveOtherTaxBase(
        float $taxBase,
        float $vat,
        float $vatRate,
        string $trxCode,
        float $explicitDppLain = 0.0
    ): float {
        if ($trxCode === '01') {
            // Penyerahan umum per PMK 131/2024: jika VATRate 12 dan PPN efektif 11%, DPP Nilai Lain = 11/12 * TaxBase
            if ($vatRate > 0 && $vat > 0) {
                return round(($vat * 100.0) / $vatRate, 2);
            }
            return $taxBase;
        }

        if ($vatRate > 0 && $vat > 0) {
            return round(($vat * 100.0) / $vatRate, 2);
        }

        if ($explicitDppLain > 0) {
            return round($explicitDppLain, 2);
        }

        return round($taxBase * 0.1, 2);
    }

    /**
     * Rakit dokumen XML akhir menggunakan DOMDocument (UTF-8, ter-escape aman).
     *
     * @param  array<int, array<string, mixed>>  $records
     * @param  array<int, string>  $warnings
     * @return array{xml: string, invoice_count: int, total_dpp: float, total_other_tax_base: float, total_vat: float, warnings: array<int, string>}
     */
    private function compileXmlResult(string $sellerTin, array $records, array $warnings): array
    {
        $dom = new \DOMDocument('1.0', 'UTF-8');
        $dom->formatOutput = true;

        $root = $dom->createElement('TaxInvoiceBulk');
        $root->setAttribute('xmlns:xsi', 'http://www.w3.org/2001/XMLSchema-instance');
        $root->setAttribute('xsi:noNamespaceSchemaLocation', 'TaxInvoice.xsd');
        $dom->appendChild($root);

        $root->appendChild($dom->createElement('TIN', $sellerTin));
        $listNode = $dom->createElement('ListOfTaxInvoice');
        $root->appendChild($listNode);

        $totalDpp = 0.0;
        $totalOtherTaxBase = 0.0;
        $totalVat = 0.0;

        foreach ($records as $record) {
            $invNode = $dom->createElement('TaxInvoice');
            $headerKeys = [
                'TaxInvoiceDate',
                'TaxInvoiceOpt',
                'TrxCode',
                'AddInfo',
                'CustomDoc',
                'CustomDocMonthYear',
                'RefDesc',
                'FacilityStamp',
                'SellerIDTKU',
                'BuyerTin',
                'BuyerDocument',
                'BuyerCountry',
                'BuyerDocumentNumber',
                'BuyerName',
                'BuyerAdress',
                'BuyerEmail',
                'BuyerIDTKU',
            ];

            foreach ($headerKeys as $key) {
                $el = $dom->createElement($key);
                $val = (string) ($record[$key] ?? '');
                if ($val !== '') {
                    $el->appendChild($dom->createTextNode($val));
                }
                $invNode->appendChild($el);
            }

            $gsListNode = $dom->createElement('ListOfGoodService');
            foreach ($record['GoodServices'] as $gs) {
                $totalDpp = round($totalDpp + (float) ($gs['_raw_tax_base'] ?? 0), 2);
                $totalOtherTaxBase = round($totalOtherTaxBase + (float) ($gs['_raw_other_tax_base'] ?? 0), 2);
                $totalVat = round($totalVat + (float) ($gs['_raw_vat'] ?? 0), 2);

                $gsNode = $dom->createElement('GoodService');
                $gsKeys = [
                    'Opt',
                    'Code',
                    'Name',
                    'Unit',
                    'Price',
                    'Qty',
                    'TotalDiscount',
                    'TaxBase',
                    'OtherTaxBase',
                    'VATRate',
                    'VAT',
                    'STLGRate',
                    'STLG',
                ];

                foreach ($gsKeys as $gKey) {
                    $gEl = $dom->createElement($gKey);
                    $gVal = (string) ($gs[$gKey] ?? '');
                    if ($gVal !== '') {
                        $gEl->appendChild($dom->createTextNode($gVal));
                    }
                    $gsNode->appendChild($gEl);
                }

                $gsListNode->appendChild($gsNode);
            }

            $invNode->appendChild($gsListNode);
            $listNode->appendChild($invNode);
        }

        return [
            'xml' => (string) $dom->saveXML(),
            'invoice_count' => count($records),
            'total_dpp' => $totalDpp,
            'total_other_tax_base' => $totalOtherTaxBase,
            'total_vat' => $totalVat,
            'warnings' => array_values(array_unique($warnings)),
        ];
    }

    private function resolveVatRate(mixed $rawRate): float
    {
        $rate = (float) $rawRate;
        if ($rate <= 0 || $rate > 25) {
            return 12.0;
        }
        return round($rate, 2);
    }

    private function normalizeTrxCode(string $rawCode): string
    {
        $digits = preg_replace('/\D/', '', $rawCode) ?? '';
        if ($digits === '') {
            return '04';
        }
        return str_pad(substr($digits, 0, 2), 2, '0', STR_PAD_LEFT);
    }

    private function resolveSellerTin(mixed $override = null): string
    {
        $raw = trim((string) ($override ?: SystemSetting::get('company_npwp', config('ceisa.company.npwp', ''))));
        return $this->normalizeTin16($raw);
    }

    private function resolveSellerIdtku(string $sellerTin16, mixed $suffixOverride = null): string
    {
        $explicitNitku = trim((string) SystemSetting::get('company_nitku', ''));
        $nitkuDigits = preg_replace('/\D/', '', $explicitNitku) ?? '';
        if (strlen($nitkuDigits) === 22) {
            return $nitkuDigits;
        }

        $rawCompanyNpwp = preg_replace('/\D/', '', (string) SystemSetting::get('company_npwp', config('ceisa.company.npwp', ''))) ?? '';
        if (strlen($rawCompanyNpwp) === 22) {
            return $rawCompanyNpwp;
        }

        $suffixDigits = preg_replace('/\D/', '', (string) ($suffixOverride ?? SystemSetting::get('company_tku_suffix', '000000'))) ?? '';
        $suffix = str_pad(substr($suffixDigits ?: '000000', 0, 6), 6, '0', STR_PAD_RIGHT);

        return $sellerTin16 . $suffix;
    }

    /**
     * Normalisasi NPWP 15/16/22 digit menjadi 16-digit TIN sesuai aturan Coretax DJP.
     */
    private function normalizeTin16(string $raw): string
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '' || preg_match('/^0+$/', $digits)) {
            return '0000000000000000';
        }
        if (strlen($digits) === 15) {
            return '0' . $digits;
        }
        if (strlen($digits) >= 16) {
            return substr($digits, 0, 16);
        }
        return str_pad($digits, 16, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{tin: string, document: string, document_number: string, idtku: string}
     */
    private function resolveBuyerIdentity(string $raw): array
    {
        $digits = preg_replace('/\D/', '', $raw) ?? '';
        if ($digits === '' || preg_match('/^0+$/', $digits)) {
            return [
                'tin' => '0000000000000000',
                'document' => 'TIN',
                'document_number' => '',
                'idtku' => '0000000000000000000000',
            ];
        }

        if (strlen($digits) === 22) {
            $tin = substr($digits, 0, 16);
            return [
                'tin' => $tin,
                'document' => 'TIN',
                'document_number' => '',
                'idtku' => $digits,
            ];
        }

        $tin = $this->normalizeTin16($digits);
        return [
            'tin' => $tin,
            'document' => 'TIN',
            'document_number' => '',
            'idtku' => $tin . '000000',
        ];
    }

    private function formatNumber(float $value, bool $trimDecimalIfWhole = true): string
    {
        $rounded = round($value, 2);
        if ($trimDecimalIfWhole && abs($rounded - round($rounded)) < 0.00001) {
            return (string) (int) round($rounded);
        }
        return number_format($rounded, 2, '.', '');
    }

    private function cleanText(string $text, int $maxLength): string
    {
        $normalized = trim((string) preg_replace('/\s+/', ' ', strip_tags($text)));
        if (mb_strlen($normalized) > $maxLength) {
            return mb_substr($normalized, 0, $maxLength);
        }
        return $normalized;
    }
}

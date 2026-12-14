<?php

namespace App\Services\Finance;

use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;

class CoretaxEfakturParserService
{
    /**
     * Ekstrak metadata e-Faktur Coretax (XML / CSV / PDF) secara aman sebagai bantuan auto-fill.
     *
     * @return array<string, mixed>
     */
    public function parseUploadedFile(UploadedFile $file): array
    {
        $ext = strtolower((string) $file->getClientOriginalExtension());
        $path = $file->getRealPath();
        if (!$path || !is_file($path)) {
            return [];
        }

        try {
            if ($ext === 'xml') {
                return $this->parseXml((string) file_get_contents($path));
            }
            if ($ext === 'csv') {
                return $this->parseCsv((string) file_get_contents($path));
            }
            if ($ext === 'pdf') {
                return $this->parsePdf($path);
            }
        } catch (\Throwable $e) {
            Log::warning('Coretax e-Faktur parser melewati ekstraksi otomatis: ' . $e->getMessage());
        }

        return [];
    }

    /**
     * Parse XML e-Faktur keluaran DJP Coretax secara aman tanpa external entity loading.
     *
     * @return array<string, mixed>
     */
    public function parseXml(string $rawXml): array
    {
        $rawXml = trim($rawXml);
        if ($rawXml === '' || strlen($rawXml) > 5 * 1024 * 1024 || !str_contains($rawXml, '<')) {
            return [];
        }

        $prevUseErrors = libxml_use_internal_errors(true);
        try {
            $dom = new \DOMDocument();
            if (!$dom->loadXML($rawXml, LIBXML_NONET | LIBXML_NOCDATA)) {
                return [];
            }

            $flat = [];
            foreach ($dom->getElementsByTagName('*') as $node) {
                $tag = strtolower((string) $node->localName);
                // Hanya ambil leaf nodes yang punya nilai teks langsung
                $hasElementChild = false;
                foreach ($node->childNodes as $child) {
                    if ($child instanceof \DOMElement) {
                        $hasElementChild = true;
                        break;
                    }
                }
                if (!$hasElementChild) {
                    $val = trim((string) $node->textContent);
                    if ($val !== '' && !isset($flat[$tag])) {
                        $flat[$tag] = $val;
                    }
                }
            }
        } finally {
            libxml_clear_errors();
            libxml_use_internal_errors($prevUseErrors);
        }

        $meta = [];
        $meta['source_format'] = 'CORETAX_XML';
        $meta['nomor_faktur_pajak'] = $this->firstNonEmpty($flat, [
            'taxinvoicenumber', 'taxinvoiceserial', 'nomorfaktur', 'nofaktur', 'fakturpajaknumber', 'refdesc', 'invoiceno',
        ]);
        $meta['faktur_kode_transaksi'] = $this->firstNonEmpty($flat, ['trxcode', 'kodetransaksi', 'fgpengganti']);
        $meta['npwp_lawan_transaksi'] = $this->firstNonEmpty($flat, [
            'buyertin', 'buyertinorid', 'npwplawantransaksi', 'buyernpwp', 'sellertin', 'npwp', 'tin',
        ]);
        $meta['nama_lawan_transaksi'] = $this->firstNonEmpty($flat, [
            'buyername', 'namalawantransaksi', 'sellername', 'nama',
        ]);
        $meta['coretax_reference'] = $this->firstNonEmpty($flat, [
            'coretaxid', 'taxinvoiceid', 'id', 'documentnumber', 'referencenumber',
        ]);

        $rawDate = $this->firstNonEmpty($flat, ['taxinvoicedate', 'tanggalfaktur', 'tglfaktur', 'date']);
        if ($rawDate) {
            try {
                $dt = Carbon::parse($rawDate);
                $meta['tanggal_faktur'] = $dt->toDateString();
                $meta['masa_pajak'] = $dt->format('Y-m');
                $meta['tahun_pajak'] = (int) $dt->format('Y');
            } catch (\Throwable) {
            }
        }

        $dpp = $this->firstNumeric($flat, ['taxbase', 'dpp', 'jumlahdpp', 'hargajual']);
        $dppLain = $this->firstNumeric($flat, ['othertaxbase', 'dppnilailain', 'nilailain']);
        $ppn = $this->firstNumeric($flat, ['vat', 'ppn', 'jumlahppn']);
        $ppnbm = $this->firstNumeric($flat, ['stlg', 'ppnbm', 'jumlahppnbm']);

        if ($dpp !== null) {
            $meta['dpp_idr'] = $dpp;
        }
        if ($dppLain !== null) {
            $meta['dpp_nilai_lain_idr'] = $dppLain;
        }
        if ($ppn !== null) {
            $meta['ppn_idr'] = $ppn;
        }
        if ($ppnbm !== null) {
            $meta['ppnbm_idr'] = $ppnbm;
        }

        return array_filter($meta, static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Parse CSV ekspor e-Faktur / Coretax (mendukung format FK klasik maupun header modern Coretax).
     *
     * @return array<string, mixed>
     */
    public function parseCsv(string $rawCsv): array
    {
        $lines = preg_split('/\r\n|\r|\n/', trim($rawCsv));
        if (!$lines || count($lines) === 0) {
            return [];
        }

        $firstLine = (string) $lines[0];
        $delimiter = str_contains($firstLine, ';') ? ';' : ',';
        $meta = ['source_format' => 'CORETAX_CSV'];

        $headers = array_map(fn ($h) => strtolower(trim((string) $h, " \t\n\r\0\x0B\"")), str_getcsv($firstLine, $delimiter));
        foreach (array_slice($lines, 1) as $line) {
            $line = trim((string) $line);
            if ($line === '') {
                continue;
            }
            $cols = str_getcsv($line, $delimiter);
            if (strtoupper(trim((string) ($cols[0] ?? ''))) === 'FK' && count($cols) >= 10) {
                $meta['faktur_kode_transaksi'] = substr(preg_replace('/\D/', '', (string) ($cols[1] ?? '04')) ?: '04', 0, 2);
                $meta['nomor_faktur_pajak'] = trim((string) ($cols[3] ?? ''));
                $meta['npwp_lawan_transaksi'] = trim((string) ($cols[7] ?? ''));
                $meta['nama_lawan_transaksi'] = trim((string) ($cols[8] ?? ''));
                $meta['dpp_idr'] = $this->parseNumber($cols[10] ?? 0);
                $meta['ppn_idr'] = $this->parseNumber($cols[11] ?? 0);
                if (!empty($cols[6])) {
                    try {
                        $dt = Carbon::createFromFormat('d/m/Y', trim((string) $cols[6]));
                        if ($dt) {
                            $meta['tanggal_faktur'] = $dt->toDateString();
                            $meta['masa_pajak'] = $dt->format('Y-m');
                            $meta['tahun_pajak'] = (int) $dt->format('Y');
                        }
                    } catch (\Throwable) {
                    }
                }
                break;
            }

            if (count($cols) === count($headers) && count($headers) >= 3) {
                $assoc = array_combine($headers, $cols);
                if (is_array($assoc)) {
                    $meta['nomor_faktur_pajak'] = $assoc['nomor_faktur'] ?? ($assoc['no_faktur'] ?? ($assoc['tax_invoice_number'] ?? null));
                    $meta['npwp_lawan_transaksi'] = $assoc['npwp'] ?? ($assoc['npwp_klien'] ?? ($assoc['buyer_tin'] ?? null));
                    $meta['nama_lawan_transaksi'] = $assoc['nama'] ?? ($assoc['nama_klien'] ?? ($assoc['buyer_name'] ?? null));
                    if (isset($assoc['dpp']) || isset($assoc['dpp_nilai_lain']) || isset($assoc['tax_base'])) {
                        $meta['dpp_idr'] = $this->parseNumber($assoc['dpp'] ?? ($assoc['dpp_nilai_lain'] ?? ($assoc['tax_base'] ?? 0)));
                    }
                    if (isset($assoc['ppn']) || isset($assoc['ppn_1_1']) || isset($assoc['vat'])) {
                        $meta['ppn_idr'] = $this->parseNumber($assoc['ppn'] ?? ($assoc['ppn_1_1'] ?? ($assoc['vat'] ?? 0)));
                    }
                    break;
                }
            }
        }

        return array_filter($meta, static fn ($v) => $v !== null && $v !== '');
    }

    /**
     * Ekstraksi teks ringan dari PDF e-Faktur Coretax apabila PdfParser tersedia.
     *
     * @return array<string, mixed>
     */
    protected function parsePdf(string $filePath): array
    {
        if (!class_exists(\Smalot\PdfParser\Parser::class)) {
            return ['source_format' => 'CORETAX_PDF'];
        }

        $parser = new \Smalot\PdfParser\Parser();
        $pdf = $parser->parseFile($filePath);
        $text = $pdf->getText();
        $meta = ['source_format' => 'CORETAX_PDF'];

        if (preg_match('/Kode dan Nomor Seri Faktur Pajak\s*:?\s*([0-9.\-]{13,22})/i', $text, $m)) {
            $meta['nomor_faktur_pajak'] = trim($m[1]);
        } elseif (preg_match('/\b(0[1-9]\d{13,15})\b/', $text, $m)) {
            $meta['nomor_faktur_pajak'] = trim($m[1]);
        }

        if (preg_match('/NPWP\s*:?\s*([0-9.\-]{15,22})/i', $text, $m)) {
            $meta['npwp_lawan_transaksi'] = trim($m[1]);
        }

        return $meta;
    }

    protected function firstNonEmpty(array $map, array $keys): ?string
    {
        foreach ($keys as $k) {
            if (!empty($map[$k])) {
                return trim((string) $map[$k]);
            }
        }
        return null;
    }

    protected function firstNumeric(array $map, array $keys): ?float
    {
        foreach ($keys as $k) {
            if (isset($map[$k]) && $map[$k] !== '') {
                return $this->parseNumber($map[$k]);
            }
        }
        return null;
    }

    protected function parseNumber(mixed $val): float
    {
        if (is_int($val) || is_float($val)) {
            return round((float) $val, 2);
        }
        $clean = preg_replace('/[^0-9.,\-]/', '', trim((string) $val)) ?? '0';
        if (str_contains($clean, ',') && str_contains($clean, '.')) {
            if (strrpos($clean, ',') > strrpos($clean, '.')) {
                $clean = str_replace('.', '', $clean);
                $clean = str_replace(',', '.', $clean);
            } else {
                $clean = str_replace(',', '', $clean);
            }
        } elseif (str_contains($clean, ',')) {
            $clean = str_replace(',', '.', $clean);
        }

        return round((float) $clean, 2);
    }
}

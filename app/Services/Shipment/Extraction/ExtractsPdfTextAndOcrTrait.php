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

trait ExtractsPdfTextAndOcrTrait
{
    /**
     * Membaca teks mentah dari file yang diupload (PDF, TXT, CSV, XLSX, XLS, Gambar)
     */
    public function extractTextFromFile(UploadedFile|string $file): string
    {
        return $this->extractTextAndPages($file)['text'];
    }

    /**
     * Membaca teks mentah sekaligus daftar teks per halaman (khusus PDF multi-halaman & Excel multi-sheet agar tiap halaman bisa diklasifikasikan akurat).
     *
     * @return array{text:string,pages:array<int,string>,is_empty_text:bool,ocr_used:bool,needs_vision_render?:bool}
     */
    protected function extractTextAndPages(UploadedFile|string $file): array
    {
        $this->ensurePdfParserAutoloaded();

        if ($file instanceof UploadedFile) {
            $ext = strtolower($file->getClientOriginalExtension());
            $path = $file->getRealPath() ?: $file->getPathname();
            $origName = $file->getClientOriginalName();
            try {
                $mime = (string) ($file->getMimeType() ?: $file->getClientMimeType() ?: '');
            } catch (\Throwable) {
                $mime = (string) ($file->getClientMimeType() ?: (@mime_content_type($path) ?: ''));
            }
        } else {
            $path = $file;
            $ext = strtolower(pathinfo($file, PATHINFO_EXTENSION));
            $mime = @mime_content_type($path) ?: '';
            $origName = basename($file);
        }

        $cacheKey = null;
        if ($path && @is_file($path)) {
            $real = @realpath($path) ?: $path;
            $fsize = @filesize($path);
            $fmtime = @filemtime($path);
            $sha = $fsize !== false && $fsize <= 25 * 1024 * 1024 ? @sha1_file($path) : false;
            $cacheKey = ($sha ?: "{$real}|{$fsize}|{$fmtime}") . "|{$ext}";
            if (isset(self::$fileTextCache[$cacheKey])) {
                return self::$fileTextCache[$cacheKey];
            }
        }

        $storeCache = function (array $res) use ($cacheKey): array {
            if ($cacheKey !== null) {
                if (count(self::$fileTextCache) >= 40) {
                    array_shift(self::$fileTextCache);
                }
                self::$fileTextCache[$cacheKey] = $res;
            }
            return $res;
        };

        // 1. Plain text formats
        if (in_array($ext, ['txt', 'csv', 'tsv', 'json'])) {
            $txt = $this->normalizeTextToUtf8((string) file_get_contents($path));
            return $storeCache(['text' => $txt, 'pages' => $txt !== '' ? [$txt] : [], 'is_empty_text' => trim($txt) === '', 'ocr_used' => false]);
        }

        // 2. Spreadsheet Excel (XLSX / XLS) via PhpSpreadsheet - baca seluruh worksheet & nilai hasil kalkulasi formula
        if (in_array($ext, ['xlsx', 'xls']) && class_exists(\PhpOffice\PhpSpreadsheet\IOFactory::class)) {
            try {
                $spreadsheet = \PhpOffice\PhpSpreadsheet\IOFactory::load($path);
                $sheetTexts = [];
                foreach ($spreadsheet->getWorksheetIterator() as $sheet) {
                    $sheetTitle = trim((string) $sheet->getTitle());
                    $sheetLines = [];
                    foreach ($sheet->getRowIterator() as $row) {
                        $cellIterator = $row->getCellIterator();
                        $cellIterator->setIterateOnlyExistingCells(false);
                        $cells = [];
                        foreach ($cellIterator as $cell) {
                            try {
                                $val = trim((string) $cell->getFormattedValue());
                            } catch (\Throwable) {
                                $val = trim((string) $cell->getValue());
                            }
                            if ($val !== '') {
                                $cells[] = $val;
                            }
                        }
                        if (count($cells) === 2) {
                            $sheetLines[] = $cells[0] . ': ' . $cells[1];
                        } elseif (!empty($cells)) {
                            $sheetLines[] = implode(' | ', $cells);
                        }
                    }
                    if (!empty($sheetLines)) {
                        $sheetBody = ($sheetTitle !== '' ? "SHEET: {$sheetTitle}\n" : '') . implode("\n", $sheetLines);
                        $sheetTexts[] = $sheetBody;
                    }
                }
                $plainText = trim(implode("\n\n", $sheetTexts));
                if ($plainText !== '') {
                    return $storeCache(['text' => $plainText, 'pages' => $sheetTexts, 'is_empty_text' => false, 'ocr_used' => false]);
                }
            } catch (\Throwable $e) {
                // Fallback
            }
        }

        // 3. PDF Parsing (Smalot -> pdftotext -layout -> Pure-PHP RC4/Flate -> Hybrid Per-Page OCR)
        if ($ext === 'pdf' || str_contains($mime, 'pdf')) {
            if (!file_exists($path) || filesize($path) === 0) {
                return ['text' => "FILENAME: {$origName} (Empty or non-existent file)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }
            if (filesize($path) > 25 * 1024 * 1024) {
                return ['text' => "FILENAME: {$origName} (File exceeds 25MB limit)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }

            $header = (string) @file_get_contents($path, false, null, 0, 1024);
            if (!str_contains($header, '%PDF-')) {
                return ['text' => "FILENAME: {$origName} (Invalid PDF Header)", 'pages' => [], 'is_empty_text' => true, 'ocr_used' => false];
            }

            $content = (string) @file_get_contents($path, false, null, 0, 12 * 1024 * 1024);
            $isEncryptedPdf = str_contains($content, '/Encrypt');
            $ocrUsed = false;
            $needsVisionRender = false;

            // 3a. Smalot\PdfParser untuk PDF standar non-encrypted dengan text layer (periksa kecukupan teks PER HALAMAN)
            $smalotPages = [];
            if (!$isEncryptedPdf && class_exists(\Smalot\PdfParser\Parser::class)) {
                try {
                    $parser = new \Smalot\PdfParser\Parser();
                    $pdf = $parser->parseFile($path);
                    foreach ($pdf->getPages() as $pageIdx => $page) {
                        $smalotPages[$pageIdx + 1] = $this->normalizeTextToUtf8(trim((string) $page->getText()));
                    }
                    $joinedPages = trim(implode("\n\n", array_filter($smalotPages, fn ($p) => $p !== '')));
                    $missingPageNums = [];
                    foreach ($smalotPages as $pNum => $pTxt) {
                        if (!$this->isExtractedTextSufficient($pTxt)) {
                            $missingPageNums[] = $pNum;
                        }
                    }

                    if (!empty($smalotPages) && empty($missingPageNums) && $this->isExtractedTextSufficient($joinedPages)) {
                        return $storeCache([
                            'text' => $joinedPages,
                            'pages' => array_values($smalotPages),
                            'is_empty_text' => false,
                            'ocr_used' => false,
                        ]);
                    }

                    // Jika hanya sebagian halaman kosong (PDF hybrid teks + scan), jalankan OCR khusus pada halaman kosong
                    if (!empty($smalotPages) && !empty($missingPageNums) && count($missingPageNums) < count($smalotPages)) {
                        $partialOcr = $this->extractTextViaLocalOcr($path, true, $missingPageNums);
                        foreach ($missingPageNums as $idx => $pNum) {
                            $ocrPageTxt = $partialOcr['pages_by_num'][$pNum] ?? ($partialOcr['pages'][$idx] ?? '');
                            if ($this->isExtractedTextSufficient((string) $ocrPageTxt)) {
                                $smalotPages[$pNum] = trim((string) $ocrPageTxt);
                                $ocrUsed = true;
                            } else {
                                $needsVisionRender = true;
                            }
                        }
                        $mergedPages = array_values(array_filter($smalotPages, fn ($p) => trim((string) $p) !== ''));
                        $mergedText = trim(implode("\n\n", $mergedPages));
                        if ($this->isExtractedTextSufficient($mergedText)) {
                            return $storeCache([
                                'text' => $mergedText,
                                'pages' => $mergedPages,
                                'is_empty_text' => false,
                                'ocr_used' => $ocrUsed,
                                'needs_vision_render' => $needsVisionRender,
                            ]);
                        }
                    }

                    if (empty($smalotPages)) {
                        $parsedText = $this->normalizeTextToUtf8(trim((string) $pdf->getText()));
                        if ($this->isExtractedTextSufficient($parsedText)) {
                            return $storeCache(['text' => $parsedText, 'pages' => [$parsedText], 'is_empty_text' => false, 'ocr_used' => false]);
                        }
                    }
                } catch (\Throwable) {
                    // Lanjut ke pdftotext / dekriptor PHP / OCR
                }
            }

            // 3b. Poppler pdftotext -layout (menangani PDF Secured/Encrypted, ObjStm, CMap CJK multi-bahasa, dan kolom tabel sejajar)
            $popplerRes = $this->extractTextWithPdftotext($path);
            if (!empty($popplerRes['raw_pages'])) {
                $popplerPages = $popplerRes['raw_pages'];
                $missingPoppler = [];
                foreach ($popplerPages as $pNum => $pTxt) {
                    if (!$this->isExtractedTextSufficient($pTxt)) {
                        $missingPoppler[] = $pNum;
                    }
                }
                if (empty($missingPoppler) && !empty($popplerRes['text']) && $this->isExtractedTextSufficient($popplerRes['text'])) {
                    return $storeCache([
                        'text' => $popplerRes['text'],
                        'pages' => $popplerRes['pages'],
                        'is_empty_text' => false,
                        'ocr_used' => false,
                    ]);
                }
                if (!empty($missingPoppler) && count($missingPoppler) < count($popplerPages)) {
                    $partialOcr = $this->extractTextViaLocalOcr($path, true, $missingPoppler);
                    foreach ($missingPoppler as $idx => $pNum) {
                        $ocrPageTxt = $partialOcr['pages_by_num'][$pNum] ?? ($partialOcr['pages'][$idx] ?? '');
                        if ($this->isExtractedTextSufficient((string) $ocrPageTxt)) {
                            $popplerPages[$pNum] = trim((string) $ocrPageTxt);
                            $ocrUsed = true;
                        } else {
                            $needsVisionRender = true;
                        }
                    }
                    $mergedPages = array_values(array_filter($popplerPages, fn ($p) => trim((string) $p) !== ''));
                    $mergedText = trim(implode("\n\n", $mergedPages));
                    if ($this->isExtractedTextSufficient($mergedText)) {
                        return $storeCache([
                            'text' => $mergedText,
                            'pages' => $mergedPages,
                            'is_empty_text' => false,
                            'ocr_used' => $ocrUsed,
                            'needs_vision_render' => $needsVisionRender,
                        ]);
                    }
                }
            }

            // 3c. Pure-PHP PDF Stream & RC4 Standard Security Decryptor Fallback (tanpa binary eksternal)
            $purePhpText = $isEncryptedPdf
                ? $this->extractTextFromEncryptedPdfPurePhp($content)
                : $this->extractTextFromRawPdfStreams($content);
            $purePhpText = $this->normalizeTextToUtf8($purePhpText);
            if ($this->isExtractedTextSufficient($purePhpText)) {
                return $storeCache(['text' => $purePhpText, 'pages' => [$purePhpText], 'is_empty_text' => false, 'ocr_used' => false]);
            }

            // 3d. Local OCR Fallback penuh untuk PDF scan gambar & glyph vektor (misal Form E / SKA / B/L scan)
            $ocrRes = $this->extractTextViaLocalOcr($path, true);
            if (!empty($ocrRes['text']) && $this->isExtractedTextSufficient($ocrRes['text'])) {
                return $storeCache([
                    'text' => $ocrRes['text'],
                    'pages' => $ocrRes['pages'],
                    'is_empty_text' => false,
                    'ocr_used' => true,
                    'needs_vision_render' => true,
                ]);
            }

            return $storeCache([
                'text' => "FILENAME: {$origName}",
                'pages' => ["FILENAME: {$origName}"],
                'is_empty_text' => true,
                'ocr_used' => false,
                'needs_vision_render' => true,
            ]);
        }

        // 4. File Gambar (JPG/PNG/WEBP/BMP) - jalankan OCR lokal bila tersedia sebelum fallback metadata
        if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp', 'bmp'], true)) {
            $ocrImg = $this->extractTextViaLocalOcr($path, false);
            $ocrText = trim((string) ($ocrImg['text'] ?? ''));
            $imgHeader = "IMAGE_FILE: {$origName} (OCR Image Parsing Active)";
            $fullImgText = $ocrText !== '' ? ($imgHeader . "\n" . $ocrText) : $imgHeader;
            return $storeCache([
                'text' => $fullImgText,
                'pages' => [$fullImgText],
                'is_empty_text' => $ocrText === '',
                'ocr_used' => $ocrText !== '',
                'needs_vision_render' => true,
            ]);
        }

        $fallbackText = "FILENAME: {$origName}";
        return $storeCache(['text' => $fallbackText, 'pages' => [$fallbackText], 'is_empty_text' => true, 'ocr_used' => false]);
    }

    protected function normalizeTextToUtf8(string $text): string
    {
        if ($text === '') {
            return '';
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $converted = @mb_convert_encoding($text, 'UTF-8', 'Windows-1252');
            if (is_string($converted) && $converted !== '') {
                $text = $converted;
            }
        }
        if (!mb_check_encoding($text, 'UTF-8')) {
            $scrubbed = @iconv('UTF-8', 'UTF-8//IGNORE', $text);
            if (is_string($scrubbed)) {
                $text = $scrubbed;
            }
        }
        return str_replace("\x00", '', $text);
    }

    protected function isExtractedTextSufficient(string $text): bool
    {
        $text = $this->normalizeTextToUtf8($text);
        $alphaNum = preg_replace('/[^\p{L}\p{N}]/u', '', $text) ?? '';
        $len = mb_strlen($alphaNum, 'UTF-8');
        if ($len < 12) {
            return false;
        }
        // Tolak hasil dekode biner acak / font CID rusak
        $total = max(1, mb_strlen($text, 'UTF-8'));
        $replacementChars = substr_count($text, "\xEF\xBF\xBD") + substr_count($text, "\x00");
        if (($replacementChars / $total) >= 0.15) {
            return false;
        }
        // Pastikan bukan sekadar string angka/watermark pendek tanpa kata bermakna jika panjangnya < 25
        if ($len < 25) {
            $words = preg_split('/\s+/u', trim($text), -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if (count($words) < 2 && !preg_match('/\b(BL|INV|PEB|PIB|FORM|HS|TOTAL|WEIGHT|USD|CNY|EUR)\b/i', $text)) {
                return false;
            }
        }
        return true;
    }

    protected function findExecutableBinary(array $candidates): ?string
    {
        $isWindows = PHP_OS_FAMILY === 'Windows';
        foreach ($candidates as $cand) {
            if (str_contains($cand, DIRECTORY_SEPARATOR) || str_contains($cand, '/')) {
                if (@is_file($cand)) {
                    return $cand;
                }
                continue;
            }
            $probe = $isWindows ? @shell_exec('where.exe ' . escapeshellarg($cand) . ' 2>NUL') : @shell_exec('command -v ' . escapeshellarg($cand) . ' 2>/dev/null');
            if ($probe) {
                $firstLine = trim((string) strtok($probe, "\r\n"));
                if ($firstLine !== '' && @is_file($firstLine)) {
                    return $firstLine;
                }
            }
        }
        return null;
    }

    /**
     * Ekstrak teks PDF dengan Poppler `pdftotext -layout` (mendukung Secured PDF, CJK, dan kolom kotak B/L).
     *
     * @return array{text:string,pages:array<int,string>}
     */
    protected function extractTextWithPdftotext(string $path): array
    {
        $bin = $this->findExecutableBinary([
            'pdftotext',
            'C:\\laragon\\bin\\git\\mingw64\\bin\\pdftotext.exe',
            'C:\\Program Files\\Git\\mingw64\\bin\\pdftotext.exe',
            'C:\\poppler\\Library\\bin\\pdftotext.exe',
            '/usr/bin/pdftotext',
            '/usr/local/bin/pdftotext',
        ]);
        if (!$bin || !@is_file($path)) {
            return ['text' => '', 'pages' => []];
        }

        $cmd = escapeshellarg($bin) . ' -enc UTF-8 -layout ' . escapeshellarg($path) . ' -';
        $output = @shell_exec($cmd . (PHP_OS_FAMILY === 'Windows' ? ' 2>NUL' : ' 2>/dev/null'));
        if (!is_string($output) || trim($output) === '') {
            return ['text' => '', 'pages' => []];
        }

        $rawPages = preg_split('/\f/', $output) ?: [];
        $pages = [];
        $indexedRaw = [];
        foreach ($rawPages as $idx => $p) {
            $pt = $this->normalizeTextToUtf8(trim($p));
            $indexedRaw[$idx + 1] = $pt;
            if ($pt !== '') {
                $pages[] = $pt;
            }
        }
        // Hilangkan trailing form-feed kosong yang selalu muncul di akhir output pdftotext
        if (count($indexedRaw) > 1 && end($indexedRaw) === '') {
            array_pop($indexedRaw);
        }
        return [
            'text' => trim(implode("\n\n", $pages)),
            'pages' => $pages,
            'raw_pages' => $indexedRaw,
        ];
    }

    protected function extractTextFromRawPdfStreams(string $content): string
    {
        $plainText = '';
        $offset = 0;
        $contentLen = strlen($content);
        $maxExtractedLength = 300000;

        while (($streamPos = strpos($content, 'stream', $offset)) !== false) {
            $dataStart = $streamPos + 6;
            if ($dataStart < $contentLen && $content[$dataStart] === "\r") {
                $dataStart++;
            }
            if ($dataStart < $contentLen && $content[$dataStart] === "\n") {
                $dataStart++;
            }

            $endstreamPos = strpos($content, 'endstream', $dataStart);
            if ($endstreamPos === false) {
                break;
            }

            $streamLength = $endstreamPos - $dataStart;
            if ($streamLength > 0 && $streamLength <= 2 * 1024 * 1024) {
                $stream = rtrim(substr($content, $dataStart, $streamLength), "\r\n");
                $uncompressed = @gzuncompress($stream);
                if ($uncompressed === false) {
                    $uncompressed = @gzinflate($stream);
                }
                if ($uncompressed !== false) {
                    $uncompressed = substr($uncompressed, 0, 500000);
                    $plainText .= $this->extractOperatorsFromPdfContentStream($uncompressed);
                }
            }

            $offset = $endstreamPos + 9;
            if (strlen($plainText) >= $maxExtractedLength) {
                break;
            }
        }

        return $this->normalizeTextToUtf8(trim($plainText));
    }

    protected function extractOperatorsFromPdfContentStream(string $streamText): string
    {
        $out = '';
        $len = strlen($streamText);
        $i = 0;

        $readLiteralString = static function (string $s, int &$idx, int $max): string {
            $depth = 0;
            $buf = '';
            while ($idx < $max) {
                $ch = $s[$idx++];
                if ($ch === '\\') {
                    if ($idx < $max) {
                        $buf .= '\\' . $s[$idx++];
                    }
                    continue;
                }
                if ($ch === '(') {
                    $depth++;
                    if ($depth > 1) {
                        $buf .= '(';
                    }
                    continue;
                }
                if ($ch === ')') {
                    $depth--;
                    if ($depth <= 0) {
                        break;
                    }
                    $buf .= ')';
                    continue;
                }
                if ($depth > 0) {
                    $buf .= $ch;
                }
            }
            return $buf;
        };

        $lineTokens = [];
        while ($i < $len) {
            $ch = $streamText[$i];
            if ($ch === '(') {
                $lit = $readLiteralString($streamText, $i, $len);
                $decoded = $this->unescapePdfLiteralString($lit);
                // Cek operator setelah string literal ('Tj' atau '\'')
                $after = ltrim(substr($streamText, $i, 6));
                if (str_starts_with($after, 'Tj') || str_starts_with($after, "'")) {
                    if (trim($decoded) !== '') {
                        $lineTokens[] = $decoded;
                    }
                    $out .= $decoded . "\n";
                }
                continue;
            }
            if ($ch === '[') {
                $i++;
                $parts = [];
                while ($i < $len && $streamText[$i] !== ']') {
                    if ($streamText[$i] === '(') {
                        $parts[] = $this->unescapePdfLiteralString($readLiteralString($streamText, $i, $len));
                        continue;
                    }
                    $i++;
                }
                if ($i < $len && $streamText[$i] === ']') {
                    $i++;
                    $after = ltrim(substr($streamText, $i, 6));
                    if (str_starts_with($after, 'TJ')) {
                        $joined = implode('', $parts);
                        if (trim($joined) !== '') {
                            $out .= $joined . "\n";
                        }
                    }
                }
                continue;
            }
            $i++;
        }

        return $out;
    }

    protected function unescapePdfLiteralString(string $raw): string
    {
        $raw = strtr($raw, [
            '\\n' => "\n",
            '\\r' => "\r",
            '\\t' => "\t",
            '\\(' => '(',
            '\\)' => ')',
            '\\\\' => '\\',
        ]);
        return (string) preg_replace_callback('/\\\\([0-7]{1,3})/', fn ($m) => chr(octdec($m[1])), $raw);
    }

    protected function rc4Decrypt(string $key, string $data): string
    {
        $s = range(0, 255);
        $j = 0;
        $keyLen = strlen($key);
        if ($keyLen === 0) {
            return $data;
        }
        for ($i = 0; $i < 256; $i++) {
            $j = ($j + $s[$i] + ord($key[$i % $keyLen])) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
        }
        $i = 0;
        $j = 0;
        $out = '';
        $dataLen = strlen($data);
        for ($k = 0; $k < $dataLen; $k++) {
            $i = ($i + 1) & 255;
            $j = ($j + $s[$i]) & 255;
            [$s[$i], $s[$j]] = [$s[$j], $s[$i]];
            $out .= chr(ord($data[$k]) ^ $s[($s[$i] + $s[$j]) & 255]);
        }
        return $out;
    }

    /**
     * Pure-PHP Standard PDF Security Handler (V=1/V=2 R=2/R=3 RC4 dengan user password kosong).
     * Memastikan PDF B/L "Secured" tetap bisa diekstrak walau `pdftotext` tidak terpasang.
     */
    protected function extractTextFromEncryptedPdfPurePhp(string $content): string
    {
        if (!preg_match('/\/Filter\s*\/Standard\b(.*?)>>/s', $content, $encDict)) {
            return '';
        }
        $dict = $encDict[1];
        $r = preg_match('/\/R\s+(\d+)/', $dict, $rm) ? (int) $rm[1] : 2;
        $p = preg_match('/\/P\s+(-?\d+)/', $dict, $pm) ? (int) $pm[1] : 0;
        $keyLenBits = preg_match('/\/Length\s+(\d+)/', $dict, $lm) ? (int) $lm[1] : ($r >= 3 ? 128 : 40);
        $keyBytes = max(5, min(16, intdiv($keyLenBits, 8)));

        $oVal = '';
        if (preg_match('/\/O\s*<([0-9A-Fa-f]+)>/s', $dict, $om)) {
            $oVal = (string) @hex2bin(preg_replace('/\s+/', '', $om[1]));
        }
        if (strlen($oVal) < 32) {
            return '';
        }

        $id0 = '';
        if (preg_match('/\/ID\s*\[\s*<([0-9A-Fa-f]+)>/s', $content, $idm)) {
            $id0 = (string) @hex2bin(preg_replace('/\s+/', '', $idm[1]));
        }

        // Standard PDF Algorithm 2 (empty user password + padding)
        $pad = hex2bin('28bf4e5e4e758a4164004e56fffa01082e2e00b6d0683e802f0ca9fe6453697a');
        $hashInput = $pad . substr($oVal, 0, 32) . pack('V', $p) . $id0;
        if ($r >= 4 && str_contains($dict, '/EncryptMetadata false')) {
            $hashInput .= "\xff\xff\xff\xff";
        }
        $digest = md5($hashInput, true);
        if ($r >= 3) {
            for ($i = 0; $i < 50; $i++) {
                $digest = md5(substr($digest, 0, $keyBytes), true);
            }
        }
        $fileKey = substr($digest, 0, $keyBytes);

        // Dekripsi setiap objek stream PDF secara deterministik (mencegah lintasan antar-endobj & backtracking PCRE)
        $plainText = '';
        $pos = 0;
        while (preg_match('/(\d+)\s+(\d+)\s+obj\b/s', $content, $om, PREG_OFFSET_CAPTURE, $pos)) {
            $objNum = (int) $om[1][0];
            $genNum = (int) $om[2][0];
            $objBodyStart = $om[0][1] + strlen($om[0][0]);
            $endobjPos = strpos($content, 'endobj', $objBodyStart);
            if ($endobjPos === false) {
                break;
            }
            $objChunk = substr($content, $objBodyStart, $endobjPos - $objBodyStart);
            $pos = $endobjPos + 6;

            $streamKeywordPos = strpos($objChunk, 'stream');
            if ($streamKeywordPos === false) {
                continue;
            }
            $objDict = substr($objChunk, 0, $streamKeywordPos);
            if (str_contains($objDict, '/Subtype /Image') || str_contains($objDict, '/Subtype/Image')) {
                continue;
            }

            $dataStart = $streamKeywordPos + 6;
            $chunkLen = strlen($objChunk);
            if ($dataStart < $chunkLen && $objChunk[$dataStart] === "\r") {
                $dataStart++;
            }
            if ($dataStart < $chunkLen && $objChunk[$dataStart] === "\n") {
                $dataStart++;
            }
            $endstreamPos = strrpos($objChunk, 'endstream');
            if ($endstreamPos === false || $endstreamPos <= $dataStart) {
                continue;
            }

            $rawStream = rtrim(substr($objChunk, $dataStart, $endstreamPos - $dataStart), "\r\n");
            if ($rawStream === '' || strlen($rawStream) > 2 * 1024 * 1024) {
                continue;
            }

            $objKeyInput = $fileKey . substr(pack('V', $objNum), 0, 3) . substr(pack('V', $genNum), 0, 2);
            $objKey = substr(md5($objKeyInput, true), 0, min(16, $keyBytes + 5));
            $decrypted = $this->rc4Decrypt($objKey, $rawStream);

            if (str_contains($objDict, '/FlateDecode')) {
                $inflated = @gzuncompress($decrypted);
                if ($inflated === false) {
                    $inflated = @gzinflate($decrypted);
                }
                if ($inflated !== false) {
                    $plainText .= $this->extractOperatorsFromPdfContentStream($inflated);
                }
            } else {
                $plainText .= $this->extractOperatorsFromPdfContentStream($decrypted);
            }
        }

        return $this->normalizeTextToUtf8(trim($plainText));
    }

    /**
     * Preprocessing citra lokal (EXIF auto-orientation, upscaling teks kecil, grayscale & kontras)
     * menggunakan ext-gd + ext-exif sebelum OCR WinRT/Tesseract agar foto miring/pudar terbaca maksimal tanpa AI.
     */
    protected function preprocessImageForOcr(string $path): ?string
    {
        if (!@is_file($path) || !extension_loaded('gd')) {
            return null;
        }

        $info = @getimagesize($path);
        if (!is_array($info) || empty($info[0]) || empty($info[1]) || empty($info[2])) {
            return null;
        }

        $width = (int) $info[0];
        $height = (int) $info[1];
        $type = (int) $info[2];
        if ($width <= 1 || $height <= 1 || $width > 8000 || $height > 8000) {
            return null;
        }

        $img = match ($type) {
            IMAGETYPE_JPEG => @imagecreatefromjpeg($path),
            IMAGETYPE_PNG => @imagecreatefrompng($path),
            IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($path) : false,
            IMAGETYPE_BMP => function_exists('imagecreatefrombmp') ? @imagecreatefrombmp($path) : false,
            default => false,
        };

        if (!$img instanceof \GdImage) {
            return null;
        }

        $modified = false;

        try {
            // 1. Koreksi orientasi EXIF (foto HP yang terputar 90/180/270 derajat)
            if ($type === IMAGETYPE_JPEG && function_exists('exif_read_data')) {
                $exif = @exif_read_data($path);
                $orientation = (int) ($exif['Orientation'] ?? 1);
                if ($orientation === 3) {
                    $rot = @imagerotate($img, 180, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                } elseif ($orientation === 6) {
                    $rot = @imagerotate($img, -90, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                } elseif ($orientation === 8) {
                    $rot = @imagerotate($img, 90, 0);
                    if ($rot instanceof \GdImage) {
                        imagedestroy($img);
                        $img = $rot;
                        $modified = true;
                    }
                }
            }

            // 2. Ratakan transparansi PNG/WEBP ke latar putih agar OCR tidak membaca alpha hitam
            $curW = imagesx($img);
            $curH = imagesy($img);
            $flat = imagecreatetruecolor($curW, $curH);
            if ($flat instanceof \GdImage) {
                $white = imagecolorallocate($flat, 255, 255, 255);
                imagefilledrectangle($flat, 0, 0, $curW, $curH, $white);
                imagecopy($flat, $img, 0, 0, 0, 0, $curW, $curH);
                imagedestroy($img);
                $img = $flat;
            }

            // 3. Upscale resolusi rendah (< 1500px lebar) agar huruf & digit tabel tajam
            if ($curW < 1500) {
                $targetW = min(2400, max(1600, $curW * 2));
                $scaled = @imagescale($img, $targetW, -1, IMG_BICUBIC);
                if ($scaled instanceof \GdImage) {
                    imagedestroy($img);
                    $img = $scaled;
                    $modified = true;
                }
            }

            // 4. Grayscale + penguatan kontras ringan agar teks dokumen pudar/berstempel lebih kontras
            if (@imagefilter($img, IMG_FILTER_GRAYSCALE)) {
                @imagefilter($img, IMG_FILTER_CONTRAST, -18);
                $modified = true;
            }

            if (!$modified) {
                return null;
            }

            $outPath = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_pre_ocr_' . uniqid('', true) . '.png';
            if (@imagepng($img, $outPath, 3) && @is_file($outPath)) {
                return $outPath;
            }
            @unlink($outPath);
            return null;
        } finally {
            imagedestroy($img);
        }
    }

    /**
     * Ekstraksi OCR lokal untuk PDF scan / glyph vektor (misal Form E / B/L scan) & berkas gambar.
     * Windows: WinRT Windows.Data.Pdf + Windows.Media.Ocr dengan rekonstruksi baris tabel spasial.
     * Linux/macOS: pdftoppm + tesseract apabila tersedia.
     *
     * @param  array<int, int>  $onlyPages  1-based page numbers (kosong = otomatis hingga 12 halaman)
     * @return array{text:string,pages:array<int,string>,pages_by_num?:array<int,string>}
     */
    protected function extractTextViaLocalOcr(string $path, bool $isPdf, array $onlyPages = []): array
    {
        if (!@is_file($path)) {
            return ['text' => '', 'pages' => []];
        }

        $onlyPagesFilter = implode(',', array_values(array_unique(array_filter(array_map('intval', $onlyPages), fn ($p) => $p > 0))));
        $preprocessedImg = !$isPdf ? $this->preprocessImageForOcr($path) : null;
        $targetInputPath = $preprocessedImg ?: $path;

        if (PHP_OS_FAMILY === 'Windows') {
            $tmpPs1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_winrt_ocr_' . uniqid('', true) . '.ps1';
            $isPdfFlag = $isPdf ? '1' : '0';
            $psScript = <<<'PS1'
param([string]$TargetPath, [string]$IsPdf, [string]$OnlyPages = "")
$ErrorActionPreference = 'Stop'
[Console]::OutputEncoding = [System.Text.Encoding]::UTF8
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]
Function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(20000) | Out-Null
    $netTask.Result
}
Function AwaitAction($WinRtAction) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtAction))
    $netTask.Wait(20000) | Out-Null
}
Function Format-OcrResultSpatial($ocrRes) {
    $words = New-Object System.Collections.Generic.List[object]
    foreach ($ln in $ocrRes.Lines) {
        if ($ln.Words -and $ln.Words.Count -gt 0) {
            foreach ($w in $ln.Words) {
                $r = $w.BoundingRect
                $words.Add([PSCustomObject]@{
                    Text = $w.Text
                    X = [double]$r.X
                    Y = [double]$r.Y
                    W = [double]$r.Width
                    H = [double]$r.Height
                    Cy = ([double]$r.Y + ([double]$r.Height / 2.0))
                })
            }
        } elseif ($ln.Text) {
            $words.Add([PSCustomObject]@{ Text = $ln.Text; X = 0.0; Y = 0.0; W = 100.0; H = 12.0; Cy = 0.0 })
        }
    }
    if ($words.Count -eq 0) { return @() }
    $sortedByY = $words | Sort-Object Cy, X
    $rows = New-Object System.Collections.Generic.List[object]
    foreach ($w in $sortedByY) {
        $placed = $false
        if ($rows.Count -gt 0) {
            $lastRow = $rows[$rows.Count - 1]
            $tol = [Math]::Max(8.0, $lastRow.AvgH * 0.55)
            if ([Math]::Abs($w.Cy - $lastRow.AvgCy) -le $tol) {
                $lastRow.Words.Add($w)
                $cnt = $lastRow.Words.Count
                $lastRow.AvgCy = (($lastRow.AvgCy * ($cnt - 1)) + $w.Cy) / $cnt
                $lastRow.AvgH = (($lastRow.AvgH * ($cnt - 1)) + $w.H) / $cnt
                $placed = $true
            }
        }
        if (-not $placed) {
            $list = New-Object System.Collections.Generic.List[object]
            $list.Add($w)
            $rows.Add([PSCustomObject]@{ AvgCy = $w.Cy; AvgH = $w.H; Words = $list })
        }
    }
    $outLines = @()
    foreach ($row in $rows) {
        $rowWords = $row.Words | Sort-Object X
        $sb = New-Object System.Text.StringBuilder
        $prevRight = $null
        foreach ($rw in $rowWords) {
            if ($null -ne $prevRight) {
                $gap = $rw.X - $prevRight
                $charW = [Math]::Max(4.0, $rw.W / [Math]::Max(1, $rw.Text.Length))
                if ($gap -gt ($charW * 2.2)) {
                    [void]$sb.Append("  ")
                } else {
                    [void]$sb.Append(" ")
                }
            }
            [void]$sb.Append($rw.Text)
            $prevRight = $rw.X + $rw.W
        }
        $lineStr = $sb.ToString().Trim()
        if ($lineStr -ne "") { $outLines += $lineStr }
    }
    return $outLines
}
[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime] | Out-Null
[Windows.Media.Ocr.OcrEngine,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
$engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromUserProfileLanguages()
if (-not $engine) {
    [Windows.Globalization.Language,Windows.Globalization,ContentType=WindowsRuntime] | Out-Null
    $fallbackLang = New-Object Windows.Globalization.Language("en-US")
    $engine = [Windows.Media.Ocr.OcrEngine]::TryCreateFromLanguage($fallbackLang)
}
if (-not $engine) { exit 0 }
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($TargetPath)) ([Windows.Storage.StorageFile])
if ($IsPdf -eq '1') {
    [Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime] | Out-Null
    $pdfDoc = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
    $total = [int]$pdfDoc.PageCount
    $pageList = @()
    if ($OnlyPages -ne "") {
        $pageList = $OnlyPages.Split(',') | ForEach-Object { [int]$_ } | Where-Object { $_ -ge 1 -and $_ -le $total }
    } else {
        $maxPages = [Math]::Min(12, $total)
        for ($p = 1; $p -le $maxPages; $p++) { $pageList += $p }
    }
    foreach ($pNum in $pageList) {
        $page = $pdfDoc.GetPage([uint32]($pNum - 1))
        $memStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
        $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
        $targetW = [Math]::Max(2400, [Math]::Min(3600, [int]($page.Size.Width * 2.5)))
        $opts.DestinationWidth = [uint32]$targetW
        AwaitAction ($page.RenderToStreamAsync($memStream, $opts))
        $memStream.Seek(0)
        $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($memStream)) ([Windows.Graphics.Imaging.BitmapDecoder])
        $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
        $res = Await ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
        Write-Output "=== OCR_PAGE_$($pNum) ==="
        Format-OcrResultSpatial $res | ForEach-Object { Write-Output $_ }
        $memStream.Dispose()
        $page.Dispose()
    }
} else {
    $stream = Await ($file.OpenAsync([Windows.Storage.FileAccessMode]::Read)) ([Windows.Storage.Streams.IRandomAccessStream])
    $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($stream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $res = Await ($engine.RecognizeAsync($bitmap)) ([Windows.Media.Ocr.OcrResult])
    Write-Output "=== OCR_PAGE_1 ==="
    Format-OcrResultSpatial $res | ForEach-Object { Write-Output $_ }
    $stream.Dispose()
}
PS1;
            try {
                $psBin = $this->findExecutableBinary([
                    'powershell',
                    'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
                    'pwsh',
                    'C:\\Program Files\\PowerShell\\7\\pwsh.exe',
                ]);
                if (!$psBin) {
                    return ['text' => '', 'pages' => []];
                }
                @file_put_contents($tmpPs1, $psScript);
                $winTarget = str_replace('/', '\\', realpath($targetInputPath) ?: $targetInputPath);
                $cmd = escapeshellarg($psBin) . ' -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($tmpPs1) . ' ' . escapeshellarg($winTarget) . ' ' . escapeshellarg($isPdfFlag) . ' ' . escapeshellarg($onlyPagesFilter) . ' 2>NUL';
                $rawOut = @shell_exec($cmd);
                if (is_string($rawOut) && trim($rawOut) !== '') {
                    preg_match_all('/=== OCR_PAGE_(\d+) ===\r?\n([\s\S]*?)(?=(?:=== OCR_PAGE_\d+ ===)|\z)/', $rawOut, $pageMatches, PREG_SET_ORDER);
                    $pages = [];
                    $pagesByNum = [];
                    foreach ($pageMatches as $pm) {
                        $pNum = (int) $pm[1];
                        $pText = trim($pm[2]);
                        if ($pText !== '') {
                            $pagesByNum[$pNum] = $pText;
                            $pages[] = $pText;
                        }
                    }
                    if (!empty($pages)) {
                        return ['text' => implode("\n\n", $pages), 'pages' => $pages, 'pages_by_num' => $pagesByNum];
                    }
                }
            } catch (\Throwable) {
            } finally {
                @unlink($tmpPs1);
                if ($preprocessedImg && @is_file($preprocessedImg)) {
                    @unlink($preprocessedImg);
                }
            }
            return ['text' => '', 'pages' => []];
        }

        // Linux / macOS: tesseract (+ pdftoppm / ghostscript / mutool / JPEG-stream PDF extractor)
        $tesseract = $this->findExecutableBinary(['tesseract', '/usr/bin/tesseract', '/usr/local/bin/tesseract']);
        if (!$tesseract) {
            if ($preprocessedImg && @is_file($preprocessedImg)) {
                @unlink($preprocessedImg);
            }
            return ['text' => '', 'pages' => []];
        }
        $runTesseractOnImage = static function (string $imgFile) use ($tesseract): string {
            $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout -l eng+ind --psm 6 2>/dev/null'));
            if ($out === '') {
                $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout --psm 4 2>/dev/null'));
            }
            if ($out === '') {
                $out = trim((string) @shell_exec(escapeshellarg($tesseract) . ' ' . escapeshellarg($imgFile) . ' stdout 2>/dev/null'));
            }
            return $out;
        };
        if (!$isPdf) {
            try {
                $txt = $runTesseractOnImage($targetInputPath);
                return $txt !== '' ? ['text' => $txt, 'pages' => [$txt], 'pages_by_num' => [1 => $txt]] : ['text' => '', 'pages' => []];
            } finally {
                if ($preprocessedImg && @is_file($preprocessedImg)) {
                    @unlink($preprocessedImg);
                }
            }
        }

        $tmpPrefix = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_ocr_' . uniqid('', true);
        try {
            $firstPage = !empty($onlyPages) ? min($onlyPages) : 1;
            $lastPage = !empty($onlyPages) ? max($onlyPages) : 12;
            $pdftoppm = $this->findExecutableBinary(['pdftoppm', '/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm']);
            if ($pdftoppm) {
                @shell_exec(escapeshellarg($pdftoppm) . " -png -r 220 -f {$firstPage} -l {$lastPage} " . escapeshellarg($path) . ' ' . escapeshellarg($tmpPrefix) . ' 2>/dev/null');
            } else {
                $gs = $this->findExecutableBinary(['gs', '/usr/bin/gs', '/usr/local/bin/gs']);
                if ($gs) {
                    @shell_exec(escapeshellarg($gs) . " -dNOPAUSE -dBATCH -sDEVICE=png16m -r220 -dFirstPage={$firstPage} -dLastPage={$lastPage} -sOutputFile=" . escapeshellarg($tmpPrefix . '-%03d.png') . ' ' . escapeshellarg($path) . ' 2>/dev/null');
                } else {
                    $mutool = $this->findExecutableBinary(['mutool', '/usr/bin/mutool', '/usr/local/bin/mutool']);
                    if ($mutool) {
                        @shell_exec(escapeshellarg($mutool) . ' draw -r 220 -o ' . escapeshellarg($tmpPrefix . '-%d.png') . ' ' . escapeshellarg($path) . " {$firstPage}-{$lastPage} 2>/dev/null");
                    }
                }
            }

            $imgs = glob($tmpPrefix . '*.png') ?: [];
            if (empty($imgs)) {
                $pdfRaw = (string) @file_get_contents($path, false, null, 0, 15 * 1024 * 1024);
                if (preg_match_all('/(\xff\xd8\xff[\s\S]{1000,}?\xff\xd9)/', $pdfRaw, $jpgMatches)) {
                    foreach (array_slice($jpgMatches[1], 0, 12) as $jIdx => $jpgBytes) {
                        $jPath = $tmpPrefix . '_emb_' . ($jIdx + 1) . '.jpg';
                        if (@file_put_contents($jPath, $jpgBytes) !== false) {
                            $imgs[] = $jPath;
                        }
                    }
                }
            }

            natsort($imgs);
            $pages = [];
            $pagesByNum = [];
            $pageIdx = 0;
            foreach ($imgs as $imgPath) {
                $pageIdx++;
                $actualPageNum = $firstPage + $pageIdx - 1;
                if (!empty($onlyPages) && !in_array($actualPageNum, $onlyPages, true)) {
                    continue;
                }
                $pOut = $runTesseractOnImage($imgPath);
                if ($pOut !== '') {
                    $pagesByNum[$actualPageNum] = $pOut;
                    $pages[] = $pOut;
                }
            }
            return !empty($pages) ? ['text' => implode("\n\n", $pages), 'pages' => $pages, 'pages_by_num' => $pagesByNum] : ['text' => '', 'pages' => []];
        } catch (\Throwable) {
            return ['text' => '', 'pages' => []];
        } finally {
            foreach (array_merge(glob($tmpPrefix . '*.png') ?: [], glob($tmpPrefix . '*.jpg') ?: []) as $tmpImg) {
                @unlink($tmpImg);
            }
        }
    }

    /**
     * Render halaman PDF scan menjadi array Data URL JPEG/PNG untuk Vision AI.
     *
     * @return array<int, string>
     */
    public function renderPdfPagesForAi(string $path, int $maxPages = 4): array
    {
        return $this->renderPdfPagesAsDataUrls($path, $maxPages);
    }

    /**
     * Render halaman PDF scan menjadi array Data URL JPEG/PNG untuk dikirim ke Vision AI (maks 4 halaman, <= 4MB/halaman).
     *
     * @return array<int, string>
     */
    protected function renderPdfPagesAsDataUrls(string $path, int $maxPages = 4): array
    {
        if (!@is_file($path) || $maxPages <= 0) {
            return [];
        }

        if (PHP_OS_FAMILY === 'Windows') {
            $tmpPs1 = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_pdf_img_' . uniqid('', true) . '.ps1';
            $psScript = <<<'PS1'
param([string]$TargetPath, [int]$MaxPages = 4)
$ErrorActionPreference = 'Stop'
Add-Type -AssemblyName System.Runtime.WindowsRuntime
$asTaskGeneric = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncOperation`1' })[0]
$asTaskAction = ([System.WindowsRuntimeSystemExtensions].GetMethods() | Where-Object { $_.Name -eq 'AsTask' -and $_.GetParameters().Count -eq 1 -and $_.GetParameters()[0].ParameterType.Name -eq 'IAsyncAction' })[0]
Function Await($WinRtTask, $ResultType) {
    $asTask = $asTaskGeneric.MakeGenericMethod($ResultType)
    $netTask = $asTask.Invoke($null, @($WinRtTask))
    $netTask.Wait(20000) | Out-Null
    $netTask.Result
}
Function AwaitAction($WinRtAction) {
    $netTask = $asTaskAction.Invoke($null, @($WinRtAction))
    $netTask.Wait(20000) | Out-Null
}
[Windows.Storage.StorageFile,Windows.Storage,ContentType=WindowsRuntime] | Out-Null
[Windows.Data.Pdf.PdfDocument,Windows.Data.Pdf,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapDecoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
[Windows.Graphics.Imaging.BitmapEncoder,Windows.Foundation,ContentType=WindowsRuntime] | Out-Null
$file = Await ([Windows.Storage.StorageFile]::GetFileFromPathAsync($TargetPath)) ([Windows.Storage.StorageFile])
$pdfDoc = Await ([Windows.Data.Pdf.PdfDocument]::LoadFromFileAsync($file)) ([Windows.Data.Pdf.PdfDocument])
$count = [Math]::Min($MaxPages, [int]$pdfDoc.PageCount)
for ($i = 0; $i -lt $count; $i++) {
    $page = $pdfDoc.GetPage([uint32]$i)
    $pngStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
    $opts = New-Object Windows.Data.Pdf.PdfPageRenderOptions
    $opts.DestinationWidth = [uint32]1600
    AwaitAction ($page.RenderToStreamAsync($pngStream, $opts))
    $pngStream.Seek(0)
    $decoder = Await ([Windows.Graphics.Imaging.BitmapDecoder]::CreateAsync($pngStream)) ([Windows.Graphics.Imaging.BitmapDecoder])
    $bitmap = Await ($decoder.GetSoftwareBitmapAsync()) ([Windows.Graphics.Imaging.SoftwareBitmap])
    $jpgStream = New-Object Windows.Storage.Streams.InMemoryRandomAccessStream
    $encoder = Await ([Windows.Graphics.Imaging.BitmapEncoder]::CreateAsync([Windows.Graphics.Imaging.BitmapEncoder]::JpegEncoderId, $jpgStream)) ([Windows.Graphics.Imaging.BitmapEncoder])
    $encoder.SetSoftwareBitmap($bitmap)
    AwaitAction ($encoder.FlushAsync())
    $size = [uint32]$jpgStream.Size
    if ($size -gt 0 -and $size -le 4194304) {
        $jpgStream.Seek(0)
        $reader = New-Object Windows.Storage.Streams.DataReader($jpgStream)
        [void](Await ($reader.LoadAsync($size)) ([uint32]))
        $bytes = New-Object byte[] $size
        $reader.ReadBytes($bytes)
        Write-Output ("DATAURL:" + [Convert]::ToBase64String($bytes))
        $reader.Dispose()
    }
    $jpgStream.Dispose()
    $pngStream.Dispose()
    $page.Dispose()
}
PS1;
            try {
                $psBin = $this->findExecutableBinary([
                    'powershell',
                    'C:\\Windows\\System32\\WindowsPowerShell\\v1.0\\powershell.exe',
                    'pwsh',
                    'C:\\Program Files\\PowerShell\\7\\pwsh.exe',
                ]);
                if ($psBin) {
                    @file_put_contents($tmpPs1, $psScript);
                    $winTarget = str_replace('/', '\\', realpath($path) ?: $path);
                    $cmd = escapeshellarg($psBin) . ' -NoProfile -ExecutionPolicy Bypass -File ' . escapeshellarg($tmpPs1) . ' ' . escapeshellarg($winTarget) . ' ' . $maxPages . ' 2>NUL';
                    $out = @shell_exec($cmd);
                    if (is_string($out) && preg_match_all('/^DATAURL:([A-Za-z0-9+\/=]+)$/m', $out, $m)) {
                        return array_map(fn (string $b64) => 'data:image/jpeg;base64,' . $b64, array_slice($m[1], 0, $maxPages));
                    }
                }
            } catch (\Throwable) {
            } finally {
                @unlink($tmpPs1);
            }
            return [];
        }

        $tmpPrefix = sys_get_temp_dir() . DIRECTORY_SEPARATOR . 'genie_vimg_' . uniqid('', true);
        $urls = [];
        try {
            $pdftoppm = $this->findExecutableBinary(['pdftoppm', '/usr/bin/pdftoppm', '/usr/local/bin/pdftoppm']);
            if ($pdftoppm) {
                @shell_exec(escapeshellarg($pdftoppm) . " -jpeg -r 150 -f 1 -l {$maxPages} " . escapeshellarg($path) . ' ' . escapeshellarg($tmpPrefix) . ' 2>/dev/null');
            } else {
                $gs = $this->findExecutableBinary(['gs', '/usr/bin/gs', '/usr/local/bin/gs']);
                if ($gs) {
                    @shell_exec(escapeshellarg($gs) . " -dNOPAUSE -dBATCH -sDEVICE=jpeg -r150 -dFirstPage=1 -dLastPage={$maxPages} -sOutputFile=" . escapeshellarg($tmpPrefix . '-%03d.jpg') . ' ' . escapeshellarg($path) . ' 2>/dev/null');
                }
            }
            $imgs = glob($tmpPrefix . '*.jpg') ?: [];
            if (empty($imgs)) {
                $pdfRaw = (string) @file_get_contents($path, false, null, 0, 15 * 1024 * 1024);
                if (preg_match_all('/(\xff\xd8\xff[\s\S]{1000,}?\xff\xd9)/', $pdfRaw, $jpgMatches)) {
                    foreach (array_slice($jpgMatches[1], 0, $maxPages) as $jIdx => $jpgBytes) {
                        $jPath = $tmpPrefix . '_emb_' . ($jIdx + 1) . '.jpg';
                        if (@file_put_contents($jPath, $jpgBytes) !== false) {
                            $imgs[] = $jPath;
                        }
                    }
                }
            }
            natsort($imgs);
            foreach (array_slice($imgs, 0, $maxPages) as $imgPath) {
                $rawBytes = @file_get_contents($imgPath);
                if ($rawBytes !== false) {
                    $u = $this->buildImageDataUrl('image/jpeg', $rawBytes);
                    if ($u !== null) {
                        $urls[] = $u;
                    }
                }
            }
        } catch (\Throwable) {
        } finally {
            foreach (glob($tmpPrefix . '*.jpg') ?: [] as $tmpImg) {
                @unlink($tmpImg);
            }
        }
        return $urls;
    }

}

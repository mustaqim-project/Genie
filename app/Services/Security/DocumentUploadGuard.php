<?php

declare(strict_types=1);

namespace App\Services\Security;

/**
 * Validasi konten file upload secara in-memory sebelum menyentuh disk/temp.
 */
class DocumentUploadGuard
{
    /** @var array<string, list<string>> */
    public const ALLOWED_DOCUMENT_MIMES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/cdfv2', 'application/x-ole-storage'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
        'txt' => ['text/plain'],
    ];

    /** @var array<string, list<string>> */
    public const ALLOWED_BUNDLE_EXTRACT_MIMES = [
        'pdf' => ['application/pdf'],
        'jpg' => ['image/jpeg'],
        'jpeg' => ['image/jpeg'],
        'png' => ['image/png'],
        'webp' => ['image/webp'],
        'bmp' => ['image/bmp', 'image/x-ms-bmp'],
        'xlsx' => ['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'application/zip'],
        'xls' => ['application/vnd.ms-excel', 'application/cdfv2', 'application/x-ole-storage'],
        'csv' => ['text/csv', 'text/plain', 'application/csv', 'text/x-csv'],
        'tsv' => ['text/tab-separated-values', 'text/plain', 'text/tsv'],
        'txt' => ['text/plain'],
        'json' => ['application/json', 'text/plain'],
    ];

    private const OLE2_MAGIC = "\xD0\xCF\x11\xE0\xA1\xB1\x1A\xE1";
    private const ZIP_MAGIC = "PK\x03\x04";

    /**
     * Deteksi MIME type dari buffer memori menggunakan finfo.
     */
    public static function detectMimeFromBytes(string $bytes): string
    {
        if ($bytes === '' || !class_exists(\finfo::class)) {
            return '';
        }

        try {
            $finfo = new \finfo(FILEINFO_MIME_TYPE);
            return strtolower((string) (@$finfo->buffer($bytes) ?: ''));
        } catch (\Throwable) {
            return '';
        }
    }

    /**
     * Validasi ekstensi, MIME type, dan magic bytes di memori sebelum file ditulis ke disk.
     *
     * @param  array<string, list<string>>  $allowedMimesByExt
     * @return array{ok: bool, mime: string, message: string}
     */
    public static function validateBytes(string $ext, string $bytes, array $allowedMimesByExt = self::ALLOWED_DOCUMENT_MIMES): array
    {
        $ext = strtolower($ext);
        $allowedForExt = $allowedMimesByExt[$ext] ?? null;

        if ($allowedForExt === null) {
            return [
                'ok' => false,
                'mime' => '',
                'message' => "Ekstensi file '{$ext}' tidak diizinkan.",
            ];
        }

        if ($bytes === '') {
            return [
                'ok' => false,
                'mime' => '',
                'message' => 'Konten file kosong.',
            ];
        }

        if ($ext === 'xls' && !str_starts_with($bytes, self::OLE2_MAGIC)) {
            return [
                'ok' => false,
                'mime' => '',
                'message' => 'Konten file bukan dokumen spreadsheet OLE2 (.xls) yang valid.',
            ];
        }

        if ($ext === 'xlsx' && !str_starts_with($bytes, self::ZIP_MAGIC)) {
            return [
                'ok' => false,
                'mime' => '',
                'message' => 'Konten file bukan dokumen OOXML (.xlsx) yang valid.',
            ];
        }

        $detectedMime = self::detectMimeFromBytes($bytes);
        if ($detectedMime === '') {
            return [
                'ok' => false,
                'mime' => '',
                'message' => "Tipe MIME file tidak dapat dideteksi untuk ekstensi '{$ext}'.",
            ];
        }

        if (!in_array($detectedMime, $allowedForExt, true)) {
            return [
                'ok' => false,
                'mime' => $detectedMime,
                'message' => "Tipe MIME file ({$detectedMime}) tidak sesuai dengan ekstensi '{$ext}'.",
            ];
        }

        return [
            'ok' => true,
            'mime' => $detectedMime,
            'message' => '',
        ];
    }

    /**
     * Verifikasi struktur arsip OOXML (.xlsx) setelah melewati validasi magic bytes & MIME.
     */
    public static function isValidOoxmlFile(string $path): bool
    {
        if (!class_exists(\ZipArchive::class) || !is_file($path)) {
            return false;
        }

        $zip = new \ZipArchive();
        if ($zip->open($path) !== true) {
            return false;
        }

        try {
            return $zip->locateName('[Content_Types].xml') !== false
                && ($zip->locateName('xl/workbook.xml') !== false || $zip->locateName('xl/worksheets/sheet1.xml') !== false);
        } finally {
            $zip->close();
        }
    }
}

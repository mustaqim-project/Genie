<?php

declare(strict_types=1);

namespace App\Services\Security;

class CsvSanitizer
{
    /**
     * Netralkan potensi CSV / Excel Formula Injection pada sel teks
     * dengan menjaga angka murni (termasuk angka negatif finansial).
     */
    public static function escapeCell(mixed $value): string
    {
        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '0';
        }

        $str = (string) $value;
        if ($str === '' || is_numeric($str)) {
            return $str;
        }

        if (preg_match('/^[\s]*[=+\-@\t\r]/', $str) === 1) {
            return "'" . $str;
        }

        return $str;
    }

    /**
     * Terapkan escapeCell ke seluruh kolom dalam satu baris CSV.
     *
     * @param  array<int|string, mixed>  $row
     * @return array<int|string, string>
     */
    public static function escapeRow(array $row): array
    {
        return array_map([self::class, 'escapeCell'], $row);
    }

    /**
     * Sanitasi nama berkas unduhan untuk mencegah header injection.
     */
    public static function sanitizeFilename(string $name, string $fallback = 'export.csv'): string
    {
        $clean = preg_replace('/[^A-Za-z0-9._-]/', '_', basename($name));

        return ($clean !== null && $clean !== '') ? $clean : $fallback;
    }
}

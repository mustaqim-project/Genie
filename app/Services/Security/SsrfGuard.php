<?php

declare(strict_types=1);

namespace App\Services\Security;

class SsrfGuard
{
    /**
     * Validasi URL endpoint eksternal agar tidak mengarah ke loopback, IP privat/reserved,
     * metadata cloud, atau mengandung kredensial tertanam.
     *
     * @param  array<int, string>|null  $allowedSchemes
     */
    public static function isSafeExternalEndpoint(string $url, ?array $allowedSchemes = null): bool
    {
        $url = trim($url);
        if ($url === '' || preg_match('/[\x00-\x1F\x7F]/', $url) === 1) {
            return false;
        }

        $parts = @parse_url($url);
        if (!is_array($parts)) {
            return false;
        }

        if (isset($parts['user']) || isset($parts['pass'])) {
            return false;
        }

        $scheme = strtolower((string) ($parts['scheme'] ?? ''));
        $schemes = $allowedSchemes ?? ['http', 'https'];
        if (!in_array($scheme, $schemes, true)) {
            return false;
        }

        $host = (string) ($parts['host'] ?? '');

        return self::isSafeExternalHost($host);
    }

    /**
     * Validasi hostname / IP eksternal tanpa resolusi DNS langsung agar domain API/CDN eksternal
     * tidak pernah terblokir oleh WARP, VPN, atau DNS64 lokal, sambil tetap memblokir host/IP privat literal.
     */
    public static function isSafeExternalHost(string $host): bool
    {
        $normalized = strtolower(trim($host, " \t\n\r\0\x0B[]"));
        if ($normalized === '' || preg_match('/[\x00-\x20\x7F\/\\\\@?#]/', $normalized) === 1) {
            return false;
        }

        $normalized = rtrim($normalized, '.');
        if ($normalized === '' || str_starts_with($normalized, '.')) {
            return false;
        }

        if (config('security.ssrf_allow_private_endpoints', false)) {
            return true;
        }

        $blockedHosts = [
            'localhost',
            '127.0.0.1',
            '::1',
            '0.0.0.0',
            '169.254.169.254',
            '169.254.170.2',
            'metadata.google.internal',
            'metadata.goog',
        ];
        if (in_array($normalized, $blockedHosts, true)) {
            return false;
        }

        $blockedSuffixes = app()->isProduction()
            ? ['.local', '.internal', '.localhost', '.localdomain']
            : ['.internal', '.localhost', '.localdomain'];
        foreach ($blockedSuffixes as $suffix) {
            if (str_ends_with($normalized, $suffix)) {
                return false;
            }
        }

        // Jika host adalah literal IP (IPv4 atau IPv6)
        if (filter_var($normalized, FILTER_VALIDATE_IP) !== false) {
            return self::isPublicIp($normalized);
        }

        // Tolak format host numerik non-standar (octal/hex/integer IP seperti 0x7f000001 atau 2130706433)
        if (preg_match('/^(?:0x[0-9a-f]+|0[0-7]+|[0-9]+)$/i', $normalized) === 1) {
            return false;
        }

        return true;
    }

    /**
     * Pastikan alamat IP berada di rentang publik (menolak privat, reserved, loopback, link-local,
     * serta IPv4-mapped IPv6 seperti ::ffff:127.0.0.1).
     */
    public static function isPublicIp(string $ip): bool
    {
        if (filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false) {
            return false;
        }

        $packed = @inet_pton($ip);
        if ($packed !== false && strlen($packed) === 16) {
            // Cek prefix IPv4-mapped IPv6 (::ffff:0:0/96) atau IPv4-compatible (::/96)
            $prefix12 = substr($packed, 0, 12);
            $isMappedV4 = ($prefix12 === str_repeat("\x00", 10) . "\xff\xff")
                || ($prefix12 === str_repeat("\x00", 12));

            if ($isMappedV4) {
                $embeddedV4 = @inet_ntop(substr($packed, 12, 4));
                if (
                    $embeddedV4 === false
                    || filter_var($embeddedV4, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE) === false
                ) {
                    return false;
                }
            }
        }

        return true;
    }
}

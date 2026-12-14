<?php

namespace App\Services\Email;

class NativeImapClient
{
    private $socket = null;
    private int $tagCounter = 0;

    public function testConnection(array $config): array
    {
        try {
            $this->openAndLogin($config);
            $folders = $this->listFoldersOnOpenSocket();

            return [
                'success' => true,
                'folders' => $folders,
                'message' => 'Koneksi IMAP berhasil diverifikasi (' . count($folders) . ' folder ditemukan).',
            ];
        } catch (\Throwable $e) {
            return [
                'success' => false,
                'folders' => [],
                'message' => 'Gagal terhubung ke IMAP: ' . $e->getMessage(),
            ];
        } finally {
            $this->disconnect();
        }
    }

    /**
     * Fetch recent RFC 2822 messages from an IMAP mailbox folder cleanly over pure PHP sockets.
     *
     * @return array<int, array<string, mixed>>
     */
    public function fetchRecentMessages(array $config, string $folder = 'INBOX', int $limit = 25, ?int $sinceUid = null): array
    {
        try {
            $this->openAndLogin($config);
            $safeFolder = str_replace(['"', "\r", "\n"], '', $folder ?: 'INBOX');
            $selectLines = $this->command("SELECT \"{$safeFolder}\"");
            if (!$this->isTaggedOk($selectLines)) {
                throw new \RuntimeException("Tidak dapat membuka folder IMAP '{$safeFolder}'.");
            }

            $searchCrit = ($sinceUid && $sinceUid > 0) ? "UID " . ($sinceUid + 1) . ":*" : 'ALL';
            $searchLines = $this->command("UID SEARCH {$searchCrit}");
            $uids = $this->parseSearchUids($searchLines);

            if ($sinceUid && $sinceUid > 0) {
                $uids = array_values(array_filter($uids, fn (int $u) => $u > $sinceUid));
            }
            if (empty($uids)) {
                return [];
            }

            // Take latest $limit UIDs
            if (count($uids) > $limit) {
                $uids = array_slice($uids, -$limit);
            }

            $messages = [];
            foreach ($uids as $uid) {
                $rawMime = $this->fetchSingleRawMessage($uid);
                if ($rawMime !== null) {
                    $parsed = $this->parseRawMimeMessage($rawMime);
                    $parsed['imap_uid'] = (string) $uid;
                    $parsed['imap_folder'] = $safeFolder;
                    $messages[] = $parsed;
                }
            }

            return $messages;
        } finally {
            $this->disconnect();
        }
    }

    protected function openAndLogin(array $config): void
    {
        $host = trim((string) ($config['imap_host'] ?? ''));
        $port = (int) ($config['imap_port'] ?? 993);
        $enc = strtolower((string) ($config['imap_encryption'] ?? 'ssl'));
        $username = (string) ($config['imap_username'] ?? '');
        $password = (string) ($config['imap_password'] ?? '');
        $timeout = max(5, min(60, (int) ($config['imap_timeout'] ?? 15)));

        if ($host === '' || $username === '' || $password === '') {
            throw new \InvalidArgumentException('Host, username, atau password IMAP belum lengkap.');
        }

        if (!\App\Services\Security\SsrfGuard::isSafeExternalHost($host)) {
            throw new \InvalidArgumentException('Host IMAP ditolak oleh proteksi SSRF.');
        }

        $transport = $enc === 'ssl' ? 'ssl://' : 'tcp://';
        $ctx = stream_context_create([
            'ssl' => [
                'verify_peer' => true,
                'verify_peer_name' => true,
            ],
        ]);

        $errno = 0;
        $errstr = '';
        $sock = @stream_socket_client("{$transport}{$host}:{$port}", $errno, $errstr, $timeout, STREAM_CLIENT_CONNECT, $ctx);
        if (!$sock) {
            throw new \RuntimeException("Socket IMAP gagal ({$errno}): {$errstr}");
        }
        stream_set_timeout($sock, $timeout);
        $this->socket = $sock;
        $this->tagCounter = 0;

        // Read server greeting (* OK ...)
        $greeting = fgets($this->socket, 8192);
        if (!is_string($greeting) || !preg_match('/^\*\s+(OK|PREAUTH)/i', $greeting)) {
            throw new \RuntimeException('Server IMAP tidak mengembalikan greeting OK.');
        }

        if ($enc === 'tls') {
            $tlsResp = $this->command('STARTTLS');
            if (!$this->isTaggedOk($tlsResp)) {
                throw new \RuntimeException('Server IMAP menolak STARTTLS.');
            }
            $cryptoOk = @stream_socket_enable_crypto($this->socket, true, STREAM_CRYPTO_METHOD_TLS_CLIENT);
            if (!$cryptoOk) {
                throw new \RuntimeException('Negosiasi enkripsi STARTTLS IMAP gagal.');
            }
        }

        $u = str_replace(['\\', '"'], ['\\\\', '\\"'], $username);
        $p = str_replace(['\\', '"'], ['\\\\', '\\"'], $password);
        $loginResp = $this->command("LOGIN \"{$u}\" \"{$p}\"");
        if (!$this->isTaggedOk($loginResp)) {
            throw new \RuntimeException('Autentikasi LOGIN IMAP ditolak server.');
        }
    }

    protected function listFoldersOnOpenSocket(): array
    {
        $lines = $this->command('LIST "" "*"');
        $folders = [];
        foreach ($lines as $line) {
            if (preg_match('/^\*\s+LIST\s+\([^)]*\)\s+(?:"[^"]*"|NIL)\s+"?([^"\r\n]+)"?/i', $line, $m)) {
                $folders[] = trim($m[1]);
            }
        }

        return array_values(array_unique($folders));
    }

    protected function disconnect(): void
    {
        if (is_resource($this->socket)) {
            try {
                @fwrite($this->socket, 'Z999 LOGOUT' . "\r\n");
            } catch (\Throwable) {
            }
            @fclose($this->socket);
        }
        $this->socket = null;
    }

    /**
     * @return array<int, string>
     */
    protected function command(string $cmd): array
    {
        if (!is_resource($this->socket)) {
            throw new \RuntimeException('Koneksi IMAP belum aktif.');
        }

        $tag = sprintf('A%04d', ++$this->tagCounter);
        fwrite($this->socket, "{$tag} {$cmd}\r\n");

        $lines = [];
        while (!feof($this->socket)) {
            $line = fgets($this->socket, 16384);
            if ($line === false) {
                break;
            }
            $lines[] = rtrim($line, "\r\n");
            if (preg_match('/^' . preg_quote($tag, '/') . '\s+(OK|NO|BAD)\b/i', $line)) {
                break;
            }
        }

        return $lines;
    }

    protected function isTaggedOk(array $lines): bool
    {
        if (empty($lines)) {
            return false;
        }
        $last = end($lines);

        return is_string($last) && (bool) preg_match('/^A\d{4}\s+OK\b/i', $last);
    }

    /**
     * @return array<int, int>
     */
    protected function parseSearchUids(array $lines): array
    {
        $uids = [];
        foreach ($lines as $line) {
            if (preg_match('/^\*\s+SEARCH\s*(.*)$/i', $line, $m)) {
                foreach (preg_split('/\s+/', trim($m[1])) ?: [] as $tok) {
                    if (ctype_digit($tok)) {
                        $uids[] = (int) $tok;
                    }
                }
            }
        }

        return $uids;
    }

    protected function fetchSingleRawMessage(int $uid): ?string
    {
        if (!is_resource($this->socket)) {
            return null;
        }
        $tag = sprintf('A%04d', ++$this->tagCounter);
        fwrite($this->socket, "{$tag} UID FETCH {$uid} (BODY.PEEK[])\r\n");

        $rawBuffer = '';
        $capturing = false;
        $remaining = 0;

        while (!feof($this->socket)) {
            if ($capturing && $remaining > 0) {
                $chunk = fread($this->socket, min(65536, $remaining));
                if ($chunk === false || $chunk === '') {
                    break;
                }
                $rawBuffer .= $chunk;
                $remaining -= strlen($chunk);
                if ($remaining <= 0) {
                    $capturing = false;
                }
                continue;
            }

            $line = fgets($this->socket, 16384);
            if ($line === false) {
                break;
            }

            if (!$capturing && preg_match('/\{(\d+)\}\r?\n?$/', $line, $m)) {
                $remaining = (int) $m[1];
                $capturing = $remaining > 0;
                continue;
            }

            if (preg_match('/^' . preg_quote($tag, '/') . '\s+(OK|NO|BAD)\b/i', $line)) {
                break;
            }
        }

        return $rawBuffer !== '' ? $rawBuffer : null;
    }

    /**
     * Parse RFC 2822 / MIME raw message bytes into headers, HTML/text bodies, and attachments.
     *
     * @return array<string, mixed>
     */
    public function parseRawMimeMessage(string $raw): array
    {
        $raw = str_replace("\r\n", "\n", $raw);
        [$headerBlock, $bodyBlock] = array_pad(explode("\n\n", $raw, 2), 2, '');
        $headers = $this->parseHeaders($headerBlock);

        $fromList = $this->parseAddressList($headers['from'] ?? '');
        $from = $fromList[0] ?? ['email' => 'unknown@external.local', 'name' => null];

        $contentType = $headers['content-type'] ?? 'text/plain; charset=utf-8';
        $encoding = strtolower(trim($headers['content-transfer-encoding'] ?? '7bit'));

        $parsed = [
            'message_id' => $this->normalizeMessageId($headers['message-id'] ?? ''),
            'in_reply_to' => $this->normalizeMessageId($headers['in-reply-to'] ?? ''),
            'references_header' => trim((string) ($headers['references'] ?? '')),
            'from_address' => $from['email'],
            'from_name' => $from['name'],
            'reply_to' => ($this->parseAddressList($headers['reply-to'] ?? '')[0]['email'] ?? null),
            'to_addresses' => array_column($this->parseAddressList($headers['to'] ?? ''), 'email'),
            'cc_addresses' => array_column($this->parseAddressList($headers['cc'] ?? ''), 'email'),
            'subject' => $this->decodeMimeHeader($headers['subject'] ?? '(Tanpa Subjek)'),
            'received_at' => !empty($headers['date']) ? date('Y-m-d H:i:s', strtotime($headers['date']) ?: time()) : now()->toDateTimeString(),
            'body_html' => null,
            'body_text' => null,
            'attachments' => [],
            'headers_json' => $headers,
        ];

        $this->extractMimeParts($contentType, $encoding, $bodyBlock, $parsed);

        return $parsed;
    }

    /**
     * @return array<string, string>
     */
    protected function parseHeaders(string $headerBlock): array
    {
        $unfolded = preg_replace("/\n[ \t]+/", ' ', $headerBlock) ?? $headerBlock;
        $headers = [];
        foreach (explode("\n", $unfolded) as $line) {
            $pos = strpos($line, ':');
            if ($pos !== false) {
                $name = strtolower(trim(substr($line, 0, $pos)));
                $value = trim(substr($line, $pos + 1));
                $headers[$name] = $value;
            }
        }

        return $headers;
    }

    protected function extractMimeParts(string $contentType, string $encoding, string $body, array &$out, ?string $disposition = null): void
    {
        if (preg_match('/multipart\/[a-z0-9.+-]+;\s*.*?boundary="?([^";\r\n]+)"?/is', $contentType, $m)) {
            $boundary = trim($m[1]);
            $parts = explode('--' . $boundary, $body);
            foreach ($parts as $part) {
                $trimmed = ltrim($part, "\n");
                if ($trimmed === '' || str_starts_with($trimmed, '--')) {
                    continue;
                }
                [$partHeadersRaw, $partBody] = array_pad(explode("\n\n", $trimmed, 2), 2, '');
                $partHeaders = $this->parseHeaders($partHeadersRaw);
                $partCt = $partHeaders['content-type'] ?? 'text/plain; charset=utf-8';
                $partEnc = strtolower(trim($partHeaders['content-transfer-encoding'] ?? '7bit'));
                $partDisp = $partHeaders['content-disposition'] ?? null;
                $partCid = trim((string) ($partHeaders['content-id'] ?? ''), '<>');
                $partDisposition = $partDisp
                    ? ($partDisp . ($partCid ? "; cid={$partCid}" : ''))
                    : ($partCid ? "inline; cid={$partCid}" : null);
                $this->extractMimeParts($partCt, $partEnc, rtrim($partBody, "\n"), $out, $partDisposition);
            }

            return;
        }

        $decoded = $this->decodeTransferEncoding($body, $encoding);
        $charset = 'UTF-8';
        if (preg_match('/charset="?([^";\s]+)"?/i', $contentType, $cm)) {
            $charset = strtoupper(trim($cm[1]));
        }

        $filename = null;
        if ($disposition && preg_match('/filename\*?=(?:UTF-8\'\')?"?([^";\r\n]+)"?/i', $disposition, $fm)) {
            $filename = $this->decodeMimeHeader(rawurldecode(trim($fm[1])));
        } elseif (preg_match('/name="?([^";\r\n]+)"?/i', $contentType, $nm)) {
            $filename = $this->decodeMimeHeader(trim($nm[1]));
        }

        $isAttachment = ($disposition && stripos($disposition, 'attachment') !== false) || ($filename !== null && stripos($contentType, 'text/plain') === false && stripos($contentType, 'text/html') === false);

        if ($isAttachment && $filename !== null) {
            $mime = trim(explode(';', $contentType)[0]);
            $cid = null;
            if ($disposition && preg_match('/cid=([^\s;]+)/i', $disposition, $cidMatch)) {
                $cid = $cidMatch[1];
            }
            $out['attachments'][] = [
                'filename' => basename($filename),
                'mime_type' => $mime ?: 'application/octet-stream',
                'content' => $decoded,
                'size_bytes' => strlen($decoded),
                'content_id' => $cid,
                'is_inline' => $disposition ? stripos($disposition, 'inline') !== false : false,
            ];

            return;
        }

        $utf8 = $this->toUtf8($decoded, $charset);
        if (stripos($contentType, 'text/html') !== false) {
            $out['body_html'] = ($out['body_html'] ? $out['body_html'] . "\n" : '') . $utf8;
        } else {
            $out['body_text'] = ($out['body_text'] ? $out['body_text'] . "\n" : '') . $utf8;
        }
    }

    protected function decodeTransferEncoding(string $body, string $encoding): string
    {
        return match ($encoding) {
            'base64' => base64_decode(preg_replace('/\s+/', '', $body) ?: '', true) ?: '',
            'quoted-printable' => quoted_printable_decode(str_replace("\n", "\r\n", $body)),
            default => $body,
        };
    }

    protected function toUtf8(string $text, string $charset): string
    {
        if ($charset === '' || $charset === 'UTF-8' || $charset === 'US-ASCII') {
            return $text;
        }
        $converted = @mb_convert_encoding($text, 'UTF-8', $charset);

        return is_string($converted) ? $converted : $text;
    }

    protected function decodeMimeHeader(string $value): string
    {
        if ($value === '') {
            return '';
        }
        $decoded = @mb_decode_mimeheader($value);

        return is_string($decoded) ? trim($decoded) : trim($value);
    }

    protected function normalizeMessageId(?string $value): ?string
    {
        $trimmed = trim((string) $value);
        if ($trimmed === '') {
            return null;
        }

        return '<' . trim($trimmed, '<> ') . '>';
    }

    /**
     * @return array<int, array{email: string, name: ?string}>
     */
    protected function parseAddressList(string $raw): array
    {
        $raw = $this->decodeMimeHeader($raw);
        if ($raw === '') {
            return [];
        }

        $items = [];
        $parts = preg_split('/,(?=(?:[^"]*"[^"]*")*[^"]*$)/', $raw) ?: [];
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            if (preg_match('/^(.*?)<([^<>@\s]+@[^<>@\s]+)>$/', $part, $m)) {
                $email = strtolower(trim($m[2]));
                $name = trim($m[1], " \t\"'");
                if (filter_var($email, FILTER_VALIDATE_EMAIL)) {
                    $items[] = ['email' => $email, 'name' => $name !== '' ? $name : null];
                }
            } elseif (filter_var($part, FILTER_VALIDATE_EMAIL)) {
                $items[] = ['email' => strtolower($part), 'name' => null];
            }
        }

        return $items;
    }
}

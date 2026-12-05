<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Domain\Mcp\Support\McpAuthorizationAndRpcService;
use App\Models\McpCredential;
use App\Models\User;
use Illuminate\Console\Command;

class McpServeCommand extends Command
{
    protected $signature = 'mcp:serve
                            {--token= : Plain text token MCP (opsional jika menjalankan dengan --user)}
                            {--user= : Email atau UUID pengguna aktif untuk sesi lokal STDIO}
                            {--once : Baca satu baris JSON-RPC dari stdin lalu keluar}';

    protected $description = 'Jalankan GENIE MCP Server melalui transport STDIO JSON-RPC 2.0 untuk Claude Desktop, Cursor, dan Antigravity.';

    public function handle(McpAuthorizationAndRpcService $rpcService): int
    {
        $credential = null;
        $user = null;

        $token = trim((string) ($this->option('token') ?: ''));
        $userOpt = trim((string) ($this->option('user') ?: ''));

        if ($token !== '') {
            $credential = McpCredential::with('user.roles.permissions')
                ->where('token_hash', hash('sha256', $token))
                ->first();
            if (!$credential || !$credential->isValid() || !$credential->user || !$credential->user->is_active) {
                fwrite(STDERR, json_encode(['error' => 'Unauthorized: Token MCP tidak valid, kedaluwarsa, atau pengguna tidak aktif.']) . "\n");
                return self::FAILURE;
            }
            $credential->markAsUsed();
            $user = $credential->user;
        } elseif ($userOpt !== '') {
            $user = User::with('roles.permissions')
                ->where('id', $userOpt)
                ->orWhere('email', $userOpt)
                ->first();
            if (!$user || !$user->is_active) {
                fwrite(STDERR, json_encode(['error' => "Forbidden: Pengguna '{$userOpt}' tidak ditemukan atau tidak aktif."]) . "\n");
                return self::FAILURE;
            }
        } else {
            fwrite(STDERR, json_encode(['error' => 'Otentikasi wajib: sertakan --token=<token_mcp> atau --user=<email_atau_uuid>.']) . "\n");
            return self::FAILURE;
        }

        $runOnce = (bool) $this->option('once');

        while (($line = fgets(STDIN)) !== false) {
            $trimmed = trim($line);
            if ($trimmed === '') {
                if ($runOnce) {
                    break;
                }
                continue;
            }

            $decoded = json_decode($trimmed, true);
            if (!is_array($decoded)) {
                fwrite(STDOUT, json_encode([
                    'jsonrpc' => '2.0',
                    'id' => null,
                    'error' => ['code' => -32700, 'message' => 'Parse error: JSON tidak valid.'],
                ], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                fflush(STDOUT);
                if ($runOnce) {
                    break;
                }
                continue;
            }

            $response = $rpcService->handleJsonRpc($decoded, $credential, $user, '', 'stdio-mcp');
            if ($response['body'] !== null) {
                fwrite(STDOUT, json_encode($response['body'], JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE) . "\n");
                fflush(STDOUT);
            }

            if ($runOnce) {
                break;
            }
        }

        return self::SUCCESS;
    }
}

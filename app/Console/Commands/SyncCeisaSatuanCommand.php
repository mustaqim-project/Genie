<?php

namespace App\Console\Commands;

use App\Models\CeisaReference;
use App\Services\Ceisa\CeisaClientService;
use Illuminate\Console\Command;
use Illuminate\Support\Str;

class SyncCeisaSatuanCommand extends Command
{
    protected $signature = 'ceisa:sync-satuan';

    protected $description = 'Tarik dan sinkronkan seluruh referensi kode satuan barang resmi dari CEISA 4.0 OpenAPI DJBC ke tabel ceisa_references.';

    public function handle(CeisaClientService $client): int
    {
        if ($client->isMockMode()) {
            $this->warn('Gateway CEISA 4.0 masih dalam mode simulasi (mock_mode=true). Gunakan data lokal UN/ECE Rec 20 via migration atau aktifkan mode live production terlebih dahulu.');
            return self::SUCCESS;
        }

        $endpoint = (string) config('ceisa.endpoints.referensi_satuan', '/referensi/satuan-barang');
        $this->info("Mengambil daftar satuan resmi CEISA 4.0 dari {$endpoint} ...");

        $response = $client->get($endpoint);
        if (!($response['success'] ?? false)) {
            $this->error('Gagal mengambil referensi satuan dari CEISA 4.0: ' . ($response['message'] ?? 'Unknown error'));
            return self::FAILURE;
        }

        $payload = $response['data'] ?? [];
        $rows = [];
        if (is_array($payload)) {
            if (isset($payload['data']) && is_array($payload['data'])) {
                $rows = $payload['data'];
            } elseif (isset($payload['item']) && is_array($payload['item'])) {
                $rows = $payload['item'];
            } elseif (isset($payload['items']) && is_array($payload['items'])) {
                $rows = $payload['items'];
            } elseif (array_is_list($payload)) {
                $rows = $payload;
            }
        }

        if (empty($rows)) {
            $this->warn('Respons CEISA 4.0 tidak memuat baris satuan barang.');
            return self::SUCCESS;
        }

        $now = now();
        $upsertRows = [];
        $seen = [];

        foreach ($rows as $row) {
            if (!is_array($row)) {
                continue;
            }
            $code = strtoupper(trim((string) ($row['kodeSatuan'] ?? $row['kode'] ?? $row['code'] ?? '')));
            $name = trim((string) ($row['namaSatuan'] ?? $row['uraianSatuan'] ?? $row['uraian'] ?? $row['name'] ?? ''));

            if ($code === '' || strlen($code) > 20 || $name === '' || isset($seen[$code])) {
                continue;
            }
            $seen[$code] = true;

            $upsertRows[] = [
                'id' => (string) Str::uuid(),
                'category' => 'satuan',
                'code' => $code,
                'name' => mb_substr($name, 0, 255, 'UTF-8'),
                'version' => 'CEISA40_LIVE',
                'source' => 'DJBC_OPENAPI',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if (empty($upsertRows)) {
            $this->warn('Tidak ada pasangan kode/nama satuan valid pada respons CEISA 4.0.');
            return self::SUCCESS;
        }

        foreach (array_chunk($upsertRows, 250) as $chunk) {
            CeisaReference::upsert(
                $chunk,
                ['category', 'code'],
                ['name', 'version', 'source', 'is_active', 'updated_at']
            );
        }

        CeisaReference::clearCache('satuan');
        $this->info('Berhasil menyinkronkan ' . count($upsertRows) . ' kode satuan barang resmi dari CEISA 4.0 DJBC.');

        return self::SUCCESS;
    }
}

<?php

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ceisa_references')) {
            return;
        }

        $official = config('ceisa.kantor_pabean', []);
        $now = now();

        foreach ($official as $code => $name) {
            $existing = DB::table('ceisa_references')
                ->where('category', 'kantor_pabean')
                ->where('code', (string) $code)
                ->first();

            if ($existing) {
                DB::table('ceisa_references')
                    ->where('id', $existing->id)
                    ->update([
                        'name' => $name,
                        'is_active' => true,
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
            } else {
                DB::table('ceisa_references')->insert([
                    'id' => (string) Str::uuid(),
                    'category' => 'kantor_pabean',
                    'code' => (string) $code,
                    'name' => $name,
                    'source' => 'DJBC_OFFICIAL',
                    'is_active' => true,
                    'created_at' => $now,
                    'updated_at' => $now,
                ]);
            }
        }

        // Nonaktifkan kode seeder lama yang salah kaprah jika belum digantikan oleh kode resmi
        $staleLegacyNames = [
            '020700' => 'KPPBC TMP B Dumai',
            '021000' => 'KPPBC TMP B Pekanbaru',
            '021100' => 'KPPBC TMP B Kuala Namu',
            '030200' => 'KPPBC TMP B Palembang',
            '030300' => 'KPPBC TMP B Bandar Lampung',
            '040700' => 'KPPBC TMP A Bekasi',
            '040800' => 'KPPBC TMP A Tangerang',
            '041200' => 'KPPBC TMP Cikarang',
            '060200' => 'KPPBC TMP B Surakarta',
            '060800' => 'KPPBC TMP B Yogyakarta',
            '090300' => 'KPPBC TMP B Samarinda',
            '130100' => 'KPPBC TMP C Jayapura',
        ];
        foreach ($staleLegacyNames as $staleCode => $staleName) {
            DB::table('ceisa_references')
                ->where('category', 'kantor_pabean')
                ->where('code', $staleCode)
                ->where('name', $staleName)
                ->update(['is_active' => false, 'updated_at' => $now]);
        }

        CeisaReference::clearCache('kantor_pabean');

        // Perbaiki kode_kantor & nama_kantor pada dokumen yang sudah tersimpan
        if (Schema::hasTable('ceisa_documents')) {
            CeisaDocument::query()->chunkById(100, function ($docs) {
                foreach ($docs as $doc) {
                    $raw = is_array($doc->raw_payload) ? $doc->raw_payload : [];
                    $resolvedCode = CeisaReference::normalizeKodeKantor($doc->kode_kantor)
                        ?? CeisaReference::normalizeKodeKantor($raw['kodeKantor'] ?? ($raw['header']['kodeKantor'] ?? null))
                        ?? config('ceisa.company.default_kode_kantor', '040300');
                    $resolvedName = CeisaReference::resolveKantorName($resolvedCode);

                    if ($doc->kode_kantor !== $resolvedCode || $doc->nama_kantor !== $resolvedName) {
                        $doc->update([
                            'kode_kantor' => $resolvedCode,
                            'nama_kantor' => $resolvedName,
                        ]);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // Idempotent data correction
    }
};

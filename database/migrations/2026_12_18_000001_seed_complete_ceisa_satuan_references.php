<?php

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

        $seedMap = CeisaReference::defaultSatuanSeedMap();
        if (empty($seedMap)) {
            return;
        }

        $hasSoftDeletes = Schema::hasColumn('ceisa_references', 'deleted_at');
        $existingRows = DB::table('ceisa_references')
            ->where('category', 'satuan')
            ->get($hasSoftDeletes ? ['code', 'deleted_at'] : ['code']);

        $activeCodes = [];
        $trashedCodes = [];
        foreach ($existingRows as $row) {
            $c = strtoupper(trim((string) $row->code));
            if ($c === '') {
                continue;
            }
            if ($hasSoftDeletes && $row->deleted_at !== null) {
                $trashedCodes[$c] = true;
            } else {
                $activeCodes[$c] = true;
            }
        }

        $now = now();
        $toRestore = [];
        $toInsert = [];

        foreach ($seedMap as $rawCode => $name) {
            $normalizedCode = strtoupper(trim((string) $rawCode));
            if ($normalizedCode === '' || strlen($normalizedCode) > 20 || isset($activeCodes[$normalizedCode])) {
                continue;
            }

            if (isset($trashedCodes[$normalizedCode])) {
                $toRestore[] = $normalizedCode;
                continue;
            }

            $toInsert[] = [
                'id' => (string) Str::uuid(),
                'category' => 'satuan',
                'code' => $normalizedCode,
                'name' => mb_substr((string) $name, 0, 255, 'UTF-8'),
                'version' => 'CEISA40_OFFICIAL',
                'source' => 'CEISA40_UNECE_REC20',
                'is_active' => true,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        if ($hasSoftDeletes && !empty($toRestore)) {
            foreach (array_chunk($toRestore, 250) as $restoreChunk) {
                DB::table('ceisa_references')
                    ->where('category', 'satuan')
                    ->whereIn('code', $restoreChunk)
                    ->update([
                        'is_active' => true,
                        'deleted_at' => null,
                        'updated_at' => $now,
                    ]);
            }
        }

        foreach (array_chunk($toInsert, 250) as $insertChunk) {
            DB::table('ceisa_references')->insert($insertChunk);
        }

        CeisaReference::clearCache('satuan');
    }

    public function down(): void
    {
        // Referensi master satuan bersifat aditif dan non-destruktif saat rollback.
    }
};

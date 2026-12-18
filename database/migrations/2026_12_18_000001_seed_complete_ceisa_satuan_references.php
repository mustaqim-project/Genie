<?php

use App\Models\CeisaReference;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (!Schema::hasTable('ceisa_references')) {
            return;
        }

        foreach (CeisaReference::defaultSatuanSeedMap() as $code => $name) {
            $normalizedCode = strtoupper(trim((string) $code));
            if ($normalizedCode === '') {
                continue;
            }

            $existingActive = CeisaReference::query()
                ->where('category', 'satuan')
                ->where('code', $normalizedCode)
                ->first();

            if ($existingActive) {
                continue;
            }

            $trashed = CeisaReference::onlyTrashed()
                ->where('category', 'satuan')
                ->where('code', $normalizedCode)
                ->first();

            if ($trashed) {
                $trashed->forceFill([
                    'name' => $name,
                    'version' => $trashed->version ?: 'CEISA40_OFFICIAL',
                    'source' => $trashed->source ?: 'CEISA40_UNECE_REC20',
                    'is_active' => true,
                    'deleted_at' => null,
                ])->save();
            } else {
                CeisaReference::create([
                    'category' => 'satuan',
                    'code' => $normalizedCode,
                    'name' => $name,
                    'version' => 'CEISA40_OFFICIAL',
                    'source' => 'CEISA40_UNECE_REC20',
                    'is_active' => true,
                ]);
            }
        }

        CeisaReference::clearCache('satuan');
    }

    public function down(): void
    {
        // Referensi master satuan bersifat aditif dan non-destruktif saat rollback.
    }
};

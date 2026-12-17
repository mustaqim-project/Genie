<?php

namespace App\Services\Ceisa;

use App\Models\CeisaDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class CeisaNomorAjuService
{
    /**
     * Generate Nomor Aju 26 digit secara atomic dan inkremental.
     * Pola: [4 digit kantor] [2 digit tipe doc] [6 digit id perusahaan] [8 digit YYYYMMDD] [6 digit sequence]
     */
    public static function generate(string $jenisDoc, ?string $kodeKantor = null): string
    {
        $ctx = self::resolveContext($jenisDoc, $kodeKantor);
        $ajuPrefix = $ctx['ajuPrefix'];
        $sequenceKey = $ctx['sequenceKey'];
        $floorSeq = $ctx['floorSeq'];

        $maxFromDocs = static fn (): int => self::findMaxSequenceFromDocuments(
            $ctx['kantor4'],
            $ctx['jenisDoc'],
            $ctx['idPerusahaan'],
            $ajuPrefix,
            $ctx['isContinuous'],
            $ctx['startDate']
        );

        $guardCollision = static function (int $candidate) use ($ajuPrefix): int {
            if (!Schema::hasTable('ceisa_documents')) {
                return $candidate;
            }
            while (CeisaDocument::withTrashed()->where('nomor_aju', $ajuPrefix . str_pad((string) $candidate, 6, '0', STR_PAD_LEFT))->exists()) {
                $candidate++;
            }

            return $candidate;
        };

        try {
            if (Schema::hasTable('ceisa_aju_sequences')) {
                $seq = DB::transaction(function () use ($sequenceKey, $floorSeq, $maxFromDocs, $guardCollision): int {
                    $row = DB::table('ceisa_aju_sequences')->where('prefix', $sequenceKey)->lockForUpdate()->first();
                    $baseSeq = max($row ? (int) $row->last_seq : 0, $maxFromDocs(), $floorSeq);
                    $next = $guardCollision($baseSeq + 1);

                    if (!$row) {
                        DB::table('ceisa_aju_sequences')->insert([
                            'prefix' => $sequenceKey,
                            'last_seq' => $next,
                            'updated_at' => now(),
                        ]);
                    } else {
                        DB::table('ceisa_aju_sequences')->where('prefix', $sequenceKey)->update([
                            'last_seq' => $next,
                            'updated_at' => now(),
                        ]);
                    }

                    return $next;
                });

                return $ajuPrefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
            }
        } catch (\Throwable $e) {
            // Fallback ke query dokumen jika tabel ceisa_aju_sequences belum tersedia atau dalam konteks non-migrasi penuh
        }

        $seq = $guardCollision(max($maxFromDocs(), $floorSeq) + 1);

        return $ajuPrefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Hitung preview Nomor Aju berikutnya secara read-only tanpa menaikkan counter sequence.
     */
    public static function preview(string $jenisDoc, ?string $kodeKantor = null): string
    {
        $ctx = self::resolveContext($jenisDoc, $kodeKantor);
        $ajuPrefix = $ctx['ajuPrefix'];
        $sequenceKey = $ctx['sequenceKey'];
        $floorSeq = $ctx['floorSeq'];

        $rowLast = 0;
        try {
            if (Schema::hasTable('ceisa_aju_sequences')) {
                $rowLast = (int) (DB::table('ceisa_aju_sequences')->where('prefix', $sequenceKey)->value('last_seq') ?? 0);
            }
        } catch (\Throwable $e) {
            $rowLast = 0;
        }

        $maxDoc = self::findMaxSequenceFromDocuments(
            $ctx['kantor4'],
            $ctx['jenisDoc'],
            $ctx['idPerusahaan'],
            $ajuPrefix,
            $ctx['isContinuous'],
            $ctx['startDate']
        );

        $next = max($rowLast, $maxDoc, $floorSeq) + 1;

        try {
            if (Schema::hasTable('ceisa_documents')) {
                while (CeisaDocument::withTrashed()->where('nomor_aju', $ajuPrefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT))->exists()) {
                    $next++;
                }
            }
        } catch (\Throwable $e) {
            // Ignore read-only check errors outside migrated context
        }

        return $ajuPrefix . str_pad((string) $next, 6, '0', STR_PAD_LEFT);
    }

    /**
     * @return array{kantor4: string, jenisDoc: string, idPerusahaan: string, today: string, ajuPrefix: string, startDate: string, isContinuous: bool, sequenceKey: string, floorSeq: int}
     */
    protected static function resolveContext(string $jenisDoc, ?string $kodeKantor): array
    {
        $kantor = trim((string) ($kodeKantor ?? '')) !== ''
            ? (string) $kodeKantor
            : (string) config('ceisa.company.default_kode_kantor', '040300');
        $kantor4 = str_pad(substr($kantor, 0, 4), 4, '0', STR_PAD_RIGHT);
        $jenisDocNorm = str_pad(substr((string) preg_replace('/[^0-9]/', '', $jenisDoc), 0, 2), 2, '0', STR_PAD_LEFT);
        $idPerusahaan = str_pad(substr((string) config('ceisa.company.id_perusahaan', '012345'), 0, 6), 6, '0', STR_PAD_RIGHT);
        $today = now()->format('Ymd');
        $ajuPrefix = "{$kantor4}{$jenisDocNorm}{$idPerusahaan}{$today}";

        $startDate = (string) preg_replace('/[^0-9]/', '', (string) config('ceisa.nomor_aju.continuous_start_date', '20261218'));
        $isContinuous = strlen($startDate) === 8 && $today >= $startDate;
        $startSeq = max(1, (int) config('ceisa.nomor_aju.continuous_start_seq', 1));

        // ceisa_aju_sequences.prefix adalah VARCHAR(20):
        // Mode kontinu memakai prefix 17 karakter ("C" + 2 digit doc + 6 digit id + 8 digit startDate) agar unik & terpisah per jenis dokumen.
        $sequenceKey = $isContinuous
            ? "C{$jenisDocNorm}{$idPerusahaan}{$startDate}"
            : $ajuPrefix;

        return [
            'kantor4' => $kantor4,
            'jenisDoc' => $jenisDocNorm,
            'idPerusahaan' => $idPerusahaan,
            'today' => $today,
            'ajuPrefix' => $ajuPrefix,
            'startDate' => $startDate,
            'isContinuous' => $isContinuous,
            'sequenceKey' => $sequenceKey,
            'floorSeq' => $isContinuous ? ($startSeq - 1) : 0,
        ];
    }

    protected static function findMaxSequenceFromDocuments(
        string $kantor4,
        string $jenisDoc,
        string $idPerusahaan,
        string $ajuPrefix,
        bool $isContinuous,
        string $startDate
    ): int {
        try {
            if (!Schema::hasTable('ceisa_documents')) {
                return 0;
            }
        } catch (\Throwable $e) {
            return 0;
        }

        if (!$isContinuous) {
            $existingAju = CeisaDocument::withTrashed()
                ->where('nomor_aju', 'like', "{$ajuPrefix}%")
                ->pluck('nomor_aju')
                ->map(fn ($num) => (int) substr((string) $num, -6))
                ->toArray();

            return !empty($existingAju) ? max($existingAju) : 0;
        }

        $midMarker = "{$jenisDoc}{$idPerusahaan}";
        $docs = CeisaDocument::withTrashed()
            ->where('nomor_aju', 'like', "____{$midMarker}%")
            ->pluck('nomor_aju');

        $maxSeq = 0;
        foreach ($docs as $num) {
            $s = (string) $num;
            if (strlen($s) !== 26 || substr($s, 4, 8) !== $midMarker) {
                continue;
            }
            $docDate = substr($s, 12, 8);
            if (!ctype_digit($docDate) || $docDate < $startDate) {
                continue;
            }
            if ($kantor4 !== '0000' && substr($s, 0, 4) === '0000') {
                continue;
            }
            $seqVal = (int) substr($s, -6);
            if ($seqVal > $maxSeq) {
                $maxSeq = $seqVal;
            }
        }

        return $maxSeq;
    }
}

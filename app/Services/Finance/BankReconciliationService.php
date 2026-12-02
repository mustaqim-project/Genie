<?php

namespace App\Services\Finance;

use App\Models\BankReconciliationBatch;
use App\Models\BankStatementLine;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use Carbon\Carbon;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use PhpOffice\PhpSpreadsheet\Shared\Date as ExcelDate;

class BankReconciliationService
{
    /**
     * Import mutasi rekening BCA atau Mandiri dari CSV / XLSX pada rentang tanggal [dateFrom, dateTo]
     * dan cocokkan otomatis terhadap CashBankTransaction di sistem.
     */
    public function importAndReconcile(
        UploadedFile $file,
        string $bankCode,
        string $dateFrom,
        string $dateTo,
        ?string $accountId = null,
        ?string $userId = null
    ): BankReconciliationBatch {
        $bankCode = strtoupper($bankCode);
        $from = Carbon::parse($dateFrom)->startOfDay();
        $to = Carbon::parse($dateTo)->endOfDay();

        $parsedRows = $this->parseStatementFile($file, $bankCode, $from, $to);

        return DB::transaction(function () use ($file, $bankCode, $from, $to, $accountId, $userId, $parsedRows) {
            $batch = BankReconciliationBatch::create([
                'account_id' => $accountId,
                'bank_code' => $bankCode,
                'date_from' => $from->toDateString(),
                'date_to' => $to->toDateString(),
                'filename' => $file->getClientOriginalName(),
                'total_lines' => count($parsedRows),
                'uploaded_by_user_id' => $userId,
            ]);

            // Ambil kandidat transaksi sistem yang belum direkonsiliasi pada range +- 3 hari
            $trxQuery = CashBankTransaction::where('reconciled', false)
                ->whereBetween('trx_date', [
                    $from->copy()->subDays(3)->toDateString(),
                    $to->copy()->addDays(3)->toDateString(),
                ]);
            if ($accountId) {
                $trxQuery->where('account_id', $accountId);
            } elseif (in_array($bankCode, ['BCA', 'MANDIRI'], true)) {
                $accIds = CashBankAccount::where('bank', 'like', "%{$bankCode}%")
                    ->orWhere('name', 'like', "%{$bankCode}%")
                    ->pluck('id');
                if ($accIds->isNotEmpty()) {
                    $trxQuery->whereIn('account_id', $accIds);
                }
            }
            $candidates = $trxQuery->orderBy('trx_date')->get();
            $usedTrxIds = [];

            $matchedCount = 0;
            $totalCredit = 0.0;
            $totalDebit = 0.0;

            foreach ($parsedRows as $row) {
                $dir = $row['direction'];
                $amt = (float) $row['amount_idr'];
                if ($dir === 'CR') {
                    $totalCredit += $amt;
                } else {
                    $totalDebit += $amt;
                }

                $matchedTrx = null;
                foreach ($candidates as $cand) {
                    if (in_array($cand->id, $usedTrxIds, true)) {
                        continue;
                    }
                    $candDir = (float) $cand->amount >= 0 ? 'CR' : 'DB';
                    $candAmt = abs((float) $cand->amount);
                    if ($candDir !== $dir || abs($candAmt - $amt) > 0.5) {
                        continue;
                    }
                    $dayDiff = abs(Carbon::parse($cand->trx_date)->diffInDays($row['trx_date']));
                    if ($dayDiff <= 3) {
                        $matchedTrx = $cand;
                        break;
                    }
                }

                $matchStatus = 'UNMATCHED';
                $matchedId = null;
                $matchedLabel = null;

                if ($matchedTrx) {
                    $usedTrxIds[] = $matchedTrx->id;
                    $matchStatus = 'AUTO_MATCHED';
                    $matchedId = $matchedTrx->id;
                    $matchedLabel = trim(($matchedTrx->ref_type ?? 'CASH_BANK') . ': ' . ($matchedTrx->description ?? ''));
                    $matchedTrx->update(['reconciled' => true]);
                    $matchedCount++;
                }

                BankStatementLine::create([
                    'batch_id' => $batch->id,
                    'bank_code' => $bankCode,
                    'trx_date' => $row['trx_date']->toDateString(),
                    'description' => mb_substr($row['description'], 0, 500),
                    'reference_no' => $row['reference_no'],
                    'direction' => $dir,
                    'amount_idr' => $amt,
                    'balance_idr' => $row['balance_idr'],
                    'match_status' => $matchStatus,
                    'matched_trx_id' => $matchedId,
                    'matched_ref_label' => $matchedLabel,
                ]);
            }

            $batch->update([
                'matched_count' => $matchedCount,
                'unmatched_count' => max(0, count($parsedRows) - $matchedCount),
                'total_credit_idr' => $totalCredit,
                'total_debit_idr' => $totalDebit,
            ]);

            return $batch->fresh(['lines']);
        });
    }

    /**
     * Parse CSV / XLSX rekening koran BCA & Mandiri.
     *
     * @return array<int, array{trx_date: Carbon, description: string, reference_no: ?string, direction: string, amount_idr: float, balance_idr: ?float}>
     */
    protected function parseStatementFile(UploadedFile $file, string $bankCode, Carbon $from, Carbon $to): array
    {
        $spreadsheet = IOFactory::load($file->getRealPath());
        $sheet = $spreadsheet->getActiveSheet();
        $rows = $sheet->toArray(null, true, true, true);

        $headerIdx = null;
        $colMap = [];
        foreach ($rows as $rowIdx => $cols) {
            $joined = strtolower(implode(' ', array_map(fn ($v) => trim((string) $v), $cols)));
            if (str_contains($joined, 'tanggal') || str_contains($joined, 'date') || str_contains($joined, 'posting')) {
                $headerIdx = $rowIdx;
                foreach ($cols as $letter => $headerVal) {
                    $norm = strtolower(trim((string) $headerVal));
                    if ($norm !== '') {
                        $colMap[$norm] = $letter;
                    }
                }
                break;
            }
        }

        // Fallback default column mapping if headerless CSV
        $findCol = function (array $candidates, ?string $fallback = null) use ($colMap) {
            foreach ($candidates as $cand) {
                if (isset($colMap[$cand])) {
                    return $colMap[$cand];
                }
            }
            foreach ($colMap as $key => $letter) {
                foreach ($candidates as $cand) {
                    if (str_contains($key, $cand)) {
                        return $letter;
                    }
                }
            }
            return $fallback;
        };

        $dateCol = $findCol(['tanggal', 'tgl', 'posting date', 'value date', 'date'], 'A');
        $descCol = $findCol(['keterangan', 'description', 'remark', 'uraian', 'narrative'], 'B');
        $refCol = $findCol(['referensi', 'ref', 'no ref', 'cabang', 'branch']);
        $debitCol = $findCol(['debit', 'debet', 'db', 'mutasi debit', 'keluar']);
        $creditCol = $findCol(['kredit', 'credit', 'cr', 'mutasi kredit', 'masuk']);
        $mutationCol = $findCol(['mutasi', 'jumlah', 'amount', 'nominal']);
        $typeCol = $findCol(['tipe', 'type', 'dr/cr', 'db/cr']);
        $balanceCol = $findCol(['saldo', 'balance']);

        $results = [];
        foreach ($rows as $rowIdx => $row) {
            if ($headerIdx !== null && $rowIdx <= $headerIdx) {
                continue;
            }

            $rawDate = $row[$dateCol] ?? null;
            $parsedDate = $this->parseDateValue($rawDate);
            if (!$parsedDate) {
                continue;
            }
            if ($parsedDate->lt($from) || $parsedDate->gt($to)) {
                continue;
            }

            $desc = trim((string) ($row[$descCol] ?? ''));
            $refNo = $refCol ? (trim((string) ($row[$refCol] ?? '')) ?: null) : null;

            $debitAmt = $debitCol ? $this->parseNumberValue($row[$debitCol] ?? null) : 0.0;
            $creditAmt = $creditCol ? $this->parseNumberValue($row[$creditCol] ?? null) : 0.0;

            $direction = 'CR';
            $amount = 0.0;

            if ($creditAmt > 0 && $debitAmt <= 0) {
                $direction = 'CR';
                $amount = $creditAmt;
            } elseif ($debitAmt > 0 && $creditAmt <= 0) {
                $direction = 'DB';
                $amount = $debitAmt;
            } elseif ($mutationCol) {
                $mutVal = $this->parseNumberValue($row[$mutationCol] ?? null, allowNegative: true);
                $typeHint = strtoupper(trim((string) ($typeCol ? ($row[$typeCol] ?? '') : '')));
                if (str_contains($typeHint, 'DB') || str_contains($typeHint, 'DR') || str_contains($typeHint, 'DEBIT') || $mutVal < 0) {
                    $direction = 'DB';
                    $amount = abs($mutVal);
                } else {
                    $direction = 'CR';
                    $amount = abs($mutVal);
                }
            }

            if ($amount <= 0) {
                continue;
            }

            $balanceVal = $balanceCol ? $this->parseNumberValue($row[$balanceCol] ?? null) : null;

            $results[] = [
                'trx_date' => $parsedDate,
                'description' => $desc !== '' ? $desc : "{$bankCode} Mutasi",
                'reference_no' => $refNo,
                'direction' => $direction,
                'amount_idr' => $amount,
                'balance_idr' => $balanceVal > 0 ? $balanceVal : null,
            ];
        }

        return $results;
    }

    protected function parseDateValue(mixed $val): ?Carbon
    {
        if ($val === null || $val === '') {
            return null;
        }
        if (is_numeric($val) && (float) $val > 25000) {
            try {
                return Carbon::instance(ExcelDate::excelToDateTimeObject((float) $val));
            } catch (\Throwable) {
            }
        }
        $str = trim((string) $val);
        foreach (['Y-m-d', 'd/m/Y', 'd-m-Y', 'd/m/y', 'd-m-y', 'm/d/Y'] as $fmt) {
            try {
                return Carbon::createFromFormat($fmt, $str)->startOfDay();
            } catch (\Throwable) {
            }
        }
        try {
            return Carbon::parse($str)->startOfDay();
        } catch (\Throwable) {
            return null;
        }
    }

    protected function parseNumberValue(mixed $val, bool $allowNegative = false): float
    {
        if ($val === null || $val === '') {
            return 0.0;
        }
        if (is_int($val) || is_float($val)) {
            return $allowNegative ? (float) $val : abs((float) $val);
        }
        $s = trim((string) $val);
        $s = str_ireplace(['Rp', 'IDR', 'CR', 'DB', ' '], '', $s);
        // Handle Indonesian 1.250.000,00 vs US 1,250,000.00
        if (preg_match('/^\-?\d{1,3}(\.\d{3})+(,\d+)?$/', $s)) {
            $s = str_replace('.', '', $s);
            $s = str_replace(',', '.', $s);
        } elseif (preg_match('/^\-?\d{1,3}(,\d{3})+(\.\d+)?$/', $s)) {
            $s = str_replace(',', '', $s);
        } else {
            $s = str_replace(',', '.', $s);
        }
        $num = (float) preg_replace('/[^0-9\.\-]/', '', $s);
        return $allowNegative ? $num : abs($num);
    }

    public function manualMatch(BankStatementLine $line, CashBankTransaction $trx): void
    {
        DB::transaction(function () use ($line, $trx) {
            $lockedLine = BankStatementLine::lockForUpdate()->findOrFail($line->id);
            $lockedTrx = CashBankTransaction::lockForUpdate()->findOrFail($trx->id);

            if ($lockedTrx->reconciled && $lockedLine->matched_trx_id !== $lockedTrx->id) {
                throw new \DomainException('Transaksi kas/bank ini sudah direkonsiliasi pada baris mutasi lain.');
            }
            if ($lockedLine->matched_trx_id && $lockedLine->matched_trx_id !== $lockedTrx->id) {
                CashBankTransaction::where('id', $lockedLine->matched_trx_id)->update(['reconciled' => false]);
            }

            $lockedLine->update([
                'match_status' => 'MANUAL_MATCHED',
                'matched_trx_id' => $lockedTrx->id,
                'matched_ref_label' => trim(($lockedTrx->ref_type ?? 'MANUAL') . ': ' . ($lockedTrx->description ?? '')),
            ]);
            $lockedTrx->update(['reconciled' => true]);
            $this->refreshBatchCounts($lockedLine->batch_id);
        });
    }

    public function unmatch(BankStatementLine $line): void
    {
        DB::transaction(function () use ($line) {
            if ($line->matched_trx_id) {
                CashBankTransaction::where('id', $line->matched_trx_id)->update(['reconciled' => false]);
            }
            $line->update([
                'match_status' => 'UNMATCHED',
                'matched_trx_id' => null,
                'matched_ref_label' => null,
            ]);
            $this->refreshBatchCounts($line->batch_id);
        });
    }

    protected function refreshBatchCounts(string $batchId): void
    {
        $batch = BankReconciliationBatch::find($batchId);
        if (!$batch) {
            return;
        }
        $total = BankStatementLine::where('batch_id', $batchId)->count();
        $matched = BankStatementLine::where('batch_id', $batchId)->whereIn('match_status', ['AUTO_MATCHED', 'MANUAL_MATCHED'])->count();
        $batch->update([
            'total_lines' => $total,
            'matched_count' => $matched,
            'unmatched_count' => max(0, $total - $matched),
        ]);
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\BankReconciliationBatch;
use App\Models\BankStatementLine;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Services\Finance\BankReconciliationService;
use App\Services\Security\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class BankReconciliationController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.manage|finance.view|finance.cash_bank.manage', only: ['index']),
            new Middleware('permission:finance.export|finance.manage|finance.view|finance.cash_bank.manage', only: ['exportReport']),
            new Middleware('permission:finance.cash_bank.manage|finance.manage|finance.pay', only: ['import', 'manualMatch', 'unmatch']),
        ];
    }

    public function index(Request $request)
    {
        $accounts = CashBankAccount::orderBy('name')->get();
        $batches = BankReconciliationBatch::with('account')->latest()->take(20)->get();

        $activeBatchId = $request->query('batch_id') ?? $batches->first()?->id;
        $activeBatch = $activeBatchId
            ? BankReconciliationBatch::with(['account', 'lines.matchedTransaction'])->find($activeBatchId)
            : null;

        $unreconciledSystemTrx = CashBankTransaction::with('account')
            ->where('reconciled', false)
            ->when($activeBatch, function ($q) use ($activeBatch) {
                $q->whereBetween('trx_date', [
                    $activeBatch->date_from->copy()->subDays(5)->toDateString(),
                    $activeBatch->date_to->copy()->addDays(5)->toDateString(),
                ]);
            })
            ->latest('trx_date')
            ->take(60)
            ->get();

        return view('finance.bank_reconciliation', compact('accounts', 'batches', 'activeBatch', 'unreconciledSystemTrx'));
    }

    public function import(Request $request, BankReconciliationService $reconService)
    {
        if (!Gate::any(['finance.cash_bank.manage', 'finance.manage', 'finance.pay'])) {
            abort(403, 'Akses ditolak: Anda memerlukan izin finance.cash_bank.manage, finance.manage, atau finance.pay.');
        }

        $validated = $request->validate([
            'bank_code' => 'required|in:BCA,MANDIRI',
            'account_id' => 'nullable|uuid|exists:cash_bank_accounts,id',
            'date_from' => 'required|date',
            'date_to' => 'required|date|after_or_equal:date_from',
            'statement_file' => 'required|file|mimes:csv,txt,xlsx,xls|max:15360',
        ]);

        $batch = $reconService->importAndReconcile(
            $request->file('statement_file'),
            $validated['bank_code'],
            $validated['date_from'],
            $validated['date_to'],
            $validated['account_id'] ?? null,
            $request->user()?->id
        );

        return redirect()
            ->route('finance.cash-bank.recon.index', ['batch_id' => $batch->id])
            ->with('success', "Mutasi {$batch->bank_code} ({$batch->total_lines} baris) berhasil diimpor: {$batch->matched_count} cocok otomatis, {$batch->unmatched_count} belum cocok.");
    }

    public function manualMatch(Request $request, string $lineId, BankReconciliationService $reconService)
    {
        $validated = $request->validate([
            'trx_id' => 'required|uuid|exists:cash_bank_transactions,id',
        ]);

        $line = BankStatementLine::findOrFail($lineId);
        $trx = CashBankTransaction::findOrFail($validated['trx_id']);
        $reconService->manualMatch($line, $trx);

        return back()->with('success', 'Baris rekening koran berhasil dipasangkan secara manual.');
    }

    public function unmatch(string $lineId, BankReconciliationService $reconService)
    {
        $line = BankStatementLine::findOrFail($lineId);
        $reconService->unmatch($line);

        return back()->with('success', 'Status pencocokan baris rekening koran dibatalkan.');
    }

    public function exportReport(string $batchId)
    {
        $batch = BankReconciliationBatch::with(['account', 'lines.matchedTransaction'])->findOrFail($batchId);

        $filename = CsvSanitizer::sanitizeFilename('RECON-' . $batch->bank_code . '-' . $batch->date_from->format('Ymd') . '.csv', 'RECON.csv');
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        return response()->stream(function () use ($batch) {
            $out = fopen('php://output', 'w');
            fputcsv($out, ['Bank', 'Tanggal', 'Arah', 'Nominal (IDR)', 'Keterangan Bank', 'Status Match', 'Referensi Sistem']);
            foreach ($batch->lines as $line) {
                fputcsv($out, CsvSanitizer::escapeRow([
                    $line->bank_code,
                    $line->trx_date->format('Y-m-d'),
                    $line->direction,
                    $line->amount_idr,
                    $line->description,
                    $line->match_status,
                    $line->matched_ref_label ?? '-',
                ]));
            }
            fclose($out);
        }, 200, $headers);
    }
}

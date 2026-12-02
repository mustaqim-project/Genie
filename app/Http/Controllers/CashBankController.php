<?php

namespace App\Http\Controllers;

use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class CashBankController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|accounting.view', only: ['index', 'show']),
            new Middleware('permission:finance.manage|accounting.manage', except: ['index', 'show']),
        ];
    }
    /**
     * Dashboard Buku Kas & Bank Real-Time
     * Hak Akses: finance.view
     */
    public function index(Request $request)
    {
        Gate::authorize('finance.view');

        $accounts = CashBankAccount::withSum('transactions as transactions_sum', 'amount')->get();
        $totalLiquidity = $accounts->sum(fn($acc) => $acc->current_balance);

        // Rekapitulasi Arus Kas Bulan Berjalan
        $startOfMonth = now()->startOfMonth();
        $endOfMonth = now()->endOfMonth();

        $totalInThisMonth = (float) CashBankTransaction::where('amount', '>', 0)
            ->whereBetween('trx_date', [$startOfMonth, $endOfMonth])
            ->sum('amount');

        $totalOutThisMonth = (float) abs(CashBankTransaction::where('amount', '<', 0)
            ->whereBetween('trx_date', [$startOfMonth, $endOfMonth])
            ->sum('amount'));

        // Query Mutasi Transaksi
        $query = CashBankTransaction::with('account');

        if ($request->filled('account_id') && $request->account_id !== 'ALL') {
            $query->where('account_id', $request->account_id);
        }

        if ($request->filled('direction')) {
            if ($request->direction === 'IN') {
                $query->where('amount', '>', 0);
            } elseif ($request->direction === 'OUT') {
                $query->where('amount', '<', 0);
            }
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('description', 'like', "%{$s}%")
                  ->orWhere('ref_type', 'like', "%{$s}%");
            });
        }

        $transactions = $query->orderBy('trx_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(15);

        return view('finance.cash_bank_index', compact(
            'accounts',
            'totalLiquidity',
            'totalInThisMonth',
            'totalOutThisMonth',
            'transactions'
        ));
    }

    /**
     * Tambah Rekening Kas / Bank Baru
     * Hak Akses: finance.manage
     */
    public function storeAccount(Request $request)
    {
        Gate::authorize('finance.manage');

        $request->validate([
            'name' => 'required|string|max:100',
            'bank' => 'required|string|max:100',
            'account_no' => 'required|string|max:50|unique:cash_bank_accounts,account_no',
            'initial_balance' => 'nullable|numeric|min:0',
        ]);

        $account = CashBankAccount::create([
            'name' => $request->name,
            'bank' => $request->bank,
            'account_no' => $request->account_no,
        ]);

        if ($request->filled('initial_balance') && (float) $request->initial_balance > 0) {
            DB::transaction(function () use ($account, $request) {
                $trx = CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => now()->toDateString(),
                    'amount' => (float) $request->initial_balance,
                    'description' => 'Saldo awal pembukaan rekening ' . $account->name,
                    'reconciled' => true,
                    'ref_type' => 'OPENING_BALANCE',
                ]);
                app(\App\Services\Accounting\AccountingService::class)->recordCashBankManualMutation(
                    $account,
                    $trx,
                    'OPENING_BALANCE',
                    auth()->id()
                );
            });
        }

        return back()->with('success', "Rekening {$account->name} ({$account->account_no}) berhasil ditambahkan.");
    }

    /**
     * Catat Mutasi Kas Masuk / Keluar Operasional Manual
     * Hak Akses: finance.manage
     */
    public function storeTransaction(Request $request)
    {
        Gate::authorize('finance.manage');

        $request->validate([
            'account_id' => 'required|exists:cash_bank_accounts,id',
            'type' => 'required|in:IN,OUT',
            'amount' => 'required|numeric|min:1',
            'trx_date' => 'required|date',
            'description' => 'required|string|max:255',
            'ref_type' => 'nullable|string|max:50',
        ]);

        $amount = (float) $request->amount;
        $finalAmount = $request->type === 'OUT' ? (-1 * abs($amount)) : abs($amount);

        if (\App\Models\AccountingPeriod::isDateLocked($request->trx_date)) {
            return back()->with('error', "Transaksi ditolak: Tanggal [{$request->trx_date}] berada pada periode akuntansi yang telah DIKUNCI.");
        }

        try {
            DB::transaction(function () use ($request, $amount, $finalAmount) {
                $account = CashBankAccount::lockForUpdate()->findOrFail($request->account_id);
                if ($request->type === 'OUT' && (float) $account->transactions()->sum('amount') < $amount) {
                    throw new \DomainException("Saldo rekening ({$account->name}) tidak mencukupi untuk pengeluaran Rp " . number_format($amount, 0, ',', '.') . '.');
                }

                $trx = CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => $request->trx_date,
                    'amount' => $finalAmount,
                    'description' => $request->description,
                    'reconciled' => false,
                    'ref_type' => $request->ref_type ?? 'MANUAL_CASH',
                ]);

                app(\App\Services\Accounting\AccountingService::class)->recordCashBankManualMutation(
                    $account,
                    $trx,
                    'MANUAL_CASH',
                    auth()->id()
                );
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $typeLabel = $request->type === 'IN' ? 'Kas Masuk' : 'Kas Keluar';
        return back()->with('success', "Mutasi {$typeLabel} sebesar Rp " . number_format($amount, 0, ',', '.') . " berhasil dicatat.");
    }

    /**
     * Pindah Buku / Transfer Antar-Rekening (Inter-Account Transfer)
     * Hak Akses: finance.manage
     */
    public function transfer(Request $request)
    {
        Gate::authorize('finance.manage');

        $request->validate([
            'from_account_id' => 'required|exists:cash_bank_accounts,id|different:to_account_id',
            'to_account_id' => 'required|exists:cash_bank_accounts,id',
            'amount' => 'required|numeric|min:1',
            'transfer_date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        $fromAcc = CashBankAccount::findOrFail($request->from_account_id);
        $toAcc = CashBankAccount::findOrFail($request->to_account_id);
        $amount = (float) $request->amount;

        if (\App\Models\AccountingPeriod::isDateLocked($request->transfer_date)) {
            $msg = "Pindah buku ditolak: Tanggal [{$request->transfer_date}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // Cek kecukupan saldo rekening asal
        if ($fromAcc->current_balance < $amount) {
            return back()->with('error', "Saldo rekening asal ({$fromAcc->name}) tidak mencukupi untuk transfer sebesar Rp " . number_format($amount, 0, ',', '.') . ". Saldo saat ini: Rp " . number_format($fromAcc->current_balance, 0, ',', '.'));
        }

        try {
            DB::transaction(function () use ($fromAcc, $toAcc, $amount, $request) {
                // Lock kedua rekening dalam urutan ID deterministik untuk mencegah deadlock
                $ids = [$fromAcc->id, $toAcc->id];
                sort($ids);
                $locked = CashBankAccount::whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get()->keyBy('id');
                $lockedFrom = $locked->get($fromAcc->id) ?? CashBankAccount::lockForUpdate()->findOrFail($fromAcc->id);
                $lockedTo = $locked->get($toAcc->id) ?? CashBankAccount::lockForUpdate()->findOrFail($toAcc->id);

                if ((float) $lockedFrom->transactions()->sum('amount') < $amount) {
                    throw new \DomainException("Saldo rekening asal ({$lockedFrom->name}) tidak mencukupi untuk transfer Rp " . number_format($amount, 0, ',', '.') . '.');
                }

                $refId = (string) \Illuminate\Support\Str::uuid();
                $memo = $request->notes ? " ({$request->notes})" : '';

                // 1. Pengeluaran di Rekening Asal
                CashBankTransaction::create([
                    'account_id' => $lockedFrom->id,
                    'trx_date' => $request->transfer_date,
                    'amount' => -1 * abs($amount),
                    'description' => "Pindah buku ke {$lockedTo->name}{$memo}",
                    'reconciled' => true,
                    'ref_type' => 'TRANSFER_OUT',
                    'ref_id' => $refId,
                ]);

                // 2. Penerimaan di Rekening Tujuan
                CashBankTransaction::create([
                    'account_id' => $lockedTo->id,
                    'trx_date' => $request->transfer_date,
                    'amount' => abs($amount),
                    'description' => "Pindah buku dari {$lockedFrom->name}{$memo}",
                    'reconciled' => true,
                    'ref_type' => 'TRANSFER_IN',
                    'ref_id' => $refId,
                ]);

                app(\App\Services\Accounting\AccountingService::class)->recordCashBankTransfer(
                    $lockedFrom,
                    $lockedTo,
                    $amount,
                    $request->transfer_date,
                    $refId,
                    $request->notes,
                    auth()->id()
                );
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pindah buku sebesar Rp " . number_format($amount, 0, ',', '.') . " dari {$fromAcc->name} ke {$toAcc->name} berhasil dibukukan.");
    }

    /**
     * Rekonsiliasi Bank (Pencocokan Rekening Koran)
     * Hak Akses: finance.manage
     */
    public function reconcile(string $id)
    {
        Gate::authorize('finance.manage');

        $trx = CashBankTransaction::findOrFail($id);
        $trx->update([
            'reconciled' => !$trx->reconciled,
        ]);

        $status = $trx->reconciled ? 'Telah Direkonsiliasi' : 'Dibatalkan Rekonsiliasi';
        return back()->with('success', "Status transaksi mutasi berhasil diubah: {$status}.");
    }
}

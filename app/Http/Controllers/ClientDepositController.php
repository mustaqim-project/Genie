<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientDepositUsage;
use App\Models\ClientInvoice;
use App\Models\Shipment;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class ClientDepositController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|finance.deposit.manage', only: ['index']),
            new Middleware('permission:finance.view|finance.invoice|finance.deposit.manage', only: ['downloadProof', 'ledger']),
            new Middleware('permission:finance.deposit.manage|finance.invoice|finance.manage', only: ['store', 'deduct', 'confirm', 'refund']),
        ];
    }

    /**
     * Halaman Buku Besar Deposit Klien (MoM Poin 10)
     */
    public function index(Request $request)
    {
        $clientId = $request->query('client_id');
        $status = $request->query('status');

        $depositsQuery = ClientDeposit::with(['client', 'usages.invoice', 'creator'])->latest('tanggal');
        if ($clientId) {
            $depositsQuery->where('client_id', $clientId);
        }
        if ($status) {
            $depositsQuery->where('status', $status);
        }

        $deposits = $depositsQuery->paginate(15);
        $clients = Client::where('is_active', true)->orderBy('name')->get();
        $bankAccounts = \App\Models\CashBankAccount::where('is_active', true)->orderBy('name')->get();

        // Fallback mapping rekening kas/bank dari transaksi kas untuk setoran lama yang belum mengisi rekening_tujuan
        $depositIds = $deposits->pluck('id')->all();
        $depositAccountMap = [];
        if (!empty($depositIds)) {
            $trxRows = \App\Models\CashBankTransaction::with('account')
                ->where('ref_type', 'CLIENT_DEPOSIT')
                ->whereIn('ref_id', $depositIds)
                ->get();
            foreach ($trxRows as $trx) {
                if ($trx->account) {
                    $acc = $trx->account;
                    $depositAccountMap[(string) $trx->ref_id] = trim(
                        ($acc->bank ? $acc->bank . ' — ' : '')
                        . ($acc->account_no ? $acc->account_no . ' ' : '')
                        . ($acc->name ? '(' . $acc->name . ')' : '')
                    );
                }
            }
        }

        // Rekap KPI Deposit
        $totalSaldoAktif = ClientDeposit::whereIn('status', ['CONFIRMED', 'FUNDS_CLEARED'])->sum('saldo_sisa');
        $totalDepositMasuk = ClientDeposit::whereIn('status', ['CONFIRMED', 'FUNDS_CLEARED'])->sum('nominal');
        $totalDepositTerpakai = ClientDepositUsage::sum('nominal_terpakai');

        $recentUsages = ClientDepositUsage::with(['client', 'deposit', 'invoice', 'shipment', 'creator'])
            ->latest('created_at')
            ->limit(10)
            ->get();

        return view('finance.deposits_index', compact(
            'deposits',
            'clients',
            'bankAccounts',
            'depositAccountMap',
            'totalSaldoAktif',
            'totalDepositMasuk',
            'totalDepositTerpakai',
            'recentUsages',
            'clientId',
            'status'
        ));
    }

    /**
     * Simpan Setoran Deposit Klien Baru
     */
    public function store(Request $request)
    {
        $validated = $request->validate([
            'client_id' => 'required|uuid|exists:clients,id',
            'tanggal' => 'required|date',
            'nominal' => 'required|numeric|min:1000',
            'metode_pembayaran' => 'required|string|max:50',
            'bank_name' => 'nullable|string|max:100',
            'cash_bank_account_id' => 'nullable|uuid|exists:cash_bank_accounts,id',
            'rekening_tujuan' => 'nullable|string|max:150',
            'nomor_referensi_bank' => 'nullable|string|max:100',
            'status' => 'nullable|in:PENDING,CONFIRMED,FUNDS_CLEARED',
            'catatan' => 'nullable|string|max:500',
            'bukti_bayar' => 'nullable|file|mimes:jpg,jpeg,png,pdf|max:5120',
        ]);

        $status = $validated['status'] ?? 'CONFIRMED';

        if (
            in_array($status, ['CONFIRMED', 'FUNDS_CLEARED'], true)
            && \App\Models\AccountingPeriod::isDateLocked($validated['tanggal'])
        ) {
            $msg = "Setoran deposit ditolak: Tanggal [{$validated['tanggal']}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->withInput()->with('error', $msg);
        }

        $buktiPath = null;
        if ($request->hasFile('bukti_bayar')) {
            $buktiPath = $request->file('bukti_bayar')->store('deposits', 'private');
        }

        try {
            $deposit = DB::transaction(function () use ($validated, $buktiPath, $status) {
                $account = null;
                if (!empty($validated['cash_bank_account_id'])) {
                    $account = \App\Models\CashBankAccount::find($validated['cash_bank_account_id']);
                }
                if (!$account && !empty($validated['bank_name'])) {
                    $bankLower = strtolower((string) $validated['bank_name']);
                    if (str_contains($bankLower, 'mandiri')) {
                        $account = \App\Models\CashBankAccount::where('bank', 'like', '%Mandiri%')->first();
                    } elseif (str_contains($bankLower, 'kas') || str_contains($bankLower, 'tunai')) {
                        $account = \App\Models\CashBankAccount::where('name', 'like', '%Kas%')->first();
                    } else {
                        $account = \App\Models\CashBankAccount::where('bank', 'like', '%BCA%')->first();
                    }
                }
                if (!$account) {
                    $account = \App\Models\CashBankAccount::where('is_active', true)->first()
                        ?? \App\Models\CashBankAccount::first();
                }

                $resolvedRekening = trim((string) ($validated['rekening_tujuan'] ?? ''));
                if ($resolvedRekening === '' && $account) {
                    $resolvedRekening = trim(
                        ($account->bank ? $account->bank . ' — ' : '')
                        . ($account->account_no ? $account->account_no . ' ' : '')
                        . ($account->name ? '(' . $account->name . ')' : '')
                    );
                }

                $deposit = ClientDeposit::create([
                    'deposit_no' => ClientDeposit::generateDepositNumber(),
                    'client_id' => $validated['client_id'],
                    'tanggal' => $validated['tanggal'],
                    'nominal' => $validated['nominal'],
                    'saldo_sisa' => $validated['nominal'],
                    'metode_pembayaran' => $validated['metode_pembayaran'],
                    'bank_name' => $validated['bank_name'] ?? ($account?->bank ?: null),
                    'rekening_tujuan' => $resolvedRekening !== '' ? $resolvedRekening : null,
                    'nomor_referensi_bank' => $validated['nomor_referensi_bank'] ?? null,
                    'bukti_bayar_path' => $buktiPath,
                    'status' => $status,
                    'catatan' => $validated['catatan'] ?? null,
                    'created_by_user_id' => auth()->id(),
                ]);

                if (in_array($status, ['CONFIRMED', 'FUNDS_CLEARED'], true)) {
                    if ($account) {
                        \App\Models\CashBankTransaction::create([
                            'account_id' => $account->id,
                            'trx_date' => $validated['tanggal'],
                            'amount' => abs((float) $validated['nominal']),
                            'description' => "Penerimaan Deposit Klien {$deposit->deposit_no}",
                            'reconciled' => true,
                            'ref_type' => 'CLIENT_DEPOSIT',
                            'ref_id' => $deposit->id,
                        ]);
                    }

                    app(\App\Services\Accounting\AccountingService::class)->recordClientDepositReceived(
                        $deposit,
                        $account,
                        auth()->id()
                    );
                }

                return $deposit;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        return back()->with('success', "Deposit {$deposit->deposit_no} sebesar Rp " . number_format($deposit->nominal, 0, ',', '.') . " berhasil dicatat.");
    }

    /**
     * Potong Saldo Deposit Klien untuk Membayar Tagihan Invoice / Talangan Biaya
     */
    public function deduct(Request $request)
    {
        $validated = $request->validate([
            'client_deposit_id' => 'required|uuid|exists:client_deposits,id',
            'nominal' => 'required|numeric|min:1',
            'invoice_id' => 'nullable|uuid|exists:client_invoices,id',
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'keterangan' => 'required|string|max:255',
        ]);

        if (\App\Models\AccountingPeriod::isDateLocked(now()->toDateString())) {
            $msg = 'Pemotongan deposit ditolak: Tanggal transaksi hari ini berada pada periode akuntansi yang telah DIKUNCI.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        try {
            DB::transaction(function () use ($validated) {
                $deposit = ClientDeposit::lockForUpdate()->findOrFail($validated['client_deposit_id']);
                if (!in_array($deposit->status, ['CONFIRMED', 'FUNDS_CLEARED'], true)) {
                    throw new \DomainException("Deposit ({$deposit->deposit_no}) belum terkonfirmasi/cleared (status: {$deposit->status}) sehingga tidak dapat dipotong.");
                }

                $nominal = (float) $validated['nominal'];

                if ((float) $deposit->saldo_sisa < $nominal) {
                    throw new \DomainException("Saldo sisa deposit ({$deposit->deposit_no}) tidak mencukupi. Sisa saldo: Rp " . number_format($deposit->saldo_sisa, 0, ',', '.'));
                }

                $inv = null;
                $invRemaining = null;
                if (!empty($validated['invoice_id'])) {
                    $inv = ClientInvoice::lockForUpdate()->findOrFail($validated['invoice_id']);
                    if ((string) $inv->client_id !== (string) $deposit->client_id) {
                        throw new \DomainException("Pemotongan deposit ditolak: Invoice {$inv->invoice_no} bukan milik klien pemilik deposit ({$deposit->deposit_no}).");
                    }
                    if (in_array($inv->status, [ClientInvoice::STATUS_DRAFT, 'PAID', 'VOID', 'CANCELLED'], true)) {
                        throw new \DomainException("Pemotongan deposit ditolak: Invoice {$inv->invoice_no} berstatus {$inv->status}.");
                    }

                    $invRemaining = $inv->sisa_tagihan_idr !== null
                        ? (float) $inv->sisa_tagihan_idr
                        : max(0.0, (float) $inv->total_tagihan_idr - (float) $inv->deposit_deducted_idr);

                    if ($invRemaining <= 0.0) {
                        throw new \DomainException("Pemotongan deposit ditolak: Invoice {$inv->invoice_no} tidak memiliki sisa tagihan.");
                    }

                    if ($nominal > $invRemaining + 0.01) {
                        throw new \DomainException("Nominal potongan deposit melebihi sisa tagihan invoice ({$inv->invoice_no}). Sisa tagihan: Rp " . number_format($invRemaining, 0, ',', '.'));
                    }
                }

                if (!empty($validated['shipment_id'])) {
                    $ship = Shipment::findOrFail($validated['shipment_id']);
                    if ($ship->client_id && (string) $ship->client_id !== (string) $deposit->client_id) {
                        throw new \DomainException("Pemotongan deposit ditolak: Shipment {$ship->project_no} bukan milik klien pemilik deposit.");
                    }
                }

                $saldoSebelum = (float) $deposit->saldo_sisa;
                $saldoSesudah = $saldoSebelum - $nominal;

                $deposit->update([
                    'saldo_sisa' => $saldoSesudah,
                    'status' => ($saldoSesudah <= 0)
                        ? 'DEPLETED'
                        : ($deposit->status === 'FUNDS_CLEARED' ? 'FUNDS_CLEARED' : 'CONFIRMED'),
                ]);

                $usage = ClientDepositUsage::create([
                    'client_deposit_id' => $deposit->id,
                    'client_id' => $deposit->client_id,
                    'client_invoice_id' => $validated['invoice_id'] ?? null,
                    'shipment_id' => $validated['shipment_id'] ?? null,
                    'tanggal' => now(),
                    'nominal_terpakai' => $nominal,
                    'saldo_sebelumnya' => $saldoSebelum,
                    'saldo_setelahnya' => $saldoSesudah,
                    'keterangan' => $validated['keterangan'],
                    'created_by_user_id' => auth()->id(),
                ]);

                // Jika dipotongkan ke Invoice: kurangi sisa_tagihan_idr invoice
                if ($inv) {
                    $newDepositDeducted = (float) $inv->deposit_deducted_idr + $nominal;
                    $newSisa = max(0.0, $invRemaining - $nominal);

                    $inv->update([
                        'deposit_deducted_idr' => $newDepositDeducted,
                        'sisa_tagihan_idr' => $newSisa,
                        'status' => ($newSisa <= 0) ? 'PAID' : 'PARTIALLY_PAID',
                        'paid_at' => ($newSisa <= 0) ? now() : $inv->paid_at,
                    ]);

                    if ($newSisa <= 0 && $inv->shipment) {
                        $inv->shipment->update(['closed_at' => now()]);
                    }
                }

                app(\App\Services\Accounting\AccountingService::class)->recordClientDepositDeducted(
                    $deposit,
                    $usage,
                    $inv,
                    auth()->id()
                );
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Saldo deposit berhasil dipotong sebesar Rp ' . number_format($validated['nominal'], 0, ',', '.') . '.');
    }

    /**
     * Unduh / tampilkan bukti setoran deposit klien secara aman dari disk private (fallback legacy public).
     */
    public function downloadProof(string $id)
    {
        $deposit = ClientDeposit::findOrFail($id);
        if (!$deposit->bukti_bayar_path) {
            abort(404, 'Bukti setoran deposit tidak tersedia.');
        }

        $diskName = Storage::disk('private')->exists($deposit->bukti_bayar_path)
            ? 'private'
            : (Storage::disk('public')->exists($deposit->bukti_bayar_path) ? 'public' : null);

        if (!$diskName) {
            abort(404, 'Berkas bukti setoran tidak ditemukan di storage.');
        }

        return Storage::disk($diskName)->download($deposit->bukti_bayar_path, basename($deposit->bukti_bayar_path));
    }

    /**
     * Konfirmasi / Clear Deposit berstatus PENDING menjadi FUNDS_CLEARED + catat CashBank & GL
     */
    public function confirm(string $id, Request $request)
    {
        $validated = $request->validate([
            'cash_bank_account_id' => 'nullable|uuid|exists:cash_bank_accounts,id',
            'status' => 'nullable|in:CONFIRMED,FUNDS_CLEARED',
        ]);

        try {
            $deposit = DB::transaction(function () use ($id, $validated) {
                $deposit = ClientDeposit::lockForUpdate()->findOrFail($id);
                if (!in_array($deposit->status, ['PENDING', 'CONFIRMED'], true)) {
                    throw new \DomainException("Deposit {$deposit->deposit_no} sudah berstatus {$deposit->status}.");
                }
                if (\App\Models\AccountingPeriod::isDateLocked($deposit->tanggal?->format('Y-m-d') ?? now()->toDateString())) {
                    throw new \DomainException('Konfirmasi deposit ditolak: Tanggal setoran berada pada periode akuntansi terkunci.');
                }

                $wasPending = $deposit->status === 'PENDING';
                $targetStatus = $validated['status'] ?? 'FUNDS_CLEARED';

                $deposit->update([
                    'status' => $targetStatus,
                    'confirmed_by_id' => auth()->id(),
                    'confirmed_at' => now(),
                ]);

                if ($wasPending) {
                    $account = !empty($validated['cash_bank_account_id'])
                        ? \App\Models\CashBankAccount::find($validated['cash_bank_account_id'])
                        : (\App\Models\CashBankAccount::where('bank', 'like', '%BCA%')->first() ?? \App\Models\CashBankAccount::first());

                    if ($account) {
                        \App\Models\CashBankTransaction::create([
                            'account_id' => $account->id,
                            'trx_date' => $deposit->tanggal ?? now()->toDateString(),
                            'amount' => abs((float) $deposit->nominal),
                            'description' => "Penerimaan Deposit Klien {$deposit->deposit_no}",
                            'reconciled' => false,
                            'ref_type' => 'CLIENT_DEPOSIT',
                            'ref_id' => $deposit->id,
                        ]);
                    }

                    app(\App\Services\Accounting\AccountingService::class)->recordClientDepositReceived(
                        $deposit,
                        $account,
                        auth()->id()
                    );
                }

                return $deposit;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Deposit {$deposit->deposit_no} berhasil dikonfirmasi ({$deposit->status}).");
    }

    /**
     * Refund sisa saldo deposit kembali ke klien (dengan lockForUpdate, period lock & jurnal balik)
     */
    public function refund(string $id, Request $request)
    {
        $validated = $request->validate([
            'amount' => 'required|numeric|min:1',
            'cash_bank_account_id' => 'required|uuid|exists:cash_bank_accounts,id',
            'refund_date' => 'nullable|date',
            'reason' => 'required|string|max:255',
        ]);

        $refundDate = $validated['refund_date'] ?? now()->toDateString();
        if (\App\Models\AccountingPeriod::isDateLocked($refundDate)) {
            return back()->with('error', "Refund ditolak: Tanggal [{$refundDate}] berada pada periode akuntansi terkunci.");
        }

        try {
            DB::transaction(function () use ($id, $validated, $refundDate) {
                $deposit = ClientDeposit::lockForUpdate()->findOrFail($id);
                if (!in_array($deposit->status, ['CONFIRMED', 'FUNDS_CLEARED'], true)) {
                    throw new \DomainException("Hanya deposit berstatus CONFIRMED/FUNDS_CLEARED yang dapat direfund.");
                }
                $amt = (float) $validated['amount'];
                if ((float) $deposit->saldo_sisa < $amt) {
                    throw new \DomainException("Nominal refund melebihi saldo sisa deposit.");
                }

                $account = \App\Models\CashBankAccount::lockForUpdate()->findOrFail($validated['cash_bank_account_id']);
                $balance = (float) $account->transactions()->sum('amount');
                if ($balance < $amt) {
                    throw new \DomainException("Saldo rekening [{$account->name}] tidak mencukupi untuk refund.");
                }

                $saldoSebelum = (float) $deposit->saldo_sisa;
                $saldoSesudah = max(0.0, $saldoSebelum - $amt);

                $deposit->update([
                    'saldo_sisa' => $saldoSesudah,
                    'refunded_amount_idr' => (float) ($deposit->refunded_amount_idr ?? 0) + $amt,
                    'status' => $saldoSesudah <= 0 ? 'REFUNDED' : $deposit->status,
                ]);

                $usage = ClientDepositUsage::create([
                    'client_deposit_id' => $deposit->id,
                    'client_id' => $deposit->client_id,
                    'tanggal' => $refundDate,
                    'nominal_terpakai' => $amt,
                    'saldo_sebelumnya' => $saldoSebelum,
                    'saldo_setelahnya' => $saldoSesudah,
                    'keterangan' => 'REFUND: ' . $validated['reason'],
                    'created_by_user_id' => auth()->id(),
                ]);

                \App\Models\CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => $refundDate,
                    'amount' => -1 * abs($amt),
                    'description' => "Refund Deposit {$deposit->deposit_no}: {$validated['reason']}",
                    'reconciled' => false,
                    'ref_type' => 'CLIENT_DEPOSIT_REFUND',
                    'ref_id' => $usage->id,
                ]);

                $depositLiabilityCoa = \App\Services\Accounting\AccountingService::getCoaId('2-1200');
                $bankCoa = \App\Services\Accounting\AccountingService::getCoaForCashBank($account);
                if ($depositLiabilityCoa && $bankCoa) {
                    \App\Services\Accounting\AccountingService::createBalancedEntry(
                        'DEPOSIT_REFUND',
                        $usage->id,
                        $refundDate,
                        "Refund Deposit {$deposit->deposit_no}: {$validated['reason']}",
                        [
                            ['account_id' => $depositLiabilityCoa, 'debit' => $amt, 'credit' => 0],
                            ['account_id' => $bankCoa, 'debit' => 0, 'credit' => $amt],
                        ],
                        auth()->id()
                    );
                }
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Refund deposit berhasil diproses dan dijurnal ke Buku Besar.');
    }

    /**
     * Buku Besar Deposit per Klien (Client Ledger)
     */
    public function ledger(string $clientId)
    {
        $client = Client::findOrFail($clientId);
        $deposits = ClientDeposit::where('client_id', $client->id)->orderBy('tanggal')->get();
        $usages = ClientDepositUsage::with(['deposit', 'invoice', 'shipment'])
            ->where('client_id', $client->id)
            ->orderBy('tanggal')
            ->get();

        return response()->json([
            'success' => true,
            'client' => ['id' => $client->id, 'name' => $client->name],
            'total_deposited' => (float) $deposits->whereIn('status', ['CONFIRMED', 'FUNDS_CLEARED', 'DEPLETED', 'REFUNDED'])->sum('nominal'),
            'total_used' => (float) $usages->sum('nominal_terpakai'),
            'remaining_balance' => (float) $deposits->whereIn('status', ['CONFIRMED', 'FUNDS_CLEARED'])->sum('saldo_sisa'),
            'deposits' => $deposits,
            'usages' => $usages,
        ]);
    }
}

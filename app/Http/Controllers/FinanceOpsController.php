<?php

namespace App\Http\Controllers;

use App\Models\BankReconciliationBatch;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ClientInvoice;
use App\Models\DoPaymentRequest;
use App\Models\ExpenseRequest;
use App\Models\PayrollRun;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class FinanceOpsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|finance.manage', only: ['approvals', 'reports', 'exportReports']),
            new Middleware('permission:finance.manage|finance.pay|traffic.process|do.process|document.create', only: ['storeExpense']),
            new Middleware('permission:finance.manage|finance.pay|finance.ap_approve', only: [
                'approveExpense',
                'payExpense',
                'rejectExpense',
                'payDoPayment',
                'markPayrollRecapPaid',
            ]),
        ];
    }

    /**
     * Pusat Approval Keuangan Terpadu:
     * 1. Expense Requests (Traffic/DO/Doc)
     * 2. Pengajuan Pembayaran DO (Opsi 1 Finance & Opsi 2 Bukti Client)
     * 3. Verifikasi Bukti Transfer Invoice Customer
     * 4. Rekap Pengajuan Gaji HRD -> Finance
     */
    public function approvals()
    {
        $expenseRequests = ExpenseRequest::with(['shipment', 'requester'])->latest()->take(50)->get();
        $doPayments = DoPaymentRequest::with('shipment.client')->latest()->take(50)->get();
        $clientProofInvoices = ClientInvoice::with(['client', 'shipment'])
            ->where(function ($q) {
                $q->whereNotNull('proof_file_path')
                    ->orWhereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'PARTIAL']);
            })
            ->latest()
            ->take(30)
            ->get();
        $payrollRuns = PayrollRun::withCount('payslips')->orderByDesc('period')->take(12)->get();
        $accounts = CashBankAccount::orderBy('name')->get();
        $shipments = Shipment::whereNull('closed_at')->latest()->take(40)->get();

        return view('finance.approvals_hub', compact(
            'expenseRequests',
            'doPayments',
            'clientProofInvoices',
            'payrollRuns',
            'accounts',
            'shipments'
        ));
    }

    public function storeExpense(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'requester_division' => 'required|in:TRAFFIC,DO,DOCUMENT,GENERAL',
            'category' => 'required|string|max:80',
            'description' => 'required|string|max:255',
            'amount_idr' => 'required|numeric|min:1',
            'payee_name' => 'nullable|string|max:160',
            'payee_account' => 'nullable|string|max:255',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $attachmentPath = $request->hasFile('attachment')
            ? $request->file('attachment')->store('expense_requests', 'private')
            : null;

        $exp = ExpenseRequest::create([
            'request_no' => ExpenseRequest::generateRequestNo(),
            'shipment_id' => $validated['shipment_id'] ?? null,
            'requester_division' => $validated['requester_division'],
            'category' => $validated['category'],
            'description' => $validated['description'],
            'amount_idr' => (float) $validated['amount_idr'],
            'payee_name' => $validated['payee_name'] ?? null,
            'payee_account' => $validated['payee_account'] ?? null,
            'attachment_path' => $attachmentPath,
            'status' => 'PENDING',
            'requested_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('success', "Pengajuan Expense {$exp->request_no} (Rp " . number_format((float) $exp->amount_idr, 0, ',', '.') . ') berhasil diajukan ke Finance.');
    }

    public function approveExpense(string $id, Request $request)
    {
        $user = $request->user();
        try {
            $exp = DB::transaction(function () use ($id, $user) {
                $exp = ExpenseRequest::lockForUpdate()->findOrFail($id);
                if ($exp->status !== 'PENDING') {
                    throw new \DomainException("Expense {$exp->request_no} tidak dalam status PENDING (status saat ini: {$exp->status}).");
                }
                if (!$user?->isSuperAdmin() && $exp->requested_by_user_id && (string) $exp->requested_by_user_id === (string) $user?->id) {
                    throw new \DomainException('Pelanggaran Segregation of Duties (SoD): Pengaju expense tidak boleh menyetujui pengajuannya sendiri.');
                }

                $exp->update([
                    'status' => 'APPROVED',
                    'approved_by_user_id' => $user?->id,
                    'approved_at' => now(),
                ]);

                return $exp;
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Expense {$exp->request_no} disetujui dan siap dicairkan.");
    }

    public function payExpense(string $id, Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'required|uuid|exists:cash_bank_accounts,id',
            'paid_date' => 'nullable|date',
            'proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $paidDate = $validated['paid_date'] ?? now()->toDateString();
        if (\App\Models\AccountingPeriod::isDateLocked($paidDate)) {
            return back()->with('error', "Pencairan ditolak: Tanggal [{$paidDate}] berada pada periode akuntansi terkunci.");
        }

        $proofPath = $request->hasFile('proof_file')
            ? $request->file('proof_file')->store('expense_payment_proofs', 'private')
            : null;

        try {
            $result = DB::transaction(function () use ($id, $validated, $paidDate, $proofPath, $request) {
                $exp = ExpenseRequest::lockForUpdate()->findOrFail($id);
                if ($exp->status !== 'APPROVED') {
                    throw new \DomainException("Expense {$exp->request_no} harus berstatus APPROVED sebelum dicairkan (status saat ini: {$exp->status}).");
                }

                $account = CashBankAccount::lockForUpdate()->findOrFail($validated['account_id']);
                $amount = (float) $exp->amount_idr;
                $balance = (float) $account->transactions()->sum('amount');
                if ($balance < $amount) {
                    throw new \DomainException("Saldo rekening [{$account->name}] tidak mencukupi (Tersedia: Rp " . number_format($balance, 0, ',', '.') . ").");
                }

                CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => $paidDate,
                    'amount' => -1 * abs($amount),
                    'description' => "Pencairan Expense {$exp->request_no} ({$exp->category}): {$exp->description}",
                    'reconciled' => false,
                    'ref_type' => 'EXPENSE_REQUEST',
                    'ref_id' => $exp->id,
                ]);

                if ($exp->shipment_id) {
                    ShipmentOperationCost::create([
                        'shipment_id' => $exp->shipment_id,
                        'cost_category' => strtoupper($exp->category),
                        'vendor_name' => $exp->payee_name,
                        'amount' => $amount,
                        'status' => 'PAID',
                        'notes' => "Expense {$exp->request_no}: {$exp->description}",
                    ]);
                }

                $exp->update([
                    'status' => 'PAID',
                    'paid_at' => now(),
                    'payment_proof_path' => $proofPath ?? $exp->payment_proof_path,
                ]);

                app(\App\Services\Accounting\AccountingService::class)->recordExpensePaid(
                    $exp,
                    $account,
                    $paidDate,
                    $request->user()?->id
                );

                return [$exp, $account];
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        [$exp, $account] = $result;
        return back()->with('success', "Expense {$exp->request_no} telah dibayar dari rekening {$account->name}.");
    }

    public function rejectExpense(string $id, Request $request)
    {
        $exp = ExpenseRequest::findOrFail($id);
        if (!in_array($exp->status, ['PENDING', 'APPROVED'], true)) {
            return back()->with('error', "Expense {$exp->request_no} berstatus {$exp->status} dan tidak dapat ditolak.");
        }
        $exp->update([
            'status' => 'REJECTED',
            'rejection_reason' => $request->input('reason', 'Ditolak oleh Finance'),
        ]);

        return back()->with('success', "Expense {$exp->request_no} ditolak.");
    }

    public function payDoPayment(string $id, Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'nullable|uuid|exists:cash_bank_accounts,id',
            'paid_date' => 'nullable|date',
            'proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $paidDate = $validated['paid_date'] ?? now()->toDateString();
        if (\App\Models\AccountingPeriod::isDateLocked($paidDate)) {
            return back()->with('error', "Pembayaran DO ditolak: Tanggal [{$paidDate}] berada pada periode akuntansi terkunci.");
        }

        $user = $request->user();

        try {
            $dp = DB::transaction(function () use ($id, $validated, $paidDate, $request, $user) {
                $dp = DoPaymentRequest::lockForUpdate()->findOrFail($id);
                if (in_array($dp->status, ['PAID', 'REJECTED', 'CANCELLED'], true)) {
                    throw new \DomainException("Pengajuan DO {$dp->request_no} sudah berstatus {$dp->status}.");
                }
                if (!$user?->isSuperAdmin() && $dp->requested_by_user_id && (string) $dp->requested_by_user_id === (string) $user?->id) {
                    throw new \DomainException('Pelanggaran SoD: Pembuat pengajuan pembayaran DO tidak boleh menyetujui pembayarannya sendiri.');
                }

                $proofPath = $request->hasFile('proof_file')
                    ? $request->file('proof_file')->store('do_payment_proofs', 'private')
                    : $dp->proof_file_path;

                if ($dp->payment_option === DoPaymentRequest::OPTION_FINANCE_PAY && !empty($validated['account_id'])) {
                    $account = CashBankAccount::lockForUpdate()->findOrFail($validated['account_id']);
                    $amount = (float) $dp->amount_idr;
                    $balance = (float) $account->transactions()->sum('amount');
                    if ($balance < $amount) {
                        throw new \DomainException("Saldo rekening [{$account->name}] tidak mencukupi untuk pembayaran DO.");
                    }

                    CashBankTransaction::create([
                        'account_id' => $account->id,
                        'trx_date' => $paidDate,
                        'amount' => -1 * abs($amount),
                        'description' => "Pembayaran DO {$dp->request_no} ({$dp->vendor_name})",
                        'reconciled' => false,
                        'ref_type' => 'DO_PAYMENT',
                        'ref_id' => $dp->id,
                    ]);

                    app(\App\Services\Accounting\AccountingService::class)->recordDoPayment(
                        $dp,
                        $account,
                        $paidDate,
                        $user?->id
                    );
                }

                $dp->update([
                    'status' => 'PAID',
                    'proof_file_path' => $proofPath,
                    'approved_by_user_id' => $user?->id,
                    'approved_at' => now(),
                    'paid_at' => now(),
                ]);

                return $dp;
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Pengajuan DO {$dp->request_no} disetujui & ditandai PAID.");
    }

    public function markPayrollRecapPaid(string $id, Request $request)
    {
        $run = PayrollRun::findOrFail($id);
        if ($run->status !== 'APPROVED') {
            return back()->with('error', "Payroll Run {$run->period} harus berstatus APPROVED sebelum dicairkan (status saat ini: {$run->status}).");
        }

        $proofPath = $request->hasFile('proof_file')
            ? $request->file('proof_file')->store('payroll_proofs', 'private')
            : null;

        DB::transaction(function () use ($run, $proofPath) {
            $lockedRun = PayrollRun::lockForUpdate()->findOrFail($run->id);
            if ($lockedRun->status !== 'APPROVED') {
                throw new \DomainException("Payroll Run {$lockedRun->period} tidak dalam status APPROVED.");
            }

            $updates = ['status' => 'DISBURSED'];
            if (\Illuminate\Support\Facades\Schema::hasColumn('payroll_runs', 'paid_recap_at')) {
                $updates['paid_recap_at'] = now();
            }
            if ($proofPath && \Illuminate\Support\Facades\Schema::hasColumn('payroll_runs', 'disbursed_proof_path')) {
                $updates['disbursed_proof_path'] = $proofPath;
            }
            $lockedRun->update($updates);

            app(\App\Services\Accounting\AccountingService::class)->recordPayrollDisbursement($lockedRun);
        });

        return back()->with('success', "Payroll Run {$run->period} ditandai DISBURSED & dijurnal ke Buku Besar.");
    }

    /**
     * Hub 9 Laporan Finance Lengkap
     */
    public function reports(Request $request)
    {
        $dateFrom = $request->input('date_from', now()->startOfMonth()->toDateString());
        $dateTo = $request->input('date_to', now()->endOfMonth()->toDateString());

        $cashIn = (float) CashBankTransaction::whereBetween('trx_date', [$dateFrom, $dateTo])->where('amount', '>', 0)->sum('amount');
        $cashOut = abs((float) CashBankTransaction::whereBetween('trx_date', [$dateFrom, $dateTo])->where('amount', '<', 0)->sum('amount'));

        $arInvoices = ClientInvoice::with('client')->where('status', '!=', 'VOID')->latest('tanggal')->get();
        $outstandingInvoices = $arInvoices->whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'PARTIAL', 'OVERDUE']);
        $paidInvoices = $arInvoices->where('status', 'PAID');

        $apBills = VendorBill::with(['shipment', 'payments'])->latest('due_date')->get();
        $vendorPayments = VendorPayment::with(['bill', 'account'])->whereBetween('paid_at', [$dateFrom, $dateTo])->latest('paid_at')->get();
        $expenses = ExpenseRequest::with('shipment')->whereBetween('created_at', [$dateFrom . ' 00:00:00', $dateTo . ' 23:59:59'])->latest()->get();
        $reconBatches = BankReconciliationBatch::with('account')->latest()->take(10)->get();

        $projectCosts = Shipment::with(['client', 'costItems', 'vendorBills'])
            ->whereNull('closed_at')
            ->latest()
            ->take(25)
            ->get()
            ->map(function ($s) {
                $opsCost = (float) $s->costItems->sum('amount');
                $apCost = (float) $s->vendorBills->sum('amount');
                return [
                    'project_no' => $s->project_no,
                    'client' => $s->client?->nama_perusahaan ?? $s->client?->name ?? '-',
                    'ops_cost' => $opsCost,
                    'ap_cost' => $apCost,
                    'total_cost' => $opsCost + $apCost,
                ];
            });

        return view('finance.reports_hub', compact(
            'dateFrom',
            'dateTo',
            'cashIn',
            'cashOut',
            'arInvoices',
            'outstandingInvoices',
            'paidInvoices',
            'apBills',
            'vendorPayments',
            'expenses',
            'reconBatches',
            'projectCosts'
        ));
    }
}

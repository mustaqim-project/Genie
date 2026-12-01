<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\Shipment;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class VendorBillController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|finance.bill', only: ['index', 'show']),
            new Middleware('permission:finance.ap_approve', only: ['approve']),
            new Middleware('permission:finance.manage|finance.bill', except: ['index', 'show', 'approve']),
        ];
    }
    /**
     * Ambang Batas Otorisasi Pimpinan (limitAP prototipe: Rp 10.000.000)
     */
    public const APPROVAL_THRESHOLD = 10000000.00;

    /**
     * Daftar Hutang Vendor (AP), Rekapitulasi & Aging Schedule
     * Hak Akses: finance.view
     */
    public function index(Request $request)
    {
        Gate::authorize('finance.view');

        $query = VendorBill::with(['shipment', 'approvedBy', 'payments.account']);

        // Filter Status
        if ($request->filled('status') && $request->status !== 'ALL') {
            $query->where('status', $request->status);
        }

        // Filter Tipe Vendor
        if ($request->filled('vendor_type') && $request->vendor_type !== 'ALL') {
            $query->where('vendor_type', $request->vendor_type);
        }

        // Pencarian Ref / No Shipment
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('ref_no', 'like', "%{$s}%")
                  ->orWhereHas('shipment', function ($sq) use ($s) {
                      $sq->where('project_no', 'like', "%{$s}%")
                         ->orWhere('nomor_bl_awb', 'like', "%{$s}%");
                  });
            });
        }

        $bills = $query->latest('due_date')->paginate(10);

        // Perhitungan KPI Bento
        $allBills = VendorBill::all();
        $totalOpenAp = $allBills->where('status', '!=', 'PAID')->sum('amount');
        $dueIn7Days = $allBills->where('status', '!=', 'PAID')->filter(function ($b) {
            return $b->due_date && Carbon::parse($b->due_date)->diffInDays(now(), false) <= 0 
                && Carbon::parse($b->due_date)->diffInDays(now(), false) >= -7;
        })->count();
        $pendingApprovalCount = $allBills->where('status', 'PENDING')->count();
        $totalPaidThisMonth = VendorPayment::whereMonth('paid_at', now()->month)
            ->whereYear('paid_at', now()->year)
            ->sum('amount');

        // Perhitungan AP Aging Schedule (Umur Hutang per Tipe Vendor)
        $agingSchedule = [];
        $unpaidBills = VendorBill::where('status', '!=', 'PAID')->get();
        $types = ['SHIPPING_LINE', 'TRUCKING', 'TPS', 'CUSTOMS'];

        foreach ($types as $type) {
            $typeBills = $unpaidBills->where('vendor_type', $type);
            $c0_30 = 0;
            $c31_60 = 0;
            $c61_90 = 0;
            $cOver90 = 0;

            foreach ($typeBills as $tb) {
                $days = $tb->due_date ? Carbon::parse($tb->due_date)->diffInDays(now(), false) : 0;
                // Jika due_date lewat (hari overdue positif)
                $overdueDays = max(0, $days);
                
                if ($overdueDays <= 30) {
                    $c0_30 += (float) $tb->amount;
                } elseif ($overdueDays <= 60) {
                    $c31_60 += (float) $tb->amount;
                } elseif ($overdueDays <= 90) {
                    $c61_90 += (float) $tb->amount;
                } else {
                    $cOver90 += (float) $tb->amount;
                }
            }

            $total = $c0_30 + $c31_60 + $c61_90 + $cOver90;
            if ($total > 0) {
                $agingSchedule[$type] = [
                    'label' => match ($type) {
                        'SHIPPING_LINE' => 'Pelayaran (Shipping Line)',
                        'TRUCKING' => 'Subkon Trucking Inland',
                        'TPS' => 'Terminal Petikemas TPS',
                        'CUSTOMS' => 'Bea Cukai / Pabean',
                        default => $type,
                    },
                    'current' => $c0_30,
                    'days_31_60' => $c31_60,
                    'days_61_90' => $c61_90,
                    'over_90' => $cOver90,
                    'total' => $total,
                ];
            }
        }

        $activeShipments = Shipment::whereNull('closed_at')->latest()->get();
        $bankAccounts = CashBankAccount::all();

        return view('finance.bills_index', compact(
            'bills',
            'totalOpenAp',
            'dueIn7Days',
            'pendingApprovalCount',
            'totalPaidThisMonth',
            'agingSchedule',
            'activeShipments',
            'bankAccounts'
        ));
    }

    /**
     * Input & Catat Tagihan Vendor Baru
     * Hak Akses: finance.bill
     */
    public function store(Request $request)
    {
        Gate::authorize('finance.bill');

        $request->validate([
            'vendor_type' => 'required|in:SHIPPING_LINE,TRUCKING,TPS,CUSTOMS',
            'shipment_id' => 'nullable|exists:shipments,id',
            'ref_no' => 'required|string|max:100',
            'amount' => 'required|numeric|min:1',
            'due_date' => 'required|date',
            'notes' => 'nullable|string',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        $invoiceFilePath = $request->hasFile('invoice_file')
            ? $request->file('invoice_file')->store('vendor_bill_invoices', 'private')
            : null;

        $amount = (float) $request->amount;
        $needsApproval = $amount > self::APPROVAL_THRESHOLD;
        $status = $needsApproval ? 'PENDING' : 'APPROVED';
        $approvedById = $needsApproval ? null : auth()->id();

        $bill = VendorBill::create([
            'vendor_type' => $request->vendor_type,
            'shipment_id' => $request->shipment_id,
            'ref_no' => $request->ref_no,
            'invoice_file_path' => $invoiceFilePath,
            'amount' => $amount,
            'paid_amount_idr' => 0,
            'due_date' => $request->due_date,
            'status' => $status,
            'approved_by_id' => $approvedById,
        ]);

        if ($needsApproval) {
            Approval::create([
                'object_type' => VendorBill::class,
                'object_id' => $bill->id,
                'step' => 1,
                'approver_role' => 'R-OWN',
                'status' => 'PENDING',
                'reason' => 'Tagihan melebihi limit Rp 10.000.000 (limitAP prototipe)',
            ]);

            return back()->with('success', "Tagihan vendor {$bill->ref_no} sebesar Rp " . number_format($amount, 0, ',', '.') . " berhasil diajukan dan membutuhkan persetujuan Pimpinan (R-OWN).");
        }

        // Auto-journal untuk tagihan yang langsung approved (di bawah limit)
        try {
            app(\App\Services\Accounting\AccountingService::class)->recordVendorBillApproved($bill, auth()->id());
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Gagal auto-journal vendor bill: " . $e->getMessage());
        }

        return back()->with('success', "Tagihan vendor {$bill->ref_no} sebesar Rp " . number_format($amount, 0, ',', '.') . " berhasil dicatat dan siap diproses pembayaran.");
    }

    /**
     * Otorisasi / Persetujuan Tagihan oleh Pimpinan (R-OWN)
     * Hak Akses: finance.ap_approve
     */
    public function approve(string $id, Request $request)
    {
        Gate::authorize('finance.ap_approve');

        $approvedBill = null;
        try {
            $approvedBill = DB::transaction(function () use ($id, $request) {
                $bill = VendorBill::lockForUpdate()->findOrFail($id);

                if ($bill->status !== 'PENDING') {
                    throw new \DomainException('Tagihan ini tidak dalam status menunggu persetujuan.');
                }

                $bill->update([
                    'status' => 'APPROVED',
                    'approved_by_id' => auth()->id(),
                ]);

                Approval::where('object_type', VendorBill::class)
                    ->where('object_id', $bill->id)
                    ->update([
                        'status' => 'APPROVED',
                        'decided_by_id' => auth()->id(),
                        'decided_at' => now(),
                        'reason' => $request->reason ?? 'Disetujui oleh Pimpinan.',
                    ]);

                app(\App\Services\Accounting\AccountingService::class)->recordVendorBillApproved($bill, auth()->id());

                return $bill;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        // Email Automation Hook: ketika tagihan vendor di-approve, kirim notifikasi otomatis sesuai rule aktif
        try {
            $approvedBill->loadMissing('shipment.shippingVendor');
            $vendorEmail = $approvedBill->shipment?->shippingVendor?->pic_email
                ?? $approvedBill->shipment?->do_email_recipient;
            app(\App\Services\Email\EmailAutomationService::class)->trigger('finance.vendor_bill_approved', [
                'recipient_email' => $vendorEmail,
                'vendor_name' => $approvedBill->shipment?->shippingVendor?->name ?? $approvedBill->vendor_type_label,
                'recipient_name' => $approvedBill->shipment?->shippingVendor?->name ?? 'Tim Keuangan Vendor',
                'transaction_number' => $approvedBill->ref_no,
                'payment_amount' => 'Rp ' . number_format((float) $approvedBill->amount, 0, ',', '.'),
                'due_date' => $approvedBill->due_date ? $approvedBill->due_date->format('d/m/Y') : '-',
                'status' => 'APPROVED',
                'linkable_type' => VendorBill::class,
            ], (string) $approvedBill->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Email automation trigger (finance.vendor_bill_approved) dilewati: " . $e->getMessage());
        }

        return back()->with('success', "Tagihan {$approvedBill->ref_no} sebesar Rp " . number_format($approvedBill->amount, 0, ',', '.') . " telah disetujui Pimpinan dan siap dicairkan.");
    }

    /**
     * Pencairan Pembayaran Tagihan Vendor
     * Hak Akses: finance.pay
     */
    public function pay(string $id, Request $request)
    {
        Gate::authorize('finance.pay');

        $bill = VendorBill::findOrFail($id);

        if ($bill->status === 'PENDING') {
            $msg = 'Tagihan vendor ini melebihi limit dan belum disetujui Pimpinan. Pencairan dana ditolak.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($bill->status === 'PAID') {
            $msg = 'Tagihan ini sudah pernah dilunasi.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if (!in_array($bill->status, ['APPROVED', 'PARTIAL'], true)) {
            $msg = "Tagihan vendor berstatus {$bill->status} tidak dapat dicairkan.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $request->validate([
            'account_id' => 'required|exists:cash_bank_accounts,id',
            'paid_at' => 'required|date',
            'amount' => 'nullable|numeric|min:1',
            'payment_ref' => 'nullable|string',
            'notes' => 'nullable|string',
            'proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        if (\App\Models\AccountingPeriod::isDateLocked($request->paid_at)) {
            $msg = "Pembayaran ditolak: Tanggal pembayaran [{$request->paid_at}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $account = CashBankAccount::findOrFail($request->account_id);
        $remaining = $bill->remaining_amount;
        $amount = $request->filled('amount') ? min($remaining, (float) $request->amount) : $remaining;

        // Validasi saldo kas/bank mencukupi
        $currentBalance = (float) $account->transactions()->sum('amount');
        if ($currentBalance < $amount) {
            $msg = "Saldo rekening [{$account->name}] tidak mencukupi (Tersedia: Rp " . number_format($currentBalance, 2) . ", Dibutuhkan: Rp " . number_format($amount, 2) . ").";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $proofPath = $request->hasFile('proof_file')
            ? $request->file('proof_file')->store('vendor_payment_proofs', 'private')
            : null;

        try {
            DB::transaction(function () use ($id, $account, $request, $proofPath, $amount, &$bill) {
                $lockedBill = VendorBill::lockForUpdate()->findOrFail($id);
                if (!in_array($lockedBill->status, ['APPROVED', 'PARTIAL'], true)) {
                    throw new \DomainException("Tagihan vendor berstatus {$lockedBill->status} tidak dapat dicairkan.");
                }

                $bill = $lockedBill;
                $alreadyPaid = (float) $lockedBill->payments()->sum('amount');
                $payNow = min(max(0.0, (float) $lockedBill->amount - $alreadyPaid), $amount);

                // 1. Catat VendorPayment (Partial / Full + Proof)
                VendorPayment::create([
                    'bill_id' => $lockedBill->id,
                    'account_id' => $account->id,
                    'amount' => $payNow,
                    'paid_at' => $request->paid_at,
                    'proof_file_path' => $proofPath,
                    'payment_ref' => $request->payment_ref,
                ]);

                // 2. Potong Saldo Kas & Bank Otomatis (Mutasi Keluar)
                CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => $request->paid_at,
                    'amount' => -1 * abs($payNow),
                    'description' => "Pembayaran {$lockedBill->vendor_type_label} Ref: {$lockedBill->ref_no}" . ($request->payment_ref ? " (Transfer: {$request->payment_ref})" : ''),
                    'reconciled' => true,
                    'ref_type' => 'VENDOR_BILL',
                    'ref_id' => $lockedBill->id,
                ]);

                // 3. Update Status Tagihan (PARTIAL atau PAID)
                $totalPaidAfter = $alreadyPaid + $payNow;
                $newStatus = ($totalPaidAfter + 0.01 >= (float) $lockedBill->amount) ? 'PAID' : 'PARTIAL';
                $lockedBill->update([
                    'paid_amount_idr' => $totalPaidAfter,
                    'status' => $newStatus,
                ]);

                // 4. Auto-Journaling Pembayaran AP (DR Hutang Vendor, CR Kas/Bank)
                try {
                    app(\App\Services\Accounting\AccountingService::class)->recordVendorBillPayment(
                        $lockedBill,
                        $payNow,
                        $account,
                        $request->paid_at,
                        auth()->id()
                    );
                } catch (\DomainException $e) {
                    throw $e;
                } catch (\Throwable $e) {
                    \Illuminate\Support\Facades\Log::warning("Gagal auto-journal vendor bill payment: " . $e->getMessage());
                }
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $bill->refresh();
        $msg = "Pembayaran tagihan {$bill->ref_no} sebesar Rp " . number_format($amount, 0, ',', '.') . " (Status: {$bill->status}) berhasil dicairkan dari rekening {$account->name}.";
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'status' => $bill->status], 200)
            : back()->with('success', $msg);
    }
}

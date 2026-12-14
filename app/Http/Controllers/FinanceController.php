<?php

namespace App\Http\Controllers;

use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\JournalEntry;
use App\Models\Shipment;
use App\Services\Accounting\AccountingService;
use App\Services\Security\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FinanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view', only: ['index', 'pnlReport']),
            new Middleware('permission:finance.export|finance.view', only: ['exportPnl']),
            new Middleware('permission:finance.pay|finance.manage', only: ['payCustomsBilling']),
            new Middleware('permission:finance.manage', except: ['index', 'pnlReport', 'exportPnl', 'payCustomsBilling']),
        ];
    }

    /**
     * Pembayaran Billing Bea Cukai (MPN G3) dengan Pre-Funding Escrow Gate (BR-05)
     */
    public function payCustomsBilling(string $id, Request $request)
    {
        $validated = $request->validate([
            'account_id' => 'nullable|uuid|exists:cash_bank_accounts,id',
            'paid_date' => 'nullable|date',
            'amount' => 'nullable|numeric|min:1',
            'bypass_escrow' => 'nullable|boolean',
            'bypass_reason' => 'nullable|string|max:500',
        ]);

        $shipment = Shipment::with('ceisaDocument')->findOrFail($id);
        $ceisaDoc = $shipment->ceisaDocument;

        if ($shipment->requiresDocReviewApprovalBlocking()) {
            $msg = 'Pembayaran Billing MPN G3 diblokir: Draft PIB/PEB belum disetujui (Approve) oleh Customer atau SPV/Manager.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if (
            $ceisaDoc?->status_billing === 'PAID'
            || in_array($ceisaDoc?->status, ['BILLING_PAID', 'PAID'], true)
            || JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $shipment->id)->exists()
        ) {
            $msg = 'Billing MPN G3 untuk shipment ini sudah pernah dibayarkan sebelumnya.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'status' => 'BILLING_PAID'], 200)
                : back()->with('info', $msg);
        }

        $account = !empty($validated['account_id'])
            ? CashBankAccount::find($validated['account_id'])
            : (CashBankAccount::where('bank', 'like', '%Mandiri%')->first() ?? CashBankAccount::first());

        $amount = (float) ($validated['amount'] ?? $ceisaDoc?->total_billing ?? 0);
        if ($amount <= 0) {
            $msg = 'Nominal billing MPN G3 harus lebih besar dari 0.';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $requiredBilling = (float) ($ceisaDoc?->total_billing ?? 0);
        if ($ceisaDoc && $requiredBilling > 0 && ($amount + 0.01) < $requiredBilling) {
            $msg = 'Nominal pembayaran MPN G3 (Rp ' . number_format($amount, 0, ',', '.') . ') tidak boleh kurang dari total billing bea cukai (Rp ' . number_format($requiredBilling, 0, ',', '.') . ').';
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $paidDate = $validated['paid_date'] ?? now()->toDateString();

        try {
            $alreadyPaid = false;
            DB::transaction(function () use ($id, $account, $amount, $paidDate, $validated, &$alreadyPaid) {
                $lockedShipment = Shipment::with('ceisaDocument')->lockForUpdate()->findOrFail($id);
                $lockedCeisa = $lockedShipment->ceisaDocument;

                if (
                    $lockedCeisa?->status_billing === 'PAID'
                    || in_array($lockedCeisa?->status, ['BILLING_PAID', 'PAID'], true)
                    || JournalEntry::where('source_type', 'CUSTOMS_BILLING')->where('source_id', $lockedShipment->id)->exists()
                ) {
                    $alreadyPaid = true;
                    return;
                }

                $bypassRequested = (bool) ($validated['bypass_escrow'] ?? false);
                $effectiveBypassReason = $bypassRequested ? trim((string) ($validated['bypass_reason'] ?? '')) : null;

                app(AccountingService::class)->recordCustomsBillingPayment(
                    $lockedShipment,
                    $amount,
                    $account,
                    $paidDate,
                    auth()->id(),
                    false,
                    $effectiveBypassReason ?: null
                );

                if ($account) {
                    $lockedAccount = CashBankAccount::lockForUpdate()->find($account->id);
                    CashBankTransaction::create([
                        'account_id' => ($lockedAccount ?? $account)->id,
                        'trx_date' => $paidDate,
                        'amount' => -1 * abs($amount),
                        'description' => 'Pembayaran Billing Bea Cukai MPN G3' . ($lockedCeisa?->kode_billing ? " ({$lockedCeisa->kode_billing})" : " ({$lockedShipment->project_no})"),
                        'reconciled' => false,
                        'ref_type' => 'CUSTOMS_BILLING',
                        'ref_id' => $lockedShipment->id,
                    ]);
                }

                $lockedShipment->update(['status_tahap' => 'BILLING_PAID']);

                if ($lockedCeisa) {
                    $lockedCeisa->update([
                        'status' => 'BILLING_PAID',
                        'status_billing' => 'PAID',
                    ]);
                }
            });

            if ($alreadyPaid) {
                $msg = 'Billing MPN G3 untuk shipment ini sudah pernah dibayarkan sebelumnya.';
                return $request->expectsJson()
                    ? response()->json(['message' => $msg, 'status' => 'BILLING_PAID'], 200)
                    : back()->with('info', $msg);
            }
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $msg = 'Pembayaran Billing MPN G3 berhasil diproses dan dijurnal ke Buku Besar.';
        return $request->expectsJson()
            ? response()->json(['message' => $msg, 'status' => 'BILLING_PAID'], 200)
            : back()->with('success', $msg);
    }

    public function index()
    {
        $invoices = ClientInvoice::with(['client', 'shipment'])->latest()->paginate(10);
        $totalAr = (float) ClientInvoice::whereNotIn('status', ['DRAFT', 'PAID', 'VOID', 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
            ->selectRaw('COALESCE(SUM(CASE WHEN COALESCE(sisa_tagihan_idr, 0) > 0 THEN sisa_tagihan_idr WHEN COALESCE(paid_amount_idr, 0) <= 0 THEN total_tagihan_idr ELSE 0 END), 0) as total')
            ->value('total');
        $totalAp = (float) \App\Models\VendorBill::withSum('payments', 'amount')
            ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED', 'REJECTED'])
            ->get()
            ->sum(fn ($b) => max(0.0, (float) $b->amount - (float) ($b->payments_sum_amount ?? 0)));
        $totalBilling = (float) CeisaDocument::whereNotNull('kode_billing')->sum('total_billing');
        $totalCashBank = (float) \App\Models\CashBankTransaction::sum('amount');
        $pendingApprovalsCount = (int) \App\Models\ExpenseRequest::where('status', 'PENDING')->count()
            + (int) \App\Models\DoPaymentRequest::where('status', '!=', 'PAID')->count();

        return view('finance.index', compact(
            'invoices',
            'totalAr',
            'totalAp',
            'totalBilling',
            'totalCashBank',
            'pendingApprovalsCount'
        ));
    }

    /**
     * Laporan Profit & Loss (PnL) per Job Order & Rekapitulasi Periode (Sesuai MoM Poin 9)
     * Revenue = Total Invoice Job
     * Cost = Tebus DO + Penumpukan + Storage + LOLO + Trucking + Behandle + Operasional lainnya
     * Gross Profit = Revenue - Total Cost
     */
    public function pnlReport(Request $request)
    {
        $clients = Client::orderBy('name')->get();

        $query = Shipment::with(['client', 'invoices', 'operationCosts', 'vendorBills', 'doPaymentRequests', 'expenseRequests'])
            ->latest('created_at');

        // Filter Klien
        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        // Filter Jenis Layanan (Import / Export)
        if ($request->filled('jenis_layanan')) {
            $jl = strtoupper((string) $request->jenis_layanan);
            $query->where('jenis_layanan', $jl);
        } elseif ($request->filled('type')) {
            $t = strtoupper((string) $request->type);
            if (in_array($t, ['EXPORT', 'EKSPORT_BC30'], true)) {
                $query->where('jenis_layanan', 'EKSPORT_BC30');
            } elseif ($t === 'IMPORT_BC20') {
                $query->where('jenis_layanan', 'IMPORT_BC20');
            } else {
                $query->where('jenis_layanan', '!=', 'EKSPORT_BC30');
            }
        }

        // Filter Status Pekerjaan
        if ($request->filled('status')) {
            $query->where('status_tahap', $request->status);
        }

        // Filter Periode Tanggal
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        // Hitung Metrik Agregat PnL dengan chunking agar hemat memori di skala enterprise
        // REVISI: Invoice REMBURSMENT MASUK ikut dihitung ke Omzet dan biaya yang dikeluarkan ikut diperhitungkan
        $totalRevenue = 0.0;
        $totalRembes = 0.0;
        $totalHpp = 0.0;
        $totalCost = 0.0;

        (clone $query)->orderBy('id')->chunk(250, function ($chunk) use (&$totalRevenue, &$totalRembes, &$totalHpp, &$totalCost) {
            foreach ($chunk as $shipment) {
                $activeInvs = $shipment->invoices->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED']);
                // Total Omzet = total tagihan invoice (CREDIT_NOTE bersifat pengurang omzet)
                $revenueTotal = (float) $activeInvs->sum(function ($inv) {
                    $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                    return $sign * (float) $inv->total_tagihan_idr;
                });
                $rembes = (float) $activeInvs->sum(function ($inv) {
                    $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                    return $sign * (float) $inv->talangan_pabean_idr;
                });
                $hpp = (float) $activeInvs->sum(function ($inv) {
                    $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                    return $sign * (float) $inv->hpp_idr;
                });

                $paidExpNos = $shipment->expenseRequests->where('status', 'PAID')->pluck('request_no')->filter()->all();
                $costDo = (float) $shipment->doPaymentRequests
                    ->where('status', 'PAID')
                    ->where('payment_option', \App\Models\DoPaymentRequest::OPTION_FINANCE_PAY)
                    ->sum('amount_idr');
                $costOps = (float) $shipment->operationCosts
                    ->reject(fn ($oc) => strtoupper((string) $oc->cost_category) === 'REFUND' || $oc->isGeneratedFromExpenseNos($paidExpNos))
                    ->sum('amount')
                    + (float) $shipment->expenseRequests->where('status', 'PAID')->sum('amount_idr');
                $costVendor = (float) $shipment->vendorBills->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])->sum('amount');

                $totalRevenue += $revenueTotal;
                $totalRembes += $rembes;
                $totalHpp += $hpp;
                $totalCost += ($costDo + $costOps + $costVendor);
            }
        });

        $totalGrossProfit = $totalRevenue - $totalCost;
        $totalNetProfit = $totalGrossProfit;
        $avgMarginPct = $totalRevenue > 0 ? round(($totalGrossProfit / $totalRevenue) * 100, 1) : 0;

        // Paginate data tabel
        $shipments = $query->paginate(15)->withQueryString();

        return view('finance.pnl_index', compact(
            'clients',
            'shipments',
            'totalRevenue',
            'totalRembes',
            'totalHpp',
            'totalCost',
            'totalGrossProfit',
            'totalNetProfit',
            'avgMarginPct'
        ));
    }

    /**
     * Export PnL per Job ke file format Excel (.xlsx / CSV with UTF-8 BOM)
     */
    public function exportPnl(Request $request): StreamedResponse
    {
        $query = Shipment::with(['client', 'invoices', 'operationCosts', 'vendorBills', 'doPaymentRequests', 'expenseRequests'])->latest('created_at');

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }
        if ($request->filled('jenis_layanan')) {
            $jl = strtoupper((string) $request->jenis_layanan);
            $query->where('jenis_layanan', $jl);
        } elseif ($request->filled('type')) {
            $t = strtoupper((string) $request->type);
            if (in_array($t, ['EXPORT', 'EKSPORT_BC30'], true)) {
                $query->where('jenis_layanan', 'EKSPORT_BC30');
            } elseif ($t === 'IMPORT_BC20') {
                $query->where('jenis_layanan', 'IMPORT_BC20');
            } else {
                $query->where('jenis_layanan', '!=', 'EKSPORT_BC30');
            }
        }
        if ($request->filled('date_from')) {
            $query->whereDate('created_at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('created_at', '<=', $request->date_to);
        }

        $filename = 'Laporan_PnL_JobOrder_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($query) {
            $handle = fopen('php://output', 'w');
            // Write UTF-8 BOM agar terbaca sempurna di Microsoft Excel
            fputs($handle, "\xEF\xBB\xBF");

            // Header Kolom Laporan PnL
            fputcsv($handle, [
                'No. Job Order',
                'Klien / Perusahaan',
                'Tipe Layanan',
                'Nomor B/L / AWB',
                'Nomor Aju Pabean',
                'Status Pekerjaan',
                'Tanggal Order',
                'Total Omzet (Jasa + Rembes Masuk) (IDR)',
                'Rincian Rembes Masuk (IDR)',
                'HPP / Biaya Rembes (IDR)',
                'Biaya Tebus DO (IDR)',
                'Biaya Operasional Lapangan (IDR)',
                'Total Beban Biaya (IDR)',
                'Gross Profit (IDR)',
                'Margin Laba (%)',
            ]);

            $query->orderBy('id')->chunk(250, function ($shipments) use ($handle) {
                foreach ($shipments as $s) {
                    $activeInvs = $s->invoices->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED']);
                    $revenue = (float) $activeInvs->sum(function ($inv) {
                        $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                        return $sign * (float) $inv->total_tagihan_idr;
                    });
                    $rembes = (float) $activeInvs->sum(function ($inv) {
                        $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                        return $sign * (float) $inv->talangan_pabean_idr;
                    });
                    $hpp = (float) $activeInvs->sum(function ($inv) {
                        $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                        return $sign * (float) $inv->hpp_idr;
                    });
                    $paidExpNos = $s->expenseRequests->where('status', 'PAID')->pluck('request_no')->filter()->all();
                    $costDo = (float) $s->doPaymentRequests
                        ->where('status', 'PAID')
                        ->where('payment_option', \App\Models\DoPaymentRequest::OPTION_FINANCE_PAY)
                        ->sum('amount_idr');
                    $costOps = (float) $s->operationCosts
                        ->reject(fn ($oc) => strtoupper((string) $oc->cost_category) === 'REFUND' || $oc->isGeneratedFromExpenseNos($paidExpNos))
                        ->sum('amount')
                        + (float) $s->expenseRequests->where('status', 'PAID')->sum('amount_idr');
                    $costVendor = (float) $s->vendorBills->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])->sum('amount');
                    $costTotal = $costDo + $costOps + $costVendor;
                    $grossProfit = $revenue - $costTotal;
                    $marginPct = $revenue > 0 ? round(($grossProfit / $revenue) * 100, 1) : 0;

                    fputcsv($handle, CsvSanitizer::escapeRow([
                        $s->project_no ?? $s->shipment_number ?? '-',
                        $s->client->nama_perusahaan ?? $s->client->name ?? '-',
                        $s->jenis_layanan ?? $s->type ?? 'IMPORT',
                        $s->bl_number ?? $s->m_awb ?? '-',
                        $s->nomor_aju ?? '-',
                        $s->status_tahap ?? $s->status ?? '-',
                        $s->created_at ? $s->created_at->format('Y-m-d') : '-',
                        number_format($revenue, 2, '.', ''),
                        number_format($rembes, 2, '.', ''),
                        number_format($hpp, 2, '.', ''),
                        number_format($costDo, 2, '.', ''),
                        number_format($costOps, 2, '.', ''),
                        number_format($costTotal, 2, '.', ''),
                        number_format($grossProfit, 2, '.', ''),
                        $marginPct . '%',
                    ]));
                }
            });

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }
}

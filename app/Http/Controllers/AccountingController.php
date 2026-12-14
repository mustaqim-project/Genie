<?php

namespace App\Http\Controllers;

use App\Models\ChartOfAccount;
use App\Models\JournalEntry;
use App\Models\JournalLine;
use App\Models\Shipment;
use App\Services\Accounting\AccountingService;
use App\Services\Security\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class AccountingController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index', 'coaIndex']),
            new Middleware('permission:accounting.export|accounting.view', only: ['exportLedger', 'exportTrialBalance', 'exportCashFlow']),
            new Middleware('permission:accounting.journal.manage|accounting.manage', only: ['storeManualEntry', 'reverseEntry', 'syncHistorical']),
            new Middleware('permission:accounting.period.manage|accounting.manage', only: ['closePeriod', 'reopenPeriod']),
            new Middleware('permission:accounting.coa.manage|accounting.manage', only: ['storeCoa', 'updateCoa', 'toggleCoa', 'destroyCoa']),
        ];
    }

    /**
     * Dashboard Akuntansi, Buku Besar, P&L, Neraca, Neraca Saldo, Aging AR/AP & Job Costing Margin
     */
    public function index(Request $request)
    {
        $rawTab = (string) $request->query('tab', 'pnl');
        $allowedTabs = ['pnl', 'balance_sheet', 'trial_balance', 'aging', 'gl', 'job_costing', 'cash_flow', 'faktur_pajak'];
        $activeTab = in_array($rawTab, $allowedTabs, true) ? $rawTab : 'pnl';

        $dateFrom = $request->filled('date_from') ? Carbon::parse($request->date_from)->startOfDay() : now()->startOfYear();
        $dateTo = $request->filled('date_to') ? Carbon::parse($request->date_to)->endOfDay() : now()->endOfDay();

        $enterpriseFinance = app(\App\Services\Accounting\EnterpriseFinanceService::class);
        $periodAggs = $enterpriseFinance->getAccountAggregates($dateFrom, $dateTo);
        $cumulativeAggs = $enterpriseFinance->getAccountAggregates(null, null, $dateTo->copy()->addDay());

        // =========================================================================
        // 1. LAPORAN LABA RUGI (PROFIT & LOSS STATEMENT / P&L) - SINGLE QUERY AGG
        // =========================================================================
        $revenueAccounts = ChartOfAccount::where('type', 'REVENUE')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($periodAggs) {
                $agg = $periodAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_credit ?? 0) - (float) ($agg->total_debit ?? 0);
                return $acc;
            });

        $totalRevenue = $revenueAccounts->sum('total_amount');

        // Beban Pokok Forwarding (HPP 5-1xxx)
        $hppAccounts = ChartOfAccount::where('type', 'EXPENSE')
            ->where('code', 'like', '5-1%')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($periodAggs) {
                $agg = $periodAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_debit ?? 0) - (float) ($agg->total_credit ?? 0);
                return $acc;
            });

        $totalHpp = $hppAccounts->sum('total_amount');
        $grossProfit = $totalRevenue - $totalHpp;
        $grossMarginPct = $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 1) : 0;

        // Beban Operasional & Umum (OPEX 5-2xxx s.d. 5-4xxx)
        $opexAccounts = ChartOfAccount::where('type', 'EXPENSE')
            ->where('code', 'not like', '5-1%')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($periodAggs) {
                $agg = $periodAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_debit ?? 0) - (float) ($agg->total_credit ?? 0);
                return $acc;
            });

        $totalOpex = $opexAccounts->sum('total_amount');
        $netOperatingProfit = $grossProfit - $totalOpex;
        $netMarginPct = $totalRevenue > 0 ? round(($netOperatingProfit / $totalRevenue) * 100, 1) : 0;

        // =========================================================================
        // 2. NERACA KEUANGAN (BALANCE SHEET) - CUMULATIVE CONSISTENCY
        // =========================================================================
        $assetAccounts = ChartOfAccount::where('type', 'ASSET')
            ->whereNotNull('parent_id')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($cumulativeAggs) {
                $agg = $cumulativeAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_debit ?? 0) - (float) ($agg->total_credit ?? 0);
                return $acc;
            });
        $totalAssets = $assetAccounts->sum('total_amount');

        $liabilityAccounts = ChartOfAccount::where('type', 'LIABILITY')
            ->whereNotNull('parent_id')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($cumulativeAggs) {
                $agg = $cumulativeAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_credit ?? 0) - (float) ($agg->total_debit ?? 0);
                return $acc;
            });
        $totalLiabilities = $liabilityAccounts->sum('total_amount');

        $equityAccounts = ChartOfAccount::where('type', 'EQUITY')
            ->whereNotNull('parent_id')
            ->orderBy('code')
            ->get()
            ->map(function ($acc) use ($cumulativeAggs) {
                $agg = $cumulativeAggs->get($acc->id);
                $acc->total_amount = (float) ($agg->total_credit ?? 0) - (float) ($agg->total_debit ?? 0);
                return $acc;
            });

        $capitalPaid = $equityAccounts->where('code', '3-1100')->first()?->total_amount ?? 0.00;
        $retainedEarnings = $equityAccounts->where('code', '3-2100')->first()?->total_amount ?? 0.00;
        $otherEquity = $equityAccounts->whereNotIn('code', ['3-1100', '3-2100'])->sum('total_amount');

        // Hitung laba berjalan kumulatif dari seluruh akun REVENUE - EXPENSE agar Neraca selalu konsisten dengan Aset & Kewajiban kumulatif
        $cumRev = ChartOfAccount::where('type', 'REVENUE')->get()->sum(function ($acc) use ($cumulativeAggs) {
            $agg = $cumulativeAggs->get($acc->id);
            return (float) ($agg->total_credit ?? 0) - (float) ($agg->total_debit ?? 0);
        });
        $cumExp = ChartOfAccount::where('type', 'EXPENSE')->get()->sum(function ($acc) use ($cumulativeAggs) {
            $agg = $cumulativeAggs->get($acc->id);
            return (float) ($agg->total_debit ?? 0) - (float) ($agg->total_credit ?? 0);
        });
        $currentEarnings = $cumRev - $cumExp;

        $totalEquity = $capitalPaid + $retainedEarnings + $otherEquity + $currentEarnings;
        $balanceDifference = abs($totalAssets - ($totalLiabilities + $totalEquity));
        $isBalanceSheetBalanced = $balanceDifference < 1.00;

        // Klasifikasi PSAK 1: Aset Lancar (1-1xxx) vs Tidak Lancar, Kewajiban Jangka Pendek (2-1xxx) vs Jangka Panjang
        $currentAssets = $assetAccounts->filter(fn ($acc) => str_starts_with((string) $acc->code, '1-1'));
        $nonCurrentAssets = $assetAccounts->reject(fn ($acc) => str_starts_with((string) $acc->code, '1-1'));
        $totalCurrentAssets = (float) $currentAssets->sum('total_amount');
        $totalNonCurrentAssets = (float) $nonCurrentAssets->sum('total_amount');

        $currentLiabilities = $liabilityAccounts->filter(fn ($acc) => str_starts_with((string) $acc->code, '2-1'));
        $nonCurrentLiabilities = $liabilityAccounts->reject(fn ($acc) => str_starts_with((string) $acc->code, '2-1'));
        $totalCurrentLiabilities = (float) $currentLiabilities->sum('total_amount');
        $totalNonCurrentLiabilities = (float) $nonCurrentLiabilities->sum('total_amount');

        $currentRatio = $totalCurrentLiabilities > 0 ? round($totalCurrentAssets / $totalCurrentLiabilities, 2) : null;
        $debtToEquityRatio = $totalEquity > 0 ? round($totalLiabilities / $totalEquity, 2) : null;

        // =========================================================================
        // 2B. NERACA SALDO (TRIAL BALANCE), ARUS KAS (PSAK 2) & AGING AR / AP
        // =========================================================================
        $trialBalance = $enterpriseFinance->getTrialBalance($dateFrom, $dateTo);
        $cashFlow = $enterpriseFinance->getCashFlowStatement($dateFrom, $dateTo);
        $arAging = $enterpriseFinance->getArAgingSchedule($dateTo);
        $apAging = $enterpriseFinance->getApAgingSchedule($dateTo);
        $periods = \App\Models\AccountingPeriod::orderByDesc('end_date')->get();

        // =========================================================================
        // 3. BUKU BESAR / JURNAL UMUM (GENERAL LEDGER)
        // =========================================================================
        $glQuery = JournalEntry::with(['lines.account', 'postedBy'])
            ->whereDate('entry_date', '>=', $dateFrom->toDateString())
            ->whereDate('entry_date', '<=', $dateTo->toDateString());

        if ($request->filled('account_id')) {
            $glQuery->whereHas('lines', fn($q) => $q->where('account_id', $request->account_id));
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $glQuery->where(function ($q) use ($s) {
                $q->where('memo', 'like', "%{$s}%")
                  ->orWhere('source_type', 'like', "%{$s}%");
            });
        }

        $journalEntries = $glQuery->orderBy('entry_date', 'desc')
            ->orderBy('created_at', 'desc')
            ->paginate(15)
            ->withQueryString();

        $allCoas = ChartOfAccount::whereNotNull('parent_id')->orderBy('code')->get();

        // =========================================================================
        // 4. ANALISIS JOB COSTING & PROFIT MARGIN PER SHIPMENT
        // =========================================================================
        $projectTaxData = \App\Http\Controllers\TaxController::buildProjectTaxReportingData($dateFrom, $dateTo);
        $taxByShipment = $projectTaxData['projectTaxStatusMap'] ?? collect();

        $shipments = Shipment::with(['client', 'ceisaDocument', 'invoices', 'vendorBills', 'doPaymentRequests', 'expenseRequests'])
            ->latest()
            ->take(20)
            ->get()
            ->map(function ($shipment) use ($taxByShipment) {
                $activeInvs = $shipment->invoices->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED']);
                // Pendapatan Resmi Forwarding (DPP Jasa + Trucking + Handling Pelayaran; Credit Note mengurangi)
                $revForwarding = (float) $activeInvs->sum(function ($inv) {
                    $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                    return $sign * ((float) $inv->jasa_ppjk_idr + (float) $inv->biaya_trucking_idr + (float) $inv->biaya_pelayaran_idr);
                });

                // Beban Pokok Langsung (Vendor Bill aktif + DO Payment Finance + Expense dibayar)
                $costVendor = (float) $shipment->vendorBills->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])->sum('amount');
                $costDo = (float) $shipment->doPaymentRequests
                    ->where('status', 'PAID')
                    ->where('payment_option', \App\Models\DoPaymentRequest::OPTION_FINANCE_PAY)
                    ->sum('amount_idr');
                $costExpense = (float) $shipment->expenseRequests->where('status', 'PAID')->sum('amount_idr');
                $costDirect = $costVendor + $costDo + $costExpense;

                $marginIdr = $revForwarding - $costDirect;
                $marginPct = $revForwarding > 0 ? round(($marginIdr / $revForwarding) * 100, 1) : 0;

                $health = 'HEALTHY';
                if ($revForwarding == 0) {
                    $health = 'PENDING_BILLING';
                } elseif ($marginIdr < 0) {
                    $health = 'LOSS';
                } elseif ($marginPct < 15) {
                    $health = 'LOW_MARGIN';
                }

                $shipmentTaxes = $taxByShipment->get($shipment->id, collect());
                $latestTax = $shipmentTaxes->first();

                return [
                    'id' => $shipment->id,
                    'number' => $shipment->shipment_number,
                    'aju' => $shipment->ceisaDocument?->nomor_aju ?? '-',
                    'doc_type' => $shipment->ceisaDocument?->jenis_dokumen ?? 'PIB BC 2.0',
                    'client' => $shipment->client?->name ?? 'Klien Umum',
                    'revenue' => $revForwarding,
                    'cost' => $costDirect,
                    'margin_idr' => $marginIdr,
                    'margin_pct' => $marginPct,
                    'health' => $health,
                    'status' => $shipment->status_tahap,
                    'tax_count' => $shipmentTaxes->count(),
                    'tax_latest_no' => $latestTax?->nomor_faktur_pajak,
                    'tax_latest_status' => $latestTax?->reporting_status,
                    'tax_has_efaktur' => $shipmentTaxes->contains(fn ($pt) => !empty($pt->efaktur_file_path)),
                ];
            });

        return view('accounting.index', array_merge(compact(
            'activeTab',
            'dateFrom',
            'dateTo',
            'revenueAccounts',
            'totalRevenue',
            'hppAccounts',
            'totalHpp',
            'grossProfit',
            'grossMarginPct',
            'opexAccounts',
            'totalOpex',
            'netOperatingProfit',
            'netMarginPct',
            'assetAccounts',
            'currentAssets',
            'nonCurrentAssets',
            'totalCurrentAssets',
            'totalNonCurrentAssets',
            'totalAssets',
            'liabilityAccounts',
            'currentLiabilities',
            'nonCurrentLiabilities',
            'totalCurrentLiabilities',
            'totalNonCurrentLiabilities',
            'totalLiabilities',
            'capitalPaid',
            'retainedEarnings',
            'currentEarnings',
            'totalEquity',
            'balanceDifference',
            'isBalanceSheetBalanced',
            'currentRatio',
            'debtToEquityRatio',
            'journalEntries',
            'allCoas',
            'shipments',
            'trialBalance',
            'cashFlow',
            'arAging',
            'apAging',
            'periods'
        ), $projectTaxData));
    }

    /**
     * Export Buku Jurnal Umum (General Ledger) ke format CSV (Streaming Chunked untuk Skala Enterprise)
     */
    public function exportLedger(Request $request)
    {
        $dateFrom = $request->filled('date_from') ? Carbon::parse($request->date_from)->startOfDay() : now()->startOfYear();
        $dateTo = $request->filled('date_to') ? Carbon::parse($request->date_to)->endOfDay() : now()->endOfDay();

        $fileName = "jurnal_umum_genie_" . date('Ymd_His') . ".csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($dateFrom, $dateTo) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF"); // UTF-8 BOM

            fputcsv($file, [
                'ID_JURNAL', 'TANGGAL', 'SUMBER', 'KETERANGAN_MEMO',
                'KODE_AKUN', 'NAMA_AKUN', 'DEBIT_IDR', 'KREDIT_IDR'
            ]);

            JournalEntry::with(['lines.account'])
                ->whereDate('entry_date', '>=', $dateFrom->toDateString())
                ->whereDate('entry_date', '<=', $dateTo->toDateString())
                ->orderBy('entry_date', 'asc')
                ->orderBy('id', 'asc')
                ->chunk(500, function ($entries) use ($file) {
                    foreach ($entries as $e) {
                        foreach ($e->lines as $l) {
                            fputcsv($file, CsvSanitizer::escapeRow([
                                $e->id,
                                $e->entry_date ? $e->entry_date->format('Y-m-d') : '',
                                $e->source_type,
                                $e->memo,
                                $l->account?->code ?? '-',
                                $l->account?->name ?? '-',
                                number_format((float) $l->debit, 2, '.', ''),
                                number_format((float) $l->credit, 2, '.', ''),
                            ]));
                        }
                    }
                });

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Neraca Saldo (Trial Balance) ke CSV
     */
    public function exportTrialBalance(Request $request)
    {
        $dateFrom = $request->filled('date_from') ? Carbon::parse($request->date_from)->startOfDay() : now()->startOfYear();
        $dateTo = $request->filled('date_to') ? Carbon::parse($request->date_to)->endOfDay() : now()->endOfDay();

        $trialBalance = app(\App\Services\Accounting\EnterpriseFinanceService::class)->getTrialBalance($dateFrom, $dateTo);
        $fileName = "neraca_saldo_genie_" . date('Ymd_His') . ".csv";

        return response()->streamDownload(function () use ($trialBalance, $dateFrom, $dateTo) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Neraca Saldo (Trial Balance)', $dateFrom->format('Y-m-d') . ' s/d ' . $dateTo->format('Y-m-d')]);
            fputcsv($file, [
                'KODE_AKUN', 'NAMA_AKUN', 'TIPE',
                'SALDO_AWAL_DEBIT', 'SALDO_AWAL_KREDIT',
                'MUTASI_DEBIT', 'MUTASI_KREDIT',
                'SALDO_AKHIR_DEBIT', 'SALDO_AKHIR_KREDIT'
            ]);

            foreach ($trialBalance['rows'] as $r) {
                fputcsv($file, CsvSanitizer::escapeRow([
                    $r['code'],
                    $r['name'],
                    $r['type'],
                    number_format($r['opening_debit'], 2, '.', ''),
                    number_format($r['opening_credit'], 2, '.', ''),
                    number_format($r['period_debit'], 2, '.', ''),
                    number_format($r['period_credit'], 2, '.', ''),
                    number_format($r['ending_debit'], 2, '.', ''),
                    number_format($r['ending_credit'], 2, '.', ''),
                ]));
            }

            fclose($file);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Export Laporan Arus Kas (Cash Flow Statement - PSAK 2) ke CSV
     */
    public function exportCashFlow(Request $request)
    {
        $dateFrom = $request->filled('date_from') ? Carbon::parse($request->date_from)->startOfDay() : now()->startOfYear();
        $dateTo = $request->filled('date_to') ? Carbon::parse($request->date_to)->endOfDay() : now()->endOfDay();

        $cashFlow = app(\App\Services\Accounting\EnterpriseFinanceService::class)->getCashFlowStatement($dateFrom, $dateTo);
        $fileName = "arus_kas_genie_" . date('Ymd_His') . ".csv";

        return response()->streamDownload(function () use ($cashFlow, $dateFrom, $dateTo) {
            $file = fopen('php://output', 'w');
            fputs($file, "\xEF\xBB\xBF");
            fputcsv($file, ['Laporan Arus Kas (PSAK 2 - Metode Langsung)', $dateFrom->format('Y-m-d') . ' s/d ' . $dateTo->format('Y-m-d')]);
            fputcsv($file, ['AKTIVITAS', 'KETERANGAN', 'NOMINAL_IDR']);

            foreach ($cashFlow['operating_rows'] as $row) {
                fputcsv($file, CsvSanitizer::escapeRow(['OPERASI', $row['label'], number_format($row['amount'], 2, '.', '')]));
            }
            fputcsv($file, CsvSanitizer::escapeRow(['OPERASI', 'Arus Kas Bersih Aktivitas Operasi', number_format($cashFlow['net_operating'], 2, '.', '')]));

            foreach ($cashFlow['investing_rows'] as $row) {
                fputcsv($file, CsvSanitizer::escapeRow(['INVESTASI', $row['label'], number_format($row['amount'], 2, '.', '')]));
            }
            fputcsv($file, CsvSanitizer::escapeRow(['INVESTASI', 'Arus Kas Bersih Aktivitas Investasi', number_format($cashFlow['net_investing'], 2, '.', '')]));

            foreach ($cashFlow['financing_rows'] as $row) {
                fputcsv($file, CsvSanitizer::escapeRow(['PENDANAAN', $row['label'], number_format($row['amount'], 2, '.', '')]));
            }
            fputcsv($file, CsvSanitizer::escapeRow(['PENDANAAN', 'Arus Kas Bersih Aktivitas Pendanaan', number_format($cashFlow['net_financing'], 2, '.', '')]));

            fputcsv($file, ['RINGKASAN', 'Kenaikan / (Penurunan) Bersih Kas', number_format($cashFlow['net_change'], 2, '.', '')]);
            fputcsv($file, ['RINGKASAN', 'Saldo Kas Awal Periode', number_format($cashFlow['opening_cash'], 2, '.', '')]);
            fputcsv($file, ['RINGKASAN', 'Saldo Kas Akhir Periode', number_format($cashFlow['ending_cash'], 2, '.', '')]);

            fclose($file);
        }, $fileName, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Simpan Jurnal Manual Seimbang (Debit == Kredit)
     */
    public function storeManualEntry(Request $request)
    {
        $validated = $request->validate([
            'entry_date' => 'required|date',
            'memo' => 'required|string|max:500',
            'lines' => 'required|array|min:2',
            'lines.*.account_id' => 'required|uuid|exists:chart_of_accounts,id',
            'lines.*.debit' => 'nullable|numeric|min:0',
            'lines.*.credit' => 'nullable|numeric|min:0',
        ]);

        if (\App\Models\AccountingPeriod::isDateLocked($validated['entry_date'])) {
            return back()->with('error', "Posting Jurnal ditolak: Tanggal [{$validated['entry_date']}] berada di periode akuntansi yang telah DITUTUP/DIKUNCI.");
        }

        $totalDebit = 0.0;
        $totalCredit = 0.0;
        foreach ($validated['lines'] as $line) {
            $totalDebit += (float) ($line['debit'] ?? 0);
            $totalCredit += (float) ($line['credit'] ?? 0);
        }

        if (abs($totalDebit - $totalCredit) > 0.05) {
            return back()->with('error', "Jurnal tidak seimbang: Total Debit (Rp " . number_format($totalDebit, 2) . ") != Total Kredit (Rp " . number_format($totalCredit, 2) . ")");
        }

        $sourceId = (string) \Illuminate\Support\Str::uuid();
        $entry = AccountingService::createBalancedEntry(
            'MANUAL',
            $sourceId,
            $validated['entry_date'],
            $validated['memo'],
            $validated['lines'],
            auth()->id()
        );

        \App\Models\AuditLog::record('CREATE_MANUAL_JOURNAL', 'JournalEntry', $entry->id, null, [
            'entry_date' => $validated['entry_date'],
            'memo' => $validated['memo'],
            'total' => $totalDebit,
        ]);

        return back()->with('success', "Jurnal manual [{$entry->id}] berhasil diposting ke Buku Besar.");
    }

    /**
     * Pembalikan Jurnal (Reverse Entry) Satu-Klik pada Periode Terbuka
     */
    public function reverseEntry(string $id, Request $request)
    {
        $original = JournalEntry::with('lines')->findOrFail($id);

        $reverseDate = now()->format('Y-m-d');
        if (\App\Models\AccountingPeriod::isDateLocked($reverseDate)) {
            return back()->with('error', "Pembalikan jurnal ditolak: Hari ini berada pada periode buku yang dikunci.");
        }

        $alreadyReversed = JournalEntry::where('source_type', 'REVERSAL')
            ->where('source_id', $original->id)
            ->exists();

        if ($alreadyReversed) {
            return back()->with('error', "Jurnal ini sudah pernah dibalik sebelumnya.");
        }

        $reversalLines = [];
        foreach ($original->lines as $line) {
            $reversalLines[] = [
                'account_id' => $line->account_id,
                'debit' => (float) $line->credit,
                'credit' => (float) $line->debit,
            ];
        }

        $reversedEntry = AccountingService::createBalancedEntry(
            'REVERSAL',
            $original->id,
            $reverseDate,
            "Pembalikan Jurnal Pembalik dari #{$original->id}: {$original->memo}",
            $reversalLines,
            auth()->id()
        );

        \App\Models\AuditLog::record('REVERSE_JOURNAL', 'JournalEntry', $reversedEntry->id, ['original_id' => $original->id], [
            'reversed_id' => $reversedEntry->id,
        ]);

        return back()->with('success', "Jurnal #{$original->id} berhasil dibalik dengan Jurnal Pembalik #{$reversedEntry->id}.");
    }

    /**
     * Tutup Buku Periode Akuntansi (Closing Period to Laba Ditahan)
     */
    public function closePeriod(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:50',
            'start_date' => 'required|date',
            'end_date' => 'required|date|after_or_equal:start_date',
            'closing_notes' => 'nullable|string|max:500',
        ]);

        $startDateStr = Carbon::parse($validated['start_date'])->toDateString();
        $endDateStr = Carbon::parse($validated['end_date'])->toDateString();

        // Pastikan periode ini belum berstatus ditutup (cek berdasarkan nama atau rentang tanggal)
        $alreadyClosed = \App\Models\AccountingPeriod::where('is_closed', true)
            ->where(function ($q) use ($validated, $startDateStr, $endDateStr) {
                $q->where('name', $validated['name'])
                    ->orWhere(function ($dateQuery) use ($startDateStr, $endDateStr) {
                        $dateQuery->whereDate('start_date', $startDateStr)
                            ->whereDate('end_date', $endDateStr);
                    });
            })
            ->first();

        if ($alreadyClosed) {
            return back()->with('error', "Periode akuntansi untuk rentang tanggal ini sudah ditutup.");
        }

        $period = DB::transaction(function () use ($validated, $startDateStr, $endDateStr) {
            $startDate = Carbon::parse($startDateStr)->startOfDay();
            $endDate = Carbon::parse($endDateStr)->endOfDay();

            $existingPeriod = \App\Models\AccountingPeriod::where(function ($q) use ($validated, $startDateStr, $endDateStr) {
                    $q->where('name', $validated['name'])
                        ->orWhere(function ($dateQuery) use ($startDateStr, $endDateStr) {
                            $dateQuery->whereDate('start_date', $startDateStr)
                                ->whereDate('end_date', $endDateStr);
                        });
                })
                ->orderByDesc('created_at')
                ->lockForUpdate()
                ->first();

            if ($existingPeriod && $existingPeriod->is_closed) {
                return null;
            }

            // Hitung akumulasi pendapatan dan beban
            $revenueLines = JournalLine::whereHas('account', fn($q) => $q->where('type', 'REVENUE'))
                ->whereHas('entry', fn($q) => $q->whereDate('entry_date', '>=', $startDate->toDateString())->whereDate('entry_date', '<=', $endDate->toDateString())->where('source_type', '!=', 'CLOSING_PERIOD'))
                ->get();

            $expenseLines = JournalLine::whereHas('account', fn($q) => $q->where('type', 'EXPENSE'))
                ->whereHas('entry', fn($q) => $q->whereDate('entry_date', '>=', $startDate->toDateString())->whereDate('entry_date', '<=', $endDate->toDateString())->where('source_type', '!=', 'CLOSING_PERIOD'))
                ->get();

            $closingId = (string) \Illuminate\Support\Str::uuid();
            $closingLines = [];
            $netIncome = 0.0;

            // Nol-kan seluruh akun Pendapatan (debit bila saldo kredit > 0; kredit bila saldo debit < 0)
            foreach ($revenueLines->groupBy('account_id') as $accId => $lines) {
                $bal = round((float) $lines->sum('credit') - (float) $lines->sum('debit'), 2);
                if ($bal > 0.005) {
                    $closingLines[] = ['account_id' => $accId, 'debit' => $bal, 'credit' => 0];
                    $netIncome += $bal;
                } elseif ($bal < -0.005) {
                    $closingLines[] = ['account_id' => $accId, 'debit' => 0, 'credit' => abs($bal)];
                    $netIncome += $bal;
                }
            }

            // Nol-kan seluruh akun Beban (kredit bila saldo debit > 0; debit bila saldo kredit < 0)
            foreach ($expenseLines->groupBy('account_id') as $accId => $lines) {
                $bal = round((float) $lines->sum('debit') - (float) $lines->sum('credit'), 2);
                if ($bal > 0.005) {
                    $closingLines[] = ['account_id' => $accId, 'debit' => 0, 'credit' => $bal];
                    $netIncome -= $bal;
                } elseif ($bal < -0.005) {
                    $closingLines[] = ['account_id' => $accId, 'debit' => abs($bal), 'credit' => 0];
                    $netIncome -= $bal;
                }
            }

            $netIncome = round($netIncome, 2);
            if (!empty($closingLines)) {
                if ($netIncome > 0.005) {
                    $closingLines[] = ['account_id' => AccountingService::getCoaId('3-2100'), 'debit' => 0, 'credit' => $netIncome];
                } elseif ($netIncome < -0.005) {
                    $closingLines[] = ['account_id' => AccountingService::getCoaId('3-2100'), 'debit' => abs($netIncome), 'credit' => 0];
                }

                AccountingService::createBalancedEntry(
                    'CLOSING_PERIOD',
                    $closingId,
                    $endDate->format('Y-m-d'),
                    "Jurnal Penutup Periode: {$validated['name']} ke Laba Ditahan",
                    $closingLines,
                    auth()->id()
                );
            }

            if ($existingPeriod) {
                $existingPeriod->update([
                    'name' => $validated['name'],
                    'start_date' => $startDateStr,
                    'end_date' => $endDateStr,
                    'is_closed' => true,
                    'closed_at' => now(),
                    'closed_by_id' => auth()->id(),
                    'closing_notes' => $validated['closing_notes'] ?? $existingPeriod->closing_notes,
                ]);

                return $existingPeriod->fresh();
            }

            return \App\Models\AccountingPeriod::create([
                'name' => $validated['name'],
                'start_date' => $startDateStr,
                'end_date' => $endDateStr,
                'is_closed' => true,
                'closed_at' => now(),
                'closed_by_id' => auth()->id(),
                'closing_notes' => $validated['closing_notes'] ?? null,
            ]);
        });

        if (!$period) {
            return back()->with('error', "Periode akuntansi untuk rentang tanggal ini sudah ditutup.");
        }

        \App\Models\AuditLog::record('CLOSE_ACCOUNTING_PERIOD', 'AccountingPeriod', $period->id, null, [
            'name' => $period->name,
            'start_date' => $period->start_date,
            'end_date' => $period->end_date,
        ]);

        return back()->with('success', "Periode akuntansi {$period->name} berhasil DITUTUP & DIKUNCI. Seluruh saldo pendapatan dan beban telah dipindahkan ke Laba Ditahan.");
    }

    /**
     * Buka Kembali Periode Akuntansi yang Dikunci (Khusus Pimpinan / SuperAdmin)
     */
    public function reopenPeriod(string $id)
    {
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->hasRole('R-OWN')) {
            abort(403, 'Akses Ditolak: Hanya Pimpinan (R-OWN) yang memiliki wewenang membuka kembali periode akuntansi.');
        }

        $period = \App\Models\AccountingPeriod::findOrFail($id);

        if (!$period->is_closed) {
            return back()->with('info', "Periode akuntansi {$period->name} sudah dalam status terbuka.");
        }

        DB::transaction(function () use ($period) {
            $period->update([
                'is_closed' => false,
                'closed_at' => null,
                'closed_by_id' => null,
                'closing_notes' => ($period->closing_notes ? $period->closing_notes . " | " : "") . "Dibuka kembali oleh " . auth()->user()->name . " pada " . now()->format('d/m/Y H:i'),
            ]);

            // Hapus jurnal penutup yang bersangkutan setelah periode dibuka (is_closed = false)
            $closingEntries = JournalEntry::where('source_type', 'CLOSING_PERIOD')
                ->whereDate('entry_date', '>=', $period->start_date->toDateString())
                ->whereDate('entry_date', '<=', $period->end_date->toDateString())
                ->get();

            foreach ($closingEntries as $ce) {
                foreach ($ce->lines as $line) {
                    $line->delete();
                }
                $ce->delete();
            }
        });

        \App\Models\AuditLog::record('REOPEN_ACCOUNTING_PERIOD', 'AccountingPeriod', $period->id, ['is_closed' => true], ['is_closed' => false]);

        return back()->with('success', "Periode akuntansi {$period->name} berhasil DIBUKA KEMBALI. Transaksi kini dapat diposting ulang.");
    }

    /**
     * Sinkronisasi manual transaksi lampau ke General Ledger (bukan side-effect GET index)
     */
    public function syncHistorical()
    {
        $res = app(AccountingService::class)->syncHistoricalTransactions();
        return back()->with('success', "Sinkronisasi GL selesai: {$res['invoices_journaled']} jurnal invoice, {$res['bills_journaled']} jurnal vendor bill.");
    }

    /**
     * Halaman Master Bagan Akun (Chart of Accounts - Full CRUD)
     */
    public function coaIndex(Request $request)
    {
        $query = ChartOfAccount::with('parent')
            ->withCount(['journalLines', 'children', 'masterCostItems']);

        if ($request->filled('type')) {
            $query->where('type', strtoupper(trim((string) $request->type)));
        }
        if ($request->filled('search')) {
            $s = trim((string) $request->search);
            $query->where(function ($q) use ($s) {
                $q->where('code', 'like', "%{$s}%")
                    ->orWhere('name', 'like', "%{$s}%");
            });
        }

        $accounts = $query->orderBy('code')->get();
        $parentOptions = ChartOfAccount::orderBy('code')->get(['id', 'code', 'name', 'type']);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $accounts]);
        }

        return view('accounting.coa_index', compact('accounts', 'parentOptions'));
    }

    /**
     * Tambah Akun COA Baru
     */
    public function storeCoa(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|max:30|unique:chart_of_accounts,code',
            'name' => 'required|string|max:160',
            'type' => 'required|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'parent_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'description' => 'nullable|string|max:255',
        ]);

        $coa = ChartOfAccount::create([
            'code' => trim($validated['code']),
            'name' => trim($validated['name']),
            'type' => strtoupper($validated['type']),
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => true,
        ]);

        \App\Models\AuditLog::record('CREATE_COA', 'ChartOfAccount', $coa->id, null, $coa->only(['code', 'name', 'type']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $coa]);
        }

        return back()->with('success', "Akun COA [{$coa->code}] {$coa->name} berhasil ditambahkan.");
    }

    /**
     * Perbarui Akun COA
     */
    public function updateCoa(Request $request, string $id)
    {
        $coa = ChartOfAccount::findOrFail($id);
        $validated = $request->validate([
            'code' => 'required|string|max:30|unique:chart_of_accounts,code,' . $coa->id,
            'name' => 'required|string|max:160',
            'type' => 'required|in:ASSET,LIABILITY,EQUITY,REVENUE,EXPENSE',
            'parent_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'description' => 'nullable|string|max:255',
            'is_active' => 'nullable|boolean',
        ]);

        if (!empty($validated['parent_id']) && $validated['parent_id'] === $coa->id) {
            return $request->wantsJson()
                ? response()->json(['message' => 'Akun induk tidak boleh menunjuk ke dirinya sendiri.'], 422)
                : back()->with('error', 'Akun induk tidak boleh menunjuk ke dirinya sendiri.');
        }

        $old = $coa->only(['code', 'name', 'type', 'parent_id', 'is_active']);
        $coa->update([
            'code' => trim($validated['code']),
            'name' => trim($validated['name']),
            'type' => strtoupper($validated['type']),
            'parent_id' => $validated['parent_id'] ?? null,
            'description' => $validated['description'] ?? null,
            'is_active' => (bool) ($validated['is_active'] ?? $coa->is_active),
        ]);

        \App\Models\AuditLog::record('UPDATE_COA', 'ChartOfAccount', $coa->id, $old, $coa->only(['code', 'name', 'type', 'parent_id', 'is_active']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $coa->fresh()]);
        }

        return back()->with('success', "Akun COA [{$coa->code}] berhasil diperbarui.");
    }

    /**
     * Aktif / Nonaktifkan Akun COA
     */
    public function toggleCoa(string $id)
    {
        $coa = ChartOfAccount::findOrFail($id);
        $coa->update(['is_active' => !$coa->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $coa->is_active]);
        }

        return back()->with('success', "Status akun COA [{$coa->code}] diubah.");
    }

    /**
     * Soft Delete Akun COA (diblokir jika sudah ada JournalLine atau Sub-Akun)
     */
    public function destroyCoa(Request $request, string $id)
    {
        $coa = ChartOfAccount::withCount(['journalLines', 'children'])->findOrFail($id);

        if (!$coa->canBeDeleted()) {
            $msg = "Akun COA [{$coa->code}] {$coa->name} tidak dapat dihapus karena telah memiliki {$coa->journal_lines_count} baris jurnal atau {$coa->children_count} sub-akun. Nonaktifkan akun jika sudah tidak dipakai.";
            return $request->wantsJson() || $request->ajax()
                ? response()->json(['status' => 'error', 'message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $coa->delete();
        \App\Models\AuditLog::record('SOFT_DELETE_COA', 'ChartOfAccount', $coa->id, ['code' => $coa->code, 'name' => $coa->name], ['status' => 'SOFT_DELETED']);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => "Akun COA [{$coa->code}] dipindahkan ke Recycle Bin."]);
        }

        return back()->with('success', "Akun COA [{$coa->code}] berhasil dipindahkan ke Recycle Bin.");
    }
}

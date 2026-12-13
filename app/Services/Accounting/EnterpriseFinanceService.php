<?php

namespace App\Services\Accounting;

use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\ClientInvoice;
use App\Models\VendorBill;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EnterpriseFinanceService
{
    /**
     * Agregasi total Debit & Kredit per account_id dalam 1 query SQL (menghindari N+1 query).
     *
     * @return Collection<string, object{account_id: string, total_debit: float, total_credit: float}>
     */
    public function getAccountAggregates(?Carbon $dateFrom = null, ?Carbon $dateTo = null, ?Carbon $beforeDate = null): Collection
    {
        $query = DB::table('journal_lines')
            ->join('journal_entries', 'journal_entries.id', '=', 'journal_lines.entry_id')
            ->select(
                'journal_lines.account_id',
                DB::raw('COALESCE(SUM(journal_lines.debit), 0) as total_debit'),
                DB::raw('COALESCE(SUM(journal_lines.credit), 0) as total_credit')
            )
            ->groupBy('journal_lines.account_id');

        if ($beforeDate !== null) {
            $query->whereDate('journal_entries.entry_date', '<', $beforeDate->toDateString());
        } elseif ($dateFrom !== null && $dateTo !== null) {
            $query->whereDate('journal_entries.entry_date', '>=', $dateFrom->toDateString())
                ->whereDate('journal_entries.entry_date', '<=', $dateTo->toDateString());
        }

        return $query->get()->keyBy('account_id');
    }

    /**
     * Hitung Neraca Saldo (Trial Balance) skala enterprise dalam 2 query SQL agregat.
     */
    public function getTrialBalance(Carbon $dateFrom, Carbon $dateTo): array
    {
        $openingAggs = $this->getAccountAggregates(null, null, $dateFrom);
        $periodAggs = $this->getAccountAggregates($dateFrom, $dateTo);

        $accounts = ChartOfAccount::whereNotNull('parent_id')->orderBy('code')->get();

        $rows = [];
        $totals = [
            'opening_debit' => 0.0,
            'opening_credit' => 0.0,
            'period_debit' => 0.0,
            'period_credit' => 0.0,
            'ending_debit' => 0.0,
            'ending_credit' => 0.0,
        ];

        foreach ($accounts as $acc) {
            $open = $openingAggs->get($acc->id);
            $period = $periodAggs->get($acc->id);

            $openNet = (float) ($open->total_debit ?? 0) - (float) ($open->total_credit ?? 0);
            $openDebit = $openNet > 0 ? $openNet : 0.0;
            $openCredit = $openNet < 0 ? abs($openNet) : 0.0;

            $periodDebit = (float) ($period->total_debit ?? 0);
            $periodCredit = (float) ($period->total_credit ?? 0);

            $endNet = $openNet + ($periodDebit - $periodCredit);
            $endDebit = $endNet > 0 ? $endNet : 0.0;
            $endCredit = $endNet < 0 ? abs($endNet) : 0.0;

            if ($openDebit == 0 && $openCredit == 0 && $periodDebit == 0 && $periodCredit == 0) {
                continue;
            }

            $totals['opening_debit'] += $openDebit;
            $totals['opening_credit'] += $openCredit;
            $totals['period_debit'] += $periodDebit;
            $totals['period_credit'] += $periodCredit;
            $totals['ending_debit'] += $endDebit;
            $totals['ending_credit'] += $endCredit;

            $rows[] = [
                'account_id' => $acc->id,
                'code' => $acc->code,
                'name' => $acc->name,
                'type' => $acc->type,
                'opening_debit' => $openDebit,
                'opening_credit' => $openCredit,
                'period_debit' => $periodDebit,
                'period_credit' => $periodCredit,
                'ending_debit' => $endDebit,
                'ending_credit' => $endCredit,
            ];
        }

        $isBalanced = abs($totals['ending_debit'] - $totals['ending_credit']) < 0.05;

        return [
            'rows' => $rows,
            'totals' => $totals,
            'is_balanced' => $isBalanced,
        ];
    }

    /**
     * Analisis Umur Piutang Usaha (AR Aging Schedule).
     */
    public function getArAgingSchedule(?Carbon $asOfDate = null): array
    {
        $asOf = ($asOfDate ?? now())->copy()->startOfDay();

        $invoices = ClientInvoice::with('client')
            ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
            ->get();

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            'over_90' => 0.0,
            'total' => 0.0,
        ];

        $byClient = [];

        foreach ($invoices as $inv) {
            $sisa = (float) ($inv->sisa_tagihan_idr ?? 0);
            $paid = (float) ($inv->paid_amount_idr ?? 0);
            $amount = $sisa > 0 ? $sisa : ($paid <= 0 ? max(0.0, (float) ($inv->total_tagihan_idr ?? 0)) : 0.0);
            if ($amount <= 0) {
                continue;
            }

            $dueDate = $inv->jatuh_tempo ? Carbon::parse($inv->jatuh_tempo)->startOfDay() : ($inv->tanggal ? Carbon::parse($inv->tanggal)->startOfDay() : ($inv->created_at ? $inv->created_at->copy()->startOfDay() : $asOf));
            $daysOverdue = (int) $dueDate->diffInDays($asOf, false);

            $bucketKey = $this->resolveAgingBucket($daysOverdue);
            $buckets[$bucketKey] += $amount;
            $buckets['total'] += $amount;

            $clientId = $inv->client_id ?? 'unknown';
            $clientName = $inv->client?->name ?? 'Klien Umum';
            if (!isset($byClient[$clientId])) {
                $byClient[$clientId] = [
                    'name' => $clientName,
                    'current' => 0.0,
                    '1_30' => 0.0,
                    '31_60' => 0.0,
                    '61_90' => 0.0,
                    'over_90' => 0.0,
                    'total' => 0.0,
                    'invoice_count' => 0,
                ];
            }
            $byClient[$clientId][$bucketKey] += $amount;
            $byClient[$clientId]['total'] += $amount;
            $byClient[$clientId]['invoice_count']++;
        }

        uasort($byClient, fn ($a, $b) => $b['total'] <=> $a['total']);

        return [
            'buckets' => $buckets,
            'entities' => array_values($byClient),
        ];
    }

    /**
     * Analisis Umur Hutang Usaha (AP Aging Schedule).
     */
    public function getApAgingSchedule(?Carbon $asOfDate = null): array
    {
        $asOf = ($asOfDate ?? now())->copy()->startOfDay();

        $bills = VendorBill::withSum('payments', 'amount')
            ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED', 'REJECTED'])
            ->get();

        $buckets = [
            'current' => 0.0,
            '1_30' => 0.0,
            '31_60' => 0.0,
            '61_90' => 0.0,
            'over_90' => 0.0,
            'total' => 0.0,
        ];

        $byVendor = [];

        foreach ($bills as $bill) {
            $paid = (float) ($bill->payments_sum_amount ?? 0);
            $amount = max(0.0, (float) ($bill->amount ?? 0) - $paid);
            if ($amount <= 0) {
                continue;
            }

            $dueDate = $bill->due_date ? Carbon::parse($bill->due_date)->startOfDay() : ($bill->created_at ? $bill->created_at->copy()->startOfDay() : $asOf);
            $daysOverdue = (int) $dueDate->diffInDays($asOf, false);

            $bucketKey = $this->resolveAgingBucket($daysOverdue);
            $buckets[$bucketKey] += $amount;
            $buckets['total'] += $amount;

            $vendorKey = $bill->vendor_type ?? 'GENERAL';
            $vendorName = str_replace('_', ' ', $vendorKey);
            if (!isset($byVendor[$vendorKey])) {
                $byVendor[$vendorKey] = [
                    'name' => $vendorName,
                    'current' => 0.0,
                    '1_30' => 0.0,
                    '31_60' => 0.0,
                    '61_90' => 0.0,
                    'over_90' => 0.0,
                    'total' => 0.0,
                    'bill_count' => 0,
                ];
            }
            $byVendor[$vendorKey][$bucketKey] += $amount;
            $byVendor[$vendorKey]['total'] += $amount;
            $byVendor[$vendorKey]['bill_count']++;
        }

        uasort($byVendor, fn ($a, $b) => $b['total'] <=> $a['total']);

        return [
            'buckets' => $buckets,
            'entities' => array_values($byVendor),
        ];
    }

    protected function resolveAgingBucket(int $daysOverdue): string
    {
        if ($daysOverdue <= 0) {
            return 'current';
        }
        if ($daysOverdue <= 30) {
            return '1_30';
        }
        if ($daysOverdue <= 60) {
            return '31_60';
        }
        if ($daysOverdue <= 90) {
            return '61_90';
        }

        return 'over_90';
    }

    /**
     * Laporan Arus Kas (Cash Flow Statement - PSAK 2 Metode Langsung) dari mutasi Kas & Bank.
     */
    public function getCashFlowStatement(Carbon $dateFrom, Carbon $dateTo): array
    {
        $openingCash = (float) CashBankTransaction::whereDate('trx_date', '<', $dateFrom->toDateString())->sum('amount');

        $transactions = CashBankTransaction::whereDate('trx_date', '>=', $dateFrom->toDateString())
            ->whereDate('trx_date', '<=', $dateTo->toDateString())
            ->whereNotIn('ref_type', ['TRANSFER_IN', 'TRANSFER_OUT'])
            ->get();

        $operatingBuckets = [
            'Penerimaan dari Pelanggan (Invoice & Piutang)' => 0.0,
            'Penerimaan Deposit & Uang Muka Klien' => 0.0,
            'Pembayaran Billing Pabean (MPN G3)' => 0.0,
            'Pembayaran Hutang Vendor & Pelayaran (AP)' => 0.0,
            'Pembayaran DO Pelayaran & Operasional' => 0.0,
            'Pengeluaran Expense & Kas Operasional' => 0.0,
            'Pengembalian Deposit Klien (Refund)' => 0.0,
            'Penerimaan / Pengeluaran Operasional Lainnya' => 0.0,
        ];

        $investingBuckets = [
            'Perolehan / Pelepasan Aset Tetap & Investasi' => 0.0,
        ];

        $financingBuckets = [
            'Saldo Awal / Setoran Modal & Pendanaan' => 0.0,
        ];

        foreach ($transactions as $trx) {
            $amt = (float) $trx->amount;
            $ref = strtoupper((string) ($trx->ref_type ?? 'MANUAL_CASH'));

            if (in_array($ref, ['ASSET_PURCHASE', 'ASSET_SALE', 'INVESTING'], true)) {
                $investingBuckets['Perolehan / Pelepasan Aset Tetap & Investasi'] += $amt;
                continue;
            }

            if (in_array($ref, ['OPENING_BALANCE', 'EQUITY_INJECTION', 'LOAN', 'DIVIDEND', 'FINANCING'], true)) {
                $financingBuckets['Saldo Awal / Setoran Modal & Pendanaan'] += $amt;
                continue;
            }

            match ($ref) {
                'CLIENT_INVOICE', 'CLIENT_INVOICE_PAYMENT' => $operatingBuckets['Penerimaan dari Pelanggan (Invoice & Piutang)'] += $amt,
                'CLIENT_DEPOSIT' => $operatingBuckets['Penerimaan Deposit & Uang Muka Klien'] += $amt,
                'CUSTOMS_BILLING' => $operatingBuckets['Pembayaran Billing Pabean (MPN G3)'] += $amt,
                'VENDOR_BILL' => $operatingBuckets['Pembayaran Hutang Vendor & Pelayaran (AP)'] += $amt,
                'DO_PAYMENT' => $operatingBuckets['Pembayaran DO Pelayaran & Operasional'] += $amt,
                'EXPENSE_REQUEST' => $operatingBuckets['Pengeluaran Expense & Kas Operasional'] += $amt,
                'CLIENT_DEPOSIT_REFUND' => $operatingBuckets['Pengembalian Deposit Klien (Refund)'] += $amt,
                default => $operatingBuckets['Penerimaan / Pengeluaran Operasional Lainnya'] += $amt,
            };
        }

        $formatRows = static fn (array $buckets): array => collect($buckets)
            ->filter(fn ($v) => abs((float) $v) > 0.001)
            ->map(fn ($v, $label) => ['label' => $label, 'amount' => (float) $v])
            ->values()
            ->all();

        $operatingRows = $formatRows($operatingBuckets);
        $investingRows = $formatRows($investingBuckets);
        $financingRows = $formatRows($financingBuckets);

        $netOperating = (float) array_sum($operatingBuckets);
        $netInvesting = (float) array_sum($investingBuckets);
        $netFinancing = (float) array_sum($financingBuckets);
        $netChange = $netOperating + $netInvesting + $netFinancing;
        $endingCash = $openingCash + $netChange;

        return [
            'opening_cash' => $openingCash,
            'operating_rows' => $operatingRows,
            'net_operating' => $netOperating,
            'investing_rows' => $investingRows,
            'net_investing' => $netInvesting,
            'financing_rows' => $financingRows,
            'net_financing' => $netFinancing,
            'net_change' => $netChange,
            'ending_cash' => $endingCash,
        ];
    }
}

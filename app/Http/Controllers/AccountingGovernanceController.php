<?php

namespace App\Http\Controllers;

use App\Models\AnnualBudget;
use App\Models\Asset;
use App\Models\AssetDepreciationLog;
use App\Models\AssetValuationLog;
use App\Models\AuditLog;
use App\Models\ChartOfAccount;
use App\Models\CompanyDeed;
use App\Models\JournalEntry;
use App\Models\Shareholder;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class AccountingGovernanceController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:accounting.view', only: ['index']),
            new Middleware('permission:accounting.governance.manage|accounting.manage|finance.manage', except: ['index']),
        ];
    }

    public function index(Request $request)
    {
        $assets = Asset::with('depreciationLogs')->orderBy('name')->get();
        $depreciationLogs = AssetDepreciationLog::with('asset')->latest('period_ym')->take(50)->get();
        $valuationLogs = AssetValuationLog::with(['asset', 'counterCoa'])->latest('valuation_date')->latest('created_at')->take(50)->get();
        $valuationCoas = ChartOfAccount::where('is_active', true)
            ->whereIn('type', ['EQUITY', 'REVENUE', 'EXPENSE'])
            ->orderBy('code')
            ->get(['id', 'code', 'name', 'type']);
        $deeds = CompanyDeed::with('shareholders')->orderByDesc('deed_date')->get();
        $shareholders = Shareholder::with('deed')->orderByDesc('is_active')->orderByDesc('ownership_pct')->get();
        $budgetYear = (int) $request->query('budget_year', date('Y'));
        $budgets = AnnualBudget::where('budget_year', $budgetYear)->orderBy('division')->get();

        return view('accounting.governance', compact(
            'assets',
            'depreciationLogs',
            'valuationLogs',
            'valuationCoas',
            'deeds',
            'shareholders',
            'budgetYear',
            'budgets'
        ));
    }

    /**
     * Hitung & Posting Riwayat Penyusutan Aset Perusahaan Berkala (Garis Lurus / Saldo Menurun).
     */
    public function runDepreciation(Request $request)
    {
        $validated = $request->validate([
            'period_ym' => 'required|string|regex:/^\d{4}-\d{2}$/',
        ]);

        $periodYm = $validated['period_ym'];
        $entryDate = \Carbon\Carbon::createFromFormat('Y-m', $periodYm)->endOfMonth()->toDateString();
        if (\App\Models\AccountingPeriod::isDateLocked($entryDate)) {
            return back()->with('error', "Penyusutan ditolak: Periode akuntansi {$periodYm} telah DIKUNCI.");
        }

        $posted = 0;
        try {
            DB::transaction(function () use ($periodYm, $entryDate, $request, &$posted) {
                if (\App\Models\AccountingPeriod::isDateLocked($entryDate)) {
                    throw new \DomainException("Penyusutan ditolak: Periode akuntansi {$periodYm} telah DIKUNCI.");
                }

                $assets = Asset::where('category', '!=', 'LAND')
                    ->where('purchase_value', '>', 0)
                    ->whereNotIn('status', ['DISPOSED', 'SOLD', 'RETIRED'])
                    ->lockForUpdate()
                    ->get();

                foreach ($assets as $asset) {
                    if ($asset->purchase_date && $asset->purchase_date->toDateString() > $entryDate) {
                        continue;
                    }
                    if (AssetDepreciationLog::where('asset_id', $asset->id)->where('period_ym', $periodYm)->exists()) {
                        continue;
                    }

                    $cost = (float) $asset->purchase_value + (float) ($asset->valuation_adjustment_idr ?? 0);
                    $salvage = (float) ($asset->salvage_value ?? 0);
                    $lifeYears = max(1, (int) ($asset->useful_life_years ?? 5));
                    $totalMonths = $lifeYears * 12;
                    $priorAccum = (float) AssetDepreciationLog::where('asset_id', $asset->id)->sum('depreciation_amount_idr');
                    $bookBefore = max($salvage, $cost - $priorAccum);

                    if ($bookBefore <= $salvage) {
                        continue;
                    }

                    $method = strtoupper((string) ($asset->depreciation_method ?? 'STRAIGHT_LINE'));
                    if ($method === 'DECLINING_BALANCE') {
                        $monthlyRate = (2.0 / $lifeYears) / 12.0;
                        $monthlyDep = round($bookBefore * $monthlyRate, 2);
                    } else {
                        $monthlyDep = round(max(0, ($cost - $salvage) / $totalMonths), 2);
                    }

                    $monthlyDep = min($monthlyDep, max(0.0, $bookBefore - $salvage));
                    if ($monthlyDep <= 0) {
                        continue;
                    }

                    $newAccum = $priorAccum + $monthlyDep;
                    $bookAfter = max($salvage, $cost - $newAccum);

                    $log = AssetDepreciationLog::create([
                        'asset_id' => $asset->id,
                        'period_ym' => $periodYm,
                        'method' => $method,
                        'depreciation_amount_idr' => $monthlyDep,
                        'accumulated_depreciation_idr' => $newAccum,
                        'book_value_after_idr' => $bookAfter,
                        'created_by_user_id' => $request->user()?->id,
                    ]);

                    $journal = app(\App\Services\Accounting\AccountingService::class)->recordAssetDepreciation(
                        $log,
                        $asset,
                        $entryDate,
                        $request->user()?->id
                    );
                    if ($journal) {
                        $log->update(['journal_entry_id' => $journal->id]);
                    }

                    $posted++;
                }
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Penyusutan berkala periode {$periodYm} selesai dijalankan & dijurnal untuk {$posted} aset perusahaan.");
    }

    /**
     * Revaluasi / Penyesuaian Nilai Aset (Naik / Turun) - mendukung mode selisih (DELTA) & appraisal nilai wajar baru (APPRAISAL).
     */
    public function storeValuation(Request $request)
    {
        $validated = $request->validate([
            'asset_id' => 'required|uuid|exists:assets,id',
            'valuation_date' => 'required|date',
            'valuation_mode' => 'required|in:DELTA,APPRAISAL',
            'direction' => 'nullable|in:UP,DOWN',
            'amount_idr' => 'required|numeric|min:0.01',
            'counter_coa_id' => 'nullable|uuid|exists:chart_of_accounts,id',
            'reason' => 'required|string|max:255',
            'appraisal_ref' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
        ]);

        if (\App\Models\AccountingPeriod::isDateLocked($validated['valuation_date'])) {
            return back()->with('error', "Penyesuaian nilai ditolak: Tanggal [{$validated['valuation_date']}] berada pada periode akuntansi yang telah DIKUNCI.");
        }

        try {
            $log = DB::transaction(function () use ($validated, $request) {
                $asset = Asset::lockForUpdate()->findOrFail($validated['asset_id']);
                $bookBefore = (float) $asset->book_value;

                if ($validated['valuation_mode'] === 'APPRAISAL') {
                    $targetValue = (float) $validated['amount_idr'];
                    $diff = round($targetValue - $bookBefore, 2);
                    if (abs($diff) < 0.01) {
                        throw new \DomainException('Nilai appraisal sama dengan nilai buku saat ini sehingga tidak ada penyesuaian yang perlu dicatat.');
                    }
                    $direction = $diff > 0 ? 'UP' : 'DOWN';
                    $adjustmentAmount = abs($diff);
                } else {
                    $direction = strtoupper((string) ($validated['direction'] ?? 'UP'));
                    $adjustmentAmount = round((float) $validated['amount_idr'], 2);
                    if ($direction === 'DOWN' && $adjustmentAmount > $bookBefore) {
                        throw new \DomainException('Penurunan nilai tidak boleh melebihi nilai buku saat ini (Rp ' . number_format($bookBefore, 0, ',', '.') . ').');
                    }
                }

                $signedDelta = $direction === 'UP' ? $adjustmentAmount : -$adjustmentAmount;
                $bookAfter = round(max(0.0, $bookBefore + $signedDelta), 2);

                $log = AssetValuationLog::create([
                    'asset_id' => $asset->id,
                    'valuation_date' => $validated['valuation_date'],
                    'direction' => $direction,
                    'valuation_mode' => $validated['valuation_mode'],
                    'book_value_before_idr' => $bookBefore,
                    'adjustment_amount_idr' => $adjustmentAmount,
                    'book_value_after_idr' => $bookAfter,
                    'counter_coa_id' => $validated['counter_coa_id'] ?? null,
                    'reason' => trim($validated['reason']),
                    'appraisal_ref' => $validated['appraisal_ref'] ?? null,
                    'notes' => $validated['notes'] ?? null,
                    'created_by_user_id' => $request->user()?->id,
                ]);

                $asset->update([
                    'valuation_adjustment_idr' => round((float) ($asset->valuation_adjustment_idr ?? 0) + $signedDelta, 2),
                ]);

                $journal = app(\App\Services\Accounting\AccountingService::class)->recordAssetValuationAdjustment(
                    $log,
                    $asset,
                    $request->user()?->id
                );
                if ($journal) {
                    $log->update(['journal_entry_id' => $journal->id]);
                }

                AuditLog::record(
                    'ASSET_VALUATION_POSTED',
                    AssetValuationLog::class,
                    $log->id,
                    null,
                    ['asset_code' => $asset->code, 'direction' => $direction, 'adjustment_idr' => $adjustmentAmount, 'book_after' => $bookAfter],
                    $validated['reason']
                );

                return $log;
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $label = $log->direction === 'UP' ? 'Kenaikan nilai (Revaluasi Naik)' : 'Penurunan nilai (Impairment)';
        return back()->with('success', "{$label} sebesar Rp " . number_format((float) $log->adjustment_amount_idr, 0, ',', '.') . ' berhasil dicatat & dijurnal.');
    }

    /**
     * Batalkan (Reversal) Penyesuaian Nilai Aset dengan Jurnal Pembalik Otomatis.
     */
    public function reverseValuation(string $id, Request $request)
    {
        try {
            DB::transaction(function () use ($id, $request) {
                $log = AssetValuationLog::lockForUpdate()->findOrFail($id);
                $asset = Asset::lockForUpdate()->findOrFail($log->asset_id);
                $reverseDate = now()->toDateString();

                if (\App\Models\AccountingPeriod::isDateLocked($reverseDate)) {
                    throw new \DomainException("Pembatalan ditolak: Periode tanggal [{$reverseDate}] sudah dikunci.");
                }

                if ($log->journal_entry_id) {
                    $original = JournalEntry::with('lines')->find($log->journal_entry_id);
                    if ($original) {
                        app(\App\Services\Accounting\AccountingService::class)->reverseEntry(
                            $original,
                            "Pembalikan Revaluasi Aset {$asset->code}: " . ($request->input('reason') ?: $log->reason),
                            $reverseDate,
                            $request->user()?->id
                        );
                    }
                }

                $log->delete();

                $netDelta = (float) AssetValuationLog::where('asset_id', $asset->id)
                    ->selectRaw("COALESCE(SUM(CASE WHEN direction = 'UP' THEN adjustment_amount_idr ELSE -adjustment_amount_idr END), 0) as net_delta")
                    ->value('net_delta');

                $asset->update(['valuation_adjustment_idr' => round($netDelta, 2)]);

                AuditLog::record(
                    'ASSET_VALUATION_REVERSED',
                    AssetValuationLog::class,
                    $log->id,
                    ['direction' => $log->direction, 'adjustment_idr' => $log->adjustment_amount_idr],
                    ['asset_valuation_adjustment_idr' => round($netDelta, 2)],
                    $request->input('reason') ?: 'Reversal penyesuaian nilai aset'
                );
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Penyesuaian nilai aset berhasil dibatalkan dengan jurnal pembalik.');
    }

    public function storeDeed(Request $request)
    {
        $validated = $request->validate([
            'deed_number' => 'required|string|max:80',
            'deed_title' => 'required|string|max:180',
            'deed_date' => 'required|date',
            'notary_name' => 'required|string|max:160',
            'notary_city' => 'nullable|string|max:120',
            'sk_kemenkumham_no' => 'nullable|string|max:120',
            'authorized_capital_idr' => 'nullable|numeric|min:0',
            'paid_up_capital_idr' => 'nullable|numeric|min:0',
            'summary' => 'nullable|string|max:2000',
            'document_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
        ]);

        $docPath = $request->hasFile('document_file')
            ? $request->file('document_file')->store('company_deeds', 'private')
            : null;

        CompanyDeed::create([
            'deed_number' => $validated['deed_number'],
            'deed_title' => $validated['deed_title'],
            'deed_date' => $validated['deed_date'],
            'notary_name' => $validated['notary_name'],
            'notary_city' => $validated['notary_city'] ?? null,
            'sk_kemenkumham_no' => $validated['sk_kemenkumham_no'] ?? null,
            'authorized_capital_idr' => (float) ($validated['authorized_capital_idr'] ?? 0),
            'paid_up_capital_idr' => (float) ($validated['paid_up_capital_idr'] ?? 0),
            'summary' => $validated['summary'] ?? null,
            'document_path' => $docPath,
        ]);

        return back()->with('success', "Akta Perusahaan No. {$validated['deed_number']} berhasil disimpan.");
    }

    public function storeShareholder(Request $request)
    {
        $validated = $request->validate([
            'deed_id' => 'nullable|uuid|exists:company_deeds,id',
            'shareholder_name' => 'required|string|max:160',
            'identity_no' => 'nullable|string|max:80',
            'role_title' => 'nullable|string|max:100',
            'share_count' => 'required|integer|min:0',
            'nominal_per_share_idr' => 'required|numeric|min:0',
            'ownership_pct' => 'required|numeric|min:0|max:100',
            'effective_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $totalCapital = (float) $validated['share_count'] * (float) $validated['nominal_per_share_idr'];

        Shareholder::create([
            'deed_id' => $validated['deed_id'] ?? null,
            'shareholder_name' => $validated['shareholder_name'],
            'identity_no' => $validated['identity_no'] ?? null,
            'role_title' => $validated['role_title'] ?? 'Pemegang Saham',
            'share_count' => (int) $validated['share_count'],
            'nominal_per_share_idr' => (float) $validated['nominal_per_share_idr'],
            'ownership_pct' => (float) $validated['ownership_pct'],
            'total_capital_idr' => $totalCapital,
            'effective_date' => $validated['effective_date'],
            'is_active' => true,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Komposisi pemegang saham [{$validated['shareholder_name']}] berhasil dicatat.");
    }

    public function toggleShareholder(string $id)
    {
        $sh = Shareholder::findOrFail($id);
        $sh->update(['is_active' => !$sh->is_active]);
        return back()->with('success', 'Status riwayat kepemilikan saham diperbarui.');
    }

    /**
     * Annual Budget Independen (tidak terikat dengan Buku Besar Finance/Accounting).
     */
    public function storeBudget(Request $request)
    {
        $validated = $request->validate([
            'budget_year' => 'required|integer|min:2020|max:2100',
            'division' => 'required|string|max:80',
            'cost_center_name' => 'required|string|max:160',
            'planned_amount_idr' => 'required|numeric|min:0',
            'realized_amount_idr' => 'nullable|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        AnnualBudget::create([
            'budget_year' => (int) $validated['budget_year'],
            'division' => $validated['division'],
            'cost_center_name' => $validated['cost_center_name'],
            'planned_amount_idr' => (float) $validated['planned_amount_idr'],
            'realized_amount_idr' => (float) ($validated['realized_amount_idr'] ?? 0),
            'status' => 'ACTIVE',
            'notes' => $validated['notes'] ?? null,
            'created_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('success', "Annual Budget {$validated['budget_year']} ({$validated['division']} - {$validated['cost_center_name']}) berhasil disimpan.");
    }

    public function updateBudgetRealization(Request $request, string $id)
    {
        $validated = $request->validate([
            'realized_amount_idr' => 'required|numeric|min:0',
            'notes' => 'nullable|string|max:500',
        ]);

        $budget = AnnualBudget::findOrFail($id);
        $budget->update([
            'realized_amount_idr' => (float) $validated['realized_amount_idr'],
            'notes' => $validated['notes'] ?? $budget->notes,
        ]);

        return back()->with('success', "Realisasi Annual Budget [{$budget->cost_center_name}] diperbarui.");
    }

    public function updateDeed(Request $request, string $id)
    {
        $deed = CompanyDeed::findOrFail($id);
        $validated = $request->validate([
            'deed_number' => 'required|string|max:80',
            'deed_title' => 'required|string|max:200',
            'deed_date' => 'required|date',
            'notary_name' => 'required|string|max:160',
            'notary_city' => 'nullable|string|max:100',
            'sk_kemenkumham_no' => 'nullable|string|max:120',
            'authorized_capital_idr' => 'nullable|numeric|min:0',
            'paid_up_capital_idr' => 'nullable|numeric|min:0',
            'summary' => 'nullable|string|max:2000',
        ]);

        $deed->update($validated);

        return back()->with('success', "Akta [{$deed->deed_number}] berhasil diperbarui.");
    }

    public function destroyDeed(string $id)
    {
        $deed = CompanyDeed::findOrFail($id);
        $deed->delete();

        return back()->with('success', "Akta [{$deed->deed_number}] dipindahkan ke Recycle Bin.");
    }

    public function updateShareholder(Request $request, string $id)
    {
        $sh = Shareholder::findOrFail($id);
        $validated = $request->validate([
            'shareholder_name' => 'required|string|max:160',
            'identity_no' => 'nullable|string|max:80',
            'role_title' => 'nullable|string|max:100',
            'share_count' => 'required|integer|min:0',
            'nominal_per_share_idr' => 'required|numeric|min:0',
            'ownership_pct' => 'required|numeric|min:0|max:100',
            'effective_date' => 'required|date',
            'notes' => 'nullable|string|max:500',
        ]);

        $validated['total_capital_idr'] = (float) $validated['share_count'] * (float) $validated['nominal_per_share_idr'];
        $sh->update($validated);

        return back()->with('success', "Pemegang saham [{$sh->shareholder_name}] berhasil diperbarui.");
    }

    public function destroyShareholder(string $id)
    {
        $sh = Shareholder::findOrFail($id);
        $sh->delete();

        return back()->with('success', "Pemegang saham [{$sh->shareholder_name}] dipindahkan ke Recycle Bin.");
    }

    public function updateBudget(Request $request, string $id)
    {
        $budget = AnnualBudget::findOrFail($id);
        $validated = $request->validate([
            'budget_year' => 'required|integer|min:2020|max:2100',
            'division' => 'required|string|max:80',
            'cost_center_name' => 'required|string|max:160',
            'planned_amount_idr' => 'required|numeric|min:0',
            'realized_amount_idr' => 'nullable|numeric|min:0',
            'status' => 'nullable|string|in:ACTIVE,CLOSED,ARCHIVED',
            'notes' => 'nullable|string|max:500',
        ]);

        $budget->update([
            'budget_year' => (int) $validated['budget_year'],
            'division' => $validated['division'],
            'cost_center_name' => $validated['cost_center_name'],
            'planned_amount_idr' => (float) $validated['planned_amount_idr'],
            'realized_amount_idr' => (float) ($validated['realized_amount_idr'] ?? $budget->realized_amount_idr),
            'status' => $validated['status'] ?? $budget->status,
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Annual Budget [{$budget->cost_center_name}] berhasil diperbarui.");
    }

    public function destroyBudget(string $id)
    {
        $budget = AnnualBudget::findOrFail($id);
        $budget->delete();

        return back()->with('success', "Annual Budget [{$budget->cost_center_name}] dipindahkan ke Recycle Bin.");
    }
}

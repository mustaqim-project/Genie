<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CeisaExchangeRate;
use App\Models\ClientInvoice;
use App\Models\TaxRule;
use App\Models\VendorBill;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;

class TaxController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|accounting.view', only: ['index', 'show', 'exportEfaktur']),
            new Middleware('permission:finance.manage|accounting.manage', except: ['index', 'show', 'exportEfaktur']),
        ];
    }
    /**
     * Dashboard Perpajakan Logistik & PPJK (PPN 1.1% PMK 71/2022 & PPh 23)
     * Hak Akses: finance.view
     */
    public function index(Request $request)
    {
        Gate::authorize('finance.view');

        $year = (int) ($request->year ?? now()->year);
        $month = (int) ($request->month ?? now()->month);

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        // 1. Rekap PPN Keluaran (PMK 71/PMK.03/2022 - Efektif DPP Nilai Lain, kecualikan VOID/CANCELLED)
        $invoicesQuery = ClientInvoice::with(['client', 'shipment.ceisaDocument'])
            ->whereNotIn('status', ['VOID', 'CANCELLED'])
            ->whereBetween('tanggal', [$startDate, $endDate]);

        $invoices = $invoicesQuery->latest('tanggal')->get();

        $totalDppJasa = $invoices->sum(fn($i) => (float) ($i->biaya_pelayaran_idr + $i->jasa_ppjk_idr + $i->biaya_trucking_idr));
        $totalPpnKeluaran = $invoices->sum(fn($i) => (float) $i->ppn_jasa_idr);
        $totalReimbursableCustoms = $invoices->sum(fn($i) => (float) $i->talangan_pabean_idr);

        // 2. Rekap PPN Masukan (Vendor AP terverifikasi/approved, kecualikan PENDING/REJECTED)
        $vendorBills = VendorBill::with('shipment')
            ->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])
            ->whereBetween('created_at', [$startDate, $endDate])
            ->get();

        $totalVendorSpend = $vendorBills->sum(fn($b) => (float) $b->amount);
        
        // Estimasi PPN Masukan dari vendor resmi pelayaran & TPS menggunakan TaxRule / SystemSetting
        $vatNormalRate = \App\Models\TaxRule::activeRate('PPN_MASUKAN_UMUM', $endDate->toDateString(), (float) \App\Models\SystemSetting::get('finance_ppn_umum_rate_pct', 11.0));
        $vatEligibleBills = $vendorBills->whereIn('vendor_type', ['SHIPPING_LINE', 'TPS']);
        $totalPpnMasukan = $vatEligibleBills->sum(function ($b) use ($vatNormalRate) {
            return round((float) $b->amount * ($vatNormalRate / (100.0 + $vatNormalRate)), 2);
        });

        // 3. Estimasi Pemotongan PPh Pasal 23 berdasarkan TaxRule / SystemSetting
        $pph23Rate = \App\Models\TaxRule::activeRate('PPH_23', $endDate->toDateString(), (float) \App\Models\SystemSetting::get('finance_pph23_rate_pct', 2.0));
        $totalPph23Withheld = round($totalDppJasa * ($pph23Rate / 100), 2);

        // 4. Net PPN Terutang (Kurang / Lebih Bayar)
        $netPpnPayable = $totalPpnKeluaran - $totalPpnMasukan;

        // 5. Kalender Kepatuhan Pajak (Tax Due Dates)
        $nextMonthEnd = $startDate->copy()->addMonth()->endOfMonth();
        $daysUntilPpnDue = now()->diffInDays($nextMonthEnd, false);

        $pph23PaymentDue = $startDate->copy()->addMonth()->setDay(10);
        $pph23ReportDue = $startDate->copy()->addMonth()->setDay(20);

        $taxCalendar = [
            [
                'title' => 'SPT Masa PPN (PMK 71/2022)',
                'period' => $startDate->translatedFormat('F Y'),
                'due_date' => $nextMonthEnd->format('d M Y'),
                'type' => 'PPN_MASA',
                'days_left' => (int) $daysUntilPpnDue,
                'status' => $daysUntilPpnDue < 0 ? 'OVERDUE' : ($daysUntilPpnDue <= 5 ? 'URGENT' : 'ON_SCHEDULE'),
                'description' => 'Batas akhir pembayaran & pelaporan SPT Masa PPN melalui e-Faktur Web DJP',
            ],
            [
                'title' => 'Setor PPh Pasal 23',
                'period' => $startDate->translatedFormat('F Y'),
                'due_date' => $pph23PaymentDue->format('d M Y'),
                'type' => 'PPH23_PAY',
                'days_left' => (int) now()->diffInDays($pph23PaymentDue, false),
                'status' => now()->diffInDays($pph23PaymentDue, false) < 0 ? 'OVERDUE' : 'ON_SCHEDULE',
                'description' => 'Batas akhir pembayaran PPh Pasal 23 yang dipotong melalui pembuatan Kode Billing',
            ],
            [
                'title' => 'Lapor SPT Masa Unifikasi PPh 23',
                'period' => $startDate->translatedFormat('F Y'),
                'due_date' => $pph23ReportDue->format('d M Y'),
                'type' => 'PPH23_REPORT',
                'days_left' => (int) now()->diffInDays($pph23ReportDue, false),
                'status' => now()->diffInDays($pph23ReportDue, false) < 0 ? 'OVERDUE' : 'ON_SCHEDULE',
                'description' => 'Pelaporan bukti potong unifikasi PPh Pasal 23 melalui e-Bupot Unifikasi',
            ],
        ];

        $taxRules = TaxRule::orderBy('tax_type')->orderByDesc('effective_from')->get();
        $exchangeRates = CeisaExchangeRate::orderByDesc('tanggal_mulai')->orderBy('kode_valuta')->take(100)->get();

        return view('finance.tax_index', compact(
            'year',
            'month',
            'startDate',
            'invoices',
            'vendorBills',
            'totalDppJasa',
            'totalPpnKeluaran',
            'totalReimbursableCustoms',
            'totalVendorSpend',
            'totalPpnMasukan',
            'totalPph23Withheld',
            'netPpnPayable',
            'taxCalendar',
            'taxRules',
            'exchangeRates'
        ));
    }

    /**
     * Export Rekap Faktur Pajak Keluaran ke format CSV (format e-Faktur DJP compatible)
     */
    public function exportEfaktur(Request $request)
    {
        Gate::authorize('finance.view');

        $year = (int) ($request->year ?? now()->year);
        $month = (int) ($request->month ?? now()->month);

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $invoices = ClientInvoice::with(['client', 'shipment.ceisaDocument'])
            ->whereNotIn('status', ['VOID', 'CANCELLED'])
            ->whereBetween('tanggal', [$startDate, $endDate])
            ->latest('tanggal')
            ->get();

        $fileName = "rekap_efaktur_ppn_pmk71_{$year}_{$month}.csv";

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileName}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () use ($invoices) {
            $file = fopen('php://output', 'w');
            // Menulis BOM UTF-8 agar Excel membuka dengan karakter benar
            fputs($file, "\xEF\xBB\xBF");

            // Header kolom
            fputcsv($file, [
                'FK', 'KODE_OBJEK', 'NO_FAKTUR', 'TANGGAL_FAKTUR', 'NPWP_KLIEN', 'NAMA_KLIEN', 
                'ALAMAT_KLIEN', 'DPP_NILAI_LAIN', 'PPN_1_1', 'PPN_BM', 'REFERENSI_INVOICE'
            ]);

            foreach ($invoices as $inv) {
                $dpp = (float) ($inv->biaya_pelayaran_idr + $inv->jasa_ppjk_idr + $inv->biaya_trucking_idr);
                $ppn = (float) $inv->ppn_jasa_idr;

                fputcsv($file, [
                    'FK',
                    '04', // Kode Transaksi 04: PPN DPP Nilai Lain PMK 71/2022
                    '040.' . date('y') . '.9' . substr(preg_replace('/\D/', '', $inv->id), 0, 7),
                    $inv->tanggal ? $inv->tanggal->format('d/m/Y') : date('d/m/Y'),
                    $inv->client?->npwp ?? '00.000.000.0-000.000',
                    $inv->client?->name ?? 'KLIEN UMUM',
                    $inv->client?->address ?? 'DKI Jakarta',
                    number_format($dpp, 2, '.', ''),
                    number_format($ppn, 2, '.', ''),
                    '0.00',
                    $inv->invoice_no,
                ]);
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    public function storeRule(Request $request)
    {
        Gate::authorize('finance.manage');

        $validated = $request->validate([
            'tax_type' => 'required|string|max:40',
            'rate_pct' => 'required|numeric|min:0|max:100',
            'tax_base_description' => 'required|string|max:200',
            'effective_from' => 'required|date',
            'effective_until' => 'nullable|date|after_or_equal:effective_from',
            'regulatory_reference' => 'required|string|max:150',
            'calculation_method' => 'nullable|string|max:60',
        ]);

        $rule = TaxRule::create([
            'tax_type' => strtoupper(trim($validated['tax_type'])),
            'rate_pct' => $validated['rate_pct'],
            'tax_base_description' => $validated['tax_base_description'],
            'effective_from' => $validated['effective_from'],
            'effective_until' => $validated['effective_until'] ?? null,
            'regulatory_reference' => $validated['regulatory_reference'],
            'calculation_method' => $validated['calculation_method'] ?? 'PERCENTAGE_OF_BASE',
            'is_active' => true,
        ]);

        AuditLog::record('CREATE_TAX_RULE', 'TaxRule', $rule->id, null, $rule->only(['tax_type', 'rate_pct', 'effective_from']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $rule]);
        }

        return back()->with('success', "Aturan pajak [{$rule->tax_type}] {$rule->rate_pct}% berhasil ditambahkan.");
    }

    public function updateRule(Request $request, string $id)
    {
        Gate::authorize('finance.manage');

        $rule = TaxRule::findOrFail($id);
        $validated = $request->validate([
            'tax_type' => 'required|string|max:40',
            'rate_pct' => 'required|numeric|min:0|max:100',
            'tax_base_description' => 'required|string|max:200',
            'effective_from' => 'required|date',
            'effective_until' => 'nullable|date|after_or_equal:effective_from',
            'regulatory_reference' => 'required|string|max:150',
            'calculation_method' => 'nullable|string|max:60',
            'is_active' => 'nullable|boolean',
        ]);

        $old = $rule->only(['tax_type', 'rate_pct', 'is_active']);
        $rule->update([
            'tax_type' => strtoupper(trim($validated['tax_type'])),
            'rate_pct' => $validated['rate_pct'],
            'tax_base_description' => $validated['tax_base_description'],
            'effective_from' => $validated['effective_from'],
            'effective_until' => $validated['effective_until'] ?? null,
            'regulatory_reference' => $validated['regulatory_reference'],
            'calculation_method' => $validated['calculation_method'] ?? $rule->calculation_method,
            'is_active' => (bool) ($validated['is_active'] ?? $rule->is_active),
        ]);

        AuditLog::record('UPDATE_TAX_RULE', 'TaxRule', $rule->id, $old, $rule->only(['tax_type', 'rate_pct', 'is_active']));

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $rule->fresh()]);
        }

        return back()->with('success', "Aturan pajak [{$rule->tax_type}] berhasil diperbarui.");
    }

    public function toggleRule(string $id)
    {
        Gate::authorize('finance.manage');

        $rule = TaxRule::findOrFail($id);
        $rule->update(['is_active' => !$rule->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $rule->is_active]);
        }

        return back()->with('success', "Status aturan pajak [{$rule->tax_type}] diperbarui.");
    }

    public function destroyRule(string $id)
    {
        Gate::authorize('finance.manage');

        $rule = TaxRule::findOrFail($id);
        $rule->delete();
        AuditLog::record('SOFT_DELETE_TAX_RULE', 'TaxRule', $rule->id, ['tax_type' => $rule->tax_type], ['status' => 'SOFT_DELETED']);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Aturan pajak dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Aturan pajak [{$rule->tax_type}] dipindahkan ke Recycle Bin.");
    }

    public function storeExchangeRate(Request $request)
    {
        Gate::authorize('finance.manage');

        $validated = $request->validate([
            'kode_valuta' => 'required|string|max:10',
            'nilai_kurs' => 'required|numeric|min:0.0001',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'nomor_kmk' => 'nullable|string|max:100',
            'sumber' => 'nullable|string|max:50',
        ]);

        $rate = CeisaExchangeRate::create([
            'kode_valuta' => strtoupper(trim($validated['kode_valuta'])),
            'nilai_kurs' => $validated['nilai_kurs'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'nomor_kmk' => $validated['nomor_kmk'] ?? null,
            'sumber' => $validated['sumber'] ?? 'MANUAL_FINANCE',
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $rate]);
        }

        return back()->with('success', "Kurs pajak [{$rate->kode_valuta}] Rp " . number_format((float) $rate->nilai_kurs, 2, ',', '.') . " berhasil ditambahkan.");
    }

    public function updateExchangeRate(Request $request, string $id)
    {
        Gate::authorize('finance.manage');

        $rate = CeisaExchangeRate::findOrFail($id);
        $validated = $request->validate([
            'kode_valuta' => 'required|string|max:10',
            'nilai_kurs' => 'required|numeric|min:0.0001',
            'tanggal_mulai' => 'required|date',
            'tanggal_selesai' => 'required|date|after_or_equal:tanggal_mulai',
            'nomor_kmk' => 'nullable|string|max:100',
        ]);

        $rate->update([
            'kode_valuta' => strtoupper(trim($validated['kode_valuta'])),
            'nilai_kurs' => $validated['nilai_kurs'],
            'tanggal_mulai' => $validated['tanggal_mulai'],
            'tanggal_selesai' => $validated['tanggal_selesai'],
            'nomor_kmk' => $validated['nomor_kmk'] ?? $rate->nomor_kmk,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $rate->fresh()]);
        }

        return back()->with('success', "Kurs pajak [{$rate->kode_valuta}] berhasil diperbarui.");
    }

    public function destroyExchangeRate(string $id)
    {
        Gate::authorize('finance.manage');

        $rate = CeisaExchangeRate::findOrFail($id);
        $rate->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Kurs pajak dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Kurs pajak [{$rate->kode_valuta}] dipindahkan ke Recycle Bin.");
    }
}

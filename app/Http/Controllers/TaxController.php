<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\CeisaExchangeRate;
use App\Models\ClientInvoice;
use App\Models\ProjectTaxInvoice;
use App\Models\Shipment;
use App\Models\TaxRule;
use App\Models\VendorBill;
use App\Services\Finance\CoretaxEfakturParserService;
use App\Services\Finance\CoretaxXmlExportService;
use App\Services\Security\CsvSanitizer;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Storage;

class TaxController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:tax.view|tax.manage|tax.export|finance.view|accounting.view', only: ['index', 'show']),
            new Middleware('permission:tax.export|tax.view|finance.view|accounting.view', only: ['exportEfaktur', 'exportCoretaxXml', 'downloadCoretaxEfaktur']),
            new Middleware('permission:tax.manage|finance.manage|accounting.manage', except: ['index', 'show', 'exportEfaktur', 'exportCoretaxXml', 'downloadCoretaxEfaktur']),
        ];
    }

    /**
     * Data bersama pelaporan faktur pajak per project & unggahan e-Faktur Coretax (untuk Finance & Accounting).
     *
     * @return array<string, mixed>
     */
    public static function buildProjectTaxReportingData(?Carbon $startDate = null, ?Carbon $endDate = null): array
    {
        if (!Schema::hasTable('project_tax_invoices')) {
            return [
                'projectTaxInvoices' => collect(),
                'projectTaxSummary' => [
                    'total_count' => 0,
                    'keluaran_count' => 0,
                    'masukan_count' => 0,
                    'uploaded_coretax_count' => 0,
                    'reported_spt_count' => 0,
                    'pending_count' => 0,
                    'total_ppn_keluaran_faktur' => 0.0,
                    'total_ppn_masukan_faktur' => 0.0,
                ],
                'availableShipments' => collect(),
                'availableInvoices' => collect(),
                'projectTaxStatusMap' => collect(),
            ];
        }

        $query = ProjectTaxInvoice::with(['shipment.client', 'clientInvoice', 'recorder', 'reporter'])
            ->latest('tanggal_faktur')
            ->latest();

        $allTaxInvoices = $query->get();
        $filteredTaxInvoices = $allTaxInvoices;

        if ($startDate && $endDate) {
            $from = $startDate->copy()->startOfDay();
            $to = $endDate->copy()->endOfDay();
            $filteredTaxInvoices = $allTaxInvoices->filter(function (ProjectTaxInvoice $pt) use ($from, $to): bool {
                $refDate = $pt->tanggal_faktur ?: $pt->created_at;
                return $refDate ? $refDate->between($from, $to) : true;
            })->values();
        }

        $summary = [
            'total_count' => $filteredTaxInvoices->count(),
            'keluaran_count' => $filteredTaxInvoices->where('tax_direction', ProjectTaxInvoice::DIRECTION_KELUARAN)->count(),
            'masukan_count' => $filteredTaxInvoices->where('tax_direction', ProjectTaxInvoice::DIRECTION_MASUKAN)->count(),
            'uploaded_coretax_count' => $filteredTaxInvoices->filter(fn (ProjectTaxInvoice $pt) => !empty($pt->efaktur_file_path))->count(),
            'reported_spt_count' => $filteredTaxInvoices->whereIn('reporting_status', [
                ProjectTaxInvoice::STATUS_REPORTED_SPT,
                ProjectTaxInvoice::STATUS_APPROVED_DJP,
            ])->count(),
            'pending_count' => $filteredTaxInvoices->whereIn('reporting_status', [
                ProjectTaxInvoice::STATUS_DRAFT,
                ProjectTaxInvoice::STATUS_READY_UPLOAD,
            ])->count(),
            'total_ppn_keluaran_faktur' => (float) $filteredTaxInvoices->where('tax_direction', ProjectTaxInvoice::DIRECTION_KELUARAN)->sum('ppn_idr'),
            'total_ppn_masukan_faktur' => (float) $filteredTaxInvoices->where('tax_direction', ProjectTaxInvoice::DIRECTION_MASUKAN)->sum('ppn_idr'),
        ];

        $availableShipments = Shipment::with('client')->whereNull('closed_at')->latest()->limit(100)->get();
        $availableInvoices = ClientInvoice::with(['client', 'shipment'])
            ->whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
            ->latest('tanggal')
            ->limit(100)
            ->get();

        $projectTaxStatusMap = $allTaxInvoices->groupBy('shipment_id');

        return [
            'projectTaxInvoices' => $filteredTaxInvoices,
            'projectTaxSummary' => $summary,
            'availableShipments' => $availableShipments,
            'availableInvoices' => $availableInvoices,
            'projectTaxStatusMap' => $projectTaxStatusMap,
        ];
    }

    /**
     * Dashboard Perpajakan Logistik & PPJK (PPN 1.1% PMK 71/2022 & PPh 23)
     * Hak Akses: finance.view | accounting.view
     */
    public function index(Request $request)
    {
        if (!Gate::any(['tax.view', 'tax.manage', 'tax.export', 'finance.view', 'accounting.view'])) {
            abort(403);
        }

        $year = (int) ($request->year ?? now()->year);
        $month = (int) ($request->month ?? now()->month);

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        // 1. Rekap PPN Keluaran (PMK 71/PMK.03/2022 - Efektif DPP Nilai Lain, kecualikan DRAFT/VOID/CANCELLED/CREDIT_NOTE)
        $invoicesQuery = ClientInvoice::with(['client', 'shipment.ceisaDocument'])
            ->whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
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
        $projectTaxData = self::buildProjectTaxReportingData($startDate, $endDate);

        return view('finance.tax_index', array_merge(compact(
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
        ), $projectTaxData));
    }

    /**
     * Export Rekap Faktur Pajak Keluaran ke format CSV (format e-Faktur DJP compatible)
     */
    public function exportEfaktur(Request $request)
    {
        if (!Gate::any(['tax.export', 'tax.view', 'finance.view', 'accounting.view'])) {
            abort(403);
        }

        $year = (int) ($request->year ?? now()->year);
        $month = (int) ($request->month ?? now()->month);

        $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
        $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();

        $invoices = ClientInvoice::with(['client', 'shipment.ceisaDocument'])
            ->whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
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

                fputcsv($file, CsvSanitizer::escapeRow([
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
                ]));
            }

            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Faktur Pajak Keluaran ke format XML resmi Coretax DJP (skema TaxInvoiceBulk / TaxInvoice.xsd).
     * Hak Akses: finance.view | accounting.view
     */
    public function exportCoretaxXml(Request $request, CoretaxXmlExportService $exporter)
    {
        if (!Gate::any(['tax.export', 'tax.view', 'finance.view', 'accounting.view'])) {
            abort(403);
        }

        $year = (int) ($request->year ?? now()->year);
        $month = max(1, min(12, (int) ($request->month ?? now()->month)));
        $source = strtolower(trim((string) $request->input('source', 'invoices')));
        $vatRate = in_array((int) $request->input('vat_rate', 12), [11, 12], true)
            ? (int) $request->input('vat_rate', 12)
            : 12;
        $trxCode = trim((string) $request->input('trx_code', '04')) ?: '04';
        $serviceCode = trim((string) $request->input('service_code', '000000')) ?: '000000';
        $unitCode = trim((string) $request->input('unit_code', 'UM.0033')) ?: 'UM.0033';

        $options = [
            'vat_rate' => $vatRate,
            'trx_code' => $trxCode,
            'service_code' => $serviceCode,
            'unit_code' => $unitCode,
        ];

        $invoiceId = trim((string) $request->input('invoice_id', ''));
        $projectTaxId = trim((string) $request->input('project_tax_id', ''));

        if ($projectTaxId !== '' || $source === 'project_faktur') {
            $query = ProjectTaxInvoice::with(['shipment.client', 'clientInvoice.client'])
                ->where('tax_direction', ProjectTaxInvoice::DIRECTION_KELUARAN)
                ->where('reporting_status', '!=', ProjectTaxInvoice::STATUS_REPLACED);

            if ($projectTaxId !== '') {
                $query->where('id', $projectTaxId);
            } else {
                $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
                $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
                $ym = sprintf('%04d-%02d', $year, $month);
                $mm = sprintf('%02d', $month);
                $query->where(function ($q) use ($startDate, $endDate, $ym, $mm, $year) {
                    $q->whereBetween('tanggal_faktur', [$startDate->toDateString(), $endDate->toDateString()])
                        ->orWhere('masa_pajak', $ym)
                        ->orWhere(function ($q2) use ($year, $mm) {
                            $q2->where('tahun_pajak', $year)->where('masa_pajak', $mm);
                        });
                });
            }

            $items = $query->latest('tanggal_faktur')->get();
            $result = $exporter->buildFromProjectTaxInvoices($items, $options);
            $fileSlug = $projectTaxId !== ''
                ? 'coretax_efaktur_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($items->first()?->clientInvoice?->invoice_no ?? $projectTaxId))
                : "coretax_efaktur_project_{$year}_" . str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        } else {
            $query = ClientInvoice::with(['client', 'shipment.ceisaDocument'])
                ->whereNotIn('status', [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'])
                ->where('ppn_jasa_idr', '>', 0);

            if ($invoiceId !== '') {
                $query->where('id', $invoiceId);
            } else {
                $startDate = Carbon::createFromDate($year, $month, 1)->startOfMonth();
                $endDate = Carbon::createFromDate($year, $month, 1)->endOfMonth();
                $query->whereBetween('tanggal', [$startDate, $endDate]);
            }

            $invoices = $query->latest('tanggal')->get();
            $result = $exporter->buildFromClientInvoices($invoices, $options);
            $fileSlug = $invoiceId !== ''
                ? 'coretax_efaktur_' . preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($invoices->first()?->invoice_no ?? $invoiceId))
                : "coretax_efaktur_keluaran_{$year}_" . str_pad((string) $month, 2, '0', STR_PAD_LEFT);
        }

        if (($result['invoice_count'] ?? 0) === 0) {
            return back()->with('warning', 'Tidak ada faktur keluaran kena PPN yang siap diekspor ke XML Coretax pada periode atau filter yang dipilih.');
        }

        try {
            AuditLog::record('EXPORT_CORETAX_XML', 'TaxReport', $fileSlug, null, [
                'source' => $source,
                'invoice_count' => $result['invoice_count'],
                'total_dpp' => $result['total_dpp'],
                'total_other_tax_base' => $result['total_other_tax_base'],
                'total_vat' => $result['total_vat'],
                'vat_rate' => $vatRate,
                'trx_code' => $trxCode,
            ]);
        } catch (\Throwable $e) {
            // Non-blocking audit log
        }

        return response($result['xml'], 200, [
            'Content-Type' => 'application/xml; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$fileSlug}.xml\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ]);
    }

    public function storeRule(Request $request)
    {
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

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
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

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
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

        $rule = TaxRule::findOrFail($id);
        $rule->update(['is_active' => !$rule->is_active]);

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'is_active' => $rule->is_active]);
        }

        return back()->with('success', "Status aturan pajak [{$rule->tax_type}] diperbarui.");
    }

    public function destroyRule(string $id)
    {
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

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
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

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
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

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
        Gate::any(['tax.manage', 'finance.manage', 'accounting.manage']) ?: abort(403);

        $rate = CeisaExchangeRate::findOrFail($id);
        $rate->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Kurs pajak dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Kurs pajak [{$rate->kode_valuta}] dipindahkan ke Recycle Bin.");
    }

    /**
     * Catat pelaporan faktur pajak per project (+ opsional upload langsung file e-Faktur dari Coretax).
     * Hak Akses: finance.manage | accounting.manage
     */
    public function storeProjectTaxInvoice(Request $request, CoretaxEfakturParserService $parser)
    {
        if (!Gate::any(['tax.manage', 'finance.manage', 'accounting.manage'])) {
            abort(403);
        }

        $validated = $request->validate([
            'shipment_id' => 'nullable|exists:shipments,id',
            'client_invoice_id' => 'nullable|exists:client_invoices,id',
            'tax_direction' => 'required|in:KELUARAN,MASUKAN',
            'faktur_kode_transaksi' => 'nullable|string|max:10',
            'nomor_faktur_pajak' => 'nullable|string|max:64',
            'tanggal_faktur' => 'nullable|date',
            'masa_pajak' => 'nullable|string|max:10',
            'npwp_lawan_transaksi' => 'nullable|string|max:32',
            'nama_lawan_transaksi' => 'nullable|string|max:160',
            'dpp_idr' => 'nullable|numeric|min:0',
            'dpp_nilai_lain_idr' => 'nullable|numeric|min:0',
            'ppn_idr' => 'nullable|numeric|min:0',
            'ppnbm_idr' => 'nullable|numeric|min:0',
            'reporting_status' => 'nullable|in:DRAFT,READY_UPLOAD,UPLOADED_CORETAX,APPROVED_DJP,REPORTED_SPT,REPLACED',
            'coretax_reference' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'efaktur_file' => 'nullable|file|mimes:pdf,xml,csv,xlsx,xls,jpg,jpeg,png|max:10240',
        ]);

        $invoice = !empty($validated['client_invoice_id'])
            ? ClientInvoice::with(['client', 'shipment'])->find($validated['client_invoice_id'])
            : null;
        if ($invoice && in_array($invoice->status, [ClientInvoice::STATUS_DRAFT, ClientInvoice::STATUS_VOID, 'CANCELLED'], true)) {
            return back()->with('error', "Faktur pajak tidak dapat ditautkan ke invoice berstatus {$invoice->status}.");
        }
        $shipment = !empty($validated['shipment_id'])
            ? Shipment::with('client')->find($validated['shipment_id'])
            : $invoice?->shipment;

        if (!$shipment && !$invoice) {
            return back()->with('error', 'Pilih minimal satu Project/Shipment atau Invoice terkait faktur pajak.');
        }

        $candidateDate = !empty($validated['tanggal_faktur'])
            ? Carbon::parse($validated['tanggal_faktur'])->toDateString()
            : ($invoice?->tanggal?->toDateString() ?? now()->toDateString());
        if (\App\Models\AccountingPeriod::isDateLocked($candidateDate)) {
            return back()->with('error', "Pencatatan faktur pajak ditolak: Tanggal [{$candidateDate}] berada pada periode akuntansi terkunci.");
        }

        $parsedMeta = [];
        $fileData = [];
        if ($request->hasFile('efaktur_file')) {
            $file = $request->file('efaktur_file');
            $parsedMeta = $parser->parseUploadedFile($file);
            $dir = 'tax/efaktur/' . ($shipment?->id ?? 'general');
            $storedPath = $file->store($dir, 'private');
            $fileData = [
                'efaktur_file_path' => $storedPath,
                'efaktur_file_name' => $file->getClientOriginalName(),
                'efaktur_mime_type' => $file->getClientMimeType(),
                'efaktur_file_size_kb' => (int) max(1, round(($file->getSize() ?: 1024) / 1024)),
            ];
        }

        $tanggalFaktur = !empty($validated['tanggal_faktur'])
            ? Carbon::parse($validated['tanggal_faktur'])
            : (!empty($parsedMeta['tanggal_faktur'])
                ? Carbon::parse($parsedMeta['tanggal_faktur'])
                : ($invoice?->tanggal ?? now()));

        $masaPajak = trim((string) ($validated['masa_pajak'] ?? ''));
        if ($masaPajak === '') {
            $masaPajak = $parsedMeta['masa_pajak'] ?? $tanggalFaktur->format('Y-m');
        }
        $tahunPajak = (int) ($parsedMeta['tahun_pajak'] ?? $tanggalFaktur->format('Y'));

        $defaultDpp = $invoice ? (float) ($invoice->biaya_pelayaran_idr + $invoice->jasa_ppjk_idr + $invoice->biaya_trucking_idr) : 0.0;
        $defaultPpn = $invoice ? (float) $invoice->ppn_jasa_idr : 0.0;

        $dppIdr = isset($validated['dpp_idr']) ? (float) $validated['dpp_idr'] : (float) ($parsedMeta['dpp_idr'] ?? $defaultDpp);
        $dppNilaiLainIdr = isset($validated['dpp_nilai_lain_idr'])
            ? (float) $validated['dpp_nilai_lain_idr']
            : (float) ($parsedMeta['dpp_nilai_lain_idr'] ?? round($dppIdr * 0.1, 2));
        $ppnIdr = isset($validated['ppn_idr']) ? (float) $validated['ppn_idr'] : (float) ($parsedMeta['ppn_idr'] ?? $defaultPpn);
        $ppnbmIdr = isset($validated['ppnbm_idr']) ? (float) $validated['ppnbm_idr'] : (float) ($parsedMeta['ppnbm_idr'] ?? 0.0);

        $status = $validated['reporting_status'] ?? ProjectTaxInvoice::STATUS_DRAFT;
        if (!empty($fileData) && in_array($status, [ProjectTaxInvoice::STATUS_DRAFT, ProjectTaxInvoice::STATUS_READY_UPLOAD], true)) {
            $status = ProjectTaxInvoice::STATUS_UPLOADED_CORETAX;
        }

        $isReported = in_array($status, [ProjectTaxInvoice::STATUS_REPORTED_SPT, ProjectTaxInvoice::STATUS_APPROVED_DJP], true);

        $taxInvoice = ProjectTaxInvoice::create(array_merge([
            'shipment_id' => $shipment?->id,
            'client_invoice_id' => $invoice?->id,
            'tax_direction' => $validated['tax_direction'],
            'faktur_kode_transaksi' => trim((string) ($validated['faktur_kode_transaksi'] ?? ($parsedMeta['faktur_kode_transaksi'] ?? '04'))) ?: '04',
            'nomor_faktur_pajak' => trim((string) ($validated['nomor_faktur_pajak'] ?? ($parsedMeta['nomor_faktur_pajak'] ?? ''))) ?: null,
            'tanggal_faktur' => $tanggalFaktur->toDateString(),
            'masa_pajak' => $masaPajak,
            'tahun_pajak' => $tahunPajak,
            'npwp_lawan_transaksi' => trim((string) ($validated['npwp_lawan_transaksi'] ?? ($parsedMeta['npwp_lawan_transaksi'] ?? ($shipment?->client?->npwp ?? $invoice?->client?->npwp ?? '')))) ?: null,
            'nama_lawan_transaksi' => trim((string) ($validated['nama_lawan_transaksi'] ?? ($parsedMeta['nama_lawan_transaksi'] ?? ($shipment?->client?->name ?? $invoice?->client?->name ?? '')))) ?: null,
            'dpp_idr' => $dppIdr,
            'dpp_nilai_lain_idr' => $dppNilaiLainIdr,
            'ppn_idr' => $ppnIdr,
            'ppnbm_idr' => $ppnbmIdr,
            'reporting_status' => $status,
            'reported_at' => $isReported ? now() : null,
            'coretax_reference' => trim((string) ($validated['coretax_reference'] ?? ($parsedMeta['coretax_reference'] ?? ''))) ?: null,
            'coretax_parsed_meta' => $parsedMeta ?: null,
            'notes' => $validated['notes'] ?? null,
            'recorded_by_user_id' => $request->user()?->id,
            'reported_by_user_id' => $isReported ? $request->user()?->id : null,
        ], $fileData));

        AuditLog::record('CREATE_PROJECT_TAX_INVOICE', 'ProjectTaxInvoice', $taxInvoice->id, null, [
            'shipment_id' => $taxInvoice->shipment_id,
            'nomor_faktur_pajak' => $taxInvoice->nomor_faktur_pajak,
            'reporting_status' => $taxInvoice->reporting_status,
            'has_efaktur_file' => !empty($taxInvoice->efaktur_file_path),
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $taxInvoice->load(['shipment', 'clientInvoice'])]);
        }

        return back()->with('success', 'Pelaporan faktur pajak project' . ($taxInvoice->nomor_faktur_pajak ? " ({$taxInvoice->nomor_faktur_pajak})" : '') . ' berhasil dicatat.');
    }

    /**
     * Perbarui data faktur pajak project (+ opsional ganti/upload e-Faktur Coretax).
     * Hak Akses: finance.manage | accounting.manage
     */
    public function updateProjectTaxInvoice(string $id, Request $request, CoretaxEfakturParserService $parser)
    {
        if (!Gate::any(['tax.manage', 'finance.manage', 'accounting.manage'])) {
            abort(403);
        }

        $taxInvoice = ProjectTaxInvoice::findOrFail($id);

        $validated = $request->validate([
            'tax_direction' => 'nullable|in:KELUARAN,MASUKAN',
            'faktur_kode_transaksi' => 'nullable|string|max:10',
            'nomor_faktur_pajak' => 'nullable|string|max:64',
            'tanggal_faktur' => 'nullable|date',
            'masa_pajak' => 'nullable|string|max:10',
            'npwp_lawan_transaksi' => 'nullable|string|max:32',
            'nama_lawan_transaksi' => 'nullable|string|max:160',
            'dpp_idr' => 'nullable|numeric|min:0',
            'dpp_nilai_lain_idr' => 'nullable|numeric|min:0',
            'ppn_idr' => 'nullable|numeric|min:0',
            'ppnbm_idr' => 'nullable|numeric|min:0',
            'reporting_status' => 'nullable|in:DRAFT,READY_UPLOAD,UPLOADED_CORETAX,APPROVED_DJP,REPORTED_SPT,REPLACED',
            'coretax_reference' => 'nullable|string|max:120',
            'notes' => 'nullable|string|max:1000',
            'efaktur_file' => 'nullable|file|mimes:pdf,xml,csv,xlsx,xls,jpg,jpeg,png|max:10240',
        ]);

        $isFinalized = in_array($taxInvoice->reporting_status, [ProjectTaxInvoice::STATUS_REPORTED_SPT, ProjectTaxInvoice::STATUS_APPROVED_DJP], true);
        $nextStatusInput = $validated['reporting_status'] ?? null;
        if ($isFinalized && $nextStatusInput !== ProjectTaxInvoice::STATUS_REPLACED) {
            $protectedFields = ['tax_direction', 'faktur_kode_transaksi', 'nomor_faktur_pajak', 'tanggal_faktur', 'npwp_lawan_transaksi', 'dpp_idr', 'dpp_nilai_lain_idr', 'ppn_idr', 'ppnbm_idr'];
            foreach ($protectedFields as $pf) {
                if (array_key_exists($pf, $validated) && $validated[$pf] !== null) {
                    return back()->with('error', 'Faktur pajak berstatus REPORTED_SPT / APPROVED_DJP tidak dapat diubah nilai atau identitasnya kecuali melalui status REPLACED.');
                }
            }
        }

        $updates = [];
        foreach (['tax_direction', 'faktur_kode_transaksi', 'nomor_faktur_pajak', 'masa_pajak', 'npwp_lawan_transaksi', 'nama_lawan_transaksi', 'dpp_idr', 'dpp_nilai_lain_idr', 'ppn_idr', 'ppnbm_idr', 'reporting_status', 'coretax_reference', 'notes'] as $field) {
            if (array_key_exists($field, $validated) && $validated[$field] !== null) {
                $updates[$field] = $validated[$field];
            }
        }
        if (!empty($validated['tanggal_faktur'])) {
            $dt = Carbon::parse($validated['tanggal_faktur']);
            $updates['tanggal_faktur'] = $dt->toDateString();
            $updates['tahun_pajak'] = (int) $dt->format('Y');
            if (empty($updates['masa_pajak'])) {
                $updates['masa_pajak'] = $dt->format('Y-m');
            }
        }

        if ($request->hasFile('efaktur_file')) {
            $file = $request->file('efaktur_file');
            $parsedMeta = $parser->parseUploadedFile($file);
            $dir = 'tax/efaktur/' . ($taxInvoice->shipment_id ?? 'general');
            $updates['efaktur_file_path'] = $file->store($dir, 'private');
            $updates['efaktur_file_name'] = $file->getClientOriginalName();
            $updates['efaktur_mime_type'] = $file->getClientMimeType();
            $updates['efaktur_file_size_kb'] = (int) max(1, round(($file->getSize() ?: 1024) / 1024));
            if ($parsedMeta) {
                $updates['coretax_parsed_meta'] = $parsedMeta;
            }
            $nextStatus = $updates['reporting_status'] ?? $taxInvoice->reporting_status;
            if (in_array($nextStatus, [ProjectTaxInvoice::STATUS_DRAFT, ProjectTaxInvoice::STATUS_READY_UPLOAD], true)) {
                $updates['reporting_status'] = ProjectTaxInvoice::STATUS_UPLOADED_CORETAX;
            }
        }

        if (isset($updates['reporting_status']) && in_array($updates['reporting_status'], [ProjectTaxInvoice::STATUS_REPORTED_SPT, ProjectTaxInvoice::STATUS_APPROVED_DJP], true)) {
            $updates['reported_at'] = $taxInvoice->reported_at ?? now();
            $updates['reported_by_user_id'] = $taxInvoice->reported_by_user_id ?? $request->user()?->id;
        }

        $taxInvoice->update($updates);
        AuditLog::record('UPDATE_PROJECT_TAX_INVOICE', 'ProjectTaxInvoice', $taxInvoice->id, null, $updates);

        return back()->with('success', 'Data pelaporan faktur pajak berhasil diperbarui.');
    }

    /**
     * Upload file e-Faktur dari Coretax (PDF / XML / CSV / XLSX / Image) untuk faktur pajak project tertentu.
     * Hak Akses: finance.manage | accounting.manage
     */
    public function uploadCoretaxEfaktur(string $id, Request $request, CoretaxEfakturParserService $parser)
    {
        if (!Gate::any(['tax.manage', 'finance.manage', 'accounting.manage'])) {
            abort(403);
        }

        $taxInvoice = ProjectTaxInvoice::findOrFail($id);

        $validated = $request->validate([
            'efaktur_file' => 'required|file|mimes:pdf,xml,csv,xlsx,xls,jpg,jpeg,png|max:10240',
            'nomor_faktur_pajak' => 'nullable|string|max:64',
            'coretax_reference' => 'nullable|string|max:120',
            'reporting_status' => 'nullable|in:UPLOADED_CORETAX,APPROVED_DJP,REPORTED_SPT',
        ]);

        $file = $request->file('efaktur_file');
        $parsedMeta = $parser->parseUploadedFile($file);
        $dir = 'tax/efaktur/' . ($taxInvoice->shipment_id ?? 'general');
        $storedPath = $file->store($dir, 'private');

        $nextStatus = $validated['reporting_status'] ?? (
            in_array($taxInvoice->reporting_status, [ProjectTaxInvoice::STATUS_REPORTED_SPT, ProjectTaxInvoice::STATUS_APPROVED_DJP], true)
                ? $taxInvoice->reporting_status
                : ProjectTaxInvoice::STATUS_UPLOADED_CORETAX
        );

        $updates = [
            'efaktur_file_path' => $storedPath,
            'efaktur_file_name' => $file->getClientOriginalName(),
            'efaktur_mime_type' => $file->getClientMimeType(),
            'efaktur_file_size_kb' => (int) max(1, round(($file->getSize() ?: 1024) / 1024)),
            'coretax_parsed_meta' => $parsedMeta ?: $taxInvoice->coretax_parsed_meta,
            'reporting_status' => $nextStatus,
        ];

        $explicitNo = trim((string) ($validated['nomor_faktur_pajak'] ?? ''));
        if ($explicitNo !== '') {
            $updates['nomor_faktur_pajak'] = $explicitNo;
        } elseif (empty($taxInvoice->nomor_faktur_pajak) && !empty($parsedMeta['nomor_faktur_pajak'])) {
            $updates['nomor_faktur_pajak'] = $parsedMeta['nomor_faktur_pajak'];
        }

        $explicitRef = trim((string) ($validated['coretax_reference'] ?? ''));
        if ($explicitRef !== '') {
            $updates['coretax_reference'] = $explicitRef;
        } elseif (empty($taxInvoice->coretax_reference) && !empty($parsedMeta['coretax_reference'])) {
            $updates['coretax_reference'] = $parsedMeta['coretax_reference'];
        }

        foreach (['npwp_lawan_transaksi', 'nama_lawan_transaksi', 'faktur_kode_transaksi', 'tanggal_faktur', 'masa_pajak', 'tahun_pajak'] as $autoField) {
            if (empty($taxInvoice->{$autoField}) && !empty($parsedMeta[$autoField])) {
                $updates[$autoField] = $parsedMeta[$autoField];
            }
        }
        if ((float) $taxInvoice->dpp_idr == 0.0 && !empty($parsedMeta['dpp_idr'])) {
            $updates['dpp_idr'] = $parsedMeta['dpp_idr'];
        }
        if ((float) $taxInvoice->dpp_nilai_lain_idr == 0.0 && !empty($parsedMeta['dpp_nilai_lain_idr'])) {
            $updates['dpp_nilai_lain_idr'] = $parsedMeta['dpp_nilai_lain_idr'];
        }
        if ((float) $taxInvoice->ppn_idr == 0.0 && !empty($parsedMeta['ppn_idr'])) {
            $updates['ppn_idr'] = $parsedMeta['ppn_idr'];
        }

        $taxInvoice->update($updates);
        AuditLog::record('UPLOAD_CORETAX_EFAKTUR', 'ProjectTaxInvoice', $taxInvoice->id, null, [
            'efaktur_file_name' => $updates['efaktur_file_name'],
            'nomor_faktur_pajak' => $updates['nomor_faktur_pajak'] ?? $taxInvoice->nomor_faktur_pajak,
        ]);

        return back()->with('success', "File e-Faktur Coretax ({$file->getClientOriginalName()}) berhasil diunggah dan ditautkan.");
    }

    /**
     * Tandai faktur pajak project telah disetujui DJP / dilaporkan pada SPT Masa PPN (Coretax).
     */
    public function markProjectTaxReported(string $id, Request $request)
    {
        if (!Gate::any(['tax.manage', 'finance.manage', 'accounting.manage'])) {
            abort(403);
        }

        $taxInvoice = ProjectTaxInvoice::findOrFail($id);
        $validated = $request->validate([
            'reporting_status' => 'nullable|in:APPROVED_DJP,REPORTED_SPT',
            'coretax_reference' => 'nullable|string|max:120',
            'nomor_faktur_pajak' => 'nullable|string|max:64',
        ]);

        $nextStatus = $validated['reporting_status'] ?? ProjectTaxInvoice::STATUS_REPORTED_SPT;
        $taxInvoice->update([
            'reporting_status' => $nextStatus,
            'reported_at' => now(),
            'reported_by_user_id' => $request->user()?->id,
            'coretax_reference' => trim((string) ($validated['coretax_reference'] ?? '')) ?: $taxInvoice->coretax_reference,
            'nomor_faktur_pajak' => trim((string) ($validated['nomor_faktur_pajak'] ?? '')) ?: $taxInvoice->nomor_faktur_pajak,
        ]);

        AuditLog::record('REPORT_PROJECT_TAX_INVOICE', 'ProjectTaxInvoice', $taxInvoice->id, null, [
            'reporting_status' => $nextStatus,
            'coretax_reference' => $taxInvoice->coretax_reference,
        ]);

        return back()->with('success', 'Faktur pajak project ditandai telah ' . ProjectTaxInvoice::REPORTING_STATUSES[$nextStatus] . '.');
    }

    /**
     * Unduh aman dokumen e-Faktur Coretax yang sudah diunggah.
     */
    public function downloadCoretaxEfaktur(string $id)
    {
        if (!Gate::any(['tax.export', 'tax.view', 'finance.view', 'accounting.view'])) {
            abort(403);
        }

        $taxInvoice = ProjectTaxInvoice::findOrFail($id);
        if (!$taxInvoice->efaktur_file_path || !Storage::disk('private')->exists($taxInvoice->efaktur_file_path)) {
            return back()->with('error', 'File e-Faktur Coretax tidak ditemukan di penyimpanan.');
        }

        return Storage::disk('private')->download(
            $taxInvoice->efaktur_file_path,
            $taxInvoice->efaktur_file_name ?: ('efaktur_' . ($taxInvoice->nomor_faktur_pajak ?: $taxInvoice->id) . '.pdf')
        );
    }

    /**
     * Hapus lunak (soft delete) catatan pelaporan faktur pajak project.
     */
    public function destroyProjectTaxInvoice(string $id)
    {
        if (!Gate::any(['tax.manage', 'finance.manage', 'accounting.manage'])) {
            abort(403);
        }

        $taxInvoice = ProjectTaxInvoice::findOrFail($id);
        $taxInvoice->delete();
        AuditLog::record('SOFT_DELETE_PROJECT_TAX_INVOICE', 'ProjectTaxInvoice', $taxInvoice->id, null, ['status' => 'SOFT_DELETED']);

        return back()->with('success', 'Catatan faktur pajak project dipindahkan ke Recycle Bin.');
    }
}

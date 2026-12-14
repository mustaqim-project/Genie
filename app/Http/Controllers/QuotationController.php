<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\Quotation;
use App\Models\QuotationLine;
use App\Models\SalesOrder;
use App\Services\Shipment\ShipmentWorkflowService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class QuotationController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view|crm.quotation.create|crm.quotation.edit', only: ['index', 'show']),
            new Middleware('permission:crm.quotation.create|crm.manage|crm.deal', only: ['store']),
            new Middleware('permission:crm.quotation.edit|crm.manage|crm.deal', only: ['update', 'updateStatus', 'convertToProject']),
            new Middleware('permission:crm.deal', only: ['convertToSalesOrder', 'convertToInvoice']),
            new Middleware('permission:crm.quotation.delete|crm.manage|crm.deal', only: ['destroy']),
            new Middleware('permission:crm.manage|approval.manage', only: ['approveDiscount']),
        ];
    }
    protected ShipmentWorkflowService $workflowService;

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }
    /**
     * Daftar Penawaran Harga (CRM)
     * Hak Akses: crm.view
     */
    public function index(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.view', 'crm.quotation.create', 'crm.quotation.edit'])),
            403
        );

        $query = Quotation::with(['client', 'lines', 'approver']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }

        $quotations = $query->latest()->paginate(10);
        $clients = Client::select(['id', 'name', 'code', 'surat_kuasa_expired_at', 'is_active'])
            ->orderBy('name')
            ->get();
        $ports = \App\Models\CeisaReference::options('pelabuhan');
        $vendorRates = \App\Models\VendorRate::with('vendor:id,name,vendor_type')
            ->activeValid()
            ->orderBy('service_type')
            ->get();
        $masterCostItems = \App\Models\MasterCostItem::where('is_active', true)->orderBy('category')->orderBy('name')->get();

        $quoAgg = Quotation::selectRaw("
            COUNT(*) as total,
            SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) as draft,
            SUM(CASE WHEN status = 'SENT' THEN 1 ELSE 0 END) as sent,
            SUM(CASE WHEN status = 'ACCEPTED' THEN 1 ELSE 0 END) as accepted,
            SUM(CASE WHEN discount_approval_status = 'PENDING_APPROVAL' THEN 1 ELSE 0 END) as pending_approval
        ")->first();

        $stats = [
            'total' => (int) ($quoAgg->total ?? 0),
            'draft' => (int) ($quoAgg->draft ?? 0),
            'sent' => (int) ($quoAgg->sent ?? 0),
            'accepted' => (int) ($quoAgg->accepted ?? 0),
            'pending_approval' => (int) ($quoAgg->pending_approval ?? 0),
        ];

        return view('crm.quotations_index', compact('quotations', 'clients', 'stats', 'ports', 'vendorRates', 'masterCostItems'));
    }

    /**
     * Buat Penawaran Harga Baru Multi-Line (CRM)
     * Hak Akses: crm.deal
     */
    public function store(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.create', 'crm.manage', 'crm.deal'])),
            403
        );

        $validated = $request->validate([
            'client_id' => 'required|uuid|exists:clients,id',
            'origin_port' => 'required|string|max:100',
            'destination_port' => 'required|string|max:100',
            'valid_until' => 'nullable|date',
            'terms' => 'nullable|string',
            'lines' => 'nullable|array',
            'lines.*.description' => 'required_with:lines|string',
            'lines.*.quantity' => 'required_with:lines|numeric|min:0.01',
            'lines.*.unit' => 'required_with:lines|string',
            'lines.*.unit_price_idr' => 'required_with:lines|numeric|min:0',
            'lines.*.discount_percent' => 'nullable|numeric|min:0|max:100',
            // Fallback single estimate jika tanpa multi-line
            'total_estimate' => 'nullable|numeric|min:0',
        ]);

        // BR-03: Validasi Klien aktif & Surat Kuasa PPJK berlaku >= min_days (default 30 hari kalender)
        $minSkDays = (int) \App\Models\SystemSetting::get('crm_surat_kuasa_min_days', 30);
        $client = Client::find($validated['client_id']);
        if (!$client || !$client->hasValidSuratKuasa($minSkDays)) {
            $errMsg = $client
                ? $client->suratKuasaFailureReason($minSkDays)
                : 'Klien tidak ditemukan.';
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'success' => false, 'message' => $errMsg], 422);
            }
            return back()->withInput()->with('error', $errMsg);
        }

        $quotation = DB::transaction(function () use ($validated) {
            $quotationNumber = Quotation::generateQuotationNo();

            $maxDiscPct = (float) \App\Models\SystemSetting::get('crm_max_discount_without_approval_pct', 10.0);
            $hasDiscountExceeded = false;
            $subtotal = 0;
            $totalDiscount = 0;

            if (!empty($validated['lines'])) {
                foreach ($validated['lines'] as $l) {
                    $qty = (float) $l['quantity'];
                    $price = (float) $l['unit_price_idr'];
                    $discPct = (float) ($l['discount_percent'] ?? 0);
                    if ($discPct > $maxDiscPct) {
                        $hasDiscountExceeded = true;
                    }
                    $lineSub = $qty * $price;
                    $discAmt = $lineSub * ($discPct / 100);
                    $subtotal += ($lineSub - $discAmt);
                    $totalDiscount += $discAmt;
                }
            } else {
                $subtotal = (float) ($validated['total_estimate'] ?? 0);
            }

            $ppnRatePct = \App\Models\TaxRule::activeRate('PPN_JASA', null, (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
            $ppn = round($subtotal * ($ppnRatePct / 100), 2); // PPN Jasa PMK 71/2022
            $total = $subtotal + $ppn;

            $status = $hasDiscountExceeded ? 'DRAFT' : 'SENT';
            $discApproval = $hasDiscountExceeded ? 'PENDING_APPROVAL' : 'NOT_REQUIRED';

            $quo = Quotation::create([
                'quotation_no' => $quotationNumber,
                'client_id' => $validated['client_id'],
                'tanggal' => now(),
                'valid_until' => $validated['valid_until'] ?? now()->addDays(30),
                'pelabuhan_asal' => $validated['origin_port'],
                'pelabuhan_tujuan' => $validated['destination_port'],
                'rincian_biaya' => $validated['lines'] ?? [],
                'subtotal_idr' => $subtotal,
                'ppn_idr' => $ppn,
                'total_idr' => $total,
                'status' => $status,
                'discount_approval_status' => $discApproval,
                'discount_notes' => $hasDiscountExceeded ? 'Diskon melebihi batas toleransi 10% - memerlukan persetujuan Pimpinan (R-OWN).' : null,
                'syarat_ketentuan' => $validated['terms'] ?? null,
                'created_by_user_id' => auth()->id(),
            ]);

            if (!empty($validated['lines'])) {
                foreach ($validated['lines'] as $l) {
                    $qty = (float) $l['quantity'];
                    $price = (float) $l['unit_price_idr'];
                    $discPct = (float) ($l['discount_percent'] ?? 0);
                    $lineSub = $qty * $price;
                    $discAmt = $lineSub * ($discPct / 100);

                    QuotationLine::create([
                        'quotation_id' => $quo->id,
                        'service_code' => $l['service_code'] ?? 'SRV',
                        'description' => $l['description'],
                        'quantity' => $qty,
                        'unit' => $l['unit'] ?? 'SHIPMENT',
                        'unit_price_idr' => $price,
                        'discount_percent' => $discPct,
                        'discount_amount_idr' => $discAmt,
                        'subtotal_idr' => $lineSub - $discAmt,
                    ]);
                }
            }

            return $quo;
        });

        $msg = "Penawaran harga {$quotation->quotation_no} berhasil diterbitkan.";
        if ($quotation->discount_approval_status === 'PENDING_APPROVAL') {
            $msg .= " Menunggu persetujuan diskon (>10%) dari Pimpinan sebelum dapat dikirim.";
        }

        return redirect()->route('crm.quotations.index')->with('success', $msg);
    }

    /**
     * Setujui Diskon Penawaran (Khusus Pimpinan / SuperAdmin R-OWN)
     */
    public function approveDiscount(string $id, Request $request)
    {
        $user = auth()->user();
        $isOwnerOrSys = $user && ($user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-ADM']));

        if (!$isOwnerOrSys) {
            abort(403, 'Hanya Pimpinan (R-OWN) yang berwenang menyetujui diskon khusus penawaran.');
        }

        $validated = $request->validate([
            'action' => 'required|in:APPROVE,REJECT',
            'notes' => 'nullable|string',
        ]);

        $quotation = Quotation::findOrFail($id);
        if (!$user->isSuperAdmin() && $quotation->created_by_user_id && (string) $quotation->created_by_user_id === (string) $user->id) {
            return back()->with('error', 'Pelanggaran SoD: Pembuat penawaran tidak diizinkan menyetujui diskon penawarannya sendiri.');
        }
        if ($validated['action'] === 'APPROVE') {
            $quotation->update([
                'discount_approval_status' => 'APPROVED',
                'approved_by_user_id' => $user->id,
                'status' => 'SENT',
                'discount_notes' => $validated['notes'] ?? 'Disetujui oleh Pimpinan.',
            ]);
            $msg = "Diskon penawaran {$quotation->quotation_no} disetujui. Status beralih ke SENT.";
        } else {
            $quotation->update([
                'discount_approval_status' => 'REJECTED',
                'approved_by_user_id' => $user->id,
                'status' => 'REJECTED',
                'discount_notes' => $validated['notes'] ?? 'Diskon ditolak oleh Pimpinan.',
            ]);
            $msg = "Diskon penawaran {$quotation->quotation_no} ditolak.";
        }

        return back()->with('success', $msg);
    }

    /**
     * Konversi Penawaran Menjadi Sales Order (SO)
     */
    public function convertToSalesOrder(string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.edit', 'crm.manage', 'crm.deal'])),
            403
        );

        $quotation = Quotation::with('client')->findOrFail($id);

        if ($quotation->discount_approval_status === 'PENDING_APPROVAL') {
            return back()->with('error', 'Penawaran ini belum disetujui Pimpinan karena memuat diskon > batas otorisasi (BR-02).');
        }
        if (in_array($quotation->status, ['REJECTED', 'EXPIRED'], true)) {
            return back()->with('error', "Penawaran berstatus {$quotation->status} tidak dapat dikonversi menjadi Sales Order.");
        }
        $minSkDays = (int) \App\Models\SystemSetting::get('crm_surat_kuasa_min_days', 30);
        if (!$quotation->client || !$quotation->client->hasValidSuratKuasa($minSkDays)) {
            $errMsg = $quotation->client ? $quotation->client->suratKuasaFailureReason($minSkDays) : 'Surat Kuasa klien tidak valid (BR-03).';
            return back()->with('error', $errMsg);
        }
        if (SalesOrder::where('quotation_id', $quotation->id)->exists()) {
            return back()->with('info', "Sales Order untuk penawaran {$quotation->quotation_no} sudah pernah diterbitkan.");
        }

        $so = DB::transaction(function () use ($quotation) {
            $quotation->update(['status' => 'ACCEPTED']);

            return SalesOrder::create([
                'order_number' => SalesOrder::generateOrderNumber(),
                'quotation_id' => $quotation->id,
                'client_id' => $quotation->client_id,
                'order_date' => now(),
                'expected_shipment_date' => now()->addDays(7),
                'total_amount_idr' => $quotation->total_idr,
                'status' => 'CONFIRMED',
                'created_by_user_id' => auth()->id(),
                'notes' => "Dikonversi dari Penawaran {$quotation->quotation_no}",
            ]);
        });

        return back()->with('success', "Sales Order {$so->order_number} berhasil dibuat dari penawaran {$quotation->quotation_no}.");
    }

    /**
     * Update Status Penawaran (ACCEPTED / REJECTED)
     * Hak Akses: crm.deal
     */
    public function updateStatus(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.edit', 'crm.manage', 'crm.deal'])),
            403
        );

        $request->validate([
            'status' => 'required|in:DRAFT,SENT,ACCEPTED,REJECTED,EXPIRED',
        ]);

        $quotation = Quotation::findOrFail($id);
        if (
            in_array($request->status, ['SENT', 'ACCEPTED'], true)
            && in_array($quotation->discount_approval_status, ['PENDING_APPROVAL', 'REJECTED'], true)
        ) {
            return back()->with('error', "Status penawaran tidak dapat diubah ke {$request->status} sebelum diskon khusus disetujui oleh Pimpinan (BR-02).");
        }
        $quotation->update(['status' => $request->status]);

        return back()->with('success', "Status penawaran diperbarui menjadi {$request->status}.");
    }

    /**
     * Konversi 1-Klik Penawaran (Quotation / SO) Menjadi Project Shipment
     * Hak Akses: crm.deal
     */
    public function convertToProject(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.edit', 'crm.manage', 'crm.deal'])),
            403
        );

        $quotation = Quotation::with('client')->findOrFail($id);
        if (in_array($quotation->discount_approval_status, ['PENDING_APPROVAL', 'REJECTED'], true)) {
            $errMsg = 'Penawaran belum memperoleh persetujuan diskon Pimpinan (BR-02) sehingga tidak dapat dikonversi menjadi Project Shipment.';
            return $request->expectsJson()
                ? response()->json(['status' => 'error', 'success' => false, 'message' => $errMsg], 422)
                : back()->with('error', $errMsg);
        }
        $client = $quotation->client;

        // BR-03: Validasi Klien aktif & Surat Kuasa PPJK berlaku >= min_days
        $minSkDays = (int) \App\Models\SystemSetting::get('crm_surat_kuasa_min_days', 30);
        if (!$client || !$client->hasValidSuratKuasa($minSkDays)) {
            $errMsg = $client
                ? $client->suratKuasaFailureReason($minSkDays)
                : 'Surat kuasa PPJK klien belum terdaftar. Lengkapi surat kuasa di data Klien sebelum membuat project.';
            if ($request->expectsJson()) {
                return response()->json(['status' => 'error', 'success' => false, 'message' => $errMsg], 422);
            }
            return back()->with('error', $errMsg);
        }

        $validated = $request->validate([
            'nomor_bl_awb' => 'required|string|max:50',
            'eta_date' => 'required|date',
            'jenis_layanan' => 'nullable|in:IMPORT_BC20,EKSPORT_BC30',
        ]);

        $shipment = $this->workflowService->createProject([
            'client_id' => $client->id,
            'nomor_bl_awb' => $validated['nomor_bl_awb'],
            'eta_date' => $validated['eta_date'],
            'jenis_layanan' => $validated['jenis_layanan'] ?? 'IMPORT_BC20',
            'pelabuhan_muat' => $quotation->origin_port,
            'pelabuhan_bongkar' => $quotation->destination_port,
            'catatan' => "Dibuat otomatis dari Penawaran / Sales Order: {$quotation->quotation_number}",
        ], auth()->id());

        $quotation->update(['status' => 'ACCEPTED']);

        return redirect()->route('core.document.show', $shipment->id)
            ->with('success', "Project Shipment [{$shipment->project_no}] berhasil dibuka dari Penawaran {$quotation->quotation_number} dengan penugasan PIC 11 tahapan otomatis.");
    }

    /**
     * Konversi 1-Klik Penawaran (Quotation Approved) Menjadi Invoice Tagihan Resmi (MoM Poin 8)
     * Hak Akses: crm.deal | finance.invoice
     */
    public function convertToInvoice(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.edit', 'crm.manage', 'crm.deal'])),
            403
        );

        try {
            $quotation = null;
            $invoice = DB::transaction(function () use ($id, $request, &$quotation) {
                $quotation = Quotation::with(['client', 'lines'])->lockForUpdate()->findOrFail($id);

                if ($quotation->discount_approval_status === 'PENDING_APPROVAL') {
                    throw new \DomainException('Penawaran ini belum disetujui Pimpinan karena memuat diskon > 10%.');
                }

                if (in_array($quotation->status, ['REJECTED', 'EXPIRED'], true)) {
                    throw new \DomainException("Penawaran {$quotation->quotation_no} berstatus {$quotation->status} sehingga tidak dapat dikonversi menjadi Invoice.");
                }

                $existing = \App\Models\ClientInvoice::where('quotation_id', $quotation->id)
                    ->where('status', '!=', 'VOID')
                    ->lockForUpdate()
                    ->first();

                if ($existing) {
                    throw new \DomainException("Penawaran {$quotation->quotation_no} sudah pernah dikonversi menjadi Invoice {$existing->invoice_no}.");
                }

                $quotation->update(['status' => 'ACCEPTED']);

                $totalTagihan = (float) $quotation->total_idr;
                $jatuhTempo = $request->jatuh_tempo ? \Carbon\Carbon::parse($request->jatuh_tempo) : now()->addDays(14);

                $inv = \App\Models\ClientInvoice::create([
                    'invoice_no' => \App\Models\ClientInvoice::generateInvoiceNo(),
                    'quotation_id' => $quotation->id,
                    'client_id' => $quotation->client_id,
                    'tanggal' => now(),
                    'jatuh_tempo' => $jatuhTempo,
                    'jasa_ppjk_idr' => $quotation->subtotal_idr,
                    'subtotal_idr' => $quotation->subtotal_idr,
                    'ppn_jasa_idr' => $quotation->ppn_idr,
                    'total_tagihan_idr' => $totalTagihan,
                    'deposit_deducted_idr' => 0,
                    'sisa_tagihan_idr' => $totalTagihan,
                    'status' => 'UNPAID',
                    'created_by_user_id' => auth()->id(),
                ]);

                // Salin seluruh baris rincian quotation ke client_invoice_lines
                if ($quotation->lines->isNotEmpty()) {
                    foreach ($quotation->lines as $line) {
                        $lineQty = (float) ($line->quantity ?? 1);
                        $lineUnitPrice = (float) ($line->unit_price_idr ?? ($lineQty > 0 ? round((float) $line->subtotal_idr / $lineQty, 2) : (float) $line->subtotal_idr));
                        \App\Models\ClientInvoiceLine::create([
                            'invoice_id' => $inv->id,
                            'description' => $line->description,
                            'line_kind' => 'JASA',
                            'qty' => $lineQty,
                            'unit' => trim((string) ($line->unit ?? '')) ?: null,
                            'unit_price_idr' => $lineUnitPrice,
                            'amount' => $line->subtotal_idr,
                        ]);
                    }
                } else {
                    \App\Models\ClientInvoiceLine::create([
                        'invoice_id' => $inv->id,
                        'description' => "Jasa Logistik & Kepabeanan sesuai Penawaran {$quotation->quotation_no}",
                        'line_kind' => 'JASA',
                        'qty' => 1,
                        'unit' => 'Shipment',
                        'unit_price_idr' => $quotation->subtotal_idr,
                        'amount' => $quotation->subtotal_idr,
                    ]);
                }

                if ($totalTagihan > 0) {
                    app(\App\Services\Accounting\AccountingService::class)->recordClientInvoiceIssued($inv, auth()->id());
                }

                return $inv;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return redirect()->route('finance.invoices.show', $invoice->id)
            ->with('success', "Invoice {$invoice->invoice_no} berhasil diterbitkan dari Penawaran {$quotation->quotation_no}.");
    }

    /**
     * Perbarui Penawaran Harga (hanya sebelum ACCEPTED/SO/Invoice).
     */
    public function update(Request $request, string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.edit', 'crm.manage', 'crm.deal'])),
            403
        );

        $quotation = Quotation::with('lines')->findOrFail($id);
        if (
            $quotation->status === 'ACCEPTED'
            || SalesOrder::where('quotation_id', $quotation->id)->exists()
            || \App\Models\ClientInvoice::where('quotation_id', $quotation->id)->where('status', '!=', 'VOID')->exists()
        ) {
            return back()->with('error', "Penawaran {$quotation->quotation_no} sudah ACCEPTED atau terkonversi ke SO/Invoice sehingga tidak boleh diubah.");
        }

        $validated = $request->validate([
            'origin_port' => 'required|string|max:100',
            'destination_port' => 'required|string|max:100',
            'valid_until' => 'nullable|date',
            'terms' => 'nullable|string',
            'total_estimate' => 'nullable|numeric|min:0',
            'lines' => 'nullable|array',
            'lines.*.description' => 'required_with:lines|string',
            'lines.*.quantity' => 'required_with:lines|numeric|min:0.01',
            'lines.*.unit' => 'required_with:lines|string',
            'lines.*.unit_price_idr' => 'required_with:lines|numeric|min:0',
            'lines.*.discount_percent' => 'nullable|numeric|min:0|max:100',
        ]);

        DB::transaction(function () use ($quotation, $validated) {
            $maxDiscPct = (float) \App\Models\SystemSetting::get('crm_max_discount_without_approval_pct', 10.0);
            $hasDiscountExceeded = false;
            $subtotal = 0;

            if (!empty($validated['lines'])) {
                foreach ($validated['lines'] as $l) {
                    $qty = (float) $l['quantity'];
                    $price = (float) $l['unit_price_idr'];
                    $discPct = (float) ($l['discount_percent'] ?? 0);
                    if ($discPct > $maxDiscPct) {
                        $hasDiscountExceeded = true;
                    }
                    $lineSub = $qty * $price;
                    $discAmt = $lineSub * ($discPct / 100);
                    $subtotal += ($lineSub - $discAmt);
                }
            } else {
                $subtotal = (float) ($validated['total_estimate'] ?? $quotation->subtotal_idr);
            }

            $ppnRatePct = \App\Models\TaxRule::activeRate('PPN_JASA', null, (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
            $ppn = round($subtotal * ($ppnRatePct / 100), 2);
            $total = $subtotal + $ppn;

            $quotation->update([
                'pelabuhan_asal' => $validated['origin_port'],
                'pelabuhan_tujuan' => $validated['destination_port'],
                'valid_until' => $validated['valid_until'] ?? $quotation->valid_until,
                'syarat_ketentuan' => $validated['terms'] ?? $quotation->syarat_ketentuan,
                'rincian_biaya' => $validated['lines'] ?? $quotation->rincian_biaya,
                'subtotal_idr' => $subtotal,
                'ppn_idr' => $ppn,
                'total_idr' => $total,
                'status' => $hasDiscountExceeded ? 'DRAFT' : $quotation->status,
                'discount_approval_status' => $hasDiscountExceeded ? 'PENDING_APPROVAL' : 'NOT_REQUIRED',
            ]);

            if (!empty($validated['lines'])) {
                $quotation->lines()->delete();
                foreach ($validated['lines'] as $l) {
                    $qty = (float) $l['quantity'];
                    $price = (float) $l['unit_price_idr'];
                    $discPct = (float) ($l['discount_percent'] ?? 0);
                    $lineSub = $qty * $price;
                    $discAmt = $lineSub * ($discPct / 100);
                    QuotationLine::create([
                        'quotation_id' => $quotation->id,
                        'service_code' => $l['service_code'] ?? 'SRV',
                        'description' => $l['description'],
                        'quantity' => $qty,
                        'unit' => $l['unit'] ?? 'SHIPMENT',
                        'unit_price_idr' => $price,
                        'discount_percent' => $discPct,
                        'discount_amount_idr' => $discAmt,
                        'subtotal_idr' => $lineSub - $discAmt,
                    ]);
                }
            }

            \App\Models\AuditLog::record(
                'UPDATE_QUOTATION',
                'Quotation',
                $quotation->id,
                null,
                ['quotation_no' => $quotation->quotation_no, 'subtotal_idr' => $subtotal]
            );
        });

        return back()->with('success', "Penawaran {$quotation->quotation_no} berhasil diperbarui.");
    }

    /**
     * Soft Delete Penawaran Harga (hanya yang belum terkonversi ke SO/Invoice).
     */
    public function destroy(string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.quotation.delete', 'crm.manage', 'crm.deal'])),
            403
        );

        $quotation = Quotation::findOrFail($id);
        if (
            SalesOrder::where('quotation_id', $quotation->id)->exists()
            || \App\Models\ClientInvoice::where('quotation_id', $quotation->id)->where('status', '!=', 'VOID')->exists()
        ) {
            return back()->with('error', "Penawaran {$quotation->quotation_no} sudah terikat dengan SO atau Invoice sehingga tidak dapat dihapus.");
        }

        DB::transaction(function () use ($quotation) {
            $quotation->delete();
            \App\Models\AuditLog::record(
                'SOFT_DELETE_QUOTATION',
                'Quotation',
                $quotation->id,
                ['quotation_no' => $quotation->quotation_no],
                ['status' => 'SOFT_DELETED']
            );
        });

        return back()->with('success', "Penawaran {$quotation->quotation_no} dipindahkan ke Recycle Bin.");
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\AccountingPeriod;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\Client;
use App\Models\ClientDeposit;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\MasterCostItem;
use App\Models\Shipment;
use App\Services\Accounting\AccountingService;
use App\Services\Finance\ProjectExpenseCollectorService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ClientInvoiceController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:finance.view|finance.invoice|finance.invoice.create|finance.invoice.edit|finance.manage', only: ['index', 'show', 'projectExpenses']),
            new Middleware('permission:finance.invoice.create|finance.invoice|finance.manage', only: ['create', 'store']),
            new Middleware('permission:finance.invoice.edit|finance.invoice|finance.manage', only: ['edit', 'update', 'publish', 'addItem', 'updateItem', 'deleteItem', 'revise', 'issueNote']),
            new Middleware('permission:finance.invoice.void|finance.invoice|finance.manage', only: ['voidInvoice']),
            new Middleware('permission:finance.manage|finance.pay', only: ['markAsPaid', 'recordPayment', 'recordBatchPayment']),
        ];
    }
    /**
     * Daftar Seluruh Tagihan Invoice Klien (Finance)
     * Hak Akses: finance.view
     */
    public function index(Request $request)
    {
        Gate::authorize('viewAny', ClientInvoice::class);

        if ($request->filled('create_from_project')) {
            return redirect()->route('finance.invoices.create', [
                'create_from_project' => $request->query('create_from_project'),
            ]);
        }

        $query = ClientInvoice::with(['client', 'shipment', 'lines']);

        if ($request->filled('status')) {
            $query->where('status', $request->status);
        }
        if ($request->filled('invoice_type')) {
            $query->where('invoice_type', strtoupper((string) $request->invoice_type));
        }

        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function ($q) use ($s) {
                $q->where('invoice_no', 'like', "%{$s}%")
                  ->orWhereHas('client', fn($cq) => $cq->where('name', 'like', "%{$s}%"))
                  ->orWhereHas('shipment', fn($sq) => $sq->where('project_no', 'like', "%{$s}%")->orWhere('nomor_bl_awb', 'like', "%{$s}%"));
            });
        }

        $invoices = $query->latest()->paginate(10)->withQueryString();

        $activeQuery = fn () => ClientInvoice::whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED']);
        $sumSigned = static function ($items, string $col): float {
            return (float) $items->sum(function ($inv) use ($col) {
                $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                return $sign * (float) ($inv->{$col} ?? 0);
            });
        };
        $activeInvoicesAll = $activeQuery()->get(['status', 'invoice_type', 'note_type', 'total_tagihan_idr']);

        $stats = [
            'total' => ClientInvoice::count(),
            'draft' => ClientInvoice::where('status', 'DRAFT')->count(),
            'paid' => ClientInvoice::where('status', 'PAID')->count(),
            'unpaid' => ClientInvoice::whereIn('status', ['UNPAID', 'PARTIALLY_PAID'])->count(),
            'total_amount' => $sumSigned($activeInvoicesAll, 'total_tagihan_idr'),
            'jasa_amount' => $sumSigned($activeInvoicesAll->where('invoice_type', '!=', 'REMBES'), 'total_tagihan_idr'),
            'rembes_amount' => $sumSigned($activeInvoicesAll->where('invoice_type', 'REMBES'), 'total_tagihan_idr'),
        ];

        $bankAccounts = CashBankAccount::where('is_active', true)->orderBy('name')->get();
        $payableInvoices = ClientInvoice::with(['client:id,name', 'shipment:id,project_no'])
            ->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED', 'PAID'])
            ->where(function ($q) {
                $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE');
            })
            ->where('sisa_tagihan_idr', '>', 0)
            ->orderBy('tanggal')
            ->orderBy('invoice_no')
            ->get([
                'id', 'invoice_no', 'client_id', 'shipment_id', 'invoice_type',
                'tanggal', 'jatuh_tempo', 'total_tagihan_idr', 'paid_amount_idr', 'sisa_tagihan_idr', 'status',
            ])
            ->map(static fn (ClientInvoice $inv) => [
                'id' => $inv->id,
                'invoice_no' => $inv->invoice_no,
                'client_id' => $inv->client_id,
                'client_name' => $inv->client?->name ?? 'Klien',
                'project_no' => $inv->shipment?->project_no ?? '-',
                'invoice_type' => $inv->invoice_type ?? 'COMBINED',
                'tanggal' => $inv->tanggal?->format('Y-m-d') ?? '',
                'jatuh_tempo' => $inv->jatuh_tempo?->format('Y-m-d') ?? '',
                'total_tagihan_idr' => (float) $inv->total_tagihan_idr,
                'sisa_tagihan_idr' => (float) $inv->sisa_tagihan_idr,
                'status' => $inv->status,
            ])
            ->values();

        $batchPayableClients = $payableInvoices
            ->groupBy('client_id')
            ->map(static fn ($items, $cid) => [
                'id' => $cid,
                'name' => $items->first()['client_name'],
                'count' => $items->count(),
                'total_sisa' => (float) $items->sum('sisa_tagihan_idr'),
            ])
            ->sortBy('name')
            ->values();

        return view('finance.invoices_index', compact('invoices', 'stats', 'bankAccounts', 'payableInvoices', 'batchPayableClients'));
    }

    /**
     * Muat data master pendukung form Buat / Edit Draft Invoice.
     */
    protected function loadInvoiceFormData(?ClientInvoice $editingInvoice = null): array
    {
        $fallbackPpn = (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1);
        $fallbackPph23 = (float) \App\Models\SystemSetting::get('finance_pph23_rate_pct', 2.0);
        $fallbackPphFinal = (float) \App\Models\SystemSetting::get('finance_pph_final_rate_pct', 0.5);

        $taxConfig = [
            'ppn_jasa_pct' => \App\Models\TaxRule::activeRate('PPN_JASA', null, $fallbackPpn),
            'pph23_pct' => \App\Models\TaxRule::activeRate('PPH_23', null, $fallbackPph23),
            'pph_final_pct' => \App\Models\TaxRule::activeRate('PPH_FINAL', null, $fallbackPphFinal),
        ];

        $clients = Client::where('is_active', true)->orderBy('name')->get();
        if ($editingInvoice && $editingInvoice->client && !$clients->contains('id', $editingInvoice->client_id)) {
            $clients->prepend($editingInvoice->client);
        }

        $shipments = Shipment::with('client:id,name,npwp')->latest()->take(100)->get();
        if ($editingInvoice && $editingInvoice->shipment && !$shipments->contains('id', $editingInvoice->shipment_id)) {
            $shipments->prepend($editingInvoice->shipment->loadMissing('client:id,name,npwp'));
        }

        $masterCostItems = MasterCostItem::where('is_active', true)->orderBy('category')->orderBy('name')->get();

        $shipmentIds = $shipments->pluck('id')->filter()->values()->all();
        $activeProjectInvoices = [];
        if (!empty($shipmentIds)) {
            $primaryInvoices = ClientInvoice::whereIn('shipment_id', $shipmentIds)
                ->whereNotIn('status', [ClientInvoice::STATUS_VOID, 'CANCELLED'])
                ->where(function ($q) {
                    $q->whereNull('note_type')->orWhere('note_type', 'INVOICE');
                })
                ->when($editingInvoice, fn ($q) => $q->where('id', '!=', $editingInvoice->id))
                ->latest('created_at')
                ->get(['id', 'shipment_id', 'invoice_no', 'status', 'paid_amount_idr', 'deposit_deducted_idr', 'note_type']);

            foreach ($primaryInvoices as $pi) {
                $sid = (string) $pi->shipment_id;
                if (isset($activeProjectInvoices[$sid])) {
                    continue;
                }
                $activeProjectInvoices[$sid] = [
                    'id' => $pi->id,
                    'invoice_no' => $pi->invoice_no,
                    'status' => $pi->status,
                    'is_editable' => $pi->isEditableBeforePayment(),
                    'edit_url' => route('finance.invoices.edit', $pi->id),
                    'show_url' => route('finance.invoices.show', $pi->id),
                ];
            }
        }

        return compact('clients', 'shipments', 'taxConfig', 'masterCostItems', 'activeProjectInvoices');
    }

    /**
     * Validasi dan hitung seluruh komponen nominal & pajak invoice dari input form.
     *
     * @return array<string, mixed>|\Illuminate\Http\RedirectResponse|\Illuminate\Http\JsonResponse
     */
    protected function prepareInvoiceSubmission(Request $request, bool $enforceDocBlocking, ?ClientInvoice $editingInvoice = null)
    {
        // Bersihkan baris item yang benar-benar kosong sebelum validasi
        if (is_array($request->input('items'))) {
            $filteredItems = array_values(array_filter($request->input('items'), static function ($row) {
                if (!is_array($row)) {
                    return false;
                }
                $desc = trim((string) ($row['description'] ?? ''));
                $price = (string) ($row['unit_price_idr'] ?? '');
                return $desc !== '' || ($price !== '' && (float) $price > 0);
            }));
            $request->merge(['items' => $filteredItems]);
        }

        $validated = $request->validate([
            'save_mode' => 'nullable|string|in:draft,issue',
            'client_id' => 'required_without:shipment_id|nullable|uuid|exists:clients,id',
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'invoice_type' => 'nullable|string|in:JASA,REMBES,GABUNGAN',
            'tanggal' => 'required|date',
            'jatuh_tempo' => 'required|date|after_or_equal:tanggal',
            'talangan_pabean_idr' => 'nullable|numeric|min:0',
            'biaya_pelayaran_idr' => 'nullable|numeric|min:0',
            'jasa_ppjk_idr' => 'nullable|numeric|min:0',
            'biaya_trucking_idr' => 'nullable|numeric|min:0',
            'hpp_idr' => 'nullable|numeric|min:0',
            'ppn_jasa_idr' => 'nullable|numeric|min:0',
            'pph_type' => 'nullable|string|in:NONE,PPH_23,PPH_FINAL',
            'catatan' => 'nullable|string|max:500',
            'proof_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'items' => 'nullable|array',
            'items.*.description' => 'required_with:items|string|max:255',
            'items.*.line_kind' => 'nullable|string|in:JASA,REMBES',
            'items.*.cost_bucket' => 'nullable|string|in:REMBES,PELAYARAN,JASA_PPJK,TRUCKING',
            'items.*.cost_item_id' => 'nullable|uuid|exists:cost_items,id',
            'items.*.qty' => 'nullable|numeric|min:0.01',
            'items.*.unit' => 'nullable|string|max:30',
            'items.*.unit_price_idr' => 'required_with:items|numeric|min:0',
            'items.*.hpp_idr' => 'nullable|numeric|min:0',
        ]);

        $invoiceType = $validated['invoice_type'] ?? ClientInvoice::TYPE_JASA;
        $linkedShipment = null;
        if (!empty($validated['shipment_id'])) {
            $linkedShipment = Shipment::find($validated['shipment_id']);
            $existingPrimary = ClientInvoice::findActivePrimaryForShipment((string) $validated['shipment_id'], $editingInvoice?->id);
            if ($existingPrimary) {
                $projLabel = $linkedShipment?->project_no ?? (string) $validated['shipment_id'];
                $msg = "Proyek {$projLabel} sudah memiliki nomor invoice aktif {$existingPrimary->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Invoice Jasa & Debit Note Rembes). Silakan edit atau tambah item pada invoice {$existingPrimary->invoice_no}.";
                return $request->expectsJson()
                    ? response()->json(['message' => $msg], 422)
                    : back()->withInput()->with('error', $msg);
            }
            if ($enforceDocBlocking && $linkedShipment && $linkedShipment->requiresDocReviewApprovalBlocking()) {
                $msg = 'Penerbitan Invoice diblokir: Draft PIB/PEB untuk proyek ' . $linkedShipment->project_no . ' wajib disetujui (Approve) oleh Customer atau SPV/Manager terlebih dahulu.';
                return $request->expectsJson()
                    ? response()->json(['message' => $msg], 422)
                    : back()->withInput()->with('error', $msg);
            }
        }

        $resolvedClientId = $validated['client_id'] ?? $linkedShipment?->client_id;
        if (empty($resolvedClientId)) {
            return $request->expectsJson()
                ? response()->json(['message' => 'Klien / Importir wajib dipilih atau terhubung ke Project.'], 422)
                : back()->withInput()->with('error', 'Klien / Importir wajib dipilih atau terhubung ke Project yang memiliki Klien.');
        }
        $validated['client_id'] = $resolvedClientId;

        $invDate = $validated['tanggal'] ?? now()->toDateString();
        if ($enforceDocBlocking && AccountingPeriod::isDateLocked($invDate)) {
            $msg = "Penerbitan Invoice ditolak: Tanggal [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->withInput()->with('error', $msg);
        }

        $ppnRatePct = \App\Models\TaxRule::activeRate('PPN_JASA', $invDate, (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
        $pphType = $validated['pph_type'] ?? 'NONE';
        $pphRatePct = match ($pphType) {
            'PPH_23' => \App\Models\TaxRule::activeRate('PPH_23', $invDate, (float) \App\Models\SystemSetting::get('finance_pph23_rate_pct', 2.0)),
            'PPH_FINAL' => \App\Models\TaxRule::activeRate('PPH_FINAL', $invDate, (float) \App\Models\SystemSetting::get('finance_pph_final_rate_pct', 0.5)),
            default => 0.0,
        };

        $rawItems = $validated['items'] ?? [];
        if (!empty($rawItems)) {
            $talangan = 0.0;
            $jasaPpjk = 0.0;
            $pelayaran = 0.0;
            $trucking = 0.0;
            $hppTotal = (float) ($validated['hpp_idr'] ?? 0);

            foreach ($rawItems as $it) {
                $qty = (float) ($it['qty'] ?? 1);
                $lineTotal = round($qty * (float) $it['unit_price_idr'], 2);
                $kind = $invoiceType === ClientInvoice::TYPE_REMBES ? 'REMBES' : ($it['line_kind'] ?? 'JASA');
                if ($kind === 'REMBES') {
                    $talangan += $lineTotal;
                } else {
                    $bucket = $it['cost_bucket'] ?? $this->inferNonRembesBucket((string) $it['description']);
                    if ($bucket === 'PELAYARAN') {
                        $pelayaran += $lineTotal;
                    } elseif ($bucket === 'TRUCKING') {
                        $trucking += $lineTotal;
                    } else {
                        $jasaPpjk += $lineTotal;
                    }
                }
                $hppTotal += (float) ($it['hpp_idr'] ?? 0);
            }
        } else {
            $talangan = (float) ($validated['talangan_pabean_idr'] ?? 0);
            $pelayaran = (float) ($validated['biaya_pelayaran_idr'] ?? 0);
            $jasaPpjk = (float) ($validated['jasa_ppjk_idr'] ?? 0);
            $trucking = (float) ($validated['biaya_trucking_idr'] ?? 0);
            $hppTotal = (float) ($validated['hpp_idr'] ?? 0);

            if ($invoiceType === ClientInvoice::TYPE_REMBES && ($pelayaran + $jasaPpjk + $trucking) > 0 && $talangan <= 0) {
                $talangan = $pelayaran + $jasaPpjk + $trucking;
                $pelayaran = $jasaPpjk = $trucking = 0.0;
            }
        }

        if (!empty($rawItems) && $invoiceType !== ClientInvoice::TYPE_REMBES) {
            if ($talangan > 0 && ($pelayaran + $jasaPpjk + $trucking) > 0) {
                $invoiceType = ClientInvoice::TYPE_GABUNGAN;
            }
        }

        $subtotal = $talangan + $pelayaran + $jasaPpjk + $trucking;
        $dppJasa = $invoiceType === ClientInvoice::TYPE_REMBES ? 0.0 : ($pelayaran + $jasaPpjk + $trucking);
        $ppnJasa = $invoiceType === ClientInvoice::TYPE_REMBES
            ? 0.0
            : round($dppJasa * ($ppnRatePct / 100), 2);
        $pphAmount = $dppJasa > 0 && $pphRatePct > 0 ? round($dppJasa * ($pphRatePct / 100), 2) : 0.0;
        $totalTagihan = $subtotal + $ppnJasa;

        return compact(
            'validated',
            'invoiceType',
            'talangan',
            'pelayaran',
            'jasaPpjk',
            'trucking',
            'subtotal',
            'hppTotal',
            'ppnRatePct',
            'ppnJasa',
            'pphType',
            'pphRatePct',
            'pphAmount',
            'totalTagihan',
            'rawItems'
        );
    }

    protected function syncInvoiceLines(
        ClientInvoice $invoice,
        string $invoiceType,
        array $rawItems,
        float $talangan,
        float $pelayaran,
        float $jasaPpjk,
        float $trucking,
        float $hppTotal
    ): void {
        ClientInvoiceLine::where('invoice_id', $invoice->id)->delete();

        if (!empty($rawItems)) {
            foreach ($rawItems as $it) {
                $qty = (float) ($it['qty'] ?? 1);
                $unit = (float) $it['unit_price_idr'];
                ClientInvoiceLine::create([
                    'invoice_id' => $invoice->id,
                    'description' => $it['description'],
                    'line_kind' => $invoiceType === ClientInvoice::TYPE_REMBES ? 'REMBES' : ($it['line_kind'] ?? 'JASA'),
                    'qty' => $qty,
                    'unit' => trim((string) ($it['unit'] ?? '')) ?: null,
                    'unit_price_idr' => $unit,
                    'hpp_idr' => (float) ($it['hpp_idr'] ?? 0),
                    'amount' => round($qty * $unit, 2),
                    'cost_item_id' => $it['cost_item_id'] ?? null,
                ]);
            }
            return;
        }

        $components = [
            ['label' => 'Talangan / Rembes Biaya Operasional & Pabean (Cost-to-Cost)', 'kind' => 'REMBES', 'amount' => $talangan],
            ['label' => 'Biaya Pelayaran, DO & Terminal Pelabuhan', 'kind' => 'JASA', 'amount' => $pelayaran],
            ['label' => 'Jasa Pengurusan Kepabeanan (PPJK)', 'kind' => 'JASA', 'amount' => $jasaPpjk],
            ['label' => 'Biaya Trucking & Pengiriman Inland', 'kind' => 'JASA', 'amount' => $trucking],
        ];

        foreach ($components as $comp) {
            if ($comp['amount'] > 0) {
                ClientInvoiceLine::create([
                    'invoice_id' => $invoice->id,
                    'description' => $comp['label'],
                    'line_kind' => $comp['kind'],
                    'qty' => 1,
                    'unit' => null,
                    'unit_price_idr' => $comp['amount'],
                    'hpp_idr' => $comp['kind'] === 'JASA' && $hppTotal > 0 ? $hppTotal : 0,
                    'amount' => $comp['amount'],
                ]);
                if ($comp['kind'] === 'JASA') {
                    $hppTotal = 0;
                }
            }
        }
    }

    protected function dispatchInvoiceIssuedEffects(ClientInvoice $invoice, bool $postJournal = true): void
    {
        if ($postJournal && !$invoice->isDraft() && (float) $invoice->total_tagihan_idr > 0) {
            app(AccountingService::class)->recordClientInvoiceIssued($invoice, auth()->id());
        }

        try {
            $invoice->loadMissing('client');
            app(\App\Services\Email\EmailAutomationService::class)->trigger('finance.invoice_issued', [
                'recipient_email' => $invoice->client?->email,
                'client_name' => $invoice->client?->name ?? 'Klien',
                'invoice_no' => $invoice->invoice_no,
                'transaction_number' => $invoice->invoice_no,
                'payment_amount' => 'Rp ' . number_format((float) $invoice->total_tagihan_idr, 0, ',', '.'),
                'due_date' => $invoice->jatuh_tempo ? $invoice->jatuh_tempo->format('d/m/Y') : '-',
                'linkable_type' => ClientInvoice::class,
            ], (string) $invoice->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Email automation trigger (finance.invoice_issued) dilewati: " . $e->getMessage());
        }
    }

    /**
     * Halaman Pembuatan Invoice Penagihan Klien (AR) Terpisah
     * Hak Akses: finance.invoice / finance.manage (ClientInvoicePolicy::create)
     */
    public function create(Request $request)
    {
        Gate::authorize('create', ClientInvoice::class);

        $formData = $this->loadInvoiceFormData();

        $preselectedProjectId = $request->query('create_from_project') ?? $request->query('shipment_id');
        $preselectedProjectData = null;
        if ($preselectedProjectId) {
            $preShipment = Shipment::where('id', $preselectedProjectId)
                ->orWhere('project_no', $preselectedProjectId)
                ->first();
            if ($preShipment) {
                $existingPrimary = ClientInvoice::findActivePrimaryForShipment($preShipment->id);
                if ($existingPrimary) {
                    $canEdit = $existingPrimary->isEditableBeforePayment() && auth()->user()?->can('update', $existingPrimary);
                    $targetRoute = $canEdit ? 'finance.invoices.edit' : 'finance.invoices.show';
                    return redirect()->route($targetRoute, $existingPrimary->id)
                        ->with('info', "Proyek {$preShipment->project_no} sudah memiliki Invoice {$existingPrimary->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Jasa & Debit Note Rembes). Anda diarahkan ke invoice tersebut.");
                }
                $preselectedProjectId = $preShipment->id;
                $preselectedProjectData = app(ProjectExpenseCollectorService::class)->collectForShipment($preShipment);
            } else {
                $preselectedProjectId = null;
            }
        }

        return view('finance.invoices_create', array_merge($formData, [
            'preselectedProjectId' => $preselectedProjectId,
            'preselectedProjectData' => $preselectedProjectData,
            'editingInvoice' => null,
        ]));
    }

    /**
     * Edit Invoice (Draft maupun Invoice terbit sebelum ada pembayaran/deposit).
     * Hak Akses: finance.invoice / finance.manage (ClientInvoicePolicy::update)
     */
    public function edit(string $id)
    {
        $invoice = ClientInvoice::with(['client', 'lines.costItem', 'shipment'])->findOrFail($id);
        Gate::authorize('update', $invoice);

        if (!$invoice->isEditableBeforePayment()) {
            return redirect()->route('finance.invoices.show', $invoice->id)
                ->with('error', "Invoice {$invoice->invoice_no} sudah memiliki pembayaran/deposit atau berstatus {$invoice->status} sehingga tidak dapat diedit langsung.");
        }

        $invDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (!$invoice->isDraft() && AccountingPeriod::isDateLocked($invDate)) {
            return redirect()->route('finance.invoices.show', $invoice->id)
                ->with('error', "Perubahan invoice ditolak: Tanggal invoice [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.");
        }

        $formData = $this->loadInvoiceFormData($invoice);
        $preselectedProjectId = $invoice->shipment_id;
        $preselectedProjectData = $invoice->shipment
            ? app(ProjectExpenseCollectorService::class)->collectForShipment($invoice->shipment)
            : null;

        return view('finance.invoices_create', array_merge($formData, [
            'preselectedProjectId' => $preselectedProjectId,
            'preselectedProjectData' => $preselectedProjectData,
            'editingInvoice' => $invoice,
        ]));
    }

    /**
     * Endpoint JSON untuk memuat rincian pengeluaran dari sebuah Project/Shipment
     * agar user dapat memilih item pengeluaran saat membuat atau melengkapi Invoice.
     */
    public function projectExpenses(string $shipmentId)
    {
        Gate::authorize('viewAny', ClientInvoice::class);

        $shipment = Shipment::where('id', $shipmentId)
            ->orWhere('project_no', $shipmentId)
            ->firstOrFail();

        return response()->json([
            'success' => true,
            ...app(ProjectExpenseCollectorService::class)->collectForShipment($shipment),
        ]);
    }

    /**
     * Simpan Draft Invoice atau Terbitkan Invoice Penagihan Klien (AR) Baru.
     * Hak Akses: finance.invoice / finance.manage (ClientInvoicePolicy::create)
     */
    public function store(Request $request)
    {
        Gate::authorize('create', ClientInvoice::class);

        $saveMode = strtolower((string) $request->input('save_mode', 'issue'));
        $isDraft = $saveMode === 'draft';

        $prepared = $this->prepareInvoiceSubmission($request, !$isDraft);
        if (!is_array($prepared)) {
            return $prepared;
        }

        $proofPath = null;
        if ($request->hasFile('proof_file')) {
            $proofPath = $request->file('proof_file')->store('invoices/proofs', 'private');
        }

        try {
            $invoice = DB::transaction(function () use ($prepared, $proofPath, $isDraft) {
                $v = $prepared['validated'];
                if (!empty($v['shipment_id'])) {
                    $existingPrimary = ClientInvoice::findActivePrimaryForShipment((string) $v['shipment_id'], null, true);
                    if ($existingPrimary) {
                        throw new \DomainException("Proyek ini sudah memiliki nomor invoice aktif {$existingPrimary->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Invoice Jasa & Debit Note Rembes). Silakan edit invoice tersebut.");
                    }
                }
                $invoice = ClientInvoice::create([
                    'invoice_no' => ClientInvoice::generateInvoiceNo(),
                    'invoice_type' => $prepared['invoiceType'],
                    'shipment_id' => $v['shipment_id'] ?? null,
                    'client_id' => $v['client_id'],
                    'tanggal' => $v['tanggal'],
                    'jatuh_tempo' => $v['jatuh_tempo'],
                    'talangan_pabean_idr' => $prepared['talangan'],
                    'biaya_pelayaran_idr' => $prepared['pelayaran'],
                    'jasa_ppjk_idr' => $prepared['jasaPpjk'],
                    'biaya_trucking_idr' => $prepared['trucking'],
                    'subtotal_idr' => $prepared['subtotal'],
                    'hpp_idr' => $prepared['hppTotal'],
                    'ppn_jasa_idr' => $prepared['ppnJasa'],
                    'ppn_rate_pct' => $prepared['invoiceType'] === ClientInvoice::TYPE_REMBES ? 0 : $prepared['ppnRatePct'],
                    'pph_type' => $prepared['pphType'] !== 'NONE' ? $prepared['pphType'] : null,
                    'pph_rate_pct' => $prepared['pphRatePct'],
                    'pph_amount_idr' => $prepared['pphAmount'],
                    'total_tagihan_idr' => $prepared['totalTagihan'],
                    'deposit_deducted_idr' => 0,
                    'sisa_tagihan_idr' => $prepared['totalTagihan'],
                    'paid_amount_idr' => 0,
                    'status' => $isDraft ? ClientInvoice::STATUS_DRAFT : ClientInvoice::STATUS_UNPAID,
                    'catatan_pembayaran' => $v['catatan'] ?? null,
                    'proof_file_path' => $proofPath,
                    'created_by_user_id' => auth()->id(),
                ]);

                $this->syncInvoiceLines(
                    $invoice,
                    $prepared['invoiceType'],
                    $prepared['rawItems'],
                    $prepared['talangan'],
                    $prepared['pelayaran'],
                    $prepared['jasaPpjk'],
                    $prepared['trucking'],
                    $prepared['hppTotal']
                );

                if (!$isDraft && (float) $invoice->total_tagihan_idr > 0) {
                    app(AccountingService::class)->recordClientInvoiceIssued($invoice, auth()->id());
                }

                return $invoice;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        if ($isDraft) {
            return redirect()->route('finance.invoices.edit', $invoice->id)
                ->with('success', "Draft Invoice {$invoice->invoice_no} berhasil disimpan. Anda dapat melanjutkan edit atau menerbitkan invoice kapan saja.");
        }

        $this->dispatchInvoiceIssuedEffects($invoice, false);

        return redirect()->route('finance.invoices.show', $invoice->id)
            ->with('success', "Invoice Penagihan Klien {$invoice->invoice_no} berhasil diterbitkan.");
    }

    /**
     * Perbarui Invoice (Draft maupun Invoice terbit sebelum ada pembayaran/deposit).
     */
    public function update(Request $request, string $id)
    {
        $invoice = ClientInvoice::with('lines')->findOrFail($id);
        Gate::authorize('update', $invoice);

        if (!$invoice->isEditableBeforePayment()) {
            $msg = "Invoice {$invoice->invoice_no} sudah memiliki pembayaran/deposit atau berstatus {$invoice->status} sehingga tidak dapat diedit.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('finance.invoices.show', $invoice->id)->with('error', $msg);
        }

        $wasDraft = $invoice->isDraft();
        $origDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (!$wasDraft && AccountingPeriod::isDateLocked($origDate)) {
            $msg = "Perubahan invoice ditolak: Tanggal invoice [{$origDate}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : redirect()->route('finance.invoices.show', $invoice->id)->with('error', $msg);
        }

        $saveMode = strtolower((string) $request->input('save_mode', $wasDraft ? 'draft' : 'issue'));
        $isIssuing = !$wasDraft || $saveMode === 'issue';

        $prepared = $this->prepareInvoiceSubmission($request, $isIssuing, $invoice);
        if (!is_array($prepared)) {
            return $prepared;
        }

        $proofPath = $invoice->proof_file_path;
        if ($request->hasFile('proof_file')) {
            $proofPath = $request->file('proof_file')->store('invoices/proofs', 'private');
        }

        try {
            DB::transaction(function () use ($invoice, $prepared, $proofPath, $isIssuing, $wasDraft) {
                $locked = ClientInvoice::lockForUpdate()->findOrFail($invoice->id);
                if (!$locked->isEditableBeforePayment()) {
                    throw new \DomainException("Invoice {$locked->invoice_no} sudah memiliki pembayaran/deposit atau berstatus {$locked->status} sehingga tidak dapat diedit.");
                }

                $v = $prepared['validated'];
                if (!empty($v['shipment_id'])) {
                    $existingPrimary = ClientInvoice::findActivePrimaryForShipment((string) $v['shipment_id'], $locked->id, true);
                    if ($existingPrimary) {
                        throw new \DomainException("Proyek ini sudah memiliki nomor invoice aktif {$existingPrimary->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Invoice Jasa & Debit Note Rembes). Silakan edit invoice tersebut.");
                    }
                }
                $settledAmount = round((float) ($locked->deposit_deducted_idr ?? 0) + (float) ($locked->paid_amount_idr ?? 0), 2);
                $newSisa = max(0, round((float) $prepared['totalTagihan'] - $settledAmount, 2));
                if ($wasDraft) {
                    $targetStatus = $isIssuing
                        ? ($settledAmount > 0
                            ? ($newSisa <= 0 ? ClientInvoice::STATUS_PAID : 'PARTIALLY_PAID')
                            : ClientInvoice::STATUS_UNPAID)
                        : ClientInvoice::STATUS_DRAFT;
                } else {
                    $targetStatus = $settledAmount > 0
                        ? ($newSisa <= 0 ? ClientInvoice::STATUS_PAID : 'PARTIALLY_PAID')
                        : ClientInvoice::STATUS_UNPAID;
                }

                $locked->update([
                    'invoice_type' => $prepared['invoiceType'],
                    'shipment_id' => $v['shipment_id'] ?? null,
                    'client_id' => $v['client_id'],
                    'tanggal' => $v['tanggal'],
                    'jatuh_tempo' => $v['jatuh_tempo'],
                    'talangan_pabean_idr' => $prepared['talangan'],
                    'biaya_pelayaran_idr' => $prepared['pelayaran'],
                    'jasa_ppjk_idr' => $prepared['jasaPpjk'],
                    'biaya_trucking_idr' => $prepared['trucking'],
                    'subtotal_idr' => $prepared['subtotal'],
                    'hpp_idr' => $prepared['hppTotal'],
                    'ppn_jasa_idr' => $prepared['ppnJasa'],
                    'ppn_rate_pct' => $prepared['invoiceType'] === ClientInvoice::TYPE_REMBES ? 0 : $prepared['ppnRatePct'],
                    'pph_type' => $prepared['pphType'] !== 'NONE' ? $prepared['pphType'] : null,
                    'pph_rate_pct' => $prepared['pphRatePct'],
                    'pph_amount_idr' => $prepared['pphAmount'],
                    'total_tagihan_idr' => $prepared['totalTagihan'],
                    'sisa_tagihan_idr' => $newSisa,
                    'status' => $targetStatus,
                    'catatan_pembayaran' => $v['catatan'] ?? null,
                    'proof_file_path' => $proofPath,
                ]);

                $this->syncInvoiceLines(
                    $locked,
                    $prepared['invoiceType'],
                    $prepared['rawItems'],
                    $prepared['talangan'],
                    $prepared['pelayaran'],
                    $prepared['jasaPpjk'],
                    $prepared['trucking'],
                    $prepared['hppTotal']
                );

                if ($isIssuing) {
                    $existingGl = \App\Models\JournalEntry::with('lines')
                        ->where('source_type', 'INVOICE')
                        ->where('source_id', $locked->id)
                        ->first();
                    if ($existingGl) {
                        foreach ($existingGl->lines as $glLine) {
                            $glLine->delete();
                        }
                        $existingGl->delete();
                    }
                    if ((float) $locked->total_tagihan_idr > 0) {
                        app(AccountingService::class)->recordClientInvoiceIssued($locked->fresh(), auth()->id());
                    }
                }
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->withInput()->with('error', $e->getMessage());
        }

        $invoice->refresh();

        if ($isIssuing) {
            if ($wasDraft) {
                $this->dispatchInvoiceIssuedEffects($invoice, false);
            }
            $msg = $wasDraft
                ? "Invoice {$invoice->invoice_no} berhasil diterbitkan dari Draft."
                : "Perubahan invoice {$invoice->invoice_no} berhasil disimpan.";
            return redirect()->route('finance.invoices.show', $invoice->id)
                ->with('success', $msg);
        }

        return redirect()->route('finance.invoices.edit', $invoice->id)
            ->with('success', "Perubahan draft invoice {$invoice->invoice_no} berhasil disimpan.");
    }

    /**
     * Terbitkan Draft Invoice menjadi resmi (UNPAID) langsung dari Index / Show.
     */
    public function publish(Request $request, string $id)
    {
        $invoice = ClientInvoice::with(['client', 'lines', 'shipment'])->findOrFail($id);
        Gate::authorize('update', $invoice);

        if (!$invoice->isDraft()) {
            return back()->with('info', "Invoice {$invoice->invoice_no} sudah berstatus {$invoice->status}.");
        }

        if ($invoice->shipment && $invoice->shipment->requiresDocReviewApprovalBlocking()) {
            return back()->with('error', 'Penerbitan Invoice diblokir: Draft PIB/PEB untuk proyek ' . $invoice->shipment->project_no . ' wajib disetujui terlebih dahulu.');
        }

        if ($invoice->lines->isEmpty() && (float) $invoice->subtotal_idr <= 0) {
            return redirect()->route('finance.invoices.edit', $invoice->id)
                ->with('error', 'Tambahkan minimal satu item tagihan sebelum menerbitkan invoice.');
        }

        $invDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (AccountingPeriod::isDateLocked($invDate)) {
            return back()->with('error', "Penerbitan invoice ditolak: Tanggal [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.");
        }

        try {
            $published = DB::transaction(function () use ($invoice) {
                $locked = ClientInvoice::with('lines')->lockForUpdate()->findOrFail($invoice->id);
                if (!$locked->isDraft()) {
                    throw new \DomainException("Invoice {$locked->invoice_no} sudah berstatus {$locked->status}.");
                }
                $locked->update([
                    'status' => ClientInvoice::STATUS_UNPAID,
                    'sisa_tagihan_idr' => (float) $locked->total_tagihan_idr,
                ]);
                if ((float) $locked->total_tagihan_idr > 0) {
                    app(AccountingService::class)->recordClientInvoiceIssued($locked, auth()->id());
                }

                return $locked;
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        $this->dispatchInvoiceIssuedEffects($published->fresh(), false);

        return redirect()->route('finance.invoices.show', $invoice->id)
            ->with('success', "Invoice {$invoice->invoice_no} berhasil diterbitkan.");
    }

    /**
     * Detail Invoice Klien P19
     * Hak Akses: finance.view
     */
    public function show(string $id)
    {
        Gate::authorize('viewAny', ClientInvoice::class);

        $invoice = ClientInvoice::with(['client', 'lines.costItem', 'shipment.ceisaDocument', 'shipment.items', 'taxInvoices'])->findOrFail($id);
        $bankAccounts = CashBankAccount::all();
        $masterCostItems = MasterCostItem::where('is_active', true)->orderBy('category')->orderBy('name')->get();
        $projectExpensesData = $invoice->shipment
            ? app(ProjectExpenseCollectorService::class)->collectForShipment($invoice->shipment)
            : null;
        $bundleAttachmentGroups = app(\App\Services\Finance\InvoicePdfBundleService::class)->collectAvailableAttachments($invoice);

        return view('finance.invoices_show', compact('invoice', 'bankAccounts', 'masterCostItems', 'projectExpensesData', 'bundleAttachmentGroups'));
    }

    /**
     * Pelunasan / Pencatatan Pembayaran Invoice Klien & Posting Jurnal Otomatis
     * Hak Akses: finance.pay
     */
    public function markAsPaid(string $id, Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['finance.pay', 'finance.manage'])),
            403
        );

        $request->validate([
            'payment_date' => 'required|date',
            'payment_method' => 'nullable|string',
            'account_id' => 'nullable|exists:cash_bank_accounts,id',
            'notes' => 'nullable|string',
        ]);

        $invoice = ClientInvoice::with(['client', 'shipment'])->findOrFail($id);

        if (in_array($invoice->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
            $msg = $invoice->isDraft()
                ? "Invoice {$invoice->invoice_no} masih berstatus DRAFT. Terbitkan invoice terlebih dahulu sebelum mencatat pelunasan."
                : "Invoice {$invoice->invoice_no} berstatus {$invoice->status} dan tidak dapat dibayar.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        if ($invoice->status === 'PAID') {
            $msg = "Invoice {$invoice->invoice_no} sudah berstatus LUNAS sebelumnya.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg, 'status' => 'PAID'], 200)
                : back()->with('info', $msg);
        }

        if (AccountingPeriod::isDateLocked($request->payment_date)) {
            $msg = "Pelunasan ditolak: Tanggal [{$request->payment_date}] berada pada periode buku akuntansi yang telah DIKUNCI.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        // 1. Tentukan Rekening Penerimaan Kas/Bank
        $account = null;
        if ($request->filled('account_id')) {
            $account = CashBankAccount::find($request->account_id);
        }

        if (!$account && $request->filled('payment_method')) {
            $methodLower = strtolower($request->payment_method);
            if (str_contains($methodLower, 'mandiri')) {
                $account = CashBankAccount::where('bank', 'like', '%Mandiri%')->first();
            } elseif (str_contains($methodLower, 'kas') || str_contains($methodLower, 'tunai')) {
                $account = CashBankAccount::where('name', 'like', '%Kas%')->first();
            } else {
                $account = CashBankAccount::where('bank', 'like', '%BCA%')->first();
            }
        }

        if (!$account) {
            $account = CashBankAccount::first();
        }

        $methodName = $account ? "{$account->name} ({$account->bank})" : ($request->payment_method ?? 'Bank Transfer');
        $keterangan = "Lunas via {$methodName}" . ($request->notes ? " (Ref: {$request->notes})" : "");

        $amount = max(0.0, (float) ($invoice->sisa_tagihan_idr > 0
            ? $invoice->sisa_tagihan_idr
            : ((float) $invoice->total_tagihan_idr - (float) $invoice->deposit_deducted_idr)));

        try {
            $alreadyPaid = false;
            DB::transaction(function () use ($id, $account, $request, $keterangan, &$alreadyPaid) {
                $invoice = ClientInvoice::with(['client', 'shipment'])->lockForUpdate()->findOrFail($id);
                if (in_array($invoice->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
                    throw new \DomainException("Invoice {$invoice->invoice_no} berstatus {$invoice->status} dan tidak dapat dibayar.");
                }
                if ($invoice->status === 'PAID') {
                    $alreadyPaid = true;
                    return;
                }

                $amount = max(0.0, (float) ($invoice->sisa_tagihan_idr > 0
                    ? $invoice->sisa_tagihan_idr
                    : ((float) $invoice->total_tagihan_idr - (float) $invoice->deposit_deducted_idr - (float) ($invoice->paid_amount_idr ?? 0))));

                $invoice->update([
                    'status' => 'PAID',
                    'paid_amount_idr' => (float) ($invoice->paid_amount_idr ?? 0) + $amount,
                    'sisa_tagihan_idr' => 0,
                    'paid_at' => $request->payment_date,
                    'catatan_pembayaran' => $invoice->catatan_pembayaran ? ($invoice->catatan_pembayaran . ' | ' . $keterangan) : $keterangan,
                ]);

                if ($invoice->shipment) {
                    $invoice->shipment->update(['closed_at' => now()]);
                }

                // 2. Catat Mutasi Kas Masuk ke Buku Bank (Cash Flow In) secara idempoten
                if ($account && $amount > 0) {
                    $trxExists = CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')
                        ->where('ref_id', $invoice->id)
                        ->exists();

                    if (!$trxExists) {
                        CashBankTransaction::create([
                            'account_id' => $account->id,
                            'trx_date' => $request->payment_date,
                            'amount' => abs($amount),
                            'description' => "Penerimaan Pelunasan Invoice {$invoice->invoice_no} a/n " . ($invoice->client?->name ?? 'Klien'),
                            'reconciled' => true,
                            'ref_type' => 'CLIENT_INVOICE',
                            'ref_id' => $invoice->id,
                        ]);
                    }
                }

                // 3. Engine Auto-Jurnal: Posting Double-Entry (DR Bank, CR Piutang Usaha)
                $accountingService = app(AccountingService::class);
                if ((float) $invoice->total_tagihan_idr > 0) {
                    $accountingService->recordClientInvoiceIssued($invoice, auth()->id());
                }
                if ($amount > 0) {
                    $accountingService->recordClientInvoicePayment($invoice, $amount, $account, $request->payment_date, auth()->id());
                }
            });
            if ($alreadyPaid) {
                $msg = "Invoice {$invoice->invoice_no} sudah berstatus LUNAS sebelumnya.";
                return $request->expectsJson()
                    ? response()->json(['message' => $msg, 'status' => 'PAID'], 200)
                    : back()->with('info', $msg);
            }
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        // Email Automation Hook (Konfirmasi Pelunasan Invoice)
        try {
            app(\App\Services\Email\EmailAutomationService::class)->trigger('finance.payment_received', [
                'recipient_email' => $invoice->client?->email,
                'client_name' => $invoice->client?->name ?? 'Klien',
                'invoice_no' => $invoice->invoice_no,
                'transaction_number' => $invoice->invoice_no,
                'payment_amount' => 'Rp ' . number_format($amount, 0, ',', '.'),
                'status' => 'PAID',
                'linkable_type' => ClientInvoice::class,
            ], (string) $invoice->id);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning("Email automation trigger (finance.payment_received) dilewati: " . $e->getMessage());
        }

        return back()->with('success', "Invoice {$invoice->invoice_no} berhasil ditandai LUNAS. Saldo rekening kas/bank dan buku jurnal umum telah diperbarui otomatis.");
    }

    /**
     * Tambah item baru pada invoice (hanya boleh sebelum ada pembayaran).
     */
    public function addItem(Request $request, string $id)
    {
        $invoice = ClientInvoice::with('lines')->findOrFail($id);
        Gate::authorize('update', $invoice);
        if (!$invoice->isEditableBeforePayment()) {
            $msg = 'Invoice ini sudah memiliki pembayaran/potongan deposit sehingga item tidak dapat diubah langsung. Gunakan mekanisme Revisi Invoice.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }
        $invDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (!$invoice->isDraft() && AccountingPeriod::isDateLocked($invDate)) {
            $msg = "Perubahan item ditolak: Tanggal invoice [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        // Dukung tambah banyak item sekaligus (mis. dari pilihan Pengeluaran Project) maupun 1 item tunggal
        if (is_array($request->input('items')) && !empty($request->input('items'))) {
            $validatedBulk = $request->validate([
                'items' => 'required|array|min:1',
                'items.*.description' => 'required|string|max:255',
                'items.*.line_kind' => 'nullable|in:JASA,REMBES',
                'items.*.qty' => 'nullable|numeric|min:0.01',
                'items.*.unit' => 'nullable|string|max:30',
                'items.*.unit_price_idr' => 'required|numeric|min:0',
                'items.*.hpp_idr' => 'nullable|numeric|min:0',
                'items.*.cost_item_id' => 'nullable|uuid|exists:cost_items,id',
            ]);

            try {
                DB::transaction(function () use ($id, $validatedBulk) {
                    $locked = ClientInvoice::lockForUpdate()->findOrFail($id);
                    if (!$locked->isEditableBeforePayment()) {
                        throw new \DomainException('Invoice sudah memiliki pembayaran sehingga item tidak dapat diubah.');
                    }
                    foreach ($validatedBulk['items'] as $row) {
                        $qty = (float) ($row['qty'] ?? 1);
                        $unit = (float) $row['unit_price_idr'];
                        $kind = $locked->isRembes() ? 'REMBES' : ($row['line_kind'] ?? 'JASA');

                        ClientInvoiceLine::create([
                            'invoice_id' => $locked->id,
                            'description' => $row['description'],
                            'line_kind' => $kind,
                            'qty' => $qty,
                            'unit' => trim((string) ($row['unit'] ?? '')) ?: null,
                            'unit_price_idr' => $unit,
                            'hpp_idr' => (float) ($row['hpp_idr'] ?? 0),
                            'amount' => round($qty * $unit, 2),
                            'cost_item_id' => $row['cost_item_id'] ?? null,
                        ]);
                    }
                    $this->recalculateInvoiceTotals($locked->fresh('lines.costItem'));
                });
            } catch (\DomainException $e) {
                return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
            }

            $addedCount = count($validatedBulk['items']);

            return back()->with('success', "{$addedCount} item tagihan berhasil ditambahkan ke invoice dan total dikalkulasi ulang.");
        }

        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'line_kind' => 'nullable|in:JASA,REMBES',
            'qty' => 'nullable|numeric|min:0.01',
            'unit' => 'nullable|string|max:30',
            'unit_price_idr' => 'required|numeric|min:0',
            'hpp_idr' => 'nullable|numeric|min:0',
            'cost_item_id' => 'nullable|uuid|exists:cost_items,id',
        ]);

        try {
            DB::transaction(function () use ($id, $validated) {
                $locked = ClientInvoice::lockForUpdate()->findOrFail($id);
                if (!$locked->isEditableBeforePayment()) {
                    throw new \DomainException('Invoice sudah memiliki pembayaran sehingga item tidak dapat diubah.');
                }
                $qty = (float) ($validated['qty'] ?? 1);
                $unit = (float) $validated['unit_price_idr'];
                $kind = $locked->isRembes() ? 'REMBES' : ($validated['line_kind'] ?? 'JASA');

                ClientInvoiceLine::create([
                    'invoice_id' => $locked->id,
                    'description' => $validated['description'],
                    'line_kind' => $kind,
                    'qty' => $qty,
                    'unit' => trim((string) ($validated['unit'] ?? '')) ?: null,
                    'unit_price_idr' => $unit,
                    'hpp_idr' => (float) ($validated['hpp_idr'] ?? 0),
                    'amount' => round($qty * $unit, 2),
                    'cost_item_id' => $validated['cost_item_id'] ?? null,
                ]);

                $this->recalculateInvoiceTotals($locked->fresh('lines.costItem'));
            });
        } catch (\DomainException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item invoice berhasil ditambahkan dan total telah dikalkulasi ulang.');
    }

    /**
     * Ubah item pada invoice sebelum ada pembayaran.
     */
    public function updateItem(Request $request, string $id, string $lineId)
    {
        $invoice = ClientInvoice::findOrFail($id);
        Gate::authorize('update', $invoice);
        if (!$invoice->isEditableBeforePayment()) {
            $msg = 'Invoice sudah memiliki pembayaran sehingga item tidak boleh diubah langsung. Gunakan Revisi Invoice.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }
        $invDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (!$invoice->isDraft() && AccountingPeriod::isDateLocked($invDate)) {
            $msg = "Perubahan item ditolak: Tanggal invoice [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        $line = ClientInvoiceLine::where('invoice_id', $invoice->id)->findOrFail($lineId);
        $validated = $request->validate([
            'description' => 'required|string|max:255',
            'line_kind' => 'nullable|in:JASA,REMBES',
            'qty' => 'nullable|numeric|min:0.01',
            'unit' => 'nullable|string|max:30',
            'unit_price_idr' => 'required|numeric|min:0',
            'hpp_idr' => 'nullable|numeric|min:0',
        ]);

        try {
            DB::transaction(function () use ($id, $lineId, $validated) {
                $locked = ClientInvoice::lockForUpdate()->findOrFail($id);
                if (!$locked->isEditableBeforePayment()) {
                    throw new \DomainException('Invoice sudah memiliki pembayaran sehingga item tidak boleh diubah.');
                }
                $line = ClientInvoiceLine::where('invoice_id', $locked->id)->findOrFail($lineId);
                $qty = (float) ($validated['qty'] ?? 1);
                $unit = (float) $validated['unit_price_idr'];
                $kind = $locked->isRembes() ? 'REMBES' : ($validated['line_kind'] ?? $line->line_kind ?? 'JASA');

                $line->update([
                    'description' => $validated['description'],
                    'line_kind' => $kind,
                    'qty' => $qty,
                    'unit' => array_key_exists('unit', $validated) ? (trim((string) $validated['unit']) ?: null) : $line->unit,
                    'unit_price_idr' => $unit,
                    'hpp_idr' => (float) ($validated['hpp_idr'] ?? $line->hpp_idr ?? 0),
                    'amount' => round($qty * $unit, 2),
                ]);

                $this->recalculateInvoiceTotals($locked->fresh('lines.costItem'));
            });
        } catch (\DomainException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item invoice berhasil diperbarui.');
    }

    /**
     * Hapus item invoice sebelum ada pembayaran.
     */
    public function deleteItem(Request $request, string $id, string $lineId)
    {
        $invoice = ClientInvoice::findOrFail($id);
        Gate::authorize('update', $invoice);
        if (!$invoice->isEditableBeforePayment()) {
            $msg = 'Invoice sudah memiliki pembayaran sehingga item tidak dapat dihapus. Gunakan Revisi Invoice.';
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }
        $invDate = $invoice->tanggal ? $invoice->tanggal->format('Y-m-d') : now()->toDateString();
        if (!$invoice->isDraft() && AccountingPeriod::isDateLocked($invDate)) {
            $msg = "Penghapusan item ditolak: Tanggal invoice [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.";
            return $request->expectsJson() ? response()->json(['message' => $msg], 422) : back()->with('error', $msg);
        }

        try {
            DB::transaction(function () use ($id, $lineId) {
                $locked = ClientInvoice::lockForUpdate()->findOrFail($id);
                if (!$locked->isEditableBeforePayment()) {
                    throw new \DomainException('Invoice sudah memiliki pembayaran sehingga item tidak dapat dihapus.');
                }
                ClientInvoiceLine::where('invoice_id', $locked->id)->where('id', $lineId)->delete();
                $this->recalculateInvoiceTotals($locked->fresh('lines.costItem'));
            });
        } catch (\DomainException $e) {
            return $request->expectsJson() ? response()->json(['message' => $e->getMessage()], 422) : back()->with('error', $e->getMessage());
        }

        return back()->with('success', 'Item invoice berhasil dihapus dan total disesuaikan.');
    }

    /**
     * Mekanisme Revisi Invoice (ketika sudah terdapat pembayaran).
     */
    public function revise(Request $request, string $id)
    {
        $origCheck = ClientInvoice::findOrFail($id);
        Gate::authorize('update', $origCheck);

        $validated = $request->validate([
            'revision_reason' => 'required|string|max:500',
            'adjustment_amount_idr' => 'nullable|numeric',
            'description' => 'nullable|string|max:255',
        ]);

        try {
            $revInvoice = DB::transaction(function () use ($id, $validated) {
            $orig = ClientInvoice::with('lines')->lockForUpdate()->findOrFail($id);
            $revDate = now()->toDateString();
            if (AccountingPeriod::isDateLocked($revDate)) {
                throw new \DomainException("Revisi invoice ditolak: Tanggal [{$revDate}] berada pada periode akuntansi terkunci.");
            }
            if (in_array($orig->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
                throw new \DomainException("Invoice {$orig->invoice_no} berstatus {$orig->status} dan tidak dapat direvisi.");
            }

            $nextRev = (int) ($orig->revision_number ?? 0) + 1;
            $baseNo = preg_replace('/-REV\d+$/', '', (string) $orig->invoice_no);
            $revNo = $baseNo . '-REV' . $nextRev;
            $adj = (float) ($validated['adjustment_amount_idr'] ?? 0);
            if ($adj < 0 && ((float) $orig->subtotal_idr + $adj) < 0) {
                throw new \DomainException('Nominal penyesuaian negatif melebihi subtotal invoice asli.');
            }
            $alreadyPaid = (float) ($orig->paid_amount_idr ?? 0) + (float) ($orig->deposit_deducted_idr ?? 0);

            // Reverse original INVOICE GL journal if it exists
            $origJournal = \App\Models\JournalEntry::where('source_type', 'INVOICE')
                ->where('source_id', $orig->id)
                ->first();
            if ($origJournal) {
                app(AccountingService::class)->reverseEntry(
                    $origJournal,
                    "Pembatalan jurnal karena Revisi Invoice {$orig->invoice_no} -> {$revNo}",
                    $revDate,
                    auth()->id()
                );
            }

            $rev = ClientInvoice::create([
                'invoice_no' => $revNo,
                'invoice_type' => $orig->invoice_type ?? ClientInvoice::TYPE_JASA,
                'note_type' => $orig->note_type ?? 'INVOICE',
                'shipment_id' => $orig->shipment_id,
                'quotation_id' => $orig->quotation_id,
                'client_id' => $orig->client_id,
                'tanggal' => $revDate,
                'jatuh_tempo' => $orig->jatuh_tempo ?? now()->addDays(14)->toDateString(),
                'talangan_pabean_idr' => $orig->talangan_pabean_idr,
                'biaya_pelayaran_idr' => $orig->biaya_pelayaran_idr,
                'jasa_ppjk_idr' => $orig->jasa_ppjk_idr,
                'biaya_trucking_idr' => $orig->biaya_trucking_idr,
                'subtotal_idr' => $orig->subtotal_idr,
                'hpp_idr' => $orig->hpp_idr,
                'ppn_jasa_idr' => $orig->ppn_jasa_idr,
                'ppn_rate_pct' => $orig->ppn_rate_pct ?? (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1),
                'pph_type' => $orig->pph_type,
                'pph_rate_pct' => $orig->pph_rate_pct ?? 0,
                'pph_amount_idr' => $orig->pph_amount_idr ?? 0,
                'total_tagihan_idr' => $orig->total_tagihan_idr,
                'deposit_deducted_idr' => $orig->deposit_deducted_idr,
                'paid_amount_idr' => $orig->paid_amount_idr,
                'sisa_tagihan_idr' => $orig->sisa_tagihan_idr,
                'status' => $orig->status,
                'revision_number' => $nextRev,
                'parent_invoice_id' => $orig->id,
                'revision_reason' => $validated['revision_reason'],
                'catatan_pembayaran' => "Revisi {$revNo}: {$validated['revision_reason']}",
                'created_by_user_id' => auth()->id(),
            ]);

            foreach ($orig->lines as $line) {
                ClientInvoiceLine::create([
                    'invoice_id' => $rev->id,
                    'description' => $line->description,
                    'line_kind' => $line->line_kind ?? 'JASA',
                    'qty' => $line->qty ?? 1,
                    'unit' => $line->unit,
                    'unit_price_idr' => $line->unit_price_idr ?? $line->amount,
                    'hpp_idr' => $line->hpp_idr ?? 0,
                    'amount' => $line->amount,
                    'cost_item_id' => $line->cost_item_id,
                ]);
            }

            if (abs($adj) > 0) {
                ClientInvoiceLine::create([
                    'invoice_id' => $rev->id,
                    'description' => $validated['description'] ?? 'Koreksi / Penyesuaian Revisi Invoice',
                    'line_kind' => $rev->isRembes() ? 'REMBES' : 'JASA',
                    'qty' => 1,
                    'unit_price_idr' => $adj,
                    'amount' => $adj,
                ]);
            }

            $this->recalculateInvoiceTotals($rev->fresh('lines'));
            $rev->refresh();
            $newRemaining = max(0.0, (float) $rev->total_tagihan_idr - $alreadyPaid);
            $rev->update([
                'sisa_tagihan_idr' => $newRemaining,
                'status' => $newRemaining <= 0.01 ? 'PAID' : ($alreadyPaid > 0 ? 'PARTIALLY_PAID' : 'UNPAID'),
            ]);

            $orig->update(['status' => 'VOID', 'sisa_tagihan_idr' => 0]);

            if ((float) $rev->total_tagihan_idr > 0) {
                app(AccountingService::class)->recordClientInvoiceIssued($rev, auth()->id());
            }

            \App\Models\AuditLog::record('INVOICE_REVISED', 'ClientInvoice', $rev->id, ['orig_no' => $orig->invoice_no], [
                'rev_no' => $revNo,
                'reason' => $validated['revision_reason'],
                'adjustment_idr' => $adj,
            ]);

                return $rev;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return redirect()->route('finance.invoices.show', $revInvoice->id)
            ->with('success', "Invoice revisi {$revInvoice->invoice_no} berhasil diterbitkan.");
    }

    /**
     * Pembayaran Parsial atau Penuh pada Invoice Klien (AR) dengan Bukti Pembayaran Opsional.
     */
    public function recordPayment(Request $request, string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['finance.pay', 'finance.manage'])),
            403
        );

        $validated = $request->validate([
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'account_id' => 'nullable|exists:cash_bank_accounts,id',
            'notes' => 'nullable|string|max:255',
            'payment_proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        if (AccountingPeriod::isDateLocked($validated['payment_date'])) {
            return back()->with('error', "Pembayaran ditolak: Tanggal [{$validated['payment_date']}] berada pada periode akuntansi terkunci.");
        }

        $invoice = ClientInvoice::with(['client', 'shipment'])->findOrFail($id);
        if (in_array($invoice->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
            $msg = $invoice->isDraft()
                ? "Invoice {$invoice->invoice_no} masih berstatus DRAFT. Terbitkan invoice terlebih dahulu sebelum menerima pembayaran."
                : "Invoice {$invoice->invoice_no} berstatus {$invoice->status} dan tidak dapat menerima pembayaran.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }
        if ($invoice->status === 'PAID' || max(0.0, (float) ($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr)) <= 0.0) {
            return $request->expectsJson()
                ? response()->json(['message' => "Invoice {$invoice->invoice_no} tidak memiliki sisa tagihan."], 422)
                : back()->with('info', "Invoice {$invoice->invoice_no} tidak memiliki sisa tagihan.");
        }

        $account = !empty($validated['account_id'])
            ? CashBankAccount::find($validated['account_id'])
            : (CashBankAccount::where('bank', 'like', '%BCA%')->first() ?? CashBankAccount::first());

        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('invoices/payments', 'private')
            : $invoice->proof_file_path;

        try {
            $result = $this->processPaymentBatch(
                [$invoice->id],
                $invoice->client_id,
                (float) $validated['amount'],
                $validated['payment_date'],
                $account,
                $proofPath,
                $validated['notes'] ?? null,
                null,
                false
            );
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $msg = 'Pembayaran sebesar Rp ' . number_format($result['allocated_total'], 0, ',', '.') . ' berhasil dicatat.';
        if ($result['overpay_deposit']) {
            $dep = $result['overpay_deposit'];
            $msg .= ' Kelebihan bayar sebesar Rp ' . number_format((float) $dep->nominal, 0, ',', '.')
                . " otomatis disimpan sebagai Deposit Klien ({$dep->deposit_no}).";
        }

        return $request->expectsJson()
            ? response()->json([
                'message' => $msg,
                'allocated_total' => $result['allocated_total'],
                'overpayment_deposit_no' => $result['overpay_deposit']?->deposit_no,
                'overpayment_amount' => (float) ($result['overpay_deposit']?->nominal ?? 0),
            ])
            : back()->with('success', $msg);
    }

    /**
     * Pembayaran gabungan multi-invoice dalam 1 transfer + otomatis deposit jika ada kelebihan bayar.
     */
    public function recordBatchPayment(Request $request)
    {
        $validated = $request->validate([
            'client_id' => 'required|exists:clients,id',
            'invoice_ids' => 'required|array|min:1',
            'invoice_ids.*' => 'required|string|exists:client_invoices,id',
            'payment_date' => 'required|date',
            'amount' => 'required|numeric|min:1',
            'account_id' => 'required|exists:cash_bank_accounts,id',
            'reference_no' => 'nullable|string|max:100',
            'notes' => 'nullable|string|max:255',
            'payment_proof' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
        ]);

        if (AccountingPeriod::isDateLocked($validated['payment_date'])) {
            $msg = "Pembayaran ditolak: Tanggal [{$validated['payment_date']}] berada pada periode akuntansi terkunci.";
            return $request->expectsJson()
                ? response()->json(['message' => $msg], 422)
                : back()->with('error', $msg);
        }

        $account = CashBankAccount::findOrFail($validated['account_id']);
        $proofPath = $request->hasFile('payment_proof')
            ? $request->file('payment_proof')->store('invoices/payments', 'private')
            : null;

        try {
            $result = $this->processPaymentBatch(
                $validated['invoice_ids'],
                $validated['client_id'],
                (float) $validated['amount'],
                $validated['payment_date'],
                $account,
                $proofPath,
                $validated['notes'] ?? null,
                $validated['reference_no'] ?? null,
                true
            );
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        $settledCount = count($result['allocations']);
        $msg = "Pembayaran multi-invoice untuk {$settledCount} invoice (Total Dialokasikan Rp "
            . number_format($result['allocated_total'], 0, ',', '.') . ') berhasil dicatat ke ' . $account->name . '.';
        if ($result['overpay_deposit']) {
            $dep = $result['overpay_deposit'];
            $msg .= ' Kelebihan bayar sebesar Rp ' . number_format((float) $dep->nominal, 0, ',', '.')
                . " otomatis menjadi Deposit Klien ({$dep->deposit_no}).";
        }

        return $request->expectsJson()
            ? response()->json([
                'message' => $msg,
                'settled_count' => $settledCount,
                'allocated_total' => $result['allocated_total'],
                'overpayment_deposit_no' => $result['overpay_deposit']?->deposit_no,
                'overpayment_amount' => (float) ($result['overpay_deposit']?->nominal ?? 0),
                'cash_bank_trx_id' => $result['cash_trx_id'],
            ])
            : back()->with('success', $msg);
    }

    /**
     * Eksekutor atomik pembayaran 1 atau banyak invoice + konversi kelebihan bayar menjadi ClientDeposit (CONFIRMED).
     *
     * @param  array<int, string>  $invoiceIds
     * @return array{allocations: array<int, array{invoice: ClientInvoice, amount: float}>, allocated_total: float, overpay_deposit: ?ClientDeposit, cash_trx_id: ?string}
     */
    protected function processPaymentBatch(
        array $invoiceIds,
        ?string $expectedClientId,
        float $receivedAmount,
        string $paymentDate,
        ?CashBankAccount $account,
        ?string $proofPath,
        ?string $notes,
        ?string $referenceNo,
        bool $isBatchMode
    ): array {
        $orderedIds = array_values(array_unique(array_filter(array_map('strval', $invoiceIds))));
        if (empty($orderedIds)) {
            throw new \DomainException('Minimal pilih 1 invoice yang akan dibayar.');
        }

        $receivedAmount = round($receivedAmount, 2);
        if ($receivedAmount <= 0) {
            throw new \DomainException('Nominal pembayaran harus lebih besar dari Rp 0.');
        }

        $sortedLockIds = $orderedIds;
        sort($sortedLockIds);

        return DB::transaction(function () use (
            $orderedIds,
            $sortedLockIds,
            $expectedClientId,
            $receivedAmount,
            $paymentDate,
            $account,
            $proofPath,
            $notes,
            $referenceNo,
            $isBatchMode
        ) {
            $lockedMap = ClientInvoice::with(['client', 'shipment'])
                ->whereIn('id', $sortedLockIds)
                ->orderBy('id')
                ->lockForUpdate()
                ->get()
                ->keyBy('id');

            if ($lockedMap->count() !== count($orderedIds)) {
                throw new \DomainException('Sebagian invoice yang dipilih tidak ditemukan.');
            }

            $lockedInvoices = collect($orderedIds)->map(static fn (string $invId) => $lockedMap->get($invId));
            $resolvedClientId = $expectedClientId ?? $lockedInvoices->first()->client_id;

            foreach ($lockedInvoices as $locked) {
                if ((string) $locked->client_id !== (string) $resolvedClientId) {
                    throw new \DomainException("Invoice {$locked->invoice_no} bukan milik klien yang dipilih. Pembayaran multi-invoice hanya boleh untuk 1 klien yang sama.");
                }
                if (in_array($locked->status, ['DRAFT', 'VOID', 'CANCELLED', 'PAID'], true)) {
                    throw new \DomainException("Invoice {$locked->invoice_no} berstatus {$locked->status} dan tidak dapat menerima pembayaran.");
                }
                if (max(0.0, (float) ($locked->sisa_tagihan_idr ?? 0)) <= 0.0) {
                    throw new \DomainException("Invoice {$locked->invoice_no} tidak memiliki sisa tagihan.");
                }
            }

            // Urutkan berdasarkan tanggal & nomor invoice agar alokasi transfer parsial selalu melunasi tagihan terlama dahulu
            if ($isBatchMode && $lockedInvoices->count() > 1) {
                $lockedInvoices = $lockedInvoices->sortBy([
                    fn (ClientInvoice $a, ClientInvoice $b) => strcmp($a->tanggal?->format('Y-m-d') ?? '', $b->tanggal?->format('Y-m-d') ?? ''),
                    fn (ClientInvoice $a, ClientInvoice $b) => strcmp((string) $a->invoice_no, (string) $b->invoice_no),
                ])->values();
            }

            $remainingTransfer = $receivedAmount;
            $allocations = [];
            $accSvc = app(AccountingService::class);

            foreach ($lockedInvoices as $locked) {
                if ($remainingTransfer <= 0.009) {
                    break;
                }

                $remainingLocked = max(0.0, round((float) ($locked->sisa_tagihan_idr ?? 0), 2));
                $payAmt = round(min($remainingTransfer, $remainingLocked), 2);
                if ($payAmt <= 0.0) {
                    continue;
                }

                $newRemaining = max(0.0, round($remainingLocked - $payAmt, 2));
                $newPaid = round((float) ($locked->paid_amount_idr ?? 0) + $payAmt, 2);
                $newStatus = $newRemaining <= 0.01 ? 'PAID' : 'PARTIALLY_PAID';

                $noteParts = ['Bayar Rp ' . number_format($payAmt, 0, ',', '.') . ' tgl ' . $paymentDate];
                if ($referenceNo) {
                    $noteParts[] = "Ref: {$referenceNo}";
                }
                if ($notes) {
                    $noteParts[] = "({$notes})";
                }
                $noteLine = implode(' ', $noteParts);

                $locked->update([
                    'paid_amount_idr' => $newPaid,
                    'sisa_tagihan_idr' => $newRemaining <= 0.01 ? 0 : $newRemaining,
                    'status' => $newStatus,
                    'paid_at' => $newStatus === 'PAID' ? $paymentDate : $locked->paid_at,
                    'proof_file_path' => $proofPath ?: $locked->proof_file_path,
                    'catatan_pembayaran' => $locked->catatan_pembayaran ? ($locked->catatan_pembayaran . ' | ' . $noteLine) : $noteLine,
                ]);

                if ($newStatus === 'PAID' && $locked->shipment) {
                    $locked->shipment->update(['closed_at' => now()]);
                }

                if ((float) $locked->total_tagihan_idr > 0) {
                    $accSvc->recordClientInvoiceIssued($locked, auth()->id());
                }

                $allocations[] = [
                    'invoice' => $locked->fresh(),
                    'amount' => $payAmt,
                ];
                $remainingTransfer = round($remainingTransfer - $payAmt, 2);
            }

            $allocatedTotal = round((float) collect($allocations)->sum('amount'), 2);
            $overpayment = round($receivedAmount - $allocatedTotal, 2);
            $overpayDeposit = null;

            $invNos = collect($allocations)->map(static fn ($row) => $row['invoice']->invoice_no)->implode(', ');
            $clientName = $lockedInvoices->first()->client?->name ?? 'Klien';

            if ($overpayment > 0.009) {
                $rekeningTujuan = $account
                    ? trim($account->name . ' (' . ($account->bank ? $account->bank . ' - ' : '') . $account->account_no . ')')
                    : null;

                $overpayDeposit = ClientDeposit::create([
                    'deposit_no' => ClientDeposit::generateDepositNumber(),
                    'client_id' => $resolvedClientId,
                    'tanggal' => $paymentDate,
                    'nominal' => $overpayment,
                    'saldo_sisa' => $overpayment,
                    'metode_pembayaran' => 'TRANSFER',
                    'bank_name' => $account?->bank,
                    'rekening_tujuan' => $rekeningTujuan,
                    'nomor_referensi_bank' => $referenceNo,
                    'bukti_bayar_path' => $proofPath,
                    'status' => 'CONFIRMED',
                    'catatan' => trim("Kelebihan bayar otomatis dari pelunasan {$invNos}" . ($notes ? " ({$notes})" : '')),
                    'created_by_user_id' => auth()->id(),
                    'confirmed_by_id' => auth()->id(),
                    'confirmed_at' => now(),
                ]);
            }

            $firstInvoice = $allocations[0]['invoice'];
            $cashTrx = null;
            if ($account) {
                $descPrefix = count($allocations) > 1
                    ? "Pembayaran Multi-Invoice ({$invNos})"
                    : "Pembayaran {$firstInvoice->status} Invoice {$firstInvoice->invoice_no}";
                $descSuffix = $overpayDeposit
                    ? " + Deposit Kelebihan Bayar {$overpayDeposit->deposit_no}"
                    : '';

                $cashTrx = CashBankTransaction::create([
                    'account_id' => $account->id,
                    'trx_date' => $paymentDate,
                    'amount' => abs($receivedAmount),
                    'description' => "{$descPrefix}{$descSuffix} a/n {$clientName}",
                    'reconciled' => false,
                    'ref_type' => (count($allocations) > 1 || $isBatchMode) ? 'CLIENT_BATCH_PAYMENT' : 'CLIENT_INVOICE_PAYMENT',
                    'ref_id' => $firstInvoice->id,
                ]);
            }

            $journalRefId = $cashTrx?->id ?? ('INV_PAY_' . $firstInvoice->id . '_' . uniqid());

            if (count($allocations) === 1 && !$overpayDeposit) {
                $accSvc->recordClientInvoicePayment(
                    $firstInvoice,
                    $allocations[0]['amount'],
                    $account,
                    $paymentDate,
                    auth()->id(),
                    $journalRefId
                );
            } else {
                $accSvc->recordBatchClientPayment(
                    $allocations,
                    $overpayDeposit,
                    $receivedAmount,
                    $account,
                    $paymentDate,
                    $journalRefId,
                    auth()->id()
                );
            }

            return [
                'allocations' => $allocations,
                'allocated_total' => $allocatedTotal,
                'overpay_deposit' => $overpayDeposit,
                'cash_trx_id' => $cashTrx?->id,
            ];
        });
    }

    protected function inferNonRembesBucket(string $description): string
    {
        $upper = strtoupper($description);
        if (str_contains($upper, 'TRUCK') || str_contains($upper, 'TRAILER') || str_contains($upper, 'ANGKUTAN')) {
            return 'TRUCKING';
        }
        if (
            str_contains($upper, 'PELAYARAN')
            || str_contains($upper, 'TERMINAL')
            || str_contains($upper, 'THC')
            || str_contains($upper, 'LOLO')
            || preg_match('/\bDO\b/', $upper)
        ) {
            return 'PELAYARAN';
        }

        return 'JASA_PPJK';
    }

    protected function recalculateInvoiceTotals(ClientInvoice $invoice): void
    {
        $invoice->loadMissing('lines.costItem');
        $lines = $invoice->lines;
        $talangan = 0.0;
        $pelayaran = 0.0;
        $trucking = 0.0;
        $jasaPpjk = 0.0;
        $hpp = (float) $lines->sum('hpp_idr');

        foreach ($lines as $line) {
            $amt = (float) $line->amount;
            if (strtoupper((string) $line->line_kind) === 'REMBES' || $invoice->isRembes()) {
                $talangan += $amt;
                continue;
            }
            $costCat = strtoupper((string) ($line->costItem?->category ?? ''));
            if ($costCat === 'FREIGHT') {
                $pelayaran += $amt;
            } elseif ($costCat === 'TRUCKING') {
                $trucking += $amt;
            } else {
                $bucket = $this->inferNonRembesBucket((string) $line->description);
                if ($bucket === 'PELAYARAN') {
                    $pelayaran += $amt;
                } elseif ($bucket === 'TRUCKING') {
                    $trucking += $amt;
                } else {
                    $jasaPpjk += $amt;
                }
            }
        }

        $dppJasa = $invoice->isRembes() ? 0.0 : ($pelayaran + $jasaPpjk + $trucking);
        $ppnRate = $invoice->isRembes() ? 0.0 : (float) ($invoice->ppn_rate_pct ?: \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
        $pphRate = $invoice->isRembes() ? 0.0 : (float) ($invoice->pph_rate_pct ?? 0);

        $ppnAmount = $dppJasa > 0 ? round($dppJasa * ($ppnRate / 100), 2) : 0.0;
        $pphAmount = $dppJasa > 0 && $pphRate > 0 ? round($dppJasa * ($pphRate / 100), 2) : 0.0;
        if (!empty($rawItems) && $invoiceType !== ClientInvoice::TYPE_REMBES) {
            if ($talangan > 0 && ($pelayaran + $jasaPpjk + $trucking) > 0) {
                $invoiceType = ClientInvoice::TYPE_GABUNGAN;
            }
        }

        $subtotal = $talangan + $pelayaran + $jasaPpjk + $trucking;
        $total = $subtotal + $ppnAmount;

        $invoice->update([
            'talangan_pabean_idr' => $talangan,
            'jasa_ppjk_idr' => $jasaPpjk,
            'biaya_pelayaran_idr' => $pelayaran,
            'biaya_trucking_idr' => $trucking,
            'subtotal_idr' => $subtotal,
            'hpp_idr' => $hpp,
            'ppn_jasa_idr' => $ppnAmount,
            'pph_amount_idr' => $pphAmount,
            'total_tagihan_idr' => $total,
            'sisa_tagihan_idr' => max(0, $total - (float) ($invoice->deposit_deducted_idr ?? 0) - (float) ($invoice->paid_amount_idr ?? 0)),
        ]);

        // Sinkronkan GL hanya jika invoice sudah terbit (bukan DRAFT/VOID/CANCELLED), belum ada pembayaran, dan periode belum dikunci
        if (!$invoice->isDraft() && $invoice->isEditableBeforePayment() && !AccountingPeriod::isDateLocked($invoice->tanggal?->format('Y-m-d') ?? now()->toDateString())) {
            $existingGl = \App\Models\JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->first();
            if ($existingGl) {
                foreach ($existingGl->lines as $glLine) {
                    $glLine->delete();
                }
                $existingGl->delete();
            }
            if ($total > 0 && !in_array($invoice->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
                app(AccountingService::class)->recordClientInvoiceIssued($invoice->fresh(), auth()->id());
            }
        }
    }

    /**
     * Terbitkan Credit Note / Debit Note terkait Invoice yang sudah terbit
     */
    public function issueNote(Request $request, string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['finance.invoice.edit', 'finance.invoice', 'finance.manage'])),
            403
        );

        $validated = $request->validate([
            'note_type' => 'required|in:CREDIT_NOTE,DEBIT_NOTE',
            'amount_idr' => 'required|numeric|min:1',
            'reason' => 'required|string|max:500',
        ]);

        if (AccountingPeriod::isDateLocked(now()->toDateString())) {
            return back()->with('error', 'Penerbitan Credit/Debit Note ditolak: Periode akuntansi hari ini telah DIKUNCI.');
        }

        try {
            $note = DB::transaction(function () use ($id, $validated) {
                $orig = ClientInvoice::lockForUpdate()->findOrFail($id);
                if (in_array($orig->status, ['DRAFT', 'VOID', 'CANCELLED'], true)) {
                    throw new \DomainException("Tidak dapat menerbitkan Nota pada invoice berstatus {$orig->status}.");
                }

                $prefix = $validated['note_type'] === 'CREDIT_NOTE' ? 'CN-' : 'DN-';
                $amt = (float) $validated['amount_idr'];
                $ppnRate = $orig->isRembes() ? 0.0 : (float) \App\Models\SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1);
                $ppn = round($amt * ($ppnRate / 100), 2);
                $total = $amt + $ppn;

                if ($validated['note_type'] === 'CREDIT_NOTE') {
                    $maxCredit = $orig->sisa_tagihan_idr !== null
                        ? (float) $orig->sisa_tagihan_idr
                        : (float) $orig->total_tagihan_idr;
                    if ($total > $maxCredit + 0.01) {
                        throw new \DomainException('Nominal Credit Note (termasuk PPN) melebihi sisa tagihan invoice induk.');
                    }
                }

            $note = ClientInvoice::create([
                'invoice_no' => $prefix . date('Ym') . '-' . strtoupper(substr(uniqid(), -5)),
                'invoice_type' => $orig->invoice_type ?? ClientInvoice::TYPE_JASA,
                'note_type' => $validated['note_type'],
                'parent_invoice_id' => $orig->id,
                'shipment_id' => $orig->shipment_id,
                'client_id' => $orig->client_id,
                'tanggal' => now()->toDateString(),
                'jatuh_tempo' => now()->addDays(14)->toDateString(),
                'jasa_ppjk_idr' => $amt,
                'subtotal_idr' => $amt,
                'ppn_rate_pct' => $ppnRate,
                'ppn_jasa_idr' => $ppn,
                'total_tagihan_idr' => $total,
                'sisa_tagihan_idr' => $validated['note_type'] === 'CREDIT_NOTE' ? 0 : $total,
                'status' => $validated['note_type'] === 'CREDIT_NOTE' ? 'PAID' : 'UNPAID',
                'revision_reason' => $validated['reason'],
                'created_by_user_id' => auth()->id(),
            ]);

            if ($validated['note_type'] === 'DEBIT_NOTE') {
                app(AccountingService::class)->recordClientInvoiceIssued($note, auth()->id());
            } else {
                $arCoa = AccountingService::getCoaId('1-1200');
                $revCoa = AccountingService::getCoaId('4-1100');
                $ppnCoa = AccountingService::getCoaId('2-1600');
                $lines = [
                    ['account_id' => $revCoa, 'debit' => $amt, 'credit' => 0],
                    ['account_id' => $arCoa, 'debit' => 0, 'credit' => $total],
                ];
                if ($ppn > 0 && $ppnCoa) {
                    $lines[] = ['account_id' => $ppnCoa, 'debit' => $ppn, 'credit' => 0];
                }
                AccountingService::createBalancedEntry(
                    'CREDIT_NOTE',
                    $note->id,
                    now()->toDateString(),
                    "Credit Note {$note->invoice_no} atas {$orig->invoice_no}: {$validated['reason']}",
                    $lines,
                    auth()->id()
                );

                // Kurangi sisa tagihan invoice induk jika masih ada
                $newSisa = max(0.0, (float) $orig->sisa_tagihan_idr - $total);
                $orig->update([
                    'sisa_tagihan_idr' => $newSisa,
                    'status' => $newSisa <= 0.01 ? 'PAID' : $orig->status,
                ]);
            }

            return $note;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return redirect()->route('finance.invoices.show', $note->id)
            ->with('success', "{$validated['note_type']} {$note->invoice_no} berhasil diterbitkan.");
    }

    /**
     * Pembatalan (Void) Invoice dengan Reversal Jurnal GL
     */
    public function voidInvoice(Request $request, string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['finance.invoice.void', 'finance.invoice', 'finance.manage'])),
            403
        );

        $validated = $request->validate([
            'reason' => 'required|string|max:500',
        ]);

        if (AccountingPeriod::isDateLocked(now()->toDateString())) {
            return back()->with('error', 'Pembatalan invoice ditolak: Periode akuntansi saat ini telah DIKUNCI.');
        }

        try {
            $invoice = DB::transaction(function () use ($id, $validated) {
                $locked = ClientInvoice::lockForUpdate()->findOrFail($id);
                if (in_array($locked->status, ['VOID', 'CANCELLED'], true)) {
                    throw new \DomainException("Invoice {$locked->invoice_no} sudah berstatus {$locked->status}.");
                }
                if ($locked->hasAnyPayment()) {
                    throw new \DomainException('Invoice yang sudah menerima pembayaran tidak dapat di-VOID langsung. Gunakan mekanisme Revisi atau Credit Note.');
                }

                $entry = \App\Models\JournalEntry::where('source_type', 'INVOICE')->where('source_id', $locked->id)->first();
                if ($entry) {
                    app(AccountingService::class)->reverseEntry($entry, 'VOID Invoice: ' . $validated['reason'], now()->toDateString(), auth()->id());
                }
                $locked->update([
                    'status' => 'VOID',
                    'sisa_tagihan_idr' => 0,
                    'revision_reason' => $validated['reason'],
                ]);

                return $locked;
            });
        } catch (\DomainException $e) {
            return $request->expectsJson()
                ? response()->json(['message' => $e->getMessage()], 422)
                : back()->with('error', $e->getMessage());
        }

        return back()->with('success', "Invoice {$invoice->invoice_no} berhasil dibatalkan (VOID) dan jurnal pembalik diterbitkan.");
    }
}

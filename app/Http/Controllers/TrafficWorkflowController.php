<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Models\EmailAccount;
use App\Models\ErpNotification;
use App\Models\ExpenseRequest;
use App\Models\InspectionPhoto;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentOperationCost;
use App\Models\User;
use App\Services\Email\EmailCenterService;
use App\Services\Shipment\ShipmentWorkflowService;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class TrafficWorkflowController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:traffic.view', only: ['index', 'show']),
            new Middleware('permission:traffic.view|traffic.behandle|traffic.process|traffic.manage|document.view', only: ['showInspectionPhoto', 'showPodFile']),
            new Middleware('permission:traffic.behandle|traffic.process|traffic.manage', only: ['uploadInspectionPhotos']),
            new Middleware('permission:traffic.process|traffic.manage', only: ['updateCustomsStatus', 'updateCustomsResponses', 'updateTracking', 'detectLiveArrival', 'storeOperationCost', 'deliverPod', 'deleteInspectionPhoto']),
            new Middleware('permission:traffic.process|traffic.manage|traffic.gateout', only: ['storeExpenseRequest']),
            new Middleware('permission:traffic.gateout|traffic.manage', only: ['gateOut']),
            new Middleware('permission:traffic.manage', except: ['index', 'show', 'showInspectionPhoto', 'showPodFile', 'uploadInspectionPhotos', 'updateCustomsStatus', 'updateCustomsResponses', 'updateTracking', 'detectLiveArrival', 'storeOperationCost', 'storeExpenseRequest', 'deliverPod', 'deleteInspectionPhoto', 'gateOut']),
        ];
    }
    protected ShipmentWorkflowService $workflowService;

    public function __construct(ShipmentWorkflowService $workflowService)
    {
        $this->workflowService = $workflowService;
    }

    /**
     * Dashboard & Radar Monitoring Tim Traffic
     * Hak Akses: traffic.view
     */
    public function index(Request $request)
    {
        Gate::authorize('traffic.view');

        $activeStatuses = [
            'DOC_COLLECTING',
            'DOC_READY',
            'HS_DETECTED',
            'DRAFT_REVIEW',
            'CEISA_SUBMITTED',
            'BILLING_ISSUED',
            'DO_PROCESSING',
            'DO_REQUESTED',
            'DO_RELEASED',
            'P07_DO_RELEASE',
            'TRAFFIC_SPPB',
            'SPPB_RELEASED',
            'TRAFFIC_HOLD',
            'INSPECTION_CUSTOMS',
            'STUFFING',
            'GATE_IN_CY',
            'NPE_ISSUED',
            'VESSEL_DEPARTED',
            'TRAFFIC_GATE_OUT',
            'GATE_OUT',
            'DELIVERED_POD',
            'DELIVERED',
            'P06_CUSTOMS_CLEARANCE',
            'P08_TRAFFIC_DELIVERY',
        ];

        $baseTrafficQuery = Shipment::query();

        $gateOutStages = ['GATE_OUT', 'TRAFFIC_GATE_OUT'];

        $trafficWorkStatusCounts = [
            'all' => (clone $baseTrafficQuery)->count(),
            'draft' => (clone $baseTrafficQuery)->tap(static fn ($q) => Shipment::applyTrafficWorkStatusFilter($q, Shipment::WORK_STATUS_DRAFT))->count(),
            'proses' => (clone $baseTrafficQuery)->tap(static fn ($q) => Shipment::applyTrafficWorkStatusFilter($q, Shipment::WORK_STATUS_PROSES))->count(),
            'selesai' => (clone $baseTrafficQuery)->tap(static fn ($q) => Shipment::applyTrafficWorkStatusFilter($q, Shipment::WORK_STATUS_SELESAI))->count(),
        ];
        $gateOutCount = (clone $baseTrafficQuery)
            ->whereIn('status_tahap', $gateOutStages)
            ->whereNull('closed_at')
            ->whereNull('pod_signed_at')
            ->count();

        $trafficSummary = [
            'total' => $trafficWorkStatusCounts['all'],
            'belum_penjaluran' => (clone $baseTrafficQuery)->where(fn ($q) => $q->whereNull('customs_channel')->orWhere('customs_channel', ''))->count(),
            'hijau' => (clone $baseTrafficQuery)->where('customs_channel', 'HIJAU')->count(),
            'kuning' => (clone $baseTrafficQuery)->where('customs_channel', 'KUNING')->count(),
            'merah' => (clone $baseTrafficQuery)->where('customs_channel', 'MERAH')->count(),
            'hold' => (clone $baseTrafficQuery)->where('customs_channel', 'HOLD')->count(),
            'ready_gate_out' => max(0, $trafficWorkStatusCounts['all'] - $gateOutCount - $trafficWorkStatusCounts['selesai']),
            'gate_out' => $gateOutCount,
            'delivered' => $trafficWorkStatusCounts['selesai'],
            'draft' => $trafficWorkStatusCounts['draft'],
            'proses' => $trafficWorkStatusCounts['proses'],
            'selesai' => $trafficWorkStatusCounts['selesai'],
        ];

        $query = Shipment::with(['client', 'ceisaDocument', 'shippingVendor', 'inspectionPhotos.uploader', 'documents', 'operationCosts', 'expenseRequests']);

        if ($request->filled('work_status')) {
            Shipment::applyTrafficWorkStatusFilter($query, $request->input('work_status'));
        }

        if ($request->filled('channel')) {
            $channel = strtoupper(trim((string) $request->channel));
            if ($channel === 'BELUM_PENJALURAN') {
                $query->where(fn ($q) => $q->whereNull('customs_channel')->orWhere('customs_channel', ''));
            } else {
                $query->where('customs_channel', $channel);
            }
        }

        if ($request->filled('stage')) {
            $stage = strtoupper(trim((string) $request->stage));
            if ($stage === 'READY') {
                $query->whereNotIn('status_tahap', array_merge($gateOutStages, Shipment::TRAFFIC_FINISHED_STAGES))
                    ->whereNull('closed_at')
                    ->whereNull('pod_signed_at');
            } elseif ($stage === 'GATE_OUT') {
                $query->whereIn('status_tahap', $gateOutStages)
                    ->whereNull('closed_at')
                    ->whereNull('pod_signed_at');
            } elseif ($stage === 'DELIVERED') {
                Shipment::applyTrafficWorkStatusFilter($query, Shipment::WORK_STATUS_SELESAI);
            } elseif ($stage === 'SPJM') {
                $query->where(fn ($q) => $q->where('spjm_received', true)->orWhere('customs_channel', 'MERAH'));
            }
        }

        if ($request->filled('jenis')) {
            $jenis = strtoupper(trim((string) $request->input('jenis')));
            if ($jenis === 'IMPORT') {
                $query->whereIn('jenis_layanan', ['IMPORT_BC20', 'IMPORT_AIR']);
            } elseif ($jenis === 'EXPORT') {
                $query->where('jenis_layanan', 'EKSPORT_BC30');
            }
        }

        $search = trim((string) ($request->input('search') ?: $request->input('q', '')));
        if ($search !== '') {
            $like = '%' . $search . '%';
            $query->where(function ($q) use ($like) {
                $q->where('project_no', 'like', $like)
                    ->orWhere('nomor_bl_awb', 'like', $like)
                    ->orWhere('nomor_do', 'like', $like)
                    ->orWhere('nomor_kontainer', 'like', $like)
                    ->orWhere('nama_kapal', 'like', $like)
                    ->orWhere('tps_location', 'like', $like)
                    ->orWhere('truck_plate_number', 'like', $like)
                    ->orWhere('trucking_vendor_name', 'like', $like)
                    ->orWhere('driver_name', 'like', $like)
                    ->orWhere('driver_phone', 'like', $like)
                    ->orWhere('surat_jalan_number', 'like', $like)
                    ->orWhereHas('client', fn ($c) => $c->where('name', 'like', $like)->orWhere('address', 'like', $like))
                    ->orWhereHas('shippingVendor', fn ($v) => $v->where('name', 'like', $like));
            });
        }

        if ($request->filled('filter_shipment')) {
            $shipLike = '%' . trim((string) $request->input('filter_shipment')) . '%';
            $query->where(function ($q) use ($shipLike) {
                $q->where('project_no', 'like', $shipLike)
                    ->orWhere('nomor_bl_awb', 'like', $shipLike)
                    ->orWhere('nomor_kontainer', 'like', $shipLike);
            });
        }

        if ($request->filled('filter_client')) {
            $clientLike = '%' . trim((string) $request->input('filter_client')) . '%';
            $query->whereHas('client', fn ($c) => $c->where('name', 'like', $clientLike)->orWhere('address', 'like', $clientLike));
        }

        if ($request->filled('filter_armada')) {
            $armadaLike = '%' . trim((string) $request->input('filter_armada')) . '%';
            $query->where(function ($q) use ($armadaLike) {
                $q->where('truck_plate_number', 'like', $armadaLike)
                    ->orWhere('trucking_vendor_name', 'like', $armadaLike)
                    ->orWhere('driver_name', 'like', $armadaLike)
                    ->orWhere('driver_phone', 'like', $armadaLike);
            });
        }

        if ($request->filled('filter_vessel')) {
            $vesselLike = '%' . trim((string) $request->input('filter_vessel')) . '%';
            $query->where(function ($q) use ($vesselLike) {
                $q->where('nama_kapal', 'like', $vesselLike)
                    ->orWhere('voyage_no', 'like', $vesselLike)
                    ->orWhere('tps_location', 'like', $vesselLike)
                    ->orWhereHas('shippingVendor', fn ($v) => $v->where('name', 'like', $vesselLike));
            });
        }

        $etaFrom = trim((string) $request->input('eta_from', ''));
        if ($etaFrom !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $etaFrom)) {
            $query->whereDate('eta_date', '>=', $etaFrom);
        }

        $etaTo = trim((string) $request->input('eta_to', ''));
        if ($etaTo !== '' && preg_match('/^\d{4}-\d{2}-\d{2}$/', $etaTo)) {
            $query->whereDate('eta_date', '<=', $etaTo);
        }

        if ($request->filled('filter_response')) {
            $resp = strtoupper(trim((string) $request->input('filter_response')));
            match ($resp) {
                'SPJM' => $query->where('spjm_received', true),
                'SPPB' => $query->where('sppb_received', true),
                'NPD' => $query->where('npd_received', true),
                'DNP' => $query->where('dnp_received', true),
                'NHI' => $query->where('nhi_received', true),
                'HAS_PHOTOS' => $query->whereHas('inspectionPhotos'),
                'NO_PHOTOS' => $query->whereDoesntHave('inspectionPhotos'),
                default => null,
            };
        }

        if ($request->filled('filter_do_status')) {
            $doStatus = strtoupper(trim((string) $request->input('filter_do_status')));
            $isDoReleased = static function ($q): void {
                $q->where('status_do', 'DO_RELEASED')
                    ->orWhere('status_tahap', 'DO_RELEASED');
            };
            if ($doStatus === 'RELEASED') {
                $query->where($isDoReleased);
            } elseif ($doStatus === 'NOT_RELEASED') {
                $query->whereNot($isDoReleased);
            }
        }

        if ($request->filled('filter_nomor_do')) {
            $noDoLike = '%' . trim((string) $request->input('filter_nomor_do')) . '%';
            $query->where('nomor_do', 'like', $noDoLike);
        }

        if ($request->filled('filter_sj')) {
            $sjLike = '%' . trim((string) $request->input('filter_sj')) . '%';
            $query->where('surat_jalan_number', 'like', $sjLike);
        }

        if ($request->filled('filter_expense_status')) {
            $expFilter = strtoupper(trim((string) $request->input('filter_expense_status')));
            if ($expFilter === 'NONE') {
                $query->whereDoesntHave('expenseRequests');
            } elseif ($expFilter === 'HAS_EXPENSE') {
                $query->whereHas('expenseRequests');
            } elseif (in_array($expFilter, ['PENDING', 'APPROVED', 'PAID', 'REJECTED'], true)) {
                $query->whereHas('expenseRequests', fn ($e) => $e->where('status', $expFilter));
            }
        }

        if ($request->filled('eta_alert')) {
            Shipment::applyEtaAlertFilter($query, $request->query('eta_alert'));
        }

        $perPage = (int) $request->input('per_page', 10);
        if (!in_array($perPage, [10, 25, 50, 100], true)) {
            $perPage = 10;
        }

        $shipments = $query->latest()->paginate($perPage)->withQueryString();
        $etaMonitoring = Shipment::buildEtaAlertMonitoringData($activeStatuses, 8, function ($q) use ($request): void {
            if ($request->filled('channel')) {
                $chFilter = strtoupper(trim((string) $request->channel));
                if ($chFilter === 'BELUM_PENJALURAN') {
                    $q->where(fn ($sub) => $sub->whereNull('customs_channel')->orWhere('customs_channel', ''));
                } else {
                    $q->where('customs_channel', $chFilter);
                }
            }
        });
        $etaAlertSummary = $etaMonitoring['summary'];
        $etaAlertShipments = $etaMonitoring['items'];

        $shippingVendors = \App\Models\ShippingVendor::where('is_active', true)
            ->orderByRaw("CASE WHEN vendor_type = 'TRUCKING' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
        $truckingVendors = $shippingVendors->where('vendor_type', \App\Models\ShippingVendor::TYPE_TRUCKING)->values();
        if ($truckingVendors->isEmpty()) {
            $truckingVendors = $shippingVendors;
        }

        $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');

        return view('core.traffic_index', compact('shipments', 'shippingVendors', 'truckingVendors', 'financeEmail', 'etaAlertSummary', 'etaAlertShipments', 'trafficSummary', 'trafficWorkStatusCounts'));
    }

    /**
     * Pembaruan Penjaluran Pabean & Penanganan Behandle / Hold
     * Hak Akses: traffic.process
     */
    public function updateCustomsStatus(string $id, Request $request)
    {
        Gate::authorize('traffic.process');

        $request->validate([
            'channel' => 'required|in:HIJAU,KUNING,MERAH,HOLD',
            'notes' => 'nullable|string',
        ]);

        $shipment = Shipment::findOrFail($id);
        $nextStatus = match($request->channel) {
            'HIJAU' => 'SPPB_RELEASED',
            'KUNING', 'MERAH', 'HOLD' => 'INSPECTION_CUSTOMS',
        };

        $this->workflowService->advanceTraffic($shipment, $nextStatus, [
            'customs_channel' => $request->channel,
            'traffic_notes' => $request->notes,
        ]);

        return back()->with('success', "Penjaluran pabean diperbarui ke Jalur [{$request->channel}]. Status shipment: {$nextStatus}.");
    }

    /**
     * Eksekusi Pengeluaran Petikemas dari Pelabuhan (Gate Out)
     * Hak Akses: traffic.gateout
     */
    public function gateOut(string $id, Request $request)
    {
        Gate::authorize('traffic.gateout');

        $validated = $request->validate([
            'truck_plate_number' => 'required|string|max:50',
            'driver_name' => 'required|string|max:120',
            'driver_phone' => 'nullable|string|max:40',
            'surat_jalan_number' => 'required|string|max:100',
            'gate_out_at' => 'nullable|date',
            'trucking_vendor_name' => 'nullable|string|max:150',
            'destination_address' => 'nullable|string|max:255',
            'trucking_cost' => 'nullable|numeric|min:0',
        ]);

        $shipment = Shipment::findOrFail($id);

        $explicitGateOutAt = !empty($validated['gate_out_at'])
            ? \Carbon\Carbon::parse($validated['gate_out_at'])
            : null;

        $plateNumber = strtoupper(trim((string) $validated['truck_plate_number']));
        $driverName = trim((string) $validated['driver_name']);
        $driverPhone = filled($validated['driver_phone'] ?? null) ? trim((string) $validated['driver_phone']) : null;

        $extraData = [
            'truck_plate_number' => $plateNumber,
            'driver_name' => $driverName,
            'driver_phone' => $driverPhone,
            'surat_jalan_number' => trim((string) $validated['surat_jalan_number']),
            'trucking_vendor_name' => $validated['trucking_vendor_name'] ?? null,
            'traffic_notes' => 'Tujuan: ' . ($validated['destination_address'] ?? 'Gudang Klien'),
            'gate_out_at' => $explicitGateOutAt ?? now(),
        ];

        $authService = app(\App\Services\Ceisa\CeisaAuthService::class);
        if (!$authService->isMockMode()) {
            try {
                $manifestService = app(\App\Services\Ceisa\CeisaManifestService::class);
                $tpsRes = $manifestService->queryTpsGateOut(
                    (string) ($shipment->nomor_kontainer ?? ''),
                    $shipment->sppb_no ?? $shipment->ceisaDocument?->nomor_sppb_npe,
                    $shipment->ceisaDocument?->nomor_aju
                );
                if (!$explicitGateOutAt && ($tpsRes['status'] ?? '') === 'success' && !empty($tpsRes['data']['tgl_gate_out'])) {
                    $extraData['gate_out_at'] = \Carbon\Carbon::parse($tpsRes['data']['tgl_gate_out']);
                }
            } catch (\Throwable $e) {
                \Illuminate\Support\Facades\Log::warning('TPS Gate-Out lookup failed: ' . $e->getMessage());
            }
        }

        $this->workflowService->advanceTraffic($shipment, 'GATE_OUT', $extraData);

        // Catat biaya trucking otomatis ke rekapan biaya operasional jika diisi
        if (!empty($validated['trucking_cost']) && (float) $validated['trucking_cost'] > 0) {
            ShipmentOperationCost::create([
                'shipment_id' => $shipment->id,
                'cost_category' => 'TRUCKING',
                'vendor_name' => $validated['trucking_vendor_name'] ?? 'Vendor Trucking',
                'invoice_number' => $validated['surat_jalan_number'],
                'amount' => (float) $validated['trucking_cost'],
                'status' => 'PAID',
                'cost_date' => now()->toDateString(),
                'notes' => 'Ongkos angkut trucking pengiriman ke ' . ($validated['destination_address'] ?? 'Gudang Klien'),
                'created_by' => auth()->id(),
            ]);
        }

        $driverLabel = $driverPhone ? "{$driverName} / {$driverPhone}" : $driverName;

        return back()->with('success', "Kontainer berhasil Gate Out menuju gudang tujuan dengan armada [{$plateNumber}] supir [{$driverLabel}].");
    }

    /**
     * Konfirmasi Penerimaan Barang & Bukti Terima (POD) di Gudang Klien
     * Hak Akses: traffic.process
     */
    public function deliverPod(string $id, Request $request)
    {
        Gate::authorize('traffic.process');

        $request->validate([
            'receiver_name' => 'required|string|max:100',
            'pod_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:5120',
        ]);

        $shipment = Shipment::findOrFail($id);
        $podPath = null;

        if ($request->hasFile('pod_file')) {
            $safeProjectSlug = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) ($shipment->project_no ?: $shipment->shipment_number ?: $shipment->id)) ?: (string) $shipment->id;
            $podPath = $request->file('pod_file')->store("shipments/{$safeProjectSlug}/pod", 'private');
        }

        $this->workflowService->advanceTraffic($shipment, 'DELIVERED', [
            'receiver_name' => $request->receiver_name,
            'pod_file_path' => $podPath,
            'delivered_at' => now(),
        ]);

        // Otomatis terbitkan draf Invoice Penagihan Klien (P19) ke Finance bila prasyarat terpenuhi
        $invoiceNote = '';
        try {
            $invoice = $this->workflowService->generateClientInvoice($shipment);
            $invoiceNote = " Invoice Penagihan Klien [{$invoice->invoice_number}] otomatis terbit di modul Finance.";
        } catch (\Throwable $e) {
            Log::warning('Auto-generate invoice saat POD dilewati: ' . $e->getMessage(), [
                'shipment_id' => $shipment->id,
            ]);
            $invoiceNote = ' (Pembuatan invoice otomatis ditunda: ' . $e->getMessage() . ')';
        }

        return back()->with('success', "Shipment berhasil diserahterimakan (DELIVERED) ke [{$request->receiver_name}]." . $invoiceNote);
    }

    /**
     * Pembaruan Detail Respon Kepabeanan (SPJM, SPPB, NPD, DNP, NHI) + No Segel & Vendor Trucking
     * Hak Akses: traffic.process
     */
    public function updateCustomsResponses(string $id, Request $request)
    {
        Gate::authorize('traffic.process');

        $shipment = Shipment::findOrFail($id);

        $validated = $request->validate([
            'customs_channel' => 'nullable|in:HIJAU,KUNING,MERAH',
            'spjm_ticket' => 'nullable|string|max:100',
            'spjm_received_at' => 'nullable|date',
            'inspection_scheduled_at' => 'nullable|date',
            'spjm_received' => 'nullable|boolean',
            'sppb_received' => 'nullable|boolean',
            'npd_received' => 'nullable|boolean',
            'dnp_received' => 'nullable|boolean',
            'nhi_received' => 'nullable|boolean',
            'tps_location' => 'nullable|string|max:150',
            'old_seal_number' => 'nullable|string|max:100',
            'new_seal_number' => 'nullable|string|max:100',
            'trucking_vendor_name' => 'nullable|string|max:150',
            'odoo_synced' => 'nullable|boolean',
            'physical_doc_archived' => 'nullable|boolean',
            'response_doc_type' => 'nullable|in:SPJM,SPPB,NPD,DNP,NHI,SLIM,BERITA_ACARA',
            'response_doc_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
        ]);

        $updateData = collect($validated)->only([
            'customs_channel', 'spjm_ticket', 'spjm_received_at', 'inspection_scheduled_at',
            'tps_location', 'old_seal_number', 'new_seal_number', 'trucking_vendor_name',
        ])->toArray();

        $updateData['spjm_received'] = $request->boolean('spjm_received') || !empty($validated['spjm_ticket']) || ($validated['customs_channel'] ?? '') === 'MERAH';
        $updateData['sppb_received'] = $request->boolean('sppb_received');
        $updateData['npd_received'] = $request->boolean('npd_received');
        $updateData['dnp_received'] = $request->boolean('dnp_received');
        $updateData['nhi_received'] = $request->boolean('nhi_received');

        if ($request->has('odoo_synced')) {
            $updateData['odoo_synced'] = $request->boolean('odoo_synced');
        }
        if ($request->has('physical_doc_archived')) {
            $updateData['physical_doc_archived'] = $request->boolean('physical_doc_archived');
        }
        if ($updateData['spjm_received'] && empty($shipment->spjm_received_at) && empty($updateData['spjm_received_at'])) {
            $updateData['spjm_received_at'] = now();
        }
        if (($updateData['customs_channel'] ?? '') === 'MERAH' && !in_array($shipment->status_tahap, ['GATE_OUT', 'DELIVERED', 'COMPLETED'], true)) {
            $updateData['status_tahap'] = 'INSPECTION_CUSTOMS';
        } elseif ($updateData['sppb_received'] && !in_array($shipment->status_tahap, ['GATE_OUT', 'DELIVERED', 'COMPLETED'], true)) {
            $updateData['status_tahap'] = 'SPPB_RELEASED';
        }

        $shipment->update($updateData);

        if ($request->hasFile('response_doc_file')) {
            $docType = $validated['response_doc_type'] ?? ($updateData['sppb_received'] ? 'SPPB' : 'SPJM');
            $this->workflowService->uploadDocument(
                $shipment,
                $docType,
                $request->file('response_doc_file'),
                "Dokumen respon pabean {$docType} diunggah oleh Tim Traffic."
            );
        }

        if (!empty($validated['customs_channel'])) {
            try {
                app(\App\Services\Shipment\WorkflowStepKpiService::class)->completeStep(
                    $shipment,
                    \App\Models\ShipmentStepLog::TRACK_DRAFTER,
                    'DRAFTER_09_CHANNEL_RESPONSE',
                    auth()->id() ? (string) auth()->id() : null,
                    "Respon penjaluran {$validated['customs_channel']} diterima."
                );
            } catch (\Throwable) {
            }
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'CUSTOMS_RESPONSE',
            'to_status' => $shipment->status_tahap,
            'actor_id' => auth()->id(),
            'note' => trim(sprintf(
                'Update respon pabean: Jalur %s, Tiket SPJM %s, Segel Baru %s.',
                $shipment->customs_channel ?? '-',
                $shipment->spjm_ticket ?? '-',
                $shipment->new_seal_number ?? '-'
            )),
            'created_at' => now(),
        ]);

        return back()->with('success', "Data respon kepabeanan & segel kontainer {$shipment->project_no} berhasil disimpan.");
    }

    /**
     * Pembaruan Data Pelacakan Pelayaran / Penerbangan & Jadwal Kedatangan (ETA / ATA)
     * Hak Akses: traffic.process | traffic.manage
     */
    public function updateTracking(string $id, Request $request)
    {
        Gate::authorize('traffic.process');

        $shipment = Shipment::findOrFail($id);

        $validated = $request->validate([
            'nama_kapal' => 'nullable|string|max:255',
            'voyage_no' => 'nullable|string|max:50',
            'shipping_vendor_id' => 'nullable|string|exists:shipping_vendors,id',
            'nomor_bl_awb' => 'nullable|string|max:50',
            'pelabuhan_muat' => 'nullable|string|max:50',
            'pelabuhan_bongkar' => 'nullable|string|max:50',
            'tps_location' => 'nullable|string|max:100',
            'eta_date' => 'nullable|date',
            'actual_arrival_date' => 'nullable|date',
            'catatan' => 'nullable|string|max:1000',
        ]);

        $shipment->update($validated);

        if (!empty($validated['actual_arrival_date'])) {
            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'VESSEL_ARRIVED',
                'to_status' => $shipment->status_tahap,
                'actor_id' => auth()->id(),
                'note' => sprintf(
                    'Konfirmasi kedatangan sarana pengangkut %s (Voy/Flight: %s) sandar/tiba pada %s di %s.',
                    $shipment->nama_kapal ?? '-',
                    $shipment->voyage_no ?? '-',
                    \Carbon\Carbon::parse($validated['actual_arrival_date'])->format('d/m/Y'),
                    $shipment->tps_location ?? 'Pelabuhan/Bandara'
                ),
                'created_at' => now(),
            ]);
        } else {
            ShipmentEvent::create([
                'shipment_id' => $shipment->id,
                'process_code' => 'ETA_UPDATED',
                'to_status' => $shipment->status_tahap,
                'actor_id' => auth()->id(),
                'note' => sprintf(
                    'Pembaruan jadwal tracking: %s (Voy/Flight: %s), ETA: %s, Terminal: %s.',
                    $shipment->nama_kapal ?? '-',
                    $shipment->voyage_no ?? '-',
                    $shipment->eta_date ? $shipment->eta_date->format('d/m/Y') : 'Menunggu jadwal',
                    $shipment->tps_location ?? '-'
                ),
                'created_at' => now(),
            ]);
        }

        try {
            app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), auth()->user());
        } catch (\Throwable) {
        }

        $namaPengangkut = $shipment->nama_kapal ?: ($shipment->is_air_freight ? 'Penerbangan' : 'Kapal');
        return back()->with('success', "Informasi tracking & jadwal kedatangan (ETA) sarana pengangkut [{$namaPengangkut}] berhasil disimpan.");
    }

    /**
     * Deteksi Otomatis Realtime Kedatangan (ETA & Status Sandar/Landed) via Free Open APIs
     * Hak Akses: traffic.process | traffic.manage
     */
    public function detectLiveArrival(string $id, LiveRadarTrackingService $radarService)
    {
        Gate::authorize('traffic.process');

        $shipment = Shipment::with('shippingVendor')->findOrFail($id);

        $result = $radarService->detectArrival($shipment);

        try {
            app(\App\Services\Todo\DailyRoleTodoService::class)->syncHighEtaAlertsToTodos(now(), auth()->user());
        } catch (\Throwable) {
        }

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json([
                'success' => true,
                'message' => 'Status kedatangan realtime berhasil dideteksi via ' . ($result['source'] ?? 'Radar API'),
                'data' => $result,
            ]);
        }

        return back()->with('success', $result['explanation'] ?? 'Data kedatangan realtime berhasil diperbarui.');
    }

    /**
     * Upload Multi-Foto Pengecekan Fisik SPJM, Pembongkaran, Segel Kembali, atau Stuffing Ekspor
     * Hak Akses: traffic.behandle | traffic.process | traffic.manage
     */
    public function uploadInspectionPhotos(string $id, Request $request)
    {
        $user = auth()->user();
        if (!$user || !$user->hasAnyPermission(['traffic.behandle', 'traffic.process', 'traffic.manage'])) {
            abort(403, 'Anda tidak memiliki izin untuk mengunggah foto pemeriksaan fisik (Behandle).');
        }

        $shipment = Shipment::findOrFail($id);
        $allowedStages = array_merge(
            array_keys(InspectionPhoto::IMPORT_STAGES),
            array_keys(InspectionPhoto::EXPORT_STAGES)
        );

        $validated = $request->validate([
            'stage' => 'required|string|in:' . implode(',', $allowedStages),
            'old_seal_number' => 'nullable|string|max:100',
            'seal_number' => 'nullable|string|max:100',
            'caption' => 'nullable|string|max:500',
            'photos' => 'required|array|min:1',
            'photos.*' => 'required|file|mimes:jpg,jpeg,png,webp,pdf|max:10240',
        ]);

        $flowType = array_key_exists($validated['stage'], InspectionPhoto::EXPORT_STAGES) ? 'EXPORT' : 'IMPORT';
        $uploadedCount = 0;

        foreach ($request->file('photos') as $file) {
            $filename = time() . '_' . uniqid() . '_' . preg_replace('/[^A-Za-z0-9._-]/', '_', $file->getClientOriginalName());
            $path = $file->storeAs("shipments/{$shipment->id}/inspection_photos/{$validated['stage']}", $filename, 'private');

            InspectionPhoto::create([
                'shipment_id' => $shipment->id,
                'flow_type' => $flowType,
                'stage' => $validated['stage'],
                'file_path' => $path,
                'file_name' => $file->getClientOriginalName(),
                'file_size_kb' => (int) ceil(($file->getSize() ?: 1024) / 1024),
                'mime_type' => $file->getClientMimeType(),
                'seal_number' => ($validated['seal_number'] ?? null) ?: $shipment->new_seal_number,
                'caption' => $validated['caption'] ?? null,
                'taken_at' => now(),
                'uploaded_by' => auth()->id(),
            ]);
            $uploadedCount++;
        }

        // Sinkronkan segel & jadwal pemeriksaan pada shipment
        $shipmentUpdates = [];
        if (!empty($validated['old_seal_number'])) {
            $shipmentUpdates['old_seal_number'] = $validated['old_seal_number'];
        }
        if (!empty($validated['seal_number'])) {
            $shipmentUpdates['new_seal_number'] = $validated['seal_number'];
        }
        if (in_array($validated['stage'], ['UNLOADING', 'GOODS_INSPECTION', 'STUFFING_PROCESS'], true) && !$shipment->inspection_scheduled_at) {
            $shipmentUpdates['inspection_scheduled_at'] = now();
        }
        if (!empty($shipmentUpdates)) {
            $shipment->update($shipmentUpdates);
        }

        $stageLabel = InspectionPhoto::IMPORT_STAGES[$validated['stage']]
            ?? InspectionPhoto::EXPORT_STAGES[$validated['stage']]
            ?? $validated['stage'];

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'INSPECTION_PHOTO',
            'to_status' => $validated['stage'],
            'actor_id' => auth()->id(),
            'note' => "Unggah {$uploadedCount} foto tahap [{$stageLabel}]" . (!empty($validated['seal_number']) ? " · Segel Baru: {$validated['seal_number']}" : ''),
            'created_at' => now(),
        ]);

        $message = "{$uploadedCount} dokumentasi foto [{$stageLabel}] berhasil disimpan.";

        if ($request->expectsJson() || $request->ajax()) {
            return response()->json([
                'success' => true,
                'uploaded_count' => $uploadedCount,
                'stage' => $validated['stage'],
                'message' => $message,
            ]);
        }

        return back()->with('success', $message);
    }

    /**
     * Tampilkan Foto Pemeriksaan Fisik secara aman dari disk private (fallback legacy public).
     */
    public function showInspectionPhoto(string $id, string $photoId)
    {
        $photo = InspectionPhoto::where('shipment_id', $id)->findOrFail($photoId);
        if (!$photo->file_path) {
            abort(404, 'Foto pemeriksaan tidak ditemukan.');
        }

        $diskName = Storage::disk('private')->exists($photo->file_path)
            ? 'private'
            : (Storage::disk('public')->exists($photo->file_path) ? 'public' : null);

        if (!$diskName) {
            abort(404, 'Berkas foto pemeriksaan tidak ditemukan di storage.');
        }

        $disk = Storage::disk($diskName);
        $fullPath = $disk->path($photo->file_path);
        $rawName = $photo->file_name ?? basename($photo->file_path);
        $safeName = preg_replace('/[\r\n"\\\\]+/', '_', basename((string) $rawName)) ?: 'foto-lapangan.jpg';
        $detectedMime = strtolower((string) ($disk->mimeType($photo->file_path) ?: ''));
        $allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

        if (!in_array($detectedMime, $allowedImageMimes, true)) {
            return response()->download($fullPath, $safeName, [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $detectedMime,
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Tampilkan file Bukti Serah Terima (POD) secara aman untuk modul Traffic.
     */
    public function showPodFile(string $id)
    {
        $shipment = Shipment::with('documents')->findOrFail($id);
        $podDoc = $shipment->documents->firstWhere('jenis_dokumen', 'POD_SURAT_JALAN');
        $path = $podDoc?->file_path ?: ($shipment->pod_file_path ?? null);

        if (!$path) {
            abort(404, 'Berkas foto/dokumen POD tidak ditemukan.');
        }

        $diskName = Storage::disk('private')->exists($path)
            ? 'private'
            : (Storage::disk('public')->exists($path) ? 'public' : null);

        if (!$diskName) {
            abort(404, 'Berkas POD tidak ditemukan di storage.');
        }

        $disk = Storage::disk($diskName);
        $fullPath = $disk->path($path);
        $detectedMime = strtolower((string) ($disk->mimeType($path) ?: 'application/octet-stream'));
        $fileName = $podDoc?->nama_file ?: basename($path);
        $safeName = preg_replace('/[\r\n"\\\\]+/', '_', basename((string) $fileName)) ?: 'pod-file';
        $safeInlineMimes = ['application/pdf', 'image/jpeg', 'image/png', 'image/webp', 'image/gif'];

        if (!in_array($detectedMime, $safeInlineMimes, true)) {
            return response()->download($fullPath, $safeName, [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $detectedMime,
            'Content-Disposition' => 'inline; filename="' . $safeName . '"',
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Hapus Foto Pemeriksaan Fisik
     */
    public function deleteInspectionPhoto(string $id, string $photoId)
    {
        Gate::authorize('traffic.process');

        $photo = InspectionPhoto::where('shipment_id', $id)->findOrFail($photoId);
        if ($photo->file_path) {
            foreach (['private', 'public'] as $diskName) {
                if (Storage::disk($diskName)->exists($photo->file_path)) {
                    Storage::disk($diskName)->delete($photo->file_path);
                }
            }
        }
        $photo->delete();

        return back()->with('success', 'Foto dokumentasi pemeriksaan berhasil dihapus.');
    }

    /**
     * Catat Biaya Operasional Pelabuhan (DO, Extend DO 1..3, Refund, BHDL, STG, TKC, LOLO, Trucking)
     */
    public function storeOperationCost(string $id, Request $request)
    {
        Gate::authorize('traffic.process');

        $shipment = Shipment::findOrFail($id);

        $validated = $request->validate([
            'cost_category' => 'required|string|in:' . implode(',', array_keys(ShipmentOperationCost::CATEGORIES)),
            'vendor_name' => 'nullable|string|max:150',
            'invoice_number' => 'nullable|string|max:100',
            'amount' => 'required|numeric|min:0',
            'cost_date' => 'nullable|date',
            'status' => 'nullable|in:PLANNED,PAID,REIMBURSED',
            'notes' => 'nullable|string|max:500',
        ]);

        ShipmentOperationCost::create([
            'shipment_id' => $shipment->id,
            'cost_category' => $validated['cost_category'],
            'vendor_name' => $validated['vendor_name'] ?? null,
            'invoice_number' => $validated['invoice_number'] ?? null,
            'amount' => $validated['amount'],
            'status' => $validated['status'] ?? 'PAID',
            'cost_date' => $validated['cost_date'] ?? now()->toDateString(),
            'notes' => $validated['notes'] ?? null,
            'created_by' => auth()->id(),
        ]);

        return back()->with('success', 'Biaya operasional [' . (ShipmentOperationCost::CATEGORIES[$validated['cost_category']] ?? $validated['cost_category']) . '] berhasil dicatat.');
    }

    /**
     * Ajukan Request Biaya / Pengeluaran Operasional dari Tim Traffic ke Finance.
     * Mencatat ExpenseRequest (PENDING), email notifikasi ke Finance, ErpNotification, ShipmentEvent, & AuditLog.
     */
    public function storeExpenseRequest(string $id, Request $request, EmailCenterService $emailCenter)
    {
        if (!Gate::any(['traffic.process', 'traffic.manage', 'traffic.gateout'])) {
            abort(403, 'Anda tidak memiliki hak akses untuk mengajukan biaya Traffic ke Finance.');
        }

        $validated = $request->validate([
            'category' => 'required|string|max:40',
            'description' => 'required|string|max:255',
            'amount_idr' => 'required|numeric|min:1',
            'payee_name' => 'nullable|string|max:160',
            'payee_account' => 'nullable|string|max:255',
            'attachment' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'cc_emails' => 'nullable|string|max:2000',
        ]);

        $shipment = Shipment::with(['client'])->findOrFail($id);

        $attachmentPath = null;
        $attachmentName = null;
        $attachmentMime = null;
        if ($request->hasFile('attachment')) {
            $file = $request->file('attachment');
            $attachmentPath = $file->store('expense_requests', 'private');
            $attachmentName = $file->getClientOriginalName();
            $attachmentMime = $file->getClientMimeType();
        }

        $category = strtoupper(trim($validated['category']));
        $exp = ExpenseRequest::create([
            'request_no' => ExpenseRequest::generateRequestNo(),
            'shipment_id' => $shipment->id,
            'requester_division' => 'TRAFFIC',
            'category' => $category,
            'description' => trim($validated['description']),
            'amount_idr' => (float) $validated['amount_idr'],
            'payee_name' => $validated['payee_name'] ?? null,
            'payee_account' => $validated['payee_account'] ?? null,
            'attachment_path' => $attachmentPath,
            'status' => 'PENDING',
            'requested_by_user_id' => $request->user()?->id,
        ]);

        $storedAttachments = [];
        if ($attachmentPath && Storage::disk('private')->exists($attachmentPath)) {
            $storedAttachments[] = [
                'disk' => 'private',
                'path' => $attachmentPath,
                'filename' => $attachmentName ?: ('Lampiran_Traffic_' . $exp->request_no . '.pdf'),
                'mime_type' => $attachmentMime ?: 'application/pdf',
            ];
        }

        $trafficAccount = EmailAccount::where('code', 'traffic')->where('is_active', true)->first();
        $financeEmail = EmailAccount::where('code', 'finance')->where('is_active', true)->value('email_address');
        $ccList = $emailCenter->normalizeEmailList($validated['cc_emails'] ?? '');

        $emailSent = false;
        $emailError = null;
        $hasEmailChannel = (bool) ($trafficAccount && $financeEmail);

        if ($hasEmailChannel) {
            try {
                $bodyHtml = '<p>Yth. <strong>Tim Finance</strong>,</p>'
                    . '<p>Tim <strong>Traffic &amp; Lapangan</strong> mengajukan permohonan pencairan biaya operasional untuk proyek <strong>' . e($shipment->project_no ?? $shipment->shipment_number) . '</strong> (B/L: <strong>' . e($shipment->nomor_bl_awb ?? $shipment->bl_number ?? '-') . '</strong>):</p>'
                    . '<ul><li><strong>No. Request:</strong> ' . e($exp->request_no) . '</li>'
                    . '<li><strong>Kategori:</strong> ' . e($exp->category) . '</li>'
                    . '<li><strong>Uraian:</strong> ' . e($exp->description) . '</li>'
                    . '<li><strong>Nominal:</strong> Rp ' . number_format((float) $exp->amount_idr, 0, ',', '.') . '</li>'
                    . (!empty($exp->payee_name) ? '<li><strong>Vendor / Penerima:</strong> ' . e($exp->payee_name) . '</li>' : '')
                    . (!empty($exp->payee_account) ? '<li><strong>Rekening Tujuan:</strong> ' . e($exp->payee_account) . '</li>' : '')
                    . '</ul>'
                    . '<p><a href="' . e(route('finance.approvals')) . '" style="display:inline-block;background:#0284c7;color:#fff;padding:10px 18px;border-radius:8px;text-decoration:none;font-weight:bold;">Buka Pusat Approval Finance</a></p>';

                $emailCenter->compose($request->user(), $trafficAccount, [
                    'to' => [$financeEmail],
                    'cc' => $ccList,
                    'subject' => "[Pengajuan Biaya Traffic] " . ($shipment->project_no ?? $shipment->shipment_number) . " - {$exp->request_no} ({$exp->category})",
                    'body_html' => $bodyHtml,
                    'shipment_id' => $shipment->id,
                    'append_signature' => true,
                    'stored_attachments' => $storedAttachments,
                ]);
                $emailSent = true;
            } catch (\Throwable $e) {
                $emailError = $e->getMessage();
                Log::warning('Traffic expense request email fallback: ' . $emailError);
            }
        }

        try {
            $financeUsers = User::where('is_active', true)
                ->whereHas('roles', fn ($q) => $q->whereIn('code', ['R-FIN', 'R-DIR', 'R-SA']))
                ->pluck('id');

            foreach ($financeUsers as $uid) {
                ErpNotification::create([
                    'user_id' => $uid,
                    'kind' => 'TRAFFIC_EXPENSE_REQUESTED',
                    'channel' => 'ERP_PORTAL',
                    'shipment_id' => $shipment->id,
                    'title' => "Req Biaya Traffic {$exp->request_no} (" . ($shipment->project_no ?? '-') . ')',
                    'body' => "{$exp->category}: {$exp->description} sebesar Rp " . number_format((float) $exp->amount_idr, 0, ',', '.') . '. Menunggu approval & pencairan Finance.',
                ]);
            }
        } catch (\Throwable) {
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'TRAFFIC_EXPENSE_REQUESTED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'TRAFFIC_SPPB',
            'actor_id' => $request->user()?->id,
            'note' => "Pengajuan biaya Traffic {$exp->request_no} ({$exp->category}) sebesar Rp " . number_format((float) $exp->amount_idr, 0, ',', '.') . " ke Finance: {$exp->description}."
                . ($emailError ? " [EMAIL GAGAL: {$emailError}]" : ''),
            'created_at' => now(),
        ]);

        AuditLog::record('TRAFFIC_EXPENSE_REQUESTED', 'ExpenseRequest', $exp->id, null, [
            'shipment_id' => $shipment->id,
            'request_no' => $exp->request_no,
            'category' => $exp->category,
            'amount_idr' => (float) $exp->amount_idr,
            'payee_name' => $exp->payee_name,
        ]);

        $amountFormatted = 'Rp ' . number_format((float) $exp->amount_idr, 0, ',', '.');
        if ($hasEmailChannel && !$emailSent) {
            return back()->with('warning', "Pengajuan biaya {$exp->request_no} ({$amountFormatted}) tercatat ke antrian Finance, NAMUN email notifikasi ke {$financeEmail} gagal dikirim ({$emailError}).");
        }

        return back()->with('success', "Pengajuan biaya {$exp->request_no} ({$amountFormatted}) berhasil dikirim ke Finance" . ($emailSent ? " (notifikasi email terkirim ke {$financeEmail})." : ' dan tercatat di Pusat Approval Keuangan.'));
    }
}

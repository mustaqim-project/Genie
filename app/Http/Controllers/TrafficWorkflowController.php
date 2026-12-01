<?php

namespace App\Http\Controllers;

use App\Models\InspectionPhoto;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShipmentOperationCost;
use App\Services\Shipment\ShipmentWorkflowService;
use App\Services\Tracking\LiveRadarTrackingService;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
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
            new Middleware('permission:traffic.view|traffic.behandle|traffic.process|traffic.manage|document.view', only: ['showInspectionPhoto']),
            new Middleware('permission:traffic.behandle|traffic.process|traffic.manage', only: ['recordInspection', 'uploadInspectionPhotos', 'behandle']),
            new Middleware('permission:traffic.process|traffic.manage', only: ['updateCustomsStatus', 'updateCustomsResponses', 'updateTracking', 'detectLiveArrival', 'storeOperationCost', 'deliverPod', 'deleteInspectionPhoto']),
            new Middleware('permission:traffic.gateout|traffic.manage', only: ['gateOut']),
            new Middleware('permission:traffic.manage', except: ['index', 'show', 'showInspectionPhoto', 'recordInspection', 'uploadInspectionPhotos', 'behandle', 'updateCustomsStatus', 'updateCustomsResponses', 'updateTracking', 'detectLiveArrival', 'storeOperationCost', 'deliverPod', 'deleteInspectionPhoto', 'gateOut']),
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

        $query = Shipment::with(['client', 'ceisaDocument', 'shippingVendor', 'inspectionPhotos', 'operationCosts'])
            ->where(function ($q) {
                $q->whereIn('status_tahap', [
                    'DO_RELEASED',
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
                ])->orWhere(function ($exp) {
                    $exp->where('jenis_layanan', 'EKSPORT_BC30')
                        ->whereIn('status_tahap', ['CEISA_SUBMITTED', 'BILLING_ISSUED']);
                });
            });

        if ($request->filled('channel')) {
            $query->where('customs_channel', $request->channel);
        }

        $shipments = $query->latest()->paginate(10);
        $shippingVendors = \App\Models\ShippingVendor::where('is_active', true)
            ->orderByRaw("CASE WHEN vendor_type = 'TRUCKING' THEN 0 ELSE 1 END")
            ->orderBy('name')
            ->get();
        $truckingVendors = $shippingVendors->where('vendor_type', \App\Models\ShippingVendor::TYPE_TRUCKING)->values();
        if ($truckingVendors->isEmpty()) {
            $truckingVendors = $shippingVendors;
        }

        return view('core.traffic_index', compact('shipments', 'shippingVendors', 'truckingVendors'));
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
            'surat_jalan_number' => 'required|string|max:100',
            'gate_out_at' => 'nullable|date',
            'trucking_vendor_name' => 'nullable|string|max:150',
            'destination_address' => 'nullable|string|max:255',
            'trucking_cost' => 'nullable|numeric|min:0',
        ]);

        $shipment = Shipment::findOrFail($id);

        if (!$shipment->do_is_released) {
            return back()->with('error', 'DO belum dirilis! Kontainer tidak dapat keluar sebelum DO sah dari pelayaran.');
        }

        $explicitGateOutAt = !empty($validated['gate_out_at'])
            ? \Carbon\Carbon::parse($validated['gate_out_at'])
            : null;

        $extraData = [
            'truck_plate_number' => $validated['truck_plate_number'],
            'driver_name' => $validated['driver_name'],
            'surat_jalan_number' => $validated['surat_jalan_number'],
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

        return back()->with('success', "Kontainer berhasil Gate Out menuju gudang tujuan dengan armada [{$validated['truck_plate_number']}] supir [{$validated['driver_name']}].");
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
            $podPath = $request->file('pod_file')->store("shipments/{$shipment->shipment_number}/pod", 'private');
        }

        $this->workflowService->advanceTraffic($shipment, 'DELIVERED', [
            'receiver_name' => $request->receiver_name,
            'pod_file_path' => $podPath,
            'delivered_at' => now(),
        ]);

        // Otomatis terbitkan draf Invoice Penagihan Klien (P19) ke Finance
        $invoice = $this->workflowService->generateClientInvoice($shipment);

        return back()->with('success', "Shipment berhasil diserahterimakan (DELIVERED) ke [{$request->receiver_name}]. Invoice Penagihan Klien [{$invoice->invoice_number}] otomatis terbit di modul Finance.");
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
                    \Carbon\Carbon::parse($validated['actual_arrival_date'])->format('d/m/Y H:i'),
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
                    $shipment->eta_date ? $shipment->eta_date->format('d/m/Y H:i') : 'Menunggu jadwal',
                    $shipment->tps_location ?? '-'
                ),
                'created_at' => now(),
            ]);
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
        $mime = $photo->mime_type ?: ($disk->mimeType($photo->file_path) ?: 'image/jpeg');

        return response()->file($fullPath, [
            'Content-Type' => $mime,
            'Content-Disposition' => 'inline; filename="' . addslashes($photo->file_name ?? basename($photo->file_path)) . '"',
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
}

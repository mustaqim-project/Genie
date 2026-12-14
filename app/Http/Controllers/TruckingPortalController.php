<?php

namespace App\Http\Controllers;

use App\Models\ShipmentDocument;
use App\Models\ShipmentEvent;
use App\Models\TruckingPortalToken;
use Illuminate\Http\Request;

class TruckingPortalController extends Controller
{
    public function show(string $token)
    {
        $portal = TruckingPortalToken::with(['shipment.client', 'vendor'])->where('token', $token)->firstOrFail();

        if ($portal->expires_at && $portal->expires_at->isPast()) {
            abort(403, 'Tautan Portal Trucking Vendor telah kedaluwarsa.');
        }

        if (!$portal->shipment || $portal->shipment->closed_at !== null || in_array((string) $portal->shipment->status_tahap, ['CLOSED', 'COMPLETED', 'INVOICED_P19'], true)) {
            abort(403, 'Proyek pengapalan sudah ditutup atau selesai sehingga Portal Trucking tidak lagi aktif.');
        }

        return view('portal.trucking_portal', compact('portal'));
    }

    public function submit(string $token, Request $request)
    {
        $portal = TruckingPortalToken::with('shipment')->where('token', $token)->firstOrFail();

        if ($portal->expires_at && $portal->expires_at->isPast()) {
            return back()->with('error', 'Tautan Portal Trucking Vendor telah kedaluwarsa.');
        }

        $validated = $request->validate([
            'driver_name' => 'required|string|max:120',
            'driver_phone' => 'required|string|max:40',
            'truck_plate_number' => 'required|string|max:40',
            'event_type' => 'nullable|in:DISPATCH,GATE_IN,GATE_OUT,POD_DELIVERED',
            'operational_notes' => 'nullable|string|max:500',
            'surat_jalan_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'lolo_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'pod_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
        ]);

        $shipment = $portal->shipment;
        if (!$shipment || $shipment->closed_at !== null || in_array((string) $shipment->status_tahap, ['CLOSED', 'COMPLETED', 'INVOICED_P19'], true)) {
            return back()->with('error', 'Proyek pengapalan sudah ditutup dan tidak dapat diubah melalui Portal Trucking.');
        }

        $eventType = $validated['event_type'] ?? 'DISPATCH';
        if ((string) $shipment->status_tahap === 'DELIVERED_POD' && $eventType !== 'POD_DELIVERED') {
            return back()->with('error', 'Shipment sudah berstatus DELIVERED_POD dan tidak dapat diturunkan kembali.');
        }
        if (in_array($eventType, ['GATE_OUT', 'POD_DELIVERED'], true) && !$shipment->do_is_released && empty($shipment->nomor_do)) {
            return back()->with('error', 'Tidak dapat merekam GATE_OUT / POD_DELIVERED sebelum Delivery Order (DO) resmi dirilis.');
        }

        $sjPath = $request->hasFile('surat_jalan_file')
            ? $request->file('surat_jalan_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->surat_jalan_path;
        $invPath = $request->hasFile('invoice_file')
            ? $request->file('invoice_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->invoice_path;
        $loloPath = $request->hasFile('lolo_file')
            ? $request->file('lolo_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->lolo_path;
        $podPath = $request->hasFile('pod_file')
            ? $request->file('pod_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : null;

        $portal->update([
            'driver_name' => $validated['driver_name'],
            'driver_phone' => $validated['driver_phone'],
            'truck_plate_number' => strtoupper($validated['truck_plate_number']),
            'surat_jalan_path' => $sjPath,
            'invoice_path' => $invPath,
            'lolo_path' => $loloPath,
            'submitted_at' => now(),
        ]);

        $oldStatus = $shipment->status_tahap;
        $shipUpdates = [
            'trucking_vendor_name' => $portal->vendor_name ?: $shipment->trucking_vendor_name,
            'driver_name' => $validated['driver_name'],
            'driver_phone' => $validated['driver_phone'],
            'truck_plate_number' => strtoupper($validated['truck_plate_number']),
        ];
        if ($eventType === 'GATE_OUT') {
            $shipUpdates['gate_out_at'] = $shipment->gate_out_at ?? now();
            $shipUpdates['status_tahap'] = 'GATE_OUT';
        } elseif ($eventType === 'POD_DELIVERED') {
            $shipUpdates['pod_signed_at'] = now();
            $shipUpdates['status_tahap'] = 'DELIVERED_POD';
        }
        $shipment->update($shipUpdates);

        foreach (['surat_jalan_file' => 'SURAT_JALAN_VENDOR', 'invoice_file' => 'INVOICE_TRUCKING', 'lolo_file' => 'BUKTI_LOLO', 'pod_file' => 'POD_SURAT_JALAN'] as $field => $docType) {
            if ($request->hasFile($field)) {
                $origName = preg_replace('/[^A-Za-z0-9._\- ]/', '_', basename((string) $request->file($field)->getClientOriginalName())) ?: $docType;
                ShipmentDocument::create([
                    'shipment_id' => $shipment->id,
                    'jenis_dokumen' => $docType,
                    'nama_file' => $origName,
                    'file_path' => match ($field) {
                        'surat_jalan_file' => $sjPath,
                        'invoice_file' => $invPath,
                        'pod_file' => $podPath,
                        default => $loloPath,
                    },
                    'status' => 'UPLOADED',
                    'catatan' => 'Diunggah Vendor Trucking via Portal (' . ($portal->vendor_name ?? 'Trucking') . ')',
                ]);
            }
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'TRUCKING_PORTAL_' . $eventType,
            'from_status' => $oldStatus,
            'to_status' => $shipUpdates['status_tahap'] ?? ($oldStatus ?? 'TRAFFIC_SPPB'),
            'actor_id' => null,
            'note' => "Vendor Trucking [{$eventType}] Driver: {$validated['driver_name']} ({$validated['driver_phone']}) • Nopol: " . strtoupper($validated['truck_plate_number']) . (!empty($validated['operational_notes']) ? " | {$validated['operational_notes']}" : ''),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Data driver, no. polisi, dan dokumen (SJ/Invoice/LOLO) berhasil dikirim & disinkronkan ke Client Tracking.');
    }
}

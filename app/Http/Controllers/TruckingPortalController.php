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
        $eventType = $validated['event_type'] ?? 'DISPATCH';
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

        $shipUpdates = [
            'trucking_vendor_name' => $portal->vendor_name ?: $shipment->trucking_vendor_name,
            'driver_name' => $validated['driver_name'],
            'driver_phone' => $validated['driver_phone'],
            'truck_plate_number' => strtoupper($validated['truck_plate_number']),
        ];
        if ($eventType === 'GATE_OUT' && $shipment->do_is_released) {
            $shipUpdates['gate_out_at'] = $shipment->gate_out_at ?? now();
            $shipUpdates['status_tahap'] = 'GATE_OUT';
        } elseif ($eventType === 'POD_DELIVERED') {
            $shipUpdates['pod_signed_at'] = now();
            $shipUpdates['status_tahap'] = 'DELIVERED_POD';
        }
        $shipment->update($shipUpdates);

        foreach (['surat_jalan_file' => 'SURAT_JALAN_VENDOR', 'invoice_file' => 'INVOICE_TRUCKING', 'lolo_file' => 'BUKTI_LOLO', 'pod_file' => 'POD_TRUCKING'] as $field => $docType) {
            if ($request->hasFile($field)) {
                ShipmentDocument::create([
                    'shipment_id' => $shipment->id,
                    'jenis_dokumen' => $docType,
                    'nama_file' => $request->file($field)->getClientOriginalName(),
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
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipUpdates['status_tahap'] ?? ($shipment->status_tahap ?? 'TRAFFIC_SPPB'),
            'actor_id' => null,
            'note' => "Vendor Trucking [{$eventType}] Driver: {$validated['driver_name']} ({$validated['driver_phone']}) • Nopol: " . strtoupper($validated['truck_plate_number']) . (!empty($validated['operational_notes']) ? " | {$validated['operational_notes']}" : ''),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Data driver, no. polisi, dan dokumen (SJ/Invoice/LOLO) berhasil dikirim & disinkronkan ke Client Tracking.');
    }
}

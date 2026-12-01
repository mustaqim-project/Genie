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
            'surat_jalan_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'invoice_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
            'lolo_file' => 'nullable|file|mimes:pdf,jpg,jpeg,png|max:15360',
        ]);

        $shipment = $portal->shipment;
        $sjPath = $request->hasFile('surat_jalan_file')
            ? $request->file('surat_jalan_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->surat_jalan_path;
        $invPath = $request->hasFile('invoice_file')
            ? $request->file('invoice_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->invoice_path;
        $loloPath = $request->hasFile('lolo_file')
            ? $request->file('lolo_file')->store("shipments/{$shipment->id}/trucking_portal", 'private')
            : $portal->lolo_path;

        $portal->update([
            'driver_name' => $validated['driver_name'],
            'driver_phone' => $validated['driver_phone'],
            'truck_plate_number' => strtoupper($validated['truck_plate_number']),
            'surat_jalan_path' => $sjPath,
            'invoice_path' => $invPath,
            'lolo_path' => $loloPath,
            'submitted_at' => now(),
        ]);

        // Sinkronisasi langsung ke Shipment agar muncul otomatis di Client Portal Tracking!
        $shipment->update([
            'trucking_vendor_name' => $portal->vendor_name ?: $shipment->trucking_vendor_name,
            'driver_name' => $validated['driver_name'],
            'driver_phone' => $validated['driver_phone'],
            'truck_plate_number' => strtoupper($validated['truck_plate_number']),
        ]);

        foreach (['surat_jalan_file' => 'SURAT_JALAN_VENDOR', 'invoice_file' => 'INVOICE_TRUCKING', 'lolo_file' => 'BUKTI_LOLO'] as $field => $docType) {
            if ($request->hasFile($field)) {
                ShipmentDocument::create([
                    'shipment_id' => $shipment->id,
                    'jenis_dokumen' => $docType,
                    'nama_file' => $request->file($field)->getClientOriginalName(),
                    'file_path' => match ($field) {
                        'surat_jalan_file' => $sjPath,
                        'invoice_file' => $invPath,
                        default => $loloPath,
                    },
                    'status' => 'UPLOADED',
                    'catatan' => 'Diunggah Vendor Trucking via Portal (' . ($portal->vendor_name ?? 'Trucking') . ')',
                ]);
            }
        }

        ShipmentEvent::create([
            'shipment_id' => $shipment->id,
            'process_code' => 'TRUCKING_PORTAL_SUBMITTED',
            'from_status' => $shipment->status_tahap,
            'to_status' => $shipment->status_tahap ?? 'TRAFFIC_SPPB',
            'actor_id' => null,
            'note' => "Vendor Trucking update Driver: {$validated['driver_name']} ({$validated['driver_phone']}) • Nopol: " . strtoupper($validated['truck_plate_number']),
            'created_at' => now(),
        ]);

        return back()->with('success', 'Data driver, no. polisi, dan dokumen (SJ/Invoice/LOLO) berhasil dikirim & disinkronkan ke Client Tracking.');
    }
}

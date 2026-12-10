<?php

namespace App\Http\Controllers;

use App\Models\ExpenseRequest;
use App\Models\MessengerTask;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\ShippingVendor;
use App\Models\SuratTugasPengeluaran;
use App\Models\TruckingPortalToken;
use App\Models\User;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class TrafficOpsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:traffic.view', only: ['index', 'printSuratTugas']),
            new Middleware('permission:traffic.process|traffic.manage', except: ['index', 'printSuratTugas']),
        ];
    }

    public function index()
    {
        $shipments = Shipment::with(['client', 'ceisaDocument'])->whereNull('closed_at')->latest()->take(50)->get();
        $suratList = SuratTugasPengeluaran::with('shipment')->latest()->take(30)->get();
        $truckingTokens = TruckingPortalToken::with(['shipment', 'vendor'])->latest()->take(30)->get();
        $truckingVendors = ShippingVendor::where('is_active', true)->orderBy('name')->get();
        $messengerTasks = MessengerTask::with('shipment')->latest()->take(40)->get();
        $expenseRequests = ExpenseRequest::with('shipment')->where('requester_division', 'TRAFFIC')->latest()->take(25)->get();
        $staffUsers = User::orderBy('name')->get(['id', 'name']);

        return view('core.traffic_ops', compact(
            'shipments',
            'suratList',
            'truckingTokens',
            'truckingVendors',
            'messengerTasks',
            'expenseRequests',
            'staffUsers'
        ));
    }

    public function storeSuratTugas(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'required|uuid|exists:shipments,id',
            'container_no' => 'nullable|string|max:120',
            'bl_number' => 'nullable|string|max:120',
            'aju_number' => 'nullable|string|max:120',
            'client_name' => 'nullable|string|max:160',
            'transport_mode' => 'required|in:SEA,AIR',
            'vessel_flight_name' => 'nullable|string|max:160',
            'cargo_type' => 'required|in:FCL,LCL',
            'tonnage_kg' => 'nullable|numeric|min:0',
            'volume_cbm' => 'nullable|numeric|min:0',
            'warehouse_name' => 'nullable|string|max:160',
            'notes' => 'nullable|string|max:1000',
        ]);

        $shipment = Shipment::with(['client', 'ceisaDocument'])->findOrFail($validated['shipment_id']);

        $surat = SuratTugasPengeluaran::create([
            'shipment_id' => $shipment->id,
            'surat_no' => SuratTugasPengeluaran::generateNo(),
            'container_no' => $validated['container_no'] ?? $shipment->nomor_kontainer,
            'bl_number' => $validated['bl_number'] ?? $shipment->nomor_bl_awb,
            'aju_number' => $validated['aju_number'] ?? $shipment->ceisaDocument?->nomor_aju,
            'client_name' => $validated['client_name'] ?? ($shipment->client?->nama_perusahaan ?? $shipment->client?->name),
            'transport_mode' => $validated['transport_mode'],
            'vessel_flight_name' => $validated['vessel_flight_name'] ?? $shipment->nama_kapal,
            'cargo_type' => $validated['cargo_type'],
            'tonnage_kg' => $validated['tonnage_kg'] ?? $shipment->total_bruto,
            'volume_cbm' => $validated['volume_cbm'] ?? null,
            'warehouse_name' => $validated['warehouse_name'] ?? $shipment->tps_location,
            'notes' => $validated['notes'] ?? null,
            'created_by_user_id' => $request->user()?->id,
        ]);

        return back()->with('success', "Surat Tugas Pengeluaran Barang {$surat->surat_no} berhasil dibuat.");
    }

    public function printSuratTugas(string $suratId, Request $request)
    {
        $surat = SuratTugasPengeluaran::with(['shipment.client', 'shipment.shippingVendor'])->findOrFail($suratId);
        if ($request->boolean('download')) {
            $pdf = Pdf::loadView('pdf.surat_tugas_pengeluaran', [
                'surat' => $surat,
                'isPdf' => true,
            ])->setPaper('a4', 'portrait');
            $safeNo = trim((string) preg_replace('/[^A-Za-z0-9\-_]+/', '-', (string) ($surat->surat_no ?: $surat->id)), '-') ?: 'ST';
            return $pdf->download("SURAT-TUGAS-PENGELUARAN-{$safeNo}.pdf");
        }
        return view('pdf.surat_tugas_pengeluaran', compact('surat'));
    }

    public function generateTruckingPortal(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'required|uuid|exists:shipments,id',
            'vendor_id' => 'nullable|uuid|exists:shipping_vendors,id',
            'vendor_name' => 'nullable|string|max:160',
            'valid_days' => 'nullable|integer|min:1|max:90',
        ]);

        $vendor = !empty($validated['vendor_id']) ? ShippingVendor::find($validated['vendor_id']) : null;
        $token = Str::random(40);
        $record = TruckingPortalToken::create([
            'shipment_id' => $validated['shipment_id'],
            'vendor_id' => $vendor?->id,
            'vendor_name' => $validated['vendor_name'] ?: ($vendor?->name ?? 'Vendor Trucking'),
            'token' => $token,
            'expires_at' => now()->addDays((int) ($validated['valid_days'] ?? 14)),
        ]);

        $url = route('trucking.portal.show', $record->token);
        return back()->with('success', "Link Portal Vendor Trucking berhasil dibuat: {$url}");
    }

    public function storeMessengerTask(Request $request)
    {
        $validated = $request->validate([
            'shipment_id' => 'nullable|uuid|exists:shipments,id',
            'messenger_user_id' => 'nullable|uuid|exists:users,id',
            'messenger_name' => 'nullable|string|max:120',
            'task_type' => 'required|in:KIRIM,AMBIL',
            'destination' => 'required|string|max:255',
            'document_item' => 'required|string|max:255',
            'notes' => 'nullable|string|max:500',
        ]);

        $assigneeName = $validated['messenger_name'] ?? '';
        if (!empty($validated['messenger_user_id'])) {
            $u = User::find($validated['messenger_user_id']);
            if ($u) {
                $assigneeName = $u->name;
            }
        }
        if (trim($assigneeName) === '') {
            $assigneeName = 'Messenger Operasional';
        }

        $task = MessengerTask::create([
            'task_no' => MessengerTask::generateNo(),
            'shipment_id' => $validated['shipment_id'] ?? null,
            'messenger_user_id' => $validated['messenger_user_id'] ?? null,
            'messenger_name' => $assigneeName,
            'task_type' => $validated['task_type'],
            'destination' => $validated['destination'],
            'document_item' => $validated['document_item'],
            'status' => 'ASSIGNED',
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', "Tugas Messenger {$task->task_no} ditugaskan ke {$task->messenger_name}.");
    }

    public function completeMessengerTask(string $taskId, Request $request)
    {
        $validated = $request->validate([
            'action_status' => 'required|in:DELIVERED,PICKED_UP',
            'gps_latitude' => 'nullable|numeric',
            'gps_longitude' => 'nullable|numeric',
            'notes' => 'nullable|string|max:500',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp,pdf|max:15360',
        ]);

        $task = MessengerTask::findOrFail($taskId);
        $photoPath = null;

        if ($request->hasFile('photo')) {
            $file = $request->file('photo');
            $ext = strtolower($file->getClientOriginalExtension());
            if (in_array($ext, ['jpg', 'jpeg', 'png', 'webp'], true) && function_exists('imagecreatefromstring')) {
                $photoPath = $this->storeCompressedJpeg($file->getRealPath(), "messenger_tasks/{$task->id}_proof.jpg");
            }
            if (!$photoPath) {
                $photoPath = $file->store('messenger_tasks', 'private');
            }
        }

        $task->update([
            'status' => $validated['action_status'],
            'photo_path' => $photoPath ?? $task->photo_path,
            'gps_latitude' => $validated['gps_latitude'] ?? null,
            'gps_longitude' => $validated['gps_longitude'] ?? null,
            'completed_at' => now(),
            'notes' => trim(($task->notes ? $task->notes . ' | ' : '') . ($validated['notes'] ?? '')),
        ]);

        $label = $validated['action_status'] === 'DELIVERED' ? 'Sudah Kirim' : 'Sudah Ambil';
        if ($task->shipment_id) {
            $shpStage = Shipment::where('id', $task->shipment_id)->value('status_tahap') ?? 'TRAFFIC_SPPB';
            ShipmentEvent::create([
                'shipment_id' => $task->shipment_id,
                'process_code' => 'MESSENGER_' . $validated['action_status'],
                'from_status' => $shpStage,
                'to_status' => $shpStage,
                'actor_id' => $request->user()?->id,
                'note' => "Messenger [{$label}]: {$task->document_item} oleh {$task->messenger_name} di {$task->destination}.",
                'created_at' => now(),
            ]);
        }

        return back()->with('success', "Tugas {$task->task_no} diperbarui ke status: {$label}.");
    }

    protected function storeCompressedJpeg(string $sourcePath, string $targetRelative): ?string
    {
        $raw = @file_get_contents($sourcePath);
        if ($raw === false) {
            return null;
        }
        $img = @imagecreatefromstring($raw);
        if (!$img) {
            return null;
        }
        $w = imagesx($img);
        $h = imagesy($img);
        $maxDim = 1200;
        if ($w > $maxDim || $h > $maxDim) {
            $scale = $maxDim / max($w, $h);
            $nw = max(1, (int) round($w * $scale));
            $nh = max(1, (int) round($h * $scale));
            $dst = imagecreatetruecolor($nw, $nh);
            imagecopyresampled($dst, $img, 0, 0, 0, 0, $nw, $nh, $w, $h);
            imagedestroy($img);
            $img = $dst;
        }

        ob_start();
        imagejpeg($img, null, 75);
        $jpegBytes = ob_get_clean();
        imagedestroy($img);

        if ($jpegBytes === false) {
            return null;
        }
        Storage::disk('private')->put($targetRelative, $jpegBytes);
        return $targetRelative;
    }
}

<?php

namespace App\Http\Controllers;

use App\Models\Client;
use App\Models\SalesVisit;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;

class SalesVisitController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:crm.view|crm.visit.manage', only: ['index', 'show', 'showPhoto']),
            new Middleware('permission:crm.visit.manage|crm.manage|crm.deal', except: ['index', 'show', 'showPhoto']),
        ];
    }
    /**
     * Daftar Riwayat Kunjungan Sales
     */
    public function index(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.view', 'crm.visit.manage'])),
            403
        );

        $user = auth()->user();
        $isSalesManager = $user->isSuperAdmin() || $user->hasRole(['R-OWN', 'R-MGR']) || $user->hasPermission('crm.manage');
        $query = SalesVisit::with(['salesUser', 'client']);

        // Jika bukan pimpinan/eksekutif/manager CRM, hanya tampilkan kunjungan sales milik sendiri
        if (!$isSalesManager) {
            $query->where('sales_user_id', $user->id);
        }

        if ($request->filled('client_id')) {
            $query->where('client_id', $request->client_id);
        }

        if ($request->filled('result_status')) {
            $query->where('result_status', $request->result_status);
        }

        $visits = $query->latest('check_in_time')->paginate(15);
        $clients = Client::orderBy('name')->get();

        $statsQuery = SalesVisit::query();
        if (!$isSalesManager) {
            $statsQuery->where('sales_user_id', $user->id);
        }
        $stats = [
            'total' => (clone $statsQuery)->count(),
            'today' => (clone $statsQuery)->whereDate('check_in_time', today())->count(),
            'out_of_radius' => (clone $statsQuery)->where('is_out_of_radius', true)->count(),
            'deal_closed' => (clone $statsQuery)->where('result_status', 'DEAL_CLOSE')->count(),
        ];

        return view('crm.sales_visits_index', compact('visits', 'clients', 'stats'));
    }

    /**
     * Check-in Kunjungan Sales Lapangan dengan Geofencing 200m
     */
    public function checkIn(Request $request)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.visit.manage', 'crm.manage', 'crm.deal'])),
            403
        );

        $validated = $request->validate([
            'client_id' => 'required|uuid|exists:clients,id',
            'latitude' => 'required|numeric|between:-90,90',
            'longitude' => 'required|numeric|between:-180,180',
            'photo' => 'nullable|string', // Base64 data URI atau path
            'out_of_radius_reason' => 'nullable|string|max:500',
            'notes' => 'nullable|string',
        ]);

        $client = Client::findOrFail($validated['client_id']);

        // Koordinat acuan kantor klien (default jika belum diset: gunakan koordinat saat ini sebagai baseline)
        $clientLat = $client->latitude ?? $validated['latitude'];
        $clientLng = $client->longitude ?? $validated['longitude'];

        // Hitung jarak Geofencing Haversine (dalam meter)
        $distanceMeters = $this->calculateDistanceMeters(
            $validated['latitude'],
            $validated['longitude'],
            $clientLat,
            $clientLng
        );

        $isOutOfRadius = $distanceMeters > 200.0; // Melebihi radius toleransi 200 meter

        if ($isOutOfRadius && empty($validated['out_of_radius_reason'])) {
            return back()->with('error', "Anda berada {$distanceMeters} meter di luar radius kantor klien (>200m). Wajib menyertakan alasan tertulis check-in di luar radius.");
        }

        // Simpan foto bukti kunjungan dengan validasi magic bytes gambar (JPEG/PNG/WEBP, maks 5MB)
        $photoPath = null;
        if (!empty($validated['photo']) && str_starts_with($validated['photo'], 'data:')) {
            $binary = null;
            $ext = null;
            if (preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $validated['photo'], $matches)) {
                $decoded = base64_decode(str_replace(' ', '+', $matches[2]), true);
                if ($decoded !== false && strlen($decoded) > 0 && strlen($decoded) <= 5 * 1024 * 1024) {
                    $finfo = new \finfo(FILEINFO_MIME_TYPE);
                    $detected = strtolower((string) $finfo->buffer($decoded));
                    $extMap = [
                        'image/jpeg' => 'jpg',
                        'image/png' => 'png',
                        'image/webp' => 'webp',
                    ];
                    if (isset($extMap[$detected])) {
                        $binary = $decoded;
                        $ext = $extMap[$detected];
                    }
                }
            }

            if ($binary === null || $ext === null) {
                $msg = 'Format foto bukti kunjungan harus berupa gambar JPEG, PNG, atau WEBP yang valid (maks 5MB).';
                return $request->expectsJson()
                    ? response()->json(['message' => $msg], 422)
                    : back()->withInput()->withErrors(['photo' => $msg]);
            }

            $filename = 'visit_' . auth()->id() . '_' . \Illuminate\Support\Str::random(12) . '.' . $ext;
            $destPath = 'visits/' . $filename;
            Storage::disk('private')->put($destPath, $binary);
            $photoPath = $destPath;
        }

        $visit = SalesVisit::create([
            'sales_user_id' => auth()->id(),
            'client_id' => $client->id,
            'check_in_time' => now(),
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'distance_meters' => $distanceMeters,
            'is_out_of_radius' => $isOutOfRadius,
            'out_of_radius_reason' => $isOutOfRadius ? $validated['out_of_radius_reason'] : null,
            'photo_path' => $photoPath,
            'result_status' => 'FOLLOW_UP_REQUIRED',
            'notes' => $validated['notes'] ?? null,
        ]);

        // Rekam ping lokasi otomatis saat check-in klien
        $employee = \App\Models\Employee::where('user_id', auth()->id())->first();
        \App\Models\SalesmanLocationPing::create([
            'sales_user_id' => auth()->id(),
            'employee_id' => $employee?->id,
            'latitude' => $validated['latitude'],
            'longitude' => $validated['longitude'],
            'activity_type' => 'AT_CLIENT',
            'current_client_id' => $client->id,
            'recorded_at' => now(),
        ]);

        $msg = "Check-in kunjungan di {$client->name} berhasil dicatat.";
        if ($isOutOfRadius) {
            $msg .= " Peringatan: Tercatat di luar radius toleransi ({$distanceMeters} m).";
        }

        return redirect()->route('crm.sales-visits.index')->with('success', $msg);
    }

    /**
     * Check-out dan Rekap Hasil Kunjungan
     */
    public function checkOut(Request $request, string $id)
    {
        abort_unless(
            auth()->check() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['crm.visit.manage', 'crm.manage', 'crm.deal'])),
            403
        );

        $validated = $request->validate([
            'result_status' => 'required|in:INTERESTED,DEAL_CLOSE,FOLLOW_UP_REQUIRED,REJECTED,NEEDS_QUOTATION',
            'notes' => 'required|string',
            'deal_value_idr' => 'nullable|numeric|min:0',
            'latitude' => 'nullable|numeric|between:-90,90',
            'longitude' => 'nullable|numeric|between:-180,180',
        ]);

        $visit = SalesVisit::findOrFail($id);
        $actor = auth()->user();
        if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-MGR']) && (string) $visit->sales_user_id !== (string) $actor->id) {
            abort(403, 'Akses ditolak: Anda hanya dapat melakukan check-out untuk kunjungan milik Anda sendiri.');
        }
        $now = now();
        $durationMinutes = $visit->check_in_time ? (int) $visit->check_in_time->diffInMinutes($now) : null;

        $visit->update([
            'check_out_time' => $now,
            'check_out_latitude' => $validated['latitude'] ?? $visit->latitude,
            'check_out_longitude' => $validated['longitude'] ?? $visit->longitude,
            'duration_minutes' => $durationMinutes,
            'result_status' => $validated['result_status'],
            'deal_value_idr' => $validated['deal_value_idr'] ?? $visit->deal_value_idr,
            'notes' => $validated['notes'],
        ]);

        if (!empty($validated['latitude']) && !empty($validated['longitude'])) {
            $employee = \App\Models\Employee::where('user_id', auth()->id())->first();
            \App\Models\SalesmanLocationPing::create([
                'sales_user_id' => auth()->id(),
                'employee_id' => $employee?->id,
                'latitude' => $validated['latitude'],
                'longitude' => $validated['longitude'],
                'activity_type' => 'MOVING',
                'recorded_at' => $now,
            ]);
        }

        return back()->with('success', "Check-out kunjungan selesai. Hasil: {$validated['result_status']}.");
    }

    /**
     * Tampilkan foto bukti kunjungan sales secara aman dari disk private (fallback legacy public).
     */
    public function showPhoto(string $id)
    {
        Gate::authorize('crm.view');

        $visit = SalesVisit::findOrFail($id);
        $user = auth()->user();
        if (!$user->isSuperAdmin() && !$user->hasRole(['R-OWN', 'R-MGR']) && (string) $visit->sales_user_id !== (string) $user->id) {
            abort(403, 'Akses ditolak: Anda hanya dapat melihat foto kunjungan milik Anda sendiri.');
        }

        if (empty($visit->photo_path)) {
            abort(404, 'Foto kunjungan tidak tersedia.');
        }

        $relativePath = ltrim(preg_replace('/^uploads\//', '', $visit->photo_path), '/');
        $diskName = Storage::disk('private')->exists($relativePath)
            ? 'private'
            : (Storage::disk('public')->exists($relativePath) ? 'public' : null);

        if (!$diskName) {
            abort(404, 'Berkas foto kunjungan tidak ditemukan di storage.');
        }

        $disk = Storage::disk($diskName);
        $fullPath = $disk->path($relativePath);
        $detectedMime = strtolower((string) ($disk->mimeType($relativePath) ?: ''));
        $allowedImageMimes = ['image/jpeg', 'image/png', 'image/webp', 'image/gif'];

        if (!in_array($detectedMime, $allowedImageMimes, true)) {
            return response()->download($fullPath, basename($relativePath), [
                'Content-Type' => 'application/octet-stream',
                'X-Content-Type-Options' => 'nosniff',
                'Cache-Control' => 'private, no-store, max-age=0',
            ]);
        }

        return response()->file($fullPath, [
            'Content-Type' => $detectedMime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store, max-age=0',
        ]);
    }

    /**
     * Rumus Haversine untuk menghitung jarak dua titik koordinat GPS dalam Meter.
     */
    protected function calculateDistanceMeters($lat1, $lon1, $lat2, $lon2): float
    {
        $earthRadius = 6371000; // Radius bumi dalam meter

        $latDelta = deg2rad($lat2 - $lat1);
        $lonDelta = deg2rad($lon2 - $lon1);

        $a = sin($latDelta / 2) * sin($latDelta / 2) +
            cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
            sin($lonDelta / 2) * sin($lonDelta / 2);

        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));

        return round($earthRadius * $c, 2);
    }
}

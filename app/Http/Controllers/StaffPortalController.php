<?php

namespace App\Http\Controllers;

use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\CashAdvance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\Shift;
use App\Models\WorkLocation;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

class StaffPortalController extends Controller implements HasMiddleware
{
    /**
     * Daftarkan middleware proteksi RBAC level Controller
     */
    public static function middleware(): array
    {
        return [
            new Middleware('auth'),
            new Middleware('permission:hrm.portal|hrm.view|hrm.manage'),
        ];
    }
    /**
     * Helper to get or auto-link active employee strictly isolated to the authenticated user.
     */
    protected function getActiveEmployee(): Employee
    {
        $user = auth()->user();
        if (!$user) {
            abort(401, 'Silakan login terlebih dahulu.');
        }

        // 1. Cek relasi langsung berdasarkan user_id milik akun yang login
        $employee = Employee::where('user_id', $user->id)->first();
        if ($employee && $user->employee_id !== $employee->id) {
            $user->forceFill(['employee_id' => $employee->id])->save();
        }

        // 2. Fallback dari user->employee_id HANYA jika belum diklaim user lain
        if (!$employee && $user->employee_id) {
            $candidate = Employee::find($user->employee_id);
            if ($candidate && ($candidate->user_id === null || $candidate->user_id === $user->id)) {
                if ($candidate->user_id === null) {
                    $candidate->forceFill(['user_id' => $user->id])->save();
                }
                $employee = $candidate;
            }
        }

        // 3. Jika belum ada profil pegawai terhubung, buatkan otomatis profil pribadi milik user ini
        if (!$employee) {
            do {
                $nik = 'GENIE-' . str_pad((string) random_int(100, 99999), 5, '0', STR_PAD_LEFT);
            } while (Employee::withTrashed()->where('nik', $nik)->exists());

            $employee = Employee::create([
                'nik' => $nik,
                'user_id' => $user->id,
                'full_name' => $user->name,
                'position' => $user->job_title ?: 'Staf Operasional',
                'team' => $user->department ?: 'OPERATIONS',
                'start_date' => now()->subMonths(6)->toDateString(),
                'status' => 'ACTIVE',
                'base_salary' => 6500000,
                'tax_ptkp_status' => 'TK/0',
            ]);

            $user->forceFill(['employee_id' => $employee->id])->save();

            // Berikan saldo cuti tahunan pribadi
            LeaveBalance::firstOrCreate([
                'employee_id' => $employee->id,
                'year' => (int) date('Y'),
                'kind' => 'TAHUNAN',
            ], [
                'balance' => 12.0,
            ]);
        }

        return $employee;
    }

    /**
     * Tampilan Utama Portal Mandiri Staf (Employee Self-Service / ESS).
     */
    public function index(Request $request)
    {
        $user = auth()->user();
        $employee = $this->getActiveEmployee();
        $activeTab = $request->query('tab', 'attendance');

        // 1. Presensi Hari Ini
        $todayClockIn = AttendanceLog::where('employee_id', $employee->id)
            ->today()
            ->clockIn()
            ->latest('at')
            ->first();

        $todayClockOut = AttendanceLog::where('employee_id', $employee->id)
            ->today()
            ->where('kind', 'CLOCK_OUT')
            ->latest('at')
            ->first();

        // 2. Lokasi Geofencing
        $locations = WorkLocation::active()->get();
        if ($locations->isEmpty()) {
            // Default Work Locations jika belum ada di database
            $locations = collect([
                WorkLocation::firstOrCreate(
                    ['name' => 'Kantor Pusat PT Agung Trans Solusindo'],
                    [
                        'lat' => -6.2297,
                        'lng' => 106.8294,
                        'radius_m' => 150,
                        'address' => 'Jl. Jend. Sudirman Kav. 52-53, SCBD, Jakarta Selatan',
                        'is_active' => true,
                    ]
                ),
                WorkLocation::firstOrCreate(
                    ['name' => 'Terminal Petikemas Tanjung Priok (JICT)'],
                    [
                        'lat' => -6.1038,
                        'lng' => 106.8837,
                        'radius_m' => 400,
                        'address' => 'Pelabuhan Tanjung Priok, Jakarta Utara',
                        'is_active' => true,
                    ]
                ),
                WorkLocation::firstOrCreate(
                    ['name' => 'Cargo Area Bandara Soekarno-Hatta (TPS C1)'],
                    [
                        'lat' => -6.1256,
                        'lng' => 106.6559,
                        'radius_m' => 300,
                        'address' => 'Kawasan Kargo Bandara Soekarno-Hatta, Tangerang',
                        'is_active' => true,
                    ]
                )
            ]);
        }

        $primaryLocation = $locations->first();
        $defaultLat = $primaryLocation?->lat ?: -6.2297;
        $defaultLng = $primaryLocation?->lng ?: 106.8294;

        // 3. Shift Kerja
        $shifts = Shift::all();
        if ($shifts->isEmpty()) {
            $shifts = collect([
                Shift::create([
                    'name' => 'Reguler Kantor (Pagi)',
                    'start_time' => '08:00',
                    'end_time' => '17:00',
                    'grace_period_minutes' => 15,
                    'is_night_shift' => false,
                ]),
                Shift::create([
                    'name' => 'Operasional Lapangan & Bongkar Muat (Shift Malam)',
                    'start_time' => '20:00',
                    'end_time' => '05:00',
                    'grace_period_minutes' => 30,
                    'is_night_shift' => true,
                ])
            ]);
        }

        $todaySchedule = EmployeeSchedule::with('shift')
            ->where('employee_id', $employee->id)
            ->whereDate('work_date', now()->toDateString())
            ->first();

        $activeShift = $todaySchedule?->shift ?: $shifts->first();

        // 4. Riwayat Presensi 30 Hari Terakhir
        $recentAttendances = AttendanceLog::with('location')
            ->where('employee_id', $employee->id)
            ->latest('at')
            ->take(31)
            ->get();

        // 5. Slip Gaji Mandiri
        $payslips = Payslip::with('run')
            ->where('employee_id', $employee->id)
            ->latest('created_at')
            ->take(12)
            ->get();

        // 6. Koreksi Presensi
        $corrections = AttendanceCorrection::where('employee_id', $employee->id)
            ->latest('created_at')
            ->take(15)
            ->get();

        // 7. Cuti & Saldo
        $leaveBalance = LeaveBalance::where('employee_id', $employee->id)
            ->where('year', (int) date('Y'))
            ->first();

        $myLeaveRequests = LeaveRequest::where('employee_id', $employee->id)
            ->latest('created_at')
            ->take(10)
            ->get();

        // 8. Kasbon Saya
        $myCashAdvances = CashAdvance::where('employee_id', $employee->id)
            ->latest('created_at')
            ->get();

        // Tenure Text
        $startDate = $employee->start_date ? Carbon::parse($employee->start_date) : now()->subMonths(6);
        $diff = $startDate->diff(now());
        $tenureText = ($diff->y > 0 ? "{$diff->y} thn " : '') . "{$diff->m} bln";

        $hasFaceRegistered = $employee->hasFaceRegistered();
        $hasValidBiometricConsent = $employee->hasValidBiometricConsent();
        $needsBiometricUpgrade = $hasFaceRegistered && (
            empty($employee->face_data) ||
            (is_string($employee->face_data) && str_starts_with($employee->face_data, 'BIO_V2_'))
        );

        return view('hrm.portal.index', compact(
            'user',
            'employee',
            'activeTab',
            'todayClockIn',
            'todayClockOut',
            'locations',
            'primaryLocation',
            'defaultLat',
            'defaultLng',
            'activeShift',
            'recentAttendances',
            'payslips',
            'corrections',
            'leaveBalance',
            'myLeaveRequests',
            'myCashAdvances',
            'tenureText',
            'hasFaceRegistered',
            'hasValidBiometricConsent',
            'needsBiometricUpgrade'
        ));
    }

    /**
     * Hitung Jarak Haversine (meter) antara 2 Koordinat GPS.
     */
    protected function calculateHaversineDistance($lat1, $lon1, $lat2, $lon2): float
    {
        $earthRadius = 6371000; // Radius bumi dalam meter
        $dLat = deg2rad($lat2 - $lat1);
        $dLon = deg2rad($lon2 - $lon1);
        $a = sin($dLat / 2) * sin($dLat / 2) +
             cos(deg2rad($lat1)) * cos(deg2rad($lat2)) *
             sin($dLon / 2) * sin($dLon / 2);
        $c = 2 * atan2(sqrt($a), sqrt(1 - $a));
        return $earthRadius * $c;
    }

    /**
     * Proses Clock In dari Portal Karyawan.
     */
    public function clockIn(Request $request)
    {
        $employee = $this->getActiveEmployee();

        // Validasi Kepatuhan UU PDP No. 27/2022: Lembar Persetujuan Biometrik Wajib Aktif
        if (!$employee || !$employee->hasValidBiometricConsent()) {
            $msg = 'Persetujuan pemrosesan data biometrik wajah (UU PDP No. 27/2022) belum disetujui atau telah kedaluwarsa. Silakan berikan persetujuan terlebih dahulu.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'require_consent' => true,
                ], 403);
            }
            return redirect()->route('hrm.portal', ['tab' => 'attendance'])
                ->with('error', $msg)
                ->with('require_biometric_consent', true);
        }

        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'location_id' => 'nullable|exists:work_locations,id',
            'face_photo' => 'nullable|string',
            'face_descriptor' => 'nullable',
            'notes' => 'nullable|string|max:255',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'is_mock_location' => 'nullable|boolean',
            'work_location_mode' => 'nullable|in:WFO,WFH',
        ]);

        $locations = WorkLocation::active()->get();
        $targetLocation = null;
        $minDistance = 9999999;

        if (!empty($validated['location_id'])) {
            $targetLocation = WorkLocation::find($validated['location_id']);
            if ($targetLocation && $targetLocation->lat && $targetLocation->lng) {
                $minDistance = $this->calculateHaversineDistance(
                    (float) $validated['lat'], (float) $validated['lng'],
                    (float) $targetLocation->lat, (float) $targetLocation->lng
                );
            }
        }

        // Jika tidak ditentukan atau belum ada, cari lokasi terdekat
        if (!$targetLocation) {
            foreach ($locations as $loc) {
                if ($loc->lat && $loc->lng) {
                    $dist = $this->calculateHaversineDistance(
                        (float) $validated['lat'], (float) $validated['lng'],
                        (float) $loc->lat, (float) $loc->lng
                    );
                    if ($dist < $minDistance) {
                        $minDistance = $dist;
                        $targetLocation = $loc;
                    }
                }
            }
        }

        $allowedRadius = $targetLocation ? (int) $targetLocation->radius_m : 250;
        $isGeofenced = $minDistance <= $allowedRadius;

        // Simpan foto selfie ke private disk storage/app/private/attendances/ (UU PDP)
        $photoUrl = $this->storeValidatedBase64Image(
            $validated['face_photo'] ?? null,
            'attendances',
            'att_' . $employee->id . '_' . time()
        );

        // Verifikasi Biometrik Wajah Riil (Fail-Closed jika wajah sudah terdaftar)
        $faceScore = null;
        $faceVerified = true;
        if ($employee && $employee->hasFaceRegistered()) {
            if (!empty($validated['face_photo']) || $request->filled('face_descriptor')) {
                $verification = app(\App\Services\Hrm\BiometricVerificationService::class)->verify(
                    $employee,
                    $request->input('face_descriptor'),
                    $validated['face_photo'] ?? null
                );
                $faceScore = $verification['score'];
                $faceVerified = $verification['verified'];
            } else {
                $faceScore = 0.0;
                $faceVerified = false;
            }
        }

        $isFieldWorker = $employee->isFieldWorker();
        $trackingService = app(\App\Services\Tracking\FieldTrackingService::class);
        $modeInfo = $trackingService->resolveFieldAttendanceMode(
            $employee,
            (float) $validated['lat'],
            (float) $validated['lng'],
            $isGeofenced
        );
        $isMock = (bool) ($validated['is_mock_location'] ?? false);
        $clockInAt = now();
        $requestedMode = strtoupper((string) ($validated['work_location_mode'] ?? ''));
        $allowWfh = in_array(strtoupper((string) $employee->work_mode), ['REMOTE', 'ANYWHERE', 'HYBRID'], true);
        $workLocationMode = ($requestedMode === 'WFH' && $allowWfh) || $employee->work_mode === 'REMOTE'
            ? 'WFH'
            : 'WFO';
        $policyMetrics = app(\App\Services\Hrm\HrmPolicyCalculator::class)->evaluateClockInRules($employee, $clockInAt, $workLocationMode);

        $log = AttendanceLog::create([
            'employee_id' => $employee->id,
            'kind' => 'CLOCK_IN',
            'at' => $clockInAt,
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'location_id' => $targetLocation?->id,
            'face_match' => $faceScore,
            'valid' => ($isGeofenced || $isFieldWorker) && $faceVerified && !$isMock,
            'photo_url' => $photoUrl,
            'notes' => $validated['notes'] ?? ($isFieldWorker && !$isGeofenced ? 'Clock-In Lapangan via Portal Staf' : 'Clock-In Mandiri via Portal Staf'),
            'is_geofenced' => $isGeofenced,
            'attendance_mode' => $modeInfo['mode'],
            'work_location_mode' => $policyMetrics['work_location_mode'],
            'late_minutes' => $policyMetrics['late_minutes'],
            'late_fine_idr' => $policyMetrics['late_fine_idr'],
            'is_saturday_incentive' => $policyMetrics['is_saturday_incentive'],
            'saturday_incentive_idr' => $policyMetrics['saturday_incentive_idr'],
            'accuracy_m' => $validated['accuracy_m'] ?? null,
            'is_mock_location' => $isMock,
            'distance_m' => round($minDistance),
            'device_info' => $request->userAgent(),
        ]);

        $trackingService->recordAttendancePing(
            $employee,
            'CLOCK_IN',
            (float) $validated['lat'],
            (float) $validated['lng'],
            $validated['accuracy_m'] ?? null,
            $isMock,
            $modeInfo['client_id']
        );

        if ($isGeofenced) {
            $statusMsg = "Presensi Masuk Berhasil! Berada di dalam radius {$targetLocation?->name} (" . round($minDistance) . "m).";
        } elseif ($isFieldWorker) {
            $modeLabel = strtoupper((string) $employee->work_mode) === 'ANYWHERE' ? 'Bebas Lokasi (Dimana Saja)' : $modeInfo['mode'];
            $statusMsg = "Presensi Masuk Berhasil! Mode: {$modeLabel} (GPS & Identitas Terverifikasi).";
        } else {
            $statusMsg = "Presensi Masuk Tercatat! PERINGATAN: Di luar radius geofence (" . round($minDistance) . "m).";
        }

        if ($faceScore !== null) {
            $statusMsg .= " (Skor Wajah: " . number_format($faceScore * 100, 1) . "%)";
        }
        if (!$faceVerified) {
            $thresholdPct = (int) round(\App\Services\Hrm\FaceVerificationService::DEFAULT_MATCH_THRESHOLD * 100);
            $statusMsg .= " — Verifikasi wajah di bawah ambang batas {$thresholdPct}%.";
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $statusMsg,
                'is_geofenced' => $isGeofenced,
                'attendance_mode' => $modeInfo['mode'],
                'distance_m' => round($minDistance),
                'face_match' => $faceScore,
                'face_verified' => $faceVerified,
                'face_match_percent' => $faceScore !== null ? round($faceScore * 100, 1) : null,
                'log' => $log,
            ]);
        }

        return redirect()->route('hrm.portal', ['tab' => 'attendance'])
            ->with(($isGeofenced || $isFieldWorker) && $faceVerified && !$isMock ? 'success' : 'warning', $statusMsg);
    }

    /**
     * Proses Clock Out dari Portal Karyawan.
     */
    public function clockOut(Request $request)
    {
        $employee = $this->getActiveEmployee();

        // Validasi Kepatuhan UU PDP No. 27/2022: Lembar Persetujuan Biometrik Wajib Aktif
        if (!$employee || !$employee->hasValidBiometricConsent()) {
            $msg = 'Persetujuan pemrosesan data biometrik wajah (UU PDP No. 27/2022) belum disetujui atau telah kedaluwarsa. Silakan berikan persetujuan terlebih dahulu.';
            if ($request->wantsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $msg,
                    'require_consent' => true,
                ], 403);
            }
            return redirect()->route('hrm.portal', ['tab' => 'attendance'])
                ->with('error', $msg)
                ->with('require_biometric_consent', true);
        }

        $validated = $request->validate([
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'location_id' => 'nullable|exists:work_locations,id',
            'face_photo' => 'nullable|string',
            'face_descriptor' => 'nullable',
            'notes' => 'nullable|string|max:255',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'is_mock_location' => 'nullable|boolean',
            'work_location_mode' => 'nullable|in:WFO,WFH',
        ]);

        $locations = WorkLocation::active()->get();
        $targetLocation = null;
        $minDistance = 9999999;

        foreach ($locations as $loc) {
            if ($loc->lat && $loc->lng) {
                $dist = $this->calculateHaversineDistance(
                    (float) $validated['lat'], (float) $validated['lng'],
                    (float) $loc->lat, (float) $loc->lng
                );
                if ($dist < $minDistance) {
                    $minDistance = $dist;
                    $targetLocation = $loc;
                }
            }
        }

        $photoUrl = $this->storeValidatedBase64Image(
            $validated['face_photo'] ?? null,
            'attendances',
            'att_out_' . $employee->id . '_' . time()
        );

        // Verifikasi Biometrik Wajah Riil (Fail-Closed jika wajah sudah terdaftar)
        $faceScore = null;
        $faceVerified = true;
        if ($employee && $employee->hasFaceRegistered()) {
            if (!empty($validated['face_photo']) || $request->filled('face_descriptor')) {
                $verification = app(\App\Services\Hrm\BiometricVerificationService::class)->verify(
                    $employee,
                    $request->input('face_descriptor'),
                    $validated['face_photo'] ?? null
                );
                $faceScore = $verification['score'];
                $faceVerified = $verification['verified'];
            } else {
                $faceScore = 0.0;
                $faceVerified = false;
            }
        }

        $allowedRadius = $targetLocation ? (int) $targetLocation->radius_m : 250;
        $isGeofenced = $minDistance <= $allowedRadius;
        $isFieldWorker = $employee->isFieldWorker();
        $trackingService = app(\App\Services\Tracking\FieldTrackingService::class);
        $modeInfo = $trackingService->resolveFieldAttendanceMode(
            $employee,
            (float) $validated['lat'],
            (float) $validated['lng'],
            $isGeofenced
        );
        $isMock = (bool) ($validated['is_mock_location'] ?? false);

        $log = AttendanceLog::create([
            'employee_id' => $employee->id,
            'kind' => 'CLOCK_OUT',
            'at' => now(),
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'location_id' => $targetLocation?->id,
            'face_match' => $faceScore,
            'valid' => ($isGeofenced || $isFieldWorker) && $faceVerified && !$isMock,
            'photo_url' => $photoUrl,
            'notes' => $validated['notes'] ?? ($isFieldWorker && !$isGeofenced ? 'Clock-Out Lapangan via Portal Staf' : 'Clock-Out Mandiri via Portal Staf'),
            'is_geofenced' => $isGeofenced,
            'attendance_mode' => $modeInfo['mode'],
            'accuracy_m' => $validated['accuracy_m'] ?? null,
            'is_mock_location' => $isMock,
            'distance_m' => round($minDistance),
            'device_info' => $request->userAgent(),
        ]);

        $trackingService->recordAttendancePing(
            $employee,
            'CLOCK_OUT',
            (float) $validated['lat'],
            (float) $validated['lng'],
            $validated['accuracy_m'] ?? null,
            $isMock,
            $modeInfo['client_id']
        );

        $msg = "Presensi Pulang Berhasil Dicatat pada " . now()->format('H:i') . " WIB. Terima kasih atas kerja keras Anda hari ini!";
        if ($faceScore !== null) {
            $msg .= " (Skor Wajah: " . number_format($faceScore * 100, 1) . "%)";
        }
        if (!$faceVerified) {
            $thresholdPct = (int) round(\App\Services\Hrm\FaceVerificationService::DEFAULT_MATCH_THRESHOLD * 100);
            $msg .= " — Verifikasi wajah di bawah ambang batas {$thresholdPct}%.";
        }

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'message' => $msg,
                'face_match' => $faceScore,
                'face_verified' => $faceVerified,
                'face_match_percent' => $faceScore !== null ? round($faceScore * 100, 1) : null,
                'log' => $log,
            ]);
        }

        return redirect()->route('hrm.portal', ['tab' => 'attendance'])
            ->with(($isGeofenced || $isFieldWorker) && $faceVerified && !$isMock ? 'success' : 'warning', $msg);
    }

    /**
     * Pengajuan Koreksi Presensi oleh Karyawan.
     */
    public function storeCorrection(Request $request)
    {
        $employee = $this->getActiveEmployee();

        $validated = $request->validate([
            'correction_date' => 'required|date',
            'proposed_clock_in' => 'nullable|date_format:H:i',
            'proposed_clock_out' => 'nullable|date_format:H:i',
            'reason' => 'required|string|max:500',
        ]);

        AttendanceCorrection::create([
            'employee_id' => $employee->id,
            'correction_date' => $validated['correction_date'],
            'proposed_clock_in' => $validated['proposed_clock_in'] ? $validated['proposed_clock_in'] . ':00' : null,
            'proposed_clock_out' => $validated['proposed_clock_out'] ? $validated['proposed_clock_out'] . ':00' : null,
            'reason' => $validated['reason'],
            'status' => 'PENDING',
        ]);

        return redirect()->route('hrm.portal', ['tab' => 'history'])
            ->with('success', 'Permohonan koreksi presensi berhasil dikirim ke tim HR untuk ditinjau.');
    }

    /**
     * Pengajuan Permohonan Cuti Mandiri via Portal Staf.
     */
    public function storeLeave(Request $request)
    {
        $employee = $this->getActiveEmployee();

        $validated = $request->validate([
            'kind' => 'required|string|in:TAHUNAN,SAKIT,MELAHIRKAN,IZIN_KELUARGA',
            'from_date' => 'required|date|after_or_equal:today',
            'to_date' => 'required|date|after_or_equal:from_date',
        ]);

        LeaveRequest::create([
            'employee_id' => $employee->id,
            'kind' => $validated['kind'],
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'status' => 'PENDING',
        ]);

        return redirect()->route('hrm.portal', ['tab' => 'history'])
            ->with('success', 'Permohonan cuti mandiri berhasil diajukan dan menunggu persetujuan HR.');
    }

    /**
     * Pengajuan Permohonan Kasbon Mandiri via Portal Staf.
     */
    public function storeCashAdvance(Request $request)
    {
        $employee = $this->getActiveEmployee();

        $validated = $request->validate([
            'amount' => 'required|numeric|min:100000',
            'installments' => 'required|integer|min:1|max:12',
        ]);

        CashAdvance::create([
            'employee_id' => $employee->id,
            'amount' => $validated['amount'],
            'installments' => $validated['installments'],
            'balance' => $validated['amount'],
            'status' => 'PENDING_APPROVAL',
        ]);

        return redirect()->route('hrm.portal', ['tab' => 'history'])
            ->with('success', 'Permohonan kasbon mandiri berhasil diajukan dan menunggu persetujuan HR.');
    }

    /**
     * Registrasi Biometrik Wajah Mandiri via Portal.
     */
    public function registerFace(Request $request)
    {
        $employee = $this->getActiveEmployee();

        $validated = $request->validate([
            'face_photo' => 'required|string',
            'face_descriptor' => 'nullable',
            'consent_agreed' => 'required|accepted',
            'return_tab' => 'nullable|in:attendance,profile',
        ]);

        $storedName = $this->storeValidatedBase64Image(
            $validated['face_photo'] ?? null,
            'biometrics',
            'face_' . $employee->id . '_' . time()
        );
        $photoPath = $storedName ? ('biometrics/' . $storedName) : null;

        $faceService = app(\App\Services\Hrm\FaceVerificationService::class);
        $parsedVector = $faceService->parseVector($request->input('face_descriptor'));
        $hasValidDescriptor = $faceService->isValidDescriptorVector($parsedVector);
        $faceData = $hasValidDescriptor
            ? json_encode($parsedVector)
            : 'BIO_V2_' . sha1($validated['face_photo']);

        $employee->update([
            'face_data' => $faceData,
            'photo_url' => $photoPath,
        ]);

        // Simpan atau perbarui rekaman persetujuan UU PDP (hapus status pencabutan jika daftar ulang)
        BiometricConsent::updateOrCreate(
            ['employee_id' => $employee->id],
            [
                'consent_at' => now(),
                'revoked_at' => null,
                'retention_until' => now()->addYears(2)->toDateString(),
            ]
        );

        if ($request->wantsJson()) {
            return response()->json([
                'success' => true,
                'has_descriptor' => $hasValidDescriptor,
                'message' => 'Biometrik wajah dan persetujuan UU PDP No. 27/2022 berhasil didaftarkan.',
            ]);
        }

        $returnTab = $validated['return_tab'] ?? 'profile';

        return redirect()->route('hrm.portal', ['tab' => $returnTab])
            ->with('success', 'Biometrik wajah Anda berhasil didaftarkan dan terverifikasi.');
    }

    /**
     * Verifikasi Wajah Real-Time.
     */
    public function verifyFace(Request $request)
    {
        $employee = $this->getActiveEmployee();
        if (!$employee) {
            return response()->json([
                'success' => false,
                'score' => 0.0,
                'distance' => 2.0,
                'threshold' => \App\Services\Hrm\FaceVerificationService::DEFAULT_MATCH_THRESHOLD,
                'verified' => false,
                'message' => 'Profil karyawan tidak ditemukan.',
            ], 404);
        }

        $verification = app(\App\Services\Hrm\FaceVerificationService::class)->verify(
            $employee,
            $request->input('face_descriptor'),
            $request->input('face_photo')
        );

        return response()->json([
            'success' => $verification['verified'],
            'score' => $verification['score'],
            'score_percent' => round($verification['score'] * 100, 1),
            'distance' => $verification['distance'],
            'threshold' => $verification['threshold'],
            'threshold_percent' => round($verification['threshold'] * 100, 1),
            'method' => $verification['method'] ?? 'vector_cosine',
            'needs_upgrade' => is_string($employee->face_data) && str_starts_with($employee->face_data, 'BIO_V2_'),
            'verified' => $verification['verified'],
            'message' => $verification['message'],
        ]);
    }

    /**
     * Menampilkan Slip Gaji Digital Karyawan.
     */
    public function showPayslip(Payslip $payslip)
    {
        $employee = $this->getActiveEmployee();
        $user = auth()->user();

        $canViewOthers = $user && (
            $user->isSuperAdmin()
            || $user->hasAnyPermission(['hrm.manage', 'hrm.payroll.approve', 'hrm.payroll.disburse'])
            || $user->hasRole(['R-HR', 'R-OWN'])
        );

        // Keamanan: Karyawan hanya boleh melihat slip miliknya sendiri kecuali memiliki hak HR/Payroll
        if ($payslip->employee_id !== $employee->id && !$canViewOthers) {
            abort(403, 'Anda tidak memiliki hak untuk melihat slip gaji karyawan lain.');
        }

        $payslip->load(['employee', 'run', 'lines']);
        return view('hrm.payroll.payslip', compact('payslip'));
    }

    /**
     * Validasi ukuran (maks 5MB) dan magic bytes gambar base64 sebelum disimpan ke disk privat.
     */
    protected function storeValidatedBase64Image(?string $dataUri, string $folder, string $baseFilename): ?string
    {
        if (empty($dataUri) || !str_starts_with($dataUri, 'data:image')) {
            return null;
        }

        if (!preg_match('/^data:image\/(jpeg|jpg|png|webp);base64,(.+)$/is', $dataUri, $matches)) {
            return null;
        }

        $rawBase64 = str_replace(' ', '+', $matches[2]);
        $binary = base64_decode($rawBase64, true);
        if ($binary === false || strlen($binary) === 0 || strlen($binary) > 5 * 1024 * 1024) {
            return null;
        }

        $finfo = new \finfo(FILEINFO_MIME_TYPE);
        $detectedMime = $finfo->buffer($binary);
        $extMap = [
            'image/jpeg' => 'jpg',
            'image/png' => 'png',
            'image/webp' => 'webp',
        ];
        if (!isset($extMap[$detectedMime])) {
            return null;
        }

        $filename = $baseFilename . '.' . $extMap[$detectedMime];
        Storage::disk('private')->put($folder . '/' . $filename, $binary);

        return $filename;
    }
}

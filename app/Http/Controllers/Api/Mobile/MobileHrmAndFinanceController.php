<?php

namespace App\Http\Controllers\Api\Mobile;

use App\Http\Controllers\Controller;
use App\Models\AttendanceLog;
use App\Models\AuditLog;
use App\Models\CashBankTransaction;
use App\Models\ClientInvoice;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Payslip;
use App\Models\VendorBill;
use App\Models\WorkLocation;
use App\Services\Accounting\EnterpriseFinanceService;
use App\Services\Tracking\FieldTrackingService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class MobileHrmAndFinanceController extends Controller
{
    public function attendanceStatus(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Profil pegawai belum terhubung.'], 404);
        }

        return response()->json([
            'success' => true,
            'data' => [
                'employee' => $employee->only(['id', 'nik', 'full_name', 'team', 'work_mode']),
                'today_clock_in' => $employee->todayAttendance()->first(),
                'today_clock_out' => $employee->todayAttendanceOut()->first(),
                'recent_logs' => AttendanceLog::where('employee_id', $employee->id)->latest('at')->take(15)->get(),
            ],
        ]);
    }

    public function clock(Request $request, FieldTrackingService $trackingService): JsonResponse
    {
        $validated = $request->validate([
            'kind' => 'required|in:CLOCK_IN,CLOCK_OUT',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'is_mock_location' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);

        $employee = Employee::where('user_id', $request->user()->id)->first();
        if (!$employee) {
            return response()->json(['success' => false, 'message' => 'Profil pegawai tidak ditemukan.'], 404);
        }

        if (!$employee->hasValidBiometricConsent()) {
            return response()->json(['success' => false, 'message' => 'Persetujuan biometrik UU PDP belum aktif.'], 403);
        }

        $locations = WorkLocation::active()->get();
        $matchedLocation = null;
        $isGeofenced = false;
        $minDistance = null;

        foreach ($locations as $loc) {
            if ($loc->lat && $loc->lng) {
                $dist = FieldTrackingService::haversineMeters((float) $validated['lat'], (float) $validated['lng'], (float) $loc->lat, (float) $loc->lng);
                if (is_null($minDistance) || $dist < $minDistance) {
                    $minDistance = $dist;
                }
                if ($loc->isWithinRadius($validated['lat'], $validated['lng'])) {
                    $matchedLocation = $loc;
                    $isGeofenced = true;
                    $minDistance = $dist;
                    break;
                }
            }
        }

        $isFieldWorker = $employee->isFieldWorker();
        $modeInfo = $trackingService->resolveFieldAttendanceMode($employee, (float) $validated['lat'], (float) $validated['lng'], $isGeofenced);
        $isMock = (bool) ($validated['is_mock_location'] ?? false);

        // Verifikasi Biometrik Wajah (Fail-Closed jika template terdaftar)
        $faceScore = null;
        $faceVerified = true;
        if ($request->filled('face_descriptor') || $request->filled('face_photo')) {
            $verification = app(\App\Services\Hrm\FaceVerificationService::class)->verify(
                $employee,
                $request->input('face_descriptor'),
                $request->input('face_photo')
            );
            $faceScore = $verification['score'];
            $faceVerified = $verification['verified'];
        } elseif ($employee->hasFaceRegistered()) {
            $faceScore = 0.0;
            $faceVerified = false;
        }

        $requestedMode = strtoupper((string) $request->input('work_location_mode', ''));
        $allowWfh = in_array(strtoupper((string) $employee->work_mode), ['REMOTE', 'ANYWHERE', 'HYBRID'], true);
        $workLocationMode = ($requestedMode === 'WFH' && $allowWfh) || $employee->work_mode === 'REMOTE'
            ? 'WFH'
            : 'WFO';
        $policyMetrics = $validated['kind'] === 'CLOCK_IN'
            ? app(\App\Services\Hrm\HrmPolicyCalculator::class)->evaluateClockInRules($employee, now(), $workLocationMode)
            : ['work_location_mode' => $workLocationMode, 'late_minutes' => 0, 'late_fine_idr' => 0, 'is_saturday_incentive' => false, 'saturday_incentive_idr' => 0];

        $log = AttendanceLog::create([
            'employee_id' => $employee->id,
            'kind' => $validated['kind'],
            'at' => now(),
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'location_id' => $matchedLocation?->id,
            'face_match' => $faceScore,
            'valid' => ($isGeofenced || $isFieldWorker) && $faceVerified && !$isMock,
            'is_geofenced' => $isGeofenced,
            'attendance_mode' => $modeInfo['mode'],
            'work_location_mode' => $policyMetrics['work_location_mode'],
            'late_minutes' => $policyMetrics['late_minutes'],
            'late_fine_idr' => $policyMetrics['late_fine_idr'],
            'is_saturday_incentive' => $policyMetrics['is_saturday_incentive'],
            'saturday_incentive_idr' => $policyMetrics['saturday_incentive_idr'],
            'accuracy_m' => $validated['accuracy_m'] ?? null,
            'is_mock_location' => $isMock,
            'distance_m' => is_null($minDistance) ? null : (int) round($minDistance),
            'device_info' => $request->userAgent(),
            'notes' => $validated['notes'] ?? 'Mobile App Presensi',
        ]);

        $trackingService->recordAttendancePing($employee, $validated['kind'], (float) $validated['lat'], (float) $validated['lng'], $validated['accuracy_m'] ?? null, $isMock, $modeInfo['client_id']);

        return response()->json(['success' => true, 'data' => $log], 201);
    }

    public function leaves(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        if (!$employee) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            'data' => LeaveRequest::where('employee_id', $employee->id)->latest('created_at')->paginate(15),
        ]);
    }

    public function storeLeave(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->firstOrFail();
        $validated = $request->validate([
            'kind' => 'required|in:TAHUNAN,SAKIT,MELAHIRKAN,IZIN_KELUARGA',
            'from_date' => 'required|date|after_or_equal:today',
            'to_date' => 'required|date|after_or_equal:from_date',
        ]);

        $leave = LeaveRequest::create([
            'employee_id' => $employee->id,
            'kind' => $validated['kind'],
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'status' => 'PENDING',
        ]);

        return response()->json(['success' => true, 'data' => $leave], 201);
    }

    public function payslips(Request $request): JsonResponse
    {
        $employee = Employee::where('user_id', $request->user()->id)->first();
        if (!$employee) {
            return response()->json(['success' => true, 'data' => []]);
        }

        return response()->json([
            'success' => true,
            'data' => Payslip::with('payrollRun:id,period,status')->where('employee_id', $employee->id)->latest()->paginate(12),
        ]);
    }

    public function financeSummary(EnterpriseFinanceService $financeService): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => [
                'total_cash_bank_idr' => (float) CashBankTransaction::sum('amount'),
                'outstanding_ar_idr' => (float) ClientInvoice::whereNotIn('status', ['PAID', 'VOID', 'CANCELLED'])->sum('total_tagihan_idr'),
                'ar_aging' => $financeService->getArAgingSchedule(now())['buckets'],
                'ap_aging' => $financeService->getApAgingSchedule(now())['buckets'],
            ],
        ]);
    }

    public function invoices(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => ClientInvoice::with('client:id,name')->latest()->paginate(20),
        ]);
    }

    public function bills(): JsonResponse
    {
        return response()->json([
            'success' => true,
            'data' => VendorBill::latest()->paginate(20),
        ]);
    }

    public function approveBill(string $id, Request $request): JsonResponse
    {
        $bill = VendorBill::findOrFail($id);
        if ($bill->status !== 'PENDING') {
            return response()->json([
                'success' => false,
                'message' => "Tagihan berstatus {$bill->status} dan hanya tagihan PENDING yang dapat disetujui.",
            ], 422);
        }

        $user = $request->user();
        $makerId = AuditLog::where('object_type', 'VendorBill')
            ->where('object_id', $bill->id)
            ->where('action', 'CREATE')
            ->value('actor_id');

        if ($makerId && $makerId === $user->id && !$user->isSuperAdmin()) {
            return response()->json([
                'success' => false,
                'message' => 'Pelanggaran Segregation of Duties (SoD): Pembuat tagihan vendor tidak dapat menyetujui tagihannya sendiri.',
            ], 403);
        }

        $approvedBill = \Illuminate\Support\Facades\DB::transaction(function () use ($bill, $user) {
            $lockedBill = VendorBill::lockForUpdate()->findOrFail($bill->id);
            if ($lockedBill->status !== 'PENDING') {
                throw new \DomainException("Tagihan {$lockedBill->ref_no} sudah diproses sebelumnya.");
            }

            $lockedBill->update([
                'status' => 'APPROVED',
                'approved_by_id' => $user->id,
            ]);

            \App\Models\Approval::where('object_type', VendorBill::class)
                ->where('object_id', $lockedBill->id)
                ->update([
                    'status' => 'APPROVED',
                    'decided_by_id' => $user->id,
                    'decided_at' => now(),
                ]);

            app(\App\Services\Accounting\AccountingService::class)->recordVendorBillApproved($lockedBill->fresh(), $user->id);

            return $lockedBill->fresh();
        });

        return response()->json(['success' => true, 'data' => $approvedBill]);
    }

    public function trialBalance(Request $request, EnterpriseFinanceService $financeService): JsonResponse
    {
        $validated = $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
        ]);

        $from = !empty($validated['date_from']) ? \Carbon\Carbon::parse($validated['date_from'])->startOfDay() : now()->startOfYear();
        $to = !empty($validated['date_to']) ? \Carbon\Carbon::parse($validated['date_to'])->endOfDay() : now()->endOfDay();

        return response()->json([
            'success' => true,
            'data' => $financeService->getTrialBalance($from, $to),
        ]);
    }
}

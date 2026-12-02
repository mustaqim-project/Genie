<?php

namespace App\Http\Controllers;

use App\Models\Asset;
use App\Models\AssetAssignment;
use App\Models\AttendanceCorrection;
use App\Models\AttendanceLog;
use App\Models\BiometricConsent;
use App\Models\CashAdvance;
use App\Models\Employee;
use App\Models\EmployeeSchedule;
use App\Models\EmploymentContract;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Models\Shift;
use App\Models\ShipmentPic;
use App\Models\User;
use App\Models\WorkLocation;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\TaxTerCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Response;
use Illuminate\Validation\Rule;

class HrmController extends Controller implements HasMiddleware
{
    /**
     * RBAC Middleware mapping for HRM operations.
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hrm.view', only: [
                'index', 'showEmployee', 'showPayslip', 'exportEmployees', 
                'employeeTemplate', 'exportAttendance', 'attendanceTemplate', 'exportMonthlyAttendanceRecap',
                'showPayroll', 'exportPayrollExcel', 'exportPayrollBankCsv', 'printPayslip'
            ]),
            new Middleware('permission:hrm.manage', except: [
                'index',
                'showEmployee',
                'showPayslip',
                'showPayroll',
                'printPayslip',
                'clockAttendance',
                'storeConsent',
                'storeLeave',
                'storeOvertime',
                'exportEmployees',
                'employeeTemplate',
                'exportAttendance',
                'exportMonthlyAttendanceRecap',
                'attendanceTemplate',
                'exportPayrollExcel',
                'exportPayrollBankCsv',
            ]),
        ];
    }

    /**
     * Tampilan Utama Dashboard & Modul Operasional HRM.
     */
    public function index(Request $request)
    {
        $activeTab = $request->query('tab', 'employees');
        $search = $request->query('search');
        $teamFilter = $request->query('team');

        // 1. Data Pegawai
        $employeesQuery = Employee::with([
            'user.roles',
            'latestContract',
            'biometricConsent',
            'activeAssetAssignments.asset',
        ]);

        if ($search) {
            $employeesQuery->where(function ($q) use ($search) {
                $q->where('full_name', 'like', "%{$search}%")
                  ->orWhere('nik', 'like', "%{$search}%")
                  ->orWhere('position', 'like', "%{$search}%");
            });
        }

        if ($teamFilter) {
            $employeesQuery->where('team', $teamFilter);
        }

        $employees = $employeesQuery->orderBy('full_name')->paginate(12)->withQueryString();

        // 2. Metrics & Statistik Bento Ringkasan
        $totalEmployees = Employee::active()->count();
        $todayClockIns = AttendanceLog::today()->clockIn()->valid()->count();
        $attendanceRate = $totalEmployees > 0 ? round(($todayClockIns / $totalEmployees) * 100) : 100;
        $expiringContracts = EmploymentContract::expiringSoon(30)->count();
        $pendingLeaves = LeaveRequest::pending()->count();
        $pendingOvertimes = OvertimeRequest::pending()->count();
        $latestPayroll = PayrollRun::with('payslips')->latest()->first();
        $assignedAssets = Asset::assigned()->count();
        $totalAssets = Asset::count();

        $metrics = [
            'total_employees' => $totalEmployees,
            'today_clock_ins' => $todayClockIns,
            'attendance_rate' => $attendanceRate,
            'expiring_contracts' => $expiringContracts,
            'pending_leaves' => $pendingLeaves,
            'pending_overtimes' => $pendingOvertimes,
            'latest_payroll' => $latestPayroll,
            'assigned_assets' => $assignedAssets,
            'total_assets' => $totalAssets,
        ];

        // 3. Data Tab Presensi
        $recentAttendances = AttendanceLog::with(['employee', 'location'])
            ->latest('at')
            ->take(50)
            ->get();

        // 4. Data Tab Cuti & Alih Tugas PIC
        $leaveRequests = LeaveRequest::with(['employee.user', 'approver'])
            ->latest('created_at')
            ->take(20)
            ->get();

        // 5. Data Tab Lembur & Kasbon
        $overtimeRequests = OvertimeRequest::with(['employee', 'approver'])
            ->latest('created_at')
            ->take(15)
            ->get();

        $cashAdvances = CashAdvance::with('employee')
            ->active()
            ->latest('created_at')
            ->get();

        // 6. Data Tab Payroll (1 query paginasi, dipakai ulang untuk $payrollRuns)
        $payrolls = PayrollRun::with('payslips.employee')
            ->latest('created_at')
            ->paginate(10, ['*'], 'payrolls_page');
        $payrollRuns = $payrolls->getCollection();

        // 7. Data Tab Aset
        $assets = Asset::with(['currentAssignment.employee', 'assignments'])
            ->orderBy('code')
            ->get();

        // 8. Master Data Pendukung
        $workLocations = WorkLocation::all();
        $shifts = Shift::all();
        $teams = ['DOCUMENT', 'DO', 'TRAFFIC', 'FIELD', 'SALES', 'OPERATIONS', 'FINANCE', 'HR', 'IT', 'CS'];

        // 9. Data Tambahan Lengkap untuk Fitur COOCA CORE
        $corrections = AttendanceCorrection::with(['employee', 'attendance', 'approver'])
            ->latest('created_at')
            ->paginate(15, ['*'], 'corrections_page');
        $pendingCorrectionsCount = AttendanceCorrection::pending()->count();
        $employeeSchedules = EmployeeSchedule::with(['employee', 'shift'])
            ->latest('work_date')
            ->paginate(15, ['*'], 'schedules_page');
        $allLocations = $workLocations;
        $workShifts = $shifts;
        $loans = CashAdvance::with('employee')
            ->latest('created_at')
            ->paginate(15, ['*'], 'loans_page');

        $totalBaseSalary = 0.0;
        Employee::active()->select(['id', 'base_salary'])->orderBy('id')->chunk(200, function ($chunk) use (&$totalBaseSalary) {
            foreach ($chunk as $e) {
                $totalBaseSalary += (float) ($e->base_salary ?? 0);
            }
        });
        $totalActiveLoans = (float) CashAdvance::active()->sum('balance');
        $latestPaidPayroll = PayrollRun::where('status', 'DISBURSED')->latest('created_at')->first();
        $todayPresentCount = $todayClockIns;
        $totalStaff = $totalEmployees;
        $totalBpjsTk = round($totalBaseSalary * 0.02);
        $totalBpjsKes = round($totalBaseSalary * 0.01);

        // 10. Analitik SDM & Rekap Absensi Bulanan Skala Enterprise
        $recapYear = (int) $request->query('recap_year', now()->year);
        $recapMonth = (int) $request->query('recap_month', now()->month);
        $enterpriseHrm = app(\App\Services\Hrm\EnterpriseHrmService::class);
        $workforceAnalytics = $enterpriseHrm->getWorkforceAnalytics();
        $monthlyRecap = $enterpriseHrm->getMonthlyAttendanceRecap($recapYear, $recapMonth);

        return view('hrm.index', compact(
            'employees',
            'metrics',
            'activeTab',
            'recentAttendances',
            'leaveRequests',
            'overtimeRequests',
            'cashAdvances',
            'payrollRuns',
            'assets',
            'workLocations',
            'shifts',
            'teams',
            'corrections',
            'pendingCorrectionsCount',
            'employeeSchedules',
            'allLocations',
            'workShifts',
            'loans',
            'payrolls',
            'totalBaseSalary',
            'totalActiveLoans',
            'latestPaidPayroll',
            'todayPresentCount',
            'totalStaff',
            'totalBpjsTk',
            'totalBpjsKes',
            'workforceAnalytics',
            'monthlyRecap',
            'recapYear',
            'recapMonth'
        ));
    }

    /**
     * Tambah Pegawai Baru beserta Akun Pengguna & Kontrak Kerja.
     */
    public function storeEmployee(Request $request)
    {
        $validated = $request->validate([
            'nik' => 'required|string|unique:employees,nik|max:50',
            'full_name' => 'required|string|max:255',
            'email' => 'nullable|email|unique:users,email|max:255',
            'position' => 'required|string|max:150',
            'team' => 'required|string|max:50',
            'work_mode' => 'nullable|in:OFFICE,FIELD,HYBRID,ANYWHERE,REMOTE',
            'start_date' => 'required|date',
            'base_salary' => 'required|numeric|min:0',
            'contract_kind' => 'required|in:PKWT,PKWTT,INTERNSHIP',
            'contract_end_date' => 'nullable|date|after:start_date',
            'tax_ptkp_status' => 'nullable|string|max:20',
            'tax_id_npwp' => 'nullable|string|max:30',
        ]);

        DB::transaction(function () use ($validated, $request) {
            $user = null;
            if (!empty($validated['email'])) {
                $user = User::create([
                    'name' => $validated['full_name'],
                    'email' => $validated['email'],
                    'password' => Hash::make($request->input('password', 'password123')),
                    'job_title' => $validated['position'],
                    'department' => $validated['team'],
                    'is_active' => true,
                ]);
            }

            $defaultWorkMode = in_array(strtoupper($validated['team']), ['FIELD', 'SALES', 'TRAFFIC', 'DO'], true) ? 'FIELD' : 'OFFICE';

            $employee = Employee::create([
                'nik' => $validated['nik'],
                'user_id' => $user?->id,
                'full_name' => $validated['full_name'],
                'position' => $validated['position'],
                'team' => $validated['team'],
                'work_mode' => $validated['work_mode'] ?? $defaultWorkMode,
                'start_date' => $validated['start_date'],
                'status' => 'ACTIVE',
                'base_salary' => $validated['base_salary'],
                'tax_ptkp_status' => $validated['tax_ptkp_status'] ?? 'TK/0',
                'tax_id_npwp' => $validated['tax_id_npwp'] ?? null,
            ]);

            if ($user) {
                $user->employee_id = $employee->id;
                $user->save();
            }

            // Buat Kontrak Kerja Awal
            EmploymentContract::create([
                'employee_id' => $employee->id,
                'kind' => $validated['contract_kind'],
                'number' => 'CTR/' . $employee->nik . '/' . date('Y'),
                'start_date' => $validated['start_date'],
                'end_date' => $validated['contract_kind'] === 'PKWT' ? ($validated['contract_end_date'] ?? Carbon::parse($validated['start_date'])->addYear()) : null,
            ]);

            // Buat Saldo Cuti Tahunan Default
            LeaveBalance::create([
                'employee_id' => $employee->id,
                'year' => (int) date('Y'),
                'kind' => 'TAHUNAN',
                'balance' => 12.0,
            ]);
        });

        return redirect()->route('hrm.index', ['tab' => 'employees'])
            ->with('success', "Pegawai {$validated['full_name']} ({$validated['nik']}) berhasil didaftarkan.");
    }

    /**
     * Tampilkan Detail Profil Pegawai.
     */
    public function showEmployee(Employee $employee)
    {
        $employee->load([
            'user.roles',
            'contracts',
            'documents',
            'biometricConsent',
            'leaveBalances',
            'activeAssetAssignments.asset',
            'payslips.run',
        ]);

        return response()->json($employee);
    }

    /**
     * Perbarui Data Pegawai & Kebijakan Lokasi Absen.
     */
    public function updateEmployee(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'nik' => ['nullable', 'string', 'max:50', \Illuminate\Validation\Rule::unique('employees', 'nik')->ignore($employee->id)],
            'full_name' => 'required|string|max:255',
            'email' => [
                'nullable',
                'email',
                'max:255',
                $employee->user
                    ? \Illuminate\Validation\Rule::unique('users', 'email')->ignore($employee->user->id)
                    : 'unique:users,email',
            ],
            'phone' => 'nullable|string|max:30',
            'position' => 'required|string|max:150',
            'team' => 'required|string|max:50',
            'work_mode' => 'nullable|in:OFFICE,FIELD,HYBRID,ANYWHERE,REMOTE',
            'base_salary' => 'required|numeric|min:0',
            'bank_name' => 'nullable|string|max:50',
            'bank_account_number' => 'nullable|string|max:50',
            'bank_account_holder' => 'nullable|string|max:150',
            'tax_ptkp_status' => 'nullable|string|max:20',
            'tax_id_npwp' => 'nullable|string|max:30',
            'start_date' => 'nullable|date',
            'status' => 'required|in:ACTIVE,INACTIVE,RESIGNED,TERMINATED',
        ]);

        if (empty($validated['nik'])) {
            unset($validated['nik']);
        }
        if (empty($validated['work_mode'])) {
            unset($validated['work_mode']);
        }
        if (empty($validated['start_date'])) {
            unset($validated['start_date']);
        }
        $email = $validated['email'] ?? null;
        unset($validated['email']);

        foreach (['phone', 'bank_name', 'bank_account_number', 'bank_account_holder', 'tax_ptkp_status', 'tax_id_npwp'] as $optField) {
            if (!$request->has($optField)) {
                unset($validated[$optField]);
            }
        }

        $employee->update($validated);

        if ($employee->user) {
            $userPayload = [
                'name' => $validated['full_name'],
                'job_title' => $validated['position'],
                'department' => $validated['team'],
                'is_active' => $validated['status'] === 'ACTIVE',
            ];
            if ($request->has('phone')) {
                $userPayload['phone'] = $validated['phone'];
            }
            if (!empty($email)) {
                $userPayload['email'] = strtolower(trim($email));
            }
            $employee->user->update($userPayload);
        }

        return redirect()->route('hrm.index', ['tab' => 'employees'])
            ->with('success', "Data pegawai {$employee->full_name} berhasil diperbarui ({$employee->attendance_location_label}).");
    }

    /**
     * Ubah cepat kebijakan lokasi absen per pegawai (Lokasi Kantor vs Bebas Lokasi / Dimana Saja).
     */
    public function updateEmployeeAttendanceMode(Request $request, Employee $employee)
    {
        $validated = $request->validate([
            'work_mode' => 'required|in:OFFICE,FIELD,HYBRID,ANYWHERE,REMOTE',
        ]);

        $employee->update(['work_mode' => $validated['work_mode']]);

        return redirect()->route('hrm.index', ['tab' => 'employees'])
            ->with('success', "Lokasi absen {$employee->full_name} diubah menjadi: {$employee->attendance_location_label}.");
    }

    /**
     * Set massal kebijakan lokasi absen seluruh pegawai aktif (Lokasi Kantor vs Bebas Lokasi).
     */
    public function bulkUpdateAttendanceMode(Request $request)
    {
        $validated = $request->validate([
            'work_mode' => 'required|in:OFFICE,ANYWHERE,FIELD,HYBRID',
        ]);

        $count = Employee::active()->update(['work_mode' => $validated['work_mode']]);
        $label = match ($validated['work_mode']) {
            'ANYWHERE', 'FIELD' => 'Bebas Lokasi (Dimana Saja)',
            'HYBRID' => 'Fleksibel (Kantor & Dimana Saja)',
            default => 'Lokasi Kantor (Wajib Geofence)',
        };

        return redirect()->route('hrm.index', ['tab' => 'employees'])
            ->with('success', "Kebijakan lokasi absen {$count} pegawai aktif diperbarui menjadi: {$label}.");
    }

    /**
     * Validasi otorisasi aksi kepegawaian mandiri / admin HRM (anti-IDOR).
     */
    private function authorizeEmployeeAction(string $targetEmployeeId): void
    {
        $user = auth()->user();
        if (!$user) {
            abort(401, 'Unauthenticated.');
        }

        if ($user->hasPermission('hrm.manage')) {
            return;
        }

        $ownEmployeeId = $user->employee_id ?: Employee::where('user_id', $user->id)->value('id');
        if (!$ownEmployeeId || $ownEmployeeId !== $targetEmployeeId) {
            abort(403, 'Akses ditolak: Anda hanya dapat memproses data kepegawaian milik Anda sendiri.');
        }
    }

    /**
     * Rekam Absensi GPS Geofencing & Verifikasi Wajah.
     * Sesuai UU PDP No. 27/2022, persetujuan pemrosesan data biometrik wajib valid.
     */
    public function clockAttendance(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'kind' => 'required|in:CLOCK_IN,CLOCK_OUT',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'accuracy_m' => 'nullable|integer|min:0|max:10000',
            'is_mock_location' => 'nullable|boolean',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->authorizeEmployeeAction($validated['employee_id']);

        $employee = Employee::findOrFail($validated['employee_id']);

        // 1. Kepatuhan UU PDP No. 27/2022: Validasi Persetujuan Biometrik
        if (!$employee->hasValidBiometricConsent()) {
            return back()->with('error', "Persetujuan pemrosesan data biometrik wajah (UU PDP No. 27/2022) untuk {$employee->full_name} belum disetujui atau sudah dicabut.");
        }

        // 2. Geofencing GPS Radius Check
        $locations = WorkLocation::active()->get();
        $matchedLocation = null;
        $isWithinAnyGeofence = false;
        $minDistance = null;

        foreach ($locations as $loc) {
            if ($loc->lat && $loc->lng) {
                $dist = \App\Services\Tracking\FieldTrackingService::haversineMeters(
                    (float) $validated['lat'],
                    (float) $validated['lng'],
                    (float) $loc->lat,
                    (float) $loc->lng
                );
                if (is_null($minDistance) || $dist < $minDistance) {
                    $minDistance = $dist;
                }
                if ($loc->isWithinRadius($validated['lat'], $validated['lng'])) {
                    $matchedLocation = $loc;
                    $isWithinAnyGeofence = true;
                    $minDistance = $dist;
                    break;
                }
            }
        }

        $isFieldWorker = $employee->isFieldWorker();
        $trackingService = app(\App\Services\Tracking\FieldTrackingService::class);
        $modeInfo = $trackingService->resolveFieldAttendanceMode(
            $employee,
            (float) $validated['lat'],
            (float) $validated['lng'],
            $isWithinAnyGeofence
        );

        $isMock = (bool) ($validated['is_mock_location'] ?? false);
        $clockAt = now();
        $workLocationMode = strtoupper((string) $request->input('work_location_mode', $employee->work_mode === 'REMOTE' ? 'WFH' : 'WFO'));
        $policyMetrics = $validated['kind'] === 'CLOCK_IN'
            ? app(\App\Services\Hrm\HrmPolicyCalculator::class)->evaluateClockInRules($employee, $clockAt, $workLocationMode)
            : ['work_location_mode' => $workLocationMode, 'late_minutes' => 0, 'late_fine_idr' => 0, 'is_saturday_incentive' => false, 'saturday_incentive_idr' => 0];

        // Verifikasi Biometrik Wajah Riil Server-Side (Fail-Closed jika wajah sudah terdaftar)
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

        $isValid = ($isWithinAnyGeofence || $isFieldWorker) && $faceVerified && !$isMock;

        // Simpan log absensi
        $log = AttendanceLog::create([
            'employee_id' => $employee->id,
            'kind' => $validated['kind'],
            'at' => now(),
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'location_id' => $matchedLocation?->id,
            'face_match' => $faceScore,
            'valid' => $isValid,
            'is_geofenced' => $isWithinAnyGeofence,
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
            'notes' => $validated['notes'] ?? null,
        ]);

        // Catat ke jejak rute jika pegawai adalah tim lapangan/sales
        $trackingService->recordAttendancePing(
            $employee,
            $validated['kind'],
            (float) $validated['lat'],
            (float) $validated['lng'],
            $validated['accuracy_m'] ?? null,
            $isMock,
            $modeInfo['client_id']
        );

        $locationName = $matchedLocation
            ? $matchedLocation->name
            : ($isFieldWorker ? "Mode Lapangan ({$modeInfo['mode']})" : 'Luar Radius Kantor/Pelabuhan TPS');
        $statusMsg = ($isWithinAnyGeofence || $isFieldWorker)
            ? 'Valid di ' . $locationName
            : 'Peringatan: Koordinat berada di ' . $locationName;

        return redirect()->route('hrm.index', ['tab' => 'attendance'])
            ->with(($isWithinAnyGeofence || $isFieldWorker) && !$isMock ? 'success' : 'warning', "Presensi {$validated['kind']} {$employee->full_name} berhasil direkam. ({$statusMsg})");
    }

    /**
     * Rekam Formulir Persetujuan Pemrosesan Biometrik Wajah UU PDP No. 27/2022.
     */
    public function storeConsent(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'agree' => 'required|accepted',
        ]);

        $this->authorizeEmployeeAction($validated['employee_id']);

        BiometricConsent::updateOrCreate(
            ['employee_id' => $validated['employee_id']],
            [
                'consent_at' => now(),
                'revoked_at' => null,
                'retention_until' => now()->addYears(2)->toDateString(),
            ]
        );

        return redirect()->route('hrm.index', ['tab' => 'attendance'])
            ->with('success', 'Persetujuan pemrosesan data biometrik wajah UU PDP No. 27/2022 berhasil dicatat.');
    }

    /**
     * Pengajuan Permohonan Cuti Karyawan.
     */
    public function storeLeave(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'kind' => 'required|string|in:TAHUNAN,SAKIT,MELAHIRKAN,IZIN_KELUARGA',
            'from_date' => 'required|date|after_or_equal:today',
            'to_date' => 'required|date|after_or_equal:from_date',
        ]);

        $this->authorizeEmployeeAction($validated['employee_id']);

        LeaveRequest::create([
            'employee_id' => $validated['employee_id'],
            'kind' => $validated['kind'],
            'from_date' => $validated['from_date'],
            'to_date' => $validated['to_date'],
            'status' => 'PENDING',
        ]);

        return redirect()->route('hrm.index', ['tab' => 'leaves'])
            ->with('success', 'Permohonan cuti berhasil diajukan dan menunggu persetujuan atasan.');
    }

    /**
     * Setujui Cuti & Otomatis Alihkan Tugas PIC Operasional Forwarder ke Backup PIC.
     */
    public function approveLeave(Request $request, LeaveRequest $leaveRequest)
    {
        if (!$leaveRequest->isPending()) {
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => 'Permohonan cuti ini sudah diproses sebelumnya.'], 422);
            }
            return back()->with('error', 'Permohonan cuti ini sudah diproses sebelumnya.');
        }

        $employee = $leaveRequest->employee;
        $actor = auth()->user();
        if ($actor && !$actor->isSuperAdmin() && $employee?->user_id && (string) $employee->user_id === (string) $actor->id) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => 'Pelanggaran SoD: Karyawan tidak boleh menyetujui cutinya sendiri.'], 403)
                : back()->with('error', 'Pelanggaran SoD: Karyawan tidak boleh menyetujui cutinya sendiri.');
        }
        $reassignedCount = 0;

        try {
            DB::transaction(function () use ($leaveRequest, $employee, &$reassignedCount) {
                $lockedLeave = LeaveRequest::lockForUpdate()->findOrFail($leaveRequest->id);
                if (!$lockedLeave->isPending()) {
                    throw new \DomainException('Permohonan cuti ini sudah diproses sebelumnya.');
                }

                // 1. Validasi & Kurangi Saldo Hak Cuti Tahunan SEBELUM status menjadi APPROVED
                if ($lockedLeave->kind === 'TAHUNAN') {
                    $duration = (float) $lockedLeave->duration_days;
                    $targetYear = (int) ($lockedLeave->from_date?->year ?? date('Y'));
                    $leaveBalance = LeaveBalance::where('employee_id', $employee->id)
                        ->where('year', $targetYear)
                        ->where('kind', 'TAHUNAN')
                        ->lockForUpdate()
                        ->first();

                    if (!$leaveBalance || !$leaveBalance->deduct($duration)) {
                        throw new \DomainException("Saldo cuti tahunan {$employee->full_name} untuk tahun {$targetYear} tidak mencukupi atau belum tersedia.");
                    }
                }

                // 2. Setujui Permohonan Cuti
                $lockedLeave->update([
                    'status' => 'APPROVED',
                    'approver_id' => auth()->id(),
                ]);

                // 3. LOGISTIK FORWARDER AUTO-REASSIGN:
                // Jika pegawai ini adalah PIC operasional pada shipment aktif, alihkan ke backup_id
                if ($employee->user_id) {
                    $activePics = ShipmentPic::where('user_id', $employee->user_id)
                        ->whereNotNull('backup_id')
                        ->get();

                    foreach ($activePics as $pic) {
                        if ($pic->reassignToBackup()) {
                            $reassignedCount++;
                        }
                    }
                }
            });
        } catch (\DomainException $e) {
            if ($request->expectsJson()) {
                return response()->json([
                    'success' => false,
                    'message' => $e->getMessage(),
                ], 422);
            }
            return back()->with('error', $e->getMessage());
        }

        $reassignNotice = $reassignedCount > 0
            ? " Berhasil mengalihkan {$reassignedCount} penugasan PIC shipment ke staf cadangan (backup PIC) secara otomatis."
            : '';

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Permohonan cuti {$employee->full_name} telah disetujui.{$reassignNotice}",
            ]);
        }

        return redirect()->route('hrm.index', ['tab' => 'leaves'])
            ->with('success', "Permohonan cuti {$employee->full_name} telah disetujui.{$reassignNotice}");
    }

    /**
     * Tolak Permohonan Cuti.
     */
    public function rejectLeave(Request $request, LeaveRequest $leaveRequest)
    {
        if (!$leaveRequest->isPending()) {
            return back()->with('error', 'Hanya permohonan cuti berstatus PENDING yang dapat ditolak.');
        }

        $leaveRequest->update([
            'status' => 'REJECTED',
            'approver_id' => auth()->id(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'leaves'])
            ->with('info', "Permohonan cuti {$leaveRequest->employee->full_name} telah ditolak.");
    }

    /**
     * Pengajuan Lembur.
     */
    public function storeOvertime(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'work_date' => 'required|date',
            'hours' => 'required|numeric|min:0.5|max:12',
            'start_time' => 'nullable|string|max:10',
            'end_time' => 'nullable|string|max:10',
            'notes' => 'nullable|string|max:500',
        ]);

        $this->authorizeEmployeeAction($validated['employee_id']);

        $calc = app(\App\Services\Hrm\HrmPolicyCalculator::class)->calculateOvertimePay((float) $validated['hours']);

        OvertimeRequest::create([
            'employee_id' => $validated['employee_id'],
            'work_date' => $validated['work_date'],
            'hours' => $validated['hours'],
            'start_time' => $validated['start_time'] ?? null,
            'end_time' => $validated['end_time'] ?? null,
            'notes' => $validated['notes'] ?? null,
            'computed_incentive_idr' => $calc['incentive_idr'],
            'computed_meal_idr' => $calc['meal_idr'],
            'status' => 'PENDING',
        ]);

        return redirect()->route('hrm.index', ['tab' => 'overtime'])
            ->with('success', 'Pengajuan lembur berhasil dicatat (Upah: Rp ' . number_format($calc['total_idr'], 0, ',', '.') . ').');
    }

    /**
     * Setujui Lembur.
     */
    public function approveOvertime(OvertimeRequest $overtimeRequest)
    {
        if ($overtimeRequest->status !== 'PENDING') {
            return back()->with('error', "Lembur sudah berstatus {$overtimeRequest->status}.");
        }
        $actor = auth()->user();
        if ($actor && !$actor->isSuperAdmin() && $overtimeRequest->employee?->user_id && (string) $overtimeRequest->employee->user_id === (string) $actor->id) {
            return back()->with('error', 'Pelanggaran SoD: Karyawan tidak boleh menyetujui lemburnya sendiri.');
        }

        $overtimeRequest->update([
            'status' => 'APPROVED',
            'approver_id' => auth()->id(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'overtime'])
            ->with('success', "Lembur {$overtimeRequest->employee->full_name} ({$overtimeRequest->hours} jam) telah disetujui.");
    }

    /**
     * Tolak Lembur.
     */
    public function rejectOvertime(OvertimeRequest $overtimeRequest)
    {
        if ($overtimeRequest->status !== 'PENDING') {
            return back()->with('error', "Lembur sudah berstatus {$overtimeRequest->status}.");
        }

        $overtimeRequest->update([
            'status' => 'REJECTED',
            'approver_id' => auth()->id(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'overtime'])
            ->with('info', 'Pengajuan lembur telah ditolak.');
    }

    /**
     * Pengajuan Kasbon Pegawai.
     */
    public function storeCashAdvance(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'amount' => 'required|numeric|min:100000',
            'installments' => 'required|integer|min:1|max:12',
        ]);

        CashAdvance::create([
            'employee_id' => $validated['employee_id'],
            'amount' => $validated['amount'],
            'installments' => $validated['installments'],
            'balance' => $validated['amount'],
            'status' => 'PENDING_APPROVAL',
        ]);

        return redirect()->route('hrm.index', ['tab' => 'loans'])
            ->with('success', 'Permohonan kasbon pegawai berhasil diajukan dan menunggu persetujuan.');
    }

    /**
     * Generate Siklus Payroll Otomatis (Perhitungan Kompensasi Forwarder & Potongan).
     */
    public function generatePayrollRun(Request $request)
    {
        $validated = $request->validate([
            'period' => 'required|string|regex:/^\d{4}-\d{2}$/|unique:payroll_runs,period',
        ]);

        $period = $validated['period'];
        $isDecember = str_ends_with($period, '-12');
        $year = (int) substr($period, 0, 4);
        $month = (int) substr($period, 5, 2);
        $policyCalc = app(\App\Services\Hrm\HrmPolicyCalculator::class);
        $cutOff = $policyCalc->getCutOffDateRange($year, $month);
        $taxReconService = $isDecember ? app(\App\Services\Hrm\AnnualTaxReconciliationService::class) : null;

        DB::transaction(function () use ($period, $isDecember, $year, $taxReconService, $cutOff, $policyCalc) {
            $payrollRun = PayrollRun::create([
                'period' => $period,
                'status' => 'DRAFT',
                'approved_by_id' => null,
            ]);

            $activeAdvancesByEmp = CashAdvance::active()->get()->keyBy('employee_id');
            $otByEmp = OvertimeRequest::where('status', 'APPROVED')
                ->whereBetween('work_date', [$cutOff['start']->toDateString(), $cutOff['end']->toDateString()])
                ->get()
                ->groupBy('employee_id');
            $attByEmp = AttendanceLog::where('kind', 'CLOCK_IN')
                ->whereBetween('at', [$cutOff['start'], $cutOff['end']])
                ->get(['employee_id', 'late_fine_idr', 'saturday_incentive_idr'])
                ->groupBy('employee_id');
            $now = now();
            $payslipLinesBatch = [];

            Employee::active()->orderBy('id')->chunk(200, function ($activeEmployees) use ($payrollRun, $activeAdvancesByEmp, $otByEmp, $attByEmp, $now, &$payslipLinesBatch, $isDecember, $year, $taxReconService, $policyCalc) {
                foreach ($activeEmployees as $emp) {
                    $base = (float) $emp->base_salary;
                    $allowanceMeal = 1200000;
                    $allowanceTransport = 800000;
                    $allowanceCustoms = ($emp->team === 'DOCUMENT' || $emp->team === 'FIELD') ? 1500000 : 0;

                    $otPay = 0.0;
                    foreach ($otByEmp->get($emp->id, collect()) as $ot) {
                        $lineSum = (float) ($ot->computed_incentive_idr ?? 0) + (float) ($ot->computed_meal_idr ?? 0);
                        if ($lineSum <= 0 && (float) $ot->hours > 0) {
                            $lineSum = $policyCalc->calculateOvertimePay((float) $ot->hours)['total_idr'];
                        }
                        $otPay += $lineSum;
                    }

                    $saturdayIncentive = (float) $attByEmp->get($emp->id, collect())->sum('saturday_incentive_idr');
                    $lateFineDeduction = (float) $attByEmp->get($emp->id, collect())->sum('late_fine_idr');

                    $gross = $base + $allowanceMeal + $allowanceTransport + $allowanceCustoms + $otPay + $saturdayIncentive;

                    // 1. Hitung Rincian BPJS Karyawan & BPJS Perusahaan (Plafon Kes Rp12jt, JP Rp11.086.300)
                    $bpjs = TaxTerCalculatorService::calculateBpjs($base);
                    $totalEmployeeBpjs = $bpjs['employee']['total'];

                    // Premi perusahaan yang menjadi komponen bruto pajak
                    $companyPremiums = $bpjs['company']['kes'] + $bpjs['company']['jkk'] + $bpjs['company']['jkm'];

                    // 2. Hitung PPh 21: Rekonsiliasi Pasal 17 Akhir Tahun untuk Desember, atau TER PMK 168/2023 untuk Jan-Nov
                    if ($isDecember && $taxReconService !== null) {
                        $recon = $taxReconService->calculateDecemberPayrollPph21(
                            $emp,
                            $year,
                            $gross,
                            (float) $bpjs['employee']['jht'],
                            (float) $bpjs['employee']['jp']
                        );
                        $deductPph21 = (float) $recon['pph21'];
                        $pphLabel = "Pajak Penghasilan PPh 21 (Rekonsiliasi Akhir Tahun {$year})";
                    } else {
                        $taxResult = TaxTerCalculatorService::calculatePph21(
                            cashEarnings: $gross,
                            companyPremiums: $companyPremiums,
                            ptkp: $emp->tax_ptkp_status ?? 'TK/0',
                            hasNpwp: !empty($emp->tax_id_npwp)
                        );
                        $deductPph21 = $taxResult['pph21'];
                        $pphLabel = "Pajak Penghasilan PPh 21 (TER {$taxResult['category']} " . number_format($taxResult['rate_percent'], 2) . "%)";
                    }

                    // 3. Cek cicilan kasbon aktif (preloaded)
                    $activeAdvance = $activeAdvancesByEmp->get($emp->id);
                    $deductKasbon = 0;
                    if ($activeAdvance && $activeAdvance->installments > 0) {
                        $installmentValue = round($activeAdvance->amount / $activeAdvance->installments);
                        $deductKasbon = min($installmentValue, (float) $activeAdvance->balance);
                    }

                    $deductions = $totalEmployeeBpjs + $deductKasbon + $deductPph21 + $lateFineDeduction;
                    $net = max(0, $gross - $deductions);

                    $slip = Payslip::create([
                        'run_id' => $payrollRun->id,
                        'employee_id' => $emp->id,
                        'gross' => $gross,
                        'net' => $net,
                        'deductions' => $deductions,
                    ]);

                    $pushLine = function (string $label, string $kind, float $amount) use (&$payslipLinesBatch, $slip, $now) {
                        $payslipLinesBatch[] = [
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'payslip_id' => $slip->id,
                            'label' => $label,
                            'kind' => $kind,
                            'amount' => $amount,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    };

                    $pushLine('Gaji Pokok Pegawai', 'ALLOWANCE', $base);
                    $pushLine('Uang Makan & Operasional Harian', 'ALLOWANCE', $allowanceMeal);
                    $pushLine('Tunjangan Transportasi Pelabuhan', 'ALLOWANCE', $allowanceTransport);

                    if ($allowanceCustoms > 0) {
                        $pushLine('Insentif Sertifikasi Ahli PPJK & Behandle', 'ALLOWANCE', $allowanceCustoms);
                    }
                    if ($otPay > 0) {
                        $pushLine('Upah Lembur & Uang Makan Lembur (Cut-Off tgl 25)', 'ALLOWANCE', $otPay);
                    }
                    if ($saturdayIncentive > 0) {
                        $pushLine('Insentif Kehadiran Kantor Hari Sabtu (WFO)', 'ALLOWANCE', $saturdayIncentive);
                    }

                    $pushLine('Potongan Iuran JHT BPJS Ketenagakerjaan (2%)', 'DEDUCTION', $bpjs['employee']['jht']);
                    $pushLine('Potongan Iuran JP BPJS Ketenagakerjaan (1%)', 'DEDUCTION', $bpjs['employee']['jp']);
                    $pushLine('Potongan Iuran BPJS Kesehatan (1%)', 'DEDUCTION', $bpjs['employee']['kes']);

                    if ($isDecember || $deductPph21 > 0) {
                        $pushLine($pphLabel, 'DEDUCTION', $bpjs['employee']['total'] >= 0 ? $deductPph21 : 0);
                    }

                    if ($deductKasbon > 0) {
                        $pushLine('Potongan Cicilan Kasbon Pegawai', 'DEDUCTION', $deductKasbon);
                    }

                    if ($lateFineDeduction > 0) {
                        $pushLine('Potongan Denda Keterlambatan (Cut-Off tgl 25)', 'DEDUCTION', $lateFineDeduction);
                    }

                    $pushLine('Tanggungan BPJS Dibayar Perusahaan (JHT, JP, Kes, JKK, JKM)', 'COMPANY_BPJS', $bpjs['company']['total']);
                }
            });

            foreach (array_chunk($payslipLinesBatch, 500) as $batch) {
                PayslipLine::insert($batch);
            }
        });

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Periode payroll {$period} berhasil digenerate dengan kalkulasi TER PMK 168/2023 & BPJS 2026.");
    }

    /**
     * Setujui Periode Payroll.
     */
    public function approvePayrollRun(PayrollRun $payrollRun)
    {
        if ($payrollRun->status !== 'DRAFT') {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('error', "Payroll periode {$payrollRun->period} berstatus {$payrollRun->status} dan tidak dapat di-approve ulang.");
        }

        $payrollRun->update([
            'status' => 'APPROVED',
            'approved_by_id' => auth()->id(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Payroll periode {$payrollRun->period} berhasil disetujui.");
    }

    /**
     * Pencairan Resmi Payroll (Disburse), Potong Kasbon & Terbitkan Jurnal Akuntansi Otomatis.
     */
    public function disbursePayrollRun(PayrollRun $payrollRun)
    {
        $alreadyDisbursed = false;
        $notApproved = false;

        DB::transaction(function () use ($payrollRun, &$alreadyDisbursed, &$notApproved) {
            $lockedRun = PayrollRun::with('payslips')->lockForUpdate()->findOrFail($payrollRun->id);
            if ($lockedRun->status === 'DISBURSED') {
                $alreadyDisbursed = true;
                return;
            }
            if ($lockedRun->status !== 'APPROVED') {
                $notApproved = true;
                return;
            }

            $lockedRun->update(['status' => 'DISBURSED']);

            // 1. Potong saldo cicilan kasbon yang tercatat di payslip lines
            foreach ($lockedRun->payslips as $slip) {
                $kasbonLine = $slip->lines()->where('label', 'like', '%Kasbon%')->first();
                if ($kasbonLine) {
                    $advance = CashAdvance::where('employee_id', $slip->employee_id)->active()->lockForUpdate()->first();
                    if ($advance) {
                        $advance->deductInstallment((float) $kasbonLine->amount);
                    }
                }
            }

            // 2. Terbitkan Jurnal Akuntansi Penggajian Lengkap (Debit Beban Gaji & BPJS, Kredit Kas/Bank & Hutang Pajak)
            app(AccountingService::class)->recordPayrollDisbursement($lockedRun);
        });

        if ($notApproved) {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('error', "Payroll periode {$payrollRun->period} harus berstatus APPROVED sebelum dicairkan.");
        }

        if ($alreadyDisbursed) {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('info', "Payroll periode {$payrollRun->period} sudah dicairkan sebelumnya.");
        }

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Payroll periode {$payrollRun->period} berhasil dicairkan (DISBURSED) dan jurnal umum telah terbentuk secara otomatis.");
    }

    /**
     * Tampilkan Detail Slip Gaji.
     */
    public function showPayslip(Payslip $payslip)
    {
        $payslip->load(['employee', 'run', 'lines']);
        return response()->json($payslip);
    }

    /**
     * Tambah Aset Inventaris Baru.
     */
    public function storeAsset(Request $request)
    {
        $validated = $request->validate([
            'code' => 'required|string|unique:assets,code|max:50',
            'name' => 'required|string|max:255',
            'purchase_value' => 'nullable|numeric|min:0',
        ]);

        Asset::create([
            'code' => $validated['code'],
            'name' => $validated['name'],
            'purchase_value' => $validated['purchase_value'] ?? 0,
            'status' => 'AVAILABLE',
        ]);

        return redirect()->route('hrm.index', ['tab' => 'assets'])
            ->with('success', "Aset inventaris {$validated['code']} berhasil ditambahkan.");
    }

    /**
     * Serah Terima Peminjaman Aset ke Pegawai.
     */
    public function assignAsset(Request $request, Asset $asset)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'assigned_at' => 'required|date',
        ]);

        try {
            DB::transaction(function () use ($asset, $validated) {
                $lockedAsset = Asset::lockForUpdate()->findOrFail($asset->id);
                if ($lockedAsset->status === 'ASSIGNED' || AssetAssignment::where('asset_id', $lockedAsset->id)->whereNull('returned_at')->exists()) {
                    throw new \DomainException("Aset {$lockedAsset->code} masih berstatus ASSIGNED kepada pegawai lain dan belum dikembalikan.");
                }

                AssetAssignment::create([
                    'asset_id' => $lockedAsset->id,
                    'employee_id' => $validated['employee_id'],
                    'assigned_at' => $validated['assigned_at'],
                    'returned_at' => null,
                ]);

                $lockedAsset->update(['status' => 'ASSIGNED']);
            });
        } catch (\DomainException $e) {
            return redirect()->route('hrm.index', ['tab' => 'assets'])->with('error', $e->getMessage());
        }

        return redirect()->route('hrm.index', ['tab' => 'assets'])
            ->with('success', "Aset {$asset->code} berhasil diserahterimakan.");
    }

    /**
     * Pengembalian Aset Inventaris.
     */
    public function returnAsset(AssetAssignment $assignment)
    {
        DB::transaction(function () use ($assignment) {
            $assignment->update(['returned_at' => now()->toDateString()]);
            $assignment->asset->update(['status' => 'AVAILABLE']);
        });

        return redirect()->route('hrm.index', ['tab' => 'assets'])
            ->with('success', "Aset {$assignment->asset->code} berhasil dikembalikan ke status AVAILABLE.");
    }

    /**
     * Tambah Titik Geofencing Lokasi Kerja (Kantor / Pelabuhan).
     */
    public function storeLocation(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'radius_m' => 'required|integer|min:20|max:5000',
            'address' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        WorkLocation::create([
            'name' => $validated['name'],
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'radius_m' => $validated['radius_m'],
            'address' => $validated['address'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
            'valid_from' => now()->toDateString(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'locations'])
            ->with('success', "Titik geofencing {$validated['name']} berhasil ditambahkan.");
    }

    /**
     * Update Titik Geofencing Lokasi Kerja.
     */
    public function updateLocation(Request $request, WorkLocation $location)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:255',
            'lat' => 'required|numeric|between:-90,90',
            'lng' => 'required|numeric|between:-180,180',
            'radius_m' => 'required|integer|min:20|max:5000',
            'address' => 'nullable|string|max:500',
            'is_active' => 'nullable|boolean',
        ]);

        $location->update([
            'name' => $validated['name'],
            'lat' => $validated['lat'],
            'lng' => $validated['lng'],
            'radius_m' => $validated['radius_m'],
            'address' => $validated['address'] ?? null,
            'is_active' => $request->has('is_active') ? $request->boolean('is_active') : true,
        ]);

        return redirect()->route('hrm.index', ['tab' => 'locations'])
            ->with('success', "Titik geofencing {$location->name} berhasil diperbarui.");
    }

    /**
     * Hapus Titik Geofencing.
     */
    public function destroyLocation(WorkLocation $location)
    {
        $name = $location->name;
        $location->delete();

        return redirect()->route('hrm.index', ['tab' => 'locations'])
            ->with('success', "Lokasi geofencing {$name} berhasil dihapus.");
    }

    /**
     * Hapus Data Pegawai.
     */
    public function destroyEmployee(Employee $employee)
    {
        $name = $employee->full_name;
        DB::transaction(function () use ($employee) {
            $locked = Employee::lockForUpdate()->findOrFail($employee->id);
            $locked->update(['status' => 'INACTIVE']);
            $locked->delete();
        });

        return redirect()->route('hrm.index', ['tab' => 'employees'])
            ->with('success', "Pegawai {$name} berhasil dinonaktifkan (arsip soft-delete).");
    }

    /**
     * Export Data Pegawai ke Format CSV (Excel Compatible).
     */
    public function exportEmployees()
    {
        $filename = 'employees_export_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
            'Pragma' => 'no-cache',
            'Cache-Control' => 'must-revalidate, post-check=0, pre-check=0',
            'Expires' => '0',
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF)); // UTF-8 BOM
            fputcsv($file, [
                'NIK', 'NAMA_LENGKAP', 'JABATAN', 'DIVISI_TIM', 'MODE_KERJA', 'STATUS_KONTRAK',
                'GAJI_POKOK', 'BANK', 'NO_REKENING', 'ATAS_NAMA', 'BPJS_TK', 'BPJS_KES', 'STATUS_PTKP', 'STATUS_AKTIF'
            ]);

            Employee::with('latestContract')->orderBy('full_name')->chunk(250, function ($employees) use ($file) {
                foreach ($employees as $emp) {
                    fputcsv($file, [
                        $emp->nik,
                        $emp->full_name,
                        $emp->position,
                        $emp->team,
                        $emp->work_mode ?? 'OFFICE',
                        $emp->latestContract?->kind ?? 'PKWT',
                        (float) ($emp->base_salary ?? 0),
                        $emp->bank_name ?? 'BCA',
                        $emp->bank_account_number ?? '',
                        $emp->bank_account_holder ?? $emp->full_name,
                        $emp->bpjs_tk_number ?? '',
                        $emp->bpjs_kes_number ?? '',
                        $emp->tax_ptkp_status ?? 'TK/0',
                        $emp->status,
                    ]);
                }
            });
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Download Template CSV untuk Import Pegawai.
     */
    public function employeeTemplate()
    {
        $filename = 'template_import_karyawan_genie.csv';
        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, [
                'NIK', 'NAMA_LENGKAP', 'EMAIL', 'JABATAN', 'DIVISI_TIM', 'GAJI_POKOK', 
                'TANGGAL_MASUK', 'JENIS_KONTRAK', 'BANK', 'NO_REKENING', 'BPJS_TK', 'BPJS_KES'
            ]);
            fputcsv($file, [
                'GENIE-00101', 'Ahmad Fadillah', 'ahmad@genie-logistics.test', 'Customs Specialist PPJK', 'DOCUMENT', '7500000',
                '2025-01-15', 'PKWT', 'BCA', '1234567890', '00012345678', '00087654321'
            ]);
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Import Pegawai dari File CSV / Excel.
     */
    public function previewEmployeeImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        $header = fgetcsv($handle);

        $rows = [];
        $validCount = 0;
        $duplicateCount = 0;
        $existingNiks = Employee::pluck('nik')->toArray();

        $rowIndex = 1;
        while (($row = fgetcsv($handle)) !== false) {
            if (empty(array_filter($row))) continue;
            $rowIndex++;
            $nik = trim($row[0] ?? '');
            $name = trim($row[1] ?? '');
            $email = trim($row[2] ?? '');
            $position = trim($row[3] ?? 'Staff');
            $team = trim($row[4] ?? 'OPERATIONS');
            $salary = (float) (preg_replace('/[^0-9.]/', '', $row[5] ?? '5000000') ?: 5000000);

            $isDuplicate = in_array($nik, $existingNiks);
            if ($isDuplicate) {
                $duplicateCount++;
            } else {
                $validCount++;
            }

            $rows[] = [
                'row_index' => $rowIndex,
                'nik' => $nik,
                'name' => $name,
                'email' => $email,
                'position' => $position,
                'team' => $team,
                'base_salary' => $salary,
                'is_duplicate' => $isDuplicate,
                'status' => $isDuplicate ? 'DUPLICATE' : 'VALID',
            ];
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'data' => [
                'total_count' => count($rows),
                'valid_count' => $validCount,
                'duplicate_count' => $duplicateCount,
                'rows' => $rows,
            ]
        ]);
    }

    /**
     * Eksekusi Import Pegawai ke Database.
     */
    public function executeEmployeeImport(Request $request)
    {
        $validated = $request->validate([
            'rows' => 'required|array',
            'duplicate_strategy' => 'required|in:skip,overwrite',
        ]);

        $rows = $validated['rows'];
        $strategy = $validated['duplicate_strategy'];
        $imported = 0;
        $updated = 0;

        DB::transaction(function () use ($rows, $strategy, &$imported, &$updated) {
            foreach ($rows as $item) {
                if (empty($item['nik']) || empty($item['name'])) continue;

                $existing = Employee::where('nik', $item['nik'])->first();
                if ($existing) {
                    if ($strategy === 'overwrite') {
                        $existing->update([
                            'full_name' => $item['name'],
                            'position' => $item['position'] ?? $existing->position,
                            'team' => $item['team'] ?? $existing->team,
                            'base_salary' => $item['base_salary'] ?? $existing->base_salary,
                        ]);
                        $updated++;
                    }
                    continue;
                }

                $user = null;
                if (!empty($item['email'])) {
                    $user = User::firstOrCreate(
                        ['email' => $item['email']],
                        [
                            'name' => $item['name'],
                            'password' => Hash::make('password123'),
                            'job_title' => $item['position'] ?? 'Staff',
                            'department' => $item['team'] ?? 'OPERATIONS',
                            'is_active' => true,
                        ]
                    );
                }

                $emp = Employee::create([
                    'nik' => $item['nik'],
                    'user_id' => $user?->id,
                    'full_name' => $item['name'],
                    'position' => $item['position'] ?? 'Staff',
                    'team' => $item['team'] ?? 'OPERATIONS',
                    'start_date' => now()->toDateString(),
                    'status' => 'ACTIVE',
                    'base_salary' => $item['base_salary'] ?? 5500000,
                ]);

                if ($user) {
                    $user->employee_id = $emp->id;
                    $user->save();
                }

                EmploymentContract::create([
                    'employee_id' => $emp->id,
                    'kind' => 'PKWT',
                    'number' => 'CTR/' . $emp->nik . '/' . date('Y'),
                    'start_date' => now()->toDateString(),
                    'end_date' => now()->addYear()->toDateString(),
                ]);

                $imported++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Proses import tuntas: {$imported} data baru ditambahkan, {$updated} diperbarui.",
        ]);
    }

    /**
     * Export Log Presensi ke CSV.
     */
    public function exportAttendance(Request $request)
    {
        $filename = 'attendance_logs_' . date('Ymd_His') . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $query = AttendanceLog::with(['employee', 'location'])->latest('at');
        if ($request->filled('date_from')) {
            $query->whereDate('at', '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate('at', '<=', $request->date_to);
        }

        $callback = function () use ($query) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, [
                'WAKTU', 'TANGGAL', 'NIK', 'NAMA_PEGAWAI', 'TIPE', 'MODE_PRESENSI',
                'LOKASI_TITIK', 'STATUS_GEOFENCE', 'JARAK_METER', 'AKURASI_GPS_M', 'VALID'
            ]);

            $query->chunk(500, function ($logs) use ($file) {
                foreach ($logs as $log) {
                    fputcsv($file, [
                        $log->at?->format('H:i:s'),
                        $log->at?->format('Y-m-d'),
                        $log->employee?->nik,
                        $log->employee?->full_name,
                        $log->kind,
                        $log->attendance_mode ?? 'OFFICE',
                        $log->location?->name ?? 'Titik Lapangan Bebas',
                        $log->is_geofenced ? 'DALAM RADIUS' : 'LUAR RADIUS',
                        $log->distance_m ?? 0,
                        $log->accuracy_m ?? '-',
                        $log->valid ? 'SAH' : 'TIDAK VALID',
                    ]);
                }
            });
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Rekapitulasi Absensi, Lapangan, Lembur & Cuti Bulanan (CSV).
     */
    public function exportMonthlyAttendanceRecap(Request $request)
    {
        $year = (int) $request->query('year', now()->year);
        $month = (int) $request->query('month', now()->month);

        $rows = app(\App\Services\Hrm\EnterpriseHrmService::class)->getMonthlyAttendanceRecap($year, $month);
        $filename = sprintf('rekap_absensi_bulanan_%04d_%02d.csv', $year, $month);

        return response()->streamDownload(function () use ($rows, $year, $month) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['Rekapitulasi Kehadiran & Lembur Bulanan', sprintf('%04d-%02d', $year, $month)]);
            fputcsv($file, [
                'NIK', 'NAMA_PEGAWAI', 'TIM', 'MODE_KERJA',
                'HARI_HADIR', 'HARI_VALID', 'HARI_TIDAK_VALID', 'HARI_LAPANGAN',
                'TOTAL_LEMBUR_JAM', 'TOTAL_CUTI_HARI'
            ]);

            foreach ($rows as $r) {
                fputcsv($file, [
                    $r['nik'],
                    $r['full_name'],
                    $r['team'],
                    $r['work_mode'],
                    $r['present_days'],
                    $r['valid_days'],
                    $r['invalid_days'],
                    $r['field_days'],
                    $r['overtime_hours'],
                    $r['leave_days'],
                ]);
            }
            fclose($file);
        }, $filename, ['Content-Type' => 'text/csv; charset=UTF-8']);
    }

    /**
     * Download Template CSV Presensi Mesin / Fingerprint.
     */
    public function attendanceTemplate()
    {
        $filename = 'template_import_presensi_mesin.csv';
        $headers = ['Content-Type' => 'text/csv; charset=UTF-8', 'Content-Disposition' => "attachment; filename=\"{$filename}\""];
        $callback = function () {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['NIK', 'TANGGAL (YYYY-MM-DD)', 'JAM_MASUK (HH:MM)', 'JAM_PULANG (HH:MM)']);
            fputcsv($file, ['GENIE-00101', date('Y-m-d'), '08:02', '17:05']);
            fclose($file);
        };
        return response()->stream($callback, 200, $headers);
    }

    /**
     * Preview Import Presensi.
     */
    public function previewAttendanceImport(Request $request)
    {
        $request->validate(['file' => 'required|file|mimes:csv,txt']);
        $file = $request->file('file');
        $handle = fopen($file->getRealPath(), 'r');
        fgetcsv($handle);

        $rows = [];
        $valid = 0;
        $dups = 0;
        while (($row = fgetcsv($handle)) !== false) {
            if (empty(array_filter($row))) continue;
            $nik = trim($row[0] ?? '');
            $date = trim($row[1] ?? date('Y-m-d'));
            $in = trim($row[2] ?? '08:00');
            $out = trim($row[3] ?? '17:00');

            $emp = Employee::where('nik', $nik)->first();
            $rows[] = [
                'nik' => $nik,
                'employee_name' => $emp?->full_name ?? 'Tidak Dikenali',
                'date' => $date,
                'clock_in' => $in,
                'clock_out' => $out,
                'exists' => (bool) $emp,
            ];
            $valid++;
        }
        fclose($handle);

        return response()->json([
            'success' => true,
            'data' => [
                'total_count' => count($rows),
                'valid_count' => $valid,
                'duplicate_count' => $dups,
                'rows' => $rows,
            ]
        ]);
    }

    /**
     * Eksekusi Import Presensi Mesin.
     */
    public function executeAttendanceImport(Request $request)
    {
        $validated = $request->validate(['rows' => 'required|array']);
        $rows = $validated['rows'];
        $count = 0;

        DB::transaction(function () use ($rows, &$count) {
            foreach ($rows as $item) {
                $emp = Employee::where('nik', $item['nik'])->first();
                if (!$emp) continue;

                if (!empty($item['clock_in'])) {
                    AttendanceLog::create([
                        'employee_id' => $emp->id,
                        'kind' => 'CLOCK_IN',
                        'at' => Carbon::parse($item['date'] . ' ' . $item['clock_in']),
                        'valid' => true,
                        'notes' => 'Import Otomatis Mesin Absensi',
                    ]);
                }

                if (!empty($item['clock_out'])) {
                    AttendanceLog::create([
                        'employee_id' => $emp->id,
                        'kind' => 'CLOCK_OUT',
                        'at' => Carbon::parse($item['date'] . ' ' . $item['clock_out']),
                        'valid' => true,
                        'notes' => 'Import Otomatis Mesin Absensi',
                    ]);
                }
                $count++;
            }
        });

        return response()->json([
            'success' => true,
            'message' => "Berhasil memproses {$count} catatan presensi karyawan.",
        ]);
    }

    /**
     * Simpan Pengajuan Koreksi Presensi Karyawan.
     */
    public function storeCorrection(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,id',
            'correction_date' => 'required|date',
            'proposed_clock_in' => 'nullable|date_format:H:i',
            'proposed_clock_out' => 'nullable|date_format:H:i',
            'reason' => 'required|string|max:500',
        ]);

        AttendanceCorrection::create([
            'employee_id' => $validated['employee_id'],
            'correction_date' => $validated['correction_date'],
            'proposed_clock_in' => $validated['proposed_clock_in'] ?? null,
            'proposed_clock_out' => $validated['proposed_clock_out'] ?? null,
            'reason' => $validated['reason'],
            'status' => 'PENDING',
        ]);

        return redirect()->route('hrm.index', ['tab' => 'corrections'])
            ->with('success', 'Pengajuan koreksi presensi berhasil dicatat.');
    }

    /**
     * Setujui Koreksi Presensi.
     */
    public function approveCorrection(AttendanceCorrection $correction)
    {
        $actor = auth()->user();
        if ($actor && !$actor->isSuperAdmin() && $correction->employee?->user_id && (string) $correction->employee->user_id === (string) $actor->id) {
            return back()->with('error', 'Pelanggaran SoD: Karyawan tidak boleh menyetujui koreksi presensinya sendiri.');
        }

        try {
            DB::transaction(function () use ($correction) {
                $locked = AttendanceCorrection::lockForUpdate()->findOrFail($correction->id);
                if ($locked->status !== 'PENDING') {
                    throw new \DomainException("Koreksi presensi ini sudah berstatus {$locked->status}.");
                }

                $locked->update([
                    'status' => 'APPROVED',
                    'approver_id' => auth()->id(),
                ]);

                if ($locked->proposed_clock_in) {
                    AttendanceLog::create([
                        'employee_id' => $locked->employee_id,
                        'kind' => 'CLOCK_IN',
                        'at' => Carbon::parse($locked->correction_date->toDateString() . ' ' . $locked->proposed_clock_in),
                        'valid' => true,
                        'notes' => 'Koreksi Presensi Disetujui HR: ' . $locked->reason,
                    ]);
                }

                if ($locked->proposed_clock_out) {
                    AttendanceLog::create([
                        'employee_id' => $locked->employee_id,
                        'kind' => 'CLOCK_OUT',
                        'at' => Carbon::parse($locked->correction_date->toDateString() . ' ' . $locked->proposed_clock_out),
                        'valid' => true,
                        'notes' => 'Koreksi Presensi Disetujui HR: ' . $locked->reason,
                    ]);
                }
            });
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return redirect()->route('hrm.index', ['tab' => 'corrections'])
            ->with('success', "Pengajuan koreksi presensi {$correction->employee->full_name} berhasil disetujui.");
    }

    /**
     * Tolak Koreksi Presensi.
     */
    public function rejectCorrection(AttendanceCorrection $correction, Request $request)
    {
        if ($correction->status !== 'PENDING') {
            return back()->with('error', "Koreksi presensi ini sudah berstatus {$correction->status}.");
        }

        $correction->update([
            'status' => 'REJECTED',
            'approver_id' => auth()->id(),
            'notes' => $request->input('notes', 'Alasan tidak mencukupi bukti.'),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'corrections'])
            ->with('info', "Pengajuan koreksi presensi {$correction->employee->full_name} telah ditolak.");
    }

    /**
     * Tambah Master Shift Kerja.
     */
    public function storeShift(Request $request)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_period_minutes' => 'nullable|integer|min:0|max:120',
            'is_night_shift' => 'nullable|boolean',
        ]);

        Shift::create([
            'name' => $validated['name'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'grace_period_minutes' => $validated['grace_period_minutes'] ?? 15,
            'is_night_shift' => $request->has('is_night_shift') ? (bool) $request->is_night_shift : false,
        ]);

        return redirect()->route('hrm.index', ['tab' => 'shifts'])
            ->with('success', "Master shift {$validated['name']} berhasil dibuat.");
    }

    /**
     * Update Master Shift Kerja.
     */
    public function updateShift(Request $request, Shift $shift)
    {
        $validated = $request->validate([
            'name' => 'required|string|max:100',
            'start_time' => 'required|date_format:H:i',
            'end_time' => 'required|date_format:H:i',
            'grace_period_minutes' => 'nullable|integer|min:0|max:120',
            'is_night_shift' => 'nullable|boolean',
        ]);

        $shift->update([
            'name' => $validated['name'],
            'start_time' => $validated['start_time'],
            'end_time' => $validated['end_time'],
            'grace_period_minutes' => $validated['grace_period_minutes'] ?? 15,
            'is_night_shift' => $request->has('is_night_shift') ? (bool) $request->is_night_shift : false,
        ]);

        return redirect()->route('hrm.index', ['tab' => 'shifts'])
            ->with('success', "Master shift {$shift->name} berhasil diperbarui.");
    }

    /**
     * Hapus Master Shift Kerja.
     */
    public function destroyShift(Shift $shift)
    {
        $name = $shift->name;
        $shift->delete();

        return redirect()->route('hrm.index', ['tab' => 'shifts'])
            ->with('success', "Master shift {$name} berhasil dihapus.");
    }

    /**
     * Tambah Penugasan Jadwal Kerja Karyawan.
     */
    public function storeSchedule(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|exists:employees,id',
            'shift_id' => 'required|exists:shifts,id',
            'work_date' => 'required|date',
            'notes' => 'nullable|string|max:255',
        ]);

        EmployeeSchedule::updateOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'work_date' => $validated['work_date'],
            ],
            [
                'shift_id' => $validated['shift_id'],
                'notes' => $validated['notes'] ?? null,
            ]
        );

        return redirect()->route('hrm.index', ['tab' => 'schedules'])
            ->with('success', "Jadwal kerja karyawan berhasil ditugaskan.");
    }

    /**
     * Hapus Penugasan Jadwal Kerja Karyawan.
     */
    public function destroySchedule(EmployeeSchedule $schedule)
    {
        $schedule->delete();
        return redirect()->route('hrm.index', ['tab' => 'schedules'])
            ->with('success', "Jadwal kerja berhasil dihapus.");
    }

    /**
     * Setujui Pengajuan Pinjaman / Kasbon (PENDING_APPROVAL -> ACTIVE).
     */
    public function approveCashAdvance(Request $request, CashAdvance $loan)
    {
        if ($loan->status !== 'PENDING_APPROVAL') {
            $msg = 'Hanya pengajuan kasbon berstatus PENDING_APPROVAL yang dapat disetujui.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $actor = auth()->user();
        if ($actor && !$actor->isSuperAdmin() && $loan->employee?->user_id && (string) $loan->employee->user_id === (string) $actor->id) {
            $msg = 'Pelanggaran SoD: Pemohon kasbon tidak boleh menyetujui kasbonnya sendiri.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg], 403)
                : back()->with('error', $msg);
        }

        $loan->update(['status' => 'ACTIVE']);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Kasbon pegawai disetujui dan aktif.', 'loan' => $loan->fresh()]);
        }

        return redirect()->route('hrm.index', ['tab' => 'loans'])
            ->with('success', "Pengajuan kasbon {$loan->employee?->full_name} berhasil disetujui (ACTIVE).");
    }

    /**
     * Tolak Pengajuan Pinjaman / Kasbon (PENDING_APPROVAL -> REJECTED).
     */
    public function rejectCashAdvance(Request $request, CashAdvance $loan)
    {
        if ($loan->status !== 'PENDING_APPROVAL') {
            $msg = 'Hanya pengajuan kasbon berstatus PENDING_APPROVAL yang dapat ditolak.';
            if ($request->expectsJson()) {
                return response()->json(['success' => false, 'message' => $msg], 422);
            }
            return back()->with('error', $msg);
        }

        $loan->update(['status' => 'REJECTED', 'balance' => 0]);

        if ($request->expectsJson()) {
            return response()->json(['success' => true, 'message' => 'Pengajuan kasbon ditolak.', 'loan' => $loan->fresh()]);
        }

        return redirect()->route('hrm.index', ['tab' => 'loans'])
            ->with('info', "Pengajuan kasbon {$loan->employee?->full_name} telah ditolak.");
    }

    /**
     * Batalkan Pinjaman / Kasbon.
     */
    public function cancelLoan(CashAdvance $loan)
    {
        $loan->update(['status' => 'CLEARED', 'balance' => 0]);
        return redirect()->route('hrm.index', ['tab' => 'loans'])
            ->with('success', "Kasbon berhasil diselesaikan/dibatalkan.");
    }

    /**
     * Wizard Pembuatan Batch Penggajian (Payroll Create Form).
     */
    public function createPayroll(Request $request)
    {
        $month = (int) $request->query('month', (int) now()->month);
        $year = (int) $request->query('year', (int) now()->year);

        $employees = Employee::active()->with('latestContract')->orderBy('full_name')->get();
        $activeLoans = CashAdvance::active()->get()->keyBy('employee_id');

        return view('hrm.payroll.create', compact('month', 'year', 'employees', 'activeLoans'));
    }

    /**
     * Simpan & Kalkulasi Batch Penggajian Bulanan.
     */
    public function storePayroll(Request $request)
    {
        $validated = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2050',
            'include_thr' => 'nullable|boolean',
            'employees' => 'required|array',
        ]);

        $period = sprintf('%04d-%02d', $validated['year'], $validated['month']);

        $existing = PayrollRun::where('period', $period)->first();
        if ($existing) {
            return redirect()->route('hrm.payrolls.show', $existing->id)
                ->with('warning', "Periode payroll {$period} sudah ada dalam sistem.");
        }

        $payrollRun = DB::transaction(function () use ($validated, $period, $request) {
            $run = PayrollRun::create([
                'period' => $period,
                'status' => 'DRAFT',
                'approved_by_id' => null,
            ]);

            foreach ($validated['employees'] as $empId => $data) {
                $emp = Employee::find($empId);
                if (!$emp) continue;

                $base = (float) ($data['base_salary'] ?? $emp->base_salary);
                $meal = (float) ($data['allowance_meal'] ?? 1200000);
                $transport = (float) ($data['allowance_transport'] ?? 800000);
                $customs = (float) ($data['allowance_customs'] ?? (($emp->team === 'DOCUMENT' || $emp->team === 'FIELD') ? 1500000 : 0));
                $overtime = (float) ($data['overtime_pay'] ?? 0);
                $thr = !empty($validated['include_thr']) ? $base : 0;

                $gross = $base + $meal + $transport + $customs + $overtime + $thr;

                // 1. Hitung BPJS Karyawan dan Perusahaan
                $bpjs = TaxTerCalculatorService::calculateBpjs($base);
                $deductBpjsTk = $bpjs['employee']['jht'] + $bpjs['employee']['jp'];
                $deductBpjsKes = $bpjs['employee']['kes'];
                $companyPremiums = $bpjs['company']['kes'] + $bpjs['company']['jkk'] + $bpjs['company']['jkm'];

                // 2. Hitung PPh 21: Rekonsiliasi Pasal 17 Akhir Tahun untuk Desember, atau TER PMK 168/2023 untuk Jan-Nov
                $isDecemberStore = ((int) $validated['month']) === 12;
                $yearStore = (int) $validated['year'];
                if ($isDecemberStore) {
                    $recon = app(\App\Services\Hrm\AnnualTaxReconciliationService::class)->calculateDecemberPayrollPph21(
                        $emp,
                        $yearStore,
                        $gross,
                        (float) $bpjs['employee']['jht'],
                        (float) $bpjs['employee']['jp']
                    );
                    $deductPph21 = (float) $recon['pph21'];
                    $pphLabelStore = "Pajak Penghasilan PPh 21 (Rekonsiliasi Akhir Tahun {$yearStore})";
                } else {
                    $taxResult = TaxTerCalculatorService::calculatePph21(
                        cashEarnings: $gross,
                        companyPremiums: $companyPremiums,
                        ptkp: $emp->tax_ptkp_status ?? 'TK/0',
                        hasNpwp: !empty($emp->tax_id_npwp)
                    );
                    $deductPph21 = $taxResult['pph21'];
                    $pphLabelStore = "Pajak Penghasilan PPh 21 (TER {$taxResult['category']} " . number_format($taxResult['rate_percent'], 2) . "%)";
                }
                $deductKasbon = (float) ($data['deduct_kasbon'] ?? 0);

                $deductions = $bpjs['employee']['total'] + $deductKasbon + $deductPph21;
                $net = $gross - $deductions;

                $slip = Payslip::create([
                    'run_id' => $run->id,
                    'employee_id' => $emp->id,
                    'gross' => $gross,
                    'net' => $net,
                    'deductions' => $deductions,
                ]);

                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Gaji Pokok', 'kind' => 'ALLOWANCE', 'amount' => $base]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Uang Makan', 'kind' => 'ALLOWANCE', 'amount' => $meal]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Transportasi Operasional', 'kind' => 'ALLOWANCE', 'amount' => $transport]);

                if ($customs > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Insentif Ahli Kepabeanan / PPJK', 'kind' => 'ALLOWANCE', 'amount' => $customs]);
                }
                if ($overtime > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Uang Lembur Operasional', 'kind' => 'ALLOWANCE', 'amount' => $overtime]);
                }
                if ($thr > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Hari Raya (THR Keagamaan)', 'kind' => 'ALLOWANCE', 'amount' => $thr]);
                }

                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Ketenagakerjaan (2% JHT)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['jht']]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Ketenagakerjaan (1% JP)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['jp']]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Kesehatan (1%)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['kes']]);

                if ($isDecemberStore || $deductPph21 > 0) {
                    PayslipLine::create([
                        'payslip_id' => $slip->id,
                        'label' => $pphLabelStore,
                        'kind' => 'DEDUCTION',
                        'amount' => $deductPph21,
                    ]);
                }
                if ($deductKasbon > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Potongan Angsuran Kasbon', 'kind' => 'DEDUCTION', 'amount' => $deductKasbon]);
                }

                PayslipLine::create([
                    'payslip_id' => $slip->id,
                    'label' => 'Tanggungan BPJS Dibayar Perusahaan (JHT, JP, Kes, JKK, JKM)',
                    'kind' => 'COMPANY_BPJS',
                    'amount' => $bpjs['company']['total'],
                ]);
            }

            return $run;
        });

        return redirect()->route('hrm.payrolls.show', $payrollRun->id)
            ->with('success', "Batch payroll periode {$period} berhasil dikalkulasi dalam status DRAFT.");
    }

    /**
     * Halaman Rincian & Audit Batch Payroll.
     */
    public function showPayroll(PayrollRun $payrollRun)
    {
        $payrollRun->load(['payslips.employee', 'payslips.lines', 'approver']);
        return view('hrm.payroll.show', compact('payrollRun'));
    }

    /**
     * Cetak Slip Gaji Format Apple HIG.
     */
    public function printPayslip(Payslip $payslip)
    {
        $payslip->load(['employee', 'run', 'lines']);
        return view('hrm.payroll.payslip', compact('payslip'));
    }

    /**
     * Export Rangkuman Payroll Batch ke Excel / CSV.
     */
    public function exportPayrollExcel(PayrollRun $payrollRun)
    {
        $payrollRun->load('payslips.employee');
        $filename = 'payroll_summary_' . $payrollRun->period . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($payrollRun) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            fputcsv($file, ['PERIODE', $payrollRun->period, 'STATUS', $payrollRun->status]);
            fputcsv($file, []);
            fputcsv($file, ['NIK', 'NAMA_KARYAWAN', 'JABATAN', 'BANK', 'NO_REKENING', 'TOTAL_KOTOR', 'TOTAL_POTONGAN', 'GAJI_BERSIH_THP']);

            foreach ($payrollRun->payslips as $slip) {
                fputcsv($file, [
                    $slip->employee?->nik,
                    $slip->employee?->full_name,
                    $slip->employee?->position,
                    $slip->employee?->bank_name ?? 'BCA',
                    $slip->employee?->bank_account_number ?? '',
                    (float) $slip->gross,
                    (float) $slip->deductions,
                    (float) $slip->net,
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }

    /**
     * Export Format Transfer Bank Massal (BCA Corporate / Mandiri MCM).
     */
    public function exportPayrollBankCsv(PayrollRun $payrollRun)
    {
        $payrollRun->load('payslips.employee');
        $filename = 'bca_payroll_disburse_' . $payrollRun->period . '.csv';

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ];

        $callback = function () use ($payrollRun) {
            $file = fopen('php://output', 'w');
            fprintf($file, chr(0xEF).chr(0xBB).chr(0xBF));
            // Format BCA Payroll CSV Standard
            fputcsv($file, ['BENEFICIARY_ACCOUNT', 'BENEFICIARY_NAME', 'AMOUNT', 'REMARK1', 'REMARK2']);

            foreach ($payrollRun->payslips as $slip) {
                $acc = $slip->employee?->bank_account_number ?: '0000000000';
                $name = $slip->employee?->bank_account_holder ?: $slip->employee?->full_name;
                fputcsv($file, [
                    $acc,
                    $name,
                    number_format((float) $slip->net, 2, '.', ''),
                    'GAJI ' . $payrollRun->period,
                    'GENIE LOGISTICS',
                ]);
            }
            fclose($file);
        };

        return response()->stream($callback, 200, $headers);
    }
}

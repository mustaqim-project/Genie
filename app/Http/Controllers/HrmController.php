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
    use \App\Http\Controllers\Concerns\HandlesHrmPayrollTrait;
    use \App\Http\Controllers\Concerns\HandlesHrmImportExportTrait;

    /**
     * RBAC Middleware mapping for HRM operations.
     */
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hrm.view', only: ['index', 'showEmployee', 'showPayslip', 'showPayroll']),
            new Middleware('permission:hrm.employee.export|hrm.view', only: [
                'exportEmployees', 'employeeTemplate', 'exportAttendance', 'attendanceTemplate', 'exportMonthlyAttendanceRecap',
            ]),
            new Middleware('permission:hrm.payroll.export|hrm.view', only: [
                'exportPayrollExcel', 'exportPayrollBankCsv', 'printPayslip',
            ]),
            new Middleware('permission:hrm.employee.create|hrm.manage', only: ['storeEmployee', 'previewEmployeeImport', 'executeEmployeeImport']),
            new Middleware('permission:hrm.employee.edit|hrm.manage', only: ['updateEmployee', 'updateEmployeeAttendanceMode', 'bulkUpdateAttendanceMode']),
            new Middleware('permission:hrm.employee.delete|hrm.manage', only: ['destroyEmployee']),
            new Middleware('permission:hrm.attendance.manage|hrm.manage', only: [
                'storeLocation', 'updateLocation', 'destroyLocation',
                'storeShift', 'updateShift', 'destroyShift',
                'storeSchedule', 'destroySchedule', 'previewAttendanceImport', 'executeAttendanceImport',
            ]),
            new Middleware('permission:hrm.leave.approve|hrm.manage', only: [
                'approveLeave', 'rejectLeave', 'approveOvertime', 'rejectOvertime',
                'approveCorrection', 'rejectCorrection', 'approveCashAdvance', 'rejectCashAdvance', 'cancelLoan',
            ]),
            new Middleware('permission:hrm.payroll.create|hrm.manage', only: ['createPayroll', 'storePayroll', 'generatePayrollRun']),
            new Middleware('permission:hrm.payroll.approve|hrm.manage', only: ['approvePayrollRun']),
            new Middleware('permission:hrm.payroll.disburse|hrm.manage', only: ['disbursePayrollRun']),
            new Middleware('permission:asset.create|hrm.manage', only: ['storeAsset']),
            new Middleware('permission:asset.edit|hrm.manage', only: ['assignAsset', 'returnAsset']),
            new Middleware('permission:hrm.manage', only: ['storeCashAdvance']),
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
                    'password' => Hash::make($request->filled('password') ? (string) $request->input('password') : \Illuminate\Support\Str::random(20)),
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

        $actor = auth()->user();
        if (
            $actor && (
                $actor->isSuperAdmin()
                || $actor->hasPermission('hrm.manage')
                || (string) $employee->user_id === (string) $actor->id
            )
        ) {
            $employee->makeVisible([
                'base_salary',
                'nik',
                'bank_name',
                'bank_account_number',
                'bank_account_holder',
                'bpjs_tk_number',
                'bpjs_kes_number',
                'tax_id_npwp',
                'emergency_contact_phone',
            ]);
        }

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

        $this->authorizeEmployeeAction($validated['employee_id']);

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

}

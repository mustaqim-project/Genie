<?php

use App\Http\Controllers\AccountingController;
use App\Http\Controllers\AiAgentController;
use App\Http\Controllers\Auth\AuthController;
use App\Http\Controllers\BC20Controller;
use App\Http\Controllers\BC30Controller;
use App\Http\Controllers\Api\CeisaApiController;
use App\Http\Controllers\CeisaConfigController;
use App\Http\Controllers\CrmController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\FinanceController;
use App\Http\Controllers\HrmController;
use App\Http\Controllers\ProfileController;
use App\Http\Controllers\RoleController;
use App\Http\Controllers\SettingController;
use App\Http\Controllers\StaffPortalController;
use Illuminate\Support\Facades\Route;

// Guest Authentication Routes
Route::middleware('guest')->group(function () {
    Route::get('/login', [AuthController::class, 'showLoginForm'])->name('login');
    Route::post('/login', [AuthController::class, 'login'])->name('login.post');
    Route::get('/login/otp', [AuthController::class, 'showOtpForm'])->name('login.otp');
    Route::post('/login/otp', [AuthController::class, 'verifyOtp'])->middleware('throttle:10,1')->name('login.otp.post');
    Route::post('/login/otp/resend', [AuthController::class, 'resendOtp'])->middleware('throttle:10,1')->name('login.otp.resend');

    Route::get('/forgot-password', [AuthController::class, 'showForgotPasswordForm'])->name('password.request');
    Route::post('/forgot-password', [AuthController::class, 'sendResetLink'])->middleware('throttle:5,1')->name('password.email');
    Route::get('/reset-password/{token}', [AuthController::class, 'showResetPasswordForm'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword'])->middleware('throttle:5,1')->name('password.update');
});

// Quick Role Switcher (Bisa diakses untuk testing simulasi RBAC)
Route::get('/quick-login/{roleCode}', [AuthController::class, 'quickLogin'])->name('quick-login');
Route::post('/logout', [AuthController::class, 'logout'])->name('logout');

// Portal Mandiri Klien (Dedicated Pelacakan Kargo Per Proyek & Upload Dokumen - Rate Limited)
Route::middleware('throttle:60,1')->group(function () {
    Route::get('/portal', [\App\Http\Controllers\ClientPortalController::class, 'index'])->name('portal.index');
    Route::get('/portal/track/{token}', [\App\Http\Controllers\ClientPortalController::class, 'track'])->name('portal.track');
    Route::get('/portal/track/{token}/live-status', [\App\Http\Controllers\ClientPortalController::class, 'liveStatus'])->name('portal.live-status');
    Route::post('/portal/track/{token}/upload', [\App\Http\Controllers\ClientPortalController::class, 'uploadDocumentByToken'])->name('portal.upload-token');
    Route::post('/portal/track/{token}/review/comment', [\App\Http\Controllers\ClientPortalController::class, 'storeReviewComment'])->name('portal.review.comment');
    Route::post('/portal/track/{token}/review/checklist', [\App\Http\Controllers\ClientPortalController::class, 'toggleReviewChecklistByToken'])->name('portal.review.checklist');
    Route::post('/portal/track/{token}/review/approve', [\App\Http\Controllers\ClientPortalController::class, 'approveReviewByToken'])->name('portal.review.approve');
    Route::get('/portal/track/{token}/preview-doc/{docId}', [\App\Http\Controllers\ClientPortalController::class, 'previewDocumentByToken'])->name('portal.preview-doc');
    Route::get('/portal/track/{token}/pdf/{type}', [\App\Http\Controllers\ClientPortalController::class, 'downloadPdfByToken'])
        ->whereIn('type', ['pib', 'peb', 'billing', 'do-request', 'surat-jalan'])
        ->name('portal.pdf');
    Route::get('/portal/track/{token}/invoices/{invoiceId}/pdf', [\App\Http\Controllers\ClientPortalController::class, 'downloadInvoicePdfByToken'])->name('portal.invoice-pdf');
    Route::get('/portal/track/{token}/do-doc/{docId}', [\App\Http\Controllers\ClientPortalController::class, 'downloadDoDocumentByToken'])->name('portal.do-doc');
    Route::get('/portal/track/{token}/pod-file', [\App\Http\Controllers\ClientPortalController::class, 'showPodFileByToken'])->name('portal.pod-file');
    Route::get('/portal/track/{token}/photos/{photoId}', [\App\Http\Controllers\ClientPortalController::class, 'showInspectionPhotoByToken'])->name('portal.photo');
    Route::post('/portal/track/{token}/do-payment/{reqId}/proof', [\App\Http\Controllers\ClientPortalController::class, 'uploadDoPaymentProof'])->name('portal.do-payment.proof');
    Route::post('/portal/track/{token}/bpn', [\App\Http\Controllers\ClientPortalController::class, 'uploadBpnByToken'])->name('portal.bpn.store');
    Route::get('/portal/{token}', [\App\Http\Controllers\ClientPortalController::class, 'index']);
});

// Portal Mandiri Vendor Trucking (Link Pengisian Driver/HP/Nopol & Upload SJ/Invoice/LOLO)
Route::middleware(['throttle:60,1'])->group(function () {
    Route::get('/trucking-portal/{token}', [\App\Http\Controllers\TruckingPortalController::class, 'show'])->name('trucking.portal.show');
    Route::post('/trucking-portal/{token}', [\App\Http\Controllers\TruckingPortalController::class, 'submit'])->name('trucking.portal.submit');
});

// Media & Privasi Biometrik Aman (UU PDP No. 27/2022 - Terproteksi Otorisasi RBAC & Signed URL di Controller)
Route::middleware(['throttle:60,1'])->group(function () {
    Route::get('/private/biometrics/{employeeId}', [\App\Http\Controllers\PrivateMediaController::class, 'showBiometric'])->name('private.biometric');
    Route::get('/private/attendance/{attendanceLogId}', [\App\Http\Controllers\PrivateMediaController::class, 'showAttendancePhoto'])->name('private.attendance-photo');
    Route::get('/portal/attendances/photo/{attendanceId}', [\App\Http\Controllers\PrivateMediaController::class, 'showAttendancePhoto'])->name('portal.attendances.photo');
});

// Protected Routes (Wajib Login & RBAC Active)
Route::middleware('auth')->group(function () {
    // 0. Profil Pengguna & Keamanan Akun
    Route::get('/profile', [ProfileController::class, 'show'])->name('profile');
    Route::put('/profile', [ProfileController::class, 'update'])->name('profile.update');
    Route::put('/profile/password', [ProfileController::class, 'updatePassword'])->name('profile.password');

    // 0.5 Pusat Approval Terpadu (Enterprise Unified Approval Center)
    Route::get('/approvals', [\App\Http\Controllers\ApprovalCenterController::class, 'index'])->name('approvals.index');
    Route::post('/approvals/decide', [\App\Http\Controllers\ApprovalCenterController::class, 'decide'])->name('approvals.decide');

    // 0.6 Recycle Bin & Soft Delete Restore (Admin / Owner)
    Route::get('/settings/recycle-bin', [\App\Http\Controllers\RecycleBinController::class, 'index'])->name('settings.recycle-bin.index');
    Route::post('/settings/recycle-bin/{entity}/{id}/restore', [\App\Http\Controllers\RecycleBinController::class, 'restore'])->name('settings.recycle-bin.restore');

    // 0.7 Error Log & Diagnostik Sistem (Admin / Owner)
    Route::prefix('settings/error-logs')->name('settings.error-logs.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ErrorLogController::class, 'index'])->name('index');
        Route::get('/download', [\App\Http\Controllers\ErrorLogController::class, 'download'])->name('download');
        Route::delete('/clear', [\App\Http\Controllers\ErrorLogController::class, 'clear'])->name('clear');
    });

    // 1. Dashboard
    Route::get('/', [DashboardController::class, 'index'])->name('dashboard');

    // Kurs Kepabeanan & Tarif HS Code Real-Time serta Rekomendasi Cerdas BTKI (ditempatkan sebelum prefix bc-20 agar tidak tertimpa /{bc20})
    Route::middleware('permission:document.view')->group(function () {
        Route::get('/ceisa/kurs/{valuta}', [CeisaApiController::class, 'getKurs'])->name('ceisa.kurs');
        Route::get('/ceisa/tarif-hs/{hsCode}', [CeisaApiController::class, 'getTarifHs'])->name('ceisa.tarif-hs');
        Route::get('/ceisa/hs-search', [CeisaApiController::class, 'searchHs'])->name('ceisa.hs-search');
        Route::match(['get', 'post'], '/ceisa/hs-recommend', [CeisaApiController::class, 'recommendHs'])->name('ceisa.hs-recommend');
        Route::match(['get', 'post'], '/bc-20/recommend-hs', [CeisaApiController::class, 'recommendHs'])->name('bc20.recommend-hs');
    });

    // 2. Core Bisnis - Tim Document (BC 2.0 & BC 3.0)
    Route::prefix('bc-20')->name('bc20.')->group(function () {
        Route::get('/', [BC20Controller::class, 'index'])->name('index');
        Route::get('/create', [BC20Controller::class, 'create'])->name('create');
        Route::post('/pull-by-aju', [BC20Controller::class, 'pullByNomorAju'])->name('pull-by-aju');
        Route::post('/detect-carrier', [BC20Controller::class, 'detectCarrier'])->name('detect-carrier');
        Route::post('/', [BC20Controller::class, 'store'])->name('store');
        Route::get('/{bc20}', [BC20Controller::class, 'show'])->name('show');
        Route::get('/{bc20}/edit', [BC20Controller::class, 'edit'])->name('edit');
        Route::put('/{bc20}', [BC20Controller::class, 'update'])->name('update');
        Route::delete('/{bc20}', [BC20Controller::class, 'destroy'])->name('destroy');
        Route::get('/{bc20}/export-json', [BC20Controller::class, 'exportJson'])->name('export-json');
        Route::post('/{bc20}/clone', [BC20Controller::class, 'cloneDraft'])->name('clone');
        Route::post('/{bc20}/compliance-check', [BC20Controller::class, 'complianceCheck'])->name('compliance-check');
        Route::post('/{bc20}/upload-document', [BC20Controller::class, 'uploadWizardDocument'])->name('upload-document');
        Route::post('/{bc20}/upload-wizard-document', [BC20Controller::class, 'uploadWizardDocument'])->name('upload-wizard-document');
        Route::post('/{bc20}/upload-wizard-bundle', [BC20Controller::class, 'uploadWizardBundle'])->name('upload-wizard-bundle');
        Route::post('/{bc20}/resync-extraction', [BC20Controller::class, 'resyncExtraction'])->name('resync-extraction');
        Route::post('/{bc20}/reopen-draft', [BC20Controller::class, 'reopenDraft'])->name('reopen-draft');
        Route::post('/{bc20}/check-schema', [BC20Controller::class, 'checkSchema'])->name('check-schema');
        Route::post('/{bc20}/submit', [BC20Controller::class, 'submit'])->name('submit');
        Route::post('/{bc20}/verify-submission', [BC20Controller::class, 'verifyCeisaSubmission'])->name('verify-submission');
        Route::post('/{bc20}/submit-final', [BC20Controller::class, 'submitFinal'])->name('submit-final');
        Route::post('/{bc20}/retry-submit', [BC20Controller::class, 'retrySubmit'])->name('retry-submit');
        Route::post('/{bc20}/check-status', [BC20Controller::class, 'checkStatus'])->name('check-status');
        Route::post('/{bc20}/fetch-response', [BC20Controller::class, 'fetchResponse'])->name('fetch-response');
        Route::post('/{bc20}/pull-ceisa', [BC20Controller::class, 'pullFromCeisa'])->name('pull-ceisa');
        Route::post('/{bc20}/billing', [BC20Controller::class, 'updateBilling'])->name('update-billing');
        Route::get('/{bc20}/ceisa-respon-pdf', [BC20Controller::class, 'downloadCeisaResponPdf'])->name('ceisa-respon-pdf');
    });

    Route::prefix('bc-30')->name('bc30.')->group(function () {
        Route::get('/', [BC30Controller::class, 'index'])->name('index');
        Route::get('/create', [BC30Controller::class, 'create'])->name('create');
        Route::post('/pull-by-aju', [BC30Controller::class, 'pullByNomorAju'])->name('pull-by-aju');
        Route::post('/detect-carrier', [BC30Controller::class, 'detectCarrier'])->name('detect-carrier');
        Route::post('/', [BC30Controller::class, 'store'])->name('store');
        Route::get('/{bc30}', [BC30Controller::class, 'show'])->name('show');
        Route::get('/{bc30}/edit', [BC30Controller::class, 'edit'])->name('edit');
        Route::put('/{bc30}', [BC30Controller::class, 'update'])->name('update');
        Route::delete('/{bc30}', [BC30Controller::class, 'destroy'])->name('destroy');
        Route::get('/{bc30}/export-json', [BC30Controller::class, 'exportJson'])->name('export-json');
        Route::post('/{bc30}/clone', [BC30Controller::class, 'cloneDraft'])->name('clone');
        Route::match(['get', 'post'], '/{bc30}/compliance-check', [BC30Controller::class, 'complianceCheck'])->name('compliance-check');
        Route::post('/{bc30}/reopen-draft', [BC30Controller::class, 'reopenDraft'])->name('reopen-draft');
        Route::post('/{bc30}/upload-document', [BC30Controller::class, 'uploadWizardDocument'])->name('upload-document');
        Route::post('/{bc30}/upload-wizard-document', [BC30Controller::class, 'uploadWizardDocument'])->name('upload-wizard-document');
        Route::post('/{bc30}/upload-wizard-bundle', [BC30Controller::class, 'uploadWizardBundle'])->name('upload-wizard-bundle');
        Route::post('/{bc30}/resync-extraction', [BC30Controller::class, 'resyncExtraction'])->name('resync-extraction');
        Route::post('/{bc30}/check-schema', [BC30Controller::class, 'checkSchema'])->name('check-schema');
        Route::post('/{bc30}/submit', [BC30Controller::class, 'submit'])->name('submit');
        Route::post('/{bc30}/verify-submission', [BC30Controller::class, 'verifyCeisaSubmission'])->name('verify-submission');
        Route::post('/{bc30}/submit-final', [BC30Controller::class, 'submitFinal'])->name('submit-final');
        Route::post('/{bc30}/retry-submit', [BC30Controller::class, 'retrySubmit'])->name('retry-submit');
        Route::post('/{bc30}/check-status', [BC30Controller::class, 'checkStatus'])->name('check-status');
        Route::post('/{bc30}/fetch-response', [BC30Controller::class, 'fetchResponse'])->name('fetch-response');
        Route::post('/{bc30}/pull-ceisa', [BC30Controller::class, 'pullFromCeisa'])->name('pull-ceisa');
        Route::post('/{bc30}/billing', [BC30Controller::class, 'updateBilling'])->name('update-billing');
        Route::get('/{bc30}/ceisa-respon-pdf', [BC30Controller::class, 'downloadCeisaResponPdf'])->name('ceisa-respon-pdf');
    });

    // 2. Core Bisnis - Tim DO & Tim Traffic (Unified Redirects to Active Workflows)
    Route::prefix('do')->name('do.')->middleware('permission:do.view')->group(function () {
        Route::get('/', fn() => redirect()->route('core.do.index'))->name('index');
        Route::get('/{id}', fn($id) => redirect()->route('core.do.index'))->name('show');
    });

    Route::prefix('traffic')->name('traffic.')->middleware('permission:traffic.view')->group(function () {
        Route::get('/', fn() => redirect()->route('core.traffic.index'))->name('index');
        Route::get('/{id}', fn($id) => redirect()->route('core.traffic.index'))->name('show');
    });

    // 2.5 Staff Personal Portal & Attendance Hub (Employee Self-Service / ESS)
    Route::get('/hrm/portal', [StaffPortalController::class, 'index'])->name('hrm.portal');
    Route::get('/my-portal', fn() => redirect()->route('hrm.portal'))->middleware('permission:hrm.portal|hrm.view|hrm.manage')->name('my-portal');
    Route::post('/hrm/portal/clock-in', [StaffPortalController::class, 'clockIn'])->name('hrm.portal.clock-in');
    Route::post('/hrm/portal/clock-out', [StaffPortalController::class, 'clockOut'])->name('hrm.portal.clock-out');
    Route::post('/hrm/portal/corrections', [StaffPortalController::class, 'storeCorrection'])->name('hrm.portal.corrections.store');
    Route::post('/hrm/portal/leaves', [StaffPortalController::class, 'storeLeave'])->name('hrm.portal.leaves.store');
    Route::post('/hrm/portal/cash-advances', [StaffPortalController::class, 'storeCashAdvance'])->name('hrm.portal.cash-advances.store');
    Route::post('/hrm/portal/face-register', [StaffPortalController::class, 'registerFace'])->name('hrm.portal.face-register');
    Route::post('/hrm/portal/face-verify', [StaffPortalController::class, 'verifyFace'])->name('hrm.portal.face-verify');
    Route::get('/hrm/portal/payslips/{payslip}', [StaffPortalController::class, 'showPayslip'])->name('hrm.portal.payslips.show');

    // 3. HRM (Kepegawaian, Presensi Geofencing GPS & Wajah, Cuti, Payroll, Aset)
    Route::prefix('hrm')->name('hrm.')->group(function () {
        Route::get('/', [HrmController::class, 'index'])->name('index');

        // Pegawai & Kontrak
        Route::get('/employees/export', [HrmController::class, 'exportEmployees'])->name('employees.export');
        Route::get('/employees/template', [HrmController::class, 'employeeTemplate'])->name('employees.template');
        Route::post('/employees/import/preview', [HrmController::class, 'previewEmployeeImport'])->name('employees.import-preview');
        Route::post('/employees/import/execute', [HrmController::class, 'executeEmployeeImport'])->name('employees.import-execute');
        Route::post('/employees', [HrmController::class, 'storeEmployee'])->name('employees.store');
        Route::get('/employees/{employee}', [HrmController::class, 'showEmployee'])->name('employees.show');
        Route::put('/employees/{employee}', [HrmController::class, 'updateEmployee'])->name('employees.update');
        Route::post('/employees/{employee}/attendance-mode', [HrmController::class, 'updateEmployeeAttendanceMode'])->name('employees.attendance-mode');
        Route::post('/employees/bulk-attendance-mode', [HrmController::class, 'bulkUpdateAttendanceMode'])->name('employees.bulk-attendance-mode');
        Route::delete('/employees/{employee}', [HrmController::class, 'destroyEmployee'])->name('employees.destroy');

        // Presensi & Geofencing GPS Wajah UU PDP
        Route::get('/attendance/export', [HrmController::class, 'exportAttendance'])->name('attendance.export');
        Route::get('/attendance/monthly-recap/export', [HrmController::class, 'exportMonthlyAttendanceRecap'])->name('attendance.monthly-recap.export');
        Route::get('/attendance/template', [HrmController::class, 'attendanceTemplate'])->name('attendance.template');
        Route::post('/attendance/import/preview', [HrmController::class, 'previewAttendanceImport'])->name('attendance.import-preview');
        Route::post('/attendance/import/execute', [HrmController::class, 'executeAttendanceImport'])->name('attendance.import-execute');
        Route::post('/attendance/clock', [HrmController::class, 'clockAttendance'])->name('attendance.clock');
        Route::post('/attendance/consent', [HrmController::class, 'storeConsent'])->name('attendance.consent');

        // Koreksi Presensi (Attendance Corrections)
        Route::post('/attendance/corrections', [HrmController::class, 'storeCorrection'])->name('attendance.corrections.store');
        Route::post('/attendance/corrections/{correction}/approve', [HrmController::class, 'approveCorrection'])->name('attendance.corrections.approve');
        Route::post('/attendance/corrections/{correction}/reject', [HrmController::class, 'rejectCorrection'])->name('attendance.corrections.reject');

        // Cuti & Alih Tugas Otomatis PIC Forwarder
        Route::post('/leaves', [HrmController::class, 'storeLeave'])->name('leaves.store');
        Route::post('/leaves/{leaveRequest}/approve', [HrmController::class, 'approveLeave'])->name('leaves.approve');
        Route::post('/leaves/{leaveRequest}/reject', [HrmController::class, 'rejectLeave'])->name('leaves.reject');

        // Lembur & Kasbon
        Route::post('/overtime', [HrmController::class, 'storeOvertime'])->name('overtime.store');
        Route::post('/overtime/{overtimeRequest}/approve', [HrmController::class, 'approveOvertime'])->name('overtime.approve');
        Route::post('/overtime/{overtimeRequest}/reject', [HrmController::class, 'rejectOvertime'])->name('overtime.reject');
        Route::post('/cash-advances', [HrmController::class, 'storeCashAdvance'])->name('cash-advances.store');
        Route::post('/loans/{loan}/approve', [HrmController::class, 'approveCashAdvance'])->name('loans.approve');
        Route::post('/loans/{loan}/reject', [HrmController::class, 'rejectCashAdvance'])->name('loans.reject');
        Route::post('/loans/{loan}/cancel', [HrmController::class, 'cancelLoan'])->name('loans.cancel');

        // Payroll Engine
        Route::get('/payrolls/create', [HrmController::class, 'createPayroll'])->name('payrolls.create');
        Route::post('/payrolls', [HrmController::class, 'storePayroll'])->name('payrolls.store');
        Route::get('/payrolls/{payrollRun}', [HrmController::class, 'showPayroll'])->name('payrolls.show');
        Route::get('/payrolls/{payrollRun}/export-excel', [HrmController::class, 'exportPayrollExcel'])->name('payrolls.export-excel');

        // HRM Policy Hub (Cut-Off 25, PKWT H-14, Exit Clearance & Pengajuan Gaji Finance + Holidays, PTKP/BPJS, Leave Balances, Contracts)
        Route::get('/ops', [\App\Http\Controllers\HrmOpsController::class, 'index'])->name('ops.index');
        Route::post('/ops/pkwt-reminder', [\App\Http\Controllers\HrmOpsController::class, 'sendPkwtReminder'])->name('ops.pkwt-reminder');
        Route::post('/ops/exit-clearances', [\App\Http\Controllers\HrmOpsController::class, 'storeExitClearance'])->name('ops.exit.store');
        Route::post('/ops/exit-clearances/{id}/clear', [\App\Http\Controllers\HrmOpsController::class, 'clearExitClearance'])->name('ops.exit.clear');
        Route::post('/ops/payrolls/{runId}/request-finance', [\App\Http\Controllers\HrmOpsController::class, 'requestPayrollToFinance'])->name('ops.payroll.request-finance');
        Route::post('/ops/holidays', [\App\Http\Controllers\HrmOpsController::class, 'storeHoliday'])->name('ops.holidays.store');
        Route::put('/ops/holidays/{id}', [\App\Http\Controllers\HrmOpsController::class, 'updateHoliday'])->name('ops.holidays.update');
        Route::delete('/ops/holidays/{id}', [\App\Http\Controllers\HrmOpsController::class, 'destroyHoliday'])->name('ops.holidays.destroy');
        Route::post('/ops/tax-parameters', [\App\Http\Controllers\HrmOpsController::class, 'updateTaxParameters'])->name('ops.tax-parameters.update');
        Route::post('/ops/leave-balances', [\App\Http\Controllers\HrmOpsController::class, 'upsertLeaveBalance'])->name('ops.leave-balances.upsert');
        Route::delete('/ops/leave-balances/{id}', [\App\Http\Controllers\HrmOpsController::class, 'destroyLeaveBalance'])->name('ops.leave-balances.destroy');
        Route::post('/ops/contracts', [\App\Http\Controllers\HrmOpsController::class, 'storeContract'])->name('ops.contracts.store');
        Route::put('/ops/contracts/{id}', [\App\Http\Controllers\HrmOpsController::class, 'updateContract'])->name('ops.contracts.update');
        Route::delete('/ops/contracts/{id}', [\App\Http\Controllers\HrmOpsController::class, 'destroyContract'])->name('ops.contracts.destroy');
        Route::get('/payrolls/{payrollRun}/export-bank', [HrmController::class, 'exportPayrollBankCsv'])->name('payrolls.export-bank');
        Route::get('/payslips/{payslip}/print', [HrmController::class, 'printPayslip'])->name('payslips.print');
        Route::post('/payroll/generate', [HrmController::class, 'generatePayrollRun'])->name('payroll.generate');
        Route::post('/payroll/{payrollRun}/approve', [HrmController::class, 'approvePayrollRun'])->name('payroll.approve');
        Route::post('/payroll/{payrollRun}/disburse', [HrmController::class, 'disbursePayrollRun'])->name('payroll.disburse');
        Route::get('/payroll/payslips/{payslip}', [HrmController::class, 'showPayslip'])->name('payroll.payslips.show');

        // Aset & Inventaris Perusahaan
        Route::post('/assets', [HrmController::class, 'storeAsset'])->name('assets.store');
        Route::post('/assets/{asset}/assign', [HrmController::class, 'assignAsset'])->name('assets.assign');
        Route::post('/assets/assignments/{assignment}/return', [HrmController::class, 'returnAsset'])->name('assets.return');

        // Lokasi Geofence & Shift & Penjadwalan
        Route::post('/locations', [HrmController::class, 'storeLocation'])->name('locations.store');
        Route::put('/locations/{location}', [HrmController::class, 'updateLocation'])->name('locations.update');
        Route::delete('/locations/{location}', [HrmController::class, 'destroyLocation'])->name('locations.destroy');

        Route::post('/shifts', [HrmController::class, 'storeShift'])->name('shifts.store');
        Route::put('/shifts/{shift}', [HrmController::class, 'updateShift'])->name('shifts.update');
        Route::delete('/shifts/{shift}', [HrmController::class, 'destroyShift'])->name('shifts.destroy');

        Route::post('/schedules', [HrmController::class, 'storeSchedule'])->name('schedules.store');
        Route::delete('/schedules/{schedule}', [HrmController::class, 'destroySchedule'])->name('schedules.destroy');
    });

    // 4. CRM & Sales Pipeline
    Route::prefix('crm')->name('crm.')->group(function () {
        Route::get('/', [CrmController::class, 'index'])->name('index');
        Route::get('/clients/export', [CrmController::class, 'exportClients'])->name('clients.export');
        Route::post('/clients', [CrmController::class, 'storeClient'])->name('clients.store');
        Route::get('/clients/{id}', [CrmController::class, 'showClient'])->name('clients.show');
        Route::put('/clients/{id}', [CrmController::class, 'updateClient'])->name('clients.update');
        Route::patch('/clients/{id}/toggle-status', [CrmController::class, 'toggleClientStatus'])->name('clients.toggle-status');
        Route::post('/clients/{id}/upload-legal', [CrmController::class, 'uploadClientLegal'])->name('clients.upload-legal');
        Route::get('/clients/{id}/legal/{filename}', [CrmController::class, 'downloadClientLegal'])->name('clients.legal-download');
        Route::delete('/clients/{id}', [CrmController::class, 'destroyClient'])->name('clients.destroy');
        Route::post('/clients/{clientId}/contacts', [CrmController::class, 'storeContact'])->name('clients.contacts.store');
        Route::put('/contacts/{contactId}', [CrmController::class, 'updateContact'])->name('contacts.update');
        Route::delete('/contacts/{contactId}', [CrmController::class, 'destroyContact'])->name('contacts.destroy');
        Route::post('/clients/{clientId}/warehouses', [CrmController::class, 'storeWarehouse'])->name('clients.warehouses.store');
        Route::put('/warehouses/{warehouseId}', [CrmController::class, 'updateWarehouse'])->name('warehouses.update');
        Route::delete('/warehouses/{warehouseId}', [CrmController::class, 'destroyWarehouse'])->name('warehouses.destroy');
    });

    // 4.0 Master Vendor (Vendor Pelayaran / Shipping Lines & Vendor Pengiriman Truk)
    Route::prefix('vendors')->name('vendors.')->group(function () {
        Route::get('/', [\App\Http\Controllers\VendorController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\VendorController::class, 'export'])->name('export');
        Route::get('/rates/lookup', [\App\Http\Controllers\VendorController::class, 'lookupRates'])->name('rates.lookup');
        Route::post('/', [\App\Http\Controllers\VendorController::class, 'store'])->name('store');
        Route::post('/{vendorId}/rates', [\App\Http\Controllers\VendorController::class, 'storeRate'])->name('rates.store');
        Route::put('/rates/{rateId}', [\App\Http\Controllers\VendorController::class, 'updateRate'])->name('rates.update');
        Route::patch('/rates/{rateId}/toggle', [\App\Http\Controllers\VendorController::class, 'toggleRate'])->name('rates.toggle');
        Route::delete('/rates/{rateId}', [\App\Http\Controllers\VendorController::class, 'destroyRate'])->name('rates.destroy');
        Route::get('/{id}', [\App\Http\Controllers\VendorController::class, 'show'])->name('show');
        Route::put('/{id}', [\App\Http\Controllers\VendorController::class, 'update'])->name('update');
        Route::patch('/{id}/toggle-status', [\App\Http\Controllers\VendorController::class, 'toggleStatus'])->name('toggle-status');
        Route::delete('/{id}', [\App\Http\Controllers\VendorController::class, 'destroy'])->name('destroy');
    });

    // 4.1 Kotak Masuk Terpadu (Unified Omnichannel Inbox: WhatsApp + Social Media)
    Route::prefix('inbox')->name('inbox.')->group(function () {
        Route::get('/', [\App\Http\Controllers\InboxController::class, 'index'])->name('index');
        Route::post('/whatsapp/send', [\App\Http\Controllers\InboxController::class, 'sendWhatsAppMessage'])->name('whatsapp.send');
        Route::post('/social/{id}/reply', [\App\Http\Controllers\InboxController::class, 'replySocialInteraction'])->name('social.reply');
    });

    // 4.2 WhatsApp Business (Meta WABA Official Gateway)
    Route::prefix('whatsapp')->name('whatsapp.')->group(function () {
        Route::get('/', [\App\Http\Controllers\WhatsAppController::class, 'index'])->name('index');
        Route::post('/broadcasts', [\App\Http\Controllers\WhatsAppController::class, 'storeBroadcast'])->name('broadcasts.store');
        Route::post('/templates', [\App\Http\Controllers\WhatsAppController::class, 'storeTemplate'])->name('templates.store');
        Route::put('/templates/{id}', [\App\Http\Controllers\WhatsAppController::class, 'updateTemplate'])->name('templates.update');
        Route::patch('/templates/{id}/toggle', [\App\Http\Controllers\WhatsAppController::class, 'toggleTemplate'])->name('templates.toggle');
        Route::delete('/templates/{id}', [\App\Http\Controllers\WhatsAppController::class, 'destroyTemplate'])->name('templates.destroy');
        Route::post('/test', [\App\Http\Controllers\WhatsAppController::class, 'sendTest'])->name('test');
    });

    // 4.3 Media Sosial (Multi-Channel Publishing & Composer)
    Route::prefix('social-media')->name('social-media.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SocialMediaController::class, 'index'])->name('index');
        Route::post('/posts', [\App\Http\Controllers\SocialMediaController::class, 'storePost'])->name('posts.store');
        Route::post('/posts/{post}/publish-now', [\App\Http\Controllers\SocialMediaController::class, 'publishNow'])->name('posts.publish-now');
        Route::patch('/posts/{post}/reschedule', [\App\Http\Controllers\SocialMediaController::class, 'reschedule'])->name('posts.reschedule');
        Route::delete('/posts/{post}', [\App\Http\Controllers\SocialMediaController::class, 'destroyPost'])->name('posts.destroy');
    });

    // 4.4 Enterprise Email Center (5 Akun Terisolasi: Finance, Document, Traffic, HRM, DO + IMAP/SMTP + Automation)
    Route::prefix('email-center')->name('email-center.')->group(function () {
        Route::get('/', [\App\Http\Controllers\EmailCenterController::class, 'index'])->name('index');
        Route::post('/send', [\App\Http\Controllers\EmailCenterController::class, 'send'])->name('send');
        Route::put('/drafts/{id}', [\App\Http\Controllers\EmailCenterController::class, 'updateDraft'])->name('drafts.update');
        Route::post('/drafts/{id}/send', [\App\Http\Controllers\EmailCenterController::class, 'sendDraft'])->name('drafts.send');
        Route::delete('/drafts/{id}', [\App\Http\Controllers\EmailCenterController::class, 'deleteDraft'])->name('drafts.destroy');
        Route::post('/messages/{id}/reply', [\App\Http\Controllers\EmailCenterController::class, 'reply'])->name('messages.reply');
        Route::post('/messages/bulk-action', [\App\Http\Controllers\EmailCenterController::class, 'bulkAction'])->name('messages.bulk-action');
        Route::post('/messages/{id}/action', [\App\Http\Controllers\EmailCenterController::class, 'messageAction'])->name('messages.action');
        Route::get('/attachments/{id}/download', [\App\Http\Controllers\EmailCenterController::class, 'downloadAttachment'])->name('attachments.download');
        Route::get('/attachments/{id}/inline', [\App\Http\Controllers\EmailCenterController::class, 'inlineAttachment'])->name('attachments.inline');
        Route::get('/attachments/{id}/preview', [\App\Http\Controllers\EmailCenterController::class, 'previewAttachment'])->name('attachments.preview');
        Route::post('/accounts/{code}/sync', [\App\Http\Controllers\EmailCenterController::class, 'syncAccount'])->name('accounts.sync');
        Route::post('/accounts/{code}/mark-all-read', [\App\Http\Controllers\EmailCenterController::class, 'markAllRead'])->name('accounts.mark-all-read');
        Route::get('/poll', [\App\Http\Controllers\EmailCenterController::class, 'poll'])->name('poll');
        Route::get('/thread-history', [\App\Http\Controllers\EmailCenterController::class, 'threadHistory'])->name('thread-history');

        Route::get('/accounts', [\App\Http\Controllers\EmailCenterController::class, 'accounts'])->name('accounts');
        Route::post('/accounts', [\App\Http\Controllers\EmailCenterController::class, 'storeAccount'])->name('accounts.store');
        Route::put('/accounts/{id}', [\App\Http\Controllers\EmailCenterController::class, 'updateAccount'])->name('accounts.update');
        Route::post('/accounts/{id}/toggle', [\App\Http\Controllers\EmailCenterController::class, 'toggleAccount'])->name('accounts.toggle');
        Route::delete('/accounts/{id}', [\App\Http\Controllers\EmailCenterController::class, 'destroyAccount'])->name('accounts.destroy');
        Route::post('/accounts/{id}/test-smtp', [\App\Http\Controllers\EmailCenterController::class, 'testAccountSmtp'])->name('accounts.test-smtp');
        Route::post('/accounts/{id}/test-imap', [\App\Http\Controllers\EmailCenterController::class, 'testAccountImap'])->name('accounts.test-imap');

        Route::get('/automations', [\App\Http\Controllers\EmailCenterController::class, 'automations'])->name('automations');
        Route::post('/automations', [\App\Http\Controllers\EmailCenterController::class, 'storeAutomation'])->name('automations.store');
        Route::put('/automations/{id}', [\App\Http\Controllers\EmailCenterController::class, 'updateAutomation'])->name('automations.update');
        Route::delete('/automations/{id}', [\App\Http\Controllers\EmailCenterController::class, 'destroyAutomation'])->name('automations.destroy');
        Route::post('/automations/{id}/toggle', [\App\Http\Controllers\EmailCenterController::class, 'toggleAutomation'])->name('automations.toggle');
        Route::post('/automations/{id}/toggle-approval', [\App\Http\Controllers\EmailCenterController::class, 'toggleAutomationApproval'])->name('automations.toggle-approval');
        Route::post('/automations/logs/{id}/approve', [\App\Http\Controllers\EmailCenterController::class, 'approveAutomationLog'])->name('automations.approve-log');
        Route::post('/automations/logs/{id}/reject', [\App\Http\Controllers\EmailCenterController::class, 'rejectAutomationLog'])->name('automations.reject-log');
    });

    // Reporting per Divisi (Sesuai MoM Poin 6)
    Route::prefix('reports/division')->name('reports.division.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DivisionReportController::class, 'index'])->name('index');
        Route::get('/export', [\App\Http\Controllers\DivisionReportController::class, 'export'])->name('export');
    });

    Route::prefix('reports/workflow-kpi')->name('reports.workflow-kpi.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DivisionReportController::class, 'workflowKpi'])->name('index');
        Route::get('/export', [\App\Http\Controllers\DivisionReportController::class, 'exportWorkflowKpi'])->name('export');
    });

    // 5. Finance
    Route::prefix('finance')->name('finance.')->group(function () {
        Route::get('/', [FinanceController::class, 'index'])->name('index');
        Route::get('/pnl', [FinanceController::class, 'pnlReport'])->name('pnl');
        Route::get('/pnl/export', [FinanceController::class, 'exportPnl'])->name('pnl.export');
        Route::post('/customs-billing/{id}/pay', [FinanceController::class, 'payCustomsBilling'])->name('customs-billing.pay');

        // Form Deposit Klien & Saldo Berjalan (Sesuai MoM Poin 5)
        Route::prefix('deposits')->name('deposits.')->group(function () {
            Route::get('/', [\App\Http\Controllers\ClientDepositController::class, 'index'])->name('index');
            Route::post('/', [\App\Http\Controllers\ClientDepositController::class, 'store'])->name('store');
            Route::post('/deduct', [\App\Http\Controllers\ClientDepositController::class, 'deduct'])->name('deduct');
            Route::post('/{id}/confirm', [\App\Http\Controllers\ClientDepositController::class, 'confirm'])->name('confirm');
            Route::post('/{id}/refund', [\App\Http\Controllers\ClientDepositController::class, 'refund'])->name('refund');
            Route::get('/client/{clientId}/ledger', [\App\Http\Controllers\ClientDepositController::class, 'ledger'])->name('ledger');
            Route::get('/{id}/proof', [\App\Http\Controllers\ClientDepositController::class, 'downloadProof'])->name('proof');
        });
    });

    // 6. Accounting
    Route::prefix('accounting')->name('accounting.')->group(function () {
        Route::get('/', [AccountingController::class, 'index'])->name('index');
        Route::get('/export-ledger', [AccountingController::class, 'exportLedger'])->name('export-ledger');
        Route::get('/export-trial-balance', [AccountingController::class, 'exportTrialBalance'])->name('export-trial-balance');
        Route::get('/export-cash-flow', [AccountingController::class, 'exportCashFlow'])->name('export-cash-flow');
        Route::post('/manual-entry', [AccountingController::class, 'storeManualEntry'])->name('manual-entry');
        Route::post('/reverse/{id}', [AccountingController::class, 'reverseEntry'])->name('reverse');
        Route::post('/close-period', [AccountingController::class, 'closePeriod'])->name('close-period');
        Route::post('/reopen-period/{id}', [AccountingController::class, 'reopenPeriod'])->name('reopen-period');
        Route::post('/sync-historical', [AccountingController::class, 'syncHistorical'])->name('sync-historical');

        // Depresiasi Aset Berkala, Akta/Shareholder & Annual Budget Independen
        Route::get('/governance', [\App\Http\Controllers\AccountingGovernanceController::class, 'index'])->name('governance.index');
        Route::post('/governance/depreciate', [\App\Http\Controllers\AccountingGovernanceController::class, 'runDepreciation'])->name('governance.depreciate');
        Route::post('/governance/valuations', [\App\Http\Controllers\AccountingGovernanceController::class, 'storeValuation'])->name('governance.valuations.store');
        Route::post('/governance/valuations/{id}/reverse', [\App\Http\Controllers\AccountingGovernanceController::class, 'reverseValuation'])->name('governance.valuations.reverse');
        Route::post('/governance/deeds', [\App\Http\Controllers\AccountingGovernanceController::class, 'storeDeed'])->name('governance.deeds.store');
        Route::put('/governance/deeds/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'updateDeed'])->name('governance.deeds.update');
        Route::delete('/governance/deeds/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'destroyDeed'])->name('governance.deeds.destroy');
        Route::post('/governance/shareholders', [\App\Http\Controllers\AccountingGovernanceController::class, 'storeShareholder'])->name('governance.shareholders.store');
        Route::put('/governance/shareholders/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'updateShareholder'])->name('governance.shareholders.update');
        Route::post('/governance/shareholders/{id}/toggle', [\App\Http\Controllers\AccountingGovernanceController::class, 'toggleShareholder'])->name('governance.shareholders.toggle');
        Route::delete('/governance/shareholders/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'destroyShareholder'])->name('governance.shareholders.destroy');
        Route::post('/governance/budgets', [\App\Http\Controllers\AccountingGovernanceController::class, 'storeBudget'])->name('governance.budgets.store');
        Route::put('/governance/budgets/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'updateBudget'])->name('governance.budgets.update');
        Route::post('/governance/budgets/{id}/realization', [\App\Http\Controllers\AccountingGovernanceController::class, 'updateBudgetRealization'])->name('governance.budgets.realization');
        Route::delete('/governance/budgets/{id}', [\App\Http\Controllers\AccountingGovernanceController::class, 'destroyBudget'])->name('governance.budgets.destroy');

        // Master Bagan Akun (Chart of Accounts CRUD)
        Route::prefix('coa')->name('coa.')->group(function () {
            Route::get('/', [AccountingController::class, 'coaIndex'])->name('index');
            Route::post('/', [AccountingController::class, 'storeCoa'])->name('store');
            Route::put('/{id}', [AccountingController::class, 'updateCoa'])->name('update');
            Route::patch('/{id}/toggle', [AccountingController::class, 'toggleCoa'])->name('toggle');
            Route::delete('/{id}', [AccountingController::class, 'destroyCoa'])->name('destroy');
        });
    });

    // 7. AI Agent & MCP Integration Hub
    Route::prefix('ai')->name('ai.')->group(function () {
        Route::get('/', [AiAgentController::class, 'index'])->name('index');
        Route::post('/match-packing-list', [AiAgentController::class, 'matchPackingList'])->name('match-packing-list');
        Route::post('/classify-hs', [AiAgentController::class, 'classifyHs'])->name('classify-hs');
        Route::post('/classify', [AiAgentController::class, 'classifyHs'])->name('classify');
        Route::get('/models', [AiAgentController::class, 'models'])->name('models');
        Route::post('/settings', [AiAgentController::class, 'updateSettings'])->name('settings.update');
        Route::post('/test-connection', [AiAgentController::class, 'testConnection'])->name('test-connection');
    });
    Route::get('/settings/integrations/mcp', [\App\Http\Controllers\McpIntegrationController::class, 'index'])->name('settings.mcp');
    Route::post('/settings/integrations/mcp/tokens', [\App\Http\Controllers\McpIntegrationController::class, 'storeToken'])->name('settings.mcp.tokens.store');
    Route::delete('/settings/integrations/mcp/tokens/{id}', [\App\Http\Controllers\McpIntegrationController::class, 'revokeToken'])->name('settings.mcp.tokens.revoke');
    Route::get('/mcp', [\App\Http\Controllers\McpIntegrationController::class, 'index'])->name('mcp.hub');

    // 8. Manajemen Peran & Hak Akses (RBAC Cockpit) - Paritas Cooca Core
    Route::prefix('settings/roles')->name('settings.roles.')->group(function () {
        Route::get('/', [RoleController::class, 'index'])->name('index');
        Route::post('/', [RoleController::class, 'store'])->name('store');
        Route::put('/{role}', [RoleController::class, 'update'])->name('update');
        Route::delete('/{role}', [RoleController::class, 'destroy'])->name('destroy');
        Route::post('/members', [RoleController::class, 'storeMember'])->name('members.store');
        Route::put('/members/{user}', [RoleController::class, 'updateMemberRole'])->name('members.role');
        Route::delete('/members/{user}', [RoleController::class, 'destroyMember'])->name('members.destroy');
    });
    Route::get('/settings/roles-matrix', [RoleController::class, 'index'])->name('settings.roles');

    // 9. Setting & Konfigurasi Gateway (RBAC & User Management)
    Route::prefix('setting')->name('setting.')->group(function () {
        Route::get('/', [SettingController::class, 'index'])->name('index');
        Route::post('/users', [SettingController::class, 'storeUser'])->name('users.store');
        Route::put('/users/{user}', [SettingController::class, 'updateUser'])->name('users.update');
        Route::post('/user/{user}/role', [SettingController::class, 'updateUserRole'])->name('user-role');
        Route::post('/users/{user}/toggle-status', [SettingController::class, 'toggleUserStatus'])->name('users.toggle-status');
        Route::post('/users/{user}/reset-password', [SettingController::class, 'resetUserPassword'])->name('users.reset-password');
        Route::delete('/users/{user}', [SettingController::class, 'destroyUser'])->name('users.destroy');
        Route::post('/roles/{role}/permissions', [SettingController::class, 'updateRolePermissions'])->name('roles.permissions');

        // Centralized Settings for WhatsApp WABA & Social Media Official Channels
        Route::post('/ceisa', [SettingController::class, 'updateCeisaSettings'])->name('ceisa.update');
        Route::post('/whatsapp', [SettingController::class, 'updateWaSettings'])->name('whatsapp.update');
        Route::post('/social/connect', [SettingController::class, 'connectSocialAccount'])->name('social.connect');
        Route::post('/social/{id}/disconnect', [SettingController::class, 'disconnectSocialAccount'])->name('social.disconnect');

        // Kebijakan Keamanan Sesi 7 Hari (Reset Senin)
        Route::post('/session', [SettingController::class, 'updateSessionSettings'])->name('session.update');
        Route::post('/session/force-reset', [SettingController::class, 'forceResetSessions'])->name('session.force-reset');

        // Parameterization Zero Hardcoding Management
        Route::post('/parameters', [SettingController::class, 'updateSystemParameters'])->name('parameters.update');
        Route::post('/features', [SettingController::class, 'updateFeatureSettings'])->name('features.update');

        // Konfigurasi Master MoM ERP & Backup Retensi 10 Tahun
        Route::post('/mom-config', [SettingController::class, 'updateMomConfig'])->name('mom-config.update');
        Route::post('/backup-now', [SettingController::class, 'triggerManualBackup'])->name('backup-now');
        Route::post('/test-smtp', [SettingController::class, 'testSmtpConnection'])->name('test-smtp');
    });

    // Master Template & Dokumen (CRUD Engine: Email 4 Divisi, 4 Surat Jalan, & Klausul Kontrak)
    Route::prefix('settings/templates')->name('settings.templates.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DocumentTemplateController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\DocumentTemplateController::class, 'store'])->name('store');
        Route::put('/{id}', [\App\Http\Controllers\DocumentTemplateController::class, 'update'])->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\DocumentTemplateController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/duplicate', [\App\Http\Controllers\DocumentTemplateController::class, 'duplicate'])->name('duplicate');
        Route::post('/{id}/default', [\App\Http\Controllers\DocumentTemplateController::class, 'setDefault'])->name('set-default');
        Route::get('/{id}/preview', [\App\Http\Controllers\DocumentTemplateController::class, 'preview'])->name('preview');
        Route::post('/{id}/test-send', [\App\Http\Controllers\DocumentTemplateController::class, 'testSend'])->name('test-send');
    });

    Route::prefix('config')->name('config.')->group(function () {
        Route::get('/', [CeisaConfigController::class, 'index'])->name('index');
        Route::post('/references', [CeisaConfigController::class, 'storeReference'])->name('references.store');
        Route::put('/references/{id}', [CeisaConfigController::class, 'updateReference'])->name('references.update');
        Route::patch('/references/{id}/toggle', [CeisaConfigController::class, 'toggleReference'])->name('references.toggle');
        Route::delete('/references/{id}', [CeisaConfigController::class, 'destroyReference'])->name('references.destroy');
        Route::post('/test-auth', [CeisaConfigController::class, 'testAuth'])->name('test-auth');
        Route::post('/sync-hs-codes', [CeisaConfigController::class, 'syncHsCodes'])->name('sync-hs-codes');
        Route::post('/sync-hs-api', [CeisaConfigController::class, 'syncHsFromApi'])->name('sync-hs-api');
        Route::post('/import-hs-tariffs', [CeisaConfigController::class, 'importHsTariffs'])->name('import-hs-tariffs');
        Route::post('/import-insw-json', [CeisaConfigController::class, 'importInswJson'])->name('import-insw-json');
        Route::put('/hs-codes/{id}/verify', [CeisaConfigController::class, 'verifyHsCode'])->name('hs-codes.verify');
        Route::post('/test-hs', [CeisaConfigController::class, 'testHsCode'])->name('test-hs');
        Route::post('/sync-document', [CeisaConfigController::class, 'syncDocument'])->name('sync-document');
        Route::post('/import-document', [CeisaConfigController::class, 'importDocument'])->name('import-document');
        Route::post('/sync-all-active', [CeisaConfigController::class, 'syncAllActive'])->name('sync-all-active');
        Route::post('/sync-all', [CeisaConfigController::class, 'syncAllEverything'])->name('sync-all');
        Route::post('/save-settings', [CeisaConfigController::class, 'saveApiSettings'])->name('save-settings');
    });

    // ==========================================
    // Core Bisnis End-to-End Workflow Routes
    // ==========================================
    // Import Massal Cerdas & Lompat Tahap Operasional
    Route::prefix('core/import')->name('core.import.')->group(function () {
        Route::get('/', [\App\Http\Controllers\BatchImportController::class, 'index'])->name('index');
        Route::post('/store', [\App\Http\Controllers\BatchImportController::class, 'store'])->name('store');
        Route::get('/batch/{id}', [\App\Http\Controllers\BatchImportController::class, 'show'])->name('show');
        Route::delete('/batch/{id}', [\App\Http\Controllers\BatchImportController::class, 'destroy'])->name('destroy');
        Route::get('/review/{docId}', [\App\Http\Controllers\BatchImportController::class, 'review'])->name('review');
        Route::get('/doc/{docId}/preview', [\App\Http\Controllers\BatchImportController::class, 'previewDocument'])->name('doc.preview');
        Route::delete('/doc/{docId}', [\App\Http\Controllers\BatchImportController::class, 'destroyDocument'])->name('doc.destroy');
        Route::post('/fields/{fieldId}/update', [\App\Http\Controllers\BatchImportController::class, 'updateField'])->name('fields.update');
        Route::post('/apply/{docId}', [\App\Http\Controllers\BatchImportController::class, 'applyToShipment'])->name('apply');
        Route::post('/doc/{docId}/apply', [\App\Http\Controllers\BatchImportController::class, 'applyToShipment'])->name('doc.apply');
        Route::post('/jump/{shipmentId}', [\App\Http\Controllers\BatchImportController::class, 'jumpStage'])->name('jump');
        Route::get('/jump-requests', [\App\Http\Controllers\BatchImportController::class, 'jumpRequests'])->name('jump-requests.index');
        Route::post('/jump-requests/{id}/approve', [\App\Http\Controllers\BatchImportController::class, 'approveJumpRequest'])->name('jump-requests.approve');
        Route::post('/jump-requests/{id}/reject', [\App\Http\Controllers\BatchImportController::class, 'rejectJumpRequest'])->name('jump-requests.reject');
        Route::get('/sources', [\App\Http\Controllers\BatchImportController::class, 'sourcesIndex'])->name('sources.index');
        Route::post('/sources', [\App\Http\Controllers\BatchImportController::class, 'storeSource'])->name('sources.store');
        Route::delete('/sources/{id}', [\App\Http\Controllers\BatchImportController::class, 'destroySource'])->name('sources.destroy');
    });

    // Tim Document Project Lifecycle (P01 - P19)
    Route::prefix('core/document')->name('core.document.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ShipmentProjectController::class, 'index'])->name('index');
        Route::get('/system-sources', [\App\Http\Controllers\ShipmentProjectController::class, 'systemSources'])->name('system-sources');
        Route::post('/create-from-source', [\App\Http\Controllers\ShipmentProjectController::class, 'createFromSystemSource'])->name('create-from-source');
        Route::post('/store', [\App\Http\Controllers\ShipmentProjectController::class, 'store'])->name('store');
        Route::post('/quick-client', [\App\Http\Controllers\ShipmentProjectController::class, 'quickCreateClient'])->name('quick-client');
        Route::post('/{id}/client-legal', [\App\Http\Controllers\ShipmentProjectController::class, 'uploadClientLegal'])->name('client-legal.store');
        Route::post('/parse-documents', [\App\Http\Controllers\ShipmentProjectController::class, 'parseDocuments'])->name('parse-documents');
        Route::get('/modals/{modal}', [\App\Http\Controllers\ShipmentProjectController::class, 'loadModal'])->name('modals.index');
        Route::get('/{id}/modals/{modal}', [\App\Http\Controllers\ShipmentProjectController::class, 'loadShowModal'])->name('modals.show');
        Route::get('/{id}', [\App\Http\Controllers\ShipmentProjectController::class, 'show'])->name('show');
        Route::post('/{id}/advance-stage', [\App\Http\Controllers\ShipmentProjectController::class, 'advanceStage'])->name('advance-stage');
        Route::delete('/{id}', [\App\Http\Controllers\ShipmentProjectController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/sync-from-docs', [\App\Http\Controllers\ShipmentProjectController::class, 'reSyncFromDocs'])->name('sync-from-docs');
        Route::post('/{id}/upload-document', [\App\Http\Controllers\ShipmentProjectController::class, 'uploadDocument'])->name('upload-document');
        Route::get('/{id}/download-doc/{docId}', [\App\Http\Controllers\ShipmentProjectController::class, 'downloadDocument'])->name('download-doc');
        Route::get('/{id}/preview-doc/{docId}', [\App\Http\Controllers\ShipmentProjectController::class, 'previewDocument'])->name('preview-doc');
        Route::post('/{id}/verify-document/{docId}', [\App\Http\Controllers\ShipmentProjectController::class, 'verifyDocument'])->name('verify-document');
        Route::post('/{id}/verify-all', [\App\Http\Controllers\ShipmentProjectController::class, 'verifyAllDocuments'])->name('verify-all');
        Route::post('/{id}/item-document/store', [\App\Http\Controllers\ShipmentProjectController::class, 'addItemCustomsDocument'])->name('item-document.store');
        Route::get('/{id}/item-document/{docId}/preview', [\App\Http\Controllers\ShipmentProjectController::class, 'previewItemDocument'])->name('item-document.preview');
        Route::post('/{id}/item-document/{docId}', [\App\Http\Controllers\ShipmentProjectController::class, 'updateItemDocument'])->name('item-document.update');
        Route::delete('/{id}/item-document/{docId}', [\App\Http\Controllers\ShipmentProjectController::class, 'deleteItemDocument'])->name('item-document.destroy');
        Route::post('/{id}/item-document/{docId}/verify', [\App\Http\Controllers\ShipmentProjectController::class, 'verifyItemDocument'])->name('item-document.verify');
        Route::post('/{id}/detect-hs', [\App\Http\Controllers\ShipmentProjectController::class, 'detectHsCode'])->name('detect-hs');
        Route::post('/{id}/items', [\App\Http\Controllers\ShipmentProjectController::class, 'addItem'])->name('items.store');
        Route::put('/{id}/items/{itemId}', [\App\Http\Controllers\ShipmentProjectController::class, 'updateItem'])->name('items.update');
        Route::delete('/{id}/items/{itemId}', [\App\Http\Controllers\ShipmentProjectController::class, 'deleteItem'])->name('items.destroy');
        Route::get('/{id}/verify-packing-list', [\App\Http\Controllers\ShipmentProjectController::class, 'verifyPackingList'])->name('verify-packing-list');
        Route::post('/{id}/verify-packing-list', [\App\Http\Controllers\ShipmentProjectController::class, 'verifyPackingList'])->name('verify-packing-list.post');
        Route::post('/{id}/generate-pib-peb', [\App\Http\Controllers\ShipmentProjectController::class, 'generatePibPeb'])->name('generate-pib-peb.post');
        Route::get('/{id}/review', [\App\Http\Controllers\DocumentReviewController::class, 'show'])->name('review');
        Route::post('/{id}/review/comment', [\App\Http\Controllers\DocumentReviewController::class, 'storeComment'])->name('review.comment');
        Route::post('/{id}/review/comment/{commentId}/resolve', [\App\Http\Controllers\DocumentReviewController::class, 'resolveComment'])->name('review.comment.resolve');
        Route::post('/{id}/review/checklist', [\App\Http\Controllers\DocumentReviewController::class, 'toggleChecklist'])->name('review.checklist');
        Route::post('/{id}/review/revision', [\App\Http\Controllers\DocumentReviewController::class, 'createRevision'])->name('review.revision');
        Route::post('/{id}/review/approve', [\App\Http\Controllers\DocumentReviewController::class, 'approve'])->name('review.approve');
        Route::post('/{id}/review/checked', [\App\Http\Controllers\DocumentReviewController::class, 'markChecked'])->name('review.checked');
        Route::post('/{id}/review/send-email', [\App\Http\Controllers\DocumentReviewController::class, 'sendReviewEmail'])->name('review.send-email');
        Route::post('/{id}/import-packing-list-excel', [\App\Http\Controllers\DocumentReviewController::class, 'importPackingListExcel'])->name('import-packing-list-excel');
        Route::post('/{id}/submit-ceisa', [\App\Http\Controllers\ShipmentProjectController::class, 'generateAndSubmitCeisa'])->name('submit-ceisa');
        Route::post('/{id}/send-billing-email', [\App\Http\Controllers\ShipmentProjectController::class, 'sendBillingEmailToCustomer'])->name('send-billing-email');
        Route::post('/{id}/complete-drafter', [\App\Http\Controllers\ShipmentProjectController::class, 'completeDrafterStage'])->name('complete-drafter');
        Route::post('/{id}/upload-ceisa-supporting', [\App\Http\Controllers\ShipmentProjectController::class, 'uploadSupportingToCeisa'])->name('upload-ceisa-supporting');
        Route::post('/{id}/generate-portal', [\App\Http\Controllers\ClientPortalController::class, 'generateToken'])->name('generate-portal');
        Route::post('/{id}/rollback-stage', [\App\Http\Controllers\ShipmentProjectController::class, 'rollbackStage'])->name('rollback-stage');
        Route::get('/{id}/discrepancies', [\App\Http\Controllers\ShipmentProjectController::class, 'discrepancies'])->name('discrepancies');
        Route::post('/{id}/discrepancies/{discId}/resolve', [\App\Http\Controllers\ShipmentProjectController::class, 'resolveDiscrepancy'])->name('discrepancies.resolve');
        
        // Penugasan & Workflow PIC Per Pos (11 Tahap)
        Route::post('/{id}/assign-auto-pic', [\App\Http\Controllers\ProjectTrackingController::class, 'assignAutoPic'])->name('assign-auto-pic');
        Route::post('/{id}/set-pic', [\App\Http\Controllers\ProjectTrackingController::class, 'setPic'])->name('set-pic');
        Route::post('/{id}/remove-pic', [\App\Http\Controllers\ProjectTrackingController::class, 'removePic'])->name('remove-pic');
        Route::post('/{id}/take-over-pic', [\App\Http\Controllers\ProjectTrackingController::class, 'takeOverPic'])->name('take-over-pic');
    });

    // Integrated Project Tracking Cockpit (11 Tahap Workflow & Workload Matriks + Excel Tracking Dok)
    Route::get('/core/tracking', [\App\Http\Controllers\ProjectTrackingController::class, 'index'])->name('core.tracking.index');
    Route::post('/core/tracking/sla-config', [\App\Http\Controllers\ProjectTrackingController::class, 'updateStageSla'])->name('core.tracking.sla-config');
    Route::post('/core/tracking/prerequisites', [\App\Http\Controllers\ProjectTrackingController::class, 'storePrerequisite'])->name('core.tracking.prerequisites.store');
    Route::put('/core/tracking/prerequisites/{id}', [\App\Http\Controllers\ProjectTrackingController::class, 'updatePrerequisite'])->name('core.tracking.prerequisites.update');
    Route::delete('/core/tracking/prerequisites/{id}', [\App\Http\Controllers\ProjectTrackingController::class, 'destroyPrerequisite'])->name('core.tracking.prerequisites.destroy');
    Route::post('/core/tracking/auto-assign-all', [\App\Http\Controllers\ProjectTrackingController::class, 'autoAssignAll'])->name('core.tracking.auto-assign-all');
    Route::post('/core/tracking/{id}/quick-update', [\App\Http\Controllers\ProjectTrackingController::class, 'quickUpdateTrackingDok'])->name('core.tracking.quick-update');
    Route::post('/core/tracking/{id}/live-detect', [\App\Http\Controllers\TrafficWorkflowController::class, 'detectLiveArrival'])->name('core.tracking.live-detect');

    // Kamus HS Code per Klien (Sesuai MoM Poin 12)
    Route::prefix('core/client-hs-codes')->name('core.client-hs-codes.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ClientHsCodeController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ClientHsCodeController::class, 'store'])->name('store');
        Route::put('/{id}', [\App\Http\Controllers\ClientHsCodeController::class, 'update'])->name('update');
        Route::post('/{id}/approve', [\App\Http\Controllers\ClientHsCodeController::class, 'approve'])->name('approve');
        Route::delete('/{id}', [\App\Http\Controllers\ClientHsCodeController::class, 'destroy'])->name('destroy');
        Route::get('/suggest', [\App\Http\Controllers\ClientHsCodeController::class, 'suggest'])->name('suggest');
    });

    // Tim DO Lifecycle & Shipping Line Automation
    Route::prefix('core/do')->name('core.do.')->group(function () {
        Route::get('/', [\App\Http\Controllers\DoWorkflowController::class, 'index'])->name('index');
        Route::post('/{id}/send-email', [\App\Http\Controllers\DoWorkflowController::class, 'sendVendorEmail'])->name('send-email');
        Route::post('/{id}/eta', [\App\Http\Controllers\DoWorkflowController::class, 'updateEta'])->name('eta.update');
        Route::post('/{id}/eta-sync', [\App\Http\Controllers\DoWorkflowController::class, 'syncEtaFromApi'])->name('eta.sync');
        Route::post('/{id}/documents', [\App\Http\Controllers\DoWorkflowController::class, 'uploadDocument'])->name('documents.store');
        Route::get('/{id}/documents/{docId}/download', [\App\Http\Controllers\DoWorkflowController::class, 'downloadDocument'])->name('documents.download');
        Route::get('/{id}/download-all-pdf', [\App\Http\Controllers\DoWorkflowController::class, 'downloadAllPdf'])->name('download-all-pdf');
        Route::post('/{id}/payment-request', [\App\Http\Controllers\DoWorkflowController::class, 'storePaymentRequest'])->name('payment-request.store');
        Route::post('/{id}/check-shipping-account', [\App\Http\Controllers\DoWorkflowController::class, 'storeShippingAccountCheck'])->name('shipping-account.store');
        Route::post('/{id}/extensions', [\App\Http\Controllers\DoWorkflowController::class, 'requestExtension'])->name('extensions.store');
        Route::post('/{id}/extensions/{extId}/complete', [\App\Http\Controllers\DoWorkflowController::class, 'completeExtension'])->name('extensions.complete');
        Route::post('/{id}/extensions/{extId}/update', [\App\Http\Controllers\DoWorkflowController::class, 'updateExtension'])->name('extensions.update');
        Route::post('/{id}/dates', [\App\Http\Controllers\DoWorkflowController::class, 'updateDoDates'])->name('dates.update');
        Route::post('/{id}/release-do', [\App\Http\Controllers\DoWorkflowController::class, 'releaseDo'])->name('release-do');
    });

    // Tim Traffic Lifecycle, Behandle, Foto Pemeriksaan & Resealing, & Gate Out
    Route::prefix('core/traffic')->name('core.traffic.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TrafficWorkflowController::class, 'index'])->name('index');
        Route::get('/ops', [\App\Http\Controllers\TrafficOpsController::class, 'index'])->name('ops');
        Route::post('/ops/surat-tugas', [\App\Http\Controllers\TrafficOpsController::class, 'storeSuratTugas'])->name('ops.surat-tugas.store');
        Route::get('/ops/surat-tugas/{suratId}/print', [\App\Http\Controllers\TrafficOpsController::class, 'printSuratTugas'])->name('ops.surat-tugas.print');
        Route::post('/ops/trucking-portal', [\App\Http\Controllers\TrafficOpsController::class, 'generateTruckingPortal'])->name('ops.trucking-portal.store');
        Route::post('/ops/messenger', [\App\Http\Controllers\TrafficOpsController::class, 'storeMessengerTask'])->name('ops.messenger.store');
        Route::post('/ops/messenger/{taskId}/complete', [\App\Http\Controllers\TrafficOpsController::class, 'completeMessengerTask'])->name('ops.messenger.complete');
        Route::post('/{id}/customs-status', [\App\Http\Controllers\TrafficWorkflowController::class, 'updateCustomsStatus'])->name('customs-status');
        Route::post('/{id}/tracking', [\App\Http\Controllers\TrafficWorkflowController::class, 'updateTracking'])->name('tracking.update');
        Route::post('/{id}/live-detect', [\App\Http\Controllers\TrafficWorkflowController::class, 'detectLiveArrival'])->name('live-detect');
        Route::post('/{id}/customs-responses', [\App\Http\Controllers\TrafficWorkflowController::class, 'updateCustomsResponses'])->name('customs-responses');
        Route::post('/{id}/inspection-photos', [\App\Http\Controllers\TrafficWorkflowController::class, 'uploadInspectionPhotos'])->name('inspection-photos.store');
        Route::get('/{id}/inspection-photos/{photoId}', [\App\Http\Controllers\TrafficWorkflowController::class, 'showInspectionPhoto'])->name('inspection-photos.show');
        Route::delete('/{id}/inspection-photos/{photoId}', [\App\Http\Controllers\TrafficWorkflowController::class, 'deleteInspectionPhoto'])->name('inspection-photos.destroy');
        Route::post('/{id}/operation-costs', [\App\Http\Controllers\TrafficWorkflowController::class, 'storeOperationCost'])->name('operation-costs.store');
        Route::post('/{id}/expense-request', [\App\Http\Controllers\TrafficWorkflowController::class, 'storeExpenseRequest'])->name('expense-request.store');
        Route::post('/{id}/gate-out', [\App\Http\Controllers\TrafficWorkflowController::class, 'gateOut'])->name('gate-out');
        Route::post('/{id}/deliver-pod', [\App\Http\Controllers\TrafficWorkflowController::class, 'deliverPod'])->name('deliver-pod');
        Route::get('/{id}/pod-file', [\App\Http\Controllers\TrafficWorkflowController::class, 'showPodFile'])->name('pod-file.show');
    });

    // Finance Invoices (P19)
    Route::prefix('finance/invoices')->name('finance.invoices.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ClientInvoiceController::class, 'index'])->name('index');
        Route::get('/create', [\App\Http\Controllers\ClientInvoiceController::class, 'create'])->name('create');
        Route::get('/project-expenses/{shipmentId}', [\App\Http\Controllers\ClientInvoiceController::class, 'projectExpenses'])->name('project-expenses');
        Route::post('/store', [\App\Http\Controllers\ClientInvoiceController::class, 'store'])->name('store');
        Route::post('/batch-pay', [\App\Http\Controllers\ClientInvoiceController::class, 'recordBatchPayment'])->name('batch-pay');
        Route::get('/{id}', [\App\Http\Controllers\ClientInvoiceController::class, 'show'])->name('show');
        Route::get('/{id}/edit', [\App\Http\Controllers\ClientInvoiceController::class, 'edit'])->name('edit');
        Route::put('/{id}', [\App\Http\Controllers\ClientInvoiceController::class, 'update'])->name('update');
        Route::post('/{id}/publish', [\App\Http\Controllers\ClientInvoiceController::class, 'publish'])->name('publish');
        Route::post('/{id}/items', [\App\Http\Controllers\ClientInvoiceController::class, 'addItem'])->name('items.store');
        Route::put('/{id}/items/{lineId}', [\App\Http\Controllers\ClientInvoiceController::class, 'updateItem'])->name('items.update');
        Route::delete('/{id}/items/{lineId}', [\App\Http\Controllers\ClientInvoiceController::class, 'deleteItem'])->name('items.destroy');
        Route::post('/{id}/revise', [\App\Http\Controllers\ClientInvoiceController::class, 'revise'])->name('revise');
        Route::post('/{id}/note', [\App\Http\Controllers\ClientInvoiceController::class, 'issueNote'])->name('note');
        Route::post('/{id}/void', [\App\Http\Controllers\ClientInvoiceController::class, 'voidInvoice'])->name('void');
        Route::post('/{id}/partial-pay', [\App\Http\Controllers\ClientInvoiceController::class, 'recordPayment'])->name('partial-pay');
        Route::post('/{id}/pay', [\App\Http\Controllers\ClientInvoiceController::class, 'markAsPaid'])->name('pay');
    });

    // Finance Bills (AP - Hutang Vendor Pelayaran, Trucking, TPS)
    Route::prefix('finance/bills')->name('finance.bills.')->group(function () {
        Route::get('/', [\App\Http\Controllers\VendorBillController::class, 'index'])->name('index');
        Route::post('/store', [\App\Http\Controllers\VendorBillController::class, 'store'])->name('store');
        Route::post('/{id}/approve', [\App\Http\Controllers\VendorBillController::class, 'approve'])->name('approve');
        Route::post('/{id}/reject', [\App\Http\Controllers\VendorBillController::class, 'reject'])->name('reject');
        Route::post('/{id}/pay', [\App\Http\Controllers\VendorBillController::class, 'pay'])->name('pay');
    });

    // Finance Cash & Bank (Buku Kas, Mutasi, Pindah Buku & Rekonsiliasi BCA/Mandiri)
    Route::prefix('finance/cash-bank')->name('finance.cash-bank.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CashBankController::class, 'index'])->name('index');
        Route::post('/accounts', [\App\Http\Controllers\CashBankController::class, 'storeAccount'])->name('accounts.store');
        Route::put('/accounts/{id}', [\App\Http\Controllers\CashBankController::class, 'updateAccount'])->name('accounts.update');
        Route::patch('/accounts/{id}/toggle', [\App\Http\Controllers\CashBankController::class, 'toggleAccount'])->name('accounts.toggle');
        Route::delete('/accounts/{id}', [\App\Http\Controllers\CashBankController::class, 'destroyAccount'])->name('accounts.destroy');
        Route::post('/transactions', [\App\Http\Controllers\CashBankController::class, 'storeTransaction'])->name('transactions.store');
        Route::post('/transfer', [\App\Http\Controllers\CashBankController::class, 'transfer'])->name('transfer');
        Route::post('/transactions/{id}/reconcile', [\App\Http\Controllers\CashBankController::class, 'reconcile'])->name('transactions.reconcile');
        Route::get('/reconcile-center', [\App\Http\Controllers\BankReconciliationController::class, 'index'])->name('recon.index');
        Route::post('/reconcile-center/import', [\App\Http\Controllers\BankReconciliationController::class, 'import'])->name('recon.import');
        Route::post('/reconcile-center/lines/{lineId}/match', [\App\Http\Controllers\BankReconciliationController::class, 'manualMatch'])->name('recon.match');
        Route::post('/reconcile-center/lines/{lineId}/unmatch', [\App\Http\Controllers\BankReconciliationController::class, 'unmatch'])->name('recon.unmatch');
        Route::get('/reconcile-center/{batchId}/export', [\App\Http\Controllers\BankReconciliationController::class, 'exportReport'])->name('recon.export');
    });

    // Finance Approval Center & 9 Laporan Finance Terintegrasi
    Route::get('/finance/approvals', [\App\Http\Controllers\FinanceOpsController::class, 'approvals'])->name('finance.approvals');
    Route::post('/finance/expenses/store', [\App\Http\Controllers\FinanceOpsController::class, 'storeExpense'])->name('finance.expenses.store');
    Route::post('/finance/expenses/{id}/approve', [\App\Http\Controllers\FinanceOpsController::class, 'approveExpense'])->name('finance.expenses.approve');
    Route::post('/finance/expenses/{id}/pay', [\App\Http\Controllers\FinanceOpsController::class, 'payExpense'])->name('finance.expenses.pay');
    Route::post('/finance/expenses/{id}/reject', [\App\Http\Controllers\FinanceOpsController::class, 'rejectExpense'])->name('finance.expenses.reject');
    Route::get('/finance/expenses/{id}/file/{type}', [\App\Http\Controllers\FinanceOpsController::class, 'downloadExpenseFile'])->name('finance.expenses.file');
    Route::get('/finance/do-payments/{id}/file/{type}', [\App\Http\Controllers\FinanceOpsController::class, 'downloadDoPaymentFile'])->name('finance.do-payments.file');
    Route::post('/finance/do-payments/{id}/pay', [\App\Http\Controllers\FinanceOpsController::class, 'payDoPayment'])->name('finance.do-payments.pay');
    Route::post('/finance/payroll-runs/{id}/recap-paid', [\App\Http\Controllers\FinanceOpsController::class, 'markPayrollRecapPaid'])->name('finance.payroll-runs.recap-paid');
    Route::get('/finance/reports', [\App\Http\Controllers\FinanceOpsController::class, 'reports'])->name('finance.reports');

    // Master Komponen Biaya (Cost Items Catalog)
    Route::prefix('finance/cost-items')->name('finance.cost-items.')->group(function () {
        Route::get('/', [\App\Http\Controllers\MasterCostItemController::class, 'index'])->name('index');
        Route::get('/lookup', [\App\Http\Controllers\MasterCostItemController::class, 'lookup'])->name('lookup');
        Route::post('/', [\App\Http\Controllers\MasterCostItemController::class, 'store'])->name('store');
        Route::put('/{id}', [\App\Http\Controllers\MasterCostItemController::class, 'update'])->name('update');
        Route::patch('/{id}/toggle', [\App\Http\Controllers\MasterCostItemController::class, 'toggle'])->name('toggle');
        Route::delete('/{id}', [\App\Http\Controllers\MasterCostItemController::class, 'destroy'])->name('destroy');
    });

    // Finance Tax (Perpajakan PPN 1.1% PMK 71/2022 & PPh 23 + Master Tax Rules & Kurs KMK + Pelaporan Faktur Pajak Coretax)
    Route::prefix('finance/tax')->name('finance.tax.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TaxController::class, 'index'])->name('index');
        Route::get('/export-efaktur', [\App\Http\Controllers\TaxController::class, 'exportEfaktur'])->name('export');
        Route::get('/export-coretax-xml', [\App\Http\Controllers\TaxController::class, 'exportCoretaxXml'])->name('export-coretax-xml');
        Route::post('/project-faktur', [\App\Http\Controllers\TaxController::class, 'storeProjectTaxInvoice'])->name('project-faktur.store');
        Route::put('/project-faktur/{id}', [\App\Http\Controllers\TaxController::class, 'updateProjectTaxInvoice'])->name('project-faktur.update');
        Route::post('/project-faktur/{id}/upload-efaktur', [\App\Http\Controllers\TaxController::class, 'uploadCoretaxEfaktur'])->name('project-faktur.upload');
        Route::post('/project-faktur/{id}/mark-reported', [\App\Http\Controllers\TaxController::class, 'markProjectTaxReported'])->name('project-faktur.report');
        Route::get('/project-faktur/{id}/download', [\App\Http\Controllers\TaxController::class, 'downloadCoretaxEfaktur'])->name('project-faktur.download');
        Route::delete('/project-faktur/{id}', [\App\Http\Controllers\TaxController::class, 'destroyProjectTaxInvoice'])->name('project-faktur.destroy');
        Route::post('/rules', [\App\Http\Controllers\TaxController::class, 'storeRule'])->name('rules.store');
        Route::put('/rules/{id}', [\App\Http\Controllers\TaxController::class, 'updateRule'])->name('rules.update');
        Route::patch('/rules/{id}/toggle', [\App\Http\Controllers\TaxController::class, 'toggleRule'])->name('rules.toggle');
        Route::delete('/rules/{id}', [\App\Http\Controllers\TaxController::class, 'destroyRule'])->name('rules.destroy');
        Route::post('/exchange-rates', [\App\Http\Controllers\TaxController::class, 'storeExchangeRate'])->name('exchange-rates.store');
        Route::put('/exchange-rates/{id}', [\App\Http\Controllers\TaxController::class, 'updateExchangeRate'])->name('exchange-rates.update');
        Route::delete('/exchange-rates/{id}', [\App\Http\Controllers\TaxController::class, 'destroyExchangeRate'])->name('exchange-rates.destroy');
    });

    // CRM Quotations (Penawaran Harga)
    Route::prefix('crm/quotations')->name('crm.quotations.')->group(function () {
        Route::get('/', [\App\Http\Controllers\QuotationController::class, 'index'])->name('index');
        Route::post('/store', [\App\Http\Controllers\QuotationController::class, 'store'])->name('store');
        Route::put('/{id}', [\App\Http\Controllers\QuotationController::class, 'update'])->name('update');
        Route::delete('/{id}', [\App\Http\Controllers\QuotationController::class, 'destroy'])->name('destroy');
        Route::post('/{id}/status', [\App\Http\Controllers\QuotationController::class, 'updateStatus'])->name('status');
        Route::post('/{id}/approve-discount', [\App\Http\Controllers\QuotationController::class, 'approveDiscount'])->name('approve-discount');
        Route::post('/{id}/convert-to-so', [\App\Http\Controllers\QuotationController::class, 'convertToSalesOrder'])->name('convert-to-so');
        Route::post('/{id}/convert-to-invoice', [\App\Http\Controllers\QuotationController::class, 'convertToInvoice'])->name('convert-to-invoice');
        Route::post('/{id}/convert-to-project', [\App\Http\Controllers\QuotationController::class, 'convertToProject'])->name('convert-to-project');
    });

    // ==========================================
    // Sales Visits Lapangan (Geofencing 200m)
    // ==========================================
    Route::prefix('crm/sales-visits')->name('crm.sales-visits.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SalesVisitController::class, 'index'])->name('index');
        Route::post('/check-in', [\App\Http\Controllers\SalesVisitController::class, 'checkIn'])->name('check-in');
        Route::post('/{id}/check-out', [\App\Http\Controllers\SalesVisitController::class, 'checkOut'])->name('check-out');
        Route::get('/{id}/photo', [\App\Http\Controllers\SalesVisitController::class, 'showPhoto'])->name('photo');
    });

    // ==========================================
    // Enterprise Salesman Tracking & Field Activity
    // ==========================================
    Route::prefix('crm/sales-tracking')->name('crm.sales-tracking.')->group(function () {
        Route::get('/', [\App\Http\Controllers\SalesTrackingController::class, 'index'])->name('index');
        Route::post('/ping', [\App\Http\Controllers\SalesTrackingController::class, 'pingLocation'])->name('ping');
        Route::get('/live-data', [\App\Http\Controllers\SalesTrackingController::class, 'liveData'])->name('live-data');
        Route::get('/route-data', [\App\Http\Controllers\SalesTrackingController::class, 'routeData'])->name('route-data');
        Route::post('/targets', [\App\Http\Controllers\SalesTrackingController::class, 'storeTarget'])->name('targets.store');
        Route::get('/reports/export', [\App\Http\Controllers\SalesTrackingController::class, 'exportReport'])->name('reports.export');
    });

    // ==========================================
    // To-Do & Task Delegation Engine (F23)
    // ==========================================
    Route::prefix('todos')->name('todos.')->group(function () {
        Route::get('/', [\App\Http\Controllers\TodoController::class, 'index'])->name('index');
        Route::post('/store', [\App\Http\Controllers\TodoController::class, 'store'])->name('store');
        Route::post('/trigger-daily-briefing', [\App\Http\Controllers\TodoController::class, 'triggerDailyBriefing'])->name('trigger-daily-briefing');
        Route::post('/notifications/read-all', [\App\Http\Controllers\TodoController::class, 'markAllNotificationsRead'])->name('notifications.read-all');
        Route::post('/notifications/{id}/read', [\App\Http\Controllers\TodoController::class, 'markNotificationRead'])->name('notifications.read');
        Route::post('/{id}/status', [\App\Http\Controllers\TodoController::class, 'updateStatus'])->name('status');
        Route::post('/{id}/toggle-checklist', [\App\Http\Controllers\TodoController::class, 'toggleChecklist'])->name('toggle-checklist');
        Route::post('/{id}/delegate', [\App\Http\Controllers\TodoController::class, 'delegate'])->name('delegate');
    });

    // ==========================================
    // Enterprise Assets Management (Karyawan & Perusahaan)
    // ==========================================
    Route::prefix('assets')->name('assets.')->group(function () {
        Route::get('/', [\App\Http\Controllers\AssetManagementController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\AssetManagementController::class, 'store'])->name('store');
        Route::put('/{asset}', [\App\Http\Controllers\AssetManagementController::class, 'update'])->name('update');
        Route::delete('/{asset}', [\App\Http\Controllers\AssetManagementController::class, 'destroy'])->name('destroy');
        Route::post('/categories', [\App\Http\Controllers\AssetManagementController::class, 'storeCategory'])->name('categories.store');
        Route::delete('/categories/{code}', [\App\Http\Controllers\AssetManagementController::class, 'destroyCategory'])->name('categories.destroy');
        Route::post('/{asset}/assign', [\App\Http\Controllers\AssetManagementController::class, 'assign'])->name('assign');
        Route::post('/{asset}/return', [\App\Http\Controllers\AssetManagementController::class, 'returnAsset'])->name('return');
        Route::get('/export', [\App\Http\Controllers\AssetManagementController::class, 'export'])->name('export');
    });

    // ==========================================
    // Enterprise Project Management
    // ==========================================
    Route::prefix('projects')->name('projects.')->group(function () {
        Route::get('/', [\App\Http\Controllers\ProjectManagementController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\ProjectManagementController::class, 'store'])->name('store');
        Route::post('/{project}/status', [\App\Http\Controllers\ProjectManagementController::class, 'updateStatus'])->name('status');
        Route::post('/{project}/tasks', [\App\Http\Controllers\ProjectManagementController::class, 'addTask'])->name('tasks.store');
    });

    // ==========================================
    // Kalender Kegiatan & Agenda (Google Calendar Sync)
    // ==========================================
    Route::prefix('calendar')->name('calendar.')->group(function () {
        Route::get('/', [\App\Http\Controllers\CalendarController::class, 'index'])->name('index');
        Route::post('/', [\App\Http\Controllers\CalendarController::class, 'store'])->name('store');
        Route::delete('/{event}', [\App\Http\Controllers\CalendarController::class, 'destroy'])->name('destroy');
        Route::get('/feed.ics', [\App\Http\Controllers\CalendarController::class, 'exportIcs'])->name('ics');
        Route::get('/google/connect', [\App\Http\Controllers\CalendarController::class, 'connectGoogle'])->name('google.connect');
        Route::get('/google/callback', [\App\Http\Controllers\CalendarController::class, 'callbackGoogle'])->name('google.callback');
        Route::post('/google/sync', [\App\Http\Controllers\CalendarController::class, 'syncGoogle'])->name('google.sync');
        Route::post('/google/disconnect', [\App\Http\Controllers\CalendarController::class, 'disconnectGoogle'])->name('google.disconnect');
    });

    // ==========================================
    // Template PDF & Cetak Resmi Routes
    // ==========================================
    Route::prefix('print')->name('pdf.')->group(function () {
        Route::get('/shipments/{id}/pib', [\App\Http\Controllers\PdfController::class, 'pib'])->name('pib');
        Route::get('/shipments/{id}/peb', [\App\Http\Controllers\PdfController::class, 'peb'])->name('peb');
        Route::get('/shipments/{id}/surat-jalan', [\App\Http\Controllers\PdfController::class, 'suratJalan'])->name('surat-jalan');
        Route::get('/shipments/{id}/do-request', [\App\Http\Controllers\PdfController::class, 'doRequest'])->name('do-request');
        Route::get('/shipments/{id}/surat-tugas-do', [\App\Http\Controllers\PdfController::class, 'suratTugasDo'])->name('surat-tugas-do');
        Route::get('/shipments/{id}/surat-tugas-spjm', [\App\Http\Controllers\PdfController::class, 'suratTugasSpjm'])->name('surat-tugas-spjm');
        Route::get('/shipments/{id}/billing', [\App\Http\Controllers\PdfController::class, 'billingMpn'])->name('billing');
        Route::get('/invoices/{id}', [\App\Http\Controllers\PdfController::class, 'invoice'])->name('invoice');
        Route::get('/quotations/{id}', [\App\Http\Controllers\PdfController::class, 'quotation'])->name('quotation');
        Route::get('/employees/{id}/form-1721-a1', [\App\Http\Controllers\PdfController::class, 'form1721A1'])->name('form-1721-a1');
    });

    // ==========================================
    // 4 Template Email Divisi Preview & Send Routes (MoM Poin 7)
    // ==========================================
    Route::prefix('emails/preview')->name('emails.preview.')->group(function () {
        Route::get('/quotation/{id}', [\App\Http\Controllers\EmailPreviewController::class, 'previewQuotation'])->name('quotation');
        Route::get('/invoice/{id}', [\App\Http\Controllers\EmailPreviewController::class, 'previewInvoice'])->name('invoice');
        Route::get('/document/{id}', [\App\Http\Controllers\EmailPreviewController::class, 'previewDocument'])->name('document');
        Route::get('/traffic/{id}', [\App\Http\Controllers\EmailPreviewController::class, 'previewTraffic'])->name('traffic');
    });

    // ==========================================
    // Integrasi Pengiriman Email Resmi Terpisah per Divisi
    // ==========================================
    Route::post('/crm/quotations/{id}/send-email', [\App\Http\Controllers\EmailPreviewController::class, 'sendQuotation'])->name('crm.quotations.send-email');
    Route::post('/finance/invoices/{id}/send-email', [\App\Http\Controllers\EmailPreviewController::class, 'sendInvoice'])->name('finance.invoices.send-email');
    Route::post('/core/document/{id}/send-draft-email', [\App\Http\Controllers\EmailPreviewController::class, 'sendDocumentDraft'])->name('core.document.send-draft-email');
    Route::post('/core/traffic/{id}/send-eta-email', [\App\Http\Controllers\EmailPreviewController::class, 'sendTrafficEta'])->name('core.traffic.send-eta-email');
});

// ==========================================
// Public Signed PDF Document Download Routes (Email CTA Klien)
// ==========================================
Route::middleware(['signed', 'throttle:60,1'])->prefix('p/doc')->name('public.pdf.')->group(function () {
    Route::get('/invoices/{id}', [\App\Http\Controllers\PublicPdfController::class, 'invoice'])->name('invoice');
    Route::get('/quotations/{id}', [\App\Http\Controllers\PublicPdfController::class, 'quotation'])->name('quotation');
    Route::get('/customs/{id}/{type}', [\App\Http\Controllers\PublicPdfController::class, 'customs'])
        ->whereIn('type', ['pib', 'peb'])
        ->name('customs');
});

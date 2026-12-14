<?php

namespace App\Http\Controllers;

use App\Models\Approval;
use App\Models\AttendanceCorrection;
use App\Models\AuditLog;
use App\Models\CashAdvance;
use App\Models\ClientHsCode;
use App\Models\DoPaymentRequest;
use App\Models\EmailAutomationLog;
use App\Models\ExpenseRequest;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentEvent;
use App\Models\VendorBill;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class ApprovalCenterController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:approval.view|approval.manage|finance.ap_approve|finance.manage|document.approve|hrm.manage|crm.deal|setting.manage', only: ['index']),
            new Middleware('permission:approval.manage|finance.ap_approve|finance.manage|document.approve|hrm.manage|crm.deal|setting.manage', only: ['decide']),
        ];
    }

    public function index(Request $request)
    {
        $user = $request->user();
        $tab = $request->query('tab', 'pending');
        $moduleFilter = $request->query('module', 'ALL');

        $allItems = $this->collectUnifiedApprovals($user);

        $pendingItems = $allItems->where('status_bucket', 'PENDING');
        $submittedItems = $allItems->filter(fn ($i) => $i['requester_id'] && (string) $i['requester_id'] === (string) $user->id);
        $approvedItems = $allItems->where('status_bucket', 'APPROVED');
        $rejectedItems = $allItems->where('status_bucket', 'REJECTED');

        $activeItems = match ($tab) {
            'submitted' => $submittedItems,
            'approved' => $approvedItems,
            'rejected' => $rejectedItems,
            default => $pendingItems,
        };

        if ($moduleFilter !== 'ALL') {
            $activeItems = $activeItems->where('module', $moduleFilter);
        }

        $stats = [
            'pending' => $pendingItems->count(),
            'submitted' => $submittedItems->count(),
            'approved' => $approvedItems->count(),
            'rejected' => $rejectedItems->count(),
        ];

        $approvalRules = [
            ['module' => 'Finance AP', 'trigger' => 'Vendor Bill > Rp 10.000.000', 'approver' => 'R-OWN (Pimpinan)', 'sod' => 'Pembuat tidak boleh approve sendiri (BR-01)'],
            ['module' => 'CRM Quotation', 'trigger' => 'Diskon > 10%', 'approver' => 'R-OWN (Pimpinan)', 'sod' => 'Sales / AM pembuat tidak boleh approve sendiri (BR-02)'],
            ['module' => 'Customs / F16', 'trigger' => 'Lompat Tahap Proyek (Stage Jump)', 'approver' => 'R-DOC-SPV / R-OWN', 'sod' => 'Pengaju jump tidak boleh approve sendiri (F16)'],
            ['module' => 'Document Review', 'trigger' => 'Approval Draft PIB/PEB', 'approver' => 'Customer / R-DOC-SPV / R-MGR', 'sod' => 'Staf pengirim review tidak boleh approve sendiri'],
            ['module' => 'Finance Expense', 'trigger' => 'Pengajuan Biaya Operasional', 'approver' => 'R-FIN / R-OWN', 'sod' => 'Requester tidak boleh approve/cairkan sendiri'],
            ['module' => 'DO Payment', 'trigger' => 'Permohonan Pembayaran DO Pelayaran', 'approver' => 'R-FIN', 'sod' => 'Pemohon DO tidak boleh bayar sendiri'],
            ['module' => 'HRM Leave/OT/Kasbon', 'trigger' => 'Cuti, Lembur, Kasbon, Koreksi Absen', 'approver' => 'R-HR / R-MGR / R-OWN', 'sod' => 'Pegawai bersangkutan dilarang self-approve'],
            ['module' => 'Payroll Run', 'trigger' => 'Persetujuan Run Gaji sebelum Disburse', 'approver' => 'R-OWN / R-HR', 'sod' => 'Wajib status APPROVED sebelum DISBURSED'],
            ['module' => 'Email Automation', 'trigger' => 'Rule dengan requires_approval = true', 'approver' => 'R-ADM / R-OWN / Manager', 'sod' => 'Tidak boleh terkirim sebelum disetujui'],
        ];

        $historyQuery = AuditLog::with('actor')
            ->where(function ($q): void {
                $q->where('action', 'like', '%APPROV%')
                    ->orWhere('action', 'like', '%REJECT%');
            })
            ->latest('created_at');

        if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['setting.manage', 'approval.manage'])) {
            $visibleTypes = $allItems->pluck('source_type')->unique()->values()->all();
            $allowedAuditTypes = ['User', 'Role']; // excluded unless matching visible modules
            $allowedAuditTypes = [];
            if ($user->hasAnyPermission(['finance.view', 'finance.ap_approve', 'finance.manage'])) {
                $allowedAuditTypes = array_merge($allowedAuditTypes, ['VENDOR_BILL', 'VendorBill', 'EXPENSE_REQUEST', 'ExpenseRequest', 'DO_PAYMENT', 'DoPaymentRequest']);
            }
            if ($user->hasAnyPermission(['document.view', 'document.approve'])) {
                $allowedAuditTypes = array_merge($allowedAuditTypes, ['JUMP_REQUEST', 'ProjectJumpRequest', 'CLIENT_HS_CODE', 'ClientHsCode', 'DOCUMENT_REVIEW']);
            }
            if ($user->hasAnyPermission(['hrm.view', 'hrm.manage'])) {
                $allowedAuditTypes = array_merge($allowedAuditTypes, ['LEAVE_REQUEST', 'LeaveRequest', 'OVERTIME_REQUEST', 'OvertimeRequest', 'CASH_ADVANCE', 'CashAdvance', 'ATTENDANCE_CORRECTION', 'AttendanceCorrection', 'PAYROLL_RUN', 'PayrollRun']);
            }
            if ($user->hasAnyPermission(['crm.view', 'crm.deal'])) {
                $allowedAuditTypes = array_merge($allowedAuditTypes, ['QUOTATION_DISCOUNT', 'Quotation']);
            }
            $allowedAuditTypes = array_values(array_unique(array_merge($allowedAuditTypes, $visibleTypes)));
            if (empty($allowedAuditTypes)) {
                $historyQuery->where('actor_id', $user->id);
            } else {
                $historyQuery->where(function ($q) use ($allowedAuditTypes, $user): void {
                    $q->whereIn('object_type', $allowedAuditTypes)
                        ->orWhere('actor_id', $user->id);
                });
            }
        }

        $historyLogs = $historyQuery->limit(30)->get();

        return view('approvals.index', compact(
            'tab',
            'moduleFilter',
            'activeItems',
            'stats',
            'approvalRules',
            'historyLogs'
        ));
    }

    public function decide(Request $request)
    {
        $validated = $request->validate([
            'source_type' => 'required|string',
            'source_id' => 'required|string',
            'decision' => 'required|in:APPROVE,REJECT',
            'reason' => 'required_if:decision,REJECT|nullable|string|max:500',
        ], [
            'reason.required_if' => 'Alasan penolakan wajib diisi saat melakukan REJECT.',
        ]);

        $user = $request->user();
        $type = strtoupper($validated['source_type']);
        $id = $validated['source_id'];
        $decision = $validated['decision'];
        $reason = trim((string) ($validated['reason'] ?? ''));

        if ($decision === 'REJECT' && $reason === '') {
            return back()->withErrors(['reason' => 'Alasan penolakan wajib diisi saat melakukan REJECT.'])
                ->with('error', 'Alasan penolakan wajib diisi saat melakukan REJECT.');
        }

        try {
            $message = $this->applyDecision($user, $type, $id, $decision, $reason, $request);
        } catch (\DomainException $e) {
            return back()->with('error', $e->getMessage());
        }

        return back()->with('success', $message);
    }

    public function getUnifiedApprovalsForUser($user, ?string $module = null): Collection
    {
        $items = $this->collectUnifiedApprovals($user);
        if ($module && $module !== 'ALL') {
            return $items->where('module', strtoupper($module))->values();
        }
        return $items;
    }

    public function applyDecision($user, string $type, string $id, string $decision, string $reason, Request $request): string
    {
        $type = strtoupper(trim($type));
        $decision = strtoupper(trim($decision));
        $reason = trim($reason);

        if ($decision === 'REJECT' && $reason === '') {
            throw new \DomainException('Alasan penolakan wajib diisi saat melakukan REJECT.');
        }

        switch ($type) {
                case 'VENDOR_BILL':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('finance.ap_approve')) {
                        abort(403, 'Membutuhkan izin finance.ap_approve.');
                    }
                    $bill = VendorBill::findOrFail($id);
                    if (!$user->isSuperAdmin() && $bill->created_by_user_id && (string) $bill->created_by_user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pembuat tagihan vendor tidak boleh menyetujui tagihannya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(VendorBillController::class)->approve($id, $request);
                    } else {
                        $request->merge(['reason' => $reason ?: 'Ditolak melalui Approval Center']);
                        $delegatedResp = app(VendorBillController::class)->reject($id, $request);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'EXPENSE_REQUEST':
                    if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['finance.manage', 'finance.ap_approve'])) {
                        abort(403, 'Membutuhkan izin finance.manage atau finance.ap_approve.');
                    }
                    $exp = ExpenseRequest::findOrFail($id);
                    if (!$user->isSuperAdmin() && $exp->requested_by_user_id && (string) $exp->requested_by_user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pengaju expense tidak boleh menyetujui sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(FinanceOpsController::class)->approveExpense($id, $request);
                    } else {
                        $request->merge(['reason' => $reason ?: 'Ditolak melalui Approval Center']);
                        $delegatedResp = app(FinanceOpsController::class)->rejectExpense($id, $request);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'QUOTATION_DISCOUNT':
                    if (!$user->isSuperAdmin() && !$user->hasRole(['R-OWN', 'R-ADM'])) {
                        abort(403, 'Hanya Pimpinan (R-OWN) yang berwenang menyetujui diskon > 10%.');
                    }
                    $request->merge(['action' => $decision, 'notes' => $reason ?: 'Diproses melalui Approval Center']);
                    $delegatedResp = app(QuotationController::class)->approveDiscount($id, $request);
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'JUMP_REQUEST':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('document.approve')) {
                        abort(403, 'Membutuhkan izin document.approve.');
                    }
                    $jumpReq = ProjectJumpRequest::findOrFail($id);
                    if (!$user->isSuperAdmin() && $jumpReq->requested_by_id && (string) $jumpReq->requested_by_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pengaju lompat tahap (F16) tidak boleh menyetujui pengajuannya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(BatchImportController::class)->approveJumpRequest($id, $request);
                    } else {
                        $request->merge(['reason' => $reason ?: 'Ditolak melalui Approval Center']);
                        $delegatedResp = app(BatchImportController::class)->rejectJumpRequest($id, $request);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'LEAVE_REQUEST':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('hrm.manage')) {
                        abort(403, 'Membutuhkan izin hrm.manage.');
                    }
                    $leave = LeaveRequest::with('employee')->findOrFail($id);
                    if (!$user->isSuperAdmin() && $leave->employee?->user_id && (string) $leave->employee->user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pegawai dilarang menyetujui pengajuan cutinya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(HrmController::class)->approveLeave($request, $leave);
                    } else {
                        $delegatedResp = app(HrmController::class)->rejectLeave($request, $leave);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'OVERTIME_REQUEST':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('hrm.manage')) {
                        abort(403, 'Membutuhkan izin hrm.manage.');
                    }
                    $ot = OvertimeRequest::with('employee')->findOrFail($id);
                    if (!$user->isSuperAdmin() && $ot->employee?->user_id && (string) $ot->employee->user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pegawai dilarang menyetujui pengajuan lemburnya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(HrmController::class)->approveOvertime($ot);
                    } else {
                        $delegatedResp = app(HrmController::class)->rejectOvertime($ot);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'CASH_ADVANCE':
                    if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['hrm.manage', 'finance.ap_approve'])) {
                        abort(403, 'Membutuhkan izin hrm.manage atau finance.ap_approve.');
                    }
                    $loan = CashAdvance::with('employee')->findOrFail($id);
                    if (!$user->isSuperAdmin() && $loan->employee?->user_id && (string) $loan->employee->user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pegawai dilarang menyetujui kasbonnya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(HrmController::class)->approveCashAdvance($request, $loan);
                    } else {
                        $delegatedResp = app(HrmController::class)->rejectCashAdvance($request, $loan);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'ATTENDANCE_CORRECTION':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('hrm.manage')) {
                        abort(403, 'Membutuhkan izin hrm.manage.');
                    }
                    $corr = AttendanceCorrection::with('employee')->findOrFail($id);
                    if (!$user->isSuperAdmin() && $corr->employee?->user_id && (string) $corr->employee->user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pegawai dilarang menyetujui koreksi absensinya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(HrmController::class)->approveCorrection($corr);
                    } else {
                        $delegatedResp = app(HrmController::class)->rejectCorrection($corr, $request);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'PAYROLL_RUN':
                    if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['hrm.manage', 'finance.ap_approve'])) {
                        abort(403, 'Membutuhkan izin hrm.manage atau finance.ap_approve.');
                    }
                    $run = PayrollRun::findOrFail($id);
                    if (!$user->isSuperAdmin() && $run->created_by_user_id && (string) $run->created_by_user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pembuat batch payroll tidak boleh menyetujui payroll run yang dibuatnya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(HrmController::class)->approvePayrollRun($run);
                        $this->assertDelegatedActionSucceeded($delegatedResp);
                    } else {
                        AuditLog::record("APPROVAL_CENTER_{$decision}", $type, $id, null, ['reason' => $reason]);
                        return 'Payroll Draft tetap dipertahankan sebagai DRAFT untuk perbaikan HR.';
                    }
                    break;

                case 'EMAIL_AUTOMATION':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('setting.manage')) {
                        abort(403, 'Membutuhkan izin setting.manage.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(EmailCenterController::class)->approveAutomationLog($request, $id);
                    } else {
                        $delegatedResp = app(EmailCenterController::class)->rejectAutomationLog($request, $id);
                    }
                    $this->assertDelegatedActionSucceeded($delegatedResp);
                    break;

                case 'CLIENT_HS_CODE':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('document.approve')) {
                        abort(403, 'Membutuhkan izin document.approve.');
                    }
                    $hsItem = ClientHsCode::findOrFail($id);
                    if (!$user->isSuperAdmin() && $hsItem->created_by_user_id && (string) $hsItem->created_by_user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pengaju Kamus HS Klien tidak boleh menyetujui pengajuannya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(ClientHsCodeController::class)->approve($request, $id);
                        $this->assertDelegatedActionSucceeded($delegatedResp);
                    } else {
                        $hsItem->update(['approval_status' => 'REJECTED']);
                    }
                    break;

                case 'DOCUMENT_REVIEW':
                    if (!$user->isSuperAdmin() && !$user->hasPermission('document.approve')) {
                        abort(403, 'Membutuhkan izin document.approve.');
                    }
                    $shipment = Shipment::findOrFail($id);
                    if (!$user->isSuperAdmin() && $shipment->doc_review_sent_by_id && (string) $shipment->doc_review_sent_by_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pengirim draft review PIB/PEB tidak boleh menyetujui draft miliknya sendiri.');
                    }
                    if ($decision === 'APPROVE') {
                        $delegatedResp = app(DocumentReviewController::class)->approve($request, $id);
                        $this->assertDelegatedActionSucceeded($delegatedResp);
                    } else {
                        $shipment->update([
                            'doc_review_status' => 'CHANGES_REQUESTED',
                            'doc_review_approved_at' => null,
                        ]);
                        ShipmentEvent::create([
                            'shipment_id' => $shipment->id,
                            'process_code' => 'DOC_REVIEW_CHANGES_REQUESTED',
                            'from_status' => $shipment->status_tahap,
                            'to_status' => $shipment->status_tahap ?? 'PENDING',
                            'actor_id' => $user->id,
                            'note' => "Revisi Draft PIB/PEB diminta via Approval Center: {$reason}",
                            'created_at' => now(),
                        ]);
                    }
                    break;

                case 'DO_PAYMENT':
                    if (!$user->isSuperAdmin() && !$user->hasAnyPermission(['finance.manage', 'finance.ap_approve'])) {
                        abort(403, 'Membutuhkan izin finance.manage atau finance.ap_approve.');
                    }
                    $dp = DoPaymentRequest::findOrFail($id);
                    if (!$user->isSuperAdmin() && $dp->requested_by_user_id && (string) $dp->requested_by_user_id === (string) $user->id) {
                        throw new \DomainException('Pelanggaran SoD: Pembuat pengajuan pembayaran DO tidak boleh menyetujui pembayarannya sendiri.');
                    }
                    if (in_array($dp->status, ['APPROVED', 'PAID', 'REJECTED', 'CANCELLED'], true)) {
                        throw new \DomainException("Pengajuan pembayaran DO {$dp->request_no} sudah berstatus {$dp->status}.");
                    }
                    $dp->update([
                        'status' => $decision === 'APPROVE' ? 'APPROVED' : 'REJECTED',
                        'approved_by_user_id' => $user->id,
                        'approved_at' => now(),
                        'notes' => trim(($dp->notes ? $dp->notes . "\n" : '') . ($decision === 'APPROVE' ? 'Disetujui melalui Approval Center' . ($reason ? ": {$reason}" : '') : "Ditolak melalui Approval Center: {$reason}")),
                    ]);
                    break;

                default:
                    throw new \DomainException("Tipe approval '{$type}' tidak dikenali.");
            }

        AuditLog::record("APPROVAL_CENTER_{$decision}", $type, $id, null, [
            'reason' => $reason ?: null,
            'decided_by' => $user->name,
        ]);

        return "Keputusan {$decision} berhasil diproses pada Pusat Approval Terpadu.";
    }

    protected function assertDelegatedActionSucceeded(mixed $response): void
    {
        if ($response instanceof \Illuminate\Http\RedirectResponse) {
            $session = $response->getSession();
            if ($session && $session->has('error')) {
                $err = (string) $session->pull('error');
                if ($err !== '') {
                    throw new \DomainException($err);
                }
            }
        } elseif ($response instanceof \Illuminate\Http\JsonResponse && $response->getStatusCode() >= 400) {
            $data = $response->getData(true);
            $msg = is_array($data) ? (string) ($data['message'] ?? $data['error'] ?? 'Operasi approval ditolak.') : 'Operasi approval ditolak.';
            throw new \DomainException($msg);
        }
    }

    protected function collectUnifiedApprovals($user): Collection
    {
        $items = collect();
        $isSuper = $user->isSuperAdmin();
        $canViewFinanceAp = $isSuper || $user->hasAnyPermission(['finance.view', 'finance.bill', 'finance.ap_approve', 'finance.manage']);
        $canViewFinanceExp = $isSuper || $user->hasAnyPermission(['finance.view', 'finance.ap_approve', 'finance.manage']);
        $canViewCrm = $isSuper || $user->hasAnyPermission(['crm.view', 'crm.deal', 'crm.manage']);
        $canViewCustoms = $isSuper || $user->hasAnyPermission(['document.view', 'document.approve']);
        $canViewHrm = $isSuper || $user->hasAnyPermission(['hrm.view', 'hrm.manage']);
        $canViewDoPay = $isSuper || $user->hasAnyPermission(['finance.view', 'finance.ap_approve', 'finance.manage', 'do.view', 'do.manage', 'do.process']);
        $canViewAutomation = $isSuper || $user->hasPermission('setting.manage');
        $ownEmployeeId = $user->employee?->id ?: \App\Models\Employee::where('user_id', $user->id)->value('id');

        foreach (VendorBill::with(['shipment', 'createdBy'])->when(!$canViewFinanceAp, fn ($q) => $q->where('created_by_user_id', $user->id))->latest()->take(50)->get() as $b) {
            $bucket = $b->status === 'PENDING' ? 'PENDING' : ($b->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'VENDOR_BILL',
                'source_id' => $b->id,
                'module' => 'FINANCE_AP',
                'doc_no' => $b->ref_no,
                'title' => "Vendor Bill ({$b->vendor_type_label})",
                'requester_id' => $b->created_by_user_id,
                'requester_name' => $b->createdBy?->name ?? 'Finance Staff',
                'amount' => (float) $b->amount,
                'status' => $b->status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-OWN',
                'project_no' => $b->shipment?->project_no,
                'link' => route('finance.bills.index'),
                'created_at' => $b->created_at,
                'can_decide' => $b->status === 'PENDING' && ($isSuper || $user->hasPermission('finance.ap_approve')),
            ]);
        }

        foreach (ExpenseRequest::with(['shipment', 'requester'])->when(!$canViewFinanceExp, fn ($q) => $q->where('requested_by_user_id', $user->id))->latest()->take(50)->get() as $e) {
            $bucket = $e->status === 'PENDING' ? 'PENDING' : ($e->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'EXPENSE_REQUEST',
                'source_id' => $e->id,
                'module' => 'FINANCE_EXPENSE',
                'doc_no' => $e->request_no,
                'title' => "{$e->category}: {$e->description}",
                'requester_id' => $e->requested_by_user_id,
                'requester_name' => $e->requester?->name ?? $e->requester_division,
                'amount' => (float) $e->amount_idr,
                'status' => $e->status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-FIN / R-OWN',
                'project_no' => $e->shipment?->project_no,
                'link' => route('finance.approvals'),
                'created_at' => $e->created_at,
                'can_decide' => $e->status === 'PENDING' && ($isSuper || $user->hasAnyPermission(['finance.manage', 'finance.ap_approve'])),
            ]);
        }

        foreach (Quotation::with('client')->where('discount_approval_status', '!=', 'NOT_REQUIRED')->when(!$canViewCrm, fn ($q) => $q->where('created_by_user_id', $user->id))->latest()->take(40)->get() as $q) {
            $bucket = $q->discount_approval_status === 'PENDING_APPROVAL' ? 'PENDING' : ($q->discount_approval_status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'QUOTATION_DISCOUNT',
                'source_id' => $q->id,
                'module' => 'CRM_QUOTATION',
                'doc_no' => $q->quotation_no,
                'title' => 'Approval Diskon Penawaran > 10% (' . ($q->client?->name ?? '-') . ')',
                'requester_id' => $q->created_by_user_id,
                'requester_name' => 'Account Manager',
                'amount' => (float) $q->total_idr,
                'status' => $q->discount_approval_status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-OWN',
                'project_no' => null,
                'link' => route('crm.quotations.index'),
                'created_at' => $q->created_at,
                'can_decide' => $q->discount_approval_status === 'PENDING_APPROVAL' && ($isSuper || $user->hasRole(['R-OWN', 'R-ADM'])),
            ]);
        }

        foreach (ProjectJumpRequest::with(['shipment', 'requester'])->when(!$canViewCustoms, fn ($q) => $q->where('requested_by_id', $user->id))->latest()->take(40)->get() as $j) {
            $bucket = $j->status === 'PENDING' ? 'PENDING' : ($j->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'JUMP_REQUEST',
                'source_id' => $j->id,
                'module' => 'CUSTOMS_F16',
                'doc_no' => $j->shipment?->project_no ?? $j->id,
                'title' => "F16 Stage Jump: {$j->from_stage} -> {$j->to_stage}",
                'requester_id' => $j->requested_by_id,
                'requester_name' => $j->requester?->name ?? 'Staff Dokumen',
                'amount' => null,
                'status' => $j->status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-DOC-SPV',
                'project_no' => $j->shipment?->project_no,
                'link' => route('core.import.jump-requests.index'),
                'created_at' => $j->created_at,
                'can_decide' => $j->status === 'PENDING' && ($isSuper || $user->hasPermission('document.approve')),
            ]);
        }

        if ($canViewHrm || $ownEmployeeId) {
            foreach (LeaveRequest::with('employee')->when(!$canViewHrm, fn ($q) => $q->where('employee_id', $ownEmployeeId))->latest('created_at')->take(30)->get() as $l) {
                $bucket = $l->status === 'PENDING' ? 'PENDING' : ($l->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
                $items->push([
                    'source_type' => 'LEAVE_REQUEST',
                    'source_id' => $l->id,
                    'module' => 'HRM',
                    'doc_no' => $l->employee?->nik ?? '-',
                    'title' => "Cuti {$l->kind} ({$l->employee?->full_name})",
                    'requester_id' => $l->employee?->user_id,
                    'requester_name' => $l->employee?->full_name ?? '-',
                    'amount' => null,
                    'status' => $l->status,
                    'status_bucket' => $bucket,
                    'approver_role' => 'R-HR',
                    'project_no' => null,
                    'link' => route('hrm.index', ['tab' => 'leaves']),
                    'created_at' => $l->created_at,
                    'can_decide' => $l->status === 'PENDING' && ($isSuper || $user->hasPermission('hrm.manage')),
                ]);
            }

            foreach (OvertimeRequest::with('employee')->when(!$canViewHrm, fn ($q) => $q->where('employee_id', $ownEmployeeId))->latest('created_at')->take(30)->get() as $o) {
                $bucket = $o->status === 'PENDING' ? 'PENDING' : ($o->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
                $items->push([
                    'source_type' => 'OVERTIME_REQUEST',
                    'source_id' => $o->id,
                    'module' => 'HRM',
                    'doc_no' => $o->employee?->nik ?? '-',
                    'title' => "Lembur {$o->hours} jam ({$o->employee?->full_name})",
                    'requester_id' => $o->employee?->user_id,
                    'requester_name' => $o->employee?->full_name ?? '-',
                    'amount' => (float) ($o->computed_incentive_idr ?? 0) + (float) ($o->computed_meal_idr ?? 0),
                    'status' => $o->status,
                    'status_bucket' => $bucket,
                    'approver_role' => 'R-HR',
                    'project_no' => null,
                    'link' => route('hrm.index', ['tab' => 'overtime']),
                    'created_at' => $o->created_at,
                    'can_decide' => $o->status === 'PENDING' && ($isSuper || $user->hasPermission('hrm.manage')),
                ]);
            }

            foreach (CashAdvance::with('employee')->when(!$canViewHrm, fn ($q) => $q->where('employee_id', $ownEmployeeId))->latest('created_at')->take(30)->get() as $ca) {
                $bucket = $ca->status === 'PENDING_APPROVAL' ? 'PENDING' : ($ca->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
                $items->push([
                    'source_type' => 'CASH_ADVANCE',
                    'source_id' => $ca->id,
                    'module' => 'HRM',
                    'doc_no' => $ca->employee?->nik ?? '-',
                    'title' => "Kasbon Pegawai ({$ca->employee?->full_name})",
                    'requester_id' => $ca->employee?->user_id,
                    'requester_name' => $ca->employee?->full_name ?? '-',
                    'amount' => (float) $ca->amount,
                    'status' => $ca->status,
                    'status_bucket' => $bucket,
                    'approver_role' => 'R-HR / R-FIN',
                    'project_no' => null,
                    'link' => route('hrm.index', ['tab' => 'loans']),
                    'created_at' => $ca->created_at,
                    'can_decide' => $ca->status === 'PENDING_APPROVAL' && ($isSuper || $user->hasAnyPermission(['hrm.manage', 'finance.ap_approve'])),
                ]);
            }
        }

        if ($canViewHrm || $user->hasPermission('finance.ap_approve')) {
            foreach (PayrollRun::latest('period')->take(12)->get() as $pr) {
                $bucket = $pr->status === 'DRAFT' ? 'PENDING' : 'APPROVED';
                $items->push([
                    'source_type' => 'PAYROLL_RUN',
                    'source_id' => $pr->id,
                    'module' => 'HRM_PAYROLL',
                    'doc_no' => $pr->period,
                    'title' => "Approval Payroll Run {$pr->period}",
                    'requester_id' => $pr->created_by_user_id,
                    'requester_name' => 'HR Payroll',
                    'amount' => null,
                    'status' => $pr->status,
                    'status_bucket' => $bucket,
                    'approver_role' => 'R-OWN / R-HR',
                    'project_no' => null,
                    'link' => route('hrm.index', ['tab' => 'payroll']),
                    'created_at' => $pr->created_at,
                    'can_decide' => $pr->status === 'DRAFT' && ($isSuper || $user->hasAnyPermission(['hrm.manage', 'finance.ap_approve'])),
                ]);
            }
        }

        if ($canViewAutomation) {
            foreach (EmailAutomationLog::with('rule')->latest('created_at')->take(30)->get() as $el) {
                $bucket = $el->status === 'PENDING_APPROVAL' ? 'PENDING' : ($el->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
                $items->push([
                    'source_type' => 'EMAIL_AUTOMATION',
                    'source_id' => $el->id,
                    'module' => 'EMAIL_AUTOMATION',
                    'doc_no' => $el->rule?->event_key ?? 'AUTO-MAIL',
                    'title' => "Otomasi Email: {$el->subject} -> {$el->recipient_email}",
                    'requester_id' => null,
                    'requester_name' => 'Automation Engine',
                    'amount' => null,
                    'status' => $el->status,
                    'status_bucket' => $bucket,
                    'approver_role' => 'R-ADM / R-OWN',
                    'project_no' => null,
                    'link' => route('email-center.automations'),
                    'created_at' => $el->created_at,
                    'can_decide' => $el->status === 'PENDING_APPROVAL' && ($isSuper || $user->hasPermission('setting.manage')),
                ]);
            }
        }

        foreach (DoPaymentRequest::with(['shipment', 'requester'])->when(!$canViewDoPay, fn ($q) => $q->where('requested_by_user_id', $user->id))->latest()->take(30)->get() as $dp) {
            $bucket = in_array($dp->status, ['PENDING', 'AWAITING_CLIENT_PROOF', 'PROOF_UPLOADED'], true)
                ? 'PENDING'
                : ($dp->status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'DO_PAYMENT',
                'source_id' => $dp->id,
                'module' => 'DO_PAYMENT',
                'doc_no' => $dp->request_no,
                'title' => "Pembayaran DO {$dp->vendor_name} ({$dp->payment_option})",
                'requester_id' => $dp->requested_by_user_id,
                'requester_name' => $dp->requester?->name ?? 'Staff DO',
                'amount' => (float) $dp->amount_idr,
                'status' => $dp->status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-FIN / R-OWN',
                'project_no' => $dp->shipment?->project_no,
                'link' => route('finance.approvals'),
                'created_at' => $dp->created_at,
                'can_decide' => $bucket === 'PENDING' && ($isSuper || $user->hasAnyPermission(['finance.manage', 'finance.ap_approve'])),
            ]);
        }

        foreach (Shipment::whereNotNull('doc_review_sent_at')->with('client')->when(!$canViewCustoms, fn ($q) => $q->where('doc_review_sent_by_id', $user->id))->latest('doc_review_sent_at')->take(30)->get() as $sr) {
            $revStatus = $sr->doc_review_status ?: 'PENDING';
            $bucket = $revStatus === 'APPROVED'
                ? 'APPROVED'
                : (in_array($revStatus, ['CHANGES_REQUESTED', 'REJECTED'], true) ? 'REJECTED' : 'PENDING');
            $items->push([
                'source_type' => 'DOCUMENT_REVIEW',
                'source_id' => $sr->id,
                'module' => 'DOCUMENT_REVIEW',
                'doc_no' => $sr->project_no,
                'title' => 'Review Draft PIB/PEB (' . ($sr->client?->name ?? '-') . ')',
                'requester_id' => $sr->doc_review_sent_by_id,
                'requester_name' => 'Tim Dokumen',
                'amount' => null,
                'status' => $revStatus,
                'status_bucket' => $bucket,
                'approver_role' => 'R-DOC-SPV / R-MGR',
                'project_no' => $sr->project_no,
                'link' => route('core.document.review', $sr->id),
                'created_at' => $sr->doc_review_sent_at ?? $sr->updated_at,
                'can_decide' => $bucket !== 'APPROVED' && ($isSuper || $user->hasPermission('document.approve')),
            ]);
        }

        foreach (ClientHsCode::with(['client', 'creator'])->whereNotNull('approval_status')->when(!$canViewCustoms, fn ($q) => $q->where('created_by_user_id', $user->id))->latest()->take(30)->get() as $hs) {
            $bucket = $hs->approval_status === 'PENDING'
                ? 'PENDING'
                : ($hs->approval_status === 'REJECTED' ? 'REJECTED' : 'APPROVED');
            $items->push([
                'source_type' => 'CLIENT_HS_CODE',
                'source_id' => $hs->id,
                'module' => 'CUSTOMS_CLIENT_HS',
                'doc_no' => $hs->client?->name ?? '-',
                'title' => "Approval Kamus HS: {$hs->uraian_barang_client}",
                'requester_id' => $hs->created_by_user_id,
                'requester_name' => $hs->creator?->name ?? 'Staff Dokumen',
                'amount' => null,
                'status' => $hs->approval_status,
                'status_bucket' => $bucket,
                'approver_role' => 'R-DOC-SPV',
                'project_no' => null,
                'link' => route('crm.index'),
                'created_at' => $hs->created_at,
                'can_decide' => $hs->approval_status === 'PENDING' && ($isSuper || $user->hasPermission('document.approve')),
            ]);
        }

        return $items->sortByDesc('created_at')->values();
    }
}

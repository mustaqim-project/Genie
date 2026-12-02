<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Approval;
use App\Models\CashAdvance;
use App\Models\ClientInvoice;
use App\Models\LeaveBalance;
use App\Models\LeaveRequest;
use App\Models\Shipment;
use App\Models\ShipmentPic;
use App\Models\VendorBill;
use Illuminate\Support\Facades\DB;

class McpApproveActionTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'mcp_approve_action';
    }

    public function getDescription(): string
    {
        return 'Menjalankan persetujuan (APPROVAL) atau penolakan (REJECT) berwenang terhadap transaksi atau dokumen: draf deklarasi pabean CEISA (PIB/PEB), tagihan hutang vendor (AP), diskon/pembatalan invoice, uang muka operasional, atau pengajuan cuti.';
    }

    public function getCategory(): string
    {
        return 'Approval & Tata Kelola (Governance)';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'target_type' => [
                    'type' => 'string',
                    'enum' => [
                        'CUSTOMS_DECLARATION',
                        'VENDOR_BILL',
                        'CLIENT_INVOICE',
                        'CASH_ADVANCE',
                        'LEAVE_REQUEST',
                        'AI_ACTION_QUEUE',
                    ],
                    'description' => 'Jenis entitas yang diajukan persetujuan.',
                ],
                'target_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor referensi dokumen/transaksi (misal: SHP-202610-0011, INV-202610-0001, atau VB-1729482).',
                ],
                'decision' => [
                    'type' => 'string',
                    'enum' => ['APPROVE', 'REJECT'],
                    'description' => 'Keputusan: APPROVE (Disetujui) atau REJECT (Ditolak).',
                ],
                'notes' => [
                    'type' => 'string',
                    'description' => 'Catatan persetujuan atau alasan penolakan.',
                ],
            ],
            'required' => ['target_type', 'target_id', 'decision'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $type = strtoupper(trim((string) ($arguments['target_type'] ?? '')));
        $targetId = trim((string) ($arguments['target_id'] ?? ''));
        $decision = strtoupper(trim((string) ($arguments['decision'] ?? 'APPROVE')));
        $notes = trim((string) ($arguments['notes'] ?? ($decision === 'APPROVE' ? 'Approved by AI Authorized Agent via MCP' : 'Rejected via MCP')));

        if (!$type || !$targetId) {
            return ['success' => false, 'error' => 'Parameter target_type dan target_id wajib diisi.'];
        }

        if (!in_array($decision, ['APPROVE', 'REJECT'], true)) {
            return ['success' => false, 'error' => "Keputusan '{$decision}' tidak valid. Gunakan APPROVE atau REJECT."];
        }

        $credential = app()->bound('request') ? request()->attributes->get('mcp_credential') : null;
        $actor = ($credential && $credential->user_id)
            ? \App\Models\User::with('roles.permissions')->find($credential->user_id)
            : auth()->user();
        if (!$actor) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Identitas aktor otorisasi tidak valid.');
        }
        $approverId = $actor->id;

        switch ($type) {
            case 'CUSTOMS_DECLARATION':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('document.approve') && !$actor->hasPermission('ceisa.submit')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Otorisasi deklarasi pabean membutuhkan izin document.approve atau ceisa.submit.'
                    );
                }

                $shipment = Shipment::where('id', $targetId)->orWhere('project_no', $targetId)->first();
                if (!$shipment) {
                    return ['success' => false, 'error' => "Shipment '{$targetId}' tidak ditemukan."];
                }
                $newStatus = ($decision === 'APPROVE') ? 'EDI_SUBMITTED' : 'DOCUMENT_RECEIVED';
                DB::transaction(function () use ($shipment, $newStatus, $notes) {
                    $locked = Shipment::lockForUpdate()->findOrFail($shipment->id);
                    $locked->update([
                        'status_tahap' => $newStatus,
                        'catatan' => $notes,
                    ]);
                });
                return [
                    'success' => true,
                    'message' => "Deklarasi pabean untuk '{$shipment->project_no}' berhasil diproses: {$decision}.",
                    'decision' => $decision,
                    'shipment_no' => $shipment->project_no,
                    'status_tahap' => $newStatus,
                    'notes' => $notes,
                ];

            case 'VENDOR_BILL':
                if (!$actor || (!$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('finance.ap_approve'))) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Persetujuan tagihan vendor (AP > Rp 10 Juta) wajib oleh Pimpinan (R-OWN).'
                    );
                }

                $bill = VendorBill::where('id', $targetId)->orWhere('ref_no', $targetId)->first();
                if (!$bill) {
                    return ['success' => false, 'error' => "Tagihan vendor '{$targetId}' tidak ditemukan."];
                }

                if (!$actor->isSuperAdmin() && $bill->created_by_user_id && (string) $bill->created_by_user_id === (string) $actor->id) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Pelanggaran Segregation of Duties (SoD): Pembuat tagihan vendor tidak diizinkan menyetujui tagihannya sendiri via MCP.'
                    );
                }

                if ($bill->status !== 'PENDING') {
                    return [
                        'success' => false,
                        'error' => "Tagihan vendor '{$bill->ref_no}' tidak dalam status PENDING (status saat ini: {$bill->status}).",
                    ];
                }

                $newStatus = ($decision === 'APPROVE') ? 'APPROVED' : 'REJECTED';

                DB::transaction(function () use ($bill, $newStatus, $decision, $actor, $notes) {
                    $lockedBill = VendorBill::lockForUpdate()->findOrFail($bill->id);
                    if ($lockedBill->status !== 'PENDING') {
                        throw new \DomainException("Tagihan vendor '{$lockedBill->ref_no}' sudah diproses sebelumnya.");
                    }

                    $updateData = ['status' => $newStatus];
                    if ($decision === 'APPROVE') {
                        $updateData['approved_by_id'] = $actor->id;
                    }
                    $lockedBill->update($updateData);

                    Approval::where('object_type', VendorBill::class)
                        ->where('object_id', $lockedBill->id)
                        ->update([
                            'status' => $newStatus,
                            'decided_by_id' => $actor->id,
                            'decided_at' => now(),
                            'reason' => $notes,
                        ]);

                    if ($decision === 'APPROVE') {
                        app(\App\Services\Accounting\AccountingService::class)
                            ->recordVendorBillApproved($lockedBill->fresh(), $actor->id);
                    }
                });

                return [
                    'success' => true,
                    'message' => "Tagihan vendor '{$bill->ref_no}' berhasil {$decision}.",
                    'decision' => $decision,
                    'ref_no' => $bill->ref_no,
                    'status' => $newStatus,
                ];

            case 'CLIENT_INVOICE':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('finance.manage') && !$actor->hasPermission('finance.invoice')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Persetujuan invoice klien membutuhkan izin finance.manage atau finance.invoice.'
                    );
                }

                $invoice = ClientInvoice::where('id', $targetId)->orWhere('invoice_no', $targetId)->first();
                if (!$invoice) {
                    return ['success' => false, 'error' => "Invoice '{$targetId}' tidak ditemukan."];
                }
                DB::transaction(function () use ($invoice, $decision, $notes) {
                    $locked = ClientInvoice::lockForUpdate()->findOrFail($invoice->id);
                    $locked->update([
                        'catatan_pembayaran' => ($locked->catatan_pembayaran ? $locked->catatan_pembayaran . ' | ' : '') . "[{$decision}]: {$notes}",
                    ]);
                });
                return [
                    'success' => true,
                    'message' => "Invoice klien '{$invoice->invoice_no}' status persetujuan berhasil dicatat: {$decision}.",
                    'invoice_no' => $invoice->invoice_no,
                    'decision' => $decision,
                ];

            case 'CASH_ADVANCE':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('finance.ap_approve') && !$actor->hasPermission('finance.manage')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Otorisasi uang muka operasional membutuhkan izin finance.ap_approve atau finance.manage.'
                    );
                }

                $advance = CashAdvance::with('employee')->where('id', $targetId)->first();
                if (!$advance) {
                    return ['success' => false, 'error' => "Pengajuan kasbon '{$targetId}' tidak ditemukan."];
                }
                if ($advance->status !== 'PENDING_APPROVAL') {
                    return ['success' => false, 'error' => 'Hanya pengajuan kasbon berstatus PENDING_APPROVAL yang dapat diproses.'];
                }
                if (!$actor->isSuperAdmin() && $advance->employee?->user_id && $advance->employee->user_id === $actor->id) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Segregation of Duties: Anda tidak dapat menyetujui pengajuan kasbon milik Anda sendiri.'
                    );
                }

                $newStatus = DB::transaction(function () use ($advance, $decision) {
                    $locked = CashAdvance::lockForUpdate()->findOrFail($advance->id);
                    if ($locked->status !== 'PENDING_APPROVAL') {
                        throw new \DomainException('Pengajuan kasbon ini sudah diproses sebelumnya.');
                    }
                    if ($decision === 'APPROVE') {
                        $locked->update(['status' => 'ACTIVE']);
                        return 'ACTIVE';
                    }
                    $locked->update(['status' => 'REJECTED', 'balance' => 0]);
                    return 'REJECTED';
                });
                return [
                    'success' => true,
                    'message' => "Uang muka operasional '{$targetId}' berhasil {$decision}.",
                    'decision' => $decision,
                    'status' => $newStatus,
                ];

            case 'LEAVE_REQUEST':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('hrm.manage')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Otorisasi cuti karyawan membutuhkan izin hrm.manage.'
                    );
                }

                $leave = LeaveRequest::with('employee')->where('id', $targetId)->first();
                if (!$leave) {
                    return ['success' => false, 'error' => "Pengajuan cuti '{$targetId}' tidak ditemukan."];
                }
                if (!$leave->isPending()) {
                    return ['success' => false, 'error' => 'Permohonan cuti ini sudah diproses sebelumnya.'];
                }
                if (!$actor->isSuperAdmin() && $leave->employee?->user_id && $leave->employee->user_id === $actor->id) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Segregation of Duties: Anda tidak dapat menyetujui pengajuan cuti milik Anda sendiri.'
                    );
                }

                if ($decision === 'APPROVE') {
                    try {
                        DB::transaction(function () use ($leave, $approverId) {
                            $lockedLeave = LeaveRequest::lockForUpdate()->findOrFail($leave->id);
                            if (!$lockedLeave->isPending()) {
                                throw new \DomainException('Permohonan cuti ini sudah diproses sebelumnya.');
                            }

                            $employee = $lockedLeave->employee;
                            if ($lockedLeave->kind === 'TAHUNAN') {
                                $duration = (float) $lockedLeave->duration_days;
                                $targetYear = (int) ($lockedLeave->from_date?->year ?? date('Y'));
                                $leaveBalance = LeaveBalance::where('employee_id', $lockedLeave->employee_id)
                                    ->where('year', $targetYear)
                                    ->where('kind', 'TAHUNAN')
                                    ->lockForUpdate()
                                    ->first();

                                if (!$leaveBalance || !$leaveBalance->deduct($duration)) {
                                    $empName = $employee?->full_name ?? $lockedLeave->employee_id;
                                    throw new \DomainException("Saldo cuti tahunan {$empName} untuk tahun {$targetYear} tidak mencukupi atau belum tersedia.");
                                }
                            }

                            $lockedLeave->update([
                                'status' => 'APPROVED',
                                'approver_id' => $approverId,
                            ]);

                            if ($employee && $employee->user_id) {
                                $activePics = ShipmentPic::where('user_id', $employee->user_id)
                                    ->whereNotNull('backup_id')
                                    ->get();
                                foreach ($activePics as $pic) {
                                    $pic->reassignToBackup();
                                }
                            }
                        });
                    } catch (\DomainException $e) {
                        return ['success' => false, 'error' => $e->getMessage()];
                    }
                } else {
                    $leave->update([
                        'status' => 'REJECTED',
                        'approver_id' => $approverId,
                    ]);
                }

                return [
                    'success' => true,
                    'message' => "Pengajuan cuti '{$targetId}' berhasil {$decision}.",
                    'decision' => $decision,
                    'status' => ($decision === 'APPROVE') ? 'APPROVED' : 'REJECTED',
                ];

            case 'AI_ACTION_QUEUE':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('ai.approve')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException(
                        'Akses ditolak: Eksekusi usulan AI Queue membutuhkan izin ai.approve.'
                    );
                }

                $queue = DB::table('ai_action_queue')->where('id', $targetId)->first();
                if (!$queue) {
                    return ['success' => false, 'error' => "Usulan AI '{$targetId}' tidak ditemukan."];
                }
                DB::table('ai_action_queue')->where('id', $targetId)->update([
                    'status' => ($decision === 'APPROVE') ? 'APPROVED' : 'REJECTED',
                    'reason' => $notes,
                    'executed_at' => ($decision === 'APPROVE') ? now() : null,
                ]);
                return [
                    'success' => true,
                    'message' => "Proposal usulan AI '{$targetId}' berhasil {$decision}.",
                    'decision' => $decision,
                ];

            default:
                return ['success' => false, 'error' => "Tipe persetujuan '{$type}' tidak didukung."];
        }
    }
}

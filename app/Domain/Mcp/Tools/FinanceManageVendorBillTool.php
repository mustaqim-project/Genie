<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\AccountingPeriod;
use App\Models\Approval;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\Shipment;
use App\Models\VendorBill;
use App\Models\VendorPayment;
use App\Services\Accounting\AccountingService;
use Illuminate\Support\Facades\DB;

class FinanceManageVendorBillTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'finance_manage_vendor_bill';
    }

    public function getDescription(): string
    {
        return 'Mengelola tagihan hutang vendor operasional (AP) seperti pelayaran (Ocean Freight/THC), terminal/depo TPS (Storage/Lift On-Off), dan vendor angkutan trucking kontainer.';
    }

    public function getCategory(): string
    {
        return 'Keuangan & Akuntansi';
    }

    public function getInputSchema(): array
    {
        return [
            'type' => 'object',
            'properties' => [
                'action' => [
                    'type' => 'string',
                    'enum' => ['list', 'create', 'mark_paid'],
                    'description' => 'Aksi: list (daftar hutang vendor), create (catat tagihan vendor baru), mark_paid (pelunasan hutang).',
                ],
                'bill_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau ref_no tagihan vendor.',
                ],
                'vendor_type' => [
                    'type' => 'string',
                    'enum' => ['SHIPPING_LINE', 'PORT_TERMINAL', 'TRUCKING', 'DEPO_TPS', 'OTHER'],
                    'description' => 'Jenis vendor rekanan.',
                ],
                'ref_no' => [
                    'type' => 'string',
                    'description' => 'Nomor tagihan / invoice resmi dari vendor.',
                ],
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan terkait.',
                ],
                'amount' => [
                    'type' => 'number',
                    'description' => 'Nominal tagihan dalam IDR.',
                ],
                'due_date' => [
                    'type' => 'string',
                    'description' => 'Tanggal jatuh tempo tagihan (YYYY-MM-DD).',
                ],
                'status' => [
                    'type' => 'string',
                    'enum' => ['PENDING', 'APPROVED', 'PAID', 'REJECTED'],
                    'description' => 'Filter status tagihan vendor (PENDING, APPROVED, PAID, REJECTED).',
                ],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = $arguments['action'] ?? 'list';

        if ($action === 'list') {
            $bills = VendorBill::with('shipment')
                ->when(!empty($arguments['status']), fn ($q) => $q->where('status', strtoupper((string) $arguments['status'])))
                ->latest()
                ->take(15)
                ->get();
            return [
                'success' => true,
                'total' => $bills->count(),
                'bills' => $bills->map(fn($b) => [
                    'id' => $b->id,
                    'vendor_type' => $b->vendor_type,
                    'ref_no' => $b->ref_no,
                    'project_no' => $b->shipment?->project_no,
                    'amount' => (float) $b->amount,
                    'due_date' => $b->due_date?->format('Y-m-d'),
                    'status' => $b->status,
                ])->toArray(),
            ];
        }

        $credential = app()->bound('request') ? request()->attributes->get('mcp_credential') : null;
        $actorId = $credential?->user_id ?? auth()->id();

        if ($action === 'create') {
            $amount = (float) ($arguments['amount'] ?? 0);
            if ($amount <= 0) {
                return ['success' => false, 'error' => 'Nominal tagihan vendor (amount) harus lebih besar dari 0.'];
            }

            $shipmentId = $arguments['shipment_id'] ?? null;
            if ($shipmentId) {
                $shipment = Shipment::where('id', $shipmentId)->orWhere('project_no', $shipmentId)->first();
                $shipmentId = $shipment?->id;
            }

            $needsApproval = $amount > 10000000.0;
            $status = $needsApproval ? 'PENDING' : 'APPROVED';
            $approvedById = $needsApproval ? null : $actorId;

            try {
                $bill = DB::transaction(function () use ($arguments, $shipmentId, $amount, $status, $approvedById, $needsApproval, $actorId) {
                    $bill = VendorBill::create([
                        'vendor_type' => $arguments['vendor_type'] ?? 'SHIPPING_LINE',
                        'shipment_id' => $shipmentId,
                        'created_by_user_id' => $actorId,
                        'ref_no' => $arguments['ref_no'] ?? ('VB-' . time()),
                        'amount' => $amount,
                        'due_date' => !empty($arguments['due_date']) ? $arguments['due_date'] : now()->addDays(7)->format('Y-m-d'),
                        'status' => $status,
                        'approved_by_id' => $approvedById,
                    ]);

                    if ($needsApproval) {
                        Approval::create([
                            'object_type' => VendorBill::class,
                            'object_id' => $bill->id,
                            'step' => 1,
                            'approver_role' => 'R-OWN',
                            'status' => 'PENDING',
                            'reason' => 'Tagihan melebihi limit Rp 10.000.000 (BR-01 SoD)',
                        ]);
                    } elseif (ChartOfAccount::where('code', '2-1100')->exists()) {
                        app(AccountingService::class)->recordVendorBillApproved($bill, $actorId);
                    }

                    return $bill;
                });
            } catch (\DomainException $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }

            return [
                'success' => true,
                'message' => $needsApproval
                    ? "Tagihan vendor '{$bill->ref_no}' berhasil dicatat (PENDING persetujuan Pimpinan R-OWN)."
                    : "Tagihan vendor '{$bill->ref_no}' berhasil dicatat.",
                'bill' => [
                    'id' => $bill->id,
                    'ref_no' => $bill->ref_no,
                    'amount' => (float) $bill->amount,
                    'due_date' => $bill->due_date?->format('Y-m-d'),
                    'status' => $bill->status,
                ],
            ];
        }

        if ($action === 'mark_paid') {
            $actorUser = auth()->user();
            if ($actorUser && !$actorUser->isSuperAdmin() && !$actorUser->hasAnyPermission(['finance.pay', 'finance.manage'])) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Pembayaran tagihan vendor membutuhkan izin finance.pay atau finance.manage.');
            }
            $billId = $arguments['bill_id'] ?? null;
            $bill = VendorBill::where('id', $billId)->orWhere('ref_no', $billId)->first();
            if (!$bill) {
                return ['success' => false, 'error' => "Tagihan vendor '{$billId}' tidak ditemukan."];
            }

            if ($bill->status === 'PENDING') {
                return [
                    'success' => false,
                    'error' => "Tagihan vendor '{$bill->ref_no}' masih berstatus PENDING dan belum disetujui Pimpinan (R-OWN). Pencairan ditolak (BR-01).",
                ];
            }

            if ($bill->status === 'REJECTED') {
                return [
                    'success' => false,
                    'error' => "Tagihan vendor '{$bill->ref_no}' berstatus REJECTED dan tidak dapat dibayar.",
                ];
            }

            if ($bill->status === 'PAID') {
                return [
                    'success' => true,
                    'message' => "Tagihan vendor '{$bill->ref_no}' sudah berstatus LUNAS sebelumnya.",
                    'ref_no' => $bill->ref_no,
                    'status' => 'PAID',
                ];
            }

            $paidAt = now()->toDateString();
            if (AccountingPeriod::isDateLocked($paidAt)) {
                return [
                    'success' => false,
                    'error' => "Pembayaran ditolak: Tanggal pembayaran [{$paidAt}] berada pada periode buku akuntansi yang telah DIKUNCI.",
                ];
            }

            try {
                DB::transaction(function () use ($bill, $paidAt, $actorId) {
                    $lockedBill = VendorBill::lockForUpdate()->findOrFail($bill->id);
                    if ($lockedBill->status === 'PENDING' || $lockedBill->status === 'REJECTED' || $lockedBill->status === 'PAID') {
                        return;
                    }

                    $amount = (float) $lockedBill->amount;
                    $account = CashBankAccount::where('bank', 'like', '%BCA%')->first() ?? CashBankAccount::first();

                    if ($account && $amount > 0) {
                        if (!VendorPayment::where('bill_id', $lockedBill->id)->exists()) {
                            VendorPayment::create([
                                'bill_id' => $lockedBill->id,
                                'account_id' => $account->id,
                                'amount' => $amount,
                                'paid_at' => $paidAt,
                            ]);
                        }

                        if (!CashBankTransaction::where('ref_type', 'VENDOR_BILL')->where('ref_id', $lockedBill->id)->exists()) {
                            CashBankTransaction::create([
                                'account_id' => $account->id,
                                'trx_date' => $paidAt,
                                'amount' => -1 * abs($amount),
                                'description' => "Pembayaran {$lockedBill->vendor_type_label} Ref: {$lockedBill->ref_no} (MCP)",
                                'reconciled' => true,
                                'ref_type' => 'VENDOR_BILL',
                                'ref_id' => $lockedBill->id,
                            ]);
                        }

                        if (ChartOfAccount::where('code', '2-1100')->exists()) {
                            app(AccountingService::class)->recordVendorBillPayment($lockedBill, $amount, $account, $paidAt, $actorId);
                        }
                    }

                    $lockedBill->update(['status' => 'PAID']);
                });
            } catch (\DomainException $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }

            return [
                'success' => true,
                'message' => "Tagihan vendor '{$bill->ref_no}' telah ditandai LUNAS.",
                'ref_no' => $bill->ref_no,
                'status' => 'PAID',
            ];
        }

        return ['success' => false, 'error' => "Aksi '{$action}' tidak dikenal."];
    }
}

<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Shipment;
use App\Models\VendorBill;

class McpDeleteRecordTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'mcp_delete_record';
    }

    public function getDescription(): string
    {
        return 'Menghapus atau membatalkan (DELETE / VOID) data operasional atau keuangan: membatalkan proyek pengapalan draf, menghapus invoice belum bayar, tagihan vendor yang keliru, atau data klien non-aktif dengan protokol keamanan ganda.';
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
                'entity_type' => [
                    'type' => 'string',
                    'enum' => ['SHIPMENT', 'INVOICE', 'VENDOR_BILL', 'CLIENT'],
                    'description' => 'Jenis entitas data yang akan dihapus / dibatalkan.',
                ],
                'entity_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor identitas dokumen yang akan dihapus.',
                ],
                'reason' => [
                    'type' => 'string',
                    'description' => 'Alasan penghapusan data untuk audit log keamanan.',
                ],
            ],
            'required' => ['entity_type', 'entity_id', 'reason'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $type = strtoupper((string) ($arguments['entity_type'] ?? ''));
        $id = trim((string) ($arguments['entity_id'] ?? ''));
        $reason = trim((string) ($arguments['reason'] ?? 'Permintaan penghapusan melalui MCP'));

        if (!$type || !$id) {
            return ['success' => false, 'error' => 'Parameter entity_type dan entity_id wajib diisi.'];
        }

        $credential = app()->bound('request') ? request()->attributes->get('mcp_credential') : null;
        $actor = ($credential && $credential->user_id)
            ? \App\Models\User::with('roles.permissions')->find($credential->user_id)
            : auth()->user();
        if (!$actor) {
            throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Identitas aktor penghapusan tidak valid.');
        }

        switch ($type) {
            case 'SHIPMENT':
                if (!$actor->isSuperAdmin() && !$actor->hasPermission('document.delete') && !$actor->hasPermission('document.approve') && !$actor->hasPermission('document.edit')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Penghapusan shipment membutuhkan izin document.delete, document.edit, atau document.approve.');
                }
                $shipment = Shipment::with(['ceisaDocument'])->where('id', $id)->orWhere('project_no', $id)->first();
                if (!$shipment) {
                    return ['success' => false, 'error' => "Shipment '{$id}' tidak ditemukan."];
                }
                if (in_array($shipment->status_tahap, ['SPPB_APPROVED', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED', 'CLOSED', 'GATE_OUT'], true)) {
                    return ['success' => false, 'error' => "Shipment '{$shipment->project_no}' sudah memiliki status {$shipment->status_tahap} dan tidak boleh dihapus."];
                }
                if ($shipment->ceisaDocument && $shipment->ceisaDocument->isBillingLocked()) {
                    return ['success' => false, 'error' => "Shipment '{$shipment->project_no}' memiliki dokumen CEISA dengan Kode Billing/Nomor Daftar terkunci dan tidak boleh dihapus."];
                }
                if (ClientInvoice::where('shipment_id', $shipment->id)->whereNotIn('status', ['VOID', 'CANCELLED'])->exists()
                    || VendorBill::where('shipment_id', $shipment->id)->where('status', '!=', 'REJECTED')->exists()) {
                    return ['success' => false, 'error' => "Shipment '{$shipment->project_no}' sudah memiliki Invoice Klien atau Tagihan Vendor aktif dan tidak boleh dihapus."];
                }
                $no = $shipment->project_no;
                $shipment->delete();
                return [
                    'success' => true,
                    'message' => "Proyek pengapalan '{$no}' berhasil dihapus (soft delete).",
                    'reason' => $reason,
                ];

            case 'INVOICE':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('finance.manage') && !$actor->hasPermission('finance.invoice')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Penghapusan invoice membutuhkan izin finance.manage atau finance.invoice.');
                }
                $invoice = ClientInvoice::where('id', $id)->orWhere('invoice_no', $id)->first();
                if (!$invoice) {
                    return ['success' => false, 'error' => "Invoice '{$id}' tidak ditemukan."];
                }
                if ($invoice->status === 'PAID' || $invoice->hasAnyPayment()) {
                    return ['success' => false, 'error' => "Invoice '{$invoice->invoice_no}' sudah memiliki pembayaran dan tidak dapat dihapus."];
                }
                if (\App\Models\AccountingPeriod::isDateLocked(now()->toDateString())) {
                    return ['success' => false, 'error' => 'Penghapusan invoice ditolak: Periode akuntansi hari ini telah DIKUNCI.'];
                }
                $no = $invoice->invoice_no;
                \Illuminate\Support\Facades\DB::transaction(function () use ($invoice, $reason, $actor) {
                    $gl = \App\Models\JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->first();
                    if ($gl) {
                        app(\App\Services\Accounting\AccountingService::class)->reverseEntry($gl, "Hapus Invoice via MCP: {$reason}", now()->toDateString(), $actor->id);
                    }
                    $invoice->delete();
                });
                return [
                    'success' => true,
                    'message' => "Invoice '{$no}' berhasil dibatalkan dan dihapus.",
                    'reason' => $reason,
                ];

            case 'VENDOR_BILL':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('finance.ap_approve') && !$actor->hasPermission('finance.manage')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Penghapusan tagihan vendor membutuhkan izin finance.ap_approve atau finance.manage.');
                }
                $bill = VendorBill::where('id', $id)->orWhere('ref_no', $id)->first();
                if (!$bill) {
                    return ['success' => false, 'error' => "Tagihan vendor '{$id}' tidak ditemukan."];
                }
                if (in_array($bill->status, ['PAID', 'PARTIAL'], true)) {
                    return ['success' => false, 'error' => "Tagihan vendor '{$bill->ref_no}' sudah berstatus {$bill->status} dan tidak dapat dihapus."];
                }
                if (\App\Models\AccountingPeriod::isDateLocked(now()->toDateString())) {
                    return ['success' => false, 'error' => 'Penghapusan tagihan vendor ditolak: Periode akuntansi hari ini telah DIKUNCI.'];
                }
                $no = $bill->ref_no;
                \Illuminate\Support\Facades\DB::transaction(function () use ($bill, $reason, $actor) {
                    $gl = \App\Models\JournalEntry::where('source_type', 'VENDOR_BILL')->where('source_id', $bill->id)->first();
                    if ($gl) {
                        app(\App\Services\Accounting\AccountingService::class)->reverseEntry($gl, "Hapus Tagihan Vendor via MCP: {$reason}", now()->toDateString(), $actor->id);
                    }
                    $bill->delete();
                });
                return [
                    'success' => true,
                    'message' => "Tagihan vendor '{$no}' berhasil dihapus.",
                    'reason' => $reason,
                ];

            case 'CLIENT':
                if (!$actor->isSuperAdmin() && !$actor->hasRole(['R-OWN', 'R-ADM']) && !$actor->hasPermission('crm.manage') && !$actor->hasPermission('crm.deal')) {
                    throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Penghapusan data klien membutuhkan izin crm.manage atau crm.deal.');
                }
                $client = Client::where('id', $id)->orWhere('code', $id)->first();
                if (!$client) {
                    return ['success' => false, 'error' => "Klien '{$id}' tidak ditemukan."];
                }
                $hasActiveRecords = Shipment::where('client_id', $client->id)->exists()
                    || ClientInvoice::where('client_id', $client->id)->where('status', '!=', 'CANCELLED')->exists();
                if ($hasActiveRecords) {
                    return ['success' => false, 'error' => "Klien '{$client->name}' masih memiliki proyek pengapalan atau invoice aktif dan tidak dapat dihapus."];
                }
                $name = $client->name;
                $client->delete();
                return [
                    'success' => true,
                    'message' => "Data klien '{$name}' berhasil dinonaktifkan/dihapus.",
                    'reason' => $reason,
                ];

            default:
                return ['success' => false, 'error' => "Jenis entitas '{$type}' tidak didukung."];
        }
    }
}

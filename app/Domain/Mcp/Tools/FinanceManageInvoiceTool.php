<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\AccountingPeriod;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\ChartOfAccount;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\ClientInvoiceLine;
use App\Models\Shipment;
use App\Services\Accounting\AccountingService;
use Illuminate\Support\Facades\DB;

class FinanceManageInvoiceTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'finance_manage_invoice';
    }

    public function getDescription(): string
    {
        return 'Mengelola tagihan invoice klien (P19): mencari invoice, melihat rincian biaya jasa PPJK & reimburse dana talangan pabean, membuat draft invoice baru, atau mencatat pelunasan tagihan.';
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
                    'enum' => ['list', 'get', 'create', 'mark_paid'],
                    'description' => 'Aksi yang dilakukan: list (daftar invoice), get (rincian), create (buat invoice), mark_paid (pelunasan).',
                ],
                'invoice_no' => [
                    'type' => 'string',
                    'description' => 'Nomor invoice (misal: INV-202610-001).',
                ],
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan untuk pembuatan invoice.',
                ],
                'jasa_ppjk_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen biaya jasa kepabeanan / handling PPJK (IDR).',
                ],
                'talangan_pabean_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen dana talangan bea masuk / pajak pabean yang di-reimburse (IDR).',
                ],
                'biaya_pelayaran_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen biaya pelayaran, DO, dan terminal pelabuhan (IDR).',
                ],
                'biaya_trucking_idr' => [
                    'type' => 'number',
                    'description' => 'Biaya angkutan trucking (IDR).',
                ],
                'payment_notes' => [
                    'type' => 'string',
                    'description' => 'Catatan rekening bank atau tanggal transfer pelunasan.',
                ],
            ],
            'required' => ['action'],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $action = $arguments['action'] ?? 'list';

        if ($action === 'list') {
            $invoices = ClientInvoice::with('client')->latest()->take(15)->get();
            return [
                'success' => true,
                'total' => $invoices->count(),
                'invoices' => $invoices->map(fn($inv) => [
                    'id' => $inv->id,
                    'invoice_no' => $inv->invoice_no,
                    'client_name' => $inv->client?->name ?? 'Klien',
                    'tanggal' => $inv->tanggal?->format('Y-m-d'),
                    'jatuh_tempo' => $inv->jatuh_tempo?->format('Y-m-d'),
                    'total_tagihan_idr' => (float) $inv->total_tagihan_idr,
                    'status' => $inv->status,
                ])->toArray(),
            ];
        }

        if ($action === 'get') {
            $invNo = $arguments['invoice_no'] ?? null;
            $invoice = ClientInvoice::with(['client', 'shipment', 'lines'])
                ->where('invoice_no', $invNo)
                ->orWhere('id', $invNo)
                ->first();

            if (!$invoice) {
                return ['success' => false, 'error' => "Invoice '{$invNo}' tidak ditemukan."];
            }

            return [
                'success' => true,
                'invoice' => [
                    'invoice_no' => $invoice->invoice_no,
                    'client' => $invoice->client?->name,
                    'project_no' => $invoice->shipment?->project_no,
                    'tanggal' => $invoice->tanggal?->format('Y-m-d'),
                    'jatuh_tempo' => $invoice->jatuh_tempo?->format('Y-m-d'),
                    'rincian' => [
                        'talangan_pabean_idr' => (float) $invoice->talangan_pabean_idr,
                        'biaya_pelayaran_idr' => (float) $invoice->biaya_pelayaran_idr,
                        'jasa_ppjk_idr' => (float) $invoice->jasa_ppjk_idr,
                        'biaya_trucking_idr' => (float) $invoice->biaya_trucking_idr,
                        'subtotal_idr' => (float) $invoice->subtotal_idr,
                        'ppn_jasa_idr' => (float) $invoice->ppn_jasa_idr,
                        'total_tagihan_idr' => (float) $invoice->total_tagihan_idr,
                    ],
                    'status' => $invoice->status,
                    'paid_at' => $invoice->paid_at?->toDateTimeString(),
                ],
            ];
        }

        $credential = app()->bound('request') ? request()->attributes->get('mcp_credential') : null;
        $actorId = $credential?->user_id ?? auth()->id();

        if ($action === 'mark_paid') {
            $invNo = $arguments['invoice_no'] ?? null;
            $invoice = ClientInvoice::with('shipment')->where('invoice_no', $invNo)->orWhere('id', $invNo)->first();
            if (!$invoice) {
                return ['success' => false, 'error' => "Invoice '{$invNo}' tidak ditemukan."];
            }

            if ($invoice->status === 'PAID') {
                return [
                    'success' => true,
                    'message' => "Invoice '{$invoice->invoice_no}' sudah berstatus LUNAS sebelumnya.",
                    'invoice_no' => $invoice->invoice_no,
                    'status' => 'PAID',
                    'paid_at' => $invoice->paid_at?->toDateTimeString(),
                ];
            }

            $payDate = now()->toDateString();
            if (AccountingPeriod::isDateLocked($payDate)) {
                return [
                    'success' => false,
                    'error' => "Pelunasan ditolak: Tanggal [{$payDate}] berada pada periode buku akuntansi yang telah DIKUNCI.",
                ];
            }

            $amount = max(0.0, (float) ($invoice->sisa_tagihan_idr > 0
                ? $invoice->sisa_tagihan_idr
                : ((float) $invoice->total_tagihan_idr - (float) $invoice->deposit_deducted_idr)));

            try {
                DB::transaction(function () use ($invoice, $arguments, $amount, $payDate, $actorId) {
                    $invoice->update([
                        'status' => 'PAID',
                        'sisa_tagihan_idr' => 0,
                        'paid_at' => now(),
                        'catatan_pembayaran' => $arguments['payment_notes'] ?? 'Lunas via transfer bank',
                    ]);

                    if ($invoice->shipment) {
                        $invoice->shipment->update(['closed_at' => now()]);
                    }

                    $account = CashBankAccount::where('bank', 'like', '%BCA%')->first() ?? CashBankAccount::first();

                    if ($account && $amount > 0 && !CashBankTransaction::where('ref_type', 'CLIENT_INVOICE')->where('ref_id', $invoice->id)->exists()) {
                        CashBankTransaction::create([
                            'account_id' => $account->id,
                            'trx_date' => $payDate,
                            'amount' => abs($amount),
                            'description' => "Penerimaan Pelunasan Invoice {$invoice->invoice_no} (MCP)",
                            'reconciled' => true,
                            'ref_type' => 'CLIENT_INVOICE',
                            'ref_id' => $invoice->id,
                        ]);
                    }

                    if (ChartOfAccount::where('code', '1-1200')->exists()) {
                        $accounting = app(AccountingService::class);
                        if ((float) $invoice->total_tagihan_idr > 0) {
                            $accounting->recordClientInvoiceIssued($invoice, $actorId);
                        }
                        if ($amount > 0) {
                            $accounting->recordClientInvoicePayment($invoice, $amount, $account, $payDate, $actorId);
                        }
                    }
                });
            } catch (\DomainException $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }

            return [
                'success' => true,
                'message' => "Invoice '{$invoice->invoice_no}' telah ditandai LUNAS.",
                'invoice_no' => $invoice->invoice_no,
                'status' => 'PAID',
                'paid_at' => $invoice->fresh()->paid_at?->toDateTimeString(),
            ];
        }

        if ($action === 'create') {
            $shipmentId = $arguments['shipment_id'] ?? null;
            $shipment = Shipment::where('id', $shipmentId)->orWhere('project_no', $shipmentId)->first();
            if (!$shipment) {
                return ['success' => false, 'error' => "Shipment '{$shipmentId}' tidak ditemukan."];
            }

            $talangan = (float) ($arguments['talangan_pabean_idr'] ?? 0.0);
            $pelayaran = (float) ($arguments['biaya_pelayaran_idr'] ?? 0.0);
            $jasaPpjk = (float) ($arguments['jasa_ppjk_idr'] ?? 0.0);
            $trucking = (float) ($arguments['biaya_trucking_idr'] ?? 0.0);

            $dppJasa = $pelayaran + $jasaPpjk + $trucking;
            $subtotal = $talangan + $dppJasa;
            // PMK No. 71/PMK.03/2022: PPN 1.1% hanya atas jasa forwarding & kepabeanan (0% pada talangan pabean)
            $ppnJasa = round($dppJasa * 0.011, 2);
            $total = $subtotal + $ppnJasa;

            try {
                $invoice = DB::transaction(function () use ($shipment, $talangan, $pelayaran, $jasaPpjk, $trucking, $subtotal, $ppnJasa, $total, $actorId) {
                    $invoice = ClientInvoice::create([
                        'invoice_no' => ClientInvoice::generateInvoiceNo(),
                        'shipment_id' => $shipment->id,
                        'client_id' => $shipment->client_id,
                        'tanggal' => now(),
                        'jatuh_tempo' => now()->addDays(14),
                        'talangan_pabean_idr' => $talangan,
                        'biaya_pelayaran_idr' => $pelayaran,
                        'jasa_ppjk_idr' => $jasaPpjk,
                        'biaya_trucking_idr' => $trucking,
                        'subtotal_idr' => $subtotal,
                        'ppn_jasa_idr' => $ppnJasa,
                        'total_tagihan_idr' => $total,
                        'deposit_deducted_idr' => 0,
                        'sisa_tagihan_idr' => $total,
                        'status' => 'UNPAID',
                        'created_by_user_id' => $actorId,
                    ]);

                    $components = [
                        ['label' => 'Talangan Bea Masuk & Pajak Impor (MPN G3)', 'amount' => $talangan],
                        ['label' => 'Biaya Pelayaran, DO & Terminal Pelabuhan', 'amount' => $pelayaran],
                        ['label' => 'Jasa Pengurusan Kepabeanan (PPJK)', 'amount' => $jasaPpjk],
                        ['label' => 'Biaya Trucking & Pengiriman Inland', 'amount' => $trucking],
                    ];

                    foreach ($components as $comp) {
                        if ($comp['amount'] > 0) {
                            ClientInvoiceLine::create([
                                'invoice_id' => $invoice->id,
                                'description' => $comp['label'],
                                'amount' => $comp['amount'],
                            ]);
                        }
                    }

                    if ($total > 0 && ChartOfAccount::where('code', '1-1200')->exists()) {
                        app(AccountingService::class)->recordClientInvoiceIssued($invoice, $actorId);
                    }

                    return $invoice;
                });
            } catch (\DomainException $e) {
                return ['success' => false, 'error' => $e->getMessage()];
            }

            return [
                'success' => true,
                'message' => "Draft invoice '{$invoice->invoice_no}' berhasil dibuat.",
                'invoice' => [
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'ppn_jasa_idr' => $ppnJasa,
                    'total_tagihan_idr' => $total,
                    'sisa_tagihan_idr' => $total,
                    'jatuh_tempo' => $invoice->jatuh_tempo->format('Y-m-d'),
                ],
            ];
        }

        return ['success' => false, 'error' => "Aksi '{$action}' tidak dikenal."];
    }
}

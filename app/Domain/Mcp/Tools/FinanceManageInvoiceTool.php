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
use App\Models\SystemSetting;
use App\Models\TaxRule;
use App\Services\Accounting\AccountingService;
use App\Services\Finance\ProjectExpenseCollectorService;
use Illuminate\Support\Facades\DB;

class FinanceManageInvoiceTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'finance_manage_invoice';
    }

    public function getDescription(): string
    {
        return 'Mengelola tagihan invoice klien (P19): mencari & melihat detail invoice beserta itemnya, mengambil daftar pengeluaran project (project_expenses), membuat invoice baru (mandiri per client_id atau dari project/shipment dengan item custom maupun impor pengeluaran project otomatis), menambah/mengubah/menghapus item invoice, dan mencatat pelunasan.';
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
                    'enum' => ['list', 'get', 'project_expenses', 'create', 'add_item', 'update_item', 'remove_item', 'mark_paid'],
                    'description' => 'Aksi invoice: list, get, project_expenses (daftar pengeluaran project), create, add_item, update_item, remove_item, mark_paid.',
                ],
                'invoice_no' => [
                    'type' => 'string',
                    'description' => 'Nomor invoice atau UUID invoice (misal: INV-202612-0001).',
                ],
                'client_id' => [
                    'type' => 'string',
                    'description' => 'UUID Klien untuk membuat invoice mandiri (opsional jika shipment_id diisi).',
                ],
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan (opsional untuk invoice mandiri).',
                ],
                'invoice_type' => [
                    'type' => 'string',
                    'enum' => ['JASA', 'REMBES', 'GABUNGAN'],
                    'description' => 'Jenis invoice (default JASA atau GABUNGAN).',
                ],
                'pph_type' => [
                    'type' => 'string',
                    'enum' => ['NONE', 'PPH_23', 'PPH_FINAL'],
                    'description' => 'Jenis potongan PPh atas DPP Jasa.',
                ],
                'include_project_expenses' => [
                    'type' => 'boolean',
                    'description' => 'Untuk action=create dengan shipment_id: true untuk otomatis mengambil seluruh pengeluaran project yang belum ditagihkan sebagai item invoice.',
                ],
                'items' => [
                    'type' => 'array',
                    'description' => 'Daftar rincian item custom untuk create atau add_item ([{description, line_kind, qty, unit, unit_price_idr, hpp_idr, cost_item_id, cost_bucket}]).',
                ],
                'item' => [
                    'type' => 'object',
                    'description' => 'Objek 1 item untuk add_item / update_item ({description, line_kind, qty, unit, unit_price_idr, hpp_idr, cost_item_id}).',
                ],
                'line_id' => [
                    'type' => 'string',
                    'description' => 'UUID baris item (ClientInvoiceLine) untuk update_item atau remove_item.',
                ],
                'jasa_ppjk_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen biaya jasa kepabeanan / handling PPJK (IDR) jika tidak mengirim items[].',
                ],
                'talangan_pabean_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen dana talangan bea masuk / pajak pabean yang di-reimburse (IDR) jika tidak mengirim items[].',
                ],
                'biaya_pelayaran_idr' => [
                    'type' => 'number',
                    'description' => 'Komponen biaya pelayaran, DO, dan terminal pelabuhan (IDR) jika tidak mengirim items[].',
                ],
                'biaya_trucking_idr' => [
                    'type' => 'number',
                    'description' => 'Biaya angkutan trucking (IDR) jika tidak mengirim items[].',
                ],
                'catatan' => [
                    'type' => 'string',
                    'description' => 'Catatan / instruksi pembayaran invoice.',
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
        $action = strtolower(trim((string) ($arguments['action'] ?? 'list')));

        if ($action === 'list') {
            $invoices = ClientInvoice::with('client')->latest()->take(20)->get();
            return [
                'success' => true,
                'total' => $invoices->count(),
                'invoices' => $invoices->map(fn ($inv) => [
                    'id' => $inv->id,
                    'invoice_no' => $inv->invoice_no,
                    'invoice_type' => $inv->invoice_type ?? 'JASA',
                    'client_name' => $inv->client?->name ?? 'Klien',
                    'tanggal' => $inv->tanggal?->format('Y-m-d'),
                    'jatuh_tempo' => $inv->jatuh_tempo?->format('Y-m-d'),
                    'total_tagihan_idr' => (float) $inv->total_tagihan_idr,
                    'sisa_tagihan_idr' => (float) ($inv->sisa_tagihan_idr ?? $inv->total_tagihan_idr),
                    'status' => $inv->status,
                ])->toArray(),
            ];
        }

        if ($action === 'project_expenses') {
            $shipmentId = $arguments['shipment_id'] ?? null;
            if (!$shipmentId) {
                return ['success' => false, 'error' => 'Parameter shipment_id wajib diisi untuk mengambil pengeluaran project.'];
            }
            $shipment = Shipment::where('id', $shipmentId)->orWhere('project_no', $shipmentId)->first();
            if (!$shipment) {
                return ['success' => false, 'error' => "Shipment '{$shipmentId}' tidak ditemukan."];
            }

            return [
                'success' => true,
                ...app(ProjectExpenseCollectorService::class)->collectForShipment($shipment),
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
                    'id' => $invoice->id,
                    'invoice_no' => $invoice->invoice_no,
                    'invoice_type' => $invoice->invoice_type ?? 'JASA',
                    'client' => $invoice->client?->name,
                    'client_id' => $invoice->client_id,
                    'shipment_id' => $invoice->shipment_id,
                    'project_no' => $invoice->shipment?->project_no,
                    'tanggal' => $invoice->tanggal?->format('Y-m-d'),
                    'jatuh_tempo' => $invoice->jatuh_tempo?->format('Y-m-d'),
                    'is_editable' => $invoice->isEditableBeforePayment(),
                    'rincian' => [
                        'talangan_pabean_idr' => (float) $invoice->talangan_pabean_idr,
                        'biaya_pelayaran_idr' => (float) $invoice->biaya_pelayaran_idr,
                        'jasa_ppjk_idr' => (float) $invoice->jasa_ppjk_idr,
                        'biaya_trucking_idr' => (float) $invoice->biaya_trucking_idr,
                        'subtotal_idr' => (float) $invoice->subtotal_idr,
                        'ppn_jasa_idr' => (float) $invoice->ppn_jasa_idr,
                        'pph_amount_idr' => (float) ($invoice->pph_amount_idr ?? 0),
                        'total_tagihan_idr' => (float) $invoice->total_tagihan_idr,
                        'sisa_tagihan_idr' => (float) ($invoice->sisa_tagihan_idr ?? $invoice->total_tagihan_idr),
                    ],
                    'lines' => $invoice->lines->map(fn ($l) => [
                        'id' => $l->id,
                        'description' => $l->description,
                        'line_kind' => $l->line_kind ?? 'JASA',
                        'qty' => (float) ($l->qty ?? 1),
                        'unit' => $l->unit,
                        'unit_price_idr' => (float) ($l->unit_price_idr ?? $l->amount),
                        'hpp_idr' => (float) ($l->hpp_idr ?? 0),
                        'amount' => (float) $l->amount,
                        'cost_item_id' => $l->cost_item_id,
                    ])->values()->all(),
                    'status' => $invoice->status,
                    'paid_at' => $invoice->paid_at?->toDateTimeString(),
                ],
            ];
        }

        $credential = app()->bound('request') ? request()->attributes->get('mcp_credential') : null;
        $actorId = $credential?->user_id ?? auth()->id();

        if ($action === 'mark_paid') {
            $actorUser = auth()->user();
            if ($actorUser && !$actorUser->isSuperAdmin() && !$actorUser->hasAnyPermission(['finance.pay', 'finance.manage'])) {
                throw new \Illuminate\Auth\Access\AuthorizationException('Akses ditolak: Pelunasan invoice membutuhkan izin finance.pay atau finance.manage.');
            }
            $invNo = $arguments['invoice_no'] ?? null;
            $invoice = ClientInvoice::with('shipment')->where('invoice_no', $invNo)->orWhere('id', $invNo)->first();
            if (!$invoice) {
                return ['success' => false, 'error' => "Invoice '{$invNo}' tidak ditemukan."];
            }

            if (in_array($invoice->status, ['VOID', 'CANCELLED'], true)) {
                return [
                    'success' => false,
                    'error' => "Invoice '{$invoice->invoice_no}' berstatus {$invoice->status} dan tidak dapat dilunasi.",
                ];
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
            $shipment = null;
            if (!empty($arguments['shipment_id'])) {
                $shipmentId = $arguments['shipment_id'];
                $shipment = Shipment::where('id', $shipmentId)->orWhere('project_no', $shipmentId)->first();
                if (!$shipment) {
                    return ['success' => false, 'error' => "Shipment '{$shipmentId}' tidak ditemukan."];
                }
                $existingPrimary = ClientInvoice::findActivePrimaryForShipment($shipment->id);
                if ($existingPrimary) {
                    return [
                        'success' => false,
                        'error' => "Proyek {$shipment->project_no} sudah memiliki nomor invoice aktif {$existingPrimary->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Invoice Jasa & Debit Note Rembes). Gunakan action add_item/update_item pada invoice {$existingPrimary->invoice_no}.",
                        'existing_invoice' => [
                            'id' => $existingPrimary->id,
                            'invoice_no' => $existingPrimary->invoice_no,
                            'status' => $existingPrimary->status,
                        ],
                    ];
                }
            }

            $clientId = $arguments['client_id'] ?? $shipment?->client_id;
            if (empty($clientId)) {
                return ['success' => false, 'error' => 'Parameter client_id atau shipment_id yang terhubung ke Klien wajib diisi.'];
            }
            $client = Client::find($clientId);
            if (!$client) {
                return ['success' => false, 'error' => "Client '{$clientId}' tidak ditemukan."];
            }

            $invoiceType = strtoupper((string) ($arguments['invoice_type'] ?? ClientInvoice::TYPE_JASA));
            if (!in_array($invoiceType, [ClientInvoice::TYPE_JASA, ClientInvoice::TYPE_REMBES, ClientInvoice::TYPE_GABUNGAN], true)) {
                $invoiceType = ClientInvoice::TYPE_JASA;
            }

            $invDate = (string) ($arguments['tanggal'] ?? now()->toDateString());
            $dueDate = (string) ($arguments['jatuh_tempo'] ?? now()->addDays(14)->toDateString());
            $ppnRatePct = TaxRule::activeRate('PPN_JASA', $invDate, (float) SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
            $pphType = strtoupper((string) ($arguments['pph_type'] ?? 'NONE'));
            $pphRatePct = match ($pphType) {
                'PPH_23' => TaxRule::activeRate('PPH_23', $invDate, (float) SystemSetting::get('finance_pph23_rate_pct', 2.0)),
                'PPH_FINAL' => TaxRule::activeRate('PPH_FINAL', $invDate, (float) SystemSetting::get('finance_pph_final_rate_pct', 0.5)),
                default => 0.0,
            };

            $customItems = is_array($arguments['items'] ?? null) ? $arguments['items'] : [];
            if ($shipment && !empty($arguments['include_project_expenses'])) {
                $collected = app(ProjectExpenseCollectorService::class)->collectForShipment($shipment);
                foreach ($collected['expenses'] as $exp) {
                    if (!empty($exp['already_billed'])) {
                        continue;
                    }
                    $customItems[] = [
                        'description' => $exp['description'],
                        'line_kind' => $invoiceType === ClientInvoice::TYPE_REMBES ? 'REMBES' : $exp['line_kind'],
                        'cost_bucket' => $exp['cost_bucket'],
                        'qty' => 1,
                        'unit_price_idr' => $exp['amount'],
                        'hpp_idr' => $exp['hpp_idr'],
                        'cost_item_id' => $exp['cost_item_id'],
                    ];
                }
            }

            if (!empty($customItems)) {
                $talangan = 0.0;
                $pelayaran = 0.0;
                $jasaPpjk = 0.0;
                $trucking = 0.0;
                $hppTotal = 0.0;

                foreach ($customItems as $ci) {
                    if (!is_array($ci) || empty($ci['description'])) {
                        continue;
                    }
                    $qty = max(0.01, (float) ($ci['qty'] ?? 1));
                    $unit = max(0.0, (float) ($ci['unit_price_idr'] ?? ($ci['amount'] ?? 0)));
                    $amt = round($qty * $unit, 2);
                    $kind = $invoiceType === ClientInvoice::TYPE_REMBES ? 'REMBES' : strtoupper((string) ($ci['line_kind'] ?? 'JASA'));
                    if ($kind === 'REMBES') {
                        $talangan += $amt;
                    } else {
                        $bucket = strtoupper((string) ($ci['cost_bucket'] ?? $this->inferBucket((string) $ci['description'])));
                        if ($bucket === 'PELAYARAN') {
                            $pelayaran += $amt;
                        } elseif ($bucket === 'TRUCKING') {
                            $trucking += $amt;
                        } else {
                            $jasaPpjk += $amt;
                        }
                    }
                    $hppTotal += (float) ($ci['hpp_idr'] ?? 0);
                }
            } else {
                $talangan = (float) ($arguments['talangan_pabean_idr'] ?? 0.0);
                $pelayaran = (float) ($arguments['biaya_pelayaran_idr'] ?? 0.0);
                $jasaPpjk = (float) ($arguments['jasa_ppjk_idr'] ?? 0.0);
                $trucking = (float) ($arguments['biaya_trucking_idr'] ?? 0.0);
                $hppTotal = (float) ($arguments['hpp_idr'] ?? 0.0);
            }

            $dppJasa = $invoiceType === ClientInvoice::TYPE_REMBES ? 0.0 : ($pelayaran + $jasaPpjk + $trucking);
            $subtotal = $talangan + $pelayaran + $jasaPpjk + $trucking;
            $ppnJasa = $invoiceType === ClientInvoice::TYPE_REMBES ? 0.0 : round($dppJasa * ($ppnRatePct / 100), 2);
            $pphAmount = $dppJasa > 0 && $pphRatePct > 0 ? round($dppJasa * ($pphRatePct / 100), 2) : 0.0;
            $total = $subtotal + $ppnJasa;

            try {
                $invoice = DB::transaction(function () use (
                    $shipment, $client, $invoiceType, $invDate, $dueDate,
                    $talangan, $pelayaran, $jasaPpjk, $trucking, $subtotal, $hppTotal,
                    $ppnJasa, $ppnRatePct, $pphType, $pphRatePct, $pphAmount, $total,
                    $customItems, $arguments, $actorId
                ) {
                    if ($shipment) {
                        $existingLocked = ClientInvoice::findActivePrimaryForShipment($shipment->id, null, true);
                        if ($existingLocked) {
                            throw new \DomainException("Proyek {$shipment->project_no} sudah memiliki nomor invoice aktif {$existingLocked->invoice_no} (1 Proyek = 1 Nomor Invoice untuk Invoice Jasa & Debit Note Rembes).");
                        }
                    }

                    $invoice = ClientInvoice::create([
                        'invoice_no' => ClientInvoice::generateInvoiceNo(),
                        'invoice_type' => $invoiceType,
                        'shipment_id' => $shipment?->id,
                        'client_id' => $client->id,
                        'tanggal' => $invDate,
                        'jatuh_tempo' => $dueDate,
                        'talangan_pabean_idr' => $talangan,
                        'biaya_pelayaran_idr' => $pelayaran,
                        'jasa_ppjk_idr' => $jasaPpjk,
                        'biaya_trucking_idr' => $trucking,
                        'subtotal_idr' => $subtotal,
                        'hpp_idr' => $hppTotal,
                        'ppn_jasa_idr' => $ppnJasa,
                        'ppn_rate_pct' => $invoiceType === ClientInvoice::TYPE_REMBES ? 0 : $ppnRatePct,
                        'pph_type' => $pphType !== 'NONE' ? $pphType : null,
                        'pph_rate_pct' => $pphRatePct,
                        'pph_amount_idr' => $pphAmount,
                        'total_tagihan_idr' => $total,
                        'deposit_deducted_idr' => 0,
                        'sisa_tagihan_idr' => $total,
                        'paid_amount_idr' => 0,
                        'status' => 'UNPAID',
                        'catatan_pembayaran' => $arguments['catatan'] ?? null,
                        'created_by_user_id' => $actorId,
                    ]);

                    if (!empty($customItems)) {
                        foreach ($customItems as $ci) {
                            if (!is_array($ci) || empty($ci['description'])) {
                                continue;
                            }
                            $qty = max(0.01, (float) ($ci['qty'] ?? 1));
                            $unit = max(0.0, (float) ($ci['unit_price_idr'] ?? ($ci['amount'] ?? 0)));
                            ClientInvoiceLine::create([
                                'invoice_id' => $invoice->id,
                                'description' => (string) $ci['description'],
                                'line_kind' => $invoiceType === ClientInvoice::TYPE_REMBES ? 'REMBES' : strtoupper((string) ($ci['line_kind'] ?? 'JASA')),
                                'qty' => $qty,
                                'unit' => trim((string) ($ci['unit'] ?? '')) ?: null,
                                'unit_price_idr' => $unit,
                                'hpp_idr' => (float) ($ci['hpp_idr'] ?? 0),
                                'amount' => round($qty * $unit, 2),
                                'cost_item_id' => $ci['cost_item_id'] ?? null,
                            ]);
                        }
                    } else {
                        $components = [
                            ['label' => 'Talangan Bea Masuk & Pajak Impor (MPN G3)', 'kind' => 'REMBES', 'amount' => $talangan],
                            ['label' => 'Biaya Pelayaran, DO & Terminal Pelabuhan', 'kind' => 'JASA', 'amount' => $pelayaran],
                            ['label' => 'Jasa Pengurusan Kepabeanan (PPJK)', 'kind' => 'JASA', 'amount' => $jasaPpjk],
                            ['label' => 'Biaya Trucking & Pengiriman Inland', 'kind' => 'JASA', 'amount' => $trucking],
                        ];

                        foreach ($components as $comp) {
                            if ($comp['amount'] > 0) {
                                ClientInvoiceLine::create([
                                    'invoice_id' => $invoice->id,
                                    'description' => $comp['label'],
                                    'line_kind' => $comp['kind'],
                                    'qty' => 1,
                                    'unit' => 'Shipment',
                                    'unit_price_idr' => $comp['amount'],
                                    'amount' => $comp['amount'],
                                ]);
                            }
                        }
                    }

                    if ($total > 0 && ChartOfAccount::where('code', '1-1200')->exists()) {
                        app(AccountingService::class)->recordClientInvoiceIssued($invoice, $actorId);
                    }

                    return $invoice->fresh('lines');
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
                    'invoice_type' => $invoice->invoice_type,
                    'client_id' => $invoice->client_id,
                    'shipment_id' => $invoice->shipment_id,
                    'ppn_jasa_idr' => (float) $invoice->ppn_jasa_idr,
                    'total_tagihan_idr' => (float) $invoice->total_tagihan_idr,
                    'sisa_tagihan_idr' => (float) $invoice->sisa_tagihan_idr,
                    'jatuh_tempo' => $invoice->jatuh_tempo->format('Y-m-d'),
                    'lines_count' => $invoice->lines->count(),
                ],
            ];
        }

        if (in_array($action, ['add_item', 'update_item', 'remove_item'], true)) {
            $invNo = $arguments['invoice_no'] ?? ($arguments['invoice_id'] ?? null);
            $invoice = ClientInvoice::with('lines')->where('invoice_no', $invNo)->orWhere('id', $invNo)->first();
            if (!$invoice) {
                return ['success' => false, 'error' => "Invoice '{$invNo}' tidak ditemukan."];
            }
            if (!$invoice->isEditableBeforePayment()) {
                return ['success' => false, 'error' => 'Invoice sudah memiliki pembayaran/deposit atau berstatus VOID sehingga item tidak bisa diubah langsung.'];
            }

            if ($action === 'add_item') {
                $rows = is_array($arguments['items'] ?? null)
                    ? $arguments['items']
                    : (is_array($arguments['item'] ?? null) ? [$arguments['item']] : []);
                if (empty($rows)) {
                    return ['success' => false, 'error' => 'Parameter item atau items[] wajib diisi untuk add_item.'];
                }
                foreach ($rows as $r) {
                    if (!is_array($r) || empty($r['description'])) {
                        continue;
                    }
                    $qty = max(0.01, (float) ($r['qty'] ?? 1));
                    $unit = max(0.0, (float) ($r['unit_price_idr'] ?? ($r['amount'] ?? 0)));
                    ClientInvoiceLine::create([
                        'invoice_id' => $invoice->id,
                        'description' => (string) $r['description'],
                        'line_kind' => $invoice->isRembes() ? 'REMBES' : strtoupper((string) ($r['line_kind'] ?? 'JASA')),
                        'qty' => $qty,
                        'unit' => trim((string) ($r['unit'] ?? '')) ?: null,
                        'unit_price_idr' => $unit,
                        'hpp_idr' => (float) ($r['hpp_idr'] ?? 0),
                        'amount' => round($qty * $unit, 2),
                        'cost_item_id' => $r['cost_item_id'] ?? null,
                    ]);
                }
            } elseif ($action === 'update_item') {
                $lineId = $arguments['line_id'] ?? null;
                $line = $lineId ? ClientInvoiceLine::where('invoice_id', $invoice->id)->find($lineId) : null;
                if (!$line) {
                    return ['success' => false, 'error' => "Baris item '{$lineId}' tidak ditemukan pada invoice {$invoice->invoice_no}."];
                }
                $patch = is_array($arguments['item'] ?? null) ? $arguments['item'] : $arguments;
                $qty = max(0.01, (float) ($patch['qty'] ?? $line->qty ?? 1));
                $unit = max(0.0, (float) ($patch['unit_price_idr'] ?? $line->unit_price_idr ?? $line->amount));
                $line->update([
                    'description' => (string) ($patch['description'] ?? $line->description),
                    'line_kind' => $invoice->isRembes() ? 'REMBES' : strtoupper((string) ($patch['line_kind'] ?? $line->line_kind ?? 'JASA')),
                    'qty' => $qty,
                    'unit' => array_key_exists('unit', $patch) ? (trim((string) $patch['unit']) ?: null) : $line->unit,
                    'unit_price_idr' => $unit,
                    'hpp_idr' => (float) ($patch['hpp_idr'] ?? $line->hpp_idr ?? 0),
                    'amount' => round($qty * $unit, 2),
                ]);
            } elseif ($action === 'remove_item') {
                $lineId = $arguments['line_id'] ?? null;
                $deleted = $lineId ? ClientInvoiceLine::where('invoice_id', $invoice->id)->where('id', $lineId)->delete() : 0;
                if ($deleted === 0) {
                    return ['success' => false, 'error' => "Baris item '{$lineId}' tidak ditemukan pada invoice {$invoice->invoice_no}."];
                }
            }

            $this->recalculateTotalsForMcp($invoice->fresh('lines.costItem'), $actorId);
            $updated = $invoice->fresh('lines');

            return [
                'success' => true,
                'message' => "Item invoice {$updated->invoice_no} berhasil diperbarui.",
                'invoice_no' => $updated->invoice_no,
                'subtotal_idr' => (float) $updated->subtotal_idr,
                'ppn_jasa_idr' => (float) $updated->ppn_jasa_idr,
                'total_tagihan_idr' => (float) $updated->total_tagihan_idr,
                'lines_count' => $updated->lines->count(),
            ];
        }

        return ['success' => false, 'error' => "Aksi '{$action}' tidak dikenal."];
    }

    protected function inferBucket(string $description): string
    {
        $upper = strtoupper($description);
        if (str_contains($upper, 'TRUCK') || str_contains($upper, 'TRAILER') || str_contains($upper, 'ANGKUTAN')) {
            return 'TRUCKING';
        }
        if (
            str_contains($upper, 'PELAYARAN')
            || str_contains($upper, 'TERMINAL')
            || str_contains($upper, 'THC')
            || str_contains($upper, 'LOLO')
            || preg_match('/\bDO\b/', $upper)
        ) {
            return 'PELAYARAN';
        }

        return 'JASA_PPJK';
    }

    protected function recalculateTotalsForMcp(ClientInvoice $invoice, mixed $actorId): void
    {
        $talangan = 0.0;
        $pelayaran = 0.0;
        $trucking = 0.0;
        $jasaPpjk = 0.0;
        $hpp = (float) $invoice->lines->sum('hpp_idr');

        foreach ($invoice->lines as $line) {
            $amt = (float) $line->amount;
            if (strtoupper((string) $line->line_kind) === 'REMBES' || $invoice->isRembes()) {
                $talangan += $amt;
                continue;
            }
            $bucket = $this->inferBucket((string) $line->description);
            if ($bucket === 'PELAYARAN') {
                $pelayaran += $amt;
            } elseif ($bucket === 'TRUCKING') {
                $trucking += $amt;
            } else {
                $jasaPpjk += $amt;
            }
        }

        $dppJasa = $invoice->isRembes() ? 0.0 : ($pelayaran + $jasaPpjk + $trucking);
        $ppnRate = $invoice->isRembes() ? 0.0 : (float) ($invoice->ppn_rate_pct ?: SystemSetting::get('finance_ppn_jasa_rate_pct', 1.1));
        $pphRate = $invoice->isRembes() ? 0.0 : (float) ($invoice->pph_rate_pct ?? 0);

        $ppnAmount = $dppJasa > 0 ? round($dppJasa * ($ppnRate / 100), 2) : 0.0;
        $pphAmount = $dppJasa > 0 && $pphRate > 0 ? round($dppJasa * ($pphRate / 100), 2) : 0.0;
        $subtotal = $talangan + $pelayaran + $jasaPpjk + $trucking;
        $total = $subtotal + $ppnAmount;

        $invoice->update([
            'talangan_pabean_idr' => $talangan,
            'jasa_ppjk_idr' => $jasaPpjk,
            'biaya_pelayaran_idr' => $pelayaran,
            'biaya_trucking_idr' => $trucking,
            'subtotal_idr' => $subtotal,
            'hpp_idr' => $hpp,
            'ppn_jasa_idr' => $ppnAmount,
            'pph_amount_idr' => $pphAmount,
            'total_tagihan_idr' => $total,
            'sisa_tagihan_idr' => max(0, $total - (float) ($invoice->deposit_deducted_idr ?? 0) - (float) ($invoice->paid_amount_idr ?? 0)),
        ]);

        if (ChartOfAccount::where('code', '1-1200')->exists()) {
            $invDate = $invoice->tanggal?->toDateString() ?? now()->toDateString();
            if (AccountingPeriod::isDateLocked($invDate)) {
                throw new \DomainException("Perubahan item ditolak: Tanggal invoice [{$invDate}] berada pada periode akuntansi yang telah DIKUNCI.");
            }
            $existingGl = \App\Models\JournalEntry::where('source_type', 'INVOICE')->where('source_id', $invoice->id)->first();
            if ($existingGl) {
                foreach ($existingGl->lines as $glLine) {
                    $glLine->delete();
                }
                $existingGl->delete();
            }
            if ($total > 0 && !in_array($invoice->status, ['VOID', 'CANCELLED'], true)) {
                app(AccountingService::class)->recordClientInvoiceIssued($invoice->fresh(), $actorId);
            }
        }
    }
}

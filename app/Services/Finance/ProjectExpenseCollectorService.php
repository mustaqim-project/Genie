<?php

declare(strict_types=1);

namespace App\Services\Finance;

use App\Models\ClientInvoice;
use App\Models\DoPaymentRequest;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;

class ProjectExpenseCollectorService
{
    /**
     * Kumpulkan seluruh pengeluaran dari suatu Proyek/Shipment (CEISA Billing, Biaya Lapangan/DO,
     * Pengajuan Pengeluaran Divisi, Pembayaran DO Finance, Tagihan Vendor AP, & Cost Items)
     * beserta penanda apakah item tersebut sudah pernah ditagihkan ke invoice non-VOID.
     *
     * @return array<string, mixed>
     */
    public function collectForShipment(Shipment $shipment): array
    {
        $shipment->loadMissing([
            'client',
            'ceisaDocument',
            'operationCosts',
            'expenseRequests',
            'doPaymentRequests',
            'vendorBills',
            'costItems.account',
            'invoices.lines',
        ]);

        // Index cost_items berdasarkan source_type + source_id untuk mendeteksi tautan cost_item_id
        $costItemLookup = [];
        foreach ($shipment->costItems as $ci) {
            if (!empty($ci->source_type) && !empty($ci->source_id)) {
                $costItemLookup[strtoupper((string) $ci->source_type) . ':' . (string) $ci->source_id] = $ci;
            }
        }

        // Index item yang sudah pernah ditagihkan pada invoice aktif (non-DRAFT/VOID/CANCELLED)
        $billedCostItemIds = [];
        $billedSignatures = [];
        foreach ($shipment->invoices as $inv) {
            if (in_array(strtoupper((string) $inv->status), ['DRAFT', 'VOID', 'CANCELLED'], true)) {
                continue;
            }
            foreach ($inv->lines as $line) {
                if (!empty($line->cost_item_id)) {
                    $billedCostItemIds[(string) $line->cost_item_id] = $inv->invoice_no;
                }
                $sig = $this->makeSignature((string) $line->description, (float) $line->amount);
                $billedSignatures[$sig] = $inv->invoice_no;
            }
        }

        $expenses = [];
        $representedCostItemIds = [];

        $addExpense = function (array $row) use (&$expenses, &$representedCostItemIds, $billedCostItemIds, $billedSignatures): void {
            $amount = round((float) ($row['amount'] ?? 0), 2);
            if ($amount <= 0) {
                return;
            }

            $costItemId = !empty($row['cost_item_id']) ? (string) $row['cost_item_id'] : null;
            if ($costItemId !== null) {
                $representedCostItemIds[$costItemId] = true;
            }

            $sig = $this->makeSignature((string) ($row['description'] ?? ''), $amount);
            $billedBy = $costItemId && isset($billedCostItemIds[$costItemId])
                ? $billedCostItemIds[$costItemId]
                : ($billedSignatures[$sig] ?? null);

            $expenses[] = [
                'uid' => $row['uid'],
                'source_type' => $row['source_type'],
                'source_label' => $row['source_label'],
                'source_id' => $row['source_id'],
                'cost_item_id' => $costItemId,
                'ref_no' => $row['ref_no'] ?? null,
                'category' => $row['category'],
                'description' => $row['description'],
                'line_kind' => $row['line_kind'],
                'cost_bucket' => $row['cost_bucket'],
                'qty' => 1,
                'unit' => $row['unit'] ?? 'Shipment',
                'unit_price_idr' => $amount,
                'hpp_idr' => (float) ($row['hpp_idr'] ?? ($row['line_kind'] === 'JASA' ? $amount : 0)),
                'amount' => $amount,
                'status' => $row['status'] ?? 'RECORDED',
                'date' => $row['date'] ?? null,
                'already_billed' => $billedBy !== null,
                'billed_invoice_no' => $billedBy,
            ];
        };

        // 1. Billing Pabean CEISA 4.0 (MPN G3)
        if ($shipment->ceisaDocument && (float) ($shipment->ceisaDocument->total_billing ?? 0) > 0) {
            $ceisa = $shipment->ceisaDocument;
            $linkedCi = $costItemLookup['CEISA_DOCUMENT:' . $ceisa->id] ?? null;
            $kodeBilling = $ceisa->kode_billing ? "Kode Billing {$ceisa->kode_billing}" : "No. Aju {$ceisa->nomor_aju}";
            $addExpense([
                'uid' => 'ceisa_' . $ceisa->id,
                'source_type' => 'CEISA_BILLING',
                'source_label' => 'Billing Pabean CEISA',
                'source_id' => $ceisa->id,
                'cost_item_id' => $linkedCi?->id,
                'ref_no' => $ceisa->kode_billing ?: $ceisa->nomor_aju,
                'category' => 'REIMBURSABLE_CUSTOMS',
                'description' => "Talangan Pabean / Pajak Impor ({$kodeBilling})",
                'line_kind' => 'REMBES',
                'cost_bucket' => 'REMBES',
                'hpp_idr' => 0,
                'amount' => (float) $ceisa->total_billing,
                'status' => (string) ($ceisa->status_billing ?: $ceisa->status ?: 'BILLING'),
                'date' => $ceisa->updated_at?->toDateString(),
            ]);
        }

        // 2. Biaya Operasional Lapangan / DO / Trucking
        $activeExpNos = $shipment->expenseRequests
            ->filter(fn ($er) => strtoupper((string) $er->status) !== 'REJECTED')
            ->pluck('request_no')
            ->filter()
            ->all();

        foreach ($shipment->operationCosts as $oc) {
            $cat = strtoupper((string) $oc->cost_category);
            if ($cat === 'REFUND' || $oc->isGeneratedFromExpenseNos($activeExpNos)) {
                continue;
            }
            $linkedCi = $costItemLookup['OPERATION_COST:' . $oc->id] ?? null;
            $catLabel = ShipmentOperationCost::CATEGORIES[$cat] ?? $cat;
            $descParts = array_filter([
                $catLabel,
                $oc->vendor_name ? "- {$oc->vendor_name}" : null,
                $oc->invoice_number ? "(Ref: {$oc->invoice_number})" : null,
            ]);
            $isTrucking = $cat === 'TRUCKING';
            $isPelayaran = in_array($cat, ['DO', 'EXTEND_DO_1', 'EXTEND_DO_2', 'EXTEND_DO_3', 'STG', 'LOLO'], true);
            $isRembes = in_array($cat, ['DO', 'EXTEND_DO_1', 'EXTEND_DO_2', 'EXTEND_DO_3', 'BHDL', 'STG', 'TKC', 'LOLO'], true);

            $addExpense([
                'uid' => 'opcost_' . $oc->id,
                'source_type' => 'OPERATION_COST',
                'source_label' => 'Biaya Operasional',
                'source_id' => $oc->id,
                'cost_item_id' => $linkedCi?->id,
                'ref_no' => $oc->invoice_number,
                'category' => $cat,
                'description' => implode(' ', $descParts),
                'line_kind' => $isRembes ? 'REMBES' : 'JASA',
                'cost_bucket' => $isTrucking ? 'TRUCKING' : ($isPelayaran ? 'PELAYARAN' : ($isRembes ? 'REMBES' : 'JASA_PPJK')),
                'amount' => (float) $oc->amount,
                'status' => (string) ($oc->status ?? 'RECORDED'),
                'date' => $oc->cost_date?->toDateString() ?? $oc->created_at?->toDateString(),
            ]);
        }

        // 3. Pengajuan Pengeluaran Project (ExpenseRequest)
        foreach ($shipment->expenseRequests as $er) {
            if (strtoupper((string) $er->status) === 'REJECTED') {
                continue;
            }
            $linkedCi = $costItemLookup['EXPENSE_REQUEST:' . $er->id] ?? null;
            $catUpper = strtoupper((string) $er->category);
            $isJasa = str_contains($catUpper, 'JASA') || str_contains($catUpper, 'TRUCK');
            $bucket = str_contains($catUpper, 'TRUCK')
                ? 'TRUCKING'
                : (str_contains($catUpper, 'PELAYARAN') || str_contains($catUpper, 'DO') || str_contains($catUpper, 'LOLO') ? 'PELAYARAN' : ($isJasa ? 'JASA_PPJK' : 'REMBES'));

            $desc = trim((string) ($er->description ?: $er->category));
            if (!empty($er->request_no)) {
                $desc .= " ({$er->request_no})";
            }

            $addExpense([
                'uid' => 'expreq_' . $er->id,
                'source_type' => 'EXPENSE_REQUEST',
                'source_label' => 'Pengajuan Pengeluaran',
                'source_id' => $er->id,
                'cost_item_id' => $linkedCi?->id,
                'ref_no' => $er->request_no,
                'category' => (string) ($er->category ?? 'EXPENSE'),
                'description' => $desc,
                'line_kind' => $isJasa ? 'JASA' : 'REMBES',
                'cost_bucket' => $bucket,
                'amount' => (float) $er->amount_idr,
                'status' => (string) ($er->status ?? 'PENDING'),
                'date' => $er->created_at?->toDateString(),
            ]);
        }

        // 4. Pembayaran DO Pelayaran (DoPaymentRequest) oleh Finance
        foreach ($shipment->doPaymentRequests as $dp) {
            if (strtoupper((string) $dp->status) === 'REJECTED') {
                continue;
            }
            if ((string) $dp->payment_option !== DoPaymentRequest::OPTION_FINANCE_PAY) {
                continue;
            }
            $linkedCi = $costItemLookup['DO_PAYMENT:' . $dp->id] ?? null;
            $vendor = trim((string) ($dp->vendor_name ?: 'Pelayaran'));
            $addExpense([
                'uid' => 'dopay_' . $dp->id,
                'source_type' => 'DO_PAYMENT',
                'source_label' => 'Pembayaran DO',
                'source_id' => $dp->id,
                'cost_item_id' => $linkedCi?->id,
                'ref_no' => $dp->request_no,
                'category' => 'PELAYARAN_DO',
                'description' => "Penebusan DO {$vendor} ({$dp->request_no})",
                'line_kind' => 'REMBES',
                'cost_bucket' => 'PELAYARAN',
                'amount' => (float) $dp->amount_idr,
                'status' => (string) ($dp->status ?? 'PENDING'),
                'date' => $dp->created_at?->toDateString(),
            ]);
        }

        // 5. Tagihan Vendor AP Project (VendorBill)
        foreach ($shipment->vendorBills as $vb) {
            if (strtoupper((string) $vb->status) === 'REJECTED') {
                continue;
            }
            $linkedCi = $costItemLookup['VENDOR_BILL:' . $vb->id] ?? null;
            $vType = strtoupper((string) $vb->vendor_type);
            $isRembes = in_array($vType, ['CUSTOMS', 'TPS', 'SHIPPING_LINE'], true);
            $bucket = $vType === 'TRUCKING'
                ? 'TRUCKING'
                : ($vType === 'SHIPPING_LINE' ? 'PELAYARAN' : ($isRembes ? 'REMBES' : 'JASA_PPJK'));

            $addExpense([
                'uid' => 'vbill_' . $vb->id,
                'source_type' => 'VENDOR_BILL',
                'source_label' => 'Tagihan Vendor (AP)',
                'source_id' => $vb->id,
                'cost_item_id' => $linkedCi?->id,
                'ref_no' => $vb->ref_no,
                'category' => $vType,
                'description' => $vb->vendor_type_label . ($vb->ref_no ? " (Ref: {$vb->ref_no})" : ''),
                'line_kind' => $isRembes ? 'REMBES' : 'JASA',
                'cost_bucket' => $bucket,
                'amount' => (float) $vb->amount,
                'status' => (string) ($vb->status ?? 'PENDING'),
                'date' => $vb->due_date?->toDateString() ?? $vb->created_at?->toDateString(),
            ]);
        }

        // 6. Cost Items tersisa yang belum terwakili oleh sumber di atas
        foreach ($shipment->costItems as $ci) {
            if (isset($representedCostItemIds[(string) $ci->id])) {
                continue;
            }
            $cat = strtoupper((string) ($ci->category ?? 'HANDLING'));
            $isRembes = $cat === 'REIMBURSABLE_CUSTOMS';
            $bucket = match ($cat) {
                'REIMBURSABLE_CUSTOMS' => 'REMBES',
                'FREIGHT' => 'PELAYARAN',
                'TRUCKING' => 'TRUCKING',
                default => 'JASA_PPJK',
            };
            $accLabel = $ci->account?->name ? " - {$ci->account->name}" : '';

            $addExpense([
                'uid' => 'costitem_' . $ci->id,
                'source_type' => 'COST_ITEM',
                'source_label' => 'Komponen Biaya Project',
                'source_id' => $ci->id,
                'cost_item_id' => $ci->id,
                'ref_no' => null,
                'category' => $cat,
                'description' => "Biaya {$cat}{$accLabel}",
                'line_kind' => $isRembes ? 'REMBES' : 'JASA',
                'cost_bucket' => $bucket,
                'amount' => (float) $ci->amount,
                'status' => 'RECORDED',
                'date' => $ci->created_at?->toDateString(),
            ]);
        }

        $unbilledCount = collect($expenses)->where('already_billed', false)->count();
        $totalAmount = round((float) collect($expenses)->sum('amount'), 2);
        $totalRembes = round((float) collect($expenses)->where('line_kind', 'REMBES')->sum('amount'), 2);
        $totalJasa = round((float) collect($expenses)->where('line_kind', 'JASA')->sum('amount'), 2);
        $existingPrimary = ClientInvoice::findActivePrimaryForShipment($shipment->id);

        return [
            'shipment' => [
                'id' => $shipment->id,
                'project_no' => $shipment->project_no,
                'nomor_bl_awb' => $shipment->nomor_bl_awb,
                'jenis_layanan' => $shipment->jenis_layanan,
                'client_id' => $shipment->client_id,
                'client_name' => $shipment->client?->name,
                'doc_review_blocked' => $shipment->requiresDocReviewApprovalBlocking(),
                'doc_review_message' => $shipment->requiresDocReviewApprovalBlocking()
                    ? 'Draft PIB/PEB proyek ' . $shipment->project_no . ' wajib disetujui (Approve) terlebih dahulu sebelum menerbitkan invoice.'
                    : null,
                'existing_invoice' => $existingPrimary ? [
                    'id' => $existingPrimary->id,
                    'invoice_no' => $existingPrimary->invoice_no,
                    'status' => $existingPrimary->status,
                    'is_editable' => $existingPrimary->isEditableBeforePayment(),
                    'edit_url' => route('finance.invoices.edit', $existingPrimary->id),
                    'show_url' => route('finance.invoices.show', $existingPrimary->id),
                ] : null,
            ],
            'summary' => [
                'total_count' => count($expenses),
                'unbilled_count' => $unbilledCount,
                'already_billed_count' => count($expenses) - $unbilledCount,
                'total_amount_idr' => $totalAmount,
                'total_rembes_idr' => $totalRembes,
                'total_jasa_idr' => $totalJasa,
            ],
            'expenses' => $expenses,
        ];
    }

    protected function makeSignature(string $description, float $amount): string
    {
        $norm = preg_replace('/\s+/', ' ', mb_strtolower(trim($description), 'UTF-8'));
        return $norm . '|' . number_format(round($amount, 2), 2, '.', '');
    }
}

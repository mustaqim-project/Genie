<?php

declare(strict_types=1);

namespace App\Domain\Mcp\Tools;

use App\Models\ClientInvoice;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\VendorBill;

class AccountingGetProfitLossTool implements McpToolInterface
{
    public function getName(): string
    {
        return 'accounting_get_profit_loss';
    }

    public function getDescription(): string
    {
        return 'Menghitung laporan Laba Rugi (P&L) komprehensif atau margin keuntungan kotor Job Costing per nomor pengapalan (Pendapatan Jasa Freight/PPJK dikurangi Biaya Vendor Pelayaran, TPS, dan Trucking).';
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
                'shipment_id' => [
                    'type' => 'string',
                    'description' => 'UUID atau nomor proyek pengapalan untuk analisis margin job costing spesifik.',
                ],
                'period' => [
                    'type' => 'string',
                    'enum' => ['this_month', 'last_month', 'this_year', 'all_time'],
                    'description' => 'Periode analisis keuangan.',
                ],
            ],
            'required' => [],
        ];
    }

    public function execute(array $arguments = []): array
    {
        $shipmentId = $arguments['shipment_id'] ?? null;

        if ($shipmentId) {
            $shipment = Shipment::where('id', $shipmentId)->orWhere('project_no', $shipmentId)->first();
            if (!$shipment) {
                return ['success' => false, 'error' => "Shipment '{$shipmentId}' tidak ditemukan."];
            }

            $invoices = ClientInvoice::where('shipment_id', $shipment->id)
                ->where('status', '!=', 'VOID')
                ->get();
            $bills = VendorBill::where('shipment_id', $shipment->id)
                ->whereIn('status', ['APPROVED', 'PAID'])
                ->get();
            $opCosts = ShipmentOperationCost::where('shipment_id', $shipment->id)
                ->where('cost_category', '!=', 'REFUND')
                ->get();

            $revenueJasa = (float) $invoices->sum('jasa_ppjk_idr');
            $revenueTrucking = (float) $invoices->sum('biaya_trucking_idr');
            $revenuePelayaran = (float) $invoices->sum('biaya_pelayaran_idr');
            $totalRevenue = $revenueJasa + $revenueTrucking + $revenuePelayaran;

            $totalVendorCost = (float) $bills->sum('amount');
            $totalOpCost = (float) $opCosts->sum('amount');
            $totalDoCost = (float) ($shipment->biaya_tebus_do_idr ?? 0);
            $totalCost = $totalVendorCost + $totalOpCost + $totalDoCost;
            $grossProfit = $totalRevenue - $totalCost;
            $marginPct = $totalRevenue > 0 ? round(($grossProfit / $totalRevenue) * 100, 2) : 0;

            return [
                'success' => true,
                'type' => 'JOB_COSTING_MARGIN',
                'shipment_no' => $shipment->project_no,
                'client_name' => $shipment->client?->name,
                'revenue_breakdown' => [
                    'jasa_ppjk_idr' => $revenueJasa,
                    'biaya_trucking_idr' => $revenueTrucking,
                    'biaya_pelayaran_idr' => $revenuePelayaran,
                    'total_revenue_idr' => $totalRevenue,
                ],
                'cost_breakdown' => [
                    'total_vendor_bills_idr' => $totalVendorCost,
                    'total_operation_costs_idr' => $totalOpCost,
                    'biaya_tebus_do_idr' => $totalDoCost,
                    'total_cost_idr' => $totalCost,
                    'bills_count' => $bills->count(),
                    'operation_costs_count' => $opCosts->count(),
                ],
                'profitability' => [
                    'gross_profit_idr' => $grossProfit,
                    'profit_margin_percent' => $marginPct,
                ],
            ];
        }

        // Global P&L Summary (real DB aggregation, zero hardcoded dummy fallback totals)
        $invoices = ClientInvoice::where('status', '!=', 'VOID')->get();
        $bills = VendorBill::whereIn('status', ['APPROVED', 'PAID'])->get();
        $opCosts = ShipmentOperationCost::where('cost_category', '!=', 'REFUND')->get();

        $pendapatanJasa = (float) $invoices->sum('jasa_ppjk_idr');
        $pendapatanTrucking = (float) $invoices->sum('biaya_trucking_idr');
        $pendapatanPelayaran = (float) $invoices->sum('biaya_pelayaran_idr');
        $totalPendapatan = $pendapatanJasa + $pendapatanTrucking + $pendapatanPelayaran;

        $bebanPokokVendor = (float) $bills->sum('amount');
        $bebanOperasionalLapangan = (float) $opCosts->sum('amount');
        $totalBebanPokok = $bebanPokokVendor + $bebanOperasionalLapangan;
        $labaKotor = $totalPendapatan - $totalBebanPokok;

        return [
            'success' => true,
            'type' => 'COMPANY_PROFIT_AND_LOSS',
            'periode' => $arguments['period'] ?? 'this_month',
            'pendapatan' => [
                'jasa_ppjk_idr' => $pendapatanJasa,
                'freight_and_trucking_idr' => $pendapatanTrucking + $pendapatanPelayaran,
                'total_pendapatan_idr' => $totalPendapatan,
            ],
            'beban_pokok_pendapatan' => [
                'vendor_pelayaran_tps_trucking_idr' => $bebanPokokVendor,
                'biaya_operasional_lapangan_idr' => $bebanOperasionalLapangan,
                'total_beban_pokok_idr' => $totalBebanPokok,
            ],
            'laba_kotor_idr' => $labaKotor,
        ];
    }
}

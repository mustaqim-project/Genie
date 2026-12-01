<?php

namespace App\Services\Crm;

use App\Models\Client;
use App\Models\Quotation;
use App\Models\SalesOrder;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

class EnterpriseCrmService
{
    /**
     * Analitik Pipeline Penjualan & Konversi Quotation -> Sales Order (Single-Query Aggregates).
     */
    public function getPipelineAnalytics(): array
    {
        $quoAgg = DB::table('quotations')
            ->whereNull('deleted_at')
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status = 'DRAFT' THEN 1 ELSE 0 END) as draft,
                SUM(CASE WHEN status = 'SENT' THEN 1 ELSE 0 END) as sent,
                SUM(CASE WHEN status = 'ACCEPTED' THEN 1 ELSE 0 END) as accepted,
                SUM(CASE WHEN status = 'REJECTED' THEN 1 ELSE 0 END) as rejected,
                COALESCE(SUM(CASE WHEN status IN ('SENT', 'ACCEPTED') THEN total_idr ELSE 0 END), 0) as pipeline_value_idr
            ")
            ->first();

        $soAgg = DB::table('sales_orders')
            ->whereNull('deleted_at')
            ->selectRaw("
                COUNT(*) as total,
                SUM(CASE WHEN status IN ('CONFIRMED', 'CONVERTED_TO_SHIPMENT') THEN 1 ELSE 0 END) as confirmed,
                COALESCE(SUM(CASE WHEN status IN ('CONFIRMED', 'CONVERTED_TO_SHIPMENT') THEN total_amount_idr ELSE 0 END), 0) as confirmed_value_idr
            ")
            ->first();

        $totalQuo = (int) ($quoAgg->total ?? 0);
        $acceptedQuo = (int) ($quoAgg->accepted ?? 0);
        $winRate = $totalQuo > 0 ? round(($acceptedQuo / $totalQuo) * 100, 1) : 0.0;

        $expiringSkCount = Client::where('is_active', true)
            ->where(function ($q) {
                $q->whereNull('surat_kuasa_expired_at')
                    ->orWhere('surat_kuasa_expired_at', '<=', now()->addDays(30)->toDateString());
            })
            ->count();

        return [
            'quotations_total' => $totalQuo,
            'quotations_draft' => (int) ($quoAgg->draft ?? 0),
            'quotations_sent' => (int) ($quoAgg->sent ?? 0),
            'quotations_accepted' => $acceptedQuo,
            'quotations_rejected' => (int) ($quoAgg->rejected ?? 0),
            'pipeline_value_idr' => (float) ($quoAgg->pipeline_value_idr ?? 0),
            'sales_orders_total' => (int) ($soAgg->total ?? 0),
            'sales_orders_confirmed' => (int) ($soAgg->confirmed ?? 0),
            'confirmed_value_idr' => (float) ($soAgg->confirmed_value_idr ?? 0),
            'win_rate_pct' => $winRate,
            'expiring_sk_count' => $expiringSkCount,
        ];
    }

    /**
     * Top Clients berdasarkan Customer Lifetime Value (CLV) dari Invoice non-VOID.
     */
    public function getTopClientsByClv(int $limit = 8): Collection
    {
        return Client::withCount(['shipments', 'quotations', 'invoices'])
            ->withSum(['invoices as clv_idr' => fn ($q) => $q->where('status', '!=', 'VOID')], 'total_tagihan_idr')
            ->orderByDesc('clv_idr')
            ->take($limit)
            ->get();
    }
}

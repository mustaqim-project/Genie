<?php

namespace App\Http\Controllers;

use App\Models\CashBankAccount;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\Quotation;
use App\Models\Shipment;
use App\Models\ShipmentOperationCost;
use App\Models\VendorBill;
use App\Services\Security\CsvSanitizer;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Symfony\Component\HttpFoundation\StreamedResponse;

class DivisionReportController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:report.view|dashboard.financial|finance.view|accounting.view', only: ['index']),
            new Middleware('permission:report.export|report.view|dashboard.financial|finance.view|accounting.view', only: ['export']),
            new Middleware('permission:report.view|dashboard.financial|finance.view|accounting.view|document.view|do.view', only: ['workflowKpi']),
            new Middleware('permission:report.export|report.view|dashboard.financial|finance.view|accounting.view|document.view|do.view', only: ['exportWorkflowKpi']),
        ];
    }
    /**
     * Dashboard Ikhtisar Reporting 4 Divisi
     */
    public function index(Request $request)
    {
        $dateFrom = $request->query('start_date') ?: $request->query('date_from');
        $dateTo = $request->query('end_date') ?: $request->query('date_to');

        $applyDateFilter = function ($query, string $column = 'created_at') use ($dateFrom, $dateTo) {
            return $query
                ->when($dateFrom, fn ($q) => $q->whereDate($column, '>=', $dateFrom))
                ->when($dateTo, fn ($q) => $q->whereDate($column, '<=', $dateTo));
        };

        // 1. Marketing Metrics
        $quotationBase = $applyDateFilter(Quotation::query());
        $totalQuotations = (clone $quotationBase)->count();
        $approvedQuotations = (clone $quotationBase)
            ->whereIn('status', ['APPROVED', 'ACCEPTED', 'CONVERTED_TO_INVOICE', 'CONVERTED_TO_SO'])
            ->count();
        $marketingWinRate = $totalQuotations > 0 ? round(($approvedQuotations / $totalQuotations) * 100, 1) : 0;
        $totalPipelineValue = (float) (clone $quotationBase)
            ->whereIn('status', ['DRAFT', 'SENT'])
            ->sum('total_idr');

        // 2. Document Metrics
        $shipmentBase = $applyDateFilter(Shipment::query());
        $totalShipments = (clone $shipmentBase)->count();
        $sppbCount = (clone $shipmentBase)->where(function ($q) {
            $q->whereIn('status_tahap', ['COMPLETED', 'SPPB_RELEASED', 'TRAFFIC_SPPB'])
                ->orWhere('sppb_received', true);
        })->count();
        $jalurHijauCount = (clone $shipmentBase)->where('customs_channel', 'HIJAU')->count();
        $jalurMerahCount = (clone $shipmentBase)->where('customs_channel', 'MERAH')->count();

        // 3. Traffic Metrics
        $activeDeliveries = (clone $shipmentBase)
            ->whereIn('status_tahap', [
                'DO_RELEASED',
                'TRUCKING',
                'GATE_OUT',
                'TRAFFIC_GATE_OUT',
                'IN_TRANSIT',
                'DELIVERED',
                'DELIVERED_POD',
            ])->count();
        $completedPod = (clone $shipmentBase)->where(function ($q) {
            $q->whereNotNull('pod_signed_at')
                ->orWhereIn('status_tahap', ['DELIVERED', 'DELIVERED_POD', 'INVOICED_P19', 'COMPLETED']);
        })->count();

        // 4. Finance & P&L Summary Metrics (Single Aggregate Queries, Anti-N+1)
        $invoiceBase = $applyDateFilter(ClientInvoice::query());
        $totalAr = (float) (clone $invoiceBase)
            ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED'])
            ->selectRaw('COALESCE(SUM(COALESCE(sisa_tagihan_idr, total_tagihan_idr, 0)), 0) as total_ar')
            ->value('total_ar');
        $totalPaid = (float) (clone $invoiceBase)->where('status', 'PAID')->sum('total_tagihan_idr');
        $cashBalance = (float) CashBankAccount::withSum('transactions as transactions_sum', 'amount')
            ->get()
            ->sum(fn ($acc) => (float) $acc->current_balance);

        $totalRevenue = (float) (clone $invoiceBase)
            ->where('status', '!=', 'VOID')
            ->sum('total_tagihan_idr');
        $opCostSum = (float) $applyDateFilter(ShipmentOperationCost::query())->sum('amount');
        $vendorBillSum = (float) $applyDateFilter(
            VendorBill::query()->whereIn('status', ['APPROVED', 'PAID'])
        )->sum('amount');
        $totalOperationalCost = $opCostSum + $vendorBillSum;
        $totalGrossProfit = $totalRevenue - $totalOperationalCost;

        return view('reports.division_index', compact(
            'totalQuotations',
            'approvedQuotations',
            'marketingWinRate',
            'totalPipelineValue',
            'totalShipments',
            'sppbCount',
            'jalurHijauCount',
            'jalurMerahCount',
            'activeDeliveries',
            'completedPod',
            'totalAr',
            'totalPaid',
            'cashBalance',
            'totalRevenue',
            'totalOperationalCost',
            'totalGrossProfit',
            'dateFrom',
            'dateTo'
        ));
    }

    /**
     * Export data operasional per divisi ke file spreadsheet (.xlsx / CSV with UTF-8 BOM)
     */
    public function export(Request $request): StreamedResponse
    {
        $division = strtolower((string) $request->query('division', 'marketing'));
        $dateFrom = $request->query('date_from') ?: $request->query('start_date');
        $dateTo = $request->query('date_to') ?: $request->query('end_date');

        $filename = CsvSanitizer::sanitizeFilename("Laporan_Divisi_{$division}_" . date('Ymd_His') . ".csv", 'Laporan_Divisi.csv');

        return response()->streamDownload(function () use ($division, $dateFrom, $dateTo) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF"); // UTF-8 BOM for Excel

            switch ($division) {
                case 'marketing':
                    fputcsv($handle, [
                        'Nomor Quotation',
                        'Nama Klien / Prospek',
                        'Layanan / Service',
                        'Rute (Origin -> Destination)',
                        'Status Penawaran',
                        'Total Nilai Penawaran (IDR)',
                        'Tanggal Penawaran',
                        'Berlaku Hingga',
                        'Telah Dikonversi ke Invoice',
                    ]);

                    $quotations = Quotation::with('client')->latest();
                    if ($dateFrom) {
                        $quotations->whereDate('created_at', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $quotations->whereDate('created_at', '<=', $dateTo);
                    }

                    $quotationRows = $quotations->get();
                    $invoicedQuoteIds = ClientInvoice::whereIn('quotation_id', $quotationRows->pluck('id'))
                        ->where('status', '!=', 'VOID')
                        ->pluck('quotation_id')
                        ->flip();

                    foreach ($quotationRows as $q) {
                        fputcsv($handle, CsvSanitizer::escapeRow([
                            $q->quotation_no ?? $q->quotation_number ?? '-',
                            $q->client->name ?? $q->client->nama_perusahaan ?? '-',
                            $q->service_type ?? 'Clearance',
                            ($q->pelabuhan_asal ?? $q->origin ?? '-') . ' -> ' . ($q->pelabuhan_tujuan ?? $q->destination ?? '-'),
                            $q->status ?? 'DRAFT',
                            number_format((float) ($q->total_idr ?? $q->total_amount ?? 0), 2, '.', ''),
                            $q->tanggal ? date('Y-m-d', strtotime((string) $q->tanggal)) : ($q->created_at ? $q->created_at->format('Y-m-d') : '-'),
                            $q->valid_until ? date('Y-m-d', strtotime((string) $q->valid_until)) : '-',
                            $invoicedQuoteIds->has($q->id) ? 'YA' : 'BELUM',
                        ]));
                    }
                    break;

                case 'document':
                    fputcsv($handle, [
                        'No. Job Order',
                        'Klien / Importir / Eksportir',
                        'Jenis Dokumen (PIB/PEB)',
                        'Nomor Aju Pabean',
                        'Nomor Pendaftaran Pabean',
                        'Jalur Pabean (Hijau/Kuning/Merah)',
                        'Nomor B/L atau AWB',
                        'Pelabuhan Bongkar/Muat',
                        'Total Bea & Pajak (IDR)',
                        'Tanggal SPPB / Selesai',
                        'Status Dokumen',
                    ]);

                    $shipments = Shipment::with(['client', 'ceisaDocument'])->latest();
                    if ($dateFrom) {
                        $shipments->whereDate('created_at', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $shipments->whereDate('created_at', '<=', $dateTo);
                    }

                    foreach ($shipments->get() as $s) {
                        $ceisaDoc = $s->ceisaDocument;
                        $sppbDate = $ceisaDoc?->tanggal_sppb_npe
                            ? $ceisaDoc->tanggal_sppb_npe->format('Y-m-d')
                            : ($s->sppb_received_at ? $s->sppb_received_at->format('Y-m-d') : '-');

                        fputcsv($handle, CsvSanitizer::escapeRow([
                            $s->project_no ?? '-',
                            $s->client->name ?? $s->client->nama_perusahaan ?? '-',
                            $s->type ?? ($s->jenis_layanan === 'EKSPORT_BC30' ? 'EXPORT' : 'IMPORT'),
                            $ceisaDoc?->nomor_aju ?? $s->nomor_aju ?? '-',
                            $ceisaDoc?->nomor_daftar ?? $s->nomor_daftar ?? '-',
                            $s->customs_channel ?? $ceisaDoc?->jalur ?? 'DRAFT',
                            $s->nomor_bl_awb ?? $s->bl_number ?? '-',
                            $s->pelabuhan_bongkar ?? $s->port_of_discharge ?? '-',
                            number_format((float) ($ceisaDoc?->total_billing ?? $s->total_nilai_idr ?? 0), 2, '.', ''),
                            $sppbDate,
                            $s->status_tahap ?? $s->status ?? '-',
                        ]));
                    }
                    break;

                case 'traffic':
                    fputcsv($handle, [
                        'No. Job Order',
                        'Klien',
                        'Sarana Pengangkut (Kapal/Pesawat)',
                        'Voyage / Flight No',
                        'Nomor Kontainer / AWB',
                        'Truk / Vendor Ekspedisi',
                        'Nomor Polisi Truk',
                        'Driver & No. Kontak',
                        'Estimasi Tiba (ETA)',
                        'Aktual Tiba (ATA / Sandar)',
                        'Tanggal Gate Out Pelabuhan',
                        'Tanggal Terima Gudang (POD)',
                        'Template Surat Jalan',
                        'Status Pengiriman',
                    ]);

                    $trafficShipments = Shipment::with('client')->latest();
                    if ($dateFrom) {
                        $trafficShipments->whereDate('created_at', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $trafficShipments->whereDate('created_at', '<=', $dateTo);
                    }

                    foreach ($trafficShipments->get() as $ts) {
                        fputcsv($handle, CsvSanitizer::escapeRow([
                            $ts->project_no ?? '-',
                            $ts->client->name ?? $ts->client->nama_perusahaan ?? '-',
                            $ts->nama_kapal ?? $ts->vessel_name ?? '-',
                            $ts->voyage_no ?? $ts->voyage_number ?? '-',
                            $ts->nomor_kontainer ?? $ts->nomor_bl_awb ?? '-',
                            $ts->trucking_vendor_name ?? 'Armada Internal',
                            $ts->truck_plate_number ?? '-',
                            $ts->driver_name ?? '-',
                            $ts->eta_date ? $ts->eta_date->format('Y-m-d H:i') : '-',
                            $ts->actual_arrival_date ? $ts->actual_arrival_date->format('Y-m-d H:i') : '-',
                            $ts->gate_out_at ? $ts->gate_out_at->format('Y-m-d H:i') : '-',
                            $ts->pod_signed_at ? $ts->pod_signed_at->format('Y-m-d H:i') : '-',
                            strtoupper((string) ($ts->surat_jalan_template ?? 'FCL')),
                            $ts->status_tahap ?? $ts->status ?? '-',
                        ]));
                    }
                    break;

                case 'finance':
                    fputcsv($handle, [
                        'Nomor Invoice',
                        'Perusahaan Klien',
                        'No. Job Order',
                        'Tanggal Terbit',
                        'Jatuh Tempo (Due Date)',
                        'Total Nilai Tagihan (IDR)',
                        'Potongan Saldo Deposit (IDR)',
                        'Sisa Piutang Berjalan (IDR)',
                        'Status Pelunasan',
                        'Kategori Aging Piutang',
                    ]);

                    $invoices = ClientInvoice::with(['client', 'shipment'])->latest();
                    if ($dateFrom) {
                        $invoices->whereDate('created_at', '>=', $dateFrom);
                    }
                    if ($dateTo) {
                        $invoices->whereDate('created_at', '<=', $dateTo);
                    }

                    foreach ($invoices->get() as $inv) {
                        $dueTimestamp = $inv->jatuh_tempo
                            ? $inv->jatuh_tempo->getTimestamp()
                            : ($inv->due_date ? strtotime((string) $inv->due_date) : time());
                        $daysOverdue = floor((time() - $dueTimestamp) / (60 * 60 * 24));
                        $aging = 'Lancar (Current)';
                        if ($inv->status !== 'PAID') {
                            if ($daysOverdue > 90) {
                                $aging = '> 90 Hari (Macet)';
                            } elseif ($daysOverdue > 60) {
                                $aging = '61 - 90 Hari';
                            } elseif ($daysOverdue > 30) {
                                $aging = '31 - 60 Hari';
                            } elseif ($daysOverdue > 0) {
                                $aging = '1 - 30 Hari Overdue';
                            }
                        }

                        fputcsv($handle, CsvSanitizer::escapeRow([
                            $inv->invoice_no ?? $inv->invoice_number ?? '-',
                            $inv->client->name ?? $inv->client->nama_perusahaan ?? '-',
                            $inv->shipment->project_no ?? '-',
                            $inv->created_at ? $inv->created_at->format('Y-m-d') : '-',
                            $inv->jatuh_tempo ? $inv->jatuh_tempo->format('Y-m-d') : ($inv->due_date ?? '-'),
                            number_format((float) ($inv->total_tagihan_idr ?? 0), 2, '.', ''),
                            number_format((float) ($inv->deposit_deducted_idr ?? 0), 2, '.', ''),
                            number_format((float) ($inv->sisa_tagihan_idr ?? $inv->total_tagihan_idr ?? 0), 2, '.', ''),
                            $inv->status ?? 'DRAFT',
                            $aging,
                        ]));
                    }
                    break;
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Laporan & Cockpit KPI Per Step (11 Step Tim Dok Drafter + 9 Step Tim DO + Rekap Per PIC)
     */
    public function workflowKpi(Request $request, \App\Services\Shipment\WorkflowStepKpiService $kpiService)
    {
        [$dateFrom, $dateTo, $track, $trackFilter, $userId, $shipmentId, $selectedShipment] = $this->resolveWorkflowKpiFilters($request, $kpiService);

        $metrics = $kpiService->calculateSummaryMetrics($dateFrom, $dateTo, $trackFilter, $userId, $shipmentId);
        $users = \App\Models\User::where('is_active', true)->orderBy('name')->get(['id', 'name']);
        $shipments = Shipment::orderByDesc('created_at')->limit(60)->get(['id', 'project_no', 'nomor_bl_awb']);

        return view('reports.workflow_kpi_index', [
            'metrics' => $metrics,
            'users' => $users,
            'shipments' => $shipments,
            'dateFrom' => $dateFrom,
            'dateTo' => $dateTo,
            'track' => $track,
            'selectedUserId' => $userId,
            'selectedShipmentId' => $shipmentId,
            'selectedShipment' => $selectedShipment,
        ]);
    }

    /**
     * Export CSV Laporan KPI Per Step
     */
    public function exportWorkflowKpi(Request $request, \App\Services\Shipment\WorkflowStepKpiService $kpiService): StreamedResponse
    {
        [$dateFrom, $dateTo, $track, $trackFilter, $userId, $shipmentId] = $this->resolveWorkflowKpiFilters($request, $kpiService);

        $metrics = $kpiService->calculateSummaryMetrics($dateFrom, $dateTo, $trackFilter, $userId, $shipmentId);
        $filename = 'KPI_Workflow_Per_Step_' . date('Ymd_His') . '.csv';

        return response()->streamDownload(function () use ($metrics, $trackFilter) {
            $handle = fopen('php://output', 'w');
            fputs($handle, "\xEF\xBB\xBF");

            fputcsv($handle, [
                'Track Divisi',
                'No. Step',
                'Kode Step',
                'Nama Langkah',
                'Target SLA (Menit)',
                'Selesai',
                'Berjalan',
                'Menunggu Eksternal',
                'Belum Mulai',
                'On-Time',
                'Terlambat (Late)',
                'On-Time Rate (%)',
                'Rata-Rata Durasi (Menit)',
                'Durasi Maks (Menit)',
                'Total Revisi',
            ]);

            foreach ($metrics['by_track'] as $trk => $rows) {
                if ($trackFilter && $trk !== $trackFilter) {
                    continue;
                }
                foreach ($rows as $row) {
                    fputcsv($handle, CsvSanitizer::escapeRow([
                        $row['track'],
                        $row['step_number'],
                        $row['step_code'],
                        $row['step_title'],
                        $row['target_sla_minutes'],
                        $row['completed'],
                        $row['in_progress'],
                        $row['waiting_external'],
                        $row['pending'],
                        $row['on_time'],
                        $row['late'],
                        $row['on_time_rate'],
                        $row['avg_duration_minutes'],
                        $row['max_duration_minutes'],
                        $row['total_revisions'],
                    ]));
                }
            }

            fclose($handle);
        }, $filename, [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => "attachment; filename=\"{$filename}\"",
        ]);
    }

    /**
     * Ekstrak parameter filter laporan KPI dan pastikan log KPI shipment terinisialisasi.
     *
     * @return array{0: ?string, 1: ?string, 2: string, 3: ?string, 4: ?string, 5: ?string, 6: ?Shipment}
     */
    protected function resolveWorkflowKpiFilters(Request $request, \App\Services\Shipment\WorkflowStepKpiService $kpiService): array
    {
        $dateFrom = $request->query('date_from') ?: $request->query('start_date');
        $dateTo = $request->query('date_to') ?: $request->query('end_date');
        $track = strtoupper((string) $request->query('track', 'ALL'));
        $trackFilter = in_array($track, ['DRAFTER', 'DO'], true) ? $track : null;
        $userId = $request->query('user_id') ?: null;
        $shipmentId = $request->query('shipment_id') ?: null;

        $selectedShipment = null;
        if ($shipmentId) {
            $selectedShipment = Shipment::with('client')->find($shipmentId);
            if ($selectedShipment) {
                $kpiService->ensureInitialized($selectedShipment);
            } else {
                $shipmentId = null;
            }
        }

        return [$dateFrom, $dateTo, $track, $trackFilter, $userId, $shipmentId, $selectedShipment];
    }
}
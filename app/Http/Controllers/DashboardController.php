<?php

namespace App\Http\Controllers;

use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Shipment;
use App\Models\Todo;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class DashboardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:dashboard.view', only: ['index']),
        ];
    }
    public function index()
    {
        $user = auth()->user();
        $isSuper = $user && $user->isSuperAdmin();
        $canViewDocs = $isSuper || ($user && $user->hasPermission('document.view'));
        $canViewFinancial = $isSuper || ($user && $user->hasPermission('dashboard.financial'));
        $canViewShipments = $isSuper || ($user && $user->hasAnyPermission(['document.view', 'do.view', 'traffic.view']));
        $canViewCeisaLogs = $isSuper || ($user && $user->hasAnyPermission(['document.view', 'setting.manage']));

        $totalDoc = $canViewDocs ? CeisaDocument::count() : 0;
        $totalBC20 = $canViewDocs ? CeisaDocument::where('jenis_dokumen', '20')->count() : 0;
        $totalBC30 = $canViewDocs ? CeisaDocument::where('jenis_dokumen', '30')->count() : 0;

        $totalCifIdr = ($canViewFinancial && $canViewDocs) ? CeisaDocument::where('jenis_dokumen', '20')->sum('total_nilai_idr') : null;
        $totalFobIdr = ($canViewFinancial && $canViewDocs) ? CeisaDocument::where('jenis_dokumen', '30')->sum('total_nilai_idr') : null;

        $totalSppb = $canViewDocs ? CeisaDocument::where('status', 'SPPB')->count() : 0;
        $totalNpe = $canViewDocs ? CeisaDocument::where('status', 'NPE')->count() : 0;
        $totalBillingAktif = ($canViewFinancial || $canViewDocs) ? CeisaDocument::where('status_billing', 'UNPAID')->whereNotNull('kode_billing')->count() : 0;

        $totalShipments = $canViewShipments ? Shipment::count() : 0;
        $shipmentsCollecting = $canViewShipments ? Shipment::where('status_tahap', 'DOC_COLLECTING')->count() : 0;
        $shipmentsBilling = $canViewShipments ? Shipment::whereIn('status_tahap', ['CEISA_SUBMITTED', 'BILLING_ISSUED'])->count() : 0;
        $shipmentsDo = $canViewShipments ? Shipment::whereIn('status_tahap', ['DO_PROCESSING', 'DO_RELEASED'])->count() : 0;
        $shipmentsTraffic = $canViewShipments ? Shipment::whereIn('status_tahap', ['ARRIVED', 'INSPECTION_CUSTOMS', 'TRAFFIC_HOLD', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'GATE_OUT'])->count() : 0;

        $recentShipments = $canViewShipments
            ? Shipment::with(['client', 'shippingVendor', 'ceisaDocument'])->latest()->take(6)->get()
            : collect();
        $recentDocuments = $canViewDocs ? CeisaDocument::latest()->take(6)->get() : collect();
        $recentLogs = $canViewCeisaLogs ? CeisaApiLog::latest()->take(6)->get() : collect();

        $todayDailyTodos = Todo::with('checklists')
            ->where('assigned_to_user_id', auth()->id())
            ->where('status', '!=', 'DONE')
            ->where(function ($q) {
                $q->where('category', 'DAILY_BRIEFING')
                  ->orWhereDate('due_date', '<=', now()->toDateString());
            })
            ->orderByDesc('priority')
            ->orderBy('due_date')
            ->take(4)
            ->get();

        $userRoleCode = strtoupper((string) ($user?->roles->first()?->code ?? ''));
        $roleDashboard = $this->buildRoleDashboard($userRoleCode, $user);

        return view('dashboard', compact(
            'totalDoc',
            'totalBC20',
            'totalBC30',
            'totalCifIdr',
            'totalFobIdr',
            'totalSppb',
            'totalNpe',
            'totalBillingAktif',
            'totalShipments',
            'shipmentsCollecting',
            'shipmentsBilling',
            'shipmentsDo',
            'shipmentsTraffic',
            'recentShipments',
            'recentDocuments',
            'recentLogs',
            'todayDailyTodos',
            'roleDashboard'
        ));
    }

    /**
     * Ringkasan KPI & Tautan Aksi Terfokus Berdasarkan Peran (12 Official RBAC Roles).
     */
    private function buildRoleDashboard(string $roleCode, ?\App\Models\User $user = null): array
    {
        return match ($roleCode) {
            'R-OWN', 'R-ADM', 'R-MGR' => [
                'badge' => $roleCode,
                'title' => 'Fokus Eksekutif & Tata Kelola Lintas Divisi',
                'subtitle' => 'Persetujuan tertunda, tagihan jatuh tempo, dan anomali dokumen pengapalan.',
                'cards' => [
                    ['label' => 'Approval Tertunda', 'value' => \App\Models\Approval::where('status', 'PENDING')->count(), 'sub' => 'Unified Approval Center', 'route' => route('approvals.index'), 'tone' => 'amber'],
                    ['label' => 'Discrepancy Terbuka', 'value' => \App\Models\ShipmentDiscrepancy::where('status', 'OPEN')->count(), 'sub' => 'Selisih BL vs PIB/PEB', 'route' => route('core.document.index'), 'tone' => 'rose'],
                    ['label' => 'Invoice Klien Aktif', 'value' => \App\Models\ClientInvoice::whereIn('status', ['ISSUED', 'PARTIAL', 'OVERDUE'])->count(), 'sub' => 'Piutang menunggu pelunasan', 'route' => route('finance.invoices.index'), 'tone' => 'sky'],
                    ['label' => 'Tagihan Vendor (AP)', 'value' => \App\Models\VendorBill::whereIn('status', ['PENDING', 'APPROVED'])->count(), 'sub' => 'Hutang vendor berjalan', 'route' => route('finance.bills.index'), 'tone' => 'indigo'],
                ],
            ],
            'R-DOC', 'R-DOC-SPV' => [
                'badge' => $roleCode,
                'title' => 'Fokus Kepabeanan & Verifikasi Dokumen (PIB/PEB)',
                'subtitle' => 'Antrean review dokumen, klasifikasi HS Code, dan kesiapan submit CEISA 4.0.',
                'cards' => [
                    ['label' => 'Antrean Review Klien/SPV', 'value' => Shipment::where('doc_review_status', 'PENDING')->whereNull('closed_at')->count(), 'sub' => 'Menunggu approval sebelum CEISA', 'route' => route('core.document.index'), 'tone' => 'amber'],
                    ['label' => 'Draf Dokumen CEISA', 'value' => CeisaDocument::whereIn('status', ['DRAFT', 'READY'])->count(), 'sub' => 'Siap validasi & kirim DJBC', 'route' => route('bc20.index'), 'tone' => 'sky'],
                    ['label' => 'Discrepancy Terbuka', 'value' => \App\Models\ShipmentDiscrepancy::where('status', 'OPEN')->count(), 'sub' => 'Perlu rekonsiliasi data', 'route' => route('core.document.index'), 'tone' => 'rose'],
                    ['label' => 'Approval Pabean', 'value' => \App\Models\Approval::where('status', 'PENDING')->where('module', 'CUSTOMS')->count(), 'sub' => 'Stage jump / HS override', 'route' => route('approvals.index'), 'tone' => 'indigo'],
                ],
            ],
            'R-DO' => [
                'badge' => 'R-DO',
                'title' => 'Fokus Delivery Order & Pencegahan Demurrage',
                'subtitle' => 'Monitoring free-time kontainer pelayaran, penebusan DO, dan pembayaran pelayaran.',
                'cards' => [
                    ['label' => 'DO Dalam Proses', 'value' => Shipment::where('status_tahap', 'DO_PROCESSING')->whereNull('closed_at')->count(), 'sub' => 'Permintaan & penebusan pelayaran', 'route' => route('core.do.index'), 'tone' => 'amber'],
                    ['label' => 'Free Time <= 2 Hari', 'value' => Shipment::whereNotNull('free_time_expired_at')->whereDate('free_time_expired_at', '<=', now()->addDays(2))->whereNull('closed_at')->count(), 'sub' => 'Prioritas anti-demurrage', 'route' => route('core.do.index'), 'tone' => 'rose'],
                    ['label' => 'Req. Bayar DO Aktif', 'value' => \App\Models\DoPaymentRequest::where('status', '!=', 'PAID')->count(), 'sub' => 'Menunggu approve/bayar Finance', 'route' => route('core.do.index'), 'tone' => 'sky'],
                    ['label' => 'DO Sudah Terbit', 'value' => Shipment::where('status_tahap', 'DO_RELEASED')->whereNull('closed_at')->count(), 'sub' => 'Siap diserahkan ke Traffic', 'route' => route('core.do.index'), 'tone' => 'emerald'],
                ],
            ],
            'R-TRF', 'R-FLD' => [
                'badge' => $roleCode,
                'title' => 'Fokus Traffic Pelabuhan & Operasional Lapangan',
                'subtitle' => 'Pengeluaran SPPB dari TPS, penugasan armada trucking, dan dokumentasi POD.',
                'cards' => [
                    ['label' => 'Siap Gate-Out (SPPB)', 'value' => Shipment::where('status_tahap', 'SPPB_RELEASED')->whereNull('closed_at')->count(), 'sub' => 'Koordinasi DO & penugasan truk', 'route' => route('core.traffic.index'), 'tone' => 'emerald'],
                    ['label' => 'Armada & Gate-Out', 'value' => Shipment::whereIn('status_tahap', ['TRUCKING_ASSIGNED', 'GATE_OUT_TPS'])->whereNull('closed_at')->count(), 'sub' => 'Dalam perjalanan ke gudang klien', 'route' => route('core.traffic.index'), 'tone' => 'sky'],
                    ['label' => 'Terkirim (POD)', 'value' => Shipment::where('status_tahap', 'DELIVERED_POD')->count(), 'sub' => 'Menunggu closing & penagihan', 'route' => route('core.traffic.index'), 'tone' => 'indigo'],
                    ['label' => 'Tugas Lapangan Aktif', 'value' => Todo::where('assigned_to_user_id', auth()->id())->where('status', '!=', 'DONE')->count(), 'sub' => 'Checklist operasional Anda', 'route' => route('todos.index', ['scope' => 'my_tasks']), 'tone' => 'amber'],
                ],
            ],
            'R-FIN' => [
                'badge' => 'R-FIN',
                'title' => 'Fokus Keuangan, Treasury, Pajak & Accounting',
                'subtitle' => 'Tagihan vendor tertunda, piutang klien, pencairan DO, dan persetujuan biaya.',
                'cards' => [
                    ['label' => 'Vendor Bill Pending', 'value' => \App\Models\VendorBill::where('status', 'PENDING')->count(), 'sub' => 'Verifikasi & approval AP', 'route' => route('finance.bills.index'), 'tone' => 'amber'],
                    ['label' => 'Invoice Piutang Aktif', 'value' => \App\Models\ClientInvoice::whereIn('status', ['ISSUED', 'PARTIAL', 'OVERDUE'])->count(), 'sub' => 'Monitoring AR & penerimaan', 'route' => route('finance.invoices.index'), 'tone' => 'sky'],
                    ['label' => 'Reimbursement Pending', 'value' => \App\Models\ExpenseRequest::where('status', 'PENDING')->count(), 'sub' => 'Menunggu verifikasi biaya', 'route' => route('finance.approvals'), 'tone' => 'rose'],
                    ['label' => 'DO Siap Bayar', 'value' => \App\Models\DoPaymentRequest::where('status', 'APPROVED')->count(), 'sub' => 'Pencairan pelayaran', 'route' => route('finance.approvals'), 'tone' => 'emerald'],
                ],
            ],
            'R-HR' => [
                'badge' => 'R-HR',
                'title' => 'Fokus Kepegawaian (HRM), Kontrak & Payroll',
                'subtitle' => 'Karyawan aktif, pengajuan cuti/lembur, dan kontrak PKWT yang akan berakhir.',
                'cards' => [
                    ['label' => 'Karyawan Aktif', 'value' => \App\Models\Employee::where('status', 'ACTIVE')->count(), 'sub' => 'Master data kepegawaian', 'route' => route('hrm.index'), 'tone' => 'sky'],
                    ['label' => 'Pengajuan Cuti', 'value' => \App\Models\LeaveRequest::where('status', 'PENDING')->count(), 'sub' => 'Menunggu persetujuan HR', 'route' => route('hrm.index'), 'tone' => 'amber'],
                    ['label' => 'Pengajuan Lembur', 'value' => \App\Models\OvertimeRequest::where('status', 'PENDING')->count(), 'sub' => 'Verifikasi jam lembur', 'route' => route('hrm.index'), 'tone' => 'indigo'],
                    ['label' => 'PKWT <= 30 Hari', 'value' => \App\Models\EmploymentContract::where('kind', 'PKWT')->whereNotNull('end_date')->whereBetween('end_date', [now()->startOfDay(), now()->addDays(30)->endOfDay()])->count(), 'sub' => 'Segera tinjau perpanjangan', 'route' => route('hrm.index'), 'tone' => 'rose'],
                ],
            ],
            'R-CS', 'R-AM' => [
                'badge' => $roleCode,
                'title' => 'Fokus Komersial & Layanan Klien (CRM)',
                'subtitle' => 'Klien aktif, penawaran harga tertunda, dan pemantauan kelengkapan berkas awal.',
                'cards' => array_values(array_filter([
                    $user?->hasPermission('crm.view') ? ['label' => 'Klien Aktif', 'value' => \App\Models\Client::where('is_active', true)->count(), 'sub' => 'Importir & eksportir terdaftar', 'route' => route('crm.index'), 'tone' => 'sky'] : null,
                    $user?->hasPermission('crm.view') ? ['label' => 'Quotation Draf/Pending', 'value' => \App\Models\Quotation::whereIn('status', ['DRAFT', 'PENDING_APPROVAL'])->count(), 'sub' => 'Follow-up penawaran & approval', 'route' => route('crm.quotations.index'), 'tone' => 'amber'] : null,
                    $user?->hasPermission('document.view') ? ['label' => 'Proyek Kumpul Berkas', 'value' => Shipment::where('status_tahap', 'DOC_COLLECTING')->whereNull('closed_at')->count(), 'sub' => 'Perlu kelengkapan B/L & Inv', 'route' => route('core.document.index'), 'tone' => 'indigo'] : null,
                    ['label' => 'Tugas Saya', 'value' => Todo::where('assigned_to_user_id', auth()->id())->where('status', '!=', 'DONE')->count(), 'sub' => 'Papan To-Do pribadi', 'route' => route('todos.index', ['scope' => 'my_tasks']), 'tone' => 'emerald'],
                ])),
            ],
            default => [
                'badge' => $roleCode ?: 'USER',
                'title' => 'Ringkasan Tugas Operasional Anda',
                'subtitle' => 'Daftar tugas aktif dan agenda kerja sesuai wewenang akun Anda.',
                'cards' => [
                    ['label' => 'Tugas Aktif Saya', 'value' => Todo::where('assigned_to_user_id', auth()->id())->where('status', '!=', 'DONE')->count(), 'sub' => 'Papan To-Do pribadi', 'route' => route('todos.index', ['scope' => 'my_tasks']), 'tone' => 'sky'],
                ],
            ],
        };
    }
}

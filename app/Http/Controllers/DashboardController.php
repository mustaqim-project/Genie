<?php

namespace App\Http\Controllers;

use App\Models\AttendanceLog;
use App\Models\CashBankAccount;
use App\Models\CashBankTransaction;
use App\Models\CeisaApiLog;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\DoPaymentRequest;
use App\Models\Employee;
use App\Models\LeaveRequest;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\User;
use App\Models\VendorBill;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:dashboard.view', only: ['index']),
        ];
    }

    public function index(Request $request)
    {
        $user = auth()->user();
        $isSuper = $user && $user->isSuperAdmin();
        $canViewDocs = $isSuper || ($user && $user->hasPermission('document.view'));
        $canViewDo = $isSuper || ($user && $user->hasPermission('do.view'));
        $canViewTraffic = $isSuper || ($user && $user->hasPermission('traffic.view'));
        $canViewFinancial = $isSuper || ($user && $user->hasPermission('dashboard.financial'));
        $canViewFinance = $isSuper || ($user && $user->hasAnyPermission(['finance.view', 'finance.manage', 'dashboard.financial', 'accounting.view']));
        $canViewHrm = $isSuper || ($user && $user->hasAnyPermission(['hrm.view', 'hrm.manage']));
        $canViewShipments = $canViewDocs || $canViewDo || $canViewTraffic;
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

        // 1. Statistik PIB (BC 2.0) & PEB (BC 3.0): Total, Selesai, Berjalan
        $customsSummary = $this->buildCustomsSummary($canViewDocs, $totalBC20, $totalBC30, $totalSppb, $totalNpe, $totalBillingAktif);

        // 2. Treasury Kas, AR, AP & Filter
        $treasuryStats = $this->buildTreasuryAndReceivables($request, $canViewFinance);

        // 3. Absensi Kepegawaian: Nama, Telat & Izin
        $attendanceStats = $this->buildAttendanceSummary($request, $canViewHrm);

        // 4. Daftar Overdue: DO, Traffic, AR, AP (klik -> halaman terkait)
        $overdueMonitor = $this->buildOverdueMonitor($canViewDo, $canViewTraffic, $canViewFinance);

        // 5. PnL per Project
        $projectPnl = $this->buildProjectPnlSummary($request, $canViewFinance);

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
            'roleDashboard',
            'customsSummary',
            'treasuryStats',
            'attendanceStats',
            'overdueMonitor',
            'projectPnl'
        ));
    }

    /**
     * 1. Statistik Dokumen Pabean PIB (BC 2.0) & PEB (BC 3.0): Selesai vs Berjalan.
     */
    private function buildCustomsSummary(
        bool $canViewDocs,
        int $totalBC20,
        int $totalBC30,
        int $totalSppb,
        int $totalNpe,
        int $totalBillingAktif
    ): array {
        if (!$canViewDocs) {
            return [
                'enabled' => false,
                'pib_total' => 0,
                'pib_selesai' => 0,
                'pib_berjalan' => 0,
                'peb_total' => 0,
                'peb_selesai' => 0,
                'peb_berjalan' => 0,
                'total_all' => 0,
                'total_selesai' => 0,
                'total_berjalan' => 0,
                'sppb' => 0,
                'npe' => 0,
                'billing_aktif' => 0,
            ];
        }

        $pibSelesai = CeisaDocument::where('jenis_dokumen', '20')
            ->where(function ($q) {
                $q->whereIn('status', ['SPPB', 'GATE_OUT', 'SELESAI'])
                    ->orWhereHas('shipment', function ($sq) {
                        $sq->whereNotNull('closed_at')
                            ->orWhereIn('status_tahap', Shipment::TRAFFIC_FINISHED_STAGES);
                    });
            })
            ->count();

        $pebSelesai = CeisaDocument::where('jenis_dokumen', '30')
            ->where(function ($q) {
                $q->whereIn('status', ['NPE', 'GATE_OUT', 'SELESAI'])
                    ->orWhereHas('shipment', function ($sq) {
                        $sq->whereNotNull('closed_at')
                            ->orWhereIn('status_tahap', Shipment::TRAFFIC_FINISHED_STAGES);
                    });
            })
            ->count();

        $pibBerjalan = max(0, $totalBC20 - $pibSelesai);
        $pebBerjalan = max(0, $totalBC30 - $pebSelesai);

        return [
            'enabled' => true,
            'pib_total' => $totalBC20,
            'pib_selesai' => $pibSelesai,
            'pib_berjalan' => $pibBerjalan,
            'peb_total' => $totalBC30,
            'peb_selesai' => $pebSelesai,
            'peb_berjalan' => $pebBerjalan,
            'total_all' => $totalBC20 + $totalBC30,
            'total_selesai' => $pibSelesai + $pebSelesai,
            'total_berjalan' => $pibBerjalan + $pebBerjalan,
            'sppb' => $totalSppb,
            'npe' => $totalNpe,
            'billing_aktif' => $totalBillingAktif,
        ];
    }

    /**
     * Resolve rentang tanggal [from, to] untuk filter periode dashboard.
     *
     * @return array{period: string, from: ?string, to: ?string, label: string}
     */
    private function resolvePeriodRange(?string $period, ?string $customFrom, ?string $customTo, string $defaultPeriod = 'all'): array
    {
        $norm = strtolower(trim((string) ($period ?: $defaultPeriod)));
        $now = Carbon::now();

        return match ($norm) {
            'this_month' => [
                'period' => 'this_month',
                'from' => $now->copy()->startOfMonth()->toDateString(),
                'to' => $now->copy()->endOfMonth()->toDateString(),
                'label' => 'Bulan Ini (' . $now->translatedFormat('M Y') . ')',
            ],
            'last_30' => [
                'period' => 'last_30',
                'from' => $now->copy()->subDays(29)->toDateString(),
                'to' => $now->toDateString(),
                'label' => '30 Hari Terakhir',
            ],
            'this_year' => [
                'period' => 'this_year',
                'from' => $now->copy()->startOfYear()->toDateString(),
                'to' => $now->copy()->endOfYear()->toDateString(),
                'label' => 'Tahun ' . $now->format('Y'),
            ],
            'custom' => [
                'period' => 'custom',
                'from' => $this->safeDate($customFrom),
                'to' => $this->safeDate($customTo),
                'label' => 'Periode Kustom',
            ],
            default => [
                'period' => 'all',
                'from' => null,
                'to' => null,
                'label' => 'Semua Periode',
            ],
        };
    }

    private function safeDate(?string $raw): ?string
    {
        if (!$raw || trim($raw) === '') {
            return null;
        }
        try {
            return Carbon::parse(trim($raw))->toDateString();
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * 2. Total Kas/Bank, Total AR, Total AP beserta filternya (periode, rekening kas, klien).
     */
    private function buildTreasuryAndReceivables(Request $request, bool $canViewFinance): array
    {
        if (!$canViewFinance) {
            return [
                'enabled' => false,
                'filters' => ['period' => 'all', 'from' => null, 'to' => null, 'label' => 'Semua Periode', 'client_id' => '', 'account_id' => ''],
                'accounts' => collect(),
                'clients' => collect(),
                'cash_balance' => 0.0,
                'cash_in' => 0.0,
                'cash_out' => 0.0,
                'cash_net' => 0.0,
                'ar_total' => 0.0,
                'ar_count' => 0,
                'ar_overdue_total' => 0.0,
                'ar_overdue_count' => 0,
                'ap_total' => 0.0,
                'ap_count' => 0,
                'ap_overdue_total' => 0.0,
                'ap_overdue_count' => 0,
            ];
        }

        $range = $this->resolvePeriodRange(
            $request->query('fin_period'),
            $request->query('fin_from'),
            $request->query('fin_to'),
            'all'
        );
        $clientId = trim((string) $request->query('fin_client_id', ''));
        $accountId = trim((string) $request->query('fin_account_id', ''));

        $accounts = CashBankAccount::where('is_active', true)->orderBy('name')->get(['id', 'name', 'bank', 'account_no']);
        $clients = Client::orderBy('name')->get(['id', 'name']);

        // Kas & Bank: saldo akumulatif rekening + arus periode terfilter
        $cashAllQuery = CashBankTransaction::query();
        if ($accountId !== '') {
            $cashAllQuery->where('account_id', $accountId);
        }
        $cashBalance = (float) $cashAllQuery->sum('amount');

        $cashPeriodQuery = clone $cashAllQuery;
        if ($range['from']) {
            $cashPeriodQuery->whereDate('trx_date', '>=', $range['from']);
        }
        if ($range['to']) {
            $cashPeriodQuery->whereDate('trx_date', '<=', $range['to']);
        }
        $cashIn = (float) (clone $cashPeriodQuery)->where('amount', '>', 0)->sum('amount');
        $cashOut = abs((float) (clone $cashPeriodQuery)->where('amount', '<', 0)->sum('amount'));
        $cashNet = $cashIn - $cashOut;

        // Accounts Receivable (AR): Invoice klien belum lunas
        $arQuery = ClientInvoice::whereNotIn('status', ['DRAFT', 'PAID', 'VOID', 'CANCELLED'])
            ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'));
        if ($clientId !== '') {
            $arQuery->where('client_id', $clientId);
        }
        if ($range['from']) {
            $arQuery->whereDate('tanggal', '>=', $range['from']);
        }
        if ($range['to']) {
            $arQuery->whereDate('tanggal', '<=', $range['to']);
        }
        $arInvoices = $arQuery->get(['id', 'total_tagihan_idr', 'sisa_tagihan_idr', 'paid_amount_idr', 'jatuh_tempo', 'status']);
        $arTotal = 0.0;
        $arCount = 0;
        $arOverdueTotal = 0.0;
        $arOverdueCount = 0;
        $todayStr = now()->toDateString();

        foreach ($arInvoices as $inv) {
            $sisa = (float) ($inv->sisa_tagihan_idr ?? 0);
            $paid = (float) ($inv->paid_amount_idr ?? 0);
            $rem = $sisa > 0 ? $sisa : ($paid <= 0 ? (float) ($inv->total_tagihan_idr ?? 0) : 0.0);
            if ($rem <= 0.01) {
                continue;
            }
            $arTotal += $rem;
            $arCount++;
            $dueStr = $inv->jatuh_tempo?->toDateString();
            if (($dueStr && $dueStr < $todayStr) || strtoupper((string) $inv->status) === 'OVERDUE') {
                $arOverdueTotal += $rem;
                $arOverdueCount++;
            }
        }

        // Accounts Payable (AP): Vendor Bill belum lunas
        $apQuery = VendorBill::withSum('payments', 'amount')
            ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED', 'REJECTED']);
        if ($clientId !== '') {
            $apQuery->whereHas('shipment', fn ($sq) => $sq->where('client_id', $clientId));
        }
        if ($range['from']) {
            $apQuery->whereDate(DB::raw('COALESCE(due_date, created_at)'), '>=', $range['from']);
        }
        if ($range['to']) {
            $apQuery->whereDate(DB::raw('COALESCE(due_date, created_at)'), '<=', $range['to']);
        }
        $apBills = $apQuery->get(['id', 'amount', 'due_date', 'status']);
        $apTotal = 0.0;
        $apCount = 0;
        $apOverdueTotal = 0.0;
        $apOverdueCount = 0;

        foreach ($apBills as $bill) {
            $rem = max(0.0, (float) $bill->amount - (float) ($bill->payments_sum_amount ?? 0));
            if ($rem <= 0.01) {
                continue;
            }
            $apTotal += $rem;
            $apCount++;
            $dueStr = $bill->due_date?->toDateString();
            if ($dueStr && $dueStr < $todayStr) {
                $apOverdueTotal += $rem;
                $apOverdueCount++;
            }
        }

        return [
            'enabled' => true,
            'filters' => [
                'period' => $range['period'],
                'from' => $range['from'],
                'to' => $range['to'],
                'label' => $range['label'],
                'client_id' => $clientId,
                'account_id' => $accountId,
            ],
            'accounts' => $accounts,
            'clients' => $clients,
            'cash_balance' => round($cashBalance, 2),
            'cash_in' => round($cashIn, 2),
            'cash_out' => round($cashOut, 2),
            'cash_net' => round($cashNet, 2),
            'ar_total' => round($arTotal, 2),
            'ar_count' => $arCount,
            'ar_overdue_total' => round($arOverdueTotal, 2),
            'ar_overdue_count' => $arOverdueCount,
            'ap_total' => round($apTotal, 2),
            'ap_count' => $apCount,
            'ap_overdue_total' => round($apOverdueTotal, 2),
            'ap_overdue_count' => $apOverdueCount,
        ];
    }

    /**
     * 3. Data Absen Kepegawaian: Nama pegawai, berapa kali telat, dan berapa kali izin/cuti.
     */
    private function buildAttendanceSummary(Request $request, bool $canViewHrm): array
    {
        if (!$canViewHrm) {
            return [
                'enabled' => false,
                'period' => 'this_month',
                'period_label' => '',
                'today_present' => 0,
                'today_late' => 0,
                'today_leave' => 0,
                'total_employees' => 0,
                'total_late_events' => 0,
                'total_leave_events' => 0,
                'rows' => collect(),
            ];
        }

        $range = $this->resolvePeriodRange(
            $request->query('hrm_period'),
            null,
            null,
            'this_month'
        );

        $employees = Employee::where('status', 'ACTIVE')
            ->orderBy('full_name')
            ->get(['id', 'nik', 'full_name', 'position', 'team']);

        $attQuery = AttendanceLog::where('kind', 'CLOCK_IN');
        if ($range['from']) {
            $attQuery->whereDate('at', '>=', $range['from']);
        }
        if ($range['to']) {
            $attQuery->whereDate('at', '<=', $range['to']);
        }
        $attAgg = $attQuery->selectRaw('
                employee_id,
                COUNT(*) as present_count,
                SUM(CASE WHEN COALESCE(late_minutes, 0) > 0 THEN 1 ELSE 0 END) as late_count,
                SUM(COALESCE(late_minutes, 0)) as late_minutes_sum
            ')
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $leaveQuery = LeaveRequest::whereIn('status', ['APPROVED', 'PENDING']);
        if ($range['from']) {
            $leaveQuery->whereDate('to_date', '>=', $range['from']);
        }
        if ($range['to']) {
            $leaveQuery->whereDate('from_date', '<=', $range['to']);
        }
        $leaveAgg = $leaveQuery->selectRaw("
                employee_id,
                COUNT(*) as leave_count,
                SUM(CASE WHEN UPPER(COALESCE(kind, '')) = 'SAKIT' THEN 1 ELSE 0 END) as sick_count,
                SUM(CASE WHEN UPPER(COALESCE(kind, '')) IN ('IZIN_KELUARGA', 'IZIN', 'TAHUNAN', 'MELAHIRKAN') THEN 1 ELSE 0 END) as other_leave_count
            ")
            ->groupBy('employee_id')
            ->get()
            ->keyBy('employee_id');

        $todayStr = now()->toDateString();
        $todayPresent = AttendanceLog::where('kind', 'CLOCK_IN')->whereDate('at', $todayStr)->distinct('employee_id')->count('employee_id');
        $todayLate = AttendanceLog::where('kind', 'CLOCK_IN')->whereDate('at', $todayStr)->where('late_minutes', '>', 0)->count();
        $todayLeave = LeaveRequest::where('status', 'APPROVED')
            ->whereDate('from_date', '<=', $todayStr)
            ->whereDate('to_date', '>=', $todayStr)
            ->count();

        $totalLateEvents = 0;
        $totalLeaveEvents = 0;

        $rows = $employees->map(function (Employee $emp) use ($attAgg, $leaveAgg, &$totalLateEvents, &$totalLeaveEvents) {
            $a = $attAgg->get($emp->id);
            $l = $leaveAgg->get($emp->id);

            $presentCount = (int) ($a->present_count ?? 0);
            $lateCount = (int) ($a->late_count ?? 0);
            $lateMinutes = (int) ($a->late_minutes_sum ?? 0);
            $leaveCount = (int) ($l->leave_count ?? 0);

            $totalLateEvents += $lateCount;
            $totalLeaveEvents += $leaveCount;

            return [
                'employee_id' => $emp->id,
                'nik' => $emp->nik ?: '-',
                'name' => $emp->full_name,
                'position' => $emp->position ?: ($emp->team ?: 'Staff'),
                'present_count' => $presentCount,
                'late_count' => $lateCount,
                'late_minutes' => $lateMinutes,
                'leave_count' => $leaveCount,
                'sick_count' => (int) ($l->sick_count ?? 0),
                'url' => route('hrm.employees.show', $emp->id),
            ];
        })->sortBy([
            fn (array $a, array $b) => ($b['late_count'] + $b['leave_count']) <=> ($a['late_count'] + $a['leave_count']),
            fn (array $a, array $b) => strcmp($a['name'], $b['name']),
        ])->values();

        return [
            'enabled' => true,
            'period' => $range['period'],
            'period_label' => $range['label'],
            'today_present' => $todayPresent,
            'today_late' => $todayLate,
            'today_leave' => $todayLeave,
            'total_employees' => $employees->count(),
            'total_late_events' => $totalLateEvents,
            'total_leave_events' => $totalLeaveEvents,
            'rows' => $rows,
        ];
    }

    /**
     * 4. Daftar Item Overdue (DO, Traffic, AR, AP) dengan URL langsung ke halaman modul terkait.
     */
    private function buildOverdueMonitor(bool $canViewDo, bool $canViewTraffic, bool $canViewFinance): array
    {
        $now = now();
        $todayStart = $now->copy()->startOfDay();
        $todayStr = $now->toDateString();

        $doItems = collect();
        $trafficItems = collect();
        $arItems = collect();
        $apItems = collect();

        if ($canViewDo) {
            $doShipments = Shipment::with(['client', 'shippingVendor'])
                ->whereNull('closed_at')
                ->whereNotIn('status_tahap', Shipment::TRAFFIC_FINISHED_STAGES)
                ->where(function ($q) use ($now) {
                    $q->where(fn ($sub) => $sub->whereNotNull('do_expired_at')->where('do_expired_at', '<', $now))
                        ->orWhere(function ($sub) use ($now) {
                            $sub->whereNotNull('free_time_expired_at')
                                ->where('free_time_expired_at', '<', $now)
                                ->whereNotIn('status_tahap', ['GATE_OUT', 'TRAFFIC_GATE_OUT', 'GATE_OUT_TPS', 'DELIVERED', 'DELIVERED_POD']);
                        });
                })
                ->orderByRaw('COALESCE(do_expired_at, free_time_expired_at) ASC')
                ->take(20)
                ->get();

            $doItems = $doShipments->map(function (Shipment $shp) use ($todayStart) {
                $isDoExp = $shp->do_expired_at && $shp->do_expired_at->lt(now());
                $refDate = $isDoExp ? $shp->do_expired_at : $shp->free_time_expired_at;
                $days = $refDate ? max(1, (int) $refDate->copy()->startOfDay()->diffInDays($todayStart)) : 1;

                return [
                    'type' => 'DO',
                    'type_label' => 'DO',
                    'ref' => $shp->project_no,
                    'title' => $shp->client?->name ?? 'Klien',
                    'detail' => ($isDoExp ? 'Valid DO kedaluwarsa' : 'Free Time pelayaran habis')
                        . ($refDate ? ' (' . $refDate->format('d/m/Y') . ')' : ''),
                    'amount' => null,
                    'days_overdue' => $days,
                    'badge_text' => "Lewat {$days} hari",
                    'url' => route('core.do.index', ['search' => $shp->project_no]),
                ];
            });
        }

        if ($canViewTraffic) {
            $trafficShipments = Shipment::with(['client', 'shippingVendor'])
                ->whereNull('closed_at')
                ->whereNull('pod_signed_at')
                ->whereNotIn('status_tahap', Shipment::TRAFFIC_FINISHED_STAGES)
                ->where(function ($q) use ($todayStart, $now) {
                    $q->where(fn ($sub) => $sub->whereNotNull('eta_date')->where('eta_date', '<', $todayStart)->whereNull('actual_arrival_date'))
                        ->orWhere(function ($sub) use ($now) {
                            $sub->whereNotNull('eta_date')
                                ->where('eta_date', '<', $now->copy()->subDays(2))
                                ->whereIn('status_tahap', ['ARRIVED', 'INSPECTION_CUSTOMS', 'TRAFFIC_HOLD', 'SPPB_RELEASED', 'TRAFFIC_SPPB', 'TRUCKING_ASSIGNED', 'GATE_OUT_TPS', 'TRAFFIC_GATE_OUT']);
                        });
                })
                ->orderBy('eta_date')
                ->take(20)
                ->get();

            $trafficItems = $trafficShipments->map(function (Shipment $shp) use ($todayStart) {
                $days = $shp->eta_date ? max(1, (int) $shp->eta_date->copy()->startOfDay()->diffInDays($todayStart)) : 1;
                $isArrivedPending = $shp->actual_arrival_date !== null;

                return [
                    'type' => 'TRAFFIC',
                    'type_label' => 'Traffic',
                    'ref' => $shp->project_no,
                    'title' => $shp->client?->name ?? 'Klien',
                    'detail' => ($isArrivedPending ? 'Tiba tanpa POD' : 'ETA kapal terlewati')
                        . ($shp->eta_date ? ' (' . $shp->eta_date->format('d/m/Y') . ')' : ''),
                    'amount' => null,
                    'days_overdue' => $days,
                    'badge_text' => "Lewat {$days} hari",
                    'url' => route('core.traffic.index', ['search' => $shp->project_no]),
                ];
            });
        }

        if ($canViewFinance) {
            $overdueAr = ClientInvoice::with('client')
                ->whereNotIn('status', ['DRAFT', 'PAID', 'VOID', 'CANCELLED'])
                ->where(fn ($q) => $q->whereNull('note_type')->orWhere('note_type', '!=', 'CREDIT_NOTE'))
                ->whereNotNull('jatuh_tempo')
                ->whereDate('jatuh_tempo', '<', $todayStr)
                ->orderBy('jatuh_tempo')
                ->take(25)
                ->get();

            $arItems = $overdueAr->map(function (ClientInvoice $inv) use ($todayStart) {
                $sisa = (float) ($inv->sisa_tagihan_idr ?? 0);
                $paid = (float) ($inv->paid_amount_idr ?? 0);
                $rem = $sisa > 0 ? $sisa : ($paid <= 0 ? (float) ($inv->total_tagihan_idr ?? 0) : 0.0);
                if ($rem <= 0.01) {
                    return null;
                }
                $days = $inv->jatuh_tempo ? max(1, (int) $inv->jatuh_tempo->copy()->startOfDay()->diffInDays($todayStart)) : 1;

                return [
                    'type' => 'AR',
                    'type_label' => 'AR',
                    'ref' => $inv->invoice_no,
                    'title' => $inv->client?->name ?? 'Klien',
                    'detail' => 'Jatuh tempo ' . ($inv->jatuh_tempo?->format('d/m/Y') ?? '-'),
                    'amount' => $rem,
                    'days_overdue' => $days,
                    'badge_text' => "Lewat {$days} hari",
                    'url' => route('finance.invoices.show', $inv->id),
                ];
            })->filter()->values();

            $overdueAp = VendorBill::with(['shipment.client'])
                ->withSum('payments', 'amount')
                ->whereNotIn('status', ['PAID', 'VOID', 'CANCELLED', 'REJECTED'])
                ->whereNotNull('due_date')
                ->whereDate('due_date', '<', $todayStr)
                ->orderBy('due_date')
                ->take(25)
                ->get();

            $apItems = $overdueAp->map(function (VendorBill $bill) use ($todayStart) {
                $rem = max(0.0, (float) $bill->amount - (float) ($bill->payments_sum_amount ?? 0));
                if ($rem <= 0.01) {
                    return null;
                }
                $days = $bill->due_date ? max(1, (int) $bill->due_date->copy()->startOfDay()->diffInDays($todayStart)) : 1;

                return [
                    'type' => 'AP',
                    'type_label' => 'AP',
                    'ref' => $bill->ref_no,
                    'title' => ($bill->vendor_type ?: 'VENDOR') . ($bill->shipment?->project_no ? ' · ' . $bill->shipment->project_no : ''),
                    'detail' => 'Jatuh tempo ' . ($bill->due_date?->format('d/m/Y') ?? '-'),
                    'amount' => $rem,
                    'days_overdue' => $days,
                    'badge_text' => "Lewat {$days} hari",
                    'url' => route('finance.bills.index', ['search' => $bill->ref_no]),
                ];
            })->filter()->values();
        }

        $allItems = collect()
            ->concat($doItems)
            ->concat($trafficItems)
            ->concat($arItems)
            ->concat($apItems)
            ->sortByDesc('days_overdue')
            ->values();

        return [
            'enabled' => ($canViewDo || $canViewTraffic || $canViewFinance),
            'can_do' => $canViewDo,
            'can_traffic' => $canViewTraffic,
            'can_finance' => $canViewFinance,
            'counts' => [
                'all' => $allItems->count(),
                'do' => $doItems->count(),
                'traffic' => $trafficItems->count(),
                'ar' => $arItems->count(),
                'ap' => $apItems->count(),
            ],
            'all' => $allItems,
            'do' => $doItems,
            'traffic' => $trafficItems,
            'ar' => $arItems,
            'ap' => $apItems,
        ];
    }

    /**
     * 5. Profit & Loss (PnL) per Project (selaras dengan FinanceController::pnlReport).
     */
    private function buildProjectPnlSummary(Request $request, bool $canViewFinance): array
    {
        if (!$canViewFinance) {
            return [
                'enabled' => false,
                'total_revenue' => 0.0,
                'total_cost' => 0.0,
                'total_profit' => 0.0,
                'avg_margin_pct' => 0.0,
                'project_count' => 0,
                'loss_count' => 0,
                'rows' => collect(),
            ];
        }

        $range = $this->resolvePeriodRange(
            $request->query('fin_period'),
            $request->query('fin_from'),
            $request->query('fin_to'),
            'all'
        );
        $clientId = trim((string) $request->query('fin_client_id', ''));

        $query = Shipment::with([
            'client',
            'ceisaDocument',
            'invoices',
            'operationCosts',
            'vendorBills',
            'doPaymentRequests',
            'expenseRequests',
        ])->latest('created_at');

        if ($clientId !== '') {
            $query->where('client_id', $clientId);
        }
        if ($range['from']) {
            $query->whereDate('created_at', '>=', $range['from']);
        }
        if ($range['to']) {
            $query->whereDate('created_at', '<=', $range['to']);
        }

        $totalRevenue = 0.0;
        $totalCost = 0.0;
        $projectCount = 0;
        $lossCount = 0;
        $rows = collect();

        (clone $query)->orderBy('id')->chunk(200, function ($chunk) use (&$totalRevenue, &$totalCost, &$projectCount, &$lossCount, &$rows) {
            foreach ($chunk as $shipment) {
                $activeInvs = $shipment->invoices->whereNotIn('status', ['DRAFT', 'VOID', 'CANCELLED']);
                $revenueTotal = (float) $activeInvs->sum(function ($inv) {
                    $sign = strtoupper((string) ($inv->note_type ?? 'INVOICE')) === 'CREDIT_NOTE' ? -1 : 1;
                    return $sign * (float) $inv->total_tagihan_idr;
                });

                $paidExpNos = $shipment->expenseRequests->where('status', 'PAID')->pluck('request_no')->filter()->all();
                $costDo = (float) $shipment->doPaymentRequests
                    ->where('status', 'PAID')
                    ->where('payment_option', DoPaymentRequest::OPTION_FINANCE_PAY)
                    ->sum('amount_idr');
                $costOps = (float) $shipment->operationCosts
                    ->reject(fn ($oc) => strtoupper((string) $oc->cost_category) === 'REFUND' || $oc->isGeneratedFromExpenseNos($paidExpNos))
                    ->sum('amount')
                    + (float) $shipment->expenseRequests->where('status', 'PAID')->sum('amount_idr');
                $costVendor = (float) $shipment->vendorBills->whereIn('status', ['APPROVED', 'PARTIAL', 'PAID'])->sum('amount');
                $costTotal = $costDo + $costOps + $costVendor;

                $profit = $revenueTotal - $costTotal;
                $marginPct = $revenueTotal > 0 ? round(($profit / $revenueTotal) * 100, 1) : 0.0;

                if ($revenueTotal > 0 && $profit < 0) {
                    $lossCount++;
                }

                $totalRevenue += $revenueTotal;
                $totalCost += $costTotal;
                $projectCount++;

                if ($rows->count() < 12) {
                    $health = 'HEALTHY';
                    if ($revenueTotal <= 0 && $costTotal <= 0) {
                        $health = 'PENDING_BILLING';
                    } elseif ($profit < 0) {
                        $health = 'LOSS';
                    } elseif ($marginPct < 15) {
                        $health = 'LOW_MARGIN';
                    }

                    $rows->push([
                        'id' => $shipment->id,
                        'project_no' => $shipment->project_no,
                        'client_name' => $shipment->client?->name ?? 'Klien Umum',
                        'service_label' => $shipment->jenis_layanan === 'EKSPORT_BC30' ? 'PEB (BC 3.0)' : 'PIB (BC 2.0)',
                        'status_tahap' => $shipment->status_tahap,
                        'revenue' => round($revenueTotal, 2),
                        'cost' => round($costTotal, 2),
                        'profit' => round($profit, 2),
                        'margin_pct' => $marginPct,
                        'health' => $health,
                        'url' => route('core.document.show', $shipment->id),
                    ]);
                }
            }
        });

        $totalProfit = $totalRevenue - $totalCost;
        $avgMarginPct = $totalRevenue > 0 ? round(($totalProfit / $totalRevenue) * 100, 1) : 0.0;

        return [
            'enabled' => true,
            'total_revenue' => round($totalRevenue, 2),
            'total_cost' => round($totalCost, 2),
            'total_profit' => round($totalProfit, 2),
            'avg_margin_pct' => $avgMarginPct,
            'project_count' => $projectCount,
            'loss_count' => $lossCount,
            'rows' => $rows,
        ];
    }

    /**
     * Ringkasan KPI & Tautan Aksi Terfokus Berdasarkan Peran (12 Official RBAC Roles).
     */
    private function buildRoleDashboard(string $roleCode, ?User $user = null): array
    {
        return match ($roleCode) {
            'R-OWN', 'R-ADM', 'R-MGR' => [
                'badge' => $roleCode,
                'title' => 'Fokus Eksekutif & Tata Kelola Lintas Divisi',
                'subtitle' => 'Persetujuan tertunda, tagihan jatuh tempo, dan anomali dokumen pengapalan.',
                'cards' => [
                    ['label' => 'Approval Tertunda', 'value' => \App\Models\Approval::where('status', 'PENDING')->count(), 'sub' => 'Unified Approval Center', 'route' => route('approvals.index'), 'tone' => 'amber'],
                    ['label' => 'Discrepancy Terbuka', 'value' => \App\Models\ShipmentDiscrepancy::where('status', 'OPEN')->count(), 'sub' => 'Selisih BL vs PIB/PEB', 'route' => route('core.document.index'), 'tone' => 'rose'],
                    ['label' => 'Invoice Klien Aktif', 'value' => ClientInvoice::whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'ISSUED', 'PARTIAL', 'OVERDUE'])->count(), 'sub' => 'Piutang menunggu pelunasan', 'route' => route('finance.invoices.index'), 'tone' => 'sky'],
                    ['label' => 'Tagihan Vendor (AP)', 'value' => VendorBill::whereIn('status', ['PENDING', 'APPROVED', 'PARTIAL'])->count(), 'sub' => 'Hutang vendor berjalan', 'route' => route('finance.bills.index'), 'tone' => 'indigo'],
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
                    ['label' => 'Req. Bayar DO Aktif', 'value' => DoPaymentRequest::where('status', '!=', 'PAID')->count(), 'sub' => 'Menunggu approve/bayar Finance', 'route' => route('core.do.index'), 'tone' => 'sky'],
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
                    ['label' => 'Vendor Bill Pending', 'value' => VendorBill::where('status', 'PENDING')->count(), 'sub' => 'Verifikasi & approval AP', 'route' => route('finance.bills.index'), 'tone' => 'amber'],
                    ['label' => 'Invoice Piutang Aktif', 'value' => ClientInvoice::whereIn('status', ['UNPAID', 'PARTIALLY_PAID', 'ISSUED', 'PARTIAL', 'OVERDUE'])->count(), 'sub' => 'Monitoring AR & penerimaan', 'route' => route('finance.invoices.index'), 'tone' => 'sky'],
                    ['label' => 'Reimbursement Pending', 'value' => \App\Models\ExpenseRequest::where('status', 'PENDING')->count(), 'sub' => 'Menunggu verifikasi biaya', 'route' => route('finance.approvals'), 'tone' => 'rose'],
                    ['label' => 'DO Siap Bayar', 'value' => DoPaymentRequest::where('status', 'APPROVED')->count(), 'sub' => 'Pencairan pelayaran', 'route' => route('finance.approvals'), 'tone' => 'emerald'],
                ],
            ],
            'R-HR' => [
                'badge' => 'R-HR',
                'title' => 'Fokus Kepegawaian (HRM), Kontrak & Payroll',
                'subtitle' => 'Karyawan aktif, pengajuan cuti/lembur, dan kontrak PKWT yang akan berakhir.',
                'cards' => [
                    ['label' => 'Karyawan Aktif', 'value' => Employee::where('status', 'ACTIVE')->count(), 'sub' => 'Master data kepegawaian', 'route' => route('hrm.index'), 'tone' => 'sky'],
                    ['label' => 'Pengajuan Cuti', 'value' => LeaveRequest::where('status', 'PENDING')->count(), 'sub' => 'Menunggu persetujuan HR', 'route' => route('hrm.index'), 'tone' => 'amber'],
                    ['label' => 'Pengajuan Lembur', 'value' => \App\Models\OvertimeRequest::where('status', 'PENDING')->count(), 'sub' => 'Verifikasi jam lembur', 'route' => route('hrm.index'), 'tone' => 'indigo'],
                    ['label' => 'PKWT <= 30 Hari', 'value' => \App\Models\EmploymentContract::where('kind', 'PKWT')->whereNotNull('end_date')->whereBetween('end_date', [now()->startOfDay(), now()->addDays(30)->endOfDay()])->count(), 'sub' => 'Segera tinjau perpanjangan', 'route' => route('hrm.index'), 'tone' => 'rose'],
                ],
            ],
            'R-CS', 'R-AM' => [
                'badge' => $roleCode,
                'title' => 'Fokus Komersial & Layanan Klien (CRM)',
                'subtitle' => 'Klien aktif, penawaran harga tertunda, dan pemantauan kelengkapan berkas awal.',
                'cards' => array_values(array_filter([
                    $user?->hasPermission('crm.view') ? ['label' => 'Klien Aktif', 'value' => Client::where('is_active', true)->count(), 'sub' => 'Importir & eksportir terdaftar', 'route' => route('crm.index'), 'tone' => 'sky'] : null,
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

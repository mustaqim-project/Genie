<?php

namespace App\Services\Todo;

use App\Mail\DailyRoleTodoMail;
use App\Models\AttendanceCorrection;
use App\Models\AuditLog;
use App\Models\CalendarEvent;
use App\Models\CashAdvance;
use App\Models\CeisaDocument;
use App\Models\Client;
use App\Models\ClientInvoice;
use App\Models\CrmConversation;
use App\Models\DoPaymentRequest;
use App\Models\EmploymentContract;
use App\Models\ErpNotification;
use App\Models\ExpenseRequest;
use App\Models\LeaveRequest;
use App\Models\OvertimeRequest;
use App\Models\ProjectJumpRequest;
use App\Models\Quotation;
use App\Models\SalesVisit;
use App\Models\Shipment;
use App\Models\Todo;
use App\Models\TodoChecklist;
use App\Models\User;
use App\Models\VendorBill;
use App\Services\Crm\MetaWabaService;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;

class DailyRoleTodoService
{
    public const ROLE_LABELS = [
        'R-ADM' => 'Admin Sistem & Gateway',
        'R-OWN' => 'Pimpinan (Owner)',
        'R-DIR' => 'Pimpinan (Direktur)',
        'R-AM' => 'Account Manager & Sales',
        'R-DOC' => 'Staff Dokumen Pabean',
        'R-DOC-SPV' => 'Supervisor Dokumen',
        'R-DO' => 'Staff Delivery Order (DO)',
        'R-TRF' => 'Staff Traffic & Trucking',
        'R-FLD' => 'Staff Lapangan & Behandle TPS',
        'R-MGR' => 'Manager Operasional',
        'R-FIN' => 'Finance, Tax & Penagihan',
        'R-HR' => 'HRD & Penggajian',
        'R-CS' => 'Customer Service Omnichannel',
    ];

    /**
     * Kumpulkan dan kirimkan To-Do List harian (07:00 WIB) ke seluruh user aktif sesuai role masing-masing.
     */
    public function dispatchForAllUsers(
        ?string $roleFilter = null,
        ?string $userFilter = null,
        bool $dryRun = false,
        bool $force = false,
        ?Carbon $date = null
    ): array {
        $today = ($date ?? now())->copy()->startOfDay();
        $etaHighSynced = !$dryRun ? $this->syncHighEtaAlertsToTodos($today) : 0;
        $query = User::where('is_active', true)->with('roles.permissions');

        if ($userFilter) {
            $query->where(function ($q) use ($userFilter) {
                $q->where('id', $userFilter)->orWhere('email', $userFilter);
            });
        }

        if ($roleFilter) {
            $normalizedRole = strtoupper(trim($roleFilter));
            $query->whereHas('roles', fn ($q) => $q->where('code', $normalizedRole));
        }

        $users = $query->orderBy('name')->get();

        $summary = [
            'date' => $today->toDateString(),
            'total_users' => $users->count(),
            'sent' => 0,
            'skipped' => 0,
            'emails_sent' => 0,
            'whatsapp_sent' => 0,
            'todos_created' => 0,
            'eta_high_todos_synced' => $etaHighSynced,
            'details' => [],
        ];

        foreach ($users as $user) {
            $result = $this->dispatchForUser($user, $today, $dryRun, $force);
            $summary['details'][] = $result;

            if ($result['status'] === 'skipped') {
                $summary['skipped']++;
                continue;
            }

            $summary['sent']++;
            if ($result['todo_created']) {
                $summary['todos_created']++;
            }
            if ($result['email_sent']) {
                $summary['emails_sent']++;
            }
            if ($result['whatsapp_sent']) {
                $summary['whatsapp_sent']++;
            }
        }

        return $summary;
    }

    /**
     * Bangun daftar tugas harian dan distribusikan untuk satu pengguna tertentu.
     */
    public function dispatchForUser(
        User $user,
        ?Carbon $today = null,
        bool $dryRun = false,
        bool $force = false
    ): array {
        $today = ($today ?? now())->copy()->startOfDay();
        $todayStr = $today->toDateString();

        $user->loadMissing('roles.permissions');
        $roleCodes = $user->roles->pluck('code')->map(fn ($c) => strtoupper((string) $c))->values()->all();
        $permissionCodes = $this->resolveUserPermissionCodes($user);

        if (!$force && !$dryRun && $this->wasDispatchedToday($user, $todayStr)) {
            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roleCodes,
                'permissions_count' => count($permissionCodes),
                'status' => 'skipped',
                'reason' => 'Sudah dikirim hari ini',
                'tasks_count' => 0,
                'todo_created' => false,
                'email_sent' => false,
                'whatsapp_sent' => false,
            ];
        }

        $tasks = $this->collectTasksForUser($user, $permissionCodes, $today);
        $highestPriority = $this->resolveOverallPriority($tasks);
        $roleDisplay = $user->roles->pluck('name')->filter()->unique()->implode(' & ');
        if ($roleDisplay === '') {
            $roleDisplay = collect($roleCodes)
                ->map(fn ($code) => self::ROLE_LABELS[$code] ?? $code)
                ->unique()
                ->implode(' & ');
        }
        if ($roleDisplay === '') {
            $roleDisplay = 'Akses Permission (' . count($permissionCodes) . ' izin)';
        }

        if ($dryRun) {
            return [
                'user_id' => $user->id,
                'name' => $user->name,
                'email' => $user->email,
                'roles' => $roleCodes,
                'permissions' => $permissionCodes,
                'role_display' => $roleDisplay,
                'status' => 'dry_run',
                'priority' => $highestPriority,
                'tasks_count' => count($tasks),
                'tasks' => $tasks,
                'todo_created' => false,
                'email_sent' => false,
                'whatsapp_sent' => false,
            ];
        }

        $todo = $this->upsertDailyTodoCard($user, $roleCodes, $roleDisplay, $tasks, $highestPriority, $today);

        $notificationTitle = "To-Do List Hari Ini ({$roleDisplay}) - " . $today->translatedFormat('d M Y');
        $notificationBody = $this->buildShortSummary($tasks);

        if (Schema::hasTable('erp_notifications') && $this->isChannelEnabled($user, 'DAILY_TODO', 'IN_APP', true)) {
            ErpNotification::create([
                'user_id' => $user->id,
                'kind' => 'DAILY_TODO',
                'channel' => 'IN_APP',
                'shipment_id' => $todo->shipment_id,
                'title' => $notificationTitle,
                'body' => $notificationBody,
            ]);
        }

        $emailSent = false;
        if (
            is_string($user->email)
            && filter_var($user->email, FILTER_VALIDATE_EMAIL)
            && $this->isChannelEnabled($user, 'DAILY_TODO', 'EMAIL', true)
        ) {
            try {
                Mail::to($user->email)->send(new DailyRoleTodoMail($user, $roleDisplay, $tasks, $today, $todo));
                $emailSent = true;
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim email daily todo ke {$user->email}: " . $e->getMessage());
            }
        }

        $whatsappSent = false;
        $normalizedPhone = $this->normalizePhone($user->phone);
        if ($normalizedPhone !== '' && $this->isChannelEnabled($user, 'DAILY_TODO', 'WHATSAPP', true)) {
            try {
                $waMessage = $this->buildWhatsAppMessage($user, $roleDisplay, $tasks, $today);
                $waRes = app(MetaWabaService::class)->sendTextMessage($normalizedPhone, $waMessage);
                $whatsappSent = (bool) ($waRes['success'] ?? false);
            } catch (\Throwable $e) {
                Log::warning("Gagal mengirim WA daily todo ke {$user->phone}: " . $e->getMessage());
            }
        }

        AuditLog::record('DAILY_TODO_BRIEFING_SENT', 'User', $user->id, null, [
            'date' => $todayStr,
            'roles' => $roleCodes,
            'todo_id' => $todo->id,
            'tasks_count' => count($tasks),
            'email_sent' => $emailSent,
            'whatsapp_sent' => $whatsappSent,
        ]);

        return [
            'user_id' => $user->id,
            'name' => $user->name,
            'email' => $user->email,
            'roles' => $roleCodes,
            'role_display' => $roleDisplay,
            'status' => 'sent',
            'priority' => $highestPriority,
            'todo_id' => $todo->id,
            'tasks_count' => count($tasks),
            'todo_created' => true,
            'email_sent' => $emailSent,
            'whatsapp_sent' => $whatsappSent,
        ];
    }

    /**
     * Kumpulkan seluruh daftar kegiatan hari ini murni berdasarkan permission akses user + agenda kalender.
     *
     * @param  array<int, string>  $permissionCodes
     * @return array<int, array<string, mixed>>
     */
    public function collectTasksForUser(User $user, array $permissionCodes = [], ?Carbon $today = null): array
    {
        $today = ($today ?? now())->copy()->startOfDay();
        if (empty($permissionCodes)) {
            $permissionCodes = $this->resolveUserPermissionCodes($user);
        }

        $items = [];
        $pushAll = function (array $batch) use (&$items): void {
            foreach ($batch as $item) {
                $items[] = $item;
            }
        };

        // 1. Finance & Accounting (AR, AP, Pembayaran DO, Billing MPN G3, Expense, Payroll, Rekonsiliasi Bank)
        if ($this->hasAnyPerm($permissionCodes, [
            'finance.view', 'finance.manage', 'finance.invoice', 'finance.pay',
            'finance.bill', 'finance.ap_approve', 'accounting.view', 'accounting.manage',
        ])) {
            $pushAll($this->tasksForFinance($today));
        }

        // 2. Dokumen Pabean (Draft PIB/PEB, Verifikasi HS & Berkas)
        if ($this->hasAnyPerm($permissionCodes, ['document.view', 'document.create', 'document.edit', 'document.verify'])) {
            $pushAll($this->tasksForDocumentStaff($today));
        }

        // 3. Approval & Submit Dokumen Pabean ke CEISA 4.0 / NPD / SPJM
        if ($this->hasAnyPerm($permissionCodes, ['document.approve', 'document.submit', 'ceisa.submit', 'document.edit_after_ceisa'])) {
            $pushAll($this->tasksForDocumentSupervisor($today));
        }

        // 4. Delivery Order (DO) Pelayaran & Mitigasi Free Time / Demurrage
        if ($this->hasAnyPerm($permissionCodes, ['do.view', 'do.manage', 'do.process', 'do.release'])) {
            $pushAll($this->tasksForDeliveryOrder($today));
        }

        // 5. Traffic, Kedatangan Kapal ETA, Trucking Dispatch & Messenger
        if ($this->hasAnyPerm($permissionCodes, ['traffic.view', 'traffic.manage', 'traffic.process'])) {
            $pushAll($this->tasksForTraffic($today));
        }

        // 6. Pemeriksaan Fisik Lapangan (Behandle TPS) & Gate Out / POD
        if ($this->hasAnyPerm($permissionCodes, ['traffic.behandle', 'traffic.gateout'])) {
            $pushAll($this->tasksForFieldStaff($user, $today));
        }

        // 7. Account Manager / Sales (Kunjungan Klien, Quotation, Surat Kuasa PPJK, Shipment PIC)
        if ($this->hasAnyPerm($permissionCodes, ['crm.deal', 'crm.manage'])) {
            $pushAll($this->tasksForAccountManager($user, $today));
        }

        // 8. Customer Service & Komunikasi Omnichannel (Inbox WA/Email & Info Milestone)
        if ($this->hasAnyPerm($permissionCodes, ['crm.view', 'crm.manage'])) {
            $pushAll($this->tasksForCustomerService($user, $today));
        }

        // 9. HRM & Kepegawaian (Cuti, Lembur, Koreksi Absensi, PKWT H-14, Kasbon, Exit Clearance)
        if ($this->hasAnyPerm($permissionCodes, ['hrm.view', 'hrm.manage'])) {
            $pushAll($this->tasksForHumanResources($today));
        }

        // 10. Approval Stage Jump, Eskalasi Operasional & Diskon
        if ($this->hasAnyPerm($permissionCodes, ['workflow.rollback_stage', 'document.approve', 'ai.approve', 'crm.deal'])) {
            $pushAll($this->tasksForManager($today, $permissionCodes));
        }

        // 11. Ringkasan Eksekutif Finansial / Demurrage sesuai permission gabungan
        if ($this->hasAnyPerm($permissionCodes, ['dashboard.financial', 'ai.approve', 'setting.manage'])) {
            $pushAll($this->tasksForExecutiveSummary($today, $permissionCodes));
        }

        // 12. Sistem & Gateway CEISA 4.0 Error / Retry
        if ($this->hasAnyPerm($permissionCodes, ['setting.view', 'setting.manage', 'ceisa.submit'])) {
            $pushAll($this->tasksForAdmin($today));
        }

        // 13. Tugas Deadline & Pelanggaran SLA 11-Pos Pabean/Operasional berdasarkan permission tahap
        $pushAll($this->tasksForSlaDeadlines($permissionCodes));

        // 14. Agenda CalendarEvent pribadi hari ini (berlaku untuk semua user)
        $pushAll($this->tasksFromCalendar($user, $today));

        // Deduplikasi item identik apabila user memiliki kombinasi permission dari beberapa modul
        $unique = [];
        $seenKeys = [];
        foreach ($items as $item) {
            $dedupKey = $item['key'] ?? md5($item['label']);
            if (isset($seenKeys[$dedupKey])) {
                continue;
            }
            $seenKeys[$dedupKey] = true;
            $unique[] = $item;
        }

        // Urutkan berdasarkan urgensi tertinggi (URGENT -> HIGH -> MEDIUM -> LOW)
        $weight = ['URGENT' => 4, 'HIGH' => 3, 'MEDIUM' => 2, 'LOW' => 1];
        usort($unique, fn ($a, $b) => ($weight[$b['priority'] ?? 'MEDIUM'] ?? 2) <=> ($weight[$a['priority'] ?? 'MEDIUM'] ?? 2));

        // Fallback checklist rutin harian berdasarkan permission user apabila tidak ada item live spesifik hari ini
        if (empty($unique)) {
            $unique = $this->defaultRoutineTasksForPermissions($permissionCodes, $today);
        }

        return array_slice($unique, 0, 20);
    }

    /**
     * Resolve seluruh kode permission aktif yang dimiliki user (termasuk Super Admin bypass via allPermissions).
     *
     * @return array<int, string>
     */
    protected function resolveUserPermissionCodes(User $user): array
    {
        return $user->allPermissions()
            ->pluck('code')
            ->filter()
            ->map(fn ($c) => strtolower(trim((string) $c)))
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $userPermissions
     * @param  array<int, string>  $requiredAny
     */
    protected function hasAnyPerm(array $userPermissions, array $requiredAny): bool
    {
        foreach ($requiredAny as $perm) {
            if (in_array(strtolower($perm), $userPermissions, true)) {
                return true;
            }
        }

        return false;
    }

    /**
     * R-FIN: Piutang Invoice jatuh tempo/overdue, Hutang Vendor Bill jatuh tempo/pending AP, Permintaan DO Finance, Billing CEISA UNPAID, Expense.
     */
    protected function tasksForFinance(Carbon $today): array
    {
        $items = [];
        $upcomingBoundary = $today->copy()->addDays(3)->toDateString();

        // 1. Invoice Klien jatuh tempo <= H+3 atau overdue
        $dueInvoices = ClientInvoice::with('client')
            ->whereNotIn('status', ['PAID', 'VOID'])
            ->whereDate('jatuh_tempo', '<=', $upcomingBoundary)
            ->orderBy('jatuh_tempo')
            ->limit(6)
            ->get();

        foreach ($dueInvoices as $inv) {
            $dueDate = $inv->jatuh_tempo;
            $isOverdue = $dueDate && $dueDate->lt($today);
            $isDueToday = $dueDate && $dueDate->isSameDay($today);
            $tag = $isOverdue ? 'OVERDUE PIUTANG' : ($isDueToday ? 'PIUTANG JATUH TEMPO HARI INI' : 'PIUTANG H-3');
            $amount = number_format((float) ($inv->sisa_tagihan_idr > 0 ? $inv->sisa_tagihan_idr : $inv->total_tagihan_idr), 0, ',', '.');
            $clientName = $inv->client?->name ?? 'Klien';

            $items[] = [
                'key' => 'fin-inv-' . $inv->id,
                'category' => 'Piutang Klien',
                'priority' => $isOverdue || $isDueToday ? 'URGENT' : 'HIGH',
                'label' => "[{$tag}] {$inv->invoice_no} - {$clientName} (Rp {$amount}, JT: " . ($dueDate?->format('d/m/Y') ?? '-') . ')',
                'url' => $this->safeRoute('finance.invoices.index'),
                'shipment_id' => $inv->shipment_id,
            ];
        }

        // 2. Hutang Vendor Bill jatuh tempo <= H+3 atau menunggu AP approval
        $dueBills = VendorBill::with('shipment')
            ->where('status', '!=', 'PAID')
            ->where(function ($q) use ($upcomingBoundary) {
                $q->where('status', 'PENDING')
                  ->orWhereDate('due_date', '<=', $upcomingBoundary);
            })
            ->orderBy('due_date')
            ->limit(6)
            ->get();

        foreach ($dueBills as $bill) {
            $dueDate = $bill->due_date;
            $isOverdue = $dueDate && $dueDate->lt($today);
            $isDueToday = $dueDate && $dueDate->isSameDay($today);
            $tag = $bill->status === 'PENDING'
                ? 'HUTANG PERLU APPROVAL'
                : ($isOverdue ? 'OVERDUE HUTANG VENDOR' : ($isDueToday ? 'HUTANG JATUH TEMPO HARI INI' : 'HUTANG VENDOR H-3'));
            $amount = number_format((float) $bill->amount, 0, ',', '.');
            $ref = $bill->ref_no ?: ($bill->shipment?->project_no ?? 'Tanpa Ref');

            $items[] = [
                'key' => 'fin-bill-' . $bill->id,
                'category' => 'Hutang Vendor',
                'priority' => $isOverdue || $isDueToday ? 'URGENT' : 'HIGH',
                'label' => "[{$tag}] {$ref} ({$bill->vendor_type_label}) - Rp {$amount}" . ($dueDate ? ', JT: ' . $dueDate->format('d/m/Y') : ''),
                'url' => $this->safeRoute('finance.bills.index'),
                'shipment_id' => $bill->shipment_id,
            ];
        }

        // 3. Permintaan Bayar DO (FINANCE_PAY) yang belum dibayar
        $doPayments = DoPaymentRequest::with('shipment')
            ->where('payment_option', DoPaymentRequest::OPTION_FINANCE_PAY)
            ->whereIn('status', ['PENDING', 'APPROVED'])
            ->whereNull('paid_at')
            ->limit(4)
            ->get();

        foreach ($doPayments as $dp) {
            $amount = number_format((float) $dp->amount_idr, 0, ',', '.');
            $proj = $dp->shipment?->project_no ?? '-';
            $items[] = [
                'key' => 'fin-dopay-' . $dp->id,
                'category' => 'Penebusan DO',
                'priority' => 'HIGH',
                'label' => "[BAYAR DO PELAYARAN] {$dp->request_no} ({$proj} • {$dp->vendor_name}) senilai Rp {$amount}",
                'url' => $this->safeRoute('finance.index'),
                'shipment_id' => $dp->shipment_id,
            ];
        }

        // 4. Billing MPN G3 Pabean belum disetor
        $unpaidBillings = CeisaDocument::where('status_billing', 'UNPAID')
            ->whereNotNull('kode_billing')
            ->orderBy('tgl_jatuh_tempo_billing')
            ->limit(4)
            ->get();

        foreach ($unpaidBillings as $doc) {
            $amount = number_format((float) $doc->total_billing, 0, ',', '.');
            $items[] = [
                'key' => 'fin-mpn-' . $doc->id,
                'category' => 'Billing Pabean',
                'priority' => 'URGENT',
                'label' => "[SETOR BILLING MPN G3] Kode {$doc->kode_billing} (Aju {$doc->nomor_aju}) - Rp {$amount}",
                'url' => $this->safeRoute('finance.tax.index'),
                'shipment_id' => null,
            ];
        }

        // 5. Pengajuan Expense operasional menunggu pencairan
        $pendingExpenses = ExpenseRequest::whereIn('status', ['PENDING', 'APPROVED'])->limit(3)->get();
        foreach ($pendingExpenses as $exp) {
            $amount = number_format((float) $exp->amount_idr, 0, ',', '.');
            $items[] = [
                'key' => 'fin-exp-' . $exp->id,
                'category' => 'Expense Operasional',
                'priority' => 'MEDIUM',
                'label' => "[EXPENSE {$exp->status}] {$exp->request_no} ({$exp->requester_division}) - Rp {$amount}",
                'url' => $this->safeRoute('finance.approvals.index'),
                'shipment_id' => $exp->shipment_id,
            ];
        }

        // 6. Pengajuan Payroll dari HRD menunggu pencairan Finance
        if (Schema::hasTable('payroll_runs') && Schema::hasColumn('payroll_runs', 'requested_to_finance_at')) {
            $pendingPayrolls = \App\Models\PayrollRun::whereNotNull('requested_to_finance_at')
                ->whereNull('paid_recap_at')
                ->orderBy('period')
                ->limit(3)
                ->get();
            foreach ($pendingPayrolls as $pr) {
                $items[] = [
                    'key' => 'fin-pay-' . $pr->id,
                    'category' => 'Approval Payroll HRD',
                    'priority' => 'HIGH',
                    'label' => "[PENCAIRAN PAYROLL] Periode {$pr->period} menunggu pembayaran & upload bukti transfer Finance",
                    'url' => $this->safeRoute('finance.approvals.index'),
                    'shipment_id' => null,
                ];
            }
        }

        // 7. Mutasi Rekening Bank (BCA / Mandiri) yang belum direkonsiliasi
        if (Schema::hasTable('bank_statement_lines')) {
            $unmatchedBank = \App\Models\BankStatementLine::where('match_status', 'UNMATCHED')->count();
            if ($unmatchedBank > 0) {
                $items[] = [
                    'key' => 'fin-recon-' . $today->toDateString(),
                    'category' => 'Rekonsiliasi Bank',
                    'priority' => 'MEDIUM',
                    'label' => "[REKONSILIASI BANK] {$unmatchedBank} mutasi BCA/Mandiri belum cocok dengan transaksi ERP",
                    'url' => $this->safeRoute('finance.cash-bank.recon.index'),
                    'shipment_id' => null,
                ];
            }
        }

        return $items;
    }

    /**
     * R-FLD: Kegiatan ke lapangan (Pemeriksaan Fisik / Behandle TPS, Kontainer siap Gate Out / serah terima POD).
     */
    protected function tasksForFieldStaff(User $user, Carbon $today): array
    {
        $items = [];
        $todayEnd = $today->copy()->endOfDay();

        // 1. Pemeriksaan fisik (Behandle / SPJM) di pelabuhan/TPS hari ini atau tertunda
        $inspections = Shipment::withoutGlobalScopes()
            ->with(['client'])
            ->whereNull('closed_at')
            ->where(function ($q) use ($todayEnd) {
                $q->where('spjm_received', true)
                  ->orWhere('status_tahap', 'INSPECTION_CUSTOMS')
                  ->orWhere(function ($sq) use ($todayEnd) {
                      $sq->whereNotNull('inspection_scheduled_at')
                         ->where('inspection_scheduled_at', '<=', $todayEnd);
                  });
            })
            ->orderBy('inspection_scheduled_at')
            ->limit(6)
            ->get();

        foreach ($inspections as $shp) {
            $sched = $shp->inspection_scheduled_at ? Carbon::parse($shp->inspection_scheduled_at)->format('d/m H:i') : 'Segera di TPS';
            $clientName = $shp->client?->name ?? '-';
            $items[] = [
                'key' => 'fld-insp-' . $shp->id,
                'category' => 'Lapangan / Behandle',
                'priority' => 'URGENT',
                'label' => "[KE LAPANGAN: BEHANDLE TPS] {$shp->project_no} • {$clientName} (Kontainer: " . ($shp->nomor_kontainer ?: '-') . ", Jadwal: {$sched})",
                'url' => $this->safeRoute('core.traffic.index'),
                'shipment_id' => $shp->id,
            ];
        }

        // 2. Pengawasan Gate-Out TPS & Upload Berita Acara POD di lapangan (paralel dengan DO)
        $gateOutQueue = Shipment::withoutGlobalScopes()
            ->with(['client'])
            ->whereNull('closed_at')
            ->whereIn('status_tahap', ['CEISA_SUBMITTED', 'BILLING_ISSUED', 'DO_PROCESSING', 'DO_REQUESTED', 'DO_RELEASED', 'TRAFFIC_SPPB', 'SPPB_RELEASED', 'GATE_OUT'])
            ->orderBy('free_time_expired_at')
            ->limit(5)
            ->get();

        foreach ($gateOutQueue as $shp) {
            $aksi = $shp->status_tahap === 'GATE_OUT' ? 'KONFIRMASI POD LAPANGAN' : 'KAWAL GATE OUT TPS';
            $items[] = [
                'key' => 'fld-gate-' . $shp->id,
                'category' => 'Lapangan / TPS',
                'priority' => 'HIGH',
                'label' => "[{$aksi}] {$shp->project_no} • {$shp->pelabuhan_bongkar} (Supir/Nopol: " . ($shp->truck_plate_number ?: 'Belum input') . ')',
                'url' => $this->safeRoute('core.traffic.index'),
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * R-TRF: Kedatangan kapal (ETA hari ini), Traffic Hold / Jalur Merah / Notul, SPPB siap kirim armada.
     */
    protected function tasksForTraffic(Carbon $today): array
    {
        $items = [];

        // 1. Traffic Hold / Jalur Merah / SPJM / NHI
        $holds = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->where(function ($q) {
                $q->where('status_tahap', 'TRAFFIC_HOLD')
                  ->orWhere('customs_channel', 'MERAH')
                  ->orWhere('nhi_received', true)
                  ->orWhere('npd_received', true);
            })
            ->limit(5)
            ->get();

        foreach ($holds as $shp) {
            $items[] = [
                'key' => 'trf-hold-' . $shp->id,
                'category' => 'Traffic Hold / Jalur',
                'priority' => 'URGENT',
                'label' => "[ESKALASI TRAFFIC HOLD] {$shp->project_no} ({$shp->client?->name}) - Jalur: " . ($shp->customs_channel ?: 'Periksa'),
                'url' => $this->safeRoute('core.traffic.index'),
                'shipment_id' => $shp->id,
            ];
        }

        // 2. Alert ETA HIGH (<= H-1: Overdue, Hari Ini, Besok / H-1) otomatis masuk To-Do List Tim Traffic
        foreach ($this->collectHighEtaAlertTasks($today, 'trf', $this->safeRoute('core.traffic.index'), 8) as $etaTask) {
            $items[] = $etaTask;
        }

        // 3. Armada / Gate Out (berjalan paralel dengan proses DO)
        $readyTrucks = Shipment::withoutGlobalScopes()
            ->whereNull('closed_at')
            ->whereIn('status_tahap', ['CEISA_SUBMITTED', 'BILLING_ISSUED', 'DO_PROCESSING', 'DO_REQUESTED', 'DO_RELEASED', 'TRAFFIC_SPPB', 'SPPB_RELEASED'])
            ->whereNull('gate_out_at')
            ->orderBy('free_time_expired_at')
            ->limit(5)
            ->get();

        foreach ($readyTrucks as $shp) {
            $items[] = [
                'key' => 'trf-dispatch-' . $shp->id,
                'category' => 'Dispatch Armada',
                'priority' => 'HIGH',
                'label' => "[TUGASKAN TRUCKING & GATE OUT] {$shp->project_no} (Kontainer: " . ($shp->nomor_kontainer ?: '-') . ')',
                'url' => $this->safeRoute('core.traffic.index'),
                'shipment_id' => $shp->id,
            ];
        }

        // 4. Tugas kurir / messenger aktif yang belum selesai kirim/ambil
        if (Schema::hasTable('messenger_tasks')) {
            $openMessenger = \App\Models\MessengerTask::whereNotIn('status', ['DELIVERED', 'COLLECTED', 'DONE'])
                ->limit(4)
                ->get();
            foreach ($openMessenger as $mt) {
                $items[] = [
                    'key' => 'trf-msg-' . $mt->id,
                    'category' => 'Messenger / Kurir',
                    'priority' => 'MEDIUM',
                    'label' => "[MONITOR MESSENGER ({$mt->status})] {$mt->task_no} • {$mt->destination}",
                    'url' => $this->safeRoute('core.traffic.ops'),
                    'shipment_id' => $mt->shipment_id,
                ];
            }
        }

        return $items;
    }

    /**
     * R-DO: Penebusan DO pelayaran, Alert ETA HIGH (<= H-1), & kontainer mendekati batas Free Time (<= H-3).
     */
    protected function tasksForDeliveryOrder(Carbon $today): array
    {
        $items = [];
        $freeTimeBoundary = $today->copy()->addDays(3)->toDateString();

        // 0. Alert ETA HIGH (<= H-1) otomatis masuk To-Do List Tim DO (sedangkan >= H-2 tetap alert MEDIUM di dashboard)
        foreach ($this->collectHighEtaAlertTasks($today, 'do', $this->safeRoute('core.do.index'), 8) as $etaTask) {
            $items[] = $etaTask;
        }

        // 1. Kritis Free Time (demurrage <= H-3)
        $urgentFreeTime = Shipment::withoutGlobalScopes()
            ->with(['client', 'shippingVendor'])
            ->whereNull('closed_at')
            ->whereNotNull('free_time_expired_at')
            ->whereDate('free_time_expired_at', '<=', $freeTimeBoundary)
            ->where(function ($q) {
                $q->whereNull('status_do')->orWhere('status_do', '!=', 'DO_RELEASED');
            })
            ->orderBy('free_time_expired_at')
            ->limit(6)
            ->get();

        foreach ($urgentFreeTime as $shp) {
            $daysLeft = (int) $today->diffInDays(Carbon::parse($shp->free_time_expired_at)->startOfDay(), false);
            $sisaText = $daysLeft < 0 ? 'TERLAMBAT ' . abs($daysLeft) . ' HARI' : ($daysLeft === 0 ? 'BERAKHIR HARI INI' : "H-{$daysLeft}");
            $items[] = [
                'key' => 'do-ft-' . $shp->id,
                'category' => 'Mitigasi Demurrage & DO',
                'priority' => $daysLeft <= 1 ? 'URGENT' : 'HIGH',
                'label' => "[TEBUS DO URGENT • {$sisaText}] {$shp->project_no} • BL: {$shp->nomor_bl_awb} ({$shp->shippingVendor?->name})",
                'url' => $this->safeRoute('core.do.index'),
                'shipment_id' => $shp->id,
            ];
        }

        // 2. Shipment berada di tahap BILLING_ISSUED / DO_PROCESSING menunggu DO release
        $doPending = Shipment::withoutGlobalScopes()
            ->with('shippingVendor')
            ->whereNull('closed_at')
            ->where(function ($q) {
                $q->whereIn('status_tahap', ['BILLING_ISSUED', 'DO_PROCESSING'])
                  ->orWhereIn('status_do', ['PENDING_REQUEST', 'EMAIL_SENT']);
            })
            ->limit(5)
            ->get();

        foreach ($doPending as $shp) {
            $items[] = [
                'key' => 'do-proc-' . $shp->id,
                'category' => 'Penebusan DO',
                'priority' => 'HIGH',
                'label' => "[FOLLOW UP RILIS DO PELAYARAN] {$shp->project_no} • Status DO: " . ($shp->status_do ?: 'PENDING') . " ({$shp->shippingVendor?->name})",
                'url' => $this->safeRoute('core.do.index'),
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * R-DOC: Verifikasi berkas, HS Code & penyusunan Draft PIB/PEB.
     */
    protected function tasksForDocumentStaff(Carbon $today): array
    {
        $items = [];

        $shipments = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->whereIn('status_tahap', ['DOC_COLLECTING', 'HS_DETECTED', 'DOC_READY'])
            ->orderBy('eta_date')
            ->limit(6)
            ->get();

        foreach ($shipments as $shp) {
            $items[] = [
                'key' => 'doc-shp-' . $shp->id,
                'category' => 'Dokumen Pabean',
                'priority' => 'HIGH',
                'label' => "[SUSUN / VERIFIKASI BERKAS ({$shp->status_tahap})] {$shp->project_no} - {$shp->client?->name}",
                'url' => $this->safeRoute('core.document.index'),
                'shipment_id' => $shp->id,
            ];
        }

        $ceisaDrafts = CeisaDocument::whereIn('status', ['DRAFT', 'REJECT'])
            ->latest('updated_at')
            ->limit(5)
            ->get();

        foreach ($ceisaDrafts as $doc) {
            $jenis = $doc->jenis_dokumen === '30' ? 'BC 3.0 PEB' : 'BC 2.0 PIB';
            $isReject = $doc->status === 'REJECT';
            $items[] = [
                'key' => 'doc-ceisa-' . $doc->id,
                'category' => 'CEISA Draft',
                'priority' => $isReject ? 'URGENT' : 'MEDIUM',
                'label' => '[' . ($isReject ? 'PERBAIKI REJECT CEISA' : 'FINALISASI DRAFT') . "] {$jenis} Aju {$doc->nomor_aju} ({$doc->nama_perusahaan_lokal})",
                'url' => $this->safeRoute($doc->jenis_dokumen === '30' ? 'bc30.index' : 'bc20.index'),
                'shipment_id' => null,
            ];
        }

        return $items;
    }

    /**
     * R-DOC-SPV: Review/Approval dokumen pabean sebelum kirim CEISA 4.0 & tindak lanjut NPD/SPJM.
     */
    protected function tasksForDocumentSupervisor(Carbon $today): array
    {
        $items = [];

        $readyDocs = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->where('status_tahap', 'DOC_READY')
            ->limit(5)
            ->get();

        foreach ($readyDocs as $shp) {
            $items[] = [
                'key' => 'spv-approve-' . $shp->id,
                'category' => 'Approval Dokumen',
                'priority' => 'URGENT',
                'label' => "[APPROVAL & KIRIM CEISA 4.0] {$shp->project_no} - {$shp->client?->name} siap submit DJBC",
                'url' => $this->safeRoute('core.document.index'),
                'shipment_id' => $shp->id,
            ];
        }

        $ceisaReviews = CeisaDocument::whereIn('status', ['DRAFT', 'REJECT', 'SUBMISSION_PENDING_RETRY'])
            ->limit(5)
            ->get();

        foreach ($ceisaReviews as $doc) {
            $jenis = $doc->jenis_dokumen === '30' ? 'BC 3.0' : 'BC 2.0';
            $items[] = [
                'key' => 'spv-ceisa-' . $doc->id,
                'category' => 'Review CEISA',
                'priority' => $doc->status === 'DRAFT' ? 'HIGH' : 'URGENT',
                'label' => "[REVIEW {$jenis} • {$doc->status}] Aju {$doc->nomor_aju} - {$doc->nama_perusahaan_lokal}",
                'url' => $this->safeRoute($doc->jenis_dokumen === '30' ? 'bc30.index' : 'bc20.index'),
                'shipment_id' => null,
            ];
        }

        $npdShipments = Shipment::withoutGlobalScopes()
            ->whereNull('closed_at')
            ->where(fn ($q) => $q->where('npd_received', true)->orWhere('spjm_received', true))
            ->limit(4)
            ->get();

        foreach ($npdShipments as $shp) {
            $items[] = [
                'key' => 'spv-npd-' . $shp->id,
                'category' => 'Respon Bea Cukai',
                'priority' => 'URGENT',
                'label' => "[RESPON NPD / SPJM PABEAN] {$shp->project_no} perlu verifikasi kelengkapan respon DJBC",
                'url' => $this->safeRoute('core.document.index'),
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * R-AM: Kunjungan/Follow-up klien lapangan, Surat Kuasa PPJK kadaluarsa <= H-14, Quotation pending, Shipment PIC.
     */
    protected function tasksForAccountManager(User $user, Carbon $today): array
    {
        $items = [];
        $skBoundary = $today->copy()->addDays(14)->toDateString();

        // 1. Follow up hasil SalesVisit sebelumnya atau jadwal kunjungan klien
        $visits = SalesVisit::with('client')
            ->where('sales_user_id', $user->id)
            ->whereIn('result_status', ['FOLLOW_UP_REQUIRED', 'NEEDS_QUOTATION'])
            ->latest('check_in_time')
            ->limit(5)
            ->get();

        foreach ($visits as $visit) {
            $labelTag = $visit->result_status === 'NEEDS_QUOTATION' ? 'BUAT QUOTATION KLIEN' : 'FOLLOW UP KUNJUNGAN';
            $items[] = [
                'key' => 'am-visit-' . $visit->id,
                'category' => 'Sales & Kunjungan',
                'priority' => 'HIGH',
                'label' => "[{$labelTag}] {$visit->client?->name} (Kunjungan " . ($visit->check_in_time?->format('d/m') ?? '-') . ')',
                'url' => $this->safeRoute('crm.sales-visits.index'),
                'shipment_id' => null,
            ];
        }

        // 2. Quotation masih DRAFT/SENT atau segera kadaluarsa
        $quotations = Quotation::with('client')
            ->whereIn('status', ['DRAFT', 'SENT'])
            ->whereDate('valid_until', '<=', $today->copy()->addDays(5)->toDateString())
            ->limit(4)
            ->get();

        foreach ($quotations as $quo) {
            $items[] = [
                'key' => 'am-quo-' . $quo->id,
                'category' => 'Quotation Pipeline',
                'priority' => 'MEDIUM',
                'label' => "[FOLLOW UP PENAWARAN] {$quo->quotation_no} - {$quo->client?->name} (Berlaku s/d " . ($quo->valid_until?->format('d/m/Y') ?? '-') . ')',
                'url' => $this->safeRoute('crm.quotations.index'),
                'shipment_id' => null,
            ];
        }

        // 3. Surat Kuasa PPJK Klien kadaluarsa <= H-14
        $expiringClients = Client::where('is_active', true)
            ->whereNotNull('surat_kuasa_expired_at')
            ->whereDate('surat_kuasa_expired_at', '<=', $skBoundary)
            ->limit(4)
            ->get();

        foreach ($expiringClients as $client) {
            $items[] = [
                'key' => 'am-sk-' . $client->id,
                'category' => 'Legalitas Klien',
                'priority' => 'HIGH',
                'label' => "[PERPANJANG SURAT KUASA PPJK] {$client->name} (Exp: " . Carbon::parse($client->surat_kuasa_expired_at)->format('d/m/Y') . ')',
                'url' => $this->safeRoute('crm.index'),
                'shipment_id' => null,
            ];
        }

        // 4. Shipment aktif milik AM
        $myShipments = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->where(function ($q) use ($user) {
                $q->where('created_by_user_id', $user->id)
                  ->orWhereHas('pics', fn ($pq) => $pq->where('user_id', $user->id));
            })
            ->limit(4)
            ->get();

        foreach ($myShipments as $shp) {
            $items[] = [
                'key' => 'am-shp-' . $shp->id,
                'category' => 'Monitoring Klien',
                'priority' => 'MEDIUM',
                'label' => "[UPDATE PROGRES KLIEN] {$shp->project_no} ({$shp->client?->name}) - Tahap: {$shp->status_tahap}",
                'url' => $this->safeRoute('core.tracking.index'),
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * R-CS: Inbox percakapan WhatsApp/Omnichannel OPEN & PENDING + info update milestone shipment untuk klien.
     */
    protected function tasksForCustomerService(User $user, Carbon $today): array
    {
        $items = [];

        $openChats = CrmConversation::with('contact')
            ->whereIn('status', ['OPEN', 'PENDING'])
            ->orderByDesc('last_message_at')
            ->limit(6)
            ->get();

        foreach ($openChats as $conv) {
            $sender = $conv->contact?->name ?: ($conv->contact?->phone ?? 'Kontak Klien');
            $items[] = [
                'key' => 'cs-chat-' . $conv->id,
                'category' => 'Omnichannel Inbox',
                'priority' => $conv->status === 'OPEN' ? 'HIGH' : 'MEDIUM',
                'label' => "[BALAS PESAN {$conv->status}] {$sender} di Inbox Omnichannel",
                'url' => $this->safeRoute('inbox.index'),
                'shipment_id' => null,
            ];
        }

        $milestones = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->whereIn('status_tahap', ['BILLING_ISSUED', 'DO_RELEASED', 'TRAFFIC_SPPB', 'TRAFFIC_HOLD'])
            ->latest('updated_at')
            ->limit(4)
            ->get();

        foreach ($milestones as $shp) {
            $items[] = [
                'key' => 'cs-info-' . $shp->id,
                'category' => 'Info Klien',
                'priority' => $shp->status_tahap === 'TRAFFIC_HOLD' ? 'URGENT' : 'MEDIUM',
                'label' => "[KIRIM UPDATE KE KLIEN] {$shp->project_no} ({$shp->client?->name}) - Status: {$shp->status_tahap}",
                'url' => $this->safeRoute('whatsapp.index'),
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * R-HR: Approval Cuti, Lembur, Koreksi Absensi, Kasbon karyawan, dan kontrak PKWT jatuh tempo <= H-14.
     */
    protected function tasksForHumanResources(Carbon $today): array
    {
        $items = [];

        $pendingLeaves = LeaveRequest::with('employee')->pending()->limit(5)->get();
        foreach ($pendingLeaves as $leave) {
            $items[] = [
                'key' => 'hr-leave-' . $leave->id,
                'category' => 'Approval Cuti',
                'priority' => 'HIGH',
                'label' => "[APPROVE CUTI/IZIN] {$leave->employee?->full_name} ({$leave->kind}, " . ($leave->from_date?->format('d/m') ?? '-') . ' s/d ' . ($leave->to_date?->format('d/m') ?? '-') . ')',
                'url' => $this->safeRoute('hrm.index'),
                'shipment_id' => null,
            ];
        }

        $pendingOvertimes = OvertimeRequest::with('employee')->pending()->limit(4)->get();
        foreach ($pendingOvertimes as $ot) {
            $items[] = [
                'key' => 'hr-ot-' . $ot->id,
                'category' => 'Approval Lembur',
                'priority' => 'MEDIUM',
                'label' => "[VERIFIKASI LEMBUR] {$ot->employee?->full_name} ({$ot->hours} jam, " . ($ot->work_date?->format('d/m/Y') ?? '-') . ')',
                'url' => $this->safeRoute('hrm.index'),
                'shipment_id' => null,
            ];
        }

        $pendingCorrections = AttendanceCorrection::with('employee')->pending()->limit(4)->get();
        foreach ($pendingCorrections as $corr) {
            $items[] = [
                'key' => 'hr-corr-' . $corr->id,
                'category' => 'Koreksi Absensi',
                'priority' => 'MEDIUM',
                'label' => "[KOREKSI ABSENSI] {$corr->employee?->full_name} tgl " . ($corr->correction_date?->format('d/m/Y') ?? '-'),
                'url' => $this->safeRoute('hrm.index'),
                'shipment_id' => null,
            ];
        }

        $expiringContracts = EmploymentContract::with('employee')->expiringSoon(14)->limit(5)->get();
        foreach ($expiringContracts as $contract) {
            $items[] = [
                'key' => 'hr-pkwt-' . $contract->id,
                'category' => 'Kontrak PKWT',
                'priority' => 'HIGH',
                'label' => "[KONTRAK PKWT AKAN BERAKHIR] {$contract->employee?->full_name} ({$contract->number}, Akhir: " . ($contract->end_date?->format('d/m/Y') ?? '-') . ')',
                'url' => $this->safeRoute('hrm.index'),
                'shipment_id' => null,
            ];
        }

        $pendingCashAdvances = CashAdvance::with('employee')->pendingApproval()->limit(3)->get();
        foreach ($pendingCashAdvances as $ca) {
            $items[] = [
                'key' => 'hr-ca-' . $ca->id,
                'category' => 'Kasbon Karyawan',
                'priority' => 'MEDIUM',
                'label' => "[APPROVAL KASBON] {$ca->employee?->full_name} ({$ca->formatted_amount})",
                'url' => $this->safeRoute('hrm.index'),
                'shipment_id' => null,
            ];
        }

        if (Schema::hasTable('exit_clearances')) {
            $pendingExits = \App\Models\ExitClearance::with('employee')
                ->where('status', '!=', 'CLEARED')
                ->limit(3)
                ->get();
            foreach ($pendingExits as $ex) {
                $items[] = [
                    'key' => 'hr-exit-' . $ex->id,
                    'category' => 'Exit Clearance',
                    'priority' => 'MEDIUM',
                    'label' => "[EXIT CLEARANCE] {$ex->employee?->full_name} - Status: {$ex->status}",
                    'url' => $this->safeRoute('hrm.ops.index'),
                    'shipment_id' => null,
                ];
            }
        }

        return $items;
    }

    /**
     * Approval Operasional: Stage Jump, Diskon Penawaran, dan Eskalasi Hold / Free Time kritis sesuai permission.
     *
     * @param  array<int, string>  $permissionCodes
     */
    protected function tasksForManager(Carbon $today, array $permissionCodes = []): array
    {
        $items = [];

        if ($this->hasAnyPerm($permissionCodes, ['workflow.rollback_stage', 'document.approve', 'ai.approve'])) {
            $jumps = ProjectJumpRequest::with('shipment')->where('status', 'PENDING')->limit(5)->get();
            foreach ($jumps as $jmp) {
                $items[] = [
                    'key' => 'mgr-jmp-' . $jmp->id,
                    'category' => 'Approval Stage Jump',
                    'priority' => 'URGENT',
                    'label' => "[APPROVAL LOMPAT TAHAP] {$jmp->shipment?->project_no} ({$jmp->from_stage} → {$jmp->to_stage})",
                    'url' => $this->safeRoute('core.import.jump-requests.index'),
                    'shipment_id' => $jmp->shipment_id,
                ];
            }
        }

        if ($this->hasAnyPerm($permissionCodes, ['crm.deal', 'ai.approve'])) {
            $discounts = Quotation::with('client')->where('discount_approval_status', 'PENDING_APPROVAL')->limit(4)->get();
            foreach ($discounts as $q) {
                $items[] = [
                    'key' => 'mgr-disc-' . $q->id,
                    'category' => 'Approval Diskon',
                    'priority' => 'HIGH',
                    'label' => "[APPROVAL DISKON QUOTATION] {$q->quotation_no} - {$q->client?->name}",
                    'url' => $this->safeRoute('crm.quotations.index'),
                    'shipment_id' => null,
                ];
            }
        }

        if ($this->hasAnyPerm($permissionCodes, ['workflow.rollback_stage', 'ai.approve', 'document.approve'])) {
            $criticalShipments = Shipment::withoutGlobalScopes()
                ->whereNull('closed_at')
                ->where(function ($q) use ($today) {
                    $q->where('status_tahap', 'TRAFFIC_HOLD')
                      ->orWhereDate('free_time_expired_at', '<=', $today->copy()->addDays(2)->toDateString());
                })
                ->limit(5)
                ->get();

            foreach ($criticalShipments as $shp) {
                $items[] = [
                    'key' => 'mgr-crit-' . $shp->id,
                    'category' => 'Eskalasi Operasional',
                    'priority' => 'URGENT',
                    'label' => "[ESKALASI SLA/HOLD] {$shp->project_no} (Tahap: {$shp->status_tahap})",
                    'url' => $this->safeRoute('core.tracking.index'),
                    'shipment_id' => $shp->id,
                ];
            }
        }

        return $items;
    }

    /**
     * Deteksi pekerjaan yang melewati / mendekati deadline SLA (Pabean, Billing, DO, Traffic)
     * murni berdasarkan permission tahap yang dimiliki user.
     *
     * @param  array<int, string>  $permissionCodes
     * @return array<int, array<string, mixed>>
     */
    protected function tasksForSlaDeadlines(array $permissionCodes): array
    {
        $items = [];
        $stagePermissionMap = [
            'R-DOC' => ['document.view', 'document.create', 'document.edit', 'document.verify', 'document.approve', 'document.submit', 'ceisa.submit'],
            'R-DOC-SPV' => ['document.approve', 'document.submit', 'ceisa.submit', 'document.edit_after_ceisa'],
            'R-FIN' => ['finance.view', 'finance.manage', 'finance.invoice', 'finance.pay', 'finance.bill'],
            'R-DO' => ['do.view', 'do.manage', 'do.process', 'do.release'],
            'R-TRF' => ['traffic.view', 'traffic.manage', 'traffic.process', 'traffic.behandle', 'traffic.gateout'],
            'R-FLD' => ['traffic.behandle', 'traffic.gateout', 'traffic.view'],
        ];
        $isExecutiveEscalation = $this->hasAnyPerm($permissionCodes, ['workflow.rollback_stage', 'ai.approve', 'setting.manage'])
            || ($this->hasAnyPerm($permissionCodes, ['dashboard.financial']) && $this->hasAnyPerm($permissionCodes, ['document.view', 'traffic.view', 'do.view']));

        $activeShipments = Shipment::withoutGlobalScopes()
            ->with('client')
            ->whereNull('closed_at')
            ->latest('updated_at')
            ->limit(40)
            ->get();

        foreach ($activeShipments as $shp) {
            $meta = $shp->current_stage_meta;
            $stageRole = strtoupper((string) ($meta['role'] ?? 'R-DOC'));
            $stageTitle = (string) ($meta['title'] ?? $shp->status_tahap);
            $targetHours = (int) ($meta['sla_hours'] ?? 8);
            $slaStatus = $shp->sla_status;

            if (!in_array($slaStatus, ['late', 'warn'], true)) {
                continue;
            }

            $requiredStagePerms = $stagePermissionMap[$stageRole] ?? ['document.view'];
            $permMatches = $this->hasAnyPerm($permissionCodes, $requiredStagePerms)
                || ($isExecutiveEscalation && $slaStatus === 'late');

            if (!$permMatches) {
                continue;
            }

            $tag = $slaStatus === 'late' ? 'DEADLINE SLA TERLEWAT' : 'MENDEKATI DEADLINE SLA';
            $elapsed = $shp->updated_at ? (int) max(0, $shp->updated_at->diffInHours(now())) : 0;
            $clientName = $shp->client?->name ?? '-';
            $routeName = match ($stageRole) {
                'R-DO' => 'core.do.index',
                'R-TRF', 'R-FLD' => 'core.traffic.index',
                'R-FIN' => 'finance.invoices.index',
                default => 'core.tracking.index',
            };

            $items[] = [
                'key' => 'sla-' . $shp->id . '-' . $stageRole,
                'category' => 'Deadline SLA Pabean & Ops',
                'priority' => $slaStatus === 'late' ? 'URGENT' : 'HIGH',
                'label' => "[{$tag}] {$shp->project_no} ({$clientName}) - Tahap {$stageTitle} ({$elapsed}j / batas {$targetHours}j)",
                'url' => $this->safeRoute($routeName),
                'shipment_id' => $shp->id,
            ];
        }

        // Dokumen PIB/PEB dengan permintaan revisi atau menunggu approval berdasarkan permission dokumen
        if (
            Schema::hasColumn('shipments', 'doc_review_status')
            && $this->hasAnyPerm($permissionCodes, ['document.view', 'document.edit', 'document.approve', 'document.submit', 'workflow.rollback_stage'])
        ) {
            $reviewQueue = Shipment::withoutGlobalScopes()
                ->with('client')
                ->whereNull('closed_at')
                ->whereIn('doc_review_status', ['PENDING_REVIEW', 'REVISION_REQUESTED'])
                ->limit(5)
                ->get();

            foreach ($reviewQueue as $shp) {
                $isRevision = $shp->doc_review_status === 'REVISION_REQUESTED';
                $tag = $isRevision ? 'REVISI REVIEW PIB/PEB' : 'APPROVAL REVIEW PIB/PEB';
                $items[] = [
                    'key' => 'doc-rev-' . $shp->id,
                    'category' => 'Review Pabean PIB/PEB',
                    'priority' => $isRevision ? 'URGENT' : 'HIGH',
                    'label' => "[{$tag}] {$shp->project_no} ({$shp->client?->name}) menunggu tindak lanjut & approval sebelum submit CEISA",
                    'url' => route('core.document.review', $shp->id),
                    'shipment_id' => $shp->id,
                ];
            }
        }

        return $items;
    }

    /**
     * Ringkasan eksekutif (Approval strategis, piutang/hutang overdue, demurrage <= H-1) sesuai permission.
     *
     * @param  array<int, string>  $permissionCodes
     */
    protected function tasksForExecutiveSummary(Carbon $today, array $permissionCodes = []): array
    {
        $items = [];

        if ($this->hasAnyPerm($permissionCodes, ['finance.view', 'finance.invoice', 'dashboard.financial'])) {
            $overdueReceivables = ClientInvoice::whereNotIn('status', ['PAID', 'VOID'])
                ->whereDate('jatuh_tempo', '<', $today->toDateString())
                ->count();
            if ($overdueReceivables > 0) {
                $totalNominal = number_format(
                    (float) ClientInvoice::whereNotIn('status', ['PAID', 'VOID'])
                        ->whereDate('jatuh_tempo', '<', $today->toDateString())
                        ->sum('total_tagihan_idr'),
                    0,
                    ',',
                    '.'
                );
                $items[] = [
                    'key' => 'own-ar-' . $today->toDateString(),
                    'category' => 'Eksekutif Piutang',
                    'priority' => 'URGENT',
                    'label' => "[MONITORING PIUTANG OVERDUE] {$overdueReceivables} invoice lewat jatuh tempo (Total Rp {$totalNominal})",
                    'url' => $this->safeRoute('finance.invoices.index'),
                    'shipment_id' => null,
                ];
            }
        }

        if ($this->hasAnyPerm($permissionCodes, ['finance.view', 'finance.bill', 'finance.ap_approve', 'dashboard.financial'])) {
            $overduePayables = VendorBill::where('status', '!=', 'PAID')
                ->whereDate('due_date', '<=', $today->toDateString())
                ->count();
            if ($overduePayables > 0) {
                $items[] = [
                    'key' => 'own-ap-' . $today->toDateString(),
                    'category' => 'Eksekutif Hutang',
                    'priority' => 'HIGH',
                    'label' => "[MONITORING HUTANG JATUH TEMPO] {$overduePayables} tagihan vendor jatuh tempo / perlu persetujuan",
                    'url' => $this->safeRoute('finance.bills.index'),
                    'shipment_id' => null,
                ];
            }
        }

        if ($this->hasAnyPerm($permissionCodes, ['crm.deal', 'workflow.rollback_stage', 'ai.approve', 'setting.manage'])) {
            $pendingDiscounts = Quotation::where('discount_approval_status', 'PENDING_APPROVAL')->count();
            $pendingJumps = ProjectJumpRequest::where('status', 'PENDING')->count();
            if ($pendingDiscounts + $pendingJumps > 0) {
                $items[] = [
                    'key' => 'own-appr-' . $today->toDateString(),
                    'category' => 'Approval Strategis',
                    'priority' => 'HIGH',
                    'label' => "[APPROVAL PIMPINAN] {$pendingDiscounts} diskon penawaran & {$pendingJumps} stage jump menunggu keputusan",
                    'url' => $this->safeRoute('dashboard'),
                    'shipment_id' => null,
                ];
            }
        }

        if ($this->hasAnyPerm($permissionCodes, ['do.view', 'ai.approve', 'setting.manage'])) {
            $criticalFreeTime = Shipment::withoutGlobalScopes()
                ->whereNull('closed_at')
                ->whereNotNull('free_time_expired_at')
                ->whereDate('free_time_expired_at', '<=', $today->copy()->addDay()->toDateString())
                ->where(fn ($q) => $q->whereNull('status_do')->orWhere('status_do', '!=', 'DO_RELEASED'))
                ->count();
            if ($criticalFreeTime > 0) {
                $items[] = [
                    'key' => 'own-demurrage-' . $today->toDateString(),
                    'category' => 'Risiko Demurrage',
                    'priority' => 'URGENT',
                    'label' => "[RISIKO DEMURRAGE <= H-1] {$criticalFreeTime} kontainer kritis belum rilis DO pelayaran",
                    'url' => $this->safeRoute('core.do.index'),
                    'shipment_id' => null,
                ];
            }
        }

        return $items;
    }

    /**
     * R-ADM: Monitoring CEISA 4.0 reject/retry & sinkronisasi sistem.
     */
    protected function tasksForAdmin(Carbon $today): array
    {
        $items = [];

        $retryDocs = CeisaDocument::whereIn('status', ['REJECT', 'SUBMISSION_PENDING_RETRY'])
            ->limit(6)
            ->get();

        foreach ($retryDocs as $doc) {
            $items[] = [
                'key' => 'adm-ceisa-' . $doc->id,
                'category' => 'Gateway CEISA 4.0',
                'priority' => 'URGENT',
                'label' => "[CEK ERROR / RETRY CEISA] {$doc->nomor_aju} (Status: {$doc->status})",
                'url' => $this->safeRoute('config.index'),
                'shipment_id' => null,
            ];
        }

        return $items;
    }

    /**
     * Kumpulkan shipment dengan ETA <= H-1 (Alert HIGH) untuk masuk To-Do List Tim DO & Traffic.
     * Shipment dengan ETA >= H-2 tetap berstatus alert MEDIUM dan belum masuk To-Do List.
     *
     * @return array<int, array<string, mixed>>
     */
    protected function collectHighEtaAlertTasks(Carbon $today, string $domainPrefix, string $routeUrl, int $limit = 8): array
    {
        $cutoffHigh = Shipment::etaHighAlertCutoff($today);
        $todayStart = $today->copy()->startOfDay();

        $shipments = Shipment::withoutGlobalScopes()
            ->with(['client', 'shippingVendor'])
            ->whereNull('closed_at')
            ->whereNull('actual_arrival_date')
            ->whereNotNull('eta_date')
            ->where('eta_date', '<=', $cutoffHigh)
            ->orderBy('eta_date')
            ->limit($limit)
            ->get();

        $items = [];
        foreach ($shipments as $shp) {
            $eta = Carbon::parse($shp->eta_date);
            $daysLeft = (int) $todayStart->diffInDays($eta->copy()->startOfDay(), false);
            $hBadge = $daysLeft < 0
                ? 'OVERDUE H+' . abs($daysLeft)
                : ($daysLeft === 0 ? 'HARI INI (H-0)' : 'H-1 BESOK');
            $vessel = $shp->nama_kapal ?: ($shp->shippingVendor?->name ?: ($shp->nomor_bl_awb ?: '-'));

            $items[] = [
                'key' => "{$domainPrefix}-eta-high-{$shp->id}",
                'category' => 'Alert ETA (HIGH)',
                'priority' => 'HIGH',
                'label' => "[ALERT ETA HIGH • {$hBadge}] {$shp->project_no} • {$vessel} (ETA: " . $eta->format('d/m/Y') . ')',
                'url' => $routeUrl,
                'shipment_id' => $shp->id,
            ];
        }

        return $items;
    }

    /**
     * Sinkronisasi otomatis Alert ETA HIGH (<= H-1) ke kartu To-Do (todos) untuk Tim DO & Traffic.
     * Shipment >= H-2 tetap di tier MEDIUM dan bila ETA dimundurkan >= H-2 maka To-Do HIGH otomatis dibersihkan.
     */
    public function syncHighEtaAlertsToTodos(?Carbon $referenceDate = null, ?User $fallbackUser = null): int
    {
        if (!Schema::hasTable('todos')) {
            return 0;
        }

        $today = ($referenceDate ?? now())->copy()->startOfDay();
        $cutoffHigh = Shipment::etaHighAlertCutoff($today);

        $highShipments = Shipment::withoutGlobalScopes()
            ->with(['client', 'shippingVendor'])
            ->whereNull('closed_at')
            ->whereNull('actual_arrival_date')
            ->whereNotNull('eta_date')
            ->where('eta_date', '<=', $cutoffHigh)
            ->orderBy('eta_date')
            ->get();

        $highIds = $highShipments->pluck('id')->all();

        // Bersihkan kartu To-Do ETA_ALERT_HIGH yang masih TODO jika ETA dimundurkan >= H-2 atau shipment sudah tiba/tutup
        Todo::where('category', 'ETA_ALERT_HIGH')
            ->where('status', 'TODO')
            ->when(
                count($highIds) > 0,
                fn ($q) => $q->whereNotIn('shipment_id', $highIds),
            )
            ->delete();

        if ($highShipments->isEmpty()) {
            return 0;
        }

        $doPerms = ['do.view', 'do.manage', 'do.process', 'do.release'];
        $trafficPerms = ['traffic.view', 'traffic.manage', 'traffic.process', 'traffic.behandle', 'traffic.gateout'];
        $doTrafficPerms = array_merge($doPerms, $trafficPerms);

        $targetUsers = User::where('is_active', true)
            ->with('roles.permissions')
            ->get()
            ->filter(fn (User $u) => $this->hasAnyPerm($this->resolveUserPermissionCodes($u), $doTrafficPerms))
            ->values();

        if ($fallbackUser && !$targetUsers->contains('id', $fallbackUser->id)) {
            $fallbackUser->loadMissing('roles.permissions');
            if ($this->hasAnyPerm($this->resolveUserPermissionCodes($fallbackUser), $doTrafficPerms)) {
                $targetUsers->push($fallbackUser);
            }
        }

        if ($targetUsers->isEmpty() && $fallbackUser) {
            $targetUsers = collect([$fallbackUser]);
        }

        $createdCount = 0;
        foreach ($highShipments as $shp) {
            $eta = Carbon::parse($shp->eta_date);
            $daysLeft = (int) $today->diffInDays($eta->copy()->startOfDay(), false);
            $hTag = $daysLeft < 0
                ? 'OVERDUE H+' . abs($daysLeft)
                : ($daysLeft === 0 ? 'HARI INI' : 'H-1');
            $vessel = $shp->nama_kapal ?: ($shp->shippingVendor?->name ?: '-');
            $blNo = $shp->nomor_bl_awb ?: '-';

            foreach ($targetUsers as $u) {
                $uPerms = $this->resolveUserPermissionCodes($u);
                $wantsDo = $this->hasAnyPerm($uPerms, $doPerms);
                $wantsTraffic = $this->hasAnyPerm($uPerms, $trafficPerms);
                if (!$wantsDo && !$wantsTraffic && $fallbackUser && (string) $u->id === (string) $fallbackUser->id) {
                    $wantsDo = true;
                }

                $divisions = [];
                if ($wantsDo) {
                    $divisions[] = [
                        'tag' => 'Tim DO',
                        'title' => "[ALERT ETA HIGH • {$hTag} • Tim DO] {$shp->project_no} - {$vessel}",
                        'description' => "ETA kapal tercatat {$eta->format('d/m/Y')} (No. B/L: {$blNo}). Alert HIGH khusus Tim DO untuk penebusan & validitas DO sebelum kapal sandar.",
                        'checklist' => 'Tim DO: Pastikan Invoice, Pembayaran & Valid DO siap sebelum kapal sandar',
                    ];
                }
                if ($wantsTraffic) {
                    $divisions[] = [
                        'tag' => 'Tim Traffic',
                        'title' => "[ALERT ETA HIGH • {$hTag} • Tim Traffic] {$shp->project_no} - {$vessel}",
                        'description' => "ETA kapal tercatat {$eta->format('d/m/Y')} (No. B/L: {$blNo}). Alert HIGH khusus Tim Traffic untuk pemantauan jalur, TPS & armada Gate Out.",
                        'checklist' => 'Tim Traffic: Pantau penjaluran (SPPB/Behandle) & kesiapan armada Gate Out',
                    ];
                }

                foreach ($divisions as $div) {
                    $existing = Todo::where('category', 'ETA_ALERT_HIGH')
                        ->where('shipment_id', $shp->id)
                        ->where('assigned_to_user_id', $u->id)
                        ->where('title', 'like', '%• ' . $div['tag'] . ']%')
                        ->whereIn('status', ['TODO', 'IN_PROGRESS'])
                        ->first();

                    if ($existing) {
                        if ($existing->title !== $div['title'] || $existing->due_date?->toDateString() !== $eta->toDateString()) {
                            $existing->update([
                                'title' => $div['title'],
                                'description' => $div['description'],
                                'due_date' => $eta->toDateString(),
                            ]);
                        }
                        continue;
                    }

                    $todo = Todo::create([
                        'title' => $div['title'],
                        'description' => $div['description'],
                        'priority' => 'HIGH',
                        'status' => 'TODO',
                        'due_date' => $eta->toDateString(),
                        'assigned_to_user_id' => $u->id,
                        'created_by_user_id' => $u->id,
                        'shipment_id' => $shp->id,
                        'category' => 'ETA_ALERT_HIGH',
                        'is_recurring' => false,
                    ]);

                    if (Schema::hasTable('todo_checklists')) {
                        TodoChecklist::create([
                            'todo_id' => $todo->id,
                            'item_text' => $div['checklist'],
                            'is_completed' => false,
                        ]);
                    }
                    $createdCount++;
                }
            }
        }

        return $createdCount;
    }

    /**
     * Ambil jadwal kalender personal hari ini milik user.
     */
    protected function tasksFromCalendar(User $user, Carbon $today): array
    {
        if (!Schema::hasTable('calendar_events')) {
            return [];
        }

        $events = CalendarEvent::where('user_id', $user->id)
            ->whereDate('start_at', $today->toDateString())
            ->orderBy('start_at')
            ->limit(5)
            ->get();

        $items = [];
        foreach ($events as $event) {
            $jam = $event->all_day ? 'Seharian' : ($event->start_at?->format('H:i') ?? '-');
            $lokasi = $event->location ? " di {$event->location}" : '';
            $items[] = [
                'key' => 'cal-' . $event->id,
                'category' => 'Agenda Kalender',
                'priority' => 'HIGH',
                'label' => "[AGENDA {$jam}] {$event->title}{$lokasi}",
                'url' => $this->safeRoute('calendar.index'),
                'shipment_id' => null,
            ];
        }

        return $items;
    }

    /**
     * Fallback checklist rutin harian berdasarkan permission user apabila belum ada item jatuh tempo spesifik hari ini.
     *
     * @param  array<int, string>  $permissionCodes
     * @return array<int, array<string, mixed>>
     */
    protected function defaultRoutineTasksForPermissions(array $permissionCodes, Carbon $today): array
    {
        $domainRoutines = [
            'finance' => [
                'perms' => ['finance.view', 'finance.manage', 'finance.invoice', 'finance.pay', 'finance.bill', 'finance.ap_approve', 'accounting.view', 'accounting.manage'],
                'tag' => 'FINANCE',
                'text' => 'Periksa arus kas masuk, mutasi rekening BCA/Mandiri, status invoice AR/AP jatuh tempo & billing MPN G3 hari ini.',
            ],
            'document' => [
                'perms' => ['document.view', 'document.create', 'document.edit', 'document.verify', 'document.approve', 'document.submit', 'ceisa.submit'],
                'tag' => 'PABEAN',
                'text' => 'Verifikasi kelengkapan Invoice/PL/BL proyek baru, klasifikasi HS Code BTKI, serta draft/approval BC 2.0 & BC 3.0 sebelum CEISA 4.0.',
            ],
            'do' => [
                'perms' => ['do.view', 'do.manage', 'do.process', 'do.release'],
                'tag' => 'DO',
                'text' => 'Audit sisa Free Time kontainer aktif & konfirmasi penebusan DO pelayaran.',
            ],
            'field' => [
                'perms' => ['traffic.behandle', 'traffic.gateout'],
                'tag' => 'LAPANGAN',
                'text' => 'Lakukan absen GPS kehadiran, cek jadwal pemeriksaan fisik (behandle) TPS, Gate Out kontainer & unggah POD.',
            ],
            'traffic' => [
                'perms' => ['traffic.view', 'traffic.manage', 'traffic.process'],
                'tag' => 'TRAFFIC',
                'text' => 'Pantau kedatangan kapal (ETA), penjaluran bea cukai, dan penjadwalan armada trucking.',
            ],
            'hrm' => [
                'perms' => ['hrm.view', 'hrm.manage'],
                'tag' => 'HRD',
                'text' => 'Periksa rekap absensi pagi karyawan, pengajuan cuti/lembur, serta reminder kontrak PKWT.',
            ],
            'crm' => [
                'perms' => ['crm.view', 'crm.manage', 'crm.deal'],
                'tag' => 'CRM',
                'text' => 'Tinjau kotak masuk WhatsApp/Omnichannel, follow-up penawaran klien & status Surat Kuasa PPJK.',
            ],
            'setting' => [
                'perms' => ['setting.view', 'setting.manage'],
                'tag' => 'SISTEM',
                'text' => 'Periksa status integrasi gateway CEISA 4.0, antrean sinkronisasi, dan kesehatan sistem.',
            ],
        ];

        $tasks = [];
        foreach ($domainRoutines as $domain => $cfg) {
            if ($this->hasAnyPerm($permissionCodes, $cfg['perms'])) {
                $tasks[] = [
                    'key' => "routine-{$domain}-" . $today->toDateString(),
                    'category' => 'Rutinitas Harian',
                    'priority' => 'MEDIUM',
                    'label' => "[RUTIN {$cfg['tag']}] {$cfg['text']}",
                    'url' => $this->safeRoute('todos.index'),
                    'shipment_id' => null,
                ];
            }
        }

        if (empty($tasks)) {
            $tasks[] = [
                'key' => 'routine-general-' . $today->toDateString(),
                'category' => 'Rutinitas Harian',
                'priority' => 'MEDIUM',
                'label' => '[RUTIN HARIAN] Lakukan absensi kehadiran pada menu Absen dan periksa daftar tugas pada menu To-Do List.',
                'url' => $this->safeRoute('todos.index'),
                'shipment_id' => null,
            ];
        }

        return $tasks;
    }

    /**
     * Buat atau perbarui kartu To-Do harian beserta TodoChecklist item-by-item agar bisa dicentang user di UI.
     */
    protected function upsertDailyTodoCard(
        User $user,
        array $roleCodes,
        string $roleDisplay,
        array $tasks,
        string $priority,
        Carbon $today
    ): Todo {
        return DB::transaction(function () use ($user, $roleDisplay, $tasks, $priority, $today) {
            $firstShipmentId = collect($tasks)->pluck('shipment_id')->filter()->first();

            $todo = Todo::where('assigned_to_user_id', $user->id)
                ->where('category', 'DAILY_BRIEFING')
                ->whereDate('due_date', $today->toDateString())
                ->first();

            $title = 'To-Do List Harian (' . $roleDisplay . ') - ' . $today->format('d M Y');
            $description = "Briefing otomatis pukul 07:00 WIB sesuai job desk ({$roleDisplay}). Total " . count($tasks) . ' item kegiatan perlu ditindaklanjuti hari ini.';

            if (!$todo) {
                $todo = Todo::create([
                    'title' => $title,
                    'description' => $description,
                    'priority' => $priority,
                    'status' => 'TODO',
                    'due_date' => $today->toDateString(),
                    'assigned_to_user_id' => $user->id,
                    'created_by_user_id' => $user->id,
                    'shipment_id' => $firstShipmentId,
                    'category' => 'DAILY_BRIEFING',
                    'is_recurring' => true,
                    'recurrence_interval' => 'DAILY',
                ]);
            } else {
                $todo->update([
                    'title' => $title,
                    'description' => $description,
                    'priority' => $priority,
                    'shipment_id' => $todo->shipment_id ?: $firstShipmentId,
                ]);
            }

            $existingTexts = $todo->checklists()->pluck('item_text')->all();
            foreach ($tasks as $task) {
                $text = mb_substr((string) $task['label'], 0, 250);
                if (!in_array($text, $existingTexts, true)) {
                    TodoChecklist::create([
                        'todo_id' => $todo->id,
                        'item_text' => $text,
                        'is_completed' => false,
                    ]);
                    $existingTexts[] = $text;
                }
            }

            return $todo->load('checklists');
        });
    }

    protected function wasDispatchedToday(User $user, string $todayStr): bool
    {
        return AuditLog::where('action', 'DAILY_TODO_BRIEFING_SENT')
            ->where('object_type', 'User')
            ->where('object_id', $user->id)
            ->whereDate('created_at', $todayStr)
            ->exists();
    }

    protected function isChannelEnabled(User $user, string $kind, string $channel, bool $default = true): bool
    {
        if (!Schema::hasTable('notification_prefs')) {
            return $default;
        }

        $pref = DB::table('notification_prefs')
            ->where('user_id', $user->id)
            ->where('kind', $kind)
            ->where('channel', $channel)
            ->first();

        return $pref ? (bool) $pref->enabled : $default;
    }

    protected function resolveOverallPriority(array $tasks): string
    {
        $priorities = collect($tasks)->pluck('priority')->all();
        if (in_array('URGENT', $priorities, true)) {
            return 'URGENT';
        }
        if (in_array('HIGH', $priorities, true)) {
            return 'HIGH';
        }
        if (in_array('MEDIUM', $priorities, true)) {
            return 'MEDIUM';
        }

        return 'LOW';
    }

    protected function buildShortSummary(array $tasks): string
    {
        $count = count($tasks);
        $urgent = collect($tasks)->where('priority', 'URGENT')->count();
        $topItem = $tasks[0]['label'] ?? 'Cek Papan To-Do Anda hari ini.';

        return $urgent > 0
            ? "{$count} kegiatan hari ini ({$urgent} prioritas URGENT). Prioritas utama: {$topItem}"
            : "{$count} kegiatan hari ini siap dijalankan. Tugas pertama: {$topItem}";
    }

    protected function buildWhatsAppMessage(User $user, string $roleDisplay, array $tasks, Carbon $today): string
    {
        $lines = [
            "*GENIE DAILY TO-DO LIST - 07:00 WIB*",
            "Halo *{$user->name}* ({$roleDisplay}),",
            "Berikut daftar kegiatan prioritas Anda untuk *" . $today->translatedFormat('l, d M Y') . "*:",
            '',
        ];

        foreach (array_slice($tasks, 0, 10) as $idx => $task) {
            $num = $idx + 1;
            $lines[] = "{$num}. {$task['label']}";
        }

        if (count($tasks) > 10) {
            $sisa = count($tasks) - 10;
            $lines[] = "...dan {$sisa} kegiatan lainnya.";
        }

        $lines[] = '';
        $lines[] = 'Buka Papan To-Do & centang progres: ' . $this->safeRoute('todos.index');

        return implode("\n", $lines);
    }

    protected function normalizePhone(?string $rawPhone): string
    {
        if (!is_string($rawPhone) || trim($rawPhone) === '') {
            return '';
        }

        $digits = preg_replace('/[^0-9]/', '', $rawPhone);
        if (str_starts_with($digits, '08')) {
            return '62' . substr($digits, 1);
        }

        return $digits;
    }

    protected function safeRoute(string $routeName): string
    {
        try {
            return route($routeName);
        } catch (\Throwable) {
            return url('/todos');
        }
    }
}

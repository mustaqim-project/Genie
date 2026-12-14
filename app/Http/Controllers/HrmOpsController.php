<?php

namespace App\Http\Controllers;

use App\Models\EmailAccount;
use App\Models\Employee;
use App\Models\EmploymentContract;
use App\Models\ExitClearance;
use App\Models\PayrollRun;
use App\Services\Email\EmailCenterService;
use App\Services\Hrm\HrmPolicyCalculator;
use Illuminate\Http\Request;
use Illuminate\Routing\Controllers\HasMiddleware;
use Illuminate\Routing\Controllers\Middleware;

class HrmOpsController extends Controller implements HasMiddleware
{
    public static function middleware(): array
    {
        return [
            new Middleware('permission:hrm.view|hrm.ops.manage', only: ['index']),
            new Middleware('permission:hrm.ops.manage|hrm.manage', except: ['index']),
        ];
    }

    public function index(HrmPolicyCalculator $policyCalc)
    {
        $cutOff = $policyCalc->getCutOffDateRange((int) date('Y'), (int) date('m'));
        $expiringContracts = EmploymentContract::with('employee')
            ->expiringSoon(14)
            ->orderBy('end_date')
            ->get();

        $exitClearances = ExitClearance::with('employee')->latest()->take(30)->get();
        $employees = Employee::active()->orderBy('full_name')->get();
        $payrollRuns = PayrollRun::withCount('payslips')->orderByDesc('period')->take(12)->get();

        $holidays = \App\Models\Holiday::orderBy('date')->get();
        $leaveBalances = \App\Models\LeaveBalance::with('employee')->orderByDesc('year')->take(50)->get();
        $contracts = EmploymentContract::with('employee')->latest()->take(50)->get();
        $taxParams = [
            'ptkp_rules' => \App\Models\SystemSetting::get('tax_ptkp_rules', [
                'TK/0' => 54000000, 'TK/1' => 58500000, 'K/0' => 58500000,
                'K/1' => 63000000, 'K/2' => 67500000, 'K/3' => 72000000,
            ]),
            'bpjs_kes_cap' => (int) \App\Models\SystemSetting::get('hrm_bpjs_kes_cap_idr', 12000000),
            'bpjs_jp_cap' => (int) \App\Models\SystemSetting::get('hrm_bpjs_jp_cap_idr', 10042300),
            'biaya_jabatan_max_yr' => (int) \App\Models\SystemSetting::get('hrm_biaya_jabatan_max_yr_idr', 6000000),
        ];

        return view('hrm.ops_hub', compact(
            'cutOff',
            'expiringContracts',
            'exitClearances',
            'employees',
            'payrollRuns',
            'holidays',
            'leaveBalances',
            'contracts',
            'taxParams'
        ));
    }

    public function sendPkwtReminder(Request $request, EmailCenterService $emailCenter)
    {
        $expiring = EmploymentContract::with('employee')->expiringSoon(14)->get();
        if ($expiring->isEmpty()) {
            return back()->with('info', 'Tidak ada kontrak PKWT yang berakhir dalam 14 hari ke depan.');
        }

        $hrmAccount = EmailAccount::where('code', 'hrm')->where('is_active', true)->first();
        $to = $request->input('recipient_email', $hrmAccount?->email_address ?: auth()->user()?->email);
        if ($hrmAccount && $to) {
            $lines = $expiring->map(fn ($c) => '- ' . ($c->employee?->full_name ?? '-') . ' (' . $c->number . ') berakhir ' . $c->end_date?->format('d/m/Y'))->implode('<br>');
            try {
                $emailCenter->compose($request->user(), $hrmAccount, [
                    'to' => [$to],
                    'subject' => '[Reminder H-14 PKWT] ' . $expiring->count() . ' Kontrak Pegawai Mendekati Akhir Masa Berlaku',
                    'body_html' => '<p>Daftar kontrak PKWT H-14 berakhir:</p><p>' . $lines . '</p>',
                ]);
            } catch (\Throwable) {
            }
        }

        return back()->with('success', "Pengingat PKWT H-14 untuk {$expiring->count()} kontrak berhasil diproses.");
    }

    public function storeExitClearance(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,id',
            'resignation_date' => 'required|date',
            'last_working_date' => 'required|date|after_or_equal:resignation_date',
            'reason' => 'required|string|max:255',
            'notes' => 'nullable|string|max:1000',
        ]);

        ExitClearance::create([
            'employee_id' => $validated['employee_id'],
            'resignation_date' => $validated['resignation_date'],
            'last_working_date' => $validated['last_working_date'],
            'reason' => $validated['reason'],
            'checklist_json' => [
                'asset_returned' => false,
                'access_revoked' => false,
                'handover_completed' => false,
                'finance_settled' => false,
            ],
            'status' => 'OPEN',
            'notes' => $validated['notes'] ?? null,
        ]);

        return back()->with('success', 'Proses Exit Clearance pegawai berhasil dibuat.');
    }

    public function clearExitClearance(string $id, Request $request)
    {
        $ec = ExitClearance::with('employee')->findOrFail($id);
        $emp = $ec->employee;

        // Verifikasi fisik sebelum Exit Clearance disahkan
        $unreturnedAssets = \App\Models\AssetAssignment::where('employee_id', $ec->employee_id)
            ->whereNull('returned_at')
            ->count();
        if ($unreturnedAssets > 0) {
            return back()->with('error', "Exit Clearance ditolak: Pegawai masih memegang {$unreturnedAssets} aset inventaris yang belum dikembalikan.");
        }

        $activeCashAdvance = \App\Models\CashAdvance::where('employee_id', $ec->employee_id)
            ->whereIn('status', ['ACTIVE', 'PENDING_APPROVAL'])
            ->where('balance', '>', 0)
            ->sum('balance');
        if ($activeCashAdvance > 0) {
            return back()->with('error', 'Exit Clearance ditolak: Masih terdapat sisa kasbon belum lunas sebesar Rp ' . number_format((float) $activeCashAdvance, 0, ',', '.') . '.');
        }

        \Illuminate\Support\Facades\DB::transaction(function () use ($ec, $emp, $request) {
            $ec->update([
                'checklist_json' => [
                    'asset_returned' => true,
                    'access_revoked' => true,
                    'handover_completed' => true,
                    'finance_settled' => true,
                ],
                'status' => 'CLEARED',
                'cleared_by_user_id' => $request->user()?->id,
                'cleared_at' => now(),
            ]);

            Employee::where('id', $ec->employee_id)->update(['status' => 'RESIGNED']);

            if ($emp?->user_id) {
                \App\Models\User::where('id', $emp->user_id)->update(['is_active' => false]);
                \App\Models\McpCredential::where('user_id', $emp->user_id)
                    ->whereNull('revoked_at')
                    ->update(['revoked_at' => now()]);
            }
        });

        return back()->with('success', 'Exit Clearance selesai (CLEARED): aset terverifikasi kembali, akses akun & token MCP dicabut.');
    }

    public function requestPayrollToFinance(string $runId)
    {
        $run = PayrollRun::findOrFail($runId);
        if (!in_array($run->status, ['APPROVED', 'DISBURSED'], true)) {
            return back()->with('error', "Payroll periode {$run->period} harus disetujui (APPROVED) terlebih dahulu sebelum diteruskan ke pencairan Finance.");
        }

        $run->update([
            'requested_to_finance_at' => now(),
        ]);

        return back()->with('success', "Pengajuan Penggajian periode {$run->period} telah diteruskan HRD ke Finance (Pusat Approval).");
    }

    public function storeHoliday(Request $request)
    {
        $validated = $request->validate([
            'date' => 'required|date|unique:holidays,date',
            'name' => 'required|string|max:180',
            'kind' => 'required|in:NATIONAL,CUTI_BERSAMA,PORT_HOLIDAY,COMPANY',
            'is_port_holiday' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);

        $h = \App\Models\Holiday::create([
            'date' => $validated['date'],
            'name' => trim($validated['name']),
            'kind' => $validated['kind'],
            'is_port_holiday' => (bool) ($validated['is_port_holiday'] ?? false),
            'is_active' => true,
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $h]);
        }

        return back()->with('success', "Hari libur [{$h->name}] berhasil ditambahkan.");
    }

    public function updateHoliday(Request $request, string $id)
    {
        $h = \App\Models\Holiday::findOrFail($id);
        $validated = $request->validate([
            'date' => 'required|date|unique:holidays,date,' . $h->id,
            'name' => 'required|string|max:180',
            'kind' => 'required|in:NATIONAL,CUTI_BERSAMA,PORT_HOLIDAY,COMPANY',
            'is_port_holiday' => 'nullable|boolean',
            'is_active' => 'nullable|boolean',
            'notes' => 'nullable|string|max:255',
        ]);

        $h->update([
            'date' => $validated['date'],
            'name' => trim($validated['name']),
            'kind' => $validated['kind'],
            'is_port_holiday' => (bool) ($validated['is_port_holiday'] ?? false),
            'is_active' => (bool) ($validated['is_active'] ?? $h->is_active),
            'notes' => $validated['notes'] ?? null,
        ]);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $h->fresh()]);
        }

        return back()->with('success', "Hari libur [{$h->name}] diperbarui.");
    }

    public function destroyHoliday(string $id)
    {
        $h = \App\Models\Holiday::findOrFail($id);
        $h->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Hari libur dipindahkan ke Recycle Bin.']);
        }

        return back()->with('success', "Hari libur [{$h->name}] dipindahkan ke Recycle Bin.");
    }

    public function updateTaxParameters(Request $request)
    {
        $validated = $request->validate([
            'ptkp_rules' => 'nullable|array',
            'bpjs_kes_cap' => 'required|numeric|min:1000000',
            'bpjs_jp_cap' => 'required|numeric|min:1000000',
            'biaya_jabatan_max_yr' => 'required|numeric|min:0',
        ]);

        if (!empty($validated['ptkp_rules'])) {
            $cleanPtkp = [];
            foreach ($validated['ptkp_rules'] as $k => $v) {
                $cleanPtkp[strtoupper(trim((string) $k))] = (int) $v;
            }
            \App\Models\SystemSetting::set('tax_ptkp_rules', $cleanPtkp, 'hrm', 'Tabel Nilai PTKP PPh 21');
        }

        \App\Models\SystemSetting::set('hrm_bpjs_kes_cap_idr', (int) $validated['bpjs_kes_cap'], 'hrm', 'Plafon Upah BPJS Kesehatan');
        \App\Models\SystemSetting::set('hrm_bpjs_jp_cap_idr', (int) $validated['bpjs_jp_cap'], 'hrm', 'Plafon Upah BPJS JP');
        \App\Models\SystemSetting::set('hrm_biaya_jabatan_max_yr_idr', (int) $validated['biaya_jabatan_max_yr'], 'hrm', 'Maksimal Biaya Jabatan PPh 21 Setahun');

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'message' => 'Parameter pajak payroll & BPJS diperbarui.']);
        }

        return back()->with('success', 'Parameter pajak PPh 21, PTKP & BPJS berhasil diperbarui.');
    }

    public function upsertLeaveBalance(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,id',
            'year' => 'required|integer|min:2020|max:2100',
            'kind' => 'required|string|max:40',
            'balance' => 'required|numeric|min:0|max:365',
        ]);

        $lb = \App\Models\LeaveBalance::updateOrCreate(
            [
                'employee_id' => $validated['employee_id'],
                'year' => (int) $validated['year'],
                'kind' => strtoupper(trim($validated['kind'])),
            ],
            ['balance' => (float) $validated['balance']]
        );

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $lb]);
        }

        return back()->with('success', 'Kuota saldo cuti karyawan diperbarui.');
    }

    public function destroyLeaveBalance(string $id)
    {
        $lb = \App\Models\LeaveBalance::findOrFail($id);
        $lb->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success']);
        }

        return back()->with('success', 'Kuota saldo cuti dipindahkan ke Recycle Bin.');
    }

    public function storeContract(Request $request)
    {
        $validated = $request->validate([
            'employee_id' => 'required|uuid|exists:employees,id',
            'kind' => 'required|in:PKWT,PKWTT,INTERNSHIP',
            'number' => 'required|string|max:80',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $c = EmploymentContract::create($validated);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $c]);
        }

        return back()->with('success', "Kontrak [{$c->number}] berhasil dicatat.");
    }

    public function updateContract(Request $request, string $id)
    {
        $c = EmploymentContract::findOrFail($id);
        $validated = $request->validate([
            'kind' => 'required|in:PKWT,PKWTT,INTERNSHIP',
            'number' => 'required|string|max:80',
            'start_date' => 'required|date',
            'end_date' => 'nullable|date|after_or_equal:start_date',
        ]);

        $c->update($validated);

        if ($request->wantsJson() || $request->ajax()) {
            return response()->json(['status' => 'success', 'data' => $c->fresh()]);
        }

        return back()->with('success', "Kontrak [{$c->number}] diperbarui.");
    }

    public function destroyContract(string $id)
    {
        $c = EmploymentContract::findOrFail($id);
        $c->delete();

        if (request()->wantsJson() || request()->ajax()) {
            return response()->json(['status' => 'success']);
        }

        return back()->with('success', "Kontrak [{$c->number}] dipindahkan ke Recycle Bin.");
    }
}

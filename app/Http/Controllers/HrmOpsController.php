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
            new Middleware('permission:hrm.view', only: ['index']),
            new Middleware('permission:hrm.manage', except: ['index']),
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

        return view('hrm.ops_hub', compact(
            'cutOff',
            'expiringContracts',
            'exitClearances',
            'employees',
            'payrollRuns'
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
}

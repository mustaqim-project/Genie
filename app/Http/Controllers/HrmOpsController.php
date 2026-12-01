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
        $ec = ExitClearance::findOrFail($id);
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

        return back()->with('success', 'Exit Clearance selesai (CLEARED) dan status kepegawaian dinonaktifkan.');
    }

    public function requestPayrollToFinance(string $runId)
    {
        $run = PayrollRun::findOrFail($runId);
        $run->update([
            'requested_to_finance_at' => now(),
            'status' => $run->status === 'DRAFT' ? 'APPROVED' : $run->status,
        ]);

        return back()->with('success', "Pengajuan Penggajian periode {$run->period} telah diteruskan HRD ke Finance (Pusat Approval).");
    }
}

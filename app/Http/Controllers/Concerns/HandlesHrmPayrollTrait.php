<?php

namespace App\Http\Controllers\Concerns;

use App\Models\AttendanceLog;
use App\Models\CashAdvance;
use App\Models\Employee;
use App\Models\OvertimeRequest;
use App\Models\PayrollRun;
use App\Models\Payslip;
use App\Models\PayslipLine;
use App\Services\Accounting\AccountingService;
use App\Services\Hrm\TaxTerCalculatorService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

trait HandlesHrmPayrollTrait
{
    public function generatePayrollRun(Request $request)
    {
        $validated = $request->validate([
            'period' => 'required|string|regex:/^\d{4}-\d{2}$/|unique:payroll_runs,period',
        ]);

        $period = $validated['period'];
        $isDecember = str_ends_with($period, '-12');
        $year = (int) substr($period, 0, 4);
        $month = (int) substr($period, 5, 2);
        $policyCalc = app(\App\Services\Hrm\HrmPolicyCalculator::class);
        $cutOff = $policyCalc->getCutOffDateRange($year, $month);
        $taxReconService = $isDecember ? app(\App\Services\Hrm\AnnualTaxReconciliationService::class) : null;

        DB::transaction(function () use ($period, $isDecember, $year, $taxReconService, $cutOff, $policyCalc) {
            $payrollRun = PayrollRun::create([
                'period' => $period,
                'status' => 'DRAFT',
                'approved_by_id' => null,
            ]);

            $activeAdvancesByEmp = CashAdvance::active()->get()->keyBy('employee_id');
            $otByEmp = OvertimeRequest::where('status', 'APPROVED')
                ->whereBetween('work_date', [$cutOff['start']->toDateString(), $cutOff['end']->toDateString()])
                ->get()
                ->groupBy('employee_id');
            $attByEmp = AttendanceLog::where('kind', 'CLOCK_IN')
                ->whereBetween('at', [$cutOff['start'], $cutOff['end']])
                ->get(['employee_id', 'late_fine_idr', 'saturday_incentive_idr'])
                ->groupBy('employee_id');
            $now = now();
            $payslipLinesBatch = [];

            Employee::active()->orderBy('id')->chunk(200, function ($activeEmployees) use ($payrollRun, $activeAdvancesByEmp, $otByEmp, $attByEmp, $now, &$payslipLinesBatch, $isDecember, $year, $taxReconService, $policyCalc) {
                foreach ($activeEmployees as $emp) {
                    $base = (float) $emp->base_salary;
                    $allowanceMeal = 1200000;
                    $allowanceTransport = 800000;
                    $allowanceCustoms = ($emp->team === 'DOCUMENT' || $emp->team === 'FIELD') ? 1500000 : 0;

                    $otPay = 0.0;
                    foreach ($otByEmp->get($emp->id, collect()) as $ot) {
                        $lineSum = (float) ($ot->computed_incentive_idr ?? 0) + (float) ($ot->computed_meal_idr ?? 0);
                        if ($lineSum <= 0 && (float) $ot->hours > 0) {
                            $lineSum = $policyCalc->calculateOvertimePay((float) $ot->hours)['total_idr'];
                        }
                        $otPay += $lineSum;
                    }

                    $saturdayIncentive = (float) $attByEmp->get($emp->id, collect())->sum('saturday_incentive_idr');
                    $lateFineDeduction = (float) $attByEmp->get($emp->id, collect())->sum('late_fine_idr');

                    $gross = $base + $allowanceMeal + $allowanceTransport + $allowanceCustoms + $otPay + $saturdayIncentive;

                    // 1. Hitung Rincian BPJS Karyawan & BPJS Perusahaan (Plafon Kes Rp12jt, JP Rp11.086.300)
                    $bpjs = TaxTerCalculatorService::calculateBpjs($base);
                    $totalEmployeeBpjs = $bpjs['employee']['total'];

                    // Premi perusahaan yang menjadi komponen bruto pajak
                    $companyPremiums = $bpjs['company']['kes'] + $bpjs['company']['jkk'] + $bpjs['company']['jkm'];

                    // 2. Hitung PPh 21: Rekonsiliasi Pasal 17 Akhir Tahun untuk Desember, atau TER PMK 168/2023 untuk Jan-Nov
                    if ($isDecember && $taxReconService !== null) {
                        $recon = $taxReconService->calculateDecemberPayrollPph21(
                            $emp,
                            $year,
                            $gross,
                            (float) $bpjs['employee']['jht'],
                            (float) $bpjs['employee']['jp']
                        );
                        $deductPph21 = (float) $recon['pph21'];
                        $pphLabel = "Pajak Penghasilan PPh 21 (Rekonsiliasi Akhir Tahun {$year})";
                    } else {
                        $taxResult = TaxTerCalculatorService::calculatePph21(
                            cashEarnings: $gross,
                            companyPremiums: $companyPremiums,
                            ptkp: $emp->tax_ptkp_status ?? 'TK/0',
                            hasNpwp: !empty($emp->tax_id_npwp)
                        );
                        $deductPph21 = $taxResult['pph21'];
                        $pphLabel = "Pajak Penghasilan PPh 21 (TER {$taxResult['category']} " . number_format($taxResult['rate_percent'], 2) . "%)";
                    }

                    // 3. Cek cicilan kasbon aktif (preloaded)
                    $activeAdvance = $activeAdvancesByEmp->get($emp->id);
                    $deductKasbon = 0;
                    if ($activeAdvance && $activeAdvance->installments > 0) {
                        $installmentValue = round($activeAdvance->amount / $activeAdvance->installments);
                        $deductKasbon = min($installmentValue, (float) $activeAdvance->balance);
                    }

                    $deductions = $totalEmployeeBpjs + $deductKasbon + $deductPph21 + $lateFineDeduction;
                    $net = max(0, $gross - $deductions);

                    $slip = Payslip::create([
                        'run_id' => $payrollRun->id,
                        'employee_id' => $emp->id,
                        'gross' => $gross,
                        'net' => $net,
                        'deductions' => $deductions,
                    ]);

                    $pushLine = function (string $label, string $kind, float $amount) use (&$payslipLinesBatch, $slip, $now) {
                        $payslipLinesBatch[] = [
                            'id' => (string) \Illuminate\Support\Str::uuid(),
                            'payslip_id' => $slip->id,
                            'label' => $label,
                            'kind' => $kind,
                            'amount' => $amount,
                            'created_at' => $now,
                            'updated_at' => $now,
                        ];
                    };

                    $pushLine('Gaji Pokok Pegawai', 'ALLOWANCE', $base);
                    $pushLine('Uang Makan & Operasional Harian', 'ALLOWANCE', $allowanceMeal);
                    $pushLine('Tunjangan Transportasi Pelabuhan', 'ALLOWANCE', $allowanceTransport);

                    if ($allowanceCustoms > 0) {
                        $pushLine('Insentif Sertifikasi Ahli PPJK & Behandle', 'ALLOWANCE', $allowanceCustoms);
                    }
                    if ($otPay > 0) {
                        $pushLine('Upah Lembur & Uang Makan Lembur (Cut-Off tgl 25)', 'ALLOWANCE', $otPay);
                    }
                    if ($saturdayIncentive > 0) {
                        $pushLine('Insentif Kehadiran Kantor Hari Sabtu (WFO)', 'ALLOWANCE', $saturdayIncentive);
                    }

                    $pushLine('Potongan Iuran JHT BPJS Ketenagakerjaan (2%)', 'DEDUCTION', $bpjs['employee']['jht']);
                    $pushLine('Potongan Iuran JP BPJS Ketenagakerjaan (1%)', 'DEDUCTION', $bpjs['employee']['jp']);
                    $pushLine('Potongan Iuran BPJS Kesehatan (1%)', 'DEDUCTION', $bpjs['employee']['kes']);

                    if ($isDecember || $deductPph21 > 0) {
                        $pushLine($pphLabel, 'DEDUCTION', $bpjs['employee']['total'] >= 0 ? $deductPph21 : 0);
                    }

                    if ($deductKasbon > 0) {
                        $pushLine('Potongan Cicilan Kasbon Pegawai', 'DEDUCTION', $deductKasbon);
                    }

                    if ($lateFineDeduction > 0) {
                        $pushLine('Potongan Denda Keterlambatan (Cut-Off tgl 25)', 'DEDUCTION', $lateFineDeduction);
                    }

                    $pushLine('Tanggungan BPJS Dibayar Perusahaan (JHT, JP, Kes, JKK, JKM)', 'COMPANY_BPJS', $bpjs['company']['total']);
                }
            });

            foreach (array_chunk($payslipLinesBatch, 500) as $batch) {
                PayslipLine::insert($batch);
            }
        });

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Periode payroll {$period} berhasil digenerate dengan kalkulasi TER PMK 168/2023 & BPJS 2026.");
    }

    /**
     * Setujui Periode Payroll.
     */
    public function approvePayrollRun(PayrollRun $payrollRun)
    {
        $actor = auth()->user();
        if ($actor && !$actor->isSuperAdmin() && $payrollRun->created_by_user_id && (string) $payrollRun->created_by_user_id === (string) $actor->id) {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('error', 'Pelanggaran SoD: Pembuat batch payroll tidak diizinkan menyetujui payroll run yang dibuatnya sendiri.');
        }

        if ($payrollRun->status !== 'DRAFT') {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('error', "Payroll periode {$payrollRun->period} berstatus {$payrollRun->status} dan tidak dapat di-approve ulang.");
        }

        $payrollRun->update([
            'status' => 'APPROVED',
            'approved_by_id' => auth()->id(),
        ]);

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Payroll periode {$payrollRun->period} berhasil disetujui.");
    }

    /**
     * Pencairan Resmi Payroll (Disburse), Potong Kasbon & Terbitkan Jurnal Akuntansi Otomatis.
     */
    public function disbursePayrollRun(PayrollRun $payrollRun)
    {
        $alreadyDisbursed = false;
        $notApproved = false;

        DB::transaction(function () use ($payrollRun, &$alreadyDisbursed, &$notApproved) {
            $lockedRun = PayrollRun::with('payslips')->lockForUpdate()->findOrFail($payrollRun->id);
            if ($lockedRun->status === 'DISBURSED') {
                $alreadyDisbursed = true;
                return;
            }
            if ($lockedRun->status !== 'APPROVED') {
                $notApproved = true;
                return;
            }

            $lockedRun->update(['status' => 'DISBURSED']);

            // 1. Potong saldo cicilan kasbon yang tercatat di payslip lines
            foreach ($lockedRun->payslips as $slip) {
                $kasbonLine = $slip->lines()->where('label', 'like', '%Kasbon%')->first();
                if ($kasbonLine) {
                    $advance = CashAdvance::where('employee_id', $slip->employee_id)->active()->lockForUpdate()->first();
                    if ($advance) {
                        $advance->deductInstallment((float) $kasbonLine->amount);
                    }
                }
            }

            // 2. Terbitkan Jurnal Akuntansi Penggajian Lengkap (Debit Beban Gaji & BPJS, Kredit Kas/Bank & Hutang Pajak)
            app(AccountingService::class)->recordPayrollDisbursement($lockedRun);
        });

        if ($notApproved) {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('error', "Payroll periode {$payrollRun->period} harus berstatus APPROVED sebelum dicairkan.");
        }

        if ($alreadyDisbursed) {
            return redirect()->route('hrm.index', ['tab' => 'payroll'])
                ->with('info', "Payroll periode {$payrollRun->period} sudah dicairkan sebelumnya.");
        }

        return redirect()->route('hrm.index', ['tab' => 'payroll'])
            ->with('success', "Payroll periode {$payrollRun->period} berhasil dicairkan (DISBURSED) dan jurnal umum telah terbentuk secara otomatis.");
    }

    /**
     * Tampilkan Detail Slip Gaji.
     */
    public function showPayslip(Payslip $payslip)
    {
        $payslip->load(['employee', 'run', 'lines']);
        $actor = auth()->user();
        if (
            $actor && (
                $actor->isSuperAdmin()
                || $actor->hasPermission('hrm.manage')
                || (string) ($payslip->employee?->user_id ?? '') === (string) $actor->id
            )
        ) {
            $payslip->employee?->makeVisible(['nik', 'bank_name', 'bank_account_number', 'bank_account_holder', 'tax_id_npwp']);
        } else {
            abort(403, 'Akses ditolak: Rincian slip gaji hanya dapat dilihat oleh HR Manager atau pemilik slip.');
        }
        return response()->json($payslip);
    }

    /**
     * Wizard Pembuatan Batch Penggajian (Payroll Create Form).
     */
    public function createPayroll(Request $request)
    {
        $month = (int) $request->query('month', (int) now()->month);
        $year = (int) $request->query('year', (int) now()->year);

        $employees = Employee::active()->with('latestContract')->orderBy('full_name')->get();
        $activeLoans = CashAdvance::active()->get()->keyBy('employee_id');

        return view('hrm.payroll.create', compact('month', 'year', 'employees', 'activeLoans'));
    }

    /**
     * Simpan & Kalkulasi Batch Penggajian Bulanan.
     */
    public function storePayroll(Request $request)
    {
        $validated = $request->validate([
            'month' => 'required|integer|between:1,12',
            'year' => 'required|integer|between:2020,2050',
            'include_thr' => 'nullable|boolean',
            'employees' => 'required|array',
        ]);

        $period = sprintf('%04d-%02d', $validated['year'], $validated['month']);

        $existing = PayrollRun::where('period', $period)->first();
        if ($existing) {
            return redirect()->route('hrm.payrolls.show', $existing->id)
                ->with('warning', "Periode payroll {$period} sudah ada dalam sistem.");
        }

        $payrollRun = DB::transaction(function () use ($validated, $period, $request) {
            $run = PayrollRun::create([
                'period' => $period,
                'status' => 'DRAFT',
                'created_by_user_id' => auth()->id(),
                'approved_by_id' => null,
            ]);

            foreach ($validated['employees'] as $empId => $data) {
                $emp = Employee::find($empId);
                if (!$emp) continue;

                $base = (float) ($data['base_salary'] ?? $emp->base_salary);
                $meal = (float) ($data['allowance_meal'] ?? 1200000);
                $transport = (float) ($data['allowance_transport'] ?? 800000);
                $customs = (float) ($data['allowance_customs'] ?? (($emp->team === 'DOCUMENT' || $emp->team === 'FIELD') ? 1500000 : 0));
                $overtime = (float) ($data['overtime_pay'] ?? 0);
                $thr = !empty($validated['include_thr']) ? $base : 0;

                $gross = $base + $meal + $transport + $customs + $overtime + $thr;

                // 1. Hitung BPJS Karyawan dan Perusahaan
                $bpjs = TaxTerCalculatorService::calculateBpjs($base);
                $deductBpjsTk = $bpjs['employee']['jht'] + $bpjs['employee']['jp'];
                $deductBpjsKes = $bpjs['employee']['kes'];
                $companyPremiums = $bpjs['company']['kes'] + $bpjs['company']['jkk'] + $bpjs['company']['jkm'];

                // 2. Hitung PPh 21: Rekonsiliasi Pasal 17 Akhir Tahun untuk Desember, atau TER PMK 168/2023 untuk Jan-Nov
                $isDecemberStore = ((int) $validated['month']) === 12;
                $yearStore = (int) $validated['year'];
                if ($isDecemberStore) {
                    $recon = app(\App\Services\Hrm\AnnualTaxReconciliationService::class)->calculateDecemberPayrollPph21(
                        $emp,
                        $yearStore,
                        $gross,
                        (float) $bpjs['employee']['jht'],
                        (float) $bpjs['employee']['jp']
                    );
                    $deductPph21 = (float) $recon['pph21'];
                    $pphLabelStore = "Pajak Penghasilan PPh 21 (Rekonsiliasi Akhir Tahun {$yearStore})";
                } else {
                    $taxResult = TaxTerCalculatorService::calculatePph21(
                        cashEarnings: $gross,
                        companyPremiums: $companyPremiums,
                        ptkp: $emp->tax_ptkp_status ?? 'TK/0',
                        hasNpwp: !empty($emp->tax_id_npwp)
                    );
                    $deductPph21 = $taxResult['pph21'];
                    $pphLabelStore = "Pajak Penghasilan PPh 21 (TER {$taxResult['category']} " . number_format($taxResult['rate_percent'], 2) . "%)";
                }
                $deductKasbon = (float) ($data['deduct_kasbon'] ?? 0);

                $deductions = $bpjs['employee']['total'] + $deductKasbon + $deductPph21;
                $net = $gross - $deductions;

                $slip = Payslip::create([
                    'run_id' => $run->id,
                    'employee_id' => $emp->id,
                    'gross' => $gross,
                    'net' => $net,
                    'deductions' => $deductions,
                ]);

                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Gaji Pokok', 'kind' => 'ALLOWANCE', 'amount' => $base]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Uang Makan', 'kind' => 'ALLOWANCE', 'amount' => $meal]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Transportasi Operasional', 'kind' => 'ALLOWANCE', 'amount' => $transport]);

                if ($customs > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Insentif Ahli Kepabeanan / PPJK', 'kind' => 'ALLOWANCE', 'amount' => $customs]);
                }
                if ($overtime > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Uang Lembur Operasional', 'kind' => 'ALLOWANCE', 'amount' => $overtime]);
                }
                if ($thr > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Tunjangan Hari Raya (THR Keagamaan)', 'kind' => 'ALLOWANCE', 'amount' => $thr]);
                }

                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Ketenagakerjaan (2% JHT)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['jht']]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Ketenagakerjaan (1% JP)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['jp']]);
                PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Iuran BPJS Kesehatan (1%)', 'kind' => 'DEDUCTION', 'amount' => $bpjs['employee']['kes']]);

                if ($isDecemberStore || $deductPph21 > 0) {
                    PayslipLine::create([
                        'payslip_id' => $slip->id,
                        'label' => $pphLabelStore,
                        'kind' => 'DEDUCTION',
                        'amount' => $deductPph21,
                    ]);
                }
                if ($deductKasbon > 0) {
                    PayslipLine::create(['payslip_id' => $slip->id, 'label' => 'Potongan Angsuran Kasbon', 'kind' => 'DEDUCTION', 'amount' => $deductKasbon]);
                }

                PayslipLine::create([
                    'payslip_id' => $slip->id,
                    'label' => 'Tanggungan BPJS Dibayar Perusahaan (JHT, JP, Kes, JKK, JKM)',
                    'kind' => 'COMPANY_BPJS',
                    'amount' => $bpjs['company']['total'],
                ]);
            }

            return $run;
        });

        return redirect()->route('hrm.payrolls.show', $payrollRun->id)
            ->with('success', "Batch payroll periode {$period} berhasil dikalkulasi dalam status DRAFT.");
    }

    /**
     * Halaman Rincian & Audit Batch Payroll.
     */
    public function showPayroll(PayrollRun $payrollRun)
    {
        $payrollRun->load(['payslips.employee', 'payslips.lines', 'approver']);
        return view('hrm.payroll.show', compact('payrollRun'));
    }

    /**
     * Cetak Slip Gaji Format Apple HIG.
     */
    public function printPayslip(Payslip $payslip)
    {
        $payslip->load(['employee', 'run', 'lines']);
        $actor = auth()->user();
        if (
            !$actor || (
                !$actor->isSuperAdmin()
                && !$actor->hasPermission('hrm.manage')
                && (string) ($payslip->employee?->user_id ?? '') !== (string) $actor->id
            )
        ) {
            abort(403, 'Akses ditolak: Pencetakan slip gaji hanya diizinkan untuk HR Manager atau pemilik slip.');
        }
        return view('hrm.payroll.payslip', compact('payslip'));
    }

}

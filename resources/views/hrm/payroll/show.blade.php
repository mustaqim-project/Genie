@extends('layouts.app')

@section('title', 'Rincian Batch Penggajian ' . $payrollRun->period . ' - GENIE ERP')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    @php
        $payTone = $payrollRun->status === 'DISBURSED' ? 'emerald' : ($payrollRun->status === 'APPROVED' ? 'sky' : 'neutral');
    @endphp
    <x-module-header
        :title="'Batch Penggajian ' . $payrollRun->period"
        subtitle="Rincian rekapitulasi gaji, potongan BPJS, cicilan kasbon, serta ekspor pembayaran payroll."
        :badge="$payrollRun->status"
        :badge-tone="$payTone"
        :breadcrumbs="[
            ['label' => 'HRM & Kepegawaian', 'url' => route('hrm.index')],
            ['label' => 'Payroll', 'url' => route('hrm.index', ['tab' => 'payroll'])],
            ['label' => $payrollRun->period],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('hrm.payrolls.export-excel', $payrollRun->id) }}"
               class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="download" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                <span>Export Excel</span>
            </a>

            @if($payrollRun->status === 'DRAFT')
                @canany(['hrm.payroll.approve', 'hrm.manage'])
                <form method="POST" action="{{ route('hrm.payroll.approve', $payrollRun->id) }}" onsubmit="return confirmSweetAlert(event, 'Setujui batch payroll ini?', { isDanger: false, confirmText: 'Ya, Setujui', icon: 'question' });">
                    @csrf
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                        Setujui Batch
                    </button>
                </form>
                @endcanany
            @elseif($payrollRun->status === 'APPROVED')
                @canany(['hrm.payroll.disburse', 'hrm.manage'])
                <form method="POST" action="{{ route('hrm.payroll.disburse', $payrollRun->id) }}" onsubmit="return confirmSweetAlert(event, 'Cairkan dan selesaikan pemotongan kasbon?', { isDanger: false, confirmText: 'Ya, Cairkan', icon: 'question' });">
                    @csrf
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs !bg-emerald-600 hover:!bg-emerald-700 cursor-pointer">
                        Cairkan Payroll
                    </button>
                </form>
                @endcanany
            @endif

            <x-action-menu label="Lainnya" size="md" :width="200">
                <a href="{{ route('hrm.payrolls.export-bank', $payrollRun->id) }}" class="action-menu-item">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-purple-600 shrink-0"></i>
                    <span>CSV Bank BCA</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Unified Hairline Metric Strip -->
    @php
        $totalGross = $payrollRun->payslips->sum('gross');
        $totalDeductions = $payrollRun->payslips->sum('deductions');
        $totalNet = $payrollRun->payslips->sum('net');
        $totalStaff = $payrollRun->payslips->count();
    @endphp
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Karyawan</span>
                <div class="text-2xl font-bold font-mono text-slate-900 dark:text-white mt-1 tabular-nums">{{ $totalStaff }} Orang</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Staf aktif terdaftar</p>
            </div>

            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Gaji Kotor (Gross)</span>
                <div class="text-2xl font-bold font-mono text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ number_format($totalGross, 0, ',', '.') }}</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Termasuk tunjangan &amp; lembur</p>
            </div>

            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold text-rose-600 dark:text-rose-400">Total Potongan Resmi</span>
                <div class="text-2xl font-bold font-mono {{ $totalDeductions > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400 dark:text-slate-500' }} mt-1 tabular-nums">Rp {{ number_format($totalDeductions, 0, ',', '.') }}</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">BPJS TK, Kesehatan, Kasbon &amp; PPh 21</p>
            </div>

            <div class="p-4 sm:p-5 bg-emerald-500/[0.04] dark:bg-emerald-500/[0.06]">
                <span class="text-[11px] font-semibold text-emerald-700 dark:text-emerald-400">Total Take Home Pay (Net)</span>
                <div class="text-2xl font-bold font-mono text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">Rp {{ number_format($totalNet, 0, ',', '.') }}</div>
                <p class="text-[11px] text-emerald-600 dark:text-emerald-400 font-medium mt-0.5">Total dana yang dicairkan</p>
            </div>
        </div>
    </div>

    <!-- Tabel Daftar Slip Gaji Per Karyawan -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-sm sm:text-base font-semibold text-slate-900 dark:text-white">Daftar Rincian Penggajian Karyawan</h2>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                <thead class="bg-slate-50 dark:bg-white/[0.04] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Nama Pegawai &amp; NIK</th>
                        <th class="px-4 py-3">Rekening Bank</th>
                        <th class="px-4 py-3">Gaji Kotor</th>
                        <th class="px-4 py-3">Potongan</th>
                        <th class="px-4 py-3">Take Home Pay (THP)</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06] tabular-nums">
                    @foreach($payrollRun->payslips as $slip)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors">
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $slip->employee?->full_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400 dark:text-slate-500">{{ $slip->employee?->nik }} / {{ $slip->employee?->position }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-800 dark:text-slate-200">{{ $slip->employee?->bank_name ?: 'BCA' }}</div>
                                <div class="font-mono text-slate-500 dark:text-slate-400">{{ $slip->employee?->bank_account_number ?: '-' }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-slate-800 dark:text-slate-200">
                                Rp {{ number_format((float) $slip->gross, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 font-mono text-rose-600 dark:text-rose-400 font-medium">
                                Rp {{ number_format((float) $slip->deductions, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-emerald-700 dark:text-emerald-400 text-sm">
                                Rp {{ number_format((float) $slip->net, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <a href="{{ route('hrm.payslips.print', $slip->id) }}" target="_blank"
                                   class="btn-apple-gray !h-8 !px-3 !text-xs inline-flex items-center gap-1.5" rel="noopener noreferrer">
                                    <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400 shrink-0"></i>
                                    <span>Cetak Slip Gaji</span>
                                </a>
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

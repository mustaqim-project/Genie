@extends('layouts.app')

@section('title', 'Rincian Batch Penggajian ' . $payrollRun->period . ' — GENIE ERP')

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
                <form method="POST" action="{{ route('hrm.payroll.approve', $payrollRun->id) }}" onsubmit="return confirmSweetAlert(event, 'Setujui batch payroll ini?', { isDanger: false, confirmText: 'Ya, Setujui', icon: 'question' });">
                    @csrf
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                        Setujui Batch
                    </button>
                </form>
            @elseif($payrollRun->status === 'APPROVED')
                <form method="POST" action="{{ route('hrm.payroll.disburse', $payrollRun->id) }}" onsubmit="return confirmSweetAlert(event, 'Cairkan dan selesaikan pemotongan kasbon?', { isDanger: false, confirmText: 'Ya, Cairkan', icon: 'question' });">
                    @csrf
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs !bg-emerald-600 hover:!bg-emerald-700 cursor-pointer">
                        Cairkan Payroll
                    </button>
                </form>
            @endif

            <x-action-menu label="Lainnya" size="md" :width="200">
                <a href="{{ route('hrm.payrolls.export-bank', $payrollRun->id) }}" class="action-menu-item">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-purple-600 shrink-0"></i>
                    <span>CSV Bank BCA</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Bento Grid Summary Cards -->
    @php
        $totalGross = $payrollRun->payslips->sum('gross');
        $totalDeductions = $payrollRun->payslips->sum('deductions');
        $totalNet = $payrollRun->payslips->sum('net');
        $totalStaff = $payrollRun->payslips->count();
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold tracking-normal text-slate-400">Total Karyawan</span>
            <div class="text-2xl font-bold font-mono text-slate-900 mt-1">{{ $totalStaff }} Orang</div>
            <p class="text-[11px] text-slate-500 mt-0.5">Staf aktif terdaftar</p>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold tracking-normal text-slate-400">Total Gaji Kotor (Gross)</span>
            <div class="text-2xl font-bold font-mono text-slate-900 mt-1">Rp {{ number_format($totalGross, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-0.5">Termasuk tunjangan & lembur</p>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold tracking-normal text-rose-500">Total Potongan Resmi</span>
            <div class="text-2xl font-bold font-mono text-rose-600 mt-1">Rp {{ number_format($totalDeductions, 0, ',', '.') }}</div>
            <p class="text-[11px] text-slate-500 mt-0.5">BPJS TK, Kesehatan, Kasbon & PPh 21</p>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] p-5 rounded-3xl border border-emerald-200 bg-emerald-50/30 shadow-xs">
            <span class="text-[11px] font-bold tracking-normal text-emerald-700">Total Take Home Pay (Net)</span>
            <div class="text-2xl font-semibold font-mono text-emerald-700 mt-1">Rp {{ number_format($totalNet, 0, ',', '.') }}</div>
            <p class="text-[11px] text-emerald-600 font-medium mt-0.5">Total dana yang dicairkan</p>
        </div>
    </div>

    <!-- Tabel Daftar Slip Gaji Per Karyawan -->
    <div class="bg-white dark:bg-[#1C1C1E] p-6 rounded-3xl border border-slate-200/80 shadow-xs space-y-4">
        <h2 class="text-base font-bold text-slate-900">Daftar Rincian Penggajian Karyawan</h2>

        <div class="overflow-x-auto rounded-2xl border border-slate-200">
            <table class="w-full text-left text-xs text-slate-600">
                <thead class="bg-slate-50 text-slate-500 font-bold text-[11px] tracking-normal border-b border-slate-200">
                    <tr>
                        <th class="px-4 py-3">Nama Pegawai & NIK</th>
                        <th class="px-4 py-3">Rekening Bank</th>
                        <th class="px-4 py-3">Gaji Kotor</th>
                        <th class="px-4 py-3">Potongan</th>
                        <th class="px-4 py-3">Take Home Pay (THP)</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100">
                    @foreach($payrollRun->payslips as $slip)
                        <tr class="hover:bg-slate-50/70 transition">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900">{{ $slip->employee?->full_name }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $slip->employee?->nik }} / {{ $slip->employee?->position }}</div>
                            </td>
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-800">{{ $slip->employee?->bank_name ?: 'BCA' }}</div>
                                <div class="font-mono text-slate-500">{{ $slip->employee?->bank_account_number ?: '-' }}</div>
                            </td>
                            <td class="px-4 py-3 font-mono font-medium text-slate-800">
                                Rp {{ number_format((float) $slip->gross, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 font-mono text-rose-600 font-medium">
                                Rp {{ number_format((float) $slip->deductions, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 font-mono font-bold text-emerald-700 text-sm">
                                Rp {{ number_format((float) $slip->net, 0, ',', '.') }}
                            </td>
                            <td class="px-4 py-3 text-right">
                                <a href="{{ route('hrm.payslips.print', $slip->id) }}" target="_blank"
                                   class="inline-flex items-center px-3 py-1.5 rounded-xl bg-slate-100 hover:bg-slate-200 text-slate-700 font-bold text-xs transition" rel="noopener noreferrer">
                                    <svg class="w-3.5 h-3.5 mr-1 text-slate-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M17 17h2a2 2 0 002-2v-4a2 2 0 00-2-2H5a2 2 0 00-2 2v4a2 2 0 002 2h2m2 4h6a2 2 0 002-2v-4a2 2 0 00-2-2H9a2 2 0 00-2 2v4a2 2 0 002 2zm8-12V5a2 2 0 00-2-2H9a2 2 0 00-2 2v4h10z"/></svg>
                                    Cetak Slip Gaji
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

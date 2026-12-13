@extends('layouts.app')

@section('title', 'Manajemen Penggajian — Batch Baru')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
        includeThr: false,
        totalNetEstimate: 0,
        formatRupiah(num) {
            return 'Rp ' + new Intl.NumberFormat('id-ID').format(num || 0);
        }
     }">

    <x-module-header
        title="Manajemen Penggajian — Batch Baru"
        subtitle="Kalkulasi gaji pokok, tunjangan operasional, insentif PPJK, potongan BPJS TK/Kes, PPh 21 TER, dan cicilan kasbon."
        :breadcrumbs="[
            ['label' => 'Human Capital (HRM)', 'url' => route('hrm.index')],
            ['label' => 'Manajemen Penggajian'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('hrm.index', ['tab' => 'payroll']) }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke HRM</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Main Wizard Form -->
    <form method="POST" action="{{ route('hrm.payrolls.store') }}" class="space-y-6">
        @csrf

        <!-- Periode & Opsi Tambahan -->
        <div class="bg-white dark:bg-[#1C1C1E] p-5 sm:p-6 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white tracking-normal">1. Konfigurasi Periode &amp; Bonus</h2>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label for="payroll_month" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Bulan Periode</label>
                    <select id="payroll_month" name="month" class="input-apple w-full !h-9 !py-1 !text-xs font-semibold">
                        @for($m = 1; $m <= 12; $m++)
                            <option value="{{ $m }}" {{ $m == $month ? 'selected' : '' }}>
                                {{ Carbon\Carbon::create(null, $m)->translatedFormat('F') }}
                            </option>
                        @endfor
                    </select>
                </div>

                <div>
                    <label for="payroll_year" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tahun Periode</label>
                    <select id="payroll_year" name="year" class="input-apple w-full !h-9 !py-1 !text-xs font-semibold tabular-nums">
                        @for($y = date('Y') - 1; $y <= date('Y') + 1; $y++)
                            <option value="{{ $y }}" {{ $y == $year ? 'selected' : '' }}>{{ $y }}</option>
                        @endfor
                    </select>
                </div>

                <div class="flex items-center sm:pt-5">
                    <label for="payroll_include_thr" class="relative flex items-center gap-2.5 cursor-pointer">
                        <input id="payroll_include_thr" type="checkbox" name="include_thr" value="1" x-model="includeThr"
                               class="w-4 h-4 rounded border-slate-300 dark:border-white/20 text-sky-600 focus:ring-sky-500">
                        <span class="text-xs font-semibold text-slate-800 dark:text-slate-200">Sertakan Tunjangan Hari Raya (THR)</span>
                    </label>
                </div>
            </div>
        </div>

        <!-- Tabel Kompensasi Karyawan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
                <div>
                    <h2 class="text-sm font-semibold text-slate-900 dark:text-white tracking-normal">2. Rincian Kompensasi &amp; Potongan Karyawan</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400">Periksa nominal gaji pokok, insentif lembur, dan potongan kasbon sebelum disimpan.</p>
                </div>
                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 px-3 py-1 rounded-full bg-black/[0.05] dark:bg-white/10 tabular-nums">
                    {{ count($employees) }} Karyawan Aktif
                </span>
            </div>

            <div class="table-responsive">
                <table class="w-full text-left text-xs text-slate-600 dark:text-slate-300">
                    <thead class="bg-slate-50 dark:bg-white/[0.04] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-4 py-3">Nama Pegawai &amp; NIK</th>
                            <th class="px-3 py-3">Gaji Pokok</th>
                            <th class="px-3 py-3">Uang Makan</th>
                            <th class="px-3 py-3">Transport</th>
                            <th class="px-3 py-3">Insentif PPJK</th>
                            <th class="px-3 py-3">Lembur Lapangan</th>
                            <th class="px-3 py-3">Potongan Kasbon</th>
                            <th class="px-3 py-3">BPJS (2% + 1%)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06] tabular-nums">
                        @php
                            $defaultMeal = (float) \App\Models\SystemSetting::get('hrm_allowance_meal_idr', 1200000);
                            $defaultTransport = (float) \App\Models\SystemSetting::get('hrm_allowance_transport_idr', 800000);
                            $defaultCustoms = (float) \App\Models\SystemSetting::get('hrm_allowance_customs_idr', 1500000);
                        @endphp
                        @foreach($employees as $emp)
                            @php
                                $base = (float) $emp->base_salary;
                                $contract = $emp->latestContract;
                                $meal = (float) ($contract->allowance_meal ?? $defaultMeal);
                                $transport = (float) ($contract->allowance_transport ?? $defaultTransport);
                                $customs = ($emp->team === 'DOCUMENT' || $emp->team === 'FIELD') ? $defaultCustoms : 0;
                                $advance = $activeLoans[$emp->id] ?? null;
                                $kasbonDeduct = 0;
                                if ($advance && $advance->installments > 0) {
                                    $kasbonDeduct = min(round($advance->amount / $advance->installments), (float) $advance->balance);
                                }
                                $bpjsTotal = round($base * 0.03);
                            @endphp
                            <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors">
                                <td class="px-4 py-3">
                                    <div class="font-semibold text-slate-900 dark:text-white">{{ $emp->full_name }}</div>
                                    <div class="text-[11px] font-mono text-slate-400 dark:text-slate-500">{{ $emp->nik }} / {{ $emp->position }}</div>
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][base_salary]" value="{{ $base }}" aria-label="Gaji pokok {{ $emp->full_name }}"
                                           class="input-apple w-28 !h-8 !px-2 font-mono font-semibold text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][allowance_meal]" value="{{ $meal }}" aria-label="Uang makan {{ $emp->full_name }}"
                                           class="input-apple w-24 !h-8 !px-2 font-mono text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][allowance_transport]" value="{{ $transport }}" aria-label="Tunjangan transport {{ $emp->full_name }}"
                                           class="input-apple w-24 !h-8 !px-2 font-mono text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][allowance_customs]" value="{{ $customs }}" aria-label="Insentif PPJK {{ $emp->full_name }}"
                                           class="input-apple w-24 !h-8 !px-2 font-mono text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][overtime_pay]" value="0" aria-label="Lembur lapangan {{ $emp->full_name }}"
                                           class="input-apple w-24 !h-8 !px-2 font-mono text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3">
                                    <input type="number" step="any" name="employees[{{ $emp->id }}][deduct_kasbon]" value="{{ $kasbonDeduct }}" aria-label="Potongan kasbon {{ $emp->full_name }}"
                                           class="input-apple w-24 !h-8 !px-2 font-mono text-rose-600 dark:text-rose-400 text-xs tabular-nums">
                                </td>
                                <td class="px-3 py-3 font-mono font-semibold text-slate-600 dark:text-slate-300 tabular-nums">
                                    Rp {{ number_format($bpjsTotal, 0, ',', '.') }}
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            <!-- Submit Button Card -->
            <div class="p-4 sm:p-5 flex items-center justify-between border-t border-black/[0.06] dark:border-white/[0.08] flex-wrap gap-3">
                <span class="text-xs text-slate-500 dark:text-slate-400">
                    Sistem otomatis menghitung Take Home Pay bersih dan menerbitkan slip gaji digital dalam status <b>DRAFT</b>.
                </span>

                <div class="flex items-center gap-2.5">
                    <a href="{{ route('hrm.index', ['tab' => 'payroll']) }}" class="btn-apple-gray !h-9 !px-4 !text-xs">
                        Batal
                    </a>
                    <button type="submit" class="btn-apple-filled !h-9 !px-5 !text-xs cursor-pointer">
                        Simpan &amp; Buat Batch Payroll &rarr;
                    </button>
                </div>
            </div>
        </div>
    </form>
</div>
@endsection

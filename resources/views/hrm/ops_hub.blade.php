@extends('layouts.app')

@section('title', 'HR Compliance, Contracts & Exit Clearance')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="HR Compliance & Contracts"
        :subtitle="'Periode Cut-Off Tanggal ' . $cutOff['cutoff_day'] . ': ' . $cutOff['start']->format('d M Y') . ' – ' . $cutOff['end']->format('d M Y') . ' · Reminder PKWT H-14 · Exit Clearance · Pengajuan Payroll → Finance.'"
        :breadcrumbs="[
            ['label' => 'Human Capital (HRM)', 'url' => route('hrm.index')],
            ['label' => 'HR Compliance & Contracts'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('hrm.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0"></i>
                <span>Back to Personnel &amp; Attendance</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 1. Reminder Kontrak PKWT H-14 -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden text-xs">
        <div class="p-4 border-b border-black/[0.06] dark:border-white/10 flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Reminder Kontrak PKWT Mendekati Berakhir (&le; 14 Hari)</h2>
                <p class="text-[11px] text-slate-500">{{ $expiringContracts->count() }} kontrak aktif mendekati H-14.</p>
            </div>
            <form action="{{ route('hrm.ops.pkwt-reminder') }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="btn-apple-filled !h-9 text-xs cursor-pointer">Kirim Reminder PKWT via Email HRM</button>
            </form>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[11px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">Karyawan</th><th class="p-3">No. Kontrak</th><th class="p-3">Tanggal Berakhir</th><th class="p-3">Sisa Hari</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($expiringContracts as $ec)
                        <tr>
                            <td class="p-3 font-bold">{{ $ec->employee?->full_name ?? '-' }}</td>
                            <td class="p-3 font-mono">{{ $ec->number }}</td>
                            <td class="p-3 font-mono">{{ $ec->end_date?->format('d/m/Y') }}</td>
                            <td class="p-3 font-mono font-bold text-amber-600">{{ $ec->end_date ? max(0, now()->diffInDays($ec->end_date, false)) : 0 }} hari</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-400">Tidak ada kontrak PKWT berakhir dalam H-14.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. Exit Clearance & 3. Pengajuan Penggajian HRD -> Finance -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Exit Clearance Karyawan</h2>
            <form action="{{ route('hrm.ops.exit.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">Pegawai *</label>
                    <select name="employee_id" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->nik }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Alasan Keluar *</label>
                    <input type="text" name="reason" required placeholder="Resign / Habis Kontrak" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Tgl Pengajuan *</label>
                    <input type="date" name="resignation_date" value="{{ now()->toDateString() }}" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Hari Kerja Terakhir *</label>
                    <input type="date" name="last_working_date" value="{{ now()->addDays(14)->toDateString() }}" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="btn-apple-filled !h-9 cursor-pointer">Buat Exit Clearance</button>
                </div>
            </form>

            <div class="divide-y divide-black/[0.05] pt-2">
                @forelse($exitClearances as $exc)
                    <div class="py-2.5 flex items-center justify-between">
                        <div>
                            <strong>{{ $exc->employee?->full_name ?? '-' }}</strong> • {{ $exc->reason }}
                            <div class="text-[11px] text-slate-400">Last Day: {{ $exc->last_working_date?->format('d/m/Y') }} • Status: <strong>{{ $exc->status }}</strong></div>
                        </div>
                        @if($exc->status !== 'CLEARED')
                            <form action="{{ route('hrm.ops.exit.clear', $exc->id) }}" method="POST">@csrf
                                <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[11px] font-bold cursor-pointer">Tandai Cleared</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="py-4 text-slate-400 text-center">Belum ada proses exit clearance.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pengajuan Penggajian (HRD &rarr; Finance)</h2>
            <div class="divide-y divide-black/[0.05]">
                @forelse($payrollRuns as $pr)
                    <div class="py-3 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold">Periode {{ $pr->period }}</div>
                            <div class="text-[11px] text-slate-500">Status: <strong>{{ $pr->status }}</strong>
                                @if($pr->requested_to_finance_at) • Diajukan ke Finance: {{ $pr->requested_to_finance_at->format('d/m H:i') }} @endif
                                @if($pr->paid_recap_at) • Dibayar: {{ $pr->paid_recap_at->format('d/m H:i') }} @endif
                            </div>
                        </div>
                        @if(!$pr->requested_to_finance_at && $pr->status !== 'DISBURSED')
                            <form action="{{ route('hrm.ops.payroll.request-finance', $pr->id) }}" method="POST">@csrf
                                <button type="submit" class="px-3 py-1.5 rounded-lg bg-[#0284c7] text-white text-[11px] font-bold cursor-pointer">Ajukan ke Finance</button>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="py-6 text-center text-slate-400">Belum ada payroll run dibuat.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- 4. Master Hari Libur Nasional & Parameter Pajak / PTKP / BPJS -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Kalender Hari Libur Nasional &amp; Pelabuhan ({{ ($holidays ?? collect())->count() }})</h2>
            <form action="{{ route('hrm.ops.holidays.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                @csrf
                <input type="date" name="date" required class="input-apple !h-9 !text-xs">
                <input type="text" name="name" required placeholder="Nama Hari Libur *" class="input-apple !h-9 !text-xs sm:col-span-2">
                <select name="kind" class="input-apple !h-9 !text-xs">
                    <option value="NATIONAL">Nasional</option>
                    <option value="CUTI_BERSAMA">Cuti Bersama</option>
                    <option value="PORT_HOLIDAY">Libur Pelabuhan</option>
                    <option value="COMPANY">Libur Perusahaan</option>
                </select>
                <div class="sm:col-span-4 flex items-center justify-between">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_port_holiday" value="1"> Pelabuhan/Bea Cukai Tutup</label>
                    <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-xs">
                    <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Tambah Hari Libur</span>
                </button>
                </div>
            </form>
            <div class="divide-y divide-black/[0.05] max-h-64 overflow-y-auto">
                @forelse($holidays ?? [] as $hd)
                    <div class="py-2 flex items-center justify-between">
                        <div>
                            <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $hd->date?->format('d/m/Y') }}</span> - {{ $hd->name }}
                            <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 text-[11px]">{{ $hd->kind }}</span>
                        </div>
                        @can('hrm.manage')
                        <form action="{{ route('hrm.ops.holidays.destroy', $hd->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus hari libur {{ $hd->name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 font-bold text-[11px] hover:underline">Hapus</button></form>
                        @endcan
                    </div>
                @empty
                    <div class="py-4 text-center text-slate-400">Belum ada hari libur terdaftar.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-4">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Parameter Pajak Payroll (PPh 21, PTKP &amp; Plafon BPJS)</h2>
            <form action="{{ route('hrm.ops.tax-parameters.update') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Cap BPJS Kes (Rp)</label>
                        <input type="number" step="any" name="bpjs_kes_cap" value="{{ $taxParams['bpjs_kes_cap'] ?? 12000000 }}" required class="input-apple !h-8 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Cap BPJS JP (Rp)</label>
                        <input type="number" step="any" name="bpjs_jp_cap" value="{{ $taxParams['bpjs_jp_cap'] ?? 10042300 }}" required class="input-apple !h-8 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Biaya Jabatan/Thn</label>
                        <input type="number" step="any" name="biaya_jabatan_max_yr" value="{{ $taxParams['biaya_jabatan_max_yr'] ?? 6000000 }}" required class="input-apple !h-8 !text-xs font-mono w-full">
                    </div>
                </div>
                <div class="grid grid-cols-3 gap-2">
                    @foreach(($taxParams['ptkp_rules'] ?? []) as $ptkpCode => $ptkpVal)
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-500 mb-1">PTKP {{ $ptkpCode }}</label>
                            <input type="number" step="any" name="ptkp_rules[{{ $ptkpCode }}]" value="{{ (int) $ptkpVal }}" class="input-apple !h-8 !text-xs font-mono w-full">
                        </div>
                    @endforeach
                </div>
                <div class="flex justify-end"><button type="submit" class="btn-apple-filled !h-8 !px-4 !text-xs">Simpan Parameter Pajak Payroll</button></div>
            </form>
        </div>
    </div>

    <!-- 5. Kuota Cuti (leave_balances) & Kontrak Kerja (employment_contracts) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Master Kuota Saldo Cuti Karyawan</h2>
            <form action="{{ route('hrm.ops.leave-balances.upsert') }}" method="POST" class="grid grid-cols-4 gap-2">
                @csrf
                <select name="employee_id" required class="input-apple !h-8 !text-xs col-span-2">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                    @endforeach
                </select>
                <input type="number" step="any" name="year" value="{{ date('Y') }}" required class="input-apple !h-8 !text-xs font-mono">
                <input type="hidden" name="kind" value="ANNUAL">
                <div class="flex gap-1">
                    <input type="number" step="any" name="balance" value="12" required class="input-apple !h-8 !text-xs font-mono w-16">
                    <button type="submit" class="btn-apple-filled !h-8 !px-2.5 !text-xs flex-1">Set</button>
                </div>
            </form>
            <div class="divide-y divide-black/5 max-h-48 overflow-y-auto">
                @foreach($leaveBalances ?? [] as $lb)
                <div class="py-1.5 flex items-center justify-between">
                    <span><strong>{{ $lb->employee?->full_name ?? '-' }}</strong> ({{ $lb->year }} - {{ $lb->kind }}): <strong class="font-mono">{{ $lb->balance }} hari</strong></span>
                    @can('hrm.manage')
                    <form action="{{ route('hrm.ops.leave-balances.destroy', $lb->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus kuota cuti ini?', { isDanger: true, confirmText: 'Ya, Hapus' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 text-[11px] font-bold">Hapus</button></form>
                    @endcan
                </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 p-5 space-y-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Manajemen Kontrak PKWT / PKWTT</h2>
            <form action="{{ route('hrm.ops.contracts.store') }}" method="POST" class="grid grid-cols-5 gap-2">
                @csrf
                <select name="employee_id" required class="input-apple !h-8 !text-xs col-span-2">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                    @endforeach
                </select>
                <select name="kind" class="input-apple !h-8 !text-xs"><option value="PKWT">PKWT</option><option value="PKWTT">PKWTT</option><option value="INTERNSHIP">Magang</option></select>
                <input type="text" name="number" required placeholder="No Kontrak" class="input-apple !h-8 !text-xs font-mono">
                <button type="submit" class="btn-apple-filled !h-8 !text-xs">+ Kontrak</button>
                <input type="date" name="start_date" value="{{ now()->toDateString() }}" required class="input-apple !h-8 !text-xs col-span-2">
                <input type="date" name="end_date" class="input-apple !h-8 !text-xs col-span-3">
            </form>
            <div class="divide-y divide-black/5 max-h-48 overflow-y-auto">
                @foreach($contracts ?? [] as $ct)
                <div class="py-1.5 flex items-center justify-between">
                    <span><strong class="font-mono">{{ $ct->number }}</strong> ({{ $ct->kind }}) - {{ $ct->employee?->full_name ?? '-' }}</span>
                    @can('hrm.manage')
                    <form action="{{ route('hrm.ops.contracts.destroy', $ct->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus kontrak {{ $ct->number }}?', { isDanger: true, confirmText: 'Ya, Hapus' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 text-[11px] font-bold">Hapus</button></form>
                    @endcan
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

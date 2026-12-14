@extends('layouts.app')

@section('title', 'HR Compliance, Contracts & Exit Clearance')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Kepatuhan HR &amp; Kontrak Kerja"
        :subtitle="'Periode Cut-Off Tanggal ' . $cutOff['cutoff_day'] . ': ' . $cutOff['start']->format('d M Y') . ' – ' . $cutOff['end']->format('d M Y') . ' · Pengingat PKWT · Exit Clearance · Pengajuan Payroll ke Finance.'"
        :breadcrumbs="[
            ['label' => 'Human Capital (HRM)', 'url' => route('hrm.index')],
            ['label' => 'Kepatuhan HR &amp; Kontrak'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('hrm.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0"></i>
                <span>Kembali ke HRM</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 1. Reminder Kontrak PKWT -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Kontrak PKWT Segera Berakhir (&le; 14 Hari)</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">{{ $expiringContracts->count() }} kontrak aktif berakhir dalam 14 hari ke depan.</p>
            </div>
            @canany(['hrm.ops.manage', 'hrm.manage'])
            <form action="{{ route('hrm.ops.pkwt-reminder') }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="btn-apple-filled !h-9 text-xs cursor-pointer">Kirim Pengingat PKWT via Email HRM</button>
            </form>
            @endcanany
        </div>
        <div class="table-responsive">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-white/[0.04] text-[11px] font-semibold uppercase text-slate-500 dark:text-slate-400 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr><th class="p-3">Karyawan</th><th class="p-3">No. Kontrak</th><th class="p-3">Tanggal Berakhir</th><th class="p-3">Sisa Hari</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06] tabular-nums">
                    @forelse($expiringContracts as $ec)
                        <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.025]">
                            <td class="p-3 font-semibold text-slate-900 dark:text-white">{{ $ec->employee?->full_name ?? '-' }}</td>
                            <td class="p-3 font-mono text-slate-700 dark:text-slate-300">{{ $ec->number }}</td>
                            <td class="p-3 font-mono text-slate-600 dark:text-slate-300">{{ $ec->end_date?->format('d/m/Y') }}</td>
                            <td class="p-3 font-mono font-bold text-amber-600 dark:text-amber-400">{{ $ec->end_date ? max(0, now()->diffInDays($ec->end_date, false)) : 0 }} hari</td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-400 dark:text-slate-500">Tidak ada kontrak PKWT berakhir dalam 14 hari ke depan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- 2. Exit Clearance & 3. Pengajuan Penggajian HRD -> Finance -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Exit Clearance Karyawan</h2>
            @canany(['hrm.ops.manage', 'hrm.manage'])
            <form action="{{ route('hrm.ops.exit.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                @csrf
                <div>
                    <label for="exit_employee_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pegawai *</label>
                    <select id="exit_employee_id" name="employee_id" required class="input-apple w-full !h-9 !py-1 !text-xs">
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->nik }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="exit_reason" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alasan Keluar *</label>
                    <input id="exit_reason" type="text" name="reason" required placeholder="Resign / Habis Kontrak" class="input-apple w-full !h-9 !text-xs">
                </div>
                <div>
                    <label for="exit_resignation_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tgl Pengajuan *</label>
                    <input id="exit_resignation_date" type="date" name="resignation_date" value="{{ now()->toDateString() }}" required class="input-apple w-full !h-9 !text-xs">
                </div>
                <div>
                    <label for="exit_last_working_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Hari Kerja Terakhir *</label>
                    <input id="exit_last_working_date" type="date" name="last_working_date" value="{{ now()->addDays(14)->toDateString() }}" required class="input-apple w-full !h-9 !text-xs">
                </div>
                <div class="sm:col-span-2">
                    <button type="submit" class="btn-apple-filled !h-9 cursor-pointer">Buat Exit Clearance</button>
                </div>
            </form>
            @endcanany

            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] pt-2">
                @forelse($exitClearances as $exc)
                    <div class="py-2.5 flex items-center justify-between gap-2">
                        <div>
                            <strong class="text-slate-900 dark:text-white">{{ $exc->employee?->full_name ?? '-' }}</strong> <span class="text-slate-600 dark:text-slate-300">&bull; {{ $exc->reason }}</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">Hari Terakhir: {{ $exc->last_working_date?->format('d/m/Y') }} &bull; Status: <strong class="text-slate-700 dark:text-slate-200">{{ $exc->status }}</strong></div>
                        </div>
                        @if($exc->status !== 'CLEARED')
                            @canany(['hrm.ops.manage', 'hrm.manage'])
                            <form action="{{ route('hrm.ops.exit.clear', $exc->id) }}" method="POST">@csrf
                                <button type="submit" class="btn-apple-gray !h-8 !px-2.5 !text-[11px] text-emerald-700 dark:text-emerald-300 cursor-pointer">Tandai Cleared</button>
                            </form>
                            @endcanany
                        @endif
                    </div>
                @empty
                    <div class="py-4 text-slate-400 dark:text-slate-500 text-center">Belum ada proses exit clearance.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Pengajuan Penggajian (HRD &rarr; Finance)</h2>
            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                @forelse($payrollRuns as $pr)
                    <div class="py-3 flex items-center justify-between gap-2">
                        <div>
                            <div class="font-mono font-bold text-slate-900 dark:text-white">Periode {{ $pr->period }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Status: <strong class="text-slate-700 dark:text-slate-200">{{ $pr->status }}</strong>
                                @if($pr->requested_to_finance_at) &bull; Diajukan ke Finance: {{ $pr->requested_to_finance_at->format('d/m H:i') }} @endif
                                @if($pr->paid_recap_at) &bull; Dibayar: {{ $pr->paid_recap_at->format('d/m H:i') }} @endif
                            </div>
                        </div>
                        @if(!$pr->requested_to_finance_at && $pr->status !== 'DISBURSED')
                            @canany(['hrm.ops.manage', 'hrm.manage'])
                            <form action="{{ route('hrm.ops.payroll.request-finance', $pr->id) }}" method="POST">@csrf
                                <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer">Ajukan ke Finance</button>
                            </form>
                            @endcanany
                        @endif
                    </div>
                @empty
                    <div class="py-6 text-center text-slate-400 dark:text-slate-500">Belum ada batch penggajian dibuat.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- 4. Master Hari Libur Nasional & Parameter Pajak / PTKP / BPJS -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white tabular-nums">Kalender Hari Libur Nasional &amp; Pelabuhan ({{ ($holidays ?? collect())->count() }})</h2>
            @canany(['hrm.ops.manage', 'hrm.manage'])
            <form action="{{ route('hrm.ops.holidays.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                @csrf
                <input type="date" name="date" required aria-label="Tanggal hari libur" class="input-apple !h-9 !text-xs">
                <input type="text" name="name" required aria-label="Nama hari libur" placeholder="Nama Hari Libur *" class="input-apple !h-9 !text-xs sm:col-span-2">
                <select name="kind" aria-label="Jenis hari libur" class="input-apple !h-9 !py-1 !text-xs">
                    <option value="NATIONAL">Nasional</option>
                    <option value="CUTI_BERSAMA">Cuti Bersama</option>
                    <option value="PORT_HOLIDAY">Libur Pelabuhan</option>
                    <option value="COMPANY">Libur Perusahaan</option>
                </select>
                <div class="sm:col-span-4 flex flex-wrap items-center justify-between gap-2">
                    <label for="holiday_is_port" class="inline-flex items-center gap-1.5 text-slate-700 dark:text-slate-300 cursor-pointer"><input id="holiday_is_port" type="checkbox" name="is_port_holiday" value="1"> Pelabuhan/Bea Cukai Tutup</label>
                    <button type="submit" class="btn-apple-filled !h-9 !px-3.5 !text-xs cursor-pointer">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Hari Libur</span>
                    </button>
                </div>
            </form>
            @endcanany
            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] max-h-64 overflow-y-auto">
                @forelse($holidays ?? [] as $hd)
                    <div class="py-2 flex items-center justify-between gap-2">
                        <div class="text-slate-700 dark:text-slate-300">
                            <span class="font-mono font-bold text-slate-900 dark:text-white tabular-nums">{{ $hd->date?->format('d/m/Y') }}</span> - {{ $hd->name }}
                            <span class="ml-1 px-1.5 py-0.5 rounded bg-black/[0.05] dark:bg-white/10 text-slate-600 dark:text-slate-300 text-[11px]">{{ $hd->kind }}</span>
                        </div>
                        @canany(['hrm.ops.manage', 'hrm.manage'])
                        <form action="{{ route('hrm.ops.holidays.destroy', $hd->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus hari libur {{ $hd->name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 dark:text-rose-400 font-semibold text-[11px] hover:underline cursor-pointer">Hapus</button></form>
                        @endcanany
                    </div>
                @empty
                    <div class="py-4 text-center text-slate-400 dark:text-slate-500">Belum ada hari libur terdaftar.</div>
                @endforelse
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Parameter Pajak Payroll (PPh 21, PTKP &amp; Plafon BPJS)</h2>
            <form action="{{ route('hrm.ops.tax-parameters.update') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    <div>
                        <label for="tax_bpjs_kes_cap" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Cap BPJS Kes (Rp)</label>
                        <input id="tax_bpjs_kes_cap" type="number" step="any" name="bpjs_kes_cap" value="{{ $taxParams['bpjs_kes_cap'] ?? 12000000 }}" required class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                    </div>
                    <div>
                        <label for="tax_bpjs_jp_cap" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Cap BPJS JP (Rp)</label>
                        <input id="tax_bpjs_jp_cap" type="number" step="any" name="bpjs_jp_cap" value="{{ $taxParams['bpjs_jp_cap'] ?? 10042300 }}" required class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                    </div>
                    <div>
                        <label for="tax_biaya_jabatan" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Biaya Jabatan/Thn</label>
                        <input id="tax_biaya_jabatan" type="number" step="any" name="biaya_jabatan_max_yr" value="{{ $taxParams['biaya_jabatan_max_yr'] ?? 6000000 }}" required class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                    @foreach(($taxParams['ptkp_rules'] ?? []) as $ptkpCode => $ptkpVal)
                        <div>
                            <label for="ptkp_{{ $ptkpCode }}" class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">PTKP {{ $ptkpCode }}</label>
                            <input id="ptkp_{{ $ptkpCode }}" type="number" step="any" name="ptkp_rules[{{ $ptkpCode }}]" value="{{ (int) $ptkpVal }}" class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                        </div>
                    @endforeach
                </div>
                @canany(['hrm.ops.manage', 'hrm.manage'])
                <div class="flex justify-end"><button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">Simpan Parameter Pajak Payroll</button></div>
                @endcanany
            </form>
        </div>
    </div>

    <!-- 5. Kuota Cuti (leave_balances) & Kontrak Kerja (employment_contracts) -->
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-6 text-xs">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Master Kuota Saldo Cuti Karyawan</h2>
            @canany(['hrm.ops.manage', 'hrm.manage'])
            <form action="{{ route('hrm.ops.leave-balances.upsert') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-2">
                @csrf
                <select name="employee_id" required aria-label="Pilih karyawan untuk kuota cuti" class="input-apple !h-9 !py-1 !text-xs sm:col-span-2">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                    @endforeach
                </select>
                <input type="number" step="any" name="year" value="{{ date('Y') }}" required aria-label="Tahun kuota cuti" class="input-apple !h-9 !text-xs font-mono tabular-nums">
                <input type="hidden" name="kind" value="ANNUAL">
                <div class="flex gap-1.5">
                    <input type="number" step="any" name="balance" value="12" required aria-label="Jumlah saldo hari cuti" class="input-apple !h-9 !text-xs font-mono w-20 tabular-nums">
                    <button type="submit" class="btn-apple-filled !h-9 !px-3 !text-xs flex-1 cursor-pointer">Set</button>
                </div>
            </form>
            @endcanany
            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] max-h-48 overflow-y-auto">
                @foreach($leaveBalances ?? [] as $lb)
                <div class="py-1.5 flex items-center justify-between gap-2 text-slate-700 dark:text-slate-300">
                    <span><strong class="text-slate-900 dark:text-white">{{ $lb->employee?->full_name ?? '-' }}</strong> ({{ $lb->year }} - {{ $lb->kind }}): <strong class="font-mono tabular-nums">{{ $lb->balance }} hari</strong></span>
                    @canany(['hrm.ops.manage', 'hrm.manage'])
                    <form action="{{ route('hrm.ops.leave-balances.destroy', $lb->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus kuota cuti ini?', { isDanger: true, confirmText: 'Ya, Hapus' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 dark:text-rose-400 text-[11px] font-semibold hover:underline cursor-pointer">Hapus</button></form>
                    @endcanany
                </div>
                @endforeach
            </div>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3">
            <h2 class="text-sm font-semibold text-slate-900 dark:text-white">Manajemen Kontrak PKWT / PKWTT</h2>
            @canany(['hrm.ops.manage', 'hrm.manage'])
            <form action="{{ route('hrm.ops.contracts.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-5 gap-2">
                @csrf
                <select name="employee_id" required aria-label="Pilih karyawan untuk kontrak" class="input-apple !h-9 !py-1 !text-xs sm:col-span-2">
                    @foreach($employees as $emp)
                        <option value="{{ $emp->id }}">{{ $emp->full_name }}</option>
                    @endforeach
                </select>
                <select name="kind" aria-label="Jenis kontrak kerja" class="input-apple !h-9 !py-1 !text-xs"><option value="PKWT">PKWT</option><option value="PKWTT">PKWTT</option><option value="INTERNSHIP">Magang</option></select>
                <input type="text" name="number" required aria-label="Nomor kontrak" placeholder="No. Kontrak" class="input-apple !h-9 !text-xs font-mono">
                <button type="submit" class="btn-apple-filled !h-9 !text-xs cursor-pointer">+ Kontrak</button>
                <input type="date" name="start_date" value="{{ now()->toDateString() }}" required aria-label="Tanggal mulai kontrak" class="input-apple !h-9 !text-xs sm:col-span-2">
                <input type="date" name="end_date" aria-label="Tanggal berakhir kontrak" class="input-apple !h-9 !text-xs sm:col-span-3">
            </form>
            @endcanany
            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] max-h-48 overflow-y-auto">
                @foreach($contracts ?? [] as $ct)
                <div class="py-1.5 flex items-center justify-between gap-2 text-slate-700 dark:text-slate-300">
                    <span><strong class="font-mono text-slate-900 dark:text-white">{{ $ct->number }}</strong> ({{ $ct->kind }}) - {{ $ct->employee?->full_name ?? '-' }}</span>
                    @canany(['hrm.ops.manage', 'hrm.manage'])
                    <form action="{{ route('hrm.ops.contracts.destroy', $ct->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus kontrak {{ $ct->number }}?', { isDanger: true, confirmText: 'Ya, Hapus' });">@csrf @method('DELETE')<button type="submit" class="text-rose-600 dark:text-rose-400 text-[11px] font-semibold hover:underline cursor-pointer">Hapus</button></form>
                    @endcanany
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

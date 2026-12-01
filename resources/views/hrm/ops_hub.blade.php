@extends('layouts.app')

@section('title', 'HRM Kebijakan, PKWT H-14, Exit Clearance & Pengajuan Gaji')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">

    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">Pusat Kebijakan HRM &amp; Kepatuhan</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Periode Cut-Off Tanggal {{ $cutOff['cutoff_day'] }}: <strong>{{ $cutOff['start']->format('d M Y') }} – {{ $cutOff['end']->format('d M Y') }}</strong> • Reminder PKWT H-14 • Exit Clearance • Pengajuan Gaji HRD &rarr; Finance.
            </p>
        </div>
        <a href="{{ route('hrm.index') }}" class="btn-apple-gray">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Kembali ke HRM Hub</span>
        </a>
    </div>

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
                <thead class="bg-black/[0.02] text-[10px] font-bold uppercase text-slate-500">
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
                            <div class="text-[10px] text-slate-400">Last Day: {{ $exc->last_working_date?->format('d/m/Y') }} • Status: <strong>{{ $exc->status }}</strong></div>
                        </div>
                        @if($exc->status !== 'CLEARED')
                            <form action="{{ route('hrm.ops.exit.clear', $exc->id) }}" method="POST">@csrf
                                <button type="submit" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold cursor-pointer">Tandai Cleared</button>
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
</div>
@endsection

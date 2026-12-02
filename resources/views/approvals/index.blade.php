@extends('layouts.app')

@section('title', 'Pusat Approval Terpadu')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Pusat Persetujuan Terpadu (Approval Center)"
        subtitle="Agregasi seluruh otorisasi lintas modul (AP, Expense, Diskon Quotation, F16 Stage Jump, HRM, Payroll, Email Automation) dengan penegakan Segregation of Duties."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Approval Center']
        ]"
        :badge="$stats['pending'] . ' Menunggu'"
        badgeTone="{{ $stats['pending'] > 0 ? 'amber' : 'emerald' }}"
    />

    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4">
        <a href="{{ route('approvals.index', ['tab' => 'pending']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 rounded-[16px] bg-white dark:bg-[#1C1C1E] border {{ $tab === 'pending' ? 'border-sky-600 ring-2 ring-sky-600/20' : 'border-black/5 dark:border-white/10' }} shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-black/50 dark:text-white/50">Menunggu Persetujuan</div>
            <div class="text-2xl font-bold font-mono tabular-nums text-amber-600 dark:text-amber-400 mt-1">{{ $stats['pending'] }}</div>
        </a>
        <a href="{{ route('approvals.index', ['tab' => 'submitted']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 rounded-[16px] bg-white dark:bg-[#1C1C1E] border {{ $tab === 'submitted' ? 'border-sky-600 ring-2 ring-sky-600/20' : 'border-black/5 dark:border-white/10' }} shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-black/50 dark:text-white/50">Pengajuan Saya</div>
            <div class="text-2xl font-bold font-mono tabular-nums text-sky-600 dark:text-sky-400 mt-1">{{ $stats['submitted'] }}</div>
        </a>
        <a href="{{ route('approvals.index', ['tab' => 'approved']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 rounded-[16px] bg-white dark:bg-[#1C1C1E] border {{ $tab === 'approved' ? 'border-sky-600 ring-2 ring-sky-600/20' : 'border-black/5 dark:border-white/10' }} shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-black/50 dark:text-white/50">Disetujui</div>
            <div class="text-2xl font-bold font-mono tabular-nums text-emerald-600 dark:text-emerald-400 mt-1">{{ $stats['approved'] }}</div>
        </a>
        <a href="{{ route('approvals.index', ['tab' => 'rejected']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 rounded-[16px] bg-white dark:bg-[#1C1C1E] border {{ $tab === 'rejected' ? 'border-sky-600 ring-2 ring-sky-600/20' : 'border-black/5 dark:border-white/10' }} shadow-xs">
            <div class="text-[11px] font-semibold uppercase tracking-wider text-black/50 dark:text-white/50">Ditolak / Revisi</div>
            <div class="text-2xl font-bold font-mono tabular-nums text-rose-600 dark:text-rose-400 mt-1">{{ $stats['rejected'] }}</div>
        </a>
    </div>

    <div class="flex flex-wrap items-center justify-between gap-2 border-b border-black/[0.06] dark:border-white/[0.08] pb-3">
        <div class="flex flex-wrap gap-2">
            @foreach(['pending' => 'Pending Approvals', 'submitted' => 'My Submitted', 'approved' => 'Approved', 'rejected' => 'Rejected', 'rules' => 'Approval Rules & SoD', 'history' => 'Audit History'] as $tKey => $tLabel)
                <a href="{{ route('approvals.index', ['tab' => $tKey, 'module' => $moduleFilter]) }}"
                   class="min-h-[40px] sm:min-h-[36px] inline-flex items-center px-3.5 py-2 rounded-xl text-xs font-semibold transition-all {{ $tab === $tKey ? 'bg-sky-600 text-white shadow-xs' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.12]' }}">
                    {{ $tLabel }}
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('approvals.index') }}" class="flex items-center gap-2">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <select name="module" onchange="this.form.submit()" class="min-h-[36px] rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] px-3 py-1.5 text-xs font-semibold text-slate-700 dark:text-slate-200">
                <option value="ALL" @selected($moduleFilter === 'ALL')>Semua Modul</option>
                <option value="FINANCE_AP" @selected($moduleFilter === 'FINANCE_AP')>Finance AP (Vendor Bill)</option>
                <option value="FINANCE_EXPENSE" @selected($moduleFilter === 'FINANCE_EXPENSE')>Finance Expense</option>
                <option value="DO_PAYMENT" @selected($moduleFilter === 'DO_PAYMENT')>DO Payment</option>
                <option value="DOCUMENT_REVIEW" @selected($moduleFilter === 'DOCUMENT_REVIEW')>Review Draft PIB/PEB</option>
                <option value="CUSTOMS_CLIENT_HS" @selected($moduleFilter === 'CUSTOMS_CLIENT_HS')>Kamus HS Klien</option>
                <option value="CRM_QUOTATION" @selected($moduleFilter === 'CRM_QUOTATION')>CRM Quotation</option>
                <option value="CUSTOMS_F16" @selected($moduleFilter === 'CUSTOMS_F16')>Customs F16 Jump</option>
                <option value="HRM" @selected($moduleFilter === 'HRM')>HRM (Cuti/Lembur/Kasbon)</option>
                <option value="HRM_PAYROLL" @selected($moduleFilter === 'HRM_PAYROLL')>Payroll Run</option>
                <option value="EMAIL_AUTOMATION" @selected($moduleFilter === 'EMAIL_AUTOMATION')>Email Automation</option>
            </select>
        </form>
    </div>

    @if($tab === 'rules')
        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10 shadow-xs overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-3">Modul</th>
                        <th class="px-4 py-3">Aturan / Ambang Batas</th>
                        <th class="px-4 py-3">Approver Berwenang</th>
                        <th class="px-4 py-3">Kontrol SoD</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @foreach($approvalRules as $rule)
                    <tr>
                        <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $rule['module'] }}</td>
                        <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $rule['trigger'] }}</td>
                        <td class="px-4 py-3 font-mono text-sky-600">{{ $rule['approver'] }}</td>
                        <td class="px-4 py-3 text-slate-600 dark:text-slate-400">{{ $rule['sod'] }}</td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    @elseif($tab === 'history')
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 overflow-hidden">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-3">Waktu</th>
                        <th class="px-4 py-3">Aktor</th>
                        <th class="px-4 py-3">Aksi</th>
                        <th class="px-4 py-3">Entitas</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($historyLogs as $log)
                    <tr>
                        <td class="px-4 py-3 font-mono tabular-nums text-slate-500">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                        <td class="px-4 py-3 font-semibold">{{ $log->actor?->name ?? 'SYSTEM' }}</td>
                        <td class="px-4 py-3"><span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-slate-800 font-mono text-[11px]">{{ $log->action }}</span></td>
                        <td class="px-4 py-3 font-mono text-[11px]">{{ class_basename((string) $log->object_type) }} #{{ $log->object_id }}</td>
                    </tr>
                    @empty
                    <tr><td colspan="4" class="px-4 py-8 text-center text-slate-400">Belum ada riwayat keputusan approval.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @else
        <div class="rounded-2xl bg-white dark:bg-slate-900 border border-slate-200 dark:border-slate-800 overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-slate-800/60 text-slate-500 uppercase">
                    <tr>
                        <th class="px-4 py-3">No. Dokumen</th>
                        <th class="px-4 py-3">Modul &amp; Konteks</th>
                        <th class="px-4 py-3">Pemohon</th>
                        <th class="px-4 py-3 text-right">Nominal</th>
                        <th class="px-4 py-3">Approver</th>
                        <th class="px-4 py-3">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-slate-800">
                    @forelse($activeItems as $item)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-slate-800/40">
                        <td class="px-4 py-3 font-mono tabular-nums font-semibold text-sky-600">{{ $item['doc_no'] }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $item['title'] }}</div>
                            <div class="text-[11px] text-slate-500">{{ $item['module'] }} @if($item['project_no']) &bull; Proyek {{ $item['project_no'] }} @endif</div>
                        </td>
                        <td class="px-4 py-3">{{ $item['requester_name'] }}</td>
                        <td class="px-4 py-3 text-right font-mono tabular-nums">
                            {{ $item['amount'] !== null ? 'Rp ' . number_format($item['amount'], 0, ',', '.') : '-' }}
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px]">{{ $item['approver_role'] }}</td>
                        <td class="px-4 py-3">
                            <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold uppercase {{ $item['status_bucket'] === 'PENDING' ? 'bg-amber-100 text-amber-800' : ($item['status_bucket'] === 'REJECTED' ? 'bg-rose-100 text-rose-800' : 'bg-emerald-100 text-emerald-800') }}">
                                {{ $item['status'] }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <a href="{{ $item['link'] }}" class="px-2.5 py-1.5 rounded-xl bg-slate-100 dark:bg-slate-800 text-slate-700 dark:text-slate-200 hover:bg-slate-200 font-semibold">Detail</a>
                                @if($item['can_decide'])
                                    <div x-data="{ openReject: false }" class="inline-flex items-center gap-1.5">
                                        <form action="{{ route('approvals.decide') }}" method="POST" class="inline">
                                            @csrf
                                            <input type="hidden" name="source_type" value="{{ $item['source_type'] }}">
                                            <input type="hidden" name="source_id" value="{{ $item['source_id'] }}">
                                            <input type="hidden" name="decision" value="APPROVE">
                                            <button type="submit" class="px-2.5 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-semibold">Approve</button>
                                        </form>
                                        <button type="button" @click="openReject = !openReject" class="px-2.5 py-1.5 rounded-xl bg-rose-600 hover:bg-rose-700 text-white font-semibold">Reject</button>
                                        <form x-show="openReject" x-cloak action="{{ route('approvals.decide') }}" method="POST" class="inline-flex items-center gap-1 ml-1">
                                            @csrf
                                            <input type="hidden" name="source_type" value="{{ $item['source_type'] }}">
                                            <input type="hidden" name="source_id" value="{{ $item['source_id'] }}">
                                            <input type="hidden" name="decision" value="REJECT">
                                            <input type="text" name="reason" required placeholder="Alasan penolakan..." class="w-40 px-2 py-1 rounded-lg border border-rose-300 dark:border-rose-700 bg-white dark:bg-slate-800 text-[11px] text-slate-900 dark:text-white">
                                            <button type="submit" class="px-2 py-1 rounded-lg bg-rose-700 hover:bg-rose-800 text-white text-[11px] font-semibold">Konfirmasi</button>
                                        </form>
                                    </div>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="7" class="px-4 py-8 text-center text-slate-400">Tidak ada item persetujuan pada tab ini.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    @endif
</div>
@endsection

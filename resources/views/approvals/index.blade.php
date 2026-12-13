@extends('layouts.app')

@section('title', 'Approval Center')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Approval Center"
        subtitle="Pusat otorisasi terpadu lintas modul dengan kontrol pemisahan wewenang."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Approval Center']
        ]"
        :badge="$stats['pending'] . ' Menunggu'"
        badgeTone="{{ $stats['pending'] > 0 ? 'amber' : 'emerald' }}"
    />

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan status persetujuan"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <a href="{{ route('approvals.index', ['tab' => 'pending']) }}"
               class="p-4 sm:p-5 transition-colors hover:bg-black/[0.02] dark:hover:bg-white/[0.02] {{ $tab === 'pending' ? 'bg-[#0284c7]/[0.04] dark:bg-[#0A84FF]/[0.08]' : '' }}">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Menunggu Persetujuan</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['pending'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">
                    {{ $stats['pending'] }}
                </div>
            </a>
            <a href="{{ route('approvals.index', ['tab' => 'submitted']) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 transition-colors hover:bg-black/[0.02] dark:hover:bg-white/[0.02] {{ $tab === 'submitted' ? 'bg-[#0284c7]/[0.04] dark:bg-[#0A84FF]/[0.08]' : '' }}">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Pengajuan Saya</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['submitted'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-black dark:text-white' }}">
                    {{ $stats['submitted'] }}
                </div>
            </a>
            <a href="{{ route('approvals.index', ['tab' => 'approved']) }}"
               class="p-4 sm:p-5 transition-colors hover:bg-black/[0.02] dark:hover:bg-white/[0.02] {{ $tab === 'approved' ? 'bg-[#0284c7]/[0.04] dark:bg-[#0A84FF]/[0.08]' : '' }}">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Disetujui</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['approved'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">
                    {{ $stats['approved'] }}
                </div>
            </a>
            <a href="{{ route('approvals.index', ['tab' => 'rejected']) }}"
               class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0 transition-colors hover:bg-black/[0.02] dark:hover:bg-white/[0.02] {{ $tab === 'rejected' ? 'bg-[#0284c7]/[0.04] dark:bg-[#0A84FF]/[0.08]' : '' }}">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Ditolak / Revisi</div>
                <div class="text-[24px] font-semibold font-mono tabular-nums mt-1 {{ ($stats['rejected'] ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-black dark:text-white' }}">
                    {{ $stats['rejected'] }}
                </div>
            </a>
        </div>
    </section>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-black/[0.06] dark:border-white/[0.08] pb-3">
        <div class="flex items-center gap-1.5 overflow-x-auto no-scrollbar pb-1 sm:pb-0">
            @foreach(['pending' => 'Menunggu', 'submitted' => 'Pengajuan Saya', 'approved' => 'Disetujui', 'rejected' => 'Ditolak', 'rules' => 'Aturan & SoD', 'history' => 'Riwayat Audit'] as $tKey => $tLabel)
                <a href="{{ route('approvals.index', ['tab' => $tKey, 'module' => $moduleFilter]) }}"
                   class="min-h-[44px] sm:min-h-[36px] inline-flex items-center px-3.5 py-1.5 rounded-xl text-xs font-semibold whitespace-nowrap transition-colors {{ $tab === $tKey ? 'bg-[#0284c7] text-white' : 'bg-black/[0.04] dark:bg-white/[0.07] text-slate-700 dark:text-slate-300 hover:bg-black/[0.08] dark:hover:bg-white/[0.12]' }}">
                    {{ $tLabel }}
                </a>
            @endforeach
        </div>
        <form method="GET" action="{{ route('approvals.index') }}" class="flex items-center gap-2 shrink-0">
            <input type="hidden" name="tab" value="{{ $tab }}">
            <label for="approval-module-filter" class="sr-only">Filter Modul</label>
            <select id="approval-module-filter" name="module" onchange="this.form.submit()"
                    class="min-h-[44px] sm:min-h-[36px] w-full sm:w-auto rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] px-3 py-1.5 text-xs font-medium text-slate-700 dark:text-slate-200 focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                <option value="ALL" @selected($moduleFilter === 'ALL')>Semua Modul</option>
                <option value="FINANCE_AP" @selected($moduleFilter === 'FINANCE_AP')>Finance AP (Tagihan Vendor)</option>
                <option value="FINANCE_EXPENSE" @selected($moduleFilter === 'FINANCE_EXPENSE')>Finance Expense</option>
                <option value="DO_PAYMENT" @selected($moduleFilter === 'DO_PAYMENT')>Pembayaran DO</option>
                <option value="DOCUMENT_REVIEW" @selected($moduleFilter === 'DOCUMENT_REVIEW')>Review Draft PIB/PEB</option>
                <option value="CUSTOMS_CLIENT_HS" @selected($moduleFilter === 'CUSTOMS_CLIENT_HS')>Kamus HS Klien</option>
                <option value="CRM_QUOTATION" @selected($moduleFilter === 'CRM_QUOTATION')>CRM Quotation</option>
                <option value="CUSTOMS_F16" @selected($moduleFilter === 'CUSTOMS_F16')>Lompat Tahap Pabean</option>
                <option value="HRM" @selected($moduleFilter === 'HRM')>HRM (Cuti/Lembur/Kasbon)</option>
                <option value="HRM_PAYROLL" @selected($moduleFilter === 'HRM_PAYROLL')>Payroll Bulanan</option>
                <option value="EMAIL_AUTOMATION" @selected($moduleFilter === 'EMAIL_AUTOMATION')>Otomasi Email</option>
            </select>
        </form>
    </div>

    @if($tab === 'rules')
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-4 py-3">Modul</th>
                            <th class="px-4 py-3">Aturan / Ambang Batas</th>
                            <th class="px-4 py-3">Approver Berwenang</th>
                            <th class="px-4 py-3">Kontrol SoD</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @foreach($approvalRules as $rule)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02]">
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $rule['module'] }}</td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $rule['trigger'] }}</td>
                            <td class="px-4 py-3 font-mono text-[#0284c7] dark:text-[#0A84FF]">{{ $rule['approver'] }}</td>
                            <td class="px-4 py-3 text-slate-600 dark:text-slate-400">{{ $rule['sod'] }}</td>
                        </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    @elseif($tab === 'history')
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-4 py-3">Waktu</th>
                            <th class="px-4 py-3">Aktor</th>
                            <th class="px-4 py-3">Aksi</th>
                            <th class="px-4 py-3">Entitas</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($historyLogs as $log)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02]">
                            <td class="px-4 py-3 font-mono tabular-nums text-slate-500 dark:text-slate-400 whitespace-nowrap">{{ $log->created_at?->format('d/m/Y H:i') }}</td>
                            <td class="px-4 py-3 font-semibold text-slate-900 dark:text-white">{{ $log->actor?->name ?? 'SYSTEM' }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">{{ $log->action }}</td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-600 dark:text-slate-400">{{ class_basename((string) $log->object_type) }} #{{ $log->object_id }}</td>
                        </tr>
                        @empty
                        <tr><td colspan="4" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Belum ada riwayat keputusan persetujuan.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @else
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="table-responsive overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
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
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($activeItems as $item)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="px-4 py-3 font-mono tabular-nums font-semibold text-[#0284c7] dark:text-[#0A84FF] whitespace-nowrap">{{ $item['doc_no'] }}</td>
                            <td class="px-4 py-3">
                                <div class="font-semibold text-slate-900 dark:text-white">{{ $item['title'] }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $item['module'] }} @if($item['project_no']) &bull; Proyek {{ $item['project_no'] }} @endif</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-300">{{ $item['requester_name'] }}</td>
                            <td class="px-4 py-3 text-right font-mono tabular-nums text-slate-900 dark:text-white whitespace-nowrap">
                                {{ $item['amount'] !== null ? 'Rp ' . number_format($item['amount'], 0, ',', '.') : '-' }}
                            </td>
                            <td class="px-4 py-3 font-mono text-[11px] text-slate-600 dark:text-slate-400">{{ $item['approver_role'] }}</td>
                            <td class="px-4 py-3">
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold whitespace-nowrap
                                    {{ $item['status_bucket'] === 'PENDING' ? 'bg-amber-500/12 text-amber-700 dark:text-amber-300' : ($item['status_bucket'] === 'REJECTED' ? 'bg-rose-500/12 text-rose-700 dark:text-rose-300' : 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300') }}">
                                    <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                                    <span>{{ $item['status'] }}</span>
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="{{ $item['link'] }}" class="btn-apple-gray !min-h-[32px] !h-8 !px-3 !text-[11px]">Detail</a>
                                    @if($item['can_decide'])
                                        <div x-data="{ openReject: false }" class="inline-flex items-center gap-1.5">
                                            <form action="{{ route('approvals.decide') }}" method="POST" class="inline">
                                                @csrf
                                                <input type="hidden" name="source_type" value="{{ $item['source_type'] }}">
                                                <input type="hidden" name="source_id" value="{{ $item['source_id'] }}">
                                                <input type="hidden" name="decision" value="APPROVE">
                                                <button type="submit" class="min-h-[32px] h-8 px-3 rounded-[10px] bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-semibold cursor-pointer transition-colors">Setujui</button>
                                            </form>
                                            <button type="button" @click="openReject = !openReject" class="min-h-[32px] h-8 px-3 rounded-[10px] bg-rose-500/12 hover:bg-rose-500/20 text-rose-700 dark:text-rose-300 text-[11px] font-semibold cursor-pointer transition-colors">Tolak</button>
                                            <form x-show="openReject" x-cloak action="{{ route('approvals.decide') }}" method="POST" class="inline-flex items-center gap-1 ml-1">
                                                @csrf
                                                <input type="hidden" name="source_type" value="{{ $item['source_type'] }}">
                                                <input type="hidden" name="source_id" value="{{ $item['source_id'] }}">
                                                <input type="hidden" name="decision" value="REJECT">
                                                <input type="text" name="reason" required aria-label="Alasan penolakan" placeholder="Alasan penolakan..." class="w-40 h-8 px-2.5 rounded-lg border border-rose-300 dark:border-rose-700 bg-white dark:bg-[#2C2C2E] text-[11px] text-slate-900 dark:text-white">
                                                <button type="submit" class="h-8 px-2.5 rounded-lg bg-rose-600 hover:bg-rose-700 text-white text-[11px] font-semibold cursor-pointer">Kirim</button>
                                            </form>
                                        </div>
                                    @endif
                                </div>
                            </td>
                        </tr>
                        @empty
                        <tr><td colspan="7" class="px-4 py-10 text-center text-slate-500 dark:text-slate-400">Tidak ada item persetujuan pada tab ini.</td></tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>
    @endif
</div>
@endsection

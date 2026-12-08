@extends('layouts.app')

@section('title', 'Dashboard Operasional Kepabeanan & Logistik')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ docFilter: 'ALL' }">

    <!-- 1. TOOLBAR / PAGE HEADER (Unified Module Header) -->
    <x-module-header
        title="Sistem Operasional Kepabeanan & Logistik"
        subtitle="Pusat kendali proyek pengapalan: penerimaan berkas, draf PIB/PEB, pengajuan CEISA 4.0, penebusan DO pelayaran, dan pengeluaran barang pelabuhan."
        badge="CEISA 4.0 Live"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'GENIE ERP', 'url' => route('dashboard')],
            ['label' => 'Dashboard Operasional'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('core.document.index') }}" class="btn-apple-filled">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Proyek Pengapalan</span>
            </a>

            <a href="{{ route('bc20.index') }}" class="btn-apple-gray">
                <i data-lucide="file-down" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                <span>BC 2.0 (PIB)</span>
            </a>

            <a href="{{ route('bc30.index') }}" class="btn-apple-gray">
                <i data-lucide="file-up" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                <span>BC 3.0 (PEB)</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 1.5 ROLE-AWARE DEPARTMENT FOCUS WIDGET (12 OFFICIAL RBAC ROLES) -->
    @if(!empty($roleDashboard))
    <section class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.10] p-4 sm:p-5 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-black/5 dark:border-white/5">
            <div class="flex items-center gap-2.5 min-w-0">
                <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] shrink-0">
                    {{ $roleDashboard['badge'] }}
                </span>
                <div class="min-w-0">
                    <h2 class="text-[15px] font-semibold text-black dark:text-white truncate">{{ $roleDashboard['title'] }}</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 truncate">{{ $roleDashboard['subtitle'] }}</p>
                </div>
            </div>
            <a href="{{ route('approvals.index') }}" class="btn-apple-gray !h-9 !px-3.5 text-[12px] shrink-0 w-full sm:w-auto">
                <i data-lucide="shield-check" class="w-3.5 h-3.5 text-black/60 dark:text-white/60 shrink-0"></i>
                <span>Approval Center</span>
            </a>
        </div>
        <div class="mt-3 flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0">
            @foreach($roleDashboard['cards'] as $card)
                @php
                    $toneText = match ($card['tone'] ?? 'sky') {
                        'rose' => 'text-rose-600 dark:text-rose-400',
                        'amber' => 'text-amber-600 dark:text-amber-400',
                        'emerald' => 'text-emerald-600 dark:text-emerald-400',
                        'indigo' => 'text-indigo-600 dark:text-indigo-400',
                        default => 'text-sky-600 dark:text-sky-400',
                    };
                @endphp
                <a href="{{ $card['route'] }}" class="snap-start shrink-0 w-[220px] sm:w-auto group p-4 rounded-[12px] bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] hover:border-[#0284c7]/40 dark:hover:border-[#0A84FF]/40 transition-colors">
                    <div class="text-[12px] font-medium text-black/55 dark:text-white/55">{{ $card['label'] }}</div>
                    <div class="text-[24px] font-semibold font-mono tabular-nums mt-1.5 {{ $toneText }}">{{ $card['value'] }}</div>
                    <div class="text-[11px] text-black/45 dark:text-white/45 mt-0.5 truncate">{{ $card['sub'] }}</div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    <!-- 2.5 DAILY ROLE TO-DO BRIEFING (OTOMATIS JAM 07:00 WIB SESUAI ROLE) -->
    <section class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.10] p-4 sm:p-5 shadow-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-3 border-b border-black/5 dark:border-white/5">
            <div class="flex items-center gap-2.5">
                <i data-lucide="list-checks" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">To-Do List Kegiatan Hari Ini</h2>
            </div>
            <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="btn-apple-gray !h-9 !px-3.5 text-[12px] shrink-0 w-full sm:w-auto">
                <span>Buka Papan To-Do</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5 shrink-0"></i>
            </a>
        </div>

        @if(isset($todayDailyTodos) && $todayDailyTodos->isNotEmpty())
            <div class="mt-3 grid grid-cols-1 md:grid-cols-2 gap-3">
                @foreach($todayDailyTodos as $dailyTodo)
                    <div class="p-3.5 rounded-[12px] bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-2">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[13px] font-semibold text-black dark:text-white truncate">{{ $dailyTodo->title }}</span>
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono {{ $dailyTodo->priority === 'URGENT' ? 'bg-rose-500/15 text-rose-600 dark:text-rose-400' : 'bg-[#0284c7]/15 text-[#0284c7] dark:text-[#0A84FF]' }}">
                                {{ $dailyTodo->priority }}
                            </span>
                        </div>
                        <div class="space-y-1.5 max-h-40 overflow-y-auto pr-1">
                            @foreach($dailyTodo->checklists->take(5) as $chk)
                                <div class="flex items-start gap-2 text-[12px] text-black/75 dark:text-white/75">
                                    <span class="mt-0.5 w-4 h-4 rounded border {{ $chk->is_completed ? 'bg-emerald-500 border-emerald-500 text-white' : 'border-black/20 dark:border-white/25' }} inline-flex items-center justify-center shrink-0">
                                        @if($chk->is_completed)
                                            <i data-lucide="check" class="w-3 h-3"></i>
                                        @endif
                                    </span>
                                    <span class="{{ $chk->is_completed ? 'line-through opacity-50' : '' }}">{{ $chk->item_text }}</span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                @endforeach
            </div>
        @else
            <div class="mt-3 py-4 text-[12px] text-black/50 dark:text-white/50 flex items-center justify-between flex-wrap gap-2">
                <span>Belum ada tugas To-Do harian aktif. Briefing otomatis dikirim pukul 07:00 WIB ke Papan To-Do, Email, dan WhatsApp.</span>
                <a href="{{ route('todos.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-semibold hover:underline">Kelola To-Do &rarr;</a>
            </div>
        @endif
    </section>

    <!-- 2. HORIZONTAL SNAP KPI GRID (Mobile Slider + Desktop 4-Col Grid) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4">
        
        <!-- KPI 1: Proyek Pengapalan Aktif -->
        <div class="snap-start shrink-0 w-[230px] sm:w-auto rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col justify-between shadow-xs">
            <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Proyek Pengapalan</div>
            <div class="mt-2">
                <div class="text-[24px] font-semibold tabular-nums text-black dark:text-white tracking-tight">
                    {{ $totalShipments ?? 0 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">
                    {{ $shipmentsCollecting ?? 0 }} kumpul berkas · {{ $shipmentsBilling ?? 0 }} billing
                </div>
            </div>
        </div>

        <!-- KPI 2: BC 2.0 Impor Card -->
        <div class="snap-start shrink-0 w-[230px] sm:w-auto rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col justify-between shadow-xs">
            <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Impor (BC 2.0 PIB)</div>
            <div class="mt-2">
                <div class="text-[24px] font-semibold tabular-nums text-black dark:text-white tracking-tight">
                    {{ $totalBC20 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                    CIF: Rp {{ number_format($totalCifIdr, 0, ',', '.') }}
                </div>
            </div>
        </div>

        <!-- KPI 3: BC 3.0 Ekspor Card -->
        <div class="snap-start shrink-0 w-[230px] sm:w-auto rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col justify-between shadow-xs">
            <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Ekspor (BC 3.0 PEB)</div>
            <div class="mt-2">
                <div class="text-[24px] font-semibold tabular-nums text-black dark:text-white tracking-tight">
                    {{ $totalBC30 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                    FOB: Rp {{ number_format($totalFobIdr, 0, ',', '.') }}
                </div>
            </div>
        </div>

        <!-- KPI 4: Persetujuan Terbit & Billing -->
        <div class="snap-start shrink-0 w-[230px] sm:w-auto rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col justify-between shadow-xs">
            <div class="text-[12px] font-medium text-black/55 dark:text-white/55">SPPB &amp; NPE Terbit</div>
            <div class="mt-2">
                <div class="text-[24px] font-semibold tabular-nums text-[#248A3D] dark:text-[#30D158] tracking-tight">
                    {{ $totalSppb + $totalNpe }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">
                    Billing Aktif: <span class="font-semibold text-[#B25E00] dark:text-[#FF9F0A] tabular-nums">{{ $totalBillingAktif }}</span>
                </div>
            </div>
        </div>
    </div>

    <!-- 3. MAIN WORKSPACE GRID: PROYEK PENGAPALAN TERBARU & AUDIT LOG -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        
        <!-- Kolom Kiri: Proyek Pengapalan Terbaru (2 Kolom) -->
        <div class="lg:col-span-2 rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.10] shadow-xs overflow-hidden flex flex-col">
            <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Proyek Pengapalan Terkini</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Daftar berkas pengapalan aktif dan tahap operasional</p>
                </div>
                <a href="{{ route('core.document.index') }}" class="btn-apple-plain text-[12px]">
                    <span>Buka Semua</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 shrink-0"></i>
                </a>
            </div>

            <div class="table-responsive overflow-x-auto flex-1">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-[12px] font-medium text-black/55 dark:text-white/55 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/10">
                        <tr>
                            <th class="py-3 px-4">No. Proyek &amp; B/L</th>
                            <th class="py-3 px-4">Klien / Importir</th>
                            <th class="py-3 px-4">Kapal &amp; Muatan</th>
                            <th class="py-3 px-4">Status Tahap</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/5 dark:divide-white/5">
                        @forelse($recentShipments as $shp)
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-4 font-mono font-semibold text-black dark:text-white">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="text-[#0284c7] dark:text-[#0A84FF] hover:underline">
                                        {{ $shp->shipment_number ?? $shp->project_no }}
                                    </a>
                                    <div class="text-[11px] text-black/45 dark:text-white/45 font-sans mt-0.5">
                                        B/L: {{ $shp->bl_number ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-semibold text-black dark:text-white truncate max-w-[150px]">{{ $shp->client->name ?? '-' }}</div>
                                    <span class="inline-block mt-0.5 px-2 py-0.5 rounded-[6px] text-[11px] font-semibold font-mono {{ $shp->type === 'EXPORT' ? 'bg-[#FF9500]/12 text-[#B25E00] dark:text-[#FF9F0A]' : 'bg-[#0284c7]/12 text-[#0284c7] dark:text-[#0A84FF]' }}">
                                        {{ $shp->type === 'EXPORT' ? 'BC 3.0' : 'BC 2.0' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-black/80 dark:text-white/80">
                                    <div class="truncate max-w-[140px]">{{ $shp->vessel_name ?? '-' }}</div>
                                    <div class="text-[11px] font-mono text-black/45 dark:text-white/45 mt-0.5">{{ $shp->nomor_kontainer ?? '1 Kontainer' }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium font-mono 
                                        @if(in_array($shp->status, ['BILLING_ISSUED', 'DO_RELEASED', 'DELIVERED_POD', 'COMPLETED'])) bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]
                                        @elseif(in_array($shp->status, ['DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW'])) bg-[#5856D6]/15 text-[#5856D6] dark:text-[#5E5CE6]
                                        @elseif($shp->status === 'DO_PROCESSING') bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]
                                        @else bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70 @endif">
                                        {{ $shp->status }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <a href="{{ route('core.document.show', $shp->id) }}" 
                                       class="btn-apple-gray !h-8 !px-3 text-[12px]">
                                        <span>Detail</span>
                                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 shrink-0"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-black/45 dark:text-white/45">
                                    Belum ada proyek shipment terdaftar. <a href="{{ route('core.document.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-semibold hover:underline">Buka proyek baru &rarr;</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Kolom Kanan: Log Respon Gateway CEISA 4.0 (1 Kolom) -->
        <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.10] shadow-xs overflow-hidden flex flex-col">
            <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex items-center justify-between">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Audit Gateway CEISA 4.0</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Riwayat kirim &amp; respon DJBC</p>
                </div>
                <a href="{{ route('config.index') }}" class="btn-apple-plain text-[12px]">
                    <span>Konfigurasi</span>
                </a>
            </div>

            <div class="p-4 flex-1 space-y-2.5 overflow-y-auto max-h-[360px] custom-scrollbar">
                @forelse($recentLogs as $log)
                    <div class="p-3 rounded-[12px] border border-black/[0.06] dark:border-white/[0.08] bg-black/[0.02] dark:bg-white/[0.02] text-[12px] hover:border-black/15 dark:hover:border-white/15 transition-colors">
                        <div class="flex items-center justify-between mb-1.5">
                            <div class="flex items-center space-x-1.5 truncate">
                                <span class="px-1.5 py-0.5 rounded-[6px] font-mono font-semibold text-[11px] {{ $log->method === 'POST' ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]' : 'bg-[#0284c7]/15 text-[#0284c7] dark:text-[#0A84FF]' }}">
                                    {{ $log->method }}
                                </span>
                                <span class="font-mono text-black/80 dark:text-white/80 truncate max-w-[140px] text-[11px]">{{ $log->endpoint }}</span>
                            </div>
                            <span class="px-2 py-0.5 rounded-full font-semibold text-[11px] font-mono {{ $log->status_code === 200 ? 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]' : 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]' }}">
                                {{ $log->status_code }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-black/45 dark:text-white/45 text-[11px] font-mono">
                            <span>Durasi: {{ $log->duration_ms ?? 0 }} ms</span>
                            <span>{{ $log->created_at ? $log->created_at->diffForHumans() : '-' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="py-12 text-center text-black/45 dark:text-white/45 text-[12px]">
                        Belum ada riwayat transmisi CEISA 4.0.
                    </div>
                @endforelse
            </div>

            <div class="p-4 bg-black/[0.02] dark:bg-white/[0.02] border-t border-black/5 dark:border-white/5 flex justify-end">
                <form action="{{ route('config.test-auth') }}" method="POST" class="w-full sm:w-auto">
                    @csrf
                    <button type="submit" 
                            class="btn-apple-gray w-full sm:w-auto">
                        <i data-lucide="zap" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                        <span>Uji Koneksi Token OAuth DJBC</span>
                    </button>
                </form>
            </div>
        </div>

    </div>

</div>
@endsection

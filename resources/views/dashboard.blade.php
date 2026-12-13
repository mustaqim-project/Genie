@extends('layouts.app')

@section('title', 'Dashboard Operasional')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-8 pt-4 pb-28 lg:pb-12"
     x-data="{
         headerMenuOpen: false,
         closeMenus() { this.headerMenuOpen = false; }
     }"
     @keydown.escape.window="closeMenus()">

    {{-- 1. PAGE HEADER & PRIMARY ACTION + CONTEXTUAL MENU (⋯) --}}
    <x-module-header
        title="Dashboard Operasional"
        subtitle="Pantau pengapalan aktif, dokumen pabean, dan tugas prioritas hari ini."
        badge="CEISA 4.0 Terhubung"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'GENIE', 'url' => route('dashboard')],
            ['label' => 'Dashboard'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('core.document.index') }}" class="btn-apple-filled">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Shipment Orders</span>
            </a>

            {{-- Floating Contextual Menu untuk Aksi Sekunder --}}
            <div class="relative">
                <button type="button"
                        @click="headerMenuOpen = !headerMenuOpen"
                        :aria-expanded="headerMenuOpen.toString()"
                        aria-haspopup="menu"
                        aria-label="Menu aksi lainnya"
                        class="btn-apple-gray !px-2.5">
                    <i data-lucide="more-horizontal" class="w-4 h-4 text-black/70 dark:text-white/70"></i>
                </button>

                <div x-show="headerMenuOpen"
                     x-cloak
                     x-transition:enter="transition ease-out duration-120"
                     x-transition:enter-start="opacity-0 scale-95"
                     x-transition:enter-end="opacity-100 scale-100"
                     x-transition:leave="transition ease-in duration-75"
                     x-transition:leave-start="opacity-100 scale-100"
                     x-transition:leave-end="opacity-0 scale-95"
                     @click.away="headerMenuOpen = false"
                     role="menu"
                     class="absolute right-0 mt-2 w-56 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/[0.08] dark:border-white/[0.12] shadow-lg py-1.5 z-50">
                    <a href="{{ route('bc20.index') }}"
                       @click="headerMenuOpen = false"
                       role="menuitem"
                       class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] font-medium text-black/80 dark:text-white/85 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] transition-colors">
                        <i data-lucide="file-down" class="w-4 h-4 text-black/50 dark:text-white/50 shrink-0"></i>
                        <span>Impor (BC 2.0 PIB)</span>
                    </a>
                    <a href="{{ route('bc30.index') }}"
                       @click="headerMenuOpen = false"
                       role="menuitem"
                       class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] font-medium text-black/80 dark:text-white/85 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] transition-colors">
                        <i data-lucide="file-up" class="w-4 h-4 text-black/50 dark:text-white/50 shrink-0"></i>
                        <span>Ekspor (BC 3.0 PEB)</span>
                    </a>
                    <div class="my-1 border-t border-black/[0.06] dark:border-white/[0.08]"></div>
                    <a href="{{ route('approvals.index') }}"
                       @click="headerMenuOpen = false"
                       role="menuitem"
                       class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] font-medium text-black/80 dark:text-white/85 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] transition-colors">
                        <i data-lucide="shield-check" class="w-4 h-4 text-black/50 dark:text-white/50 shrink-0"></i>
                        <span>Pusat Persetujuan</span>
                    </a>
                    <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}"
                       @click="headerMenuOpen = false"
                       role="menuitem"
                       class="flex items-center gap-2.5 px-3.5 py-2 text-[13px] font-medium text-black/80 dark:text-white/85 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] transition-colors">
                        <i data-lucide="list-checks" class="w-4 h-4 text-black/50 dark:text-white/50 shrink-0"></i>
                        <span>Papan To-Do</span>
                    </a>
                </div>
            </div>
        </x-slot>
    </x-module-header>

    {{-- 2. RINGKASAN OPERASIONAL (Unified Seamless Metric Strip) --}}
    <section aria-label="Ringkasan metrik operasional"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Proyek Pengapalan</div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ $totalShipments ?? 0 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">
                    {{ $shipmentsCollecting ?? 0 }} kumpul berkas · {{ $shipmentsBilling ?? 0 }} billing
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Impor (BC 2.0 PIB)</div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ $totalBC20 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                    CIF Rp {{ number_format($totalCifIdr, 0, ',', '.') }}
                </div>
            </div>

            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Ekspor (BC 3.0 PEB)</div>
                <div class="text-[26px] font-semibold tabular-nums text-black dark:text-white tracking-tight mt-1">
                    {{ $totalBC30 }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate tabular-nums">
                    FOB Rp {{ number_format($totalFobIdr, 0, ',', '.') }}
                </div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">SPPB &amp; NPE Terbit</div>
                <div class="text-[26px] font-semibold tabular-nums text-[#248A3D] dark:text-[#30D158] tracking-tight mt-1">
                    {{ $totalSppb + $totalNpe }}
                </div>
                <div class="text-[11px] text-black/45 dark:text-white/45 mt-1 truncate">
                    Billing aktif: <span class="font-semibold text-[#B25E00] dark:text-[#FF9F0A] tabular-nums">{{ $totalBillingAktif }}</span>
                </div>
            </div>
        </div>
    </section>

    {{-- 3. FOKUS PERAN (Canvas Section, tanpa card bertumpuk) --}}
    @if(!empty($roleDashboard))
    <section aria-label="Fokus pekerjaan">
        <div class="flex flex-col sm:flex-row sm:items-end justify-between gap-2 mb-3">
            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h2 class="text-[15px] font-semibold text-black dark:text-white truncate">{{ $roleDashboard['title'] }}</h2>
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-mono font-medium bg-black/[0.05] dark:bg-white/[0.08] text-black/60 dark:text-white/65 shrink-0">
                        {{ $roleDashboard['badge'] }}
                    </span>
                </div>
                <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5 truncate">{{ $roleDashboard['subtitle'] }}</p>
            </div>
            <a href="{{ route('approvals.index') }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                <span>Pusat Persetujuan</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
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
                <a href="{{ $card['route'] }}"
                   class="group rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] hover:border-black/[0.15] dark:hover:border-white/[0.18] p-4 transition-colors">
                    <div class="flex items-center justify-between gap-2">
                        <span class="text-[12px] font-medium text-black/60 dark:text-white/60 truncate">{{ $card['label'] }}</span>
                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 text-black/25 dark:text-white/25 group-hover:text-black/60 dark:group-hover:text-white/60 transition-colors shrink-0"></i>
                    </div>
                    <div class="text-[24px] font-semibold tabular-nums mt-1.5 {{ $toneText }}">{{ $card['value'] }}</div>
                    <div class="text-[11px] text-black/45 dark:text-white/45 mt-0.5 truncate">{{ $card['sub'] }}</div>
                </a>
            @endforeach
        </div>
    </section>
    @endif

    {{-- 4. TUGAS HARI INI (Clean Canvas Section) --}}
    <section aria-label="Tugas hari ini">
        <div class="flex items-center justify-between gap-3 mb-3">
            <div class="flex items-center gap-2">
                <i data-lucide="list-checks" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">Tugas Hari Ini</h2>
            </div>
            <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                <span>Buka Papan To-Do</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>

        @if(isset($todayDailyTodos) && $todayDailyTodos->isNotEmpty())
            <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                @foreach($todayDailyTodos as $dailyTodo)
                    <div class="p-4 space-y-2.5">
                        <div class="flex items-center justify-between gap-2">
                            <span class="text-[13px] font-semibold text-black dark:text-white truncate">{{ $dailyTodo->title }}</span>
                            @if($dailyTodo->priority === 'URGENT')
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-rose-500/12 text-rose-700 dark:text-rose-300 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    Prioritas tinggi
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-medium bg-sky-500/12 text-sky-700 dark:text-sky-300 shrink-0">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                    Terjadwal
                                </span>
                            @endif
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-1.5">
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
            <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] px-4 py-4 flex items-center justify-between flex-wrap gap-2 text-[12px] text-black/55 dark:text-white/55">
                <span>Belum ada tugas aktif hari ini.</span>
                <a href="{{ route('todos.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline">Kelola To-Do &rarr;</a>
            </div>
        @endif
    </section>

    {{-- 5. WORKSPACE UTAMA: PROYEK PENGAPALAN TERKINI & AKTIVITAS CEISA 4.0 --}}
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">

        {{-- Kolom Kiri (2/3): Proyek Pengapalan Terkini --}}
        <section class="lg:col-span-2 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
            <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Proyek Pengapalan Terkini</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Berkas pengapalan aktif dan status operasional</p>
                </div>
                <a href="{{ route('core.document.index') }}" class="inline-flex items-center gap-1.5 text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                    <span>Lihat Semua</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                </a>
            </div>

            <div class="overflow-x-auto flex-1">
                <table class="w-full text-left text-[13px]">
                    <thead class="text-[12px] font-medium text-black/55 dark:text-white/55 bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Proyek &amp; B/L</th>
                            <th class="py-3 px-4">Klien</th>
                            <th class="py-3 px-4 hidden sm:table-cell">Kapal &amp; Kontainer</th>
                            <th class="py-3 px-4">Tahap</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @forelse($recentShipments as $shp)
                            @php
                                $rawStatus = (string) ($shp->status ?? $shp->status_tahap ?? 'DRAFT');
                                $statusLabel = match ($rawStatus) {
                                    'DOC_COLLECTING' => 'Kumpul Berkas',
                                    'DOC_READY' => 'Berkas Siap',
                                    'HS_DETECTED' => 'HS Terdeteksi',
                                    'DRAFT_REVIEW' => 'Review Draf',
                                    'CEISA_SUBMITTED' => 'Terkirim CEISA',
                                    'BILLING_ISSUED' => 'Billing Terbit',
                                    'DO_PROCESSING' => 'Proses DO',
                                    'DO_RELEASED' => 'DO Terbit',
                                    'DELIVERED_POD' => 'Terkirim (POD)',
                                    'COMPLETED' => 'Selesai',
                                    default => $rawStatus,
                                };
                            @endphp
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-4">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline">
                                        {{ $shp->shipment_number ?? $shp->project_no }}
                                    </a>
                                    <div class="text-[11px] text-black/45 dark:text-white/45 mt-0.5">
                                        B/L: {{ $shp->bl_number ?? '-' }}
                                    </div>
                                </td>
                                <td class="py-3 px-4">
                                    <div class="font-medium text-black dark:text-white truncate max-w-[160px]">{{ $shp->client->name ?? '-' }}</div>
                                    <span class="inline-block mt-0.5 px-1.5 py-0.5 rounded text-[10px] font-semibold font-mono {{ $shp->type === 'EXPORT' ? 'bg-amber-500/12 text-amber-700 dark:text-amber-300' : 'bg-sky-500/12 text-sky-700 dark:text-sky-300' }}">
                                        {{ $shp->type === 'EXPORT' ? 'BC 3.0' : 'BC 2.0' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-black/75 dark:text-white/75 hidden sm:table-cell">
                                    <div class="truncate max-w-[140px]">{{ $shp->vessel_name ?? '-' }}</div>
                                    <div class="text-[11px] font-mono text-black/45 dark:text-white/45 mt-0.5">{{ $shp->nomor_kontainer ?? '1 Kontainer' }}</div>
                                </td>
                                <td class="py-3 px-4">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-medium whitespace-nowrap
                                        @if(in_array($rawStatus, ['BILLING_ISSUED', 'DO_RELEASED', 'DELIVERED_POD', 'COMPLETED'])) bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                                        @elseif(in_array($rawStatus, ['DOC_READY', 'HS_DETECTED', 'DRAFT_REVIEW', 'CEISA_SUBMITTED'])) bg-indigo-500/12 text-indigo-700 dark:text-indigo-300
                                        @elseif($rawStatus === 'DO_PROCESSING') bg-amber-500/12 text-amber-700 dark:text-amber-300
                                        @else bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70 @endif">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                                        <span>{{ $statusLabel }}</span>
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right">
                                    <a href="{{ route('core.document.show', $shp->id) }}"
                                       class="inline-flex items-center gap-1 text-[12px] font-medium text-black/70 dark:text-white/75 hover:text-[#0284c7] dark:hover:text-[#0A84FF] transition-colors">
                                        <span>Detail</span>
                                        <i data-lucide="chevron-right" class="w-3.5 h-3.5 shrink-0"></i>
                                    </a>
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="5" class="py-10 text-center text-black/45 dark:text-white/45 text-[13px]">
                                    Belum ada proyek pengapalan aktif.
                                    <a href="{{ route('core.document.index') }}" class="text-[#0284c7] dark:text-[#0A84FF] font-medium hover:underline ml-1">Buat Shipment Order &rarr;</a>
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </section>

        {{-- Kolom Kanan (1/3): Aktivitas Gateway CEISA 4.0 --}}
        <section class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden flex flex-col">
            <div class="px-4 sm:px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
                <div>
                    <h2 class="font-semibold text-black dark:text-white text-[15px]">Aktivitas CEISA 4.0</h2>
                    <p class="text-[12px] text-black/50 dark:text-white/50 mt-0.5">Riwayat transmisi ke DJBC</p>
                </div>
                <a href="{{ route('config.index') }}" class="text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] hover:underline shrink-0">
                    Pengaturan
                </a>
            </div>

            <div class="flex-1 divide-y divide-black/[0.05] dark:divide-white/[0.06] overflow-y-auto max-h-[360px] custom-scrollbar">
                @forelse($recentLogs as $log)
                    <div class="px-4 py-3 text-[12px] hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <div class="flex items-center justify-between gap-2 mb-1">
                            <div class="flex items-center gap-1.5 min-w-0">
                                <span class="px-1.5 py-0.5 rounded font-mono font-semibold text-[10px] shrink-0 {{ $log->method === 'POST' ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300' : 'bg-sky-500/12 text-sky-700 dark:text-sky-300' }}">
                                    {{ $log->method }}
                                </span>
                                <span class="font-mono text-black/80 dark:text-white/80 truncate text-[11px]">{{ $log->endpoint }}</span>
                            </div>
                            <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full font-medium text-[11px] font-mono shrink-0 {{ $log->status_code === 200 ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300' : 'bg-rose-500/12 text-rose-700 dark:text-rose-300' }}">
                                <span class="w-1.5 h-1.5 rounded-full {{ $log->status_code === 200 ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                {{ $log->status_code }}
                            </span>
                        </div>
                        <div class="flex items-center justify-between text-black/45 dark:text-white/45 text-[11px]">
                            <span class="font-mono">{{ $log->duration_ms ?? 0 }} ms</span>
                            <span>{{ $log->created_at ? $log->created_at->diffForHumans() : '-' }}</span>
                        </div>
                    </div>
                @empty
                    <div class="py-12 px-4 text-center text-black/45 dark:text-white/45 text-[12px]">
                        Belum ada riwayat transmisi CEISA 4.0.
                    </div>
                @endforelse
            </div>

            <div class="p-4 bg-black/[0.015] dark:bg-white/[0.02] border-t border-black/[0.06] dark:border-white/[0.08]">
                <form action="{{ route('config.test-auth') }}" method="POST" class="w-full">
                    @csrf
                    <button type="submit" class="btn-apple-gray w-full justify-center">
                        <i data-lucide="zap" class="w-4 h-4 text-black/60 dark:text-white/60 shrink-0"></i>
                        <span>Uji Koneksi DJBC</span>
                    </button>
                </form>
            </div>
        </section>

    </div>

</div>
@endsection

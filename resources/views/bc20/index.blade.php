@extends('layouts.app')

@section('title', 'Pemberitahuan Impor Barang (BC 2.0) - CEISA 4.0')

@section('content')
<script>
    window.bc20IndexPage = function bc20IndexPage() {
        const tableSort = typeof window.coocaTableSort === 'function'
            ? window.coocaTableSort(0, false)
            : { sortCol: 0, sortAsc: false, sortBy() {} };

        return {
            ...tableSort,
            aiModalOpen: false,
            aiQuery: '',
            aiModel: 'cx/gpt-6-astra',
            aiLoading: false,
            aiResult: null,
            billingModalOpen: false,
            billingForm: { id: '', nomorAju: '', kodeBilling: '', totalBilling: '', statusBilling: 'UNPAID', billingUrl: '', pullUrl: '' },
            openBillingModal(payload) {
                this.billingForm = {
                    id: payload.id || '',
                    nomorAju: payload.nomorAju || '',
                    kodeBilling: payload.kodeBilling || '',
                    totalBilling: payload.totalBilling || '',
                    statusBilling: payload.statusBilling || 'UNPAID',
                    billingUrl: payload.billingUrl || '',
                    pullUrl: payload.pullUrl || '',
                };
                this.billingModalOpen = true;
            },
            async runAiClassify() {
                if (!this.aiQuery.trim()) {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'warning',
                            title: 'Komoditas Belum Diisi',
                            text: 'Silakan masukkan nama produk atau spesifikasi komoditas impor terlebih dahulu.',
                            confirmButtonColor: '#0284c7'
                        });
                    }
                    return;
                }
                this.aiLoading = true;
                this.aiResult = null;
                try {
                    const res = await fetch('{{ route('ai.classify-hs') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}'
                        },
                        body: JSON.stringify({
                            text: this.aiQuery,
                            direction: 'import',
                            model: this.aiModel
                        })
                    });
                    const data = await res.json();
                    if (data.status === 'success' && data.data) {
                        this.aiResult = data.data;
                    } else if (window.Swal) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Deteksi Gagal',
                            text: data.message || 'Gagal mendeteksi pos tarif komoditas.',
                            confirmButtonColor: '#0284c7'
                        });
                    }
                } catch (e) {
                    if (window.Swal) {
                        Swal.fire({
                            icon: 'error',
                            title: 'Kesalahan AI',
                            text: 'Terjadi kesalahan koneksi AI: ' + e.message,
                            confirmButtonColor: '#0284c7'
                        });
                    }
                } finally {
                    this.aiLoading = false;
                }
            }
        };
    };
    window.bc20IndexPage = bc20IndexPage;
    document.addEventListener('alpine:init', () => {
        if (window.Alpine && typeof window.Alpine.data === 'function') {
            window.Alpine.data('bc20IndexPage', window.bc20IndexPage);
        }
    });
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc20IndexPage', window.bc20IndexPage);
    }
</script>
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="bc20IndexPage">

    <!-- 1. ZONE 1: MODULE HEADER & EXECUTIVE KPI SNAPSHOT -->
    <x-module-header
        title="Pemberitahuan Impor Barang (BC 2.0)"
        subtitle="Manajemen pengajuan PIB CEISA 4.0 DJBC, status penjaluran (Merah/Kuning/Hijau), dan kepatuhan Lartas impor."
        badge="CEISA 4.0 DJBC"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Semua Proyek', 'url' => route('core.document.index')],
            ['label' => 'BC 2.0 (PIB)'],
        ]"
    >
        <x-slot name="actions">
            <x-action-menu label="Menu Lainnya" :width="220" title="Aksi & Utilitas BC 2.0">
                <a href="{{ route('core.tracking.index', ['mode' => 'tracking_dok']) }}" class="action-menu-item">
                    <i data-lucide="compass" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Tracking 11 Pos</span>
                </a>
                <button type="button" @click="aiModalOpen = true" class="action-menu-item">
                    <i data-lucide="sparkles" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Deteksi HS AI</span>
                </button>
                @can('setting.manage')
                    <div class="action-menu-divider"></div>
                    <form action="{{ route('config.sync-all') }}" method="POST">
                        @csrf
                        <button type="submit" class="action-menu-item"
                                title="Tarik data terbaru dari CEISA 4.0 (tanpa mengirim dokumen ke CEISA)">
                            <i data-lucide="download-cloud" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                            <span>Tarik Data CEISA</span>
                        </button>
                    </form>
                @endcan
            </x-action-menu>

            @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'ceisa.submit']))
            <button type="button"
                    onclick="document.getElementById('modal-pull-ceisa-bc20').classList.remove('hidden')"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs cursor-pointer"
                    title="Tarik data dari CEISA berdasarkan Nomor Aju dan buat langsung ke GENIE">
                <i data-lucide="download-cloud" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                <span>Tarik Nomor Aju</span>
            </button>
            @endif

            @can('document.create')
            <button type="button"
                    onclick="document.getElementById('modal-create-bc20').classList.remove('hidden')"
                    class="btn-apple-filled !h-9 !px-4 !text-xs"
                    title="Buat Pengajuan BC 2.0 (PIB) Baru">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Buat BC 2.0</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    <!-- Ringkasan Metrik PIB (Unified Hairline Strip) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.06]">
        <a href="{{ route('bc20.index') }}" class="p-4 sm:p-5 flex items-center gap-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
            <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="arrow-down-left" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total PIB Impor</div>
                <div class="text-xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $stats['total'] ?? $documents->total() }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Seluruh dokumen</div>
            </div>
        </a>

        <a href="{{ route('bc20.index', ['status' => 'DRAFT']) }}" class="p-4 sm:p-5 flex items-center gap-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
            <div class="w-9 h-9 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i data-lucide="file-edit" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Draft Disiapkan</div>
                <div class="text-xl font-bold font-mono tabular-nums {{ ($stats['draft'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $stats['draft'] ?? 0 }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Belum disubmit</div>
            </div>
        </a>

        <a href="{{ route('bc20.index', ['status' => 'BILLING']) }}" class="p-4 sm:p-5 flex items-center gap-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
            <div class="w-9 h-9 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                <i data-lucide="receipt" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Billing Terbit</div>
                <div class="text-xl font-bold font-mono tabular-nums {{ ($stats['billing'] ?? 0) > 0 ? 'text-purple-600 dark:text-purple-400' : 'text-slate-900 dark:text-white' }}">{{ $stats['billing'] ?? 0 }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Menunggu MPN G3</div>
            </div>
        </a>

        <a href="{{ route('bc20.index', ['status' => 'SPPB']) }}" class="p-4 sm:p-5 flex items-center gap-3.5 hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
            <div class="w-9 h-9 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">SPPB Terbit</div>
                <div class="text-xl font-bold font-mono tabular-nums {{ ($stats['sppb'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">{{ $stats['sppb'] ?? 0 }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400">Izin keluar pabean</div>
            </div>
        </a>

        <a href="{{ route('bc20.index', ['lartas' => 'yes']) }}"
           class="col-span-2 sm:col-span-1 p-4 sm:p-5 flex items-center gap-3.5 transition-colors {{ ($stats['lartas_products'] ?? 0) > 0 ? 'bg-amber-50/70 dark:bg-amber-950/20 hover:bg-amber-50 dark:hover:bg-amber-950/30' : 'hover:bg-black/[0.02] dark:hover:bg-white/[0.02]' }}">
            <div class="w-9 h-9 rounded-xl bg-amber-500/15 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i data-lucide="shield-alert" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[11px] font-semibold {{ ($stats['lartas_products'] ?? 0) > 0 ? 'text-amber-700 dark:text-amber-300' : 'text-slate-500 dark:text-slate-400' }} flex items-center gap-1.5">
                    <span>Produk Lartas</span>
                    @if(($stats['lartas_products'] ?? 0) > 0)
                        <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                    @endif
                </div>
                <div class="text-xl font-semibold font-mono tabular-nums {{ ($stats['lartas_products'] ?? 0) > 0 ? 'text-amber-900 dark:text-amber-200' : 'text-slate-900 dark:text-white' }}">
                    {{ $stats['lartas_products'] ?? 0 }} <span class="text-xs font-medium">Produk</span>
                </div>
                <div class="text-[11px] {{ ($stats['lartas_docs'] ?? 0) > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-slate-500 dark:text-slate-400' }} font-medium truncate">
                    {{ $stats['lartas_docs'] ?? 0 }} Dok. perlu izin K/L &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- 2. ZONE 2: FILTER & SEARCH TOOLBAR -->
    <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08]">
        <form action="{{ route('bc20.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center text-xs">
            <div class="sm:col-span-4 relative">
                <label class="sr-only" for="bc20_search_input">Cari Nomor Aju, Importir, Pengirim, atau No Daftar</label>
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </div>
                <input id="bc20_search_input"
                       type="text"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Cari Nomor Aju, Importir, Pengirim, No Daftar..."
                       class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
            </div>

            <div class="sm:col-span-2">
                <label class="sr-only" for="bc20_status_filter">Filter Status Dokumen</label>
                <select id="bc20_status_filter" name="status" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Status --</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT</option>
                    <option value="SUBMITTED" {{ request('status') === 'SUBMITTED' ? 'selected' : '' }}>SUBMITTED</option>
                    <option value="PROSES" {{ request('status') === 'PROSES' ? 'selected' : '' }}>PROSES</option>
                    <option value="BILLING" {{ request('status') === 'BILLING' ? 'selected' : '' }}>BILLING</option>
                    <option value="SPPB" {{ request('status') === 'SPPB' ? 'selected' : '' }}>SPPB</option>
                    <option value="REJECT" {{ request('status') === 'REJECT' ? 'selected' : '' }}>REJECT</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <label class="sr-only" for="bc20_jalur_filter">Filter Jalur Pabean</label>
                <select id="bc20_jalur_filter" name="jalur" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Jalur --</option>
                    <option value="HIJAU" {{ request('jalur') === 'HIJAU' ? 'selected' : '' }}>Jalur HIJAU</option>
                    <option value="KUNING" {{ request('jalur') === 'KUNING' ? 'selected' : '' }}>Jalur KUNING</option>
                    <option value="MERAH" {{ request('jalur') === 'MERAH' ? 'selected' : '' }}>Jalur MERAH</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <label class="sr-only" for="bc20_lartas_filter">Filter Status Lartas</label>
                <select id="bc20_lartas_filter" name="lartas" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="">-- Semua Lartas --</option>
                    <option value="yes" {{ request('lartas') === 'yes' ? 'selected' : '' }}>Wajib Lartas</option>
                    <option value="no" {{ request('lartas') === 'no' ? 'selected' : '' }}>Bebas Lartas</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 py-2 text-xs">
                    Filter
                </button>
                <a href="{{ route('bc20.index') }}" class="btn-apple-gray py-2 px-3 text-xs">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Quick Filter Chips: Lartas vs Non-Lartas -->
    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mr-1">Filter Cepat:</span>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => ''])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors {{ !request('lartas') ? 'bg-[#0284c7] text-white' : 'bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                Semua Dokumen ({{ $stats['total'] ?? 0 }})
            </a>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => 'yes'])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors inline-flex items-center gap-1.5 {{ request('lartas') === 'yes' ? 'bg-amber-600 text-white' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200 dark:border-amber-800/50 hover:bg-amber-100 dark:hover:bg-amber-950/60' }}">
                <i data-lucide="alert-triangle" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Wajib Lartas</span>
                <span class="px-1.5 py-0.5 rounded-md bg-white/40 dark:bg-[#1C1C1E] text-[11px] font-mono font-bold tabular-nums">{{ $stats['lartas_products'] ?? 0 }} Produk</span>
            </a>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => 'no'])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors inline-flex items-center gap-1.5 {{ request('lartas') === 'no' ? 'bg-emerald-600 text-white' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/50 hover:bg-emerald-100 dark:hover:bg-emerald-950/60' }}">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Bebas Lartas</span>
                <span class="px-1.5 py-0.5 rounded-md bg-white/40 dark:bg-[#1C1C1E] text-[11px] font-mono font-bold tabular-nums">{{ $stats['non_lartas_docs'] ?? 0 }} Dok</span>
            </a>
        </div>

        @if(request('lartas') || request('status') || request('search'))
            <div class="text-[11px] text-slate-500 dark:text-slate-400 flex items-center gap-2">
                <span>Filter aktif:</span>
                @if(request('lartas') === 'yes')
                    <span class="px-2 py-0.5 rounded-md bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 font-bold text-[11px]">Hanya Wajib Lartas</span>
                @elseif(request('lartas') === 'no')
                    <span class="px-2 py-0.5 rounded-md bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 font-bold text-[11px]">Hanya Bebas Lartas</span>
                @endif
                <a href="{{ route('bc20.index') }}" class="text-[#0284c7] hover:underline font-bold text-[11px]">Hapus Filter &times;</a>
            </div>
        @endif
    </div>

    <!-- 3. ZONE 3: DATA LEDGER TABLE -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="table-responsive custom-scrollbar relative">
            <table class="w-full text-left text-xs border-separate border-spacing-0 min-w-max whitespace-nowrap">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.06]">
                    <tr>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(0, 'string', $event)">
                            <div class="flex items-center gap-1">
                                <span>Nomor Aju &amp; Tanggal</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(1, 'string', $event)">
                            <div class="flex items-center gap-1">
                                <span>Perusahaan / Importir</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4">Kantor Pabean</th>
                        <th class="py-3.5 px-4 text-center">Status CEISA</th>
                        <th class="py-3.5 px-4">Supplier / Pengirim</th>
                        <th class="py-3.5 px-4">Produk &amp; Status Lartas</th>
                        <th class="py-3.5 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(6, 'number', $event)">
                            <div class="flex items-center justify-end gap-1">
                                <span>Valuasi CIF (Pabean)</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4">Billing MPN G3</th>
                        <th class="py-3.5 px-4 text-center sticky right-0 z-20 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.06] table-freeze-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                    @forelse($documents as $doc)
                        @php
                            $lInfo = $doc->lartas_info;
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono" data-sort-value="{{ $doc->nomor_aju }}">
                                <a href="{{ route('bc20.show', $doc->id) }}" class="font-bold text-[#0284c7] hover:underline">
                                    {{ $doc->nomor_aju }}
                                </a>
                                @if($doc->nomor_daftar)
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono mt-0.5 tabular-nums">No Pen: {{ $doc->nomor_daftar }} ({{ $doc->tanggal_daftar?->format('d/m/Y') }})</div>
                                @else
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-sans mt-0.5 tabular-nums">{{ $doc->created_at ? $doc->created_at->format('d M Y, H:i') : '-' }}</div>
                                @endif
                            </td>
                            @php
                                $companyName = trim((string) ($doc->shipment?->client?->name ?: ($doc->nama_perusahaan_lokal ?: '')));
                                $companySub = $doc->shipment?->project_no ?: ($doc->npwp_perusahaan_lokal ? 'NPWP: ' . $doc->npwp_perusahaan_lokal : '');
                            @endphp
                            <td class="py-3.5 px-4" data-sort-value="{{ $companyName !== '' ? $companyName : '-' }}">
                                <div class="font-semibold text-slate-900 dark:text-white truncate max-w-[190px]" title="{{ $companyName }}">
                                    {{ $companyName !== '' ? $companyName : '-' }}
                                </div>
                                @if($companySub !== '')
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono truncate max-w-[190px]">{{ $companySub }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                                <span class="font-semibold text-slate-800 dark:text-white font-mono">{{ $doc->kode_kantor }}</span>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 truncate max-w-[140px]">{{ $doc->nama_kantor }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $doc->status_badge_class }}">
                                    {{ $doc->status }}
                                </span>
                                @if($doc->jalur)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold font-mono {{ strtoupper($doc->jalur) === 'HIJAU' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/80' : (strtoupper($doc->jalur) === 'KUNING' ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 border border-rose-200/80') }}">
                                            {{ strtoupper($doc->jalur) }}
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-medium text-slate-800 dark:text-white truncate max-w-[180px]">{{ $doc->nama_mitra_luar_negeri }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono">Asal: {{ $doc->negara_mitra_luar_negeri ?? 'LN' }}</div>
                            </td>
                            <!-- Kolom Informasi Produk & Status Lartas (Permintaan User) -->
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5 mb-1">
                                    <span class="font-bold text-slate-900 dark:text-white font-mono text-[11px]">{{ $lInfo['total_products'] }} Produk</span>
                                </div>
                                @if($lInfo['has_lartas'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $lInfo['lartas_count'] }} Kena Lartas</span>
                                    </span>
                                    @if(!empty($lInfo['primary_lartas']))
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 truncate max-w-[160px]" title="{{ $lInfo['primary_lartas'] }}">
                                            {{ $lInfo['primary_lartas'] }}
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80">
                                        <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                        <span>Bebas Lartas</span>
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right" data-sort-value="{{ (float) ($doc->total_nilai ?? 0) }}">
                                <div class="font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $doc->kode_valuta }} {{ number_format((float) ($doc->total_nilai ?? 0), 2) }}</div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono tabular-nums">Rp {{ number_format((float) ($doc->total_nilai_idr ?? 0), 0, ',', '.') }}</div>
                            </td>
                            <td class="py-3.5 px-4 font-mono">
                                @php
                                    $billModalPayload = [
                                        'id' => $doc->id,
                                        'nomorAju' => $doc->nomor_aju,
                                        'kodeBilling' => $doc->kode_billing ?? '',
                                        'totalBilling' => $doc->total_billing ? (string) round((float) $doc->total_billing) : '',
                                        'statusBilling' => strtoupper((string) ($doc->status_billing ?: 'UNPAID')),
                                        'billingUrl' => route('bc20.update-billing', $doc->id),
                                        'pullUrl' => route('bc20.fetch-response', $doc->id),
                                    ];
                                    $canManageBilling = auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa', 'ceisa.submit', 'finance.manage']);
                                    $isBillPaid = strtoupper((string) ($doc->status_billing ?? 'UNPAID')) === 'PAID';
                                @endphp
                                @if($doc->kode_billing)
                                    <div class="flex items-center gap-1.5">
                                        <span class="text-purple-600 dark:text-purple-400 font-bold tabular-nums">{{ $doc->kode_billing }}</span>
                                        <span class="px-1.5 py-0.5 rounded text-[9px] font-bold uppercase {{ $isBillPaid ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300' : 'bg-amber-100 text-amber-700 dark:bg-amber-950/50 dark:text-amber-300' }}">
                                            {{ $isBillPaid ? 'PAID' : 'UNPAID' }}
                                        </span>
                                    </div>
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 tabular-nums">Rp {{ number_format($doc->total_billing ?? 0, 0, ',', '.') }}</div>
                                @elseif(in_array(strtoupper((string) $doc->status), ['REJECT', 'REJECTED'], true))
                                    <div class="space-y-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/50">
                                            Ditolak CEISA (Reject)
                                        </span>
                                        <div class="text-[11px] font-sans text-slate-400 dark:text-slate-500">Perlu Revisi &amp; Kirim Ulang</div>
                                    </div>
                                @elseif(strtoupper((string) $doc->status) !== 'DRAFT')
                                    <div class="space-y-1">
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[10px] font-semibold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/50">
                                            Menunggu Billing
                                        </span>
                                        @if((float) ($doc->total_billing ?? 0) > 0)
                                            <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Rp {{ number_format($doc->total_billing, 0, ',', '.') }}</div>
                                        @endif
                                        @if($canManageBilling)
                                            <div>
                                                <button type="button"
                                                        @click="openBillingModal(@js($billModalPayload))"
                                                        class="text-[10px] font-sans font-semibold text-[#0284c7] hover:underline cursor-pointer">
                                                    Tarik / Input Billing
                                                </button>
                                            </div>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500 text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-center whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.06] table-freeze-right">
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="{{ route('bc20.show', $doc->id) }}"
                                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] transition-colors"
                                       title="Buka pelacakan alur 11 Pos dan detail pabean"
                                       aria-label="Tracking 11 Pos {{ $doc->nomor_aju }}">
                                        <i data-lucide="compass" class="w-4 h-4"></i>
                                    </a>

                                    @includeIf('core.components.portal_share_button', ['shipment' => $doc->shipment, 'size' => 'sm'])

                                    <x-action-menu :width="210" :title="'Opsi BC 2.0 ' . $doc->nomor_aju">
                                        @if($doc->isEditable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa'])))
                                            <a href="{{ route('bc20.edit', $doc->id) }}" class="action-menu-item text-amber-700 dark:text-amber-400">
                                                <i data-lucide="edit-3" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Edit Wizard PIB</span>
                                            </a>
                                        @endif

                                        <a href="{{ route('pdf.pib', ['id' => $doc->shipment?->id ?? $doc->id, 'download' => 1]) }}"
                                           class="action-menu-item">
                                            <i data-lucide="file-down" class="w-3.5 h-3.5 text-rose-500 shrink-0"></i>
                                            <span>Unduh Draft PDF PIB</span>
                                        </a>

                                        @if($canManageBilling)
                                            <button type="button"
                                                    @click="openBillingModal(@js($billModalPayload))"
                                                    class="action-menu-item text-purple-700 dark:text-purple-400">
                                                <i data-lucide="receipt" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>{{ $doc->kode_billing ? 'Perbarui Billing MPN G3' : 'Tarik / Input Billing' }}</span>
                                            </button>
                                        @endif

                                        @if($doc->isDraftDeletable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                            <div class="action-menu-divider"></div>
                                            <form action="{{ route('bc20.destroy', $doc->id) }}" method="POST"
                                                  onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 2.0 ({{ $doc->nomor_aju }}) beserta aset file dokumen terkait?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-menu-item-danger" title="Hapus Draft BC 2.0">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Hapus Draft</span>
                                                </button>
                                            </form>
                                        @endif
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="9" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <div class="w-10 h-10 rounded-2xl bg-black/5 dark:bg-white/10 text-slate-400 mx-auto flex items-center justify-center text-lg mb-2">
                                    <i data-lucide="file-text" class="w-5 h-5"></i>
                                </div>
                                <div class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Tidak ada data dokumen impor yang cocok dengan filter.</div>
                                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Coba ubah kata kunci pencarian atau reset filter.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($documents->hasPages())
            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.06] bg-black/[0.02] dark:bg-white/[0.02]">
                {{ $documents->links() }}
            </div>
        @endif
    </div>

    <!-- 4. MODAL DETEKSI & PENCOCOKAN HS CODE DENGAN PRODUK MENGGUNAKAN AI -->
    <div x-show="aiModalOpen"
         x-cloak
         @keydown.escape.window="aiModalOpen = false"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-ai-detector-title">
        <div @click="aiModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl text-xs flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.06] shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] flex items-center justify-center font-semibold shrink-0">
                        <i data-lucide="sparkles" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="bc20-ai-detector-title" class="text-sm font-bold text-slate-900 dark:text-white truncate">AI HS Code &amp; Lartas Product Detector (BTKI 2022)</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Deteksi 8-digit pos tarif impor, tarif Bea Masuk/PPN/PPh, dan audit persyaratan dokumen izin Lartas.</p>
                    </div>
                </div>
                <button type="button" @click="aiModalOpen = false" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer" aria-label="Tutup Detector AI">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <!-- Form Input Komoditas Produk -->
            <div class="space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <label for="bc20_ai_query" class="block font-semibold text-slate-700 dark:text-slate-300">
                        Uraian Produk / Komoditas Impor:
                    </label>
                    <div class="flex items-center gap-1.5">
                        <label for="bc20_ai_model" class="text-[11px] text-slate-500 dark:text-slate-400">Model AI:</label>
                        <select id="bc20_ai_model" x-model="aiModel" class="px-2.5 py-1 rounded-lg border border-black/10 dark:border-white/10 bg-slate-50 dark:bg-white/5 font-mono text-[11px] font-semibold text-slate-800 dark:text-slate-200 focus:outline-none">
                            <option value="cx/gpt-6-astra">cx/gpt-6-astra (Rekomendasi Utama)</option>
                            <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh (Ultra Precision)</option>
                            <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs Specialized)</option>
                            <option value="cx/gpt-5.6-sol">cx/gpt-5.6-sol</option>
                            <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                        </select>
                    </div>
                </div>

                <textarea id="bc20_ai_query"
                          x-model="aiQuery"
                          rows="3"
                          placeholder="Ketik nama produk, spesifikasi bahan baku, merek, atau deskripsi barang impor (contoh: Mesin Jahit Industri High Speed, Laptop Komputer Core i7, Sepatu Olahraga Karet Tekstil, Router Wifi Wireless...)"
                          class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-[#0284c7]"></textarea>

                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 pt-1">
                    <div class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 flex-wrap">
                        <span>Contoh cepat:</span>
                        <button type="button" @click="aiQuery = 'Mesin Jahit Industri Otomatis High Speed Lockstitch (Model DDL-8700)'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold transition-colors cursor-pointer">Mesin Jahit</button>
                        <button type="button" @click="aiQuery = 'Laptop Komputer Portabel Layar 14 Inci Core i7 RAM 16GB SSD 512GB'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold transition-colors cursor-pointer">Laptop</button>
                        <button type="button" @click="aiQuery = 'Sepatu Olahraga Sneaker Sol Luar Karet Bagian Atas Tekstil'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold transition-colors cursor-pointer">Sepatu Sneaker</button>
                    </div>

                    <button type="button"
                            @click="runAiClassify()"
                            :disabled="aiLoading"
                            class="px-4 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0062CC] text-white font-bold text-xs inline-flex items-center gap-1.5 transition-colors disabled:opacity-50 cursor-pointer">
                        <template x-if="aiLoading">
                            <span class="inline-flex items-center gap-1.5">
                                <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                                <span>Menganalisis BTKI...</span>
                            </span>
                        </template>
                        <template x-if="!aiLoading">
                            <span class="inline-flex items-center gap-1.5">
                                <span>Pindai &amp; Cocokkan Pos Tarif AI</span>
                            </span>
                        </template>
                    </button>
                </div>
            </div>

            <!-- Box Hasil Analisis AI -->
            <div x-show="aiResult" x-cloak class="mt-4 p-4 rounded-2xl border border-black/10 dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.02] space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[11px] font-bold text-slate-400 tracking-normal">Hasil Pencocokan Pos Tarif BTKI 2022</div>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="font-mono font-semibold text-lg text-indigo-700 dark:text-indigo-400" x-text="aiResult?.code"></span>
                            <button type="button" @click="navigator.clipboard.writeText(aiResult?.code); window.SwalToast.fire({ icon: 'success', title: 'Pos tarif disalin!' });" class="text-slate-400 hover:text-slate-700 dark:hover:text-white text-xs cursor-pointer p-1" title="Salin Pos Tarif" aria-label="Salin Pos Tarif">
                                <i data-lucide="copy" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            </button>
                        </div>
                        <div class="font-semibold text-slate-900 dark:text-white mt-1" x-text="aiResult?.desc"></div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5" x-text="aiResult?.legal"></div>
                    </div>

                    <!-- Badge Status Lartas Hasil AI -->
                    <div class="shrink-0 text-right">
                        <template x-if="aiResult?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-800 inline-flex items-center gap-1">
                                    <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>WAJIB LARTAS IMPOR</span>
                                </span>
                                <div class="text-[11px] text-amber-700 dark:text-amber-400 font-semibold mt-1" x-text="aiResult?.lartas"></div>
                            </div>
                        </template>
                        <template x-if="!aiResult?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800 inline-flex items-center gap-1">
                                    <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>BEBAS LARTAS IMPOR</span>
                                </span>
                                <div class="text-[11px] text-emerald-700 dark:text-emerald-400 font-medium mt-1">Non-Lartas (Langsung Proses)</div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Tarif Bea Masuk / PPN / PPh & Dokumen Izin Wajib -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.06] text-center">
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Tarif BM (%)</span>
                        <span class="font-mono font-bold text-xs text-slate-900 dark:text-white tabular-nums" x-text="(aiResult?.rates?.bm ?? aiResult?.bm ?? 0) + '%'"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">PPN / PPh (%)</span>
                        <span class="font-mono font-bold text-xs text-slate-900 dark:text-white tabular-nums" x-text="(aiResult?.rates?.ppn ?? aiResult?.ppn ?? 11) + '% / ' + (aiResult?.rates?.pph ?? aiResult?.pph ?? 2.5) + '%'"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Model AI</span>
                        <span class="font-mono font-bold text-[11px] text-indigo-600 dark:text-indigo-400" x-text="aiResult?.ai_model_used || aiModel"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Akurasi</span>
                        <span class="font-mono font-bold text-xs text-emerald-600 dark:text-emerald-400 tabular-nums" x-text="Math.round((aiResult?.confidence_score || 0.98) * 100) + '%'"></span>
                    </div>
                </div>

                <!-- Daftar Dokumen Perizinan Jika Ada -->
                <template x-if="aiResult?.required_documents && aiResult.required_documents.length > 0">
                    <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800/60 space-y-1.5">
                        <span class="block font-bold text-amber-900 dark:text-amber-200 text-[11px]">
                            Dokumen Perizinan Impor Yang Dipersyaratkan:
                        </span>
                        <div class="space-y-1">
                            <template x-for="doc in aiResult.required_documents" :key="doc.kode_dokumen">
                                <div class="text-[11px] text-amber-800 dark:text-amber-300 flex items-center justify-between">
                                    <span class="inline-flex items-center gap-1.5"><i data-lucide="file-check" class="w-3 h-3 text-amber-600 dark:text-amber-400"></i><strong x-text="'[' + doc.kode_dokumen + '] ' + doc.nama_dokumen"></strong></span>
                                    <span class="italic text-amber-700/70" x-text="doc.instansi"></span>
                                </div>
                            </template>
                        </div>
                    </div>
                </template>

                <!-- Action Button untuk langsung buat pengajuan PIB -->
                <div class="pt-2 flex items-center justify-end gap-2">
                    <a :href="'{{ route('bc20.create') }}?hs_code=' + encodeURIComponent((aiResult?.clean_code || aiResult?.code || '').replace(/[^0-9]/g, '')) + '&uraian=' + encodeURIComponent(aiResult?.desc || aiQuery)"
                       class="btn-apple-filled px-4 py-2 text-xs inline-flex items-center gap-1.5">
                        <span>Buat Pengajuan PIB dengan Pos Tarif Ini</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            </div>

            <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.06] flex justify-end">
                <button type="button" @click="aiModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">
                    Tutup
                </button>
            </div>
            </div>
        </div>
    </div>

    {{-- Modal Tarik Respon & Input Billing MPN G3 --}}
    <div x-show="billingModalOpen"
         x-cloak
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc20-billing-modal-title"
         @keydown.escape.window="billingModalOpen = false"
         class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-sm">
        <div @click.away="billingModalOpen = false"
             class="w-full max-w-md rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xl overflow-hidden text-xs">
            <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between bg-slate-50/70 dark:bg-white/[0.02]">
                <div>
                    <h3 id="bc20-billing-modal-title" class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="receipt" class="w-4 h-4 text-purple-600"></i>
                        <span>Kode Billing MPN G3 (BC 2.0)</span>
                    </h3>
                    <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5" x-text="'No. Aju: ' + billingForm.nomorAju"></p>
                </div>
                <button type="button" @click="billingModalOpen = false" class="btn-apple-gray !p-2 rounded-full" aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <div class="p-5 space-y-4">
                @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('ceisa.submit'))
                <form :action="billingForm.pullUrl" method="POST" class="p-3 rounded-xl border border-sky-200 dark:border-sky-800/50 bg-sky-50/70 dark:bg-sky-950/30 flex items-center justify-between gap-3">
                    @csrf
                    <div class="text-[11px] text-sky-900 dark:text-sky-200">
                        <div class="font-semibold">Sinkron Otomatis dari Gateway CEISA</div>
                        <div class="text-sky-700/80 dark:text-sky-300/80">Tarik respon billing/PDF terbaru dari API DJBC.</div>
                    </div>
                    <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-[11px] shrink-0">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5"></i>
                        <span>Tarik Respon</span>
                    </button>
                </form>
                @endif

                <form :action="billingForm.billingUrl" method="POST" class="space-y-3">
                    @csrf
                    <div>
                        <label for="idx_kode_billing" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor / Kode Billing MPN G3 (15 Digit) *</label>
                        <input id="idx_kode_billing" type="text" name="kode_billing" x-model="billingForm.kodeBilling" required minlength="6" maxlength="30"
                               placeholder="Contoh: 820261208991122"
                               class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs font-bold">
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="idx_total_billing" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Tagihan (IDR)</label>
                            <input id="idx_total_billing" type="number" step="1" min="0" name="total_billing" x-model="billingForm.totalBilling"
                                   placeholder="0"
                                   class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs">
                        </div>
                        <div>
                            <label for="idx_status_billing" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Status Bayar</label>
                            <select id="idx_status_billing" name="status_billing" x-model="billingForm.statusBilling"
                                    class="w-full px-3.5 py-2.5 rounded-xl border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white text-xs font-medium">
                                <option value="UNPAID">UNPAID (Belum Lunas)</option>
                                <option value="PAID">PAID (Sudah Dibayar)</option>
                            </select>
                        </div>
                    </div>

                    <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-end gap-2">
                        <button type="button" @click="billingModalOpen = false" class="btn-apple-gray">Batal</button>
                        <button type="submit" class="btn-apple-filled !bg-purple-600 hover:!bg-purple-700">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i>
                            <span>Simpan Kode Billing</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal Form Buat Pengajuan BC 2.0 (PIB) Cerdas (Sama seperti Tim Document) -->
@include('core.components.smart_document_create_modal', [
    'modalId' => 'modal-create-bc20',
    'pfx' => 'bc20_idx_',
    'defaultType' => 'IMPORT',
    'lockType' => true,
    'defaultAfterAction' => 'fill_bc_form',
    'title' => 'Buat Pengajuan Impor BC 2.0 (PIB)',
    'subtitle' => 'Unggah bundle dokumen kargo (Multi-File / ZIP). Sistem mengekstrak informasi dan membuat draft dokumen PIB BC 2.0 secara otomatis.',
    'clients' => $clients,
    'vendors' => $vendors
])
@include('bc20.components.ceisa_pull_by_aju_modal', [
    'modalId' => 'modal-pull-ceisa-bc20',
    'docCode' => '20',
    'docTitle' => 'BC 2.0 (PIB)',
    'actionRoute' => route('bc20.pull-by-aju'),
    'sampleAju' => '00002001020320261214000001',
    'clients' => $clients,
])
@includeIf('core.components.portal_share_modal')
@endsection

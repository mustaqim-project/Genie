@extends('layouts.app')

@section('title', 'Dokumen BC 2.0 (Impor / PIB) — CEISA 4.0')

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
        title="Dokumen Pabean Impor (BC 2.0 PIB)"
        subtitle="Manajemen pengajuan PIB CEISA 4.0 DJBC, status penjaluran (Merah/Kuning/Hijau), dan perizinan Lartas impor."
        badge="CEISA 4.0 DJBC"
        badge-tone="sky"
        :breadcrumbs="[['label' => 'Pemberitahuan Impor Barang (BC 2.0)']]"
    >
        <x-slot name="actions">
            @can('setting.manage')
            <form action="{{ route('config.sync-all') }}" method="POST" class="inline">
                @csrf
                <button type="submit"
                        class="btn-apple-gray !h-9 !px-3.5 !text-xs"
                        title="Tarik data terbaru dari CEISA 4.0 (tanpa mengirim dokumen ke CEISA)">
                    <i data-lucide="download-cloud" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                    <span>Tarik Data CEISA</span>
                </button>
            </form>
            @endcan

            <button type="button"
                    @click="aiModalOpen = true"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs"
                    title="Deteksi HS Code &amp; Skrining Lartas AI">
                <i data-lucide="sparkles" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                <span>Deteksi HS AI</span>
            </button>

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

    <!-- Apple HIG Bento Grid KPI Summary (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-3 lg:grid-cols-5 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4">
        <!-- KPI 1: Total PIB -->
        <a href="{{ route('bc20.index') }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-[#0284c7]/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="arrow-down-left" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Total PIB Impor</div>
                <div class="text-xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $stats['total'] ?? $documents->total() }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Seluruh dokumen</div>
            </div>
        </a>

        <!-- KPI 2: Draft Pengisian -->
        <a href="{{ route('bc20.index', ['status' => 'DRAFT']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-amber-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i data-lucide="file-edit" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Draft Disiapkan</div>
                <div class="text-xl font-bold text-amber-600 dark:text-amber-400 font-mono tabular-nums">{{ $stats['draft'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Belum disubmit</div>
            </div>
        </a>

        <!-- KPI 3: Menunggu Billing MPN -->
        <a href="{{ route('bc20.index', ['status' => 'BILLING']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-purple-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                <i data-lucide="receipt" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">Billing Terbit</div>
                <div class="text-xl font-bold text-purple-600 dark:text-purple-400 font-mono tabular-nums">{{ $stats['billing'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Menunggu MPN G3</div>
            </div>
        </a>

        <!-- KPI 4: SPPB Terbit -->
        <a href="{{ route('bc20.index', ['status' => 'SPPB']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-emerald-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">SPPB Terbit</div>
                <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 font-mono tabular-nums">{{ $stats['sppb'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500">Izin keluar pabean</div>
            </div>
        </a>

        <!-- KPI 5: INFORMASI PRODUK KENA LARTAS -->
        <a href="{{ route('bc20.index', ['lartas' => 'yes']) }}" 
           class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-300 dark:border-amber-800/60 shadow-xs flex items-center gap-3.5 hover:border-amber-500 transition-all group">
            <div class="w-10 h-10 rounded-xl bg-amber-500/20 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0 group-hover:scale-105 transition-transform">
                <i data-lucide="shield-alert" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider text-amber-700 dark:text-amber-300 flex items-center gap-1">
                    <span>Produk Lartas</span>
                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500 animate-ping"></span>
                </div>
                <div class="text-xl font-black text-amber-900 dark:text-amber-200 font-mono tabular-nums">
                    {{ $stats['lartas_products'] ?? 0 }} <span class="text-xs font-semibold">Produk</span>
                </div>
                <div class="text-[10px] text-amber-700/80 dark:text-amber-400 font-medium truncate">
                    {{ $stats['lartas_docs'] ?? 0 }} Dok. perlu izin K/L &rarr;
                </div>
            </div>
        </a>
    </div>

    <!-- 2. ZONE 2: FILTER & SEARCH TOOLBAR (Dengan Filter Khusus Lartas) -->
    <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <form action="{{ route('bc20.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center text-xs">
            <div class="sm:col-span-4 relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </div>
                <input type="text" 
                       name="search" 
                       value="{{ request('search') }}" 
                       placeholder="Cari Nomor Aju, Importir, Pengirim, No Daftar..." 
                       class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
            </div>

            <div class="sm:col-span-2">
                <select name="status" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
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
                <select name="jalur" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Jalur --</option>
                    <option value="HIJAU" {{ request('jalur') === 'HIJAU' ? 'selected' : '' }}>Jalur HIJAU</option>
                    <option value="KUNING" {{ request('jalur') === 'KUNING' ? 'selected' : '' }}>Jalur KUNING</option>
                    <option value="MERAH" {{ request('jalur') === 'MERAH' ? 'selected' : '' }}>Jalur MERAH</option>
                </select>
            </div>

            <!-- Filter Kategori Lartas (Permintaan User) -->
            <div class="sm:col-span-2">
                <select name="lartas" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-amber-500">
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
            <span class="text-[11px] font-semibold text-slate-400 dark:text-slate-500 mr-1">Filter Cepat:</span>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => ''])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all {{ !request('lartas') ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 hover:bg-slate-200' }}">
                Semua Dokumen ({{ $stats['total'] ?? 0 }})
            </a>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => 'yes'])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 {{ request('lartas') === 'yes' ? 'bg-amber-500 text-white shadow-xs' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80 hover:bg-amber-100' }}">
                <i data-lucide="alert-triangle" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Wajib Lartas</span>
                <span class="px-1.5 py-0.2 rounded-md bg-white/30 text-[10px] font-mono font-bold">{{ $stats['lartas_products'] ?? 0 }} Produk</span>
            </a>
            <a href="{{ route('bc20.index', array_merge(request()->except('lartas'), ['lartas' => 'no'])) }}" 
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 {{ request('lartas') === 'no' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 hover:bg-emerald-100' }}">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Bebas Lartas</span>
                <span class="px-1.5 py-0.2 rounded-md bg-white/30 text-[10px] font-mono font-bold">{{ $stats['non_lartas_docs'] ?? 0 }} Dok</span>
            </a>
        </div>

        @if(request('lartas') || request('status') || request('search'))
            <div class="text-[11px] text-slate-500 flex items-center gap-2">
                <span>Filter aktif:</span>
                @if(request('lartas') === 'yes')
                    <span class="px-2 py-0.5 rounded-md bg-amber-100 text-amber-800 font-bold text-[10px]">Hanya Wajib Lartas</span>
                @elseif(request('lartas') === 'no')
                    <span class="px-2 py-0.5 rounded-md bg-emerald-100 text-emerald-800 font-bold text-[10px]">Hanya Bebas Lartas</span>
                @endif
                <a href="{{ route('bc20.index') }}" class="text-[#0284c7] hover:underline font-bold text-[10px]">Hapus Filter &times;</a>
            </div>
        @endif
    </div>

    <!-- 3. ZONE 3: DATA LEDGER TABLE -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs overflow-hidden">
        <div class="overflow-x-auto custom-scrollbar relative">
            <table class="w-full text-left text-xs border-separate border-spacing-0 min-w-max whitespace-nowrap">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                    <tr>
                        <th class="py-3.5 px-4 cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(0, 'string', $event)">
                            <div class="flex items-center gap-1">
                                <span>Nomor Aju & Tanggal</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4">Kantor Pabean</th>
                        <th class="py-3.5 px-4">Supplier / Pengirim</th>
                        <th class="py-3.5 px-4">Produk & Status Lartas</th>
                        <th class="py-3.5 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(4, 'number', $event)">
                            <div class="flex items-center justify-end gap-1">
                                <span>Valuasi CIF (Pabean)</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 text-center">Status CEISA</th>
                        <th class="py-3.5 px-4">Billing MPN G3</th>
                        <th class="py-3.5 px-4 text-center sticky right-0 z-20 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/[0.06] dark:border-white/[0.06] shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">Aksi</th>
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
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono mt-0.5 tabular-nums">No Pen: {{ $doc->nomor_daftar }} ({{ $doc->tanggal_daftar?->format('d/m/Y') }})</div>
                                @else
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500 font-sans mt-0.5 tabular-nums">{{ $doc->created_at ? $doc->created_at->format('d M Y, H:i') : '-' }}</div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-slate-600 dark:text-slate-300">
                                <span class="font-semibold text-slate-800 dark:text-white font-mono">{{ $doc->kode_kantor }}</span>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate max-w-[140px]">{{ $doc->nama_kantor }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-medium text-slate-800 dark:text-white truncate max-w-[180px]">{{ $doc->nama_mitra_luar_negeri }}</div>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono">Asal: {{ $doc->negara_mitra_luar_negeri ?? 'LN' }}</div>
                            </td>
                            <!-- Kolom Informasi Produk & Status Lartas (Permintaan User) -->
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5 mb-1">
                                    <span class="font-bold text-slate-900 dark:text-white font-mono text-[11px]">{{ $lInfo['total_products'] }} Produk</span>
                                </div>
                                @if($lInfo['has_lartas'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $lInfo['lartas_count'] }} Kena Lartas</span>
                                    </span>
                                    @if(!empty($lInfo['primary_lartas']))
                                        <div class="text-[9px] text-slate-500 dark:text-slate-400 mt-0.5 truncate max-w-[160px]" title="{{ $lInfo['primary_lartas'] }}">
                                            {{ $lInfo['primary_lartas'] }}
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80">
                                        <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                        <span>Bebas Lartas</span>
                                    </span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right" data-sort-value="{{ (float) ($doc->total_nilai ?? 0) }}">
                                <div class="font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $doc->kode_valuta }} {{ number_format((float) ($doc->total_nilai ?? 0), 2) }}</div>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono tabular-nums">Rp {{ number_format((float) ($doc->total_nilai_idr ?? 0), 0, ',', '.') }}</div>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[10px] font-semibold {{ $doc->status_badge_class }}">
                                    {{ $doc->status }}
                                </span>
                                @if($doc->jalur)
                                    <div class="mt-1">
                                        <span class="inline-flex items-center px-2 py-0.2 rounded-full text-[9px] font-bold font-mono {{ strtoupper($doc->jalur) === 'HIJAU' ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/80' : (strtoupper($doc->jalur) === 'KUNING' ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300 border border-rose-200/80') }}">
                                            {{ strtoupper($doc->jalur) }}
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 font-mono">
                                @if($doc->kode_billing)
                                    <span class="text-purple-600 dark:text-purple-400 font-bold tabular-nums">{{ $doc->kode_billing }}</span>
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500 tabular-nums">Rp {{ number_format($doc->total_billing ?? 0, 0, ',', '.') }}</div>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500 text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-center whitespace-nowrap sticky right-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/[0.06] dark:border-white/[0.06] shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                <div class="inline-flex items-center justify-center gap-1"
                                     x-data="{ openMenu: false, mTop: 0, mRight: 16, toggleMenu(btn) { const r = btn.getBoundingClientRect(); this.mTop = Math.min(r.bottom + 4, window.innerHeight - 170); this.mRight = Math.max(12, window.innerWidth - r.right); this.openMenu = !this.openMenu; if (this.openMenu) { this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); }); } } }">
                                    <a href="{{ route('bc20.show', $doc->id) }}"
                                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] transition-colors"
                                       title="Buka pelacakan alur 11 Pos dan detail pabean"
                                       aria-label="Tracking 11 Pos {{ $doc->nomor_aju }}">
                                        <i data-lucide="compass" class="w-4 h-4"></i>
                                    </a>

                                    @includeIf('core.components.portal_share_button', ['shipment' => $doc->shipment, 'size' => 'sm'])

                                    @if($doc->isEditable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa'])))
                                        <a href="{{ route('bc20.edit', $doc->id) }}"
                                           class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50/80 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-700 dark:text-amber-400 transition-colors"
                                           title="Buka Wizard &amp; Editor BC 2.0 (PIB)"
                                           aria-label="Edit BC 2.0 {{ $doc->nomor_aju }}">
                                            <i data-lucide="edit-3" class="w-4 h-4"></i>
                                        </a>
                                    @endif

                                    @if($doc->isDraftDeletable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                        <form action="{{ route('bc20.destroy', $doc->id) }}" method="POST" class="inline"
                                              onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 2.0 ({{ $doc->nomor_aju }}) beserta proyek draft & seluruh aset file dokumen terkait?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-rose-300 dark:border-rose-900 bg-rose-50/80 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer"
                                                    title="Hapus Draft BC 2.0"
                                                    aria-label="Hapus Draft BC 2.0 {{ $doc->nomor_aju }}">
                                                <i data-lucide="trash-2" class="w-4 h-4"></i>
                                            </button>
                                        </form>
                                    @endif

                                    <button type="button"
                                            @click="toggleMenu($el)"
                                            @keydown.escape.window="openMenu = false"
                                            class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-100 text-slate-600 dark:text-slate-300 transition-colors cursor-pointer"
                                            title="Aksi lainnya"
                                            aria-label="Aksi lainnya untuk {{ $doc->nomor_aju }}">
                                        <i data-lucide="more-horizontal" class="w-4 h-4"></i>
                                    </button>

                                    <template x-teleport="body">
                                        <div x-show="openMenu"
                                             x-cloak
                                             @click.outside="openMenu = false"
                                             :style="'top:' + mTop + 'px; right:' + mRight + 'px;'"
                                             class="fixed z-[90] w-48 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 shadow-xl py-1 text-left text-xs divide-y divide-black/5 dark:divide-white/10">
                                            <div class="py-1">
                                                <a href="{{ route('pdf.pib', ['id' => $doc->shipment?->id ?? $doc->id, 'download' => 1]) }}"
                                                   class="flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                                                    <i data-lucide="file-down" class="w-3.5 h-3.5 text-rose-500"></i>
                                                    <span>Unduh Draft PDF PIB</span>
                                                </a>
                                            </div>
                                            @if($doc->isDraftDeletable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                            <div class="py-1">
                                                <form action="{{ route('bc20.destroy', $doc->id) }}" method="POST"
                                                      onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 2.0 ({{ $doc->nomor_aju }}) beserta aset file dokumen terkait?');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                        <span>Hapus Draft</span>
                                                    </button>
                                                </form>
                                            </div>
                                            @endif
                                        </div>
                                    </template>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-slate-400 dark:text-slate-500">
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
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         role="dialog"
         aria-modal="true">
        <div @click="aiModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl text-xs flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.06] shrink-0">
                <div class="flex items-center gap-2.5 min-w-0">
                    <div class="w-8 h-8 rounded-xl bg-gradient-to-br from-indigo-500 to-sky-500 text-white flex items-center justify-center font-bold shadow-xs shrink-0">
                        <i data-lucide="sparkles" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white truncate">AI HS Code &amp; Lartas Product Detector (BTKI 2022)</h3>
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
                    <label class="block font-semibold text-slate-700 dark:text-slate-300">
                        Uraian Produk / Komoditas Impor:
                    </label>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] text-slate-400">Model AI:</span>
                        <select x-model="aiModel" class="px-2.5 py-1 rounded-lg border border-black/10 dark:border-white/10 bg-slate-50 dark:bg-white/5 font-mono text-[11px] font-semibold text-slate-800 dark:text-slate-200 focus:outline-none">
                            <option value="cx/gpt-6-astra">cx/gpt-6-astra (Rekomendasi Utama)</option>
                            <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh (Ultra Precision)</option>
                            <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs Specialized)</option>
                            <option value="cx/gpt-5.6-sol">cx/gpt-5.6-sol</option>
                            <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                        </select>
                    </div>
                </div>

                <textarea x-model="aiQuery" 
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
                            class="px-4 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0062CC] text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-xs transition-all active:scale-[0.98] disabled:opacity-50 cursor-pointer">
                        <template x-if="aiLoading">
                            <span class="inline-flex items-center gap-1.5">
                                <svg class="animate-spin h-3.5 w-3.5 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>Menganalisis BTKI...</span>
                            </span>
                        </template>
                        <template x-if="!aiLoading">
                            <span class="inline-flex items-center gap-1.5">
                                <span>Pindai & Cocokkan Pos Tarif AI</span>
                            </span>
                        </template>
                    </button>
                </div>
            </div>

            <!-- Box Hasil Analisis AI -->
            <div x-show="aiResult" x-cloak class="mt-4 p-4 rounded-2xl border border-black/10 dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.02] space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Hasil Pencocokan Pos Tarif BTKI 2022</div>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="font-mono font-black text-lg text-indigo-700 dark:text-indigo-400" x-text="aiResult?.code"></span>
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
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 border border-amber-300 inline-flex items-center gap-1">
                                    <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>WAJIB LARTAS IMPOR</span>
                                </span>
                                <div class="text-[10px] text-amber-700 dark:text-amber-400 font-semibold mt-1" x-text="aiResult?.lartas"></div>
                            </div>
                        </template>
                        <template x-if="!aiResult?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1">
                                    <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>BEBAS LARTAS IMPOR</span>
                                </span>
                                <div class="text-[10px] text-emerald-700 dark:text-emerald-400 font-medium mt-1">Non-Lartas (Langsung Proses)</div>
                            </div>
                        </template>
                    </div>
                </div>

                <!-- Tarif Bea Masuk / PPN / PPh & Dokumen Izin Wajib -->
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.06] text-center">
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[9px] text-slate-400 uppercase font-bold">Tarif BM (%)</span>
                        <span class="font-mono font-bold text-xs text-slate-900 dark:text-white" x-text="(aiResult?.rates?.bm ?? aiResult?.bm ?? 0) + '%'"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[9px] text-slate-400 uppercase font-bold">PPN / PPh (%)</span>
                        <span class="font-mono font-bold text-xs text-slate-900 dark:text-white" x-text="(aiResult?.rates?.ppn ?? aiResult?.ppn ?? 11) + '% / ' + (aiResult?.rates?.pph ?? aiResult?.pph ?? 2.5) + '%'"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[9px] text-slate-400 uppercase font-bold">AI Model Used</span>
                        <span class="font-mono font-bold text-[10px] text-indigo-600 dark:text-indigo-400" x-text="aiResult?.ai_model_used || aiModel"></span>
                    </div>
                    <div class="p-2 rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10">
                        <span class="block text-[9px] text-slate-400 uppercase font-bold">Confidence</span>
                        <span class="font-mono font-bold text-xs text-emerald-600" x-text="Math.round((aiResult?.confidence_score || 0.98) * 100) + '%'"></span>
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
                                <div class="text-[10px] text-amber-800 dark:text-amber-300 flex items-center justify-between">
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
</div>

<!-- Modal Form Buat Pengajuan BC 2.0 (PIB) Cerdas (Sama seperti Tim Document) -->
@include('core.components.smart_document_create_modal', [
    'modalId' => 'modal-create-bc20',
    'pfx' => 'bc20_idx_',
    'defaultType' => 'IMPORT',
    'lockType' => true,
    'defaultAfterAction' => 'fill_bc_form',
    'title' => 'Buat Pengajuan Impor BC 2.0 (PIB)',
    'subtitle' => 'Unggah berkas kargo (B/L, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PIB BC 2.0 secara otomatis.',
    'clients' => $clients,
    'vendors' => $vendors
])
@includeIf('core.components.portal_share_modal')
@endsection

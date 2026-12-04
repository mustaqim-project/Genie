@extends('layouts.app')

@section('title', 'Dokumen BC 3.0 (Ekspor / PEB) — CEISA 4.0')

@section('content')
@push('styles')
<script>
    function bc30IndexPage() {
        const tableSort = typeof window.coocaTableSort === 'function'
            ? window.coocaTableSort(0, false)
            : { sortCol: 0, sortAsc: false, sortBy() {} };

        return {
            ...tableSort,
            aiModalOpen: false,
            monitorOpen: {{ ($ceisaMonitor['pending_retry_count'] ?? 0) > 0 || ($ceisaMonitor['rejected_count'] ?? 0) > 0 ? 'true' : 'false' }},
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
                            text: 'Silakan masukkan nama produk atau spesifikasi komoditas ekspor terlebih dahulu.',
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
                            direction: 'export',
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
    }
    window.bc30IndexPage = bc30IndexPage;
    document.addEventListener('alpine:init', () => {
        if (window.Alpine && typeof window.Alpine.data === 'function') {
            window.Alpine.data('bc30IndexPage', bc30IndexPage);
        }
    });
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc30IndexPage', bc30IndexPage);
    }
</script>
@endpush
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="bc30IndexPage">

    <!-- 1. ZONE 1: MODULE HEADER & EXECUTIVE KPI SNAPSHOT -->
    <x-module-header
        title="Dokumen Pabean Ekspor (BC 3.0 PEB)"
        subtitle="Manajemen pengajuan PEB CEISA 4.0 DJBC, monitoring integrasi H2H, penjaluran ekspor, dan perizinan Lartas ekspor."
        badge="CEISA 4.0 DJBC"
        badge-tone="sky"
        :breadcrumbs="[['label' => 'Pemberitahuan Ekspor Barang (BC 3.0)']]"
    >
        <x-slot name="actions">
            @can('setting.manage')
            <form action="{{ route('config.sync-all') }}" method="POST" class="inline">
                @csrf
                <button type="submit"
                        class="btn-apple-gray !h-9 !px-3.5 !text-xs"
                        title="Tarik Data Terbaru dari CEISA 4.0 (Tanpa Mengirim Dokumen)">
                    <i data-lucide="download-cloud" class="w-3.5 h-3.5 shrink-0 text-emerald-600 dark:text-emerald-400"></i>
                    <span>Tarik Data CEISA</span>
                </button>
            </form>
            @endcan

            <button type="button"
                    @click="monitorOpen = !monitorOpen"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs relative"
                    title="Monitor Status Integrasi & Troubleshooting CEISA Ekspor">
                <i data-lucide="activity" class="w-3.5 h-3.5 shrink-0 text-[#0284c7]"></i>
                <span>Monitor H2H</span>
                @if(($stats['needs_attention'] ?? 0) > 0)
                    <span class="px-1.5 min-w-[18px] h-4 rounded-full text-[9px] font-mono font-bold bg-rose-500 text-white inline-flex items-center justify-center">{{ $stats['needs_attention'] }}</span>
                @endif
            </button>

            <button type="button"
                    @click="aiModalOpen = true"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs"
                    title="Deteksi HS Code & Skrining Lartas AI">
                <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0 text-[#0284c7]"></i>
                <span>Deteksi HS AI</span>
            </button>

            @can('document.create')
            <button type="button"
                    onclick="document.getElementById('modal-create-bc30').classList.remove('hidden')"
                    class="btn-apple-filled !h-9 !px-4 !text-xs"
                    title="Buat Pengajuan BC 3.0 (PEB) Baru">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Buat BC 3.0</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    <!-- Apple HIG Bento Grid KPI Summary (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-3 lg:grid-cols-6 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-4">
        <a href="{{ route('bc30.index') }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-[#0284c7]/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="arrow-up-right" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">Total PEB Ekspor</div>
                <div class="text-xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $stats['total'] ?? $documents->total() }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate">Semua ekspor</div>
            </div>
        </a>

        <a href="{{ route('bc30.index', ['status' => 'DRAFT']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-amber-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-amber-500/10 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                <i data-lucide="file-edit" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">Draft PEB</div>
                <div class="text-xl font-bold text-amber-600 dark:text-amber-400 font-mono tabular-nums">{{ $stats['draft'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate">Belum disubmit</div>
            </div>
        </a>

        <a href="{{ route('bc30.index', ['status' => 'SUBMITTED']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-purple-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-purple-500/10 text-purple-600 dark:text-purple-400 flex items-center justify-center shrink-0">
                <i data-lucide="zap" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">Proses CEISA</div>
                <div class="text-xl font-bold text-purple-600 dark:text-purple-400 font-mono tabular-nums">{{ $stats['proses'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate">Terkirim / Validasi</div>
            </div>
        </a>

        <a href="{{ route('bc30.index', ['status' => 'NPE']) }}" class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex items-center gap-3.5 hover:border-emerald-500/40 transition-all">
            <div class="w-10 h-10 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i data-lucide="check-circle-2" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400 truncate">NPE Terbit</div>
                <div class="text-xl font-bold text-emerald-600 dark:text-emerald-400 font-mono tabular-nums">{{ $stats['npe'] ?? 0 }}</div>
                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate">Izin muat ekspor</div>
            </div>
        </a>

        <a href="{{ route('bc30.index', ['integration' => 'needs_attention']) }}"
           class="snap-start shrink-0 w-[210px] sm:w-auto p-4 sm:p-5 rounded-2xl border shadow-xs flex items-center gap-3.5 transition-all {{ ($stats['needs_attention'] ?? 0) > 0 ? 'bg-rose-50/70 dark:bg-rose-950/25 border-rose-300 dark:border-rose-800/60 hover:border-rose-500' : 'bg-white dark:bg-[#1C1C1E] border-black/[0.06] dark:border-white/[0.08] hover:border-slate-300' }}">
            <div class="w-10 h-10 rounded-xl {{ ($stats['needs_attention'] ?? 0) > 0 ? 'bg-rose-500/20 text-rose-600 dark:text-rose-400' : 'bg-slate-100 dark:bg-white/10 text-slate-500' }} flex items-center justify-center shrink-0">
                <i data-lucide="refresh-cw" class="w-5 h-5"></i>
            </div>
            <div class="min-w-0 flex-1">
                <div class="text-[10px] font-bold uppercase tracking-wider {{ ($stats['needs_attention'] ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-500 dark:text-slate-400' }} truncate">Retry / Reject</div>
                <div class="text-xl font-bold font-mono tabular-nums {{ ($stats['needs_attention'] ?? 0) > 0 ? 'text-rose-700 dark:text-rose-300' : 'text-slate-900 dark:text-white' }}">
                    {{ $stats['needs_attention'] ?? 0 }}
                </div>
                <div class="text-[10px] {{ ($stats['needs_attention'] ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-400' }} truncate">Perlu tindak lanjut</div>
            </div>
        </a>

        <a href="{{ route('bc30.index', ['lartas' => 'yes']) }}"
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

    <!-- PANEL MONITORING & TROUBLESHOOTING INTEGRASI EKSPOR CEISA 4.0 -->
    <div x-show="monitorOpen" x-cloak class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-sky-200/80 dark:border-sky-800/50 shadow-xs space-y-4 text-xs">
        <div class="flex flex-wrap items-center justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center gap-2.5">
                <div class="w-8 h-8 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center">
                    <i data-lucide="activity" class="w-4 h-4"></i>
                </div>
                <div>
                    <h2 class="font-bold text-sm text-slate-900 dark:text-white flex flex-wrap items-center gap-2">
                        <span>Monitoring &amp; Troubleshooting Integrasi CEISA Ekspor (BC 3.0)</span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold {{ ($ceisaMonitor['mock_mode'] ?? true) ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80' }}">
                            {{ $ceisaMonitor['env_mode'] ?? 'SANDBOX' }}
                        </span>
                        @if($ceisaMonitor['read_only'] ?? true)
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                                READ-ONLY
                            </span>
                        @endif
                    </h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400">Kesehatan transmisi host-to-host 24 jam terakhir, daftar transaksi gagal/pending retry, dan aksi pengiriman ulang aman.</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-2 font-mono text-[10px]">
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-bold">
                    24J API CALLS: {{ $ceisaMonitor['calls_24h'] ?? 0 }}
                </span>
                <span class="px-2.5 py-1 rounded-lg {{ ($ceisaMonitor['success_rate_24h'] ?? 100) >= 90 ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300' }} font-bold">
                    SUCCESS RATE: {{ $ceisaMonitor['success_rate_24h'] ?? 100 }}%
                </span>
                <span class="px-2.5 py-1 rounded-lg {{ ($ceisaMonitor['credentials_configured'] ?? false) ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300' }} font-bold">
                    KREDENSIAL LIVE: {{ ($ceisaMonitor['credentials_configured'] ?? false) ? 'TERPASANG' : 'BELUM LENGKAP' }}
                </span>
            </div>
        </div>

        @if(!($ceisaMonitor['credentials_configured'] ?? false) && !($ceisaMonitor['mock_mode'] ?? true))
            <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 text-amber-900 dark:text-amber-200 text-[11px]">
                <strong>Perhatian Konfigurasi:</strong> Mode Live aktif namun <code>CEISA_API_KEY</code> / <code>CEISA_USERNAME</code> / <code>CEISA_PASSWORD</code> belum lengkap di <code>.env</code>. Transmisi ke gateway DJBC akan ditolak (fail-closed HTTP 503).
            </div>
        @endif

        @if(($ceisaMonitor['attention_docs'] ?? collect())->isNotEmpty())
            <div class="overflow-x-auto rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                <table class="w-full text-left text-xs">
                    <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px]">
                        <tr>
                            <th class="px-3 py-2.5">Nomor Aju</th>
                            <th class="px-3 py-2.5">Status</th>
                            <th class="px-3 py-2.5">Diagnosis Masalah</th>
                            <th class="px-3 py-2.5">Rekomendasi Tindak Lanjut</th>
                            <th class="px-3 py-2.5 text-right">Aksi Cepat</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @foreach($ceisaMonitor['attention_docs'] as $row)
                            @php
                                $aDoc = $row['doc'];
                                $diag = $row['diagnosis'];
                                $lastLog = $row['last_log'];
                            @endphp
                            <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02]">
                                <td class="px-3 py-2.5 font-mono font-bold text-[#0284c7]">
                                    <a href="{{ route('bc30.show', $aDoc->id) }}" class="hover:underline">{{ $aDoc->nomor_aju }}</a>
                                    <div class="text-[10px] text-slate-400 font-sans">{{ $aDoc->nama_mitra_luar_negeri ?? '-' }}</div>
                                </td>
                                <td class="px-3 py-2.5">
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $aDoc->status_badge_class }}">{{ $aDoc->status }}</span>
                                    @if($lastLog)
                                        <div class="text-[10px] font-mono text-slate-400 mt-0.5">HTTP {{ $lastLog->status_code }} ({{ $lastLog->duration_ms }}ms)</div>
                                    @endif
                                </td>
                                <td class="px-3 py-2.5 text-slate-700 dark:text-slate-200 max-w-xs">{{ $diag['summary'] }}</td>
                                <td class="px-3 py-2.5 text-slate-600 dark:text-slate-300 max-w-sm">{{ $diag['recommendation'] }}</td>
                                <td class="px-3 py-2.5 text-right whitespace-nowrap">
                                    <div class="inline-flex items-center gap-1.5">
                                        <a href="{{ route('bc30.edit', $aDoc->id) }}" class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 font-semibold hover:bg-slate-100">Edit Wizard</a>
                                        @if($diag['can_retry'] ?? false)
                                            <form action="{{ route('bc30.retry-submit', $aDoc->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-bold cursor-pointer">
                                                    Kirim Ulang (Retry)
                                                </button>
                                            </form>
                                        @endif
                                    </div>
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        @else
            <div class="p-3.5 rounded-xl bg-emerald-50/70 dark:bg-emerald-950/25 border border-emerald-200/80 dark:border-emerald-800/40 text-emerald-800 dark:text-emerald-300 flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0"></i>
                <span>Tidak ada pengajuan ekspor BC 3.0 yang gagal atau tertunda (Pending Retry). Seluruh antrean integrasi sehat.</span>
            </div>
        @endif
    </div>

    <!-- 2. ZONE 2: FILTER & SEARCH TOOLBAR (Dengan Jalur & Lartas) -->
    <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <form action="{{ route('bc30.index') }}" method="GET" class="grid grid-cols-1 sm:grid-cols-12 gap-3 items-center text-xs">
            <div class="sm:col-span-4 relative">
                <div class="absolute inset-y-0 left-0 pl-3 flex items-center pointer-events-none text-slate-400">
                    <i data-lucide="search" class="w-4 h-4"></i>
                </div>
                <input type="text"
                       name="search"
                       value="{{ request('search') }}"
                       placeholder="Cari Nomor Aju, Pembeli LN, No Pen, NPE..."
                       class="w-full pl-9 pr-3.5 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
            </div>

            <div class="sm:col-span-2">
                <select name="status" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                    <option value="">-- Semua Status --</option>
                    <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT</option>
                    <option value="SUBMITTED" {{ request('status') === 'SUBMITTED' ? 'selected' : '' }}>SUBMITTED</option>
                    <option value="PROSES" {{ request('status') === 'PROSES' ? 'selected' : '' }}>PROSES</option>
                    <option value="SUBMISSION_PENDING_RETRY" {{ request('status') === 'SUBMISSION_PENDING_RETRY' ? 'selected' : '' }}>PENDING RETRY</option>
                    <option value="NPE" {{ request('status') === 'NPE' ? 'selected' : '' }}>NPE TERBIT</option>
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

            <div class="sm:col-span-2">
                <select name="lartas" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-medium focus:outline-none focus:ring-2 focus:ring-amber-500">
                    <option value="">-- Semua Lartas --</option>
                    <option value="yes" {{ request('lartas') === 'yes' ? 'selected' : '' }}>Wajib Lartas</option>
                    <option value="no" {{ request('lartas') === 'no' ? 'selected' : '' }}>Bebas Lartas</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 py-2 text-xs cursor-pointer">
                    Filter
                </button>
                <a href="{{ route('bc30.index') }}" class="btn-apple-gray py-2 px-3 text-xs">
                    Reset
                </a>
            </div>
        </form>
    </div>

    <!-- Quick Filter Chips: Lartas vs Non-Lartas -->
    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
        <div class="flex flex-wrap items-center gap-1.5 text-xs">
            <span class="text-[11px] font-semibold text-slate-400 dark:text-slate-500 mr-1">Filter Cepat:</span>
            <a href="{{ route('bc30.index', array_merge(request()->except('lartas'), ['lartas' => ''])) }}"
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all {{ !request('lartas') ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-slate-100 dark:bg-white/5 text-slate-600 dark:text-slate-400 hover:bg-slate-200' }}">
                Semua Dokumen ({{ $stats['total'] ?? 0 }})
            </a>
            <a href="{{ route('bc30.index', array_merge(request()->except('lartas'), ['lartas' => 'yes'])) }}"
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 {{ request('lartas') === 'yes' ? 'bg-amber-500 text-white shadow-xs' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80 hover:bg-amber-100' }}">
                <i data-lucide="alert-triangle" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Wajib Lartas</span>
                <span class="px-1.5 py-0.2 rounded-md bg-white/30 text-[10px] font-mono font-bold">{{ $stats['lartas_products'] ?? 0 }} Produk</span>
            </a>
            <a href="{{ route('bc30.index', array_merge(request()->except('lartas'), ['lartas' => 'no'])) }}"
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all inline-flex items-center gap-1.5 {{ request('lartas') === 'no' ? 'bg-emerald-600 text-white shadow-xs' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 hover:bg-emerald-100' }}">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Bebas Lartas</span>
                <span class="px-1.5 py-0.2 rounded-md bg-white/30 text-[10px] font-mono font-bold">{{ $stats['non_lartas_docs'] ?? 0 }} Dok</span>
            </a>
        </div>

        @if(request('lartas') || request('status') || request('jalur') || request('search') || request('integration'))
            <div class="text-[11px] text-slate-500 flex items-center gap-2">
                <span>Filter aktif</span>
                <a href="{{ route('bc30.index') }}" class="text-[#0284c7] hover:underline font-bold text-[10px]">Hapus Filter &times;</a>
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
                                <span>Nomor Aju &amp; Tanggal</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4">Kantor &amp; Eksportir</th>
                        <th class="py-3.5 px-4">Pembeli LN &amp; Tujuan</th>
                        <th class="py-3.5 px-4">Produk &amp; Lartas</th>
                        <th class="py-3.5 px-4 text-right cursor-pointer hover:text-slate-800 dark:hover:text-white transition-colors" @click="sortBy(4, 'number', $event)">
                            <div class="flex items-center justify-end gap-1">
                                <span>Devisa Ekspor (FOB)</span>
                                <i data-lucide="chevrons-up-down" class="w-3 h-3 opacity-40"></i>
                            </div>
                        </th>
                        <th class="py-3.5 px-4 text-center">Status &amp; Jalur</th>
                        <th class="py-3.5 px-4">Nomor NPE</th>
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
                                <a href="{{ route('bc30.show', $doc->id) }}" class="font-bold text-[#0284c7] hover:underline">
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
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 truncate max-w-[160px]">{{ $doc->nama_perusahaan_lokal ?? $doc->nama_kantor }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="font-medium text-slate-800 dark:text-white truncate max-w-[180px]">{{ $doc->nama_mitra_luar_negeri ?: '-' }}</div>
                                <div class="text-[10px] text-slate-400 dark:text-slate-500 font-mono">Tujuan: {{ $doc->negara_mitra_luar_negeri ?? '-' }} | DHE: {{ $doc->bank_kode ?? '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5 mb-1">
                                    <span class="font-bold text-slate-900 dark:text-white font-mono text-[11px]">{{ $lInfo['total_products'] }} Produk</span>
                                </div>
                                @if($lInfo['has_lartas'])
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border border-amber-200/80">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0"></i>
                                        <span>{{ $lInfo['lartas_count'] }} Kena Lartas</span>
                                    </span>
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border border-emerald-200/80">
                                        <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0"></i>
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
                                @if($doc->nomor_sppb_npe)
                                    <span class="text-emerald-600 dark:text-emerald-400 font-bold tabular-nums">{{ $doc->nomor_sppb_npe }}</span>
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500 tabular-nums">{{ $doc->tanggal_sppb_npe?->format('d/m/Y') }}</div>
                                @else
                                    <span class="text-slate-400 dark:text-slate-500 text-[11px]">-</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-center whitespace-nowrap sticky right-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/[0.06] dark:border-white/[0.06] shadow-[-6px_0_12px_rgba(0,0,0,0.06)] table-freeze-right">
                                <div class="inline-flex items-center justify-center gap-1"
                                     x-data="{ openMenu: false, mTop: 0, mRight: 16, toggleMenu(btn) { const r = btn.getBoundingClientRect(); this.mTop = Math.min(r.bottom + 4, window.innerHeight - 180); this.mRight = Math.max(12, window.innerWidth - r.right); this.openMenu = !this.openMenu; if (this.openMenu) { this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); }); } } }">
                                    <a href="{{ route('bc30.show', $doc->id) }}"
                                       class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] transition-colors"
                                       title="Buka pelacakan alur 11 Pos dan detail pabean"
                                       aria-label="Tracking 11 Pos {{ $doc->nomor_aju }}">
                                        <i data-lucide="compass" class="w-4 h-4"></i>
                                    </a>

                                    @includeIf('core.components.portal_share_button', ['shipment' => $doc->shipment, 'size' => 'sm'])

                                    @if(($doc->canEditData() || $doc->isBillingLocked()) && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa', 'document.view'])))
                                        <a href="{{ route('bc30.edit', $doc->id) }}"
                                           class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-amber-300 dark:border-amber-800 bg-amber-50/80 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-700 dark:text-amber-400 transition-colors"
                                           title="{{ $doc->canEditData() ? 'Buka Wizard & Editor BC 3.0 (PEB)' : 'Inspeksi Wizard 9 Tahap PEB' }}"
                                           aria-label="Edit BC 3.0 {{ $doc->nomor_aju }}">
                                            <i data-lucide="{{ $doc->canEditData() ? 'edit-3' : 'eye' }}" class="w-4 h-4"></i>
                                        </a>
                                    @endif

                                    @if($doc->isDraftDeletable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                        <form action="{{ route('bc30.destroy', $doc->id) }}" method="POST" class="inline"
                                              onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 3.0 ({{ $doc->nomor_aju }}) beserta proyek draft & seluruh aset file dokumen terkait?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit"
                                                    class="inline-flex items-center justify-center w-8 h-8 rounded-lg border border-rose-300 dark:border-rose-900 bg-rose-50/80 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-600 dark:text-rose-400 transition-colors cursor-pointer"
                                                    title="Hapus Draft BC 3.0"
                                                    aria-label="Hapus Draft BC 3.0 {{ $doc->nomor_aju }}">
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
                                             class="fixed z-[90] w-52 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 shadow-xl py-1 text-left text-xs divide-y divide-black/5 dark:divide-white/10">
                                            <div class="py-1">
                                                <a href="{{ route('pdf.peb', ['id' => $doc->shipment?->id ?? $doc->id, 'download' => 1]) }}"
                                                   class="flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                                                    <i data-lucide="file-down" class="w-3.5 h-3.5 text-rose-500"></i>
                                                    <span>Unduh Draft PDF PEB</span>
                                                </a>
                                                @if(in_array(strtoupper((string) $doc->status), ['SUBMISSION_PENDING_RETRY', 'REJECT'], true) && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.edit', 'ceisa.submit'])))
                                                    <form action="{{ route('bc30.retry-submit', $doc->id) }}" method="POST">
                                                        @csrf
                                                        <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-emerald-700 dark:text-emerald-400 hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
                                                            <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i>
                                                            <span>Kirim Ulang CEISA</span>
                                                        </button>
                                                    </form>
                                                @endif
                                            </div>
                                            @if($doc->isDraftDeletable() && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                            <div class="py-1">
                                                <form action="{{ route('bc30.destroy', $doc->id) }}" method="POST"
                                                      onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 3.0 ({{ $doc->nomor_aju }}) beserta aset file dokumen terkait?');">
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
                                <div class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Tidak ada data dokumen ekspor yang cocok dengan filter.</div>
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

    <!-- 4. MODAL DETEKSI HS CODE EKSPOR & LARTAS AI -->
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
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Deteksi 8-digit pos tarif ekspor, tarif Bea Keluar (BK), dan persyaratan perizinan K/L.</p>
                    </div>
                </div>
                <button type="button" @click="aiModalOpen = false" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-600 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer" aria-label="Tutup Detector AI">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <div class="space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300">
                        Uraian Produk / Komoditas Ekspor:
                    </label>
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] text-slate-400">Model AI:</span>
                        <select x-model="aiModel" class="px-2.5 py-1 rounded-lg border border-black/10 dark:border-white/10 bg-slate-50 dark:bg-white/5 font-mono text-[11px] font-semibold text-slate-800 dark:text-slate-200 focus:outline-none">
                            <option value="cx/gpt-6-astra">cx/gpt-6-astra (Rekomendasi Utama)</option>
                            <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh (Ultra Precision)</option>
                            <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs Specialized)</option>
                            <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                        </select>
                    </div>
                </div>

                <textarea x-model="aiQuery"
                          rows="3"
                          placeholder="Ketik nama produk, spesifikasi bahan baku, atau deskripsi barang ekspor..."
                          class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:outline-none focus:ring-2 focus:ring-[#0284c7]"></textarea>

                <div class="flex flex-col sm:flex-row justify-between items-start sm:items-center gap-2 pt-1">
                    <div class="flex items-center gap-1.5 text-[11px] text-slate-500 dark:text-slate-400 flex-wrap">
                        <span>Contoh cepat:</span>
                        <button type="button" @click="aiQuery = 'Kopi Arabika Roasting Kemasan Retail 250 Gram Asli Gayo'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold cursor-pointer">Kopi Arabika</button>
                        <button type="button" @click="aiQuery = 'Sarang Burung Walet Bersih Siap Konsumsi Kualitas Ekspor'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold cursor-pointer">Sarang Walet</button>
                        <button type="button" @click="aiQuery = 'Papan Kayu Olahan Merbau Moulding S4S Decking'" class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] hover:bg-[#0284c7]/15 font-semibold cursor-pointer">Produk Kayu</button>
                    </div>

                    <button type="button"
                            @click="runAiClassify()"
                            :disabled="aiLoading"
                            class="px-4 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0062CC] text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-xs transition-all disabled:opacity-50 cursor-pointer">
                        <template x-if="aiLoading">
                            <span class="inline-flex items-center gap-1.5">
                                <span class="w-3.5 h-3.5 border-2 border-white border-t-transparent rounded-full animate-spin"></span>
                                <span>Menganalisis BTKI...</span>
                            </span>
                        </template>
                        <template x-if="!aiLoading">
                            <span>Pindai &amp; Cocokkan Pos Tarif AI</span>
                        </template>
                    </button>
                </div>
            </div>

            <div x-show="aiResult" x-cloak class="mt-4 p-4 rounded-2xl border border-black/10 dark:border-white/10 bg-slate-50/70 dark:bg-white/[0.02] space-y-3">
                <div class="flex items-start justify-between gap-3">
                    <div>
                        <div class="text-[10px] font-bold text-slate-400 uppercase tracking-wider">Hasil Pencocokan Pos Tarif BTKI 2022</div>
                        <div class="flex items-center gap-2 mt-0.5">
                            <span class="font-mono font-black text-lg text-indigo-700 dark:text-indigo-400" x-text="aiResult?.hs_code || aiResult?.code"></span>
                            <button type="button" @click="navigator.clipboard?.writeText(aiResult?.hs_code || aiResult?.code)" class="text-slate-400 hover:text-slate-700 text-xs cursor-pointer" title="Salin Pos Tarif">
                                <i data-lucide="copy" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>
                        <div class="font-semibold text-slate-900 dark:text-white mt-1" x-text="aiResult?.description || aiResult?.desc"></div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5" x-text="aiResult?.legal || aiResult?.rationale"></div>
                    </div>

                    <div class="shrink-0 text-right">
                        <template x-if="aiResult?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-amber-100 text-amber-800 border border-amber-300 inline-flex items-center gap-1">
                                    <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>WAJIB LARTAS EKSPOR</span>
                                </span>
                                <div class="text-[10px] text-amber-700 dark:text-amber-400 font-semibold mt-1" x-text="aiResult?.lartas_info || aiResult?.lartas"></div>
                            </div>
                        </template>
                        <template x-if="!aiResult?.has_lartas">
                            <div>
                                <span class="px-2.5 py-1 rounded-full text-[10px] font-black bg-emerald-100 text-emerald-800 border border-emerald-300 inline-flex items-center gap-1">
                                    <i data-lucide="check-circle-2" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                    <span>BEBAS LARTAS EKSPOR</span>
                                </span>
                            </div>
                        </template>
                    </div>
                </div>

                <div class="pt-2 flex items-center justify-end gap-2">
                    <a :href="'{{ route('bc30.create') }}?hs_code=' + encodeURIComponent((aiResult?.clean_code || aiResult?.hs_code || aiResult?.code || '').replace(/[^0-9]/g, '')) + '&uraian=' + encodeURIComponent(aiResult?.description || aiResult?.desc || aiQuery)"
                       class="btn-apple-filled !h-10 !px-4 !text-xs inline-flex items-center gap-1.5">
                        <span>Buat Pengajuan PEB dengan Pos Tarif Ini</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            </div>

            <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.06] flex justify-end">
                <button type="button" @click="aiModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs cursor-pointer">
                    Tutup
                </button>
            </div>
            </div>
        </div>
    </div>
</div>

<!-- Modal Form Buat Pengajuan BC 3.0 (PEB) Cerdas -->
@include('core.components.smart_document_create_modal', [
    'modalId' => 'modal-create-bc30',
    'pfx' => 'bc30_idx_',
    'defaultType' => 'EXPORT',
    'lockType' => true,
    'defaultAfterAction' => 'fill_bc_form',
    'title' => 'Buat Pengajuan Ekspor BC 3.0 (PEB)',
    'subtitle' => 'Unggah berkas kargo (Booking Confirmation, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PEB BC 3.0 secara otomatis.',
    'clients' => $clients ?? \App\Models\Client::orderBy('name')->get(),
    'vendors' => $vendors ?? \App\Models\ShippingVendor::orderBy('name')->get()
])
@includeIf('core.components.portal_share_modal')
@endsection

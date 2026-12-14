@extends('layouts.app')

@section('title', 'CEISA 4.0 Gateway & HS Tariff Reference')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="CEISA 4.0 Gateway & HS Tariff"
        subtitle="Sinkronisasi database Pos Tarif BTKI 2022 (PMK 26/PMK.010/2022), tarif pungutan kepabeanan, regulasi Lartas, dan konfigurasi API DJBC."
        :breadcrumbs="[
            ['label' => 'Dokumen Pabean', 'url' => route('core.document.index')],
            ['label' => 'CEISA 4.0 & HS Tariff']
        ]"
    >
        <x-slot name="actions">
            @canany(['ceisa.config', 'setting.manage'])
            <form action="{{ route('config.sync-all') }}" method="POST" class="w-full sm:w-auto">
                @csrf
                <button type="submit" class="btn-apple-filled w-full sm:w-auto" title="Tarik semua dokumen pabean, kurs pajak, dan master BTKI ke Genie">
                    <i data-lucide="download" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Tarik Data CEISA</span>
                </button>
            </form>

            <form action="{{ route('config.sync-all-active') }}" method="POST" class="w-full sm:w-auto">
                @csrf
                <button type="submit" class="btn-apple-gray w-full sm:w-auto" title="Tarik pembaruan status pabean seluruh dokumen aktif yang belum SPPB/NPE">
                    <i data-lucide="download-cloud" class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                    <span>Status Dokumen Aktif</span>
                </button>
            </form>

            <x-action-menu label="Lainnya" size="md" :width="230">
                <form action="{{ route('config.sync-hs-codes') }}" method="POST">
                    @csrf
                    <button type="submit" class="action-menu-item">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                        <span>Sinkronkan Master BTKI</span>
                    </button>
                </form>
                <form action="{{ route('config.sync-hs-api') }}" method="POST">
                    @csrf
                    <button type="submit" class="action-menu-item">
                        <i data-lucide="cloud-download" class="w-3.5 h-3.5 text-indigo-600 dark:text-indigo-400 shrink-0" aria-hidden="true"></i>
                        <span>Tarik BM/PPN/PPh CEISA Live</span>
                    </button>
                </form>
                <form action="{{ route('config.sync-hs-api') }}" method="POST">
                    @csrf
                    <input type="hidden" name="reverify" value="1">
                    <input type="hidden" name="limit" value="500">
                    <button type="submit" class="action-menu-item">
                        <i data-lucide="shield-check" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400 shrink-0" aria-hidden="true"></i>
                        <span>Verifikasi Ulang Semua Tarif CEISA</span>
                    </button>
                </form>
                <form action="{{ route('config.test-auth') }}" method="POST">
                    @csrf
                    <button type="submit" class="action-menu-item">
                        <i data-lucide="zap" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                        <span>Uji Token OAuth DJBC</span>
                    </button>
                </form>
            </x-action-menu>
            @endcanany
        </x-slot>
    </x-module-header>

    @if(session('hs_result'))
        @php $res = session('hs_result'); @endphp
        <div class="mb-6 p-5 rounded-2xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800/60 text-sky-900 dark:text-sky-200 text-xs animate-fade-in">
            <div class="flex items-center justify-between pb-3 mb-3 border-b border-sky-200/60 dark:border-sky-800/40">
                <div class="flex items-center space-x-2">
                    <span class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-mono font-bold text-xs">{{ $res['code'] ?? $res['clean_code'] }}</span>
                    <span class="font-bold text-sm">{{ $res['desc'] ?? 'Hasil Pemeriksaan HS Code' }}</span>
                </div>
                @php
                    $resHasLartas = (bool) ($res['has_lartas'] ?? false);
                    $resLartasVerified = $resHasLartas || ($res['lartas_verified'] ?? true);
                    $resBadgeClass = $resHasLartas
                        ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-700'
                        : ($resLartasVerified
                            ? 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-700'
                            : 'bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-300 dark:border-white/20');
                    $resBadgeLabel = $resHasLartas
                        ? 'TERKENA LARTAS'
                        : ($resLartasVerified ? 'BEBAS LARTAS (TERVERIFIKASI)' : 'BELUM VERIFIKASI INSW/CEISA');
                @endphp
                <span class="text-[11px] px-2 py-0.5 rounded-full font-bold {{ $resBadgeClass }}">
                    {{ $resBadgeLabel }}
                </span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-5 divide-y sm:divide-y-0 sm:divide-x divide-sky-200/70 dark:divide-white/10 rounded-xl bg-white dark:bg-[#1C1C1E] border border-sky-200/70 dark:border-white/10 text-xs mb-3 overflow-hidden">
                <div class="p-3">
                    <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Bea Masuk (BM)</span>
                    <span class="text-sm font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $res['bm'] ?? 0 }}%</span>
                </div>
                <div class="p-3">
                    <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">PPN Impor</span>
                    <span class="text-sm font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $res['ppn'] ?? 11 }}%</span>
                </div>
                <div class="p-3">
                    <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">PPh Pasal 22</span>
                    <span class="text-sm font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $res['pph'] ?? 2.5 }}%</span>
                </div>
                <div class="p-3">
                    <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Bea Keluar (BK)</span>
                    <span class="text-sm font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $res['bk'] ?? 0 }}%</span>
                </div>
                <div class="p-3 col-span-2 sm:col-span-1">
                    <span class="text-slate-500 dark:text-slate-400 block text-[11px] font-semibold">Satuan Pabean</span>
                    <span class="text-sm font-bold text-[#0284c7] dark:text-[#38bdf8] font-mono">{{ $res['satuan'] ?? 'PCE' }}</span>
                </div>
            </div>
            @if(!empty($res['is_placeholder_rate']))
                <div class="mb-2.5 p-3 rounded-xl bg-amber-50/90 dark:bg-amber-950/35 border border-amber-200 dark:border-amber-800/60 text-amber-900 dark:text-amber-200 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <span>Tarif BM/PPN/PPh pada Pos HS ini masih berupa nilai default BTKI (CSV uraian tidak memuat tarif). Verifikasi di portal resmi INSW INTR atau tarik live dari CEISA 4.0 Open API.</span>
                    <a href="https://www.insw.go.id/intr" target="_blank" rel="noopener" class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-amber-600 text-white font-semibold shrink-0 hover:bg-amber-700">
                        Cek di INSW INTR &rarr;
                    </a>
                </div>
            @endif
            @if(!empty($res['required_documents']))
                <div class="mt-2 bg-amber-50/80 dark:bg-amber-950/30 p-3 rounded-xl border border-amber-200 dark:border-amber-800/60 text-amber-900 dark:text-amber-200">
                    <span class="font-bold block text-[11px] mb-1">Dokumen Wajib Persyaratan Lartas:</span>
                    <ul class="list-disc list-inside space-y-0.5 text-[11px]">
                        @foreach($res['required_documents'] as $doc)
                            <li><span class="font-bold">Kode {{ $doc['kode_dokumen'] }}:</span> {{ $doc['nama_dokumen'] }} ({{ $doc['instansi'] }})</li>
                        @endforeach
                    </ul>
                </div>
            @endif
        </div>
    @endif

    <!-- Modul Khusus: Tarik Sinkronisasi Data CEISA ke Sistem Genie -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 mb-4 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-[#0284c7]" aria-hidden="true"></span>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white tracking-normal">
                        Tarik &amp; Sinkronkan Data dari CEISA 4.0 ke Sistem Genie
                    </h2>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Masukkan 26-digit Nomor Aju (PIB BC 2.0 atau PEB BC 3.0) untuk menarik status pabean, jalur pengawasan, kode billing MPN G3, nomor pendaftaran, dan respon resmi SPPB/NPE ke database Genie.
                </p>
            </div>
            <div class="text-right shrink-0">
                <span class="text-[11px] px-2.5 py-1 rounded-full font-semibold bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] border border-sky-200 dark:border-sky-800">
                    Auto-Generate Proyek Pengapalan Aktif
                </span>
            </div>
        </div>

        @canany(['ceisa.config', 'setting.manage'])
        <form action="{{ route('config.sync-document') }}" method="POST" class="space-y-4">
            @csrf
            <div class="grid grid-cols-1 md:grid-cols-12 gap-3 items-end">
                <div class="md:col-span-8">
                    <label for="config_sync_nomor_aju" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Nomor Pengajuan Pabean (Nomor Aju CEISA) *
                    </label>
                    <div class="relative">
                        <input id="config_sync_nomor_aju" type="text" name="nomor_aju" required placeholder="Contoh: 040300-012345-20261112-000001 atau 04030001234520261112000001"
                               class="w-full min-h-[44px] sm:min-h-[40px] pl-9 pr-4 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-slate-50/50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:border-[#0284c7]">
                        <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
                    </div>
                </div>

                <div class="md:col-span-4 flex items-center gap-3">
                    <button type="submit" class="w-full btn-apple-filled min-h-[44px] sm:min-h-[40px] text-xs font-semibold flex items-center justify-center gap-2 cursor-pointer">
                        <i data-lucide="cloud-download" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Tarik Data dari CEISA</span>
                    </button>
                </div>
            </div>

            <div class="flex items-center gap-2 pt-1 text-xs text-slate-600 dark:text-slate-400">
                <input type="checkbox" name="auto_create_shipment" id="auto_create_shipment" value="1" checked class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                <label for="auto_create_shipment" class="cursor-pointer">
                    Buka otomatis Proyek Pengapalan (Shipment) di Genie jika dokumen belum terdaftar di sistem.
                </label>
            </div>
        </form>
        @else
        <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] text-xs text-slate-500 dark:text-slate-400">
            Mode Baca: Penarikan dokumen CEISA 4.0 langsung memerlukan izin <code class="font-mono">setting.manage</code>.
        </div>
        @endcanany
    </div>

    <!-- Unified Seamless Metric Strip -->
    @php
        $totalHs = (int) ($hsStats['total_hs_codes'] ?? 0);
        $totalLartas = (int) ($hsStats['total_lartas_codes'] ?? 0);
        $totalUnverified = (int) ($hsStats['total_unverified_codes'] ?? 0);
        $totalCeisaSynced = (int) ($hsStats['total_ceisa_tariff_synced'] ?? 0);
        $ceisaSyncedPct = $totalHs > 0 ? round(($totalCeisaSynced / $totalHs) * 100, 1) : 0;
        $totalVerifiedInsw = (int) ($hsStats['total_verified_insw_codes'] ?? 0);
        $totalLegacyBtki = (int) ($hsStats['total_legacy_btki_codes'] ?? 0);
        $totalRegs = (int) ($hsStats['total_regulations'] ?? 0);
    @endphp
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Pos Tarif Database</span>
                <i data-lucide="database" class="w-4 h-4 text-[#0284c7] dark:text-[#38bdf8]" aria-hidden="true"></i>
            </div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ number_format($totalHs) }}</div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 block">{{ number_format($totalCeisaSynced) }} ({{ $ceisaSyncedPct }}%) tarif CEISA live</span>
        </div>

        <div class="p-4 sm:p-5">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Komoditas Lartas</span>
                <i data-lucide="alert-triangle" class="w-4 h-4 {{ $totalLartas > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500' }}" aria-hidden="true"></i>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums {{ $totalLartas > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500' }}">{{ number_format($totalLartas) }}</div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 block">Wajib dokumen izin ({{ number_format($totalUnverified) }} cek Lartas INSW)</span>
        </div>

        <div class="p-4 sm:p-5">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Aturan Regulasi</span>
                <i data-lucide="file-check" class="w-4 h-4 {{ $totalRegs > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-slate-500' }}" aria-hidden="true"></i>
            </div>
            <div class="text-2xl font-bold font-mono tabular-nums {{ $totalRegs > 0 ? 'text-indigo-600 dark:text-indigo-400' : 'text-slate-400 dark:text-slate-500' }}">{{ number_format($totalRegs) }}</div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 block">Pemetaan izin pabean</span>
        </div>

        <div class="p-4 sm:p-5">
            <div class="flex items-center justify-between mb-1.5">
                <span class="text-xs font-semibold text-slate-500 dark:text-slate-400">Status Sinkronisasi</span>
                <i data-lucide="shield-check" class="w-4 h-4 text-emerald-600 dark:text-emerald-400" aria-hidden="true"></i>
            </div>
            <div class="text-sm font-bold text-emerald-700 dark:text-emerald-400">Terhubung &amp; Sinkron</div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 block">
                {{ $hsStats['latest_synced'] ? \Carbon\Carbon::parse($hsStats['latest_synced'])->diffForHumans() : 'Siap Sinkronisasi' }}
            </span>
        </div>
    </div>

    <div x-data="{ verifyHs: null, showInswJsonModal: false }" class="space-y-6">
    <!-- Quick HS Lookup Tool & Search Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-4 pb-4 mb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Simulator Tarif &amp; Lartas Pos HS</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Ketik 8-digit Pos Tarif untuk menguji query database lokal dan verifikasi API DJBC.</p>
            </div>
            @canany(['ceisa.config', 'setting.manage'])
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                <form action="{{ route('config.test-hs') }}" method="POST" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2">
                    @csrf
                    <input type="text" name="test_hs" aria-label="Masukkan 8 digit Pos Tarif HS Code" placeholder="Contoh: 8431.49.90 / 84713020" required class="min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-mono focus:ring-2 focus:ring-[#0284c7] focus:outline-none w-full sm:w-56">
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                        Cek Tarif &amp; Lartas
                    </button>
                </form>
                <button type="button" @click="showInswJsonModal = true" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] cursor-pointer" title="Paste respons JSON detail-komoditas dari api.insw.go.id untuk memperbarui tarif &amp; Lartas secara instan">
                    <i data-lucide="braces" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Impor JSON INSW</span>
                </button>
            </div>
            @endcanany
        </div>

        <!-- Filter Search Table & Impor Excel/CSV/JSON Tarif HS -->
        <div class="flex flex-col xl:flex-row xl:items-center justify-between gap-3 pt-1">
            <form method="GET" action="{{ route('config.index') }}" class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2 flex-1">
                <div class="flex-1 w-full sm:w-auto relative">
                    <i data-lucide="search" class="w-4 h-4 text-slate-400 absolute left-3.5 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
                    <input type="text" name="search_hs" value="{{ $searchHs }}" aria-label="Cari Pos Tarif, Nama Barang, atau Deskripsi" placeholder="Cari Pos Tarif, Nama Barang, Bab, atau Deskripsi..." class="w-full min-h-[44px] sm:min-h-[38px] pl-10 pr-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none bg-slate-50/50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div class="flex flex-wrap items-center gap-2 w-full sm:w-auto">
                    <select name="lartas_filter" aria-label="Filter status Lartas" onchange="this.form.submit()" class="min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 text-xs text-slate-700 dark:text-slate-200 bg-white dark:bg-[#2C2C2E] focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                        <option value="">Semua Status Lartas</option>
                        <option value="lartas" {{ $lartasFilter === 'lartas' ? 'selected' : '' }}>Hanya Lartas</option>
                        <option value="non_lartas" {{ $lartasFilter === 'non_lartas' ? 'selected' : '' }}>Hanya Bebas Lartas (Terverifikasi)</option>
                        <option value="unverified" {{ $lartasFilter === 'unverified' ? 'selected' : '' }}>Belum Terverifikasi INSW/CEISA</option>
                        <option value="needs_reverify" {{ $lartasFilter === 'needs_reverify' ? 'selected' : '' }}>Perlu Verifikasi Ulang (BTKI 2022 + Placeholder)</option>
                        <option value="verified_insw" {{ $lartasFilter === 'verified_insw' ? 'selected' : '' }}>Terverifikasi INSW INTR 2026</option>
                    </select>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                        Filter
                    </button>
                    @if($searchHs || $lartasFilter)
                        <a href="{{ route('config.index') }}" class="btn-apple-gray min-h-[44px] sm:min-h-[38px]">
                            Reset
                        </a>
                    @endif
                </div>
            </form>

            @canany(['ceisa.config', 'setting.manage'])
            <form action="{{ route('config.import-hs-tariffs') }}" method="POST" enctype="multipart/form-data" class="flex flex-wrap items-center gap-2 pt-2 xl:pt-0 xl:pl-3 xl:border-l border-black/[0.06] dark:border-white/[0.08]">
                @csrf
                <input type="file" name="hs_file" aria-label="Unggah berkas Excel, CSV, atau JSON INSW tarif HS" accept=".xlsx,.xls,.csv,.json" required class="text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-sky-50 file:text-sky-700 hover:file:bg-sky-100 dark:file:bg-sky-950/60 dark:file:text-sky-300 max-w-[230px]">
                <button type="submit" class="btn-apple-gray min-h-[44px] sm:min-h-[38px] cursor-pointer" title="Unggah Excel/CSV BTKI atau JSON detail-komoditas dari INSW INTR">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0" aria-hidden="true"></i>
                    <span>Impor Tarif / JSON</span>
                </button>
            </form>
            @endcanany
        </div>
    </div>

    <!-- Audit Verifikasi Banner -->
    <div class="rounded-2xl p-4 bg-sky-50/70 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-800/50 flex flex-col lg:flex-row lg:items-center justify-between gap-3 text-xs">
        <div class="space-y-1 text-slate-700 dark:text-slate-200">
            <div class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                <i data-lucide="info" class="w-4 h-4 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                <span>Status Audit Verifikasi INSW INTR &amp; CEISA 4.0</span>
            </div>
            <p class="leading-relaxed">
                <span class="font-semibold text-[#0284c7] dark:text-[#38bdf8]">{{ number_format($totalCeisaSynced) }} ({{ $ceisaSyncedPct }}%)</span> tarif BM/PPN/PPh tersinkron live CEISA 4.0 / INSW &bull;
                <span class="font-semibold text-emerald-700 dark:text-emerald-300">{{ number_format($totalVerifiedInsw) }}</span> terverifikasi penuh INSW INTR 2026 (Tarif + Lartas) &bull;
                <span class="font-semibold text-slate-700 dark:text-slate-300">{{ number_format($totalUnverified) }}</span> belum verifikasi status Lartas INSW INTR.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="https://insw.go.id/intr" target="_blank" rel="noopener" class="btn-apple-gray min-h-[36px] text-[11px]">
                <span>Buka Portal INSW INTR</span>
                <i data-lucide="external-link" class="w-3 h-3" aria-hidden="true"></i>
            </a>
        </div>
    </div>

    <!-- Master HS Code Database Table -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
            <div>
                <h2 class="font-bold text-sm text-slate-900 dark:text-white">Database Master Pos Tarif BTKI 2022</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">Menampilkan {{ $hsCodes->total() }} Pos Tarif resmi Bea Cukai dengan tarif pungutan dan regulasi dokumen</p>
            </div>
            <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 tabular-nums">
                Halaman {{ $hsCodes->currentPage() }} dari {{ $hsCodes->lastPage() }}
            </span>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50/80 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-bold border-b border-slate-100 dark:border-white/10 text-[11px] tracking-normal">
                    <tr>
                        <th class="py-3 px-4">Pos Tarif (HS Code)</th>
                        <th class="py-3 px-4">Uraian Barang (BTKI 2022)</th>
                        <th class="py-3 px-3 text-center">BM (%)</th>
                        <th class="py-3 px-3 text-center">PPN (%)</th>
                        <th class="py-3 px-3 text-center">PPh (%)</th>
                        <th class="py-3 px-3 text-center">BK (%)</th>
                        <th class="py-3 px-3 text-center">Satuan</th>
                        <th class="py-3 px-4">Status & Izin Lartas</th>
                        <th class="py-3 px-4">Sumber Data</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5 font-sans">
                    @forelse($hsCodes as $hs)
                        @php
                            $src = $hs->source ?? 'DJBC_BTKI_2022';
                            $srcClass = match ($src) {
                                'INSW_INTR_VERIFIED', 'INSW_CEISA_IMPORT' => 'bg-emerald-50 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800',
                                'CEISA_OPENAPI' => 'bg-sky-50 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 border border-sky-200 dark:border-sky-800',
                                'DJBC_BTKI_2022' => 'bg-amber-50 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800',
                                default => 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-400',
                            };
                            $cleanHsForUrl = str_replace(['.', ' ', '-'], '', (string) $hs->code);
                        @endphp
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono font-bold text-slate-900 dark:text-white whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-800 dark:text-slate-200 border border-slate-200 dark:border-white/10 text-xs">{{ $hs->code }}</span>
                            </td>
                            <td class="py-3.5 px-4 text-slate-800 dark:text-slate-200 font-medium max-w-md">
                                <p class="line-clamp-2 leading-relaxed" title="{{ $hs->description }}">{{ $hs->description }}</p>
                                @if($hs->btki)
                                    <span class="text-[11px] text-slate-400 dark:text-slate-500 block mt-0.5 font-mono">{{ $hs->btki }}</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono font-bold tabular-nums {{ $hs->duty_bm === null ? 'text-slate-400 dark:text-slate-500 font-normal' : ($hs->duty_bm > 0 ? 'text-amber-700 dark:text-amber-400' : 'text-emerald-600 dark:text-emerald-400') }}">
                                {{ $hs->duty_bm === null ? 'N/A' : ((float) $hs->duty_bm . '%') }}
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono font-semibold text-slate-700 dark:text-slate-300 tabular-nums">
                                {{ (float) $hs->duty_ppn }}%
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono font-semibold text-slate-700 dark:text-slate-300 tabular-nums">
                                {{ (float) $hs->duty_pph }}%
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono font-semibold tabular-nums {{ $hs->duty_bk > 0 ? 'text-rose-600 dark:text-rose-400 font-bold' : 'text-slate-400 dark:text-slate-500' }}">
                                {{ (float) $hs->duty_bk }}%
                            </td>
                            <td class="py-3.5 px-3 text-center font-mono text-slate-600 dark:text-slate-300 font-bold">
                                {{ $hs->satuan ?? 'PCE' }}
                            </td>
                            <td class="py-3.5 px-4 max-w-xs">
                                @if($hs->has_lartas)
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-50 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800 mb-1">
                                        LARTAS
                                    </span>
                                    <p class="text-[11px] text-amber-900 dark:text-amber-200 leading-tight">{{ $hs->lartas_desc }}</p>
                                @elseif(!empty($hs->lartas_desc))
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800 mb-1">
                                        BEBAS LARTAS
                                    </span>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-tight">{{ $hs->lartas_desc }}</p>
                                @elseif($src === 'CEISA_OPENAPI')
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-sky-300 border border-sky-200 dark:border-sky-800 mb-1">
                                        LARTAS: CEK INSW
                                    </span>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-tight">Tarif CEISA sudah sinkron; verifikasi Lartas di INSW INTR</p>
                                @else
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 border border-slate-200 dark:border-white/15 mb-1">
                                        BELUM VERIFIKASI
                                    </span>
                                    <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-tight">Belum sinkron CEISA / INSW INTR</p>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 whitespace-nowrap text-[11px]">
                                <span class="px-2 py-0.5 rounded font-mono font-semibold {{ $srcClass }}">
                                    {{ $src }}
                                </span>
                                @if($src === 'DJBC_BTKI_2022')
                                    <span class="block text-[10px] text-amber-700 dark:text-amber-400 mt-0.5">Kurasi 2022 (cek ulang)</span>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    <a href="https://insw.go.id/intr?keyword={{ $cleanHsForUrl }}" target="_blank" rel="noopener" class="px-2 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 text-[11px] font-semibold" title="Lihat detail resmi di INSW INTR">
                                        INSW
                                    </a>
                                    <button type="button" @click="verifyHs = {{ Js::from([
                                        'id' => $hs->id,
                                        'code' => $hs->code,
                                        'description' => $hs->description,
                                        'duty_bm' => $hs->duty_bm ?? 0,
                                        'duty_ppn' => $hs->duty_ppn ?? 12,
                                        'duty_pph' => $hs->duty_pph ?? 2.5,
                                        'duty_bk' => $hs->duty_bk ?? 0,
                                        'satuan' => $hs->satuan ?? 'PCE',
                                        'has_lartas' => (bool) $hs->has_lartas,
                                        'lartas_desc' => $hs->lartas_desc ?? '',
                                    ]) }}" class="px-2.5 py-1 rounded-lg bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/60 dark:hover:bg-sky-900/60 text-[#0284c7] dark:text-[#38bdf8] border border-sky-200 dark:border-sky-800 text-[11px] font-semibold cursor-pointer">
                                        Verifikasi
                                    </button>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="10" class="py-12 text-center text-slate-400 dark:text-slate-500">
                                <p class="text-sm font-semibold">Tidak ada Pos Tarif yang cocok dengan pencarian.</p>
                                <p class="text-xs mt-1">Gunakan tombol "Sinkronkan Master BTKI 2022" untuk memuat data resmi Bea Cukai.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($hsCodes->hasPages())
            <div class="p-4 border-t border-slate-100 dark:border-white/10 bg-slate-50/50 dark:bg-white/[0.02]">
                {{ $hsCodes->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Paste JSON INSW INTR -->
    <div x-show="showInswJsonModal" x-cloak @keydown.escape.window="showInswJsonModal = false" role="dialog" aria-modal="true" aria-label="Impor JSON INSW INTR" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showInswJsonModal = false"></div>
        <div class="relative z-10 w-full max-w-2xl max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 space-y-4 shadow-2xl">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Impor JSON Resmi INSW INTR (`detail-komoditas`)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tempel 1 objek atau array JSON dari `api.insw.go.id/api/cms/detail-komoditas?hsCode=...` untuk menyinkronkan BM, PPN, PPh, BK, status Lartas, dan regulasi izin.</p>
                </div>
                <button type="button" @click="showInswJsonModal = false" aria-label="Tutup Modal" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>
            <form action="{{ route('config.import-insw-json') }}" method="POST" class="space-y-3">
                @csrf
                <textarea name="insw_json" rows="10" required placeholder='{"code":"01","message":"Sukses","data":{"uraianBarang":...,"informasiTarif":...}}' class="w-full p-3 rounded-xl border border-slate-300 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
                <div class="flex justify-end gap-2">
                    <button type="button" @click="showInswJsonModal = false" class="btn-apple-gray min-h-[38px] cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled min-h-[38px] cursor-pointer">Proses &amp; Sinkronkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Verifikasi / Edit HS Code -->
    <template x-if="verifyHs">
        <div @keydown.escape.window="verifyHs = null" role="dialog" aria-modal="true" aria-label="Verifikasi Pos Tarif HS Code" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="verifyHs = null"></div>
            <div class="relative z-10 w-full max-w-xl max-h-[94vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div>
                        <h3 class="text-sm font-semibold text-slate-900 dark:text-white">Verifikasi Pos Tarif <span class="font-mono text-[#0284c7]" x-text="verifyHs.code"></span></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-1" x-text="verifyHs.description"></p>
                    </div>
                    <button type="button" @click="verifyHs = null" aria-label="Tutup Modal Verifikasi" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form :action="'/config/hs-codes/' + verifyHs.id + '/verify'" method="POST" class="space-y-3">
                    @csrf
                    @method('PUT')
                    <div class="grid grid-cols-2 sm:grid-cols-5 gap-2">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">BM (%)</label>
                            <input type="number" step="0.01" name="duty_bm" x-model="verifyHs.duty_bm" required class="input-apple !h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">PPN (%)</label>
                            <input type="number" step="0.01" name="duty_ppn" x-model="verifyHs.duty_ppn" required class="input-apple !h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">PPh (%)</label>
                            <input type="number" step="0.01" name="duty_pph" x-model="verifyHs.duty_pph" required class="input-apple !h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">BK (%)</label>
                            <input type="number" step="0.01" name="duty_bk" x-model="verifyHs.duty_bk" class="input-apple !h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Satuan</label>
                            <input type="text" name="satuan" x-model="verifyHs.satuan" required class="input-apple !h-9 !text-xs w-full font-mono uppercase">
                        </div>
                    </div>
                    <div class="flex items-center gap-2 pt-1">
                        <input id="verify_has_lartas" type="checkbox" name="has_lartas" value="1" x-model="verifyHs.has_lartas" class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                        <label for="verify_has_lartas" class="text-xs font-semibold text-slate-800 dark:text-slate-200 cursor-pointer">Terkena Lartas (Wajib Izin Impor/Ekspor K/L)</label>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan &amp; Regulasi Lartas (INSW INTR)</label>
                        <textarea name="lartas_desc" rows="2" x-model="verifyHs.lartas_desc" placeholder="Kosongkan untuk mengisi label default sesuai status centang di atas" class="w-full p-2.5 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
                    </div>
                    <div class="pt-2 border-t border-slate-100 dark:border-white/10">
                        <label class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Atau Paste Langsung JSON `detail-komoditas` INSW (Opsional — menimpa field di atas)</label>
                        <textarea name="insw_json" rows="3" placeholder="Tempel JSON respons api.insw.go.id/api/cms/detail-komoditas?hsCode=... jika tersedia" class="w-full p-2.5 rounded-xl border border-slate-300 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="verifyHs = null" class="btn-apple-gray min-h-[38px] cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled min-h-[38px] cursor-pointer">Simpan Verifikasi</button>
                    </div>
                </form>
            </div>
        </div>
    </template>
    </div>

    <!-- Grid Detail Gateway & Petunjuk Integrasi -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-6">
        <!-- Profil Perusahaan & Kredensial (1 col) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] space-y-6">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white pb-2 border-b border-slate-100 dark:border-white/10 mb-3">Profil Entitas Terdaftar DJBC</h2>
                <div class="space-y-2.5 text-xs">
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium">Nama Perusahaan</span>
                        <span class="font-bold text-slate-800 dark:text-white">{{ $config['company']['name'] }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium">NIB (Nomor Induk Berusaha)</span>
                        <span class="font-mono font-bold text-slate-800 dark:text-white tabular-nums">{{ $config['company']['nib'] }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium">NPWP 15/16 Digit</span>
                        <span class="font-mono font-bold text-slate-800 dark:text-white tabular-nums">{{ $config['company']['npwp'] }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium">ID Unik Perusahaan (Nomor Aju)</span>
                        <span class="font-mono font-bold text-[#0284c7]">{{ $config['company']['id_perusahaan'] }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium">Kantor Pabean Default</span>
                        <span class="font-bold text-slate-800 dark:text-white">{{ $config['company']['default_kode_kantor'] }} - {{ $config['kantor_pabean'][$config['company']['default_kode_kantor']] ?? '' }}</span>
                    </div>
                </div>
            </div>

            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white pb-2 border-b border-slate-100 dark:border-white/10 mb-3">Parameter Gateway CEISA 4.0</h2>
                <div class="space-y-2.5 text-xs font-mono">
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">Mode Lingkungan</span>
                        <span class="inline-block px-2 py-0.5 rounded text-[11px] font-bold {{ $config['api']['mock_mode'] ? 'bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300' }}">
                            {{ $config['api']['mock_mode'] ? 'SANDBOX / SIMULASI' : 'LIVE GATEWAY DJBC' }}
                        </span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">Base URL Gateway</span>
                        <span class="text-slate-700 dark:text-slate-300 truncate block">{{ $config['api']['base_url'] }}</span>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">Application ID</span>
                        <span class="text-slate-700 dark:text-slate-300 font-bold block truncate">{{ $config['api']['application_id'] ?: '-' }}</span>
                    </div>
                    @canany(['ceisa.config', 'setting.manage'])
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">API Key Header</span>
                        <span class="text-slate-500 dark:text-slate-400 truncate block">beacukai-api-key: {{ !empty($ceisaSecretStatus['api_key']) ? '•••••••• (Tersimpan aman)' : 'Belum dikonfigurasi' }}</span>
                    </div>
                    @if(!empty($config['api']['whatsapp_no']))
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">WhatsApp Alert H2H</span>
                        <span class="text-emerald-600 dark:text-emerald-400 font-bold">{{ $config['api']['whatsapp_no'] }}</span>
                    </div>
                    @endif
                    @php
                        $hasWebhookSecret = !empty($ceisaSecretStatus['webhook_secret']);
                        $callbackBaseUrl = url('/api/v1/ceisa/webhook');
                        $callbackDisplayUrl = $hasWebhookSecret ? $callbackBaseUrl . '?token=<WEBHOOK_SECRET>' : $callbackBaseUrl;
                    @endphp
                    <div class="pt-2 border-t border-slate-100 dark:border-white/10">
                        <span class="text-slate-400 dark:text-slate-500 block font-medium font-sans">Webhook URL Callback DJBC (Didaftarkan ke CEISA)</span>
                        <div class="flex items-center space-x-2 mt-1" x-data="{ copied: false }">
                            <span class="text-[#0284c7] font-bold select-all break-all text-[11px] bg-sky-50 dark:bg-sky-950/40 p-2 rounded-lg border border-sky-200 dark:border-sky-800/50 flex-1">
                                {{ $callbackDisplayUrl }}
                            </span>
                            <button type="button" @click="navigator.clipboard.writeText('{{ $callbackBaseUrl }}'); copied = true; setTimeout(() => copied = false, 2000)" 
                                    class="px-2.5 py-1.5 rounded-lg bg-sky-100 dark:bg-sky-900/40 hover:bg-sky-200 text-[#0284c7] text-[11px] font-bold font-sans cursor-pointer shrink-0 transition">
                                <span x-text="copied ? '✓ Tersalin' : 'Salin Base URL'">Salin Base URL</span>
                            </button>
                        </div>
                        <p class="text-[11px] text-slate-400 mt-1 font-sans">Gunakan tautan di atas untuk didaftarkan pada Portal Pengguna Jasa CEISA 4.0 DJBC menu Konfigurasi Webhook Callback{{ $hasWebhookSecret ? ' (sertakan header/token rahasia).' : '.' }}</p>
                    </div>
                    @else
                    <div class="pt-2 border-t border-slate-100 dark:border-white/10 text-[11px] text-slate-400 font-sans">
                        Kredensial API Key &amp; Webhook Secret disembunyikan (khusus izin <code class="font-mono">setting.manage</code>).
                    </div>
                    @endcanany
                </div>
            </div>
        </div>

        <!-- Panduan REST API H2H untuk ERP Eksternal (2 cols) -->
        <div class="lg:col-span-2 bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-1">Panduan Integrasi REST API H2H (Server-to-Server)</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mb-4">
                Sistem eksternal (ERP, WMS, atau In-House System) dan Bea Cukai DJBC berkomunikasi secara dua arah melalui endpoint resmi <strong>GENIE CEISA 4.0</strong>:
            </p>

            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] border border-black/[0.06] dark:border-white/[0.08] rounded-xl text-xs font-mono overflow-hidden">
                <!-- Endpoint 0: Webhook Listener DJBC -->
                <div class="p-3.5 bg-purple-50/40 dark:bg-purple-950/20">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="font-bold text-purple-700 dark:text-purple-300">POST</span>
                        <span class="font-bold text-slate-900 dark:text-white">/api/v1/ceisa/webhook</span>
                        <span class="text-[11px] font-sans font-semibold text-purple-700 dark:text-purple-300">&bull; Callback DJBC</span>
                    </div>
                    <p class="text-slate-600 dark:text-slate-400 font-sans text-[11px]">Menerima notifikasi push real-time dari Bea Cukai saat SPPB terbit, NPE terbit, penjaluran (Merah/Kuning/Hijau), atau kode billing MPN G3 siap disetor.</p>
                </div>

                <!-- Endpoint 1: Tarif HS -->
                <div class="p-3.5">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="font-bold text-[#0284c7] dark:text-[#38bdf8]">GET</span>
                        <span class="font-bold text-slate-900 dark:text-white">/api/v1/ceisa/tarif-hs/{hsCode}</span>
                    </div>
                    <p class="text-slate-600 dark:text-slate-400 font-sans text-[11px]">Dapatkan rincian tarif Bea Masuk, PPN 11%, PPh 2.5%, Satuan, dan regulasi Lartas berdasarkan kode pos tarif 8-digit.</p>
                </div>

                <!-- Endpoint 2: Submit Dokumen Impor BC 2.0 -->
                <div class="p-3.5">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="font-bold text-emerald-700 dark:text-emerald-400">POST</span>
                        <span class="font-bold text-slate-900 dark:text-white">/api/v1/ceisa/bc-20/submit</span>
                    </div>
                    <p class="text-slate-600 dark:text-slate-400 font-sans text-[11px]">Submit dokumen Impor BC 2.0 (PIB), auto-generate 26-digit Nomor Aju, dan teruskan ke CEISA 4.0.</p>
                </div>

                <!-- Endpoint 2B: Submit Dokumen Ekspor BC 3.0 -->
                <div class="p-3.5">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="font-bold text-emerald-700 dark:text-emerald-400">POST</span>
                        <span class="font-bold text-slate-900 dark:text-white">/api/v1/ceisa/bc-30/submit</span>
                    </div>
                    <p class="text-slate-600 dark:text-slate-400 font-sans text-[11px]">Submit dokumen Ekspor BC 3.0 (PEB), auto-generate Nomor Aju, dan teruskan ke CEISA 4.0.</p>
                </div>

                <!-- Endpoint 3: Status & Respon -->
                <div class="p-3.5">
                    <div class="flex flex-wrap items-center gap-2 mb-1">
                        <span class="font-bold text-[#0284c7] dark:text-[#38bdf8]">GET</span>
                        <span class="font-bold text-slate-900 dark:text-white">/api/v1/ceisa/dokumen/{nomorAju}/status</span>
                    </div>
                    <p class="text-slate-600 dark:text-slate-400 font-sans text-[11px]">Tarik status terkini dan respon resmi (Billing MPN G3 / SPPB / NPE) berdasarkan Nomor Aju.</p>
                </div>
            </div>
        </div>
    </div>

    <!-- Complete Audit Trail Table -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="font-bold text-sm text-slate-900 dark:text-white">Jejak Audit Komunikasi API CEISA 4.0</h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Catatan seluruh request dan response HTTP ke gateway Bea Cukai</p>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-100 dark:border-white/10">
                    <tr>
                        <th class="py-3 px-4">Waktu</th>
                        <th class="py-3 px-4">Nomor Aju</th>
                        <th class="py-3 px-4">Method &amp; Endpoint</th>
                        <th class="py-3 px-4">Status Code</th>
                        <th class="py-3 px-4">Durasi</th>
                        <th class="py-3 px-4">Hasil</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($logs as $log)
                        <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="py-3 px-4 font-mono font-semibold text-slate-800 dark:text-white tabular-nums">
                                {{ $log->nomor_aju ?? '-' }}
                            </td>
                            <td class="py-3 px-4 font-mono">
                                <span class="font-bold text-[11px] {{ $log->method === 'POST' ? 'text-emerald-700 dark:text-emerald-400' : 'text-sky-700 dark:text-sky-400' }}">
                                    {{ $log->method }}
                                </span>
                                <span class="text-slate-700 dark:text-slate-300 ml-1">{{ $log->endpoint }}</span>
                            </td>
                            <td class="py-3 px-4 font-mono font-bold tabular-nums {{ $log->status_code === 200 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                {{ $log->status_code }}
                            </td>
                            <td class="py-3 px-4 font-mono text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->duration_ms }} ms</td>
                            <td class="py-3 px-4">
                                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $log->is_success ? 'bg-emerald-50 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-rose-50 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300 border border-rose-200 dark:border-rose-800' }}">
                                    {{ $log->is_success ? 'SUCCESS' : 'FAILED' }}
                                </span>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400 dark:text-slate-500">
                                Belum ada log transaksi pabean tercatat.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($logs->hasPages())
            <div class="p-4 border-t border-slate-100 dark:border-white/10">
                {{ $logs->links() }}
            </div>
        @endif
    </div>

    @canany(['ceisa.config', 'setting.manage'])
    <!-- FORM SETTING API GATEWAY CEISA 4.0 & PROFIL ENTITAS DJBC -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]" id="api-setting-form">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6 pb-4 border-b border-slate-100 dark:border-white/10">
            <div>
                <div class="flex items-center space-x-2">
                    <span class="w-2.5 h-2.5 rounded-full {{ ($config['api']['mock_mode'] ?? true) ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                    <h2 class="text-base font-bold text-slate-900 dark:text-white">Form Pengaturan API Gateway CEISA 4.0</h2>
                </div>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Konfigurasi kredensial API Bea Cukai, Base URL, dan profil entitas PPJK / Importir yang tersimpan persisten di basis data.</p>
            </div>
            <div class="flex items-center gap-2">
                <span class="text-xs font-mono font-bold px-3 py-1 rounded-full {{ ($config['api']['mock_mode'] ?? true) ? 'bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300' }}">
                    {{ ($config['api']['mock_mode'] ?? true) ? 'MODE: SANDBOX / SIMULASI' : 'MODE: LIVE PRODUCTION' }}
                </span>
            </div>
        </div>

        <form action="{{ route('config.save-settings') }}" method="POST" class="space-y-6">
            @csrf

            <!-- Mode Lingkungan -->
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10" x-data="{ mode: '{{ $config['api']['mock_mode'] ? 'sandbox' : 'production' }}' }">
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 tracking-normal mb-2">Mode Operasional Gateway</label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 text-xs">
                    <label class="p-3.5 rounded-xl border-2 transition-colors flex items-start space-x-3 cursor-pointer"
                           :class="mode === 'sandbox' ? 'border-amber-500 bg-white dark:bg-[#1C1C1E]' : 'border-slate-200 dark:border-white/10 opacity-70'">
                        <input type="radio" name="ceisa_mode" value="sandbox" x-model="mode" class="mt-0.5 text-amber-600 focus:ring-amber-500">
                        <div>
                            <span class="font-bold text-amber-700 dark:text-amber-400 block">Mode Sandbox / Uji Coba</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5">Uji kirim dan validasi skema tanpa memotong kuota dan tanpa mengirim data riil ke server DJBC.</span>
                        </div>
                    </label>

                    <label class="p-3.5 rounded-xl border-2 transition-colors flex items-start space-x-3 cursor-pointer"
                           :class="mode === 'production' ? 'border-emerald-500 bg-white dark:bg-[#1C1C1E]' : 'border-slate-200 dark:border-white/10 opacity-70'">
                        <input type="radio" name="ceisa_mode" value="production" x-model="mode" class="mt-0.5 text-emerald-600 focus:ring-emerald-500">
                        <div>
                            <span class="font-bold text-emerald-700 dark:text-emerald-400 block">Mode Live Production</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5">Koneksi riil ke Gateway CEISA 4.0 DJBC untuk pengajuan dokumen kepabeanan resmi.</span>
                        </div>
                    </label>
                </div>

                <label class="mt-3 p-3 rounded-xl border border-sky-200 dark:border-sky-800/50 bg-sky-50/70 dark:bg-sky-950/30 flex items-start space-x-3 cursor-pointer text-xs">
                    <input type="checkbox" name="ceisa_read_only" value="1"
                           {{ old('ceisa_read_only', $config['api']['read_only'] ?? true) ? 'checked' : '' }}
                           class="mt-0.5 w-4 h-4 text-[#0284c7] rounded border-slate-300 focus:ring-[#0284c7]">
                    <div>
                        <span class="font-bold text-slate-900 dark:text-white block">Mode Tarik Data Saja (Read-Only - Jangan Kirim ke CEISA)</span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 block mt-0.5">Memblokir pengiriman dokumen (POST /document) dan hanya mengizinkan tarik data (GET) dari CEISA.</span>
                    </div>
                </label>
            </div>

            <!-- Endpoint & Kredensial API -->
            <div>
                <h3 class="text-xs font-bold text-slate-800 dark:text-white tracking-normal mb-3">Endpoint & Kredensial Otentikasi CEISA 4.0</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4 text-xs">
                    <div>
                        <label for="cfg_ceisa_base_url" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Base URL Gateway DJBC *</label>
                        <input id="cfg_ceisa_base_url" type="url" name="ceisa_base_url" value="{{ old('ceisa_base_url', $config['api']['base_url']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_auth_url" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Auth Login URL DJBC *</label>
                        <input id="cfg_ceisa_auth_url" type="url" name="ceisa_auth_url" value="{{ old('ceisa_auth_url', $config['api']['auth_url']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_refresh_token_url" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Refresh Token URL</label>
                        <input id="cfg_ceisa_refresh_token_url" type="url" name="ceisa_refresh_token_url" value="{{ old('ceisa_refresh_token_url', $config['api']['refresh_token_url']) }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_username" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Username Akun Portal Pengguna Jasa *</label>
                        <input id="cfg_ceisa_username" type="text" name="ceisa_username" value="{{ old('ceisa_username', $config['api']['username']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_password" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Password Akun (Kosongkan jika tidak diubah)</label>
                        <input id="cfg_ceisa_password" type="password" name="ceisa_password" placeholder="••••••••••••"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_api_key" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Header API Key (beacukai-api-key)</label>
                        <input id="cfg_ceisa_api_key" type="password" name="ceisa_api_key" value="" autocomplete="new-password"
                               placeholder="{{ !empty($ceisaSecretStatus['api_key']) ? '•••••••• (Tersimpan - kosongkan jika tidak diubah)' : 'Masukkan API Key CEISA' }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_application_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Application ID DJBC</label>
                        <input id="cfg_ceisa_application_id" type="text" name="ceisa_application_id" value="{{ old('ceisa_application_id', $config['api']['application_id']) }}" placeholder="Contoh: CEISA40-AGUNGTRANS-01"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_ceisa_whatsapp_no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp Notifikasi Status Pabean</label>
                        <input id="cfg_ceisa_whatsapp_no" type="text" name="ceisa_whatsapp_no" value="{{ old('ceisa_whatsapp_no', $config['api']['whatsapp_no']) }}" placeholder="6281234567890"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="cfg_ceisa_webhook_secret" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Token Keamanan Webhook Callback (Opsional)</label>
                        <input id="cfg_ceisa_webhook_secret" type="password" name="ceisa_webhook_secret" value="" autocomplete="new-password"
                               placeholder="{{ !empty($ceisaSecretStatus['webhook_secret']) ? '•••••••• (Tersimpan - kosongkan jika tidak diubah)' : 'Isi secret key baru (dikirim CEISA via X-CEISA-Webhook-Secret / ?token=...)' }}"
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                </div>
            </div>

            <!-- Profil Entitas PPJK / Perusahaan -->
            <div class="pt-4 border-t border-slate-100 dark:border-white/10">
                <h3 class="text-xs font-bold text-slate-800 dark:text-white tracking-normal mb-3">Profil Entitas Perusahaan Pengirim (PPJK / Importir)</h3>
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4 text-xs">
                    <div>
                        <label for="cfg_company_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Perusahaan *</label>
                        <input id="cfg_company_name" type="text" name="company_name" value="{{ old('company_name', $config['company']['name']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label for="cfg_company_nib" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha) *</label>
                        <input id="cfg_company_nib" type="text" name="company_nib" value="{{ old('company_nib', $config['company']['nib']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_company_npwp" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NPWP 15/16 Digit *</label>
                        <input id="cfg_company_npwp" type="text" name="company_npwp" value="{{ old('company_npwp', $config['company']['npwp']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_company_kode_kantor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Kantor Pabean Default *</label>
                        <select id="cfg_company_kode_kantor" name="company_kode_kantor" required class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            @foreach($kantorPabeanList ?? $config['kantor_pabean'] as $kode => $nama)
                                <option value="{{ $kode }}" {{ $config['company']['default_kode_kantor'] === (string) $kode ? 'selected' : '' }}>
                                    {{ $kode }} - {{ $nama }}
                                </option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="cfg_company_id_perusahaan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">ID Unik Perusahaan (6 Digit Nomor Aju) *</label>
                        <input id="cfg_company_id_perusahaan" type="text" name="company_id_perusahaan" value="{{ old('company_id_perusahaan', $config['company']['id_perusahaan']) }}" maxlength="6" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="cfg_company_address" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Kantor Domisili *</label>
                        <input id="cfg_company_address" type="text" name="company_address" value="{{ old('company_address', $config['company']['address']) }}" required
                               class="w-full px-3 py-2 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                </div>
            </div>

            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <div class="text-xs text-slate-500 dark:text-slate-400">Perubahan konfigurasi langsung berlaku secara runtime.</div>
                <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[40px] px-6 font-semibold cursor-pointer">
                    <i data-lucide="save" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Simpan Pengaturan API CEISA</span>
                </button>
            </div>
        </form>
    </div>
    @endcanany

    <!-- Master Referensi Kepabeanan & Logistik -->
    <div id="master-ceisa-references" x-data="{ showAddRefModal: false, editRef: null }" class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Master Tabel Referensi CEISA 4.0 &amp; Operasional</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Kelola Pelabuhan UN/LOCODE, KPPBC, Valuta, Negara, Kemasan, Kontainer, Incoterm, Jalur &amp; Hold Type langsung dari database</p>
            </div>
            @canany(['ceisa.config', 'setting.manage', 'document.edit'])
            <button type="button" @click="showAddRefModal = true" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] !px-3.5 !text-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>Tambah Referensi</span>
            </button>
            @endcanany
        </div>

        <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50/50 dark:bg-white/[0.02]">
            <form method="GET" action="{{ route('config.index') }}" class="flex flex-wrap items-center gap-2">
                <select name="ref_category" aria-label="Filter kategori referensi" class="input-apple !h-10 sm:!h-9 !text-xs w-full sm:w-52" onchange="this.form.submit()">
                    <option value="">Semua Kategori Referensi</option>
                    @foreach($referenceCategories ?? [] as $cat)
                        <option value="{{ $cat }}" {{ ($refCategory ?? '') === $cat ? 'selected' : '' }}>{{ strtoupper(str_replace('_', ' ', $cat)) }}</option>
                    @endforeach
                </select>
                <input type="text" name="ref_search" aria-label="Cari kode atau uraian referensi" value="{{ $refSearch ?? '' }}" placeholder="Cari kode atau uraian referensi..." class="input-apple !h-10 sm:!h-9 !text-xs flex-1 min-w-[200px]">
                <button type="submit" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] !px-3.5 cursor-pointer">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-2.5">Kategori</th>
                        <th class="px-4 py-2.5">Kode</th>
                        <th class="px-4 py-2.5">Nama / Deskripsi</th>
                        <th class="px-4 py-2.5 text-center">Status</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($ceisaReferences ?? [] as $ref)
                    <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02] transition-colors">
                        <td class="px-4 py-2.5 font-mono text-[11px] text-sky-600 dark:text-sky-400">{{ $ref->category }}</td>
                        <td class="px-4 py-2.5 font-mono font-bold text-slate-900 dark:text-white">{{ $ref->code }}</td>
                        <td class="px-4 py-2.5 text-slate-700 dark:text-slate-200">{{ $ref->name }}</td>
                        <td class="px-4 py-2.5 text-center">
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $ref->is_active ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">{{ $ref->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                        </td>
                        <td class="px-4 py-2.5 text-right whitespace-nowrap">
                            @canany(['ceisa.config', 'setting.manage', 'document.edit'])
                            <div class="inline-flex items-center justify-end gap-1.5">
                                <button type="button" @click="editRef = {{ \Illuminate\Support\Js::from(['id'=>$ref->id,'category'=>$ref->category,'code'=>$ref->code,'name'=>$ref->name]) }}" class="btn-apple-gray !h-8 !px-2.5 !text-[11px] cursor-pointer">Edit</button>
                                <x-action-menu size="sm" :width="180" title="Opsi Referensi">
                                    <form action="{{ route('config.references.toggle', $ref->id) }}" method="POST">
                                        @csrf
                                        @method('PATCH')
                                        <button type="submit" class="action-menu-item">
                                            <i data-lucide="{{ $ref->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-sky-600 shrink-0" aria-hidden="true"></i>
                                            <span>{{ $ref->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                        </button>
                                    </form>
                                    <div class="action-menu-divider"></div>
                                    <form action="{{ route('config.references.destroy', $ref->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus referensi {{ $ref->code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="action-menu-item-danger">
                                            <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                            <span>Hapus</span>
                                        </button>
                                    </form>
                                </x-action-menu>
                            </div>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="5" class="px-4 py-6 text-center text-slate-500 dark:text-slate-400">Belum ada referensi CEISA ditemukan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if(isset($ceisaReferences))
        <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">{{ $ceisaReferences->links() }}</div>
        @endif

        <!-- Modal Tambah Referensi -->
        <div x-show="showAddRefModal" x-cloak @keydown.escape.window="showAddRefModal = false" role="dialog" aria-modal="true" aria-label="Tambah Referensi CEISA Baru" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showAddRefModal = false"></div>
            <div class="relative z-10 w-full app-modal-dialog max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 shadow-2xl">
                <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <h3 class="text-sm font-semibold text-black dark:text-white">Tambah Referensi CEISA Baru</h3>
                    <button type="button" @click="showAddRefModal = false" aria-label="Tutup Modal Tambah Referensi" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                    </button>
                </div>
                <form action="{{ route('config.references.store') }}" method="POST" class="space-y-3">@csrf
                    <div>
                        <label for="add_ref_category" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori *</label>
                        <input id="add_ref_category" type="text" name="category" list="ceisa-ref-cat-list" required placeholder="cth: pelabuhan / kantor_pabean" class="input-apple !h-10 sm:!h-9 !text-xs w-full font-mono">
                    </div>
                    <datalist id="ceisa-ref-cat-list">
                        @foreach($referenceCategories ?? [] as $cat)
                            <option value="{{ $cat }}"></option>
                        @endforeach
                    </datalist>
                    <div>
                        <label for="add_ref_code" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Referensi *</label>
                        <input id="add_ref_code" type="text" name="code" required placeholder="Kode Referensi" class="input-apple !h-10 sm:!h-9 !text-xs w-full font-mono">
                    </div>
                    <div>
                        <label for="add_ref_name" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama / Deskripsi *</label>
                        <input id="add_ref_name" type="text" name="name" required placeholder="Nama atau deskripsi referensi" class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                    </div>
                    <div class="flex justify-end gap-2 pt-2">
                        <button type="button" @click="showAddRefModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[36px] cursor-pointer">Simpan</button>
                    </div>
                </form>
            </div>
        </div>

        <!-- Modal Edit Referensi -->
        <template x-if="editRef">
            <div @keydown.escape.window="editRef = null" role="dialog" aria-modal="true" aria-label="Edit Referensi CEISA" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-4">
                <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="editRef = null"></div>
                <div class="relative z-10 w-full app-modal-dialog max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 shadow-2xl">
                    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                        <h3 class="text-sm font-semibold text-black dark:text-white">Edit Referensi CEISA</h3>
                        <button type="button" @click="editRef = null" aria-label="Tutup Modal Edit Referensi" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                            <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                        </button>
                    </div>
                    <form :action="'/config/references/' + editRef.id" method="POST" class="space-y-3">@csrf @method('PUT')
                        <div>
                            <label for="edit_ref_category" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori *</label>
                            <input id="edit_ref_category" type="text" name="category" x-model="editRef.category" required class="input-apple !h-10 sm:!h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label for="edit_ref_code" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Referensi *</label>
                            <input id="edit_ref_code" type="text" name="code" x-model="editRef.code" required class="input-apple !h-10 sm:!h-9 !text-xs w-full font-mono">
                        </div>
                        <div>
                            <label for="edit_ref_name" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama / Deskripsi *</label>
                            <input id="edit_ref_name" type="text" name="name" x-model="editRef.name" required class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                        </div>
                        <div class="flex justify-end gap-2 pt-2">
                            <button type="button" @click="editRef = null" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] cursor-pointer">Batal</button>
                            <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[36px] cursor-pointer">Perbarui</button>
                        </div>
                    </form>
                </div>
            </div>
        </template>
    </div>
</div>
@endsection

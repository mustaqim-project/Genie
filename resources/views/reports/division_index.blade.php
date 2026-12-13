@extends('layouts.app')

@section('title', 'Division Reports & Excel Export')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="Division Reports & Export"
        subtitle="Ekspor laporan operasional harian, performa layanan, utilisasi armada, dan keuangan langsung ke format Excel (.xlsx)."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Division Reports']
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('reports.workflow-kpi.index') }}" class="btn-apple-filled w-full sm:w-auto">
                <i data-lucide="activity" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Operational KPI</span>
            </a>
            <a href="{{ route('finance.pnl') }}" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="coins" class="w-4 h-4 text-sky-600 dark:text-sky-400 shrink-0" aria-hidden="true"></i>
                <span>Job Profit &amp; Loss (P&amp;L)</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Filter Global Periode Tanggal -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 sm:p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <form method="GET" action="{{ route('reports.division.index') }}" class="flex flex-wrap items-center gap-4 text-xs">
            <span class="font-semibold text-slate-700 dark:text-slate-300 flex items-center gap-1.5">
                <i data-lucide="calendar" class="w-4 h-4 text-[#0284c7]" aria-hidden="true"></i>
                Filter Periode Tanggal:
            </span>
            <div class="flex flex-wrap items-center gap-2">
                <label for="global_date_from" class="sr-only">Tanggal Mulai</label>
                <input type="date" id="global_date_from" name="start_date" value="{{ request('start_date', request('date_from')) }}" class="h-10 sm:h-9 px-3 text-xs rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white">
                <span class="text-slate-500 dark:text-slate-400">s/d</span>
                <label for="global_date_to" class="sr-only">Tanggal Selesai</label>
                <input type="date" id="global_date_to" name="end_date" value="{{ request('end_date', request('date_to')) }}" class="h-10 sm:h-9 px-3 text-xs rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-800 dark:text-white">
                <button type="submit" class="btn-apple-filled text-xs cursor-pointer">Terapkan</button>
            </div>
            <span class="text-[11px] text-slate-500 dark:text-slate-400">Filter berlaku untuk ringkasan metrik dan tombol ekspor di bawah</span>
        </form>
    </div>

    <!-- Ringkasan P&L Lintas Divisi (Inline Metric Strip) -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold tracking-normal text-slate-500 dark:text-slate-400">Total Pendapatan (Revenue)</span>
                <div class="mt-1 text-xl font-bold font-mono tabular-nums text-slate-900 dark:text-white">
                    Rp {{ number_format($totalRevenue ?? 0, 0, ',', '.') }}
                </div>
            </div>
            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold tracking-normal text-slate-500 dark:text-slate-400">Total Biaya Operasional</span>
                <div class="mt-1 text-xl font-bold font-mono tabular-nums {{ ($totalOperationalCost ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">
                    Rp {{ number_format($totalOperationalCost ?? 0, 0, ',', '.') }}
                </div>
            </div>
            <div class="p-4 sm:p-5">
                <span class="text-[11px] font-semibold tracking-normal text-slate-500 dark:text-slate-400">Laba Kotor (Gross Profit)</span>
                <div class="mt-1 text-xl font-bold font-mono tabular-nums {{ ($totalGrossProfit ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : (($totalGrossProfit ?? 0) < 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white') }}">
                    Rp {{ number_format($totalGrossProfit ?? 0, 0, ',', '.') }}
                </div>
            </div>
        </div>
    </div>

    <!-- Ringkasan Ekspor 4 Divisi -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-6">
        <!-- 1. Divisi Marketing -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between hover:border-blue-500/30 transition-colors">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="p-3 rounded-2xl bg-blue-500/10 text-blue-600 dark:text-blue-400">
                            <i data-lucide="trending-up" class="w-6 h-6" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Divisi Marketing &amp; Sales</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Pipeline Penawaran &amp; Rasio Konversi</p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-blue-50 text-blue-700 dark:bg-blue-900/30 dark:text-blue-300 tabular-nums">
                        Win Rate: {{ $marketingWinRate }}%
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-3 py-3 border-y border-black/[0.05] dark:border-white/[0.06] text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Total Quotation Terbit</span>
                        <span class="font-bold text-base text-slate-800 dark:text-slate-200 tabular-nums">{{ $totalQuotations }} Lembar</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Pipeline Berjalan</span>
                        <span class="font-bold text-base text-blue-600 dark:text-blue-400 tabular-nums">Rp {{ number_format($totalPipelineValue, 0, ',', '.') }}</span>
                    </div>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-4 leading-relaxed">
                    Data berisi nomor quotation, nama prospek, layanan, rute origin-destination, masa berlaku, dan status konversi menjadi invoice/job order.
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="downloadReport('marketing')" class="w-full btn-apple-filled py-2.5 text-xs flex items-center justify-center gap-2 cursor-pointer">
                    <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Export Rekap Marketing (.xlsx)</span>
                </button>
            </div>
        </div>

        <!-- 2. Divisi Dokumen Pabean -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between hover:border-emerald-500/30 transition-colors">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="p-3 rounded-2xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400">
                            <i data-lucide="file-check-2" class="w-6 h-6" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Divisi Dokumen Pabean</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Status Dokumen PIB / PEB &amp; Respon CEISA</p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-emerald-50 text-emerald-700 dark:bg-emerald-900/30 dark:text-emerald-300 tabular-nums">
                        {{ $sppbCount }} SPPB Selesai
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-3 py-3 border-y border-black/[0.05] dark:border-white/[0.06] text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Jalur Hijau</span>
                        <span class="font-bold text-base text-emerald-600 dark:text-emerald-400 tabular-nums">{{ $jalurHijauCount }} Dokumen</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Jalur Merah (Behandle)</span>
                        <span class="font-bold text-base text-rose-600 dark:text-rose-400 tabular-nums">{{ $jalurMerahCount }} Dokumen</span>
                    </div>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-4 leading-relaxed">
                    Data mencakup nomor aju, nomor pendaftaran, klasifikasi jalur, tagihan bea masuk &amp; pajak pabean, serta tracking respon resmi Bea Cukai.
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="downloadReport('document')" class="w-full btn-apple-filled py-2.5 text-xs flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700 cursor-pointer">
                    <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Export Rekap Dokumen (.xlsx)</span>
                </button>
            </div>
        </div>

        <!-- 3. Divisi Traffic & Lapangan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between hover:border-amber-500/30 transition-colors">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="p-3 rounded-2xl bg-amber-500/10 text-amber-600 dark:text-amber-400">
                            <i data-lucide="truck" class="w-6 h-6" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Divisi Traffic &amp; Lapangan</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Utilisasi Armada &amp; Performa Delivery (POD)</p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-amber-50 text-amber-700 dark:bg-amber-900/30 dark:text-amber-300 tabular-nums">
                        {{ $activeDeliveries }} Kargo Bergerak
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-3 py-3 border-y border-black/[0.05] dark:border-white/[0.06] text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Kargo Tiba di Gudang (POD)</span>
                        <span class="font-bold text-base text-slate-800 dark:text-slate-200 tabular-nums">{{ $completedPod }} Pengiriman</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Template Surat Jalan</span>
                        <span class="font-bold text-base text-amber-600 dark:text-amber-400 tabular-nums">4 Format Aktif</span>
                    </div>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-4 leading-relaxed">
                    Data berisi nama kapal, voyage, nomor kontainer, vendor trucking, nopol, driver, log ETA, Gate Out, dan tanda terima POD gudang klien.
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="downloadReport('traffic')" class="w-full btn-apple-filled py-2.5 text-xs flex items-center justify-center gap-2 bg-amber-600 hover:bg-amber-700 cursor-pointer">
                    <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Export Rekap Traffic (.xlsx)</span>
                </button>
            </div>
        </div>

        <!-- 4. Divisi Finance & Akuntansi -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between hover:border-purple-500/30 transition-colors">
            <div>
                <div class="flex items-center justify-between mb-4">
                    <div class="flex items-center gap-3">
                        <span class="p-3 rounded-2xl bg-purple-500/10 text-purple-600 dark:text-purple-400">
                            <i data-lucide="receipt" class="w-6 h-6" aria-hidden="true"></i>
                        </span>
                        <div>
                            <h3 class="text-base font-bold text-slate-900 dark:text-white">Divisi Finance &amp; Penagihan</h3>
                            <p class="text-xs text-slate-500 dark:text-slate-400">Cashflow, Tagihan Invoice &amp; Aging AR</p>
                        </div>
                    </div>
                    <span class="text-xs font-bold px-2.5 py-1 rounded-full bg-purple-50 text-purple-700 dark:bg-purple-900/30 dark:text-purple-300 tabular-nums">
                        Kas: Rp {{ number_format($cashBalance, 0, ',', '.') }}
                    </span>
                </div>

                <div class="grid grid-cols-2 gap-3 py-3 border-y border-black/[0.05] dark:border-white/[0.06] text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Piutang Berjalan (AR)</span>
                        <span class="font-bold text-base text-rose-600 dark:text-rose-400 tabular-nums">Rp {{ number_format($totalAr, 0, ',', '.') }}</span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Invoice Telah Lunas</span>
                        <span class="font-bold text-base text-emerald-600 dark:text-emerald-400 tabular-nums">Rp {{ number_format($totalPaid, 0, ',', '.') }}</span>
                    </div>
                </div>

                <p class="text-xs text-slate-500 dark:text-slate-400 mt-4 leading-relaxed">
                    Data memuat rincian invoice, tanggal jatuh tempo, pemotongan deposit klien, sisa piutang, dan klasifikasi umur piutang (Aging AR).
                </p>
            </div>

            <div class="mt-6 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="downloadReport('finance')" class="w-full btn-apple-filled py-2.5 text-xs flex items-center justify-center gap-2 bg-purple-600 hover:bg-purple-700 cursor-pointer">
                    <i data-lucide="download" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Export Rekap Finance (.xlsx)</span>
                </button>
            </div>
        </div>
    </div>
</div>

<script>
    function downloadReport(division) {
        const from = document.getElementById('global_date_from').value;
        const to = document.getElementById('global_date_to').value;
        let url = `{{ route('reports.division.export') }}?division=${division}`;
        if (from) url += `&date_from=${from}`;
        if (to) url += `&date_to=${to}`;
        window.location.href = url;
    }
</script>
@endsection
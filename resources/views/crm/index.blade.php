@extends('layouts.app')

@section('title', 'CRM & Pipeline Penjualan Logistik - PT Agung Trans Logistics')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="crmClientManager()">

    <!-- 1. BENTO HEADER & ACTIONS -->
    <x-module-header
        title="Customer Relationship Management (CRM)"
        subtitle="Sistem hubungan klien freight forwarding: pipeline penjualan, penawaran harga (quotation), dan direktori importir/eksportir resmi."
        badge="Pipeline & Direktori"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'CRM & Manajemen Klien'],
        ]"
    >
        <x-slot name="actions">
            @canany(['crm.manage', 'document.create'])
            <button type="button" @click="showCreateClientModal = true"
                class="btn-apple-filled !h-9 !px-3.5 text-xs flex items-center gap-1.5 shadow-xs cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Tambah Klien Baru</span>
            </button>
            @endcanany

            <a href="{{ route('crm.quotations.index') }}"
                class="btn-apple-gray !h-9 !px-3.5 text-xs inline-flex items-center gap-1.5">
                <i data-lucide="file-text" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                <span>Kelola Quotation</span>
            </a>

            <a href="{{ route('inbox.index') }}"
                class="btn-apple-gray !h-9 !px-3.5 text-xs inline-flex items-center gap-1.5">
                <i data-lucide="message-square" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                <span>Kotak Masuk</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- 2. QUICK ACCESS HUB (OMNICHANNEL DEDICATED MODULES) -->
    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3.5 sm:gap-4 mb-6">
        <!-- Module 1: Kotak Masuk Terpadu -->
        <a href="{{ route('inbox.index') }}" class="group p-4 sm:p-5 rounded-3xl bg-white dark:bg-[#1C1C1E] border border-slate-200/80 shadow-xs hover:border-emerald-300 hover:shadow-md transition-colors flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-2xl bg-emerald-50 text-emerald-600 flex items-center justify-center group- transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 10h.01M12 10h.01M16 10h.01M9 16H5a2 2 0 01-2-2V6a2 2 0 012-2h14a2 2 0 012 2v8a2 2 0 01-2 2h-5l-5 5v-5z"/>
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                        <span class="w-1.5 h-1.5 rounded-full bg-emerald-500 mr-1"></span>
                        Live Omnichannel
                    </span>
                </div>
                <div class="font-bold text-slate-900 text-sm group-hover:text-emerald-700 transition-colors">Kotak Masuk Terpadu</div>
                <p class="text-xs text-slate-500 mt-1 line-clamp-2">Percakapan chat WhatsApp WABA dan interaksi komentar/DM media sosial dalam 1 meja respon.</p>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-semibold text-emerald-600">
                <span>Buka Pesan Masuk</span>
                <span class="group-hover:translate-x-1 transition-transform">&rarr;</span>
            </div>
        </a>

        <!-- Module 2: WhatsApp WABA -->
        <a href="{{ route('whatsapp.index') }}" class="group p-4 sm:p-5 rounded-3xl bg-white dark:bg-[#1C1C1E] border border-slate-200/80 shadow-xs hover:border-emerald-300 hover:shadow-md transition-colors flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-2xl bg-emerald-500/10 text-emerald-600 flex items-center justify-center group- transition-transform">
                        <svg class="w-5 h-5" fill="currentColor" viewBox="0 0 24 24">
                            <path d="M12.031 6.172c-3.181 0-5.767 2.586-5.768 5.766-.001 1.298.38 2.27 1.019 3.287l-.711 2.598 2.664-.698c.97.53 1.951.815 2.796.815 3.183 0 5.767-2.586 5.768-5.766 0-3.18-2.585-5.766-5.768-5.766zm3.376 8.21c-.14.394-.71.724-1.015.768-.29.043-.664.068-2.148-.546-1.898-.786-3.119-2.73-3.214-2.857-.095-.127-.771-1.026-.771-1.955 0-.928.487-1.385.66-1.574.173-.189.378-.236.504-.236.126 0 .252.001.362.006.116.006.27-.044.423.323.158.378.539 1.314.587 1.408.047.095.079.205.016.331-.063.126-.095.205-.189.315-.094.11-.198.246-.283.33-.095.095-.194.198-.083.388.11.19.49 8.08 1.05 1.306.721.643 1.33.842 1.519.936.19.095.3.079.41-.047.11-.126.473-.551.6-.74.126-.19.252-.158.425-.095.174.063 1.103.52 1.292.615.19.095.316.142.363.22.047.079.047.457-.094.851z"/>
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 text-emerald-800">
                        Tier 10K / Day
                    </span>
                </div>
                <div class="font-bold text-slate-900 text-sm group-hover:text-emerald-700 transition-colors">WhatsApp WABA Cockpit</div>
                <p class="text-xs text-slate-500 mt-1 line-clamp-2">Kampanye siaran jadwal kapal (broadcast blast) & template resmi yang disetujui Meta.</p>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-semibold text-emerald-600">
                <span>Kelola Broadcast WABA</span>
                <span class="group-hover:translate-x-1 transition-transform">&rarr;</span>
            </div>
        </a>

        <!-- Module 3: Media Sosial -->
        <a href="{{ route('social-media.index') }}" class="group p-4 sm:p-5 rounded-3xl bg-white dark:bg-[#1C1C1E] border border-slate-200/80 shadow-xs hover:border-blue-300 hover:shadow-md transition-colors flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-2xl bg-blue-50 text-blue-600 flex items-center justify-center group- transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8.684 13.342C8.886 12.938 9 12.482 9 12c0-.482-.114-.938-.316-1.342m0 2.684a3 3 0 110-2.684m0 2.684l6.632 3.316m-6.632-6l6.632-3.316m0 0a3 3 0 105.367-2.684 3 3 0 00-5.367 2.684zm0 9.316a3 3 0 105.368 2.684 3 3 0 00-5.368-2.684z"/>
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-blue-100 text-blue-800">
                        Multi-Channel
                    </span>
                </div>
                <div class="font-bold text-slate-900 text-sm group-hover:text-blue-700 transition-colors">Media Sosial Resmi</div>
                <p class="text-xs text-slate-500 mt-1 line-clamp-2">Komposer feed 2-kolom interaktif dengan live smartphone preview (LinkedIn, IG, FB, TikTok).</p>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-semibold text-blue-600">
                <span>Buka Komposer Feed</span>
                <span class="group-hover:translate-x-1 transition-transform">&rarr;</span>
            </div>
        </a>

        <!-- Module 4: Pengaturan & Gateway -->
        <a href="{{ route('setting.index', ['tab' => 'waba']) }}" class="group p-4 sm:p-5 rounded-3xl bg-white dark:bg-[#1C1C1E] border border-slate-200/80 shadow-xs hover:border-slate-400 hover:shadow-md transition-colors flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between mb-3">
                    <div class="w-10 h-10 rounded-2xl bg-slate-100 text-slate-700 flex items-center justify-center group- transition-transform">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24">
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/>
                            <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/>
                        </svg>
                    </div>
                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 text-slate-700">
                        Config Hub
                    </span>
                </div>
                <div class="font-bold text-slate-900 text-sm group-hover:text-slate-800 transition-colors">Pengaturan Gateway & API</div>
                <p class="text-xs text-slate-500 mt-1 line-clamp-2">Kredensial Meta WABA, webhook verify token, trigger auto-send SPPB/NPE/DO/Billing.</p>
            </div>
            <div class="mt-4 pt-3 border-t border-slate-100 flex items-center justify-between text-xs font-semibold text-slate-700">
                <span>Konfigurasi di Setting</span>
                <span class="group-hover:translate-x-1 transition-transform">&rarr;</span>
            </div>
        </a>
    </div>

    <!-- 3. PIPELINE STAGES OVERVIEW -->
    <div class="grid grid-cols-1 md:grid-cols-4 gap-4 mb-6">
        <div class="p-4 rounded-3xl bg-white dark:bg-[#1C1C1E] border border-slate-200/80 shadow-xs">
            <span class="text-[11px] font-bold text-slate-400 tracking-normal block">1. Lead Masuk (Inquiry)</span>
            <div class="text-xl font-bold text-slate-900 mt-1">4 Calon Importir</div>
            <p class="text-[11px] text-slate-500 mt-1">Tanya freight rate FCL Shanghai-Jkt & izin Lartas</p>
        </div>
        <div class="p-4 rounded-3xl bg-blue-50/70 border border-blue-100 shadow-xs">
            <span class="text-[11px] font-bold text-blue-500 tracking-normal block">2. Kualifikasi & Cek Lartas</span>
            <div class="text-xl font-bold text-blue-900 mt-1">2 Dokumen Aju</div>
            <p class="text-[11px] text-blue-700 mt-1">Komoditas kosmetik & mesin presisi (Verifikasi LS)</p>
        </div>
        <div class="p-4 rounded-3xl bg-amber-50/70 border border-amber-100 shadow-xs">
            <span class="text-[11px] font-bold text-amber-600 tracking-normal block">3. Penawaran (Quotation)</span>
            <div class="text-xl font-bold text-amber-900 mt-1">3 Penawaran Aktif</div>
            <p class="text-[11px] text-amber-700 mt-1"><a href="{{ route('crm.quotations.index') }}" class="underline font-semibold">Buka modul penawaran harga &rarr;</a></p>
        </div>
        <div class="p-4 rounded-3xl bg-emerald-50/70 border border-emerald-100 shadow-xs">
            <span class="text-[11px] font-bold text-emerald-600 tracking-normal block">4. Surat Kuasa PPJK Terbit</span>
            <div class="text-xl font-bold text-emerald-900 mt-1">6 Klien Aktif</div>
            <p class="text-[11px] text-emerald-700 mt-1">Siap order kontainer & PIB/PEB terhubung CEISA</p>
        </div>
    </div>

    <!-- 3B. ENTERPRISE CRM PIPELINE & CLV INTELLIGENCE (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-3.5 mb-6">
        <div class="snap-start shrink-0 w-[230px] sm:w-auto bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Nilai Pipeline Penawaran</div>
            <div class="text-lg font-bold font-mono text-sky-700 dark:text-sky-400 mt-1 tabular-nums">Rp {{ number_format($pipelineAnalytics['pipeline_value_idr'], 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">{{ $pipelineAnalytics['quotations_sent'] }} Sent &bull; {{ $pipelineAnalytics['quotations_accepted'] }} Accepted</div>
        </div>
        <div class="snap-start shrink-0 w-[230px] sm:w-auto bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Sales Order Terkonfirmasi</div>
            <div class="text-lg font-bold font-mono text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">Rp {{ number_format($pipelineAnalytics['confirmed_value_idr'], 0, ',', '.') }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">{{ $pipelineAnalytics['sales_orders_confirmed'] }} / {{ $pipelineAnalytics['sales_orders_total'] }} SO</div>
        </div>
        <div class="snap-start shrink-0 w-[230px] sm:w-auto bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Quotation Win Rate</div>
            <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{{ $pipelineAnalytics['win_rate_pct'] }}%</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Dari {{ $pipelineAnalytics['quotations_total'] }} penawaran</div>
        </div>
        <div class="snap-start shrink-0 w-[230px] sm:w-auto bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Surat Kuasa PPJK (&lt;30 hr)</div>
            <div class="text-2xl font-bold {{ $pipelineAnalytics['expiring_sk_count'] > 0 ? 'text-amber-600' : 'text-emerald-600' }} mt-1 tabular-nums">{{ $pipelineAnalytics['expiring_sk_count'] }}</div>
            <div class="text-[11px] text-slate-400 mt-0.5">Klien perlu pembaruan legal</div>
        </div>
    </div>

    <!-- 4. TABEL DAFTAR KLIEN IMPORTIR & EKSPORTIR -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 dark:border-white/[0.08] shadow-xs overflow-hidden mb-8">
        <div class="p-5 border-b border-slate-100 dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">Master Klien (Importir, Eksportir &amp; Mitra PPJK)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                    Total <strong>{{ $clientStats['total'] ?? $clients->total() }}</strong> klien &bull; <strong>{{ $clientStats['active'] ?? 0 }}</strong> aktif &bull; Pengelolaan profil, TOP kredit, Surat Kuasa PPJK &amp; CLV.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <form method="GET" action="{{ route('crm.index') }}" class="flex flex-wrap items-center gap-1.5">
                    <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari nama, kode, NPWP, kota..." class="input-apple !h-8 !text-xs w-44 sm:w-52">
                    <select name="client_type" class="input-apple !h-8 !py-1 !text-xs w-36">
                        <option value="">Semua Tipe</option>
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}" {{ request('client_type') === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                        @endforeach
                    </select>
                    <select name="client_status" class="input-apple !h-8 !py-1 !text-xs w-28">
                        <option value="">Semua Status</option>
                        <option value="active" {{ request('client_status') === 'active' ? 'selected' : '' }}>Aktif</option>
                        <option value="inactive" {{ request('client_status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                    </select>
                    <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs">Filter</button>
                </form>
                <a href="{{ route('crm.clients.export', ['search' => request('search'), 'client_status' => request('client_status'), 'client_type' => request('client_type')]) }}"
                   class="btn-apple-gray !h-8 !px-3 !text-xs">
                    <i data-lucide="download" class="w-3.5 h-3.5"></i> Export CSV
                </a>
                @canany(['crm.manage', 'document.create'])
                <button type="button" @click="showCreateClientModal = true" class="btn-apple-filled !h-8 !px-3 !text-xs inline-flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Tambah Klien</span>
                </button>
                @endcanany
            </div>
        </div>

        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.04] text-slate-600 dark:text-slate-300 font-semibold border-b border-slate-100 dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Perusahaan &amp; Legalitas</th>
                        <th class="py-3 px-4">Kontak PIC, Email &amp; WA</th>
                        <th class="py-3 px-4">Tipe &amp; Termin Kredit</th>
                        <th class="py-3 px-4">Surat Kuasa &amp; CLV</th>
                        <th class="py-3 px-4">Status</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/[0.06]">
                    @forelse($clients as $client)
                        @php
                            $skDays = $client->suratKuasaRemainingDays();
                            $skOk = $client->hasValidSuratKuasa(30);
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                            <td class="py-3 px-4">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $client->name }}</div>
                                <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">
                                    {{ $client->code }} &bull; NPWP: {{ $client->npwp ?: '-' }}
                                </div>
                                @if($client->city)
                                    <div class="text-[11px] text-slate-400 mt-0.5">{{ $client->city }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4">
                                <div class="text-slate-800 dark:text-slate-100 font-semibold">{{ $client->pic_name ?: '-' }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $client->email ?: '-' }}</div>
                                <div class="text-[11px] font-mono text-emerald-600 dark:text-emerald-400 mt-0.5">{{ $client->phone ?: '-' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200">
                                    {{ $client->client_type_label }}
                                </span>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 font-mono">
                                    TOP: {{ $client->payment_terms_days ?? 14 }} hr
                                    @if(($client->credit_limit_idr ?? 0) > 0)
                                        &bull; Limit Rp {{ number_format($client->credit_limit_idr, 0, ',', '.') }}
                                    @endif
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                @if($client->surat_kuasa_expired_at)
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $skOk ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : ($skDays !== null && $skDays >= 0 ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-rose-500/15 text-rose-700 dark:text-rose-300') }}">
                                        SK: {{ $client->surat_kuasa_expired_at->format('d/m/Y') }} ({{ $skDays }} hr)
                                    </span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-500/15 text-rose-700 dark:text-rose-300">SK Belum Ada</span>
                                @endif
                                <div class="text-[11px] font-mono text-slate-600 dark:text-slate-300 mt-1">
                                    {{ $client->shipments_count ?? 0 }} Job &bull; CLV Rp {{ number_format((float) ($client->clv_idr ?? 0), 0, ',', '.') }}
                                </div>
                            </td>
                            <td class="py-3 px-4">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $client->is_active ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-950/50 text-rose-700 dark:text-rose-300' }}">
                                    {{ $client->is_active ? 'Aktif (PPJK)' : 'Nonaktif' }}
                                </span>
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5"
                                     x-data="{ openMenu: false, mTop: 0, mRight: 16, toggleMenu(btn) { const r = btn.getBoundingClientRect(); this.mTop = Math.min(r.bottom + 4, window.innerHeight - 170); this.mRight = Math.max(12, window.innerWidth - r.right); this.openMenu = !this.openMenu; } }">
                                    <button type="button" @click="openDetailClient('{{ $client->id }}')"
                                            class="btn-apple-gray !h-8 !px-2.5 !text-[11px]" title="Detail, CLV &amp; Upload Legalitas">
                                        Detail
                                    </button>
                                    @can('crm.manage')
                                    <button type="button" @click="openEditClient('{{ $client->id }}')"
                                            class="btn-apple-gray !h-8 !px-2.5 !text-[11px]" title="Edit Data Klien">
                                        Edit
                                    </button>
                                    @endcan
                                    <button type="button"
                                            @click="toggleMenu($el)"
                                            @keydown.escape.window="openMenu = false"
                                            class="btn-apple-gray !h-8 !w-8 !p-0 flex items-center justify-center"
                                            title="Aksi lainnya"
                                            aria-label="Aksi lainnya untuk {{ $client->name }}">
                                        <i data-lucide="more-horizontal" class="w-4 h-4"></i>
                                    </button>

                                    <div x-show="openMenu"
                                         x-cloak
                                         @click.outside="openMenu = false"
                                         :style="'top:' + mTop + 'px; right:' + mRight + 'px;'"
                                         class="fixed z-[60] w-48 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 shadow-xl py-1 text-left text-xs divide-y divide-black/5 dark:divide-white/10">
                                        <div class="py-1">
                                            @if($client->email)
                                                <a href="{{ route('email-center.index', ['account' => 'document', 'compose' => 1, 'to' => $client->email, 'subject' => 'Korespondensi ' . $client->name]) }}"
                                                   class="flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                                                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                                                    <span>Kirim Email</span>
                                                </a>
                                            @endif
                                            <a href="{{ route('inbox.index') }}"
                                               class="flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                                                <i data-lucide="message-square" class="w-3.5 h-3.5 text-emerald-600"></i>
                                                <span>Kotak Masuk Chat</span>
                                            </a>
                                        </div>
                                        @can('crm.manage')
                                        <div class="py-1">
                                            <form action="{{ route('crm.clients.toggle-status', $client->id) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
                                                    <i data-lucide="{{ $client->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600"></i>
                                                    <span>{{ $client->is_active ? 'Nonaktifkan Klien' : 'Aktifkan Klien' }}</span>
                                                </button>
                                            </form>
                                            <form action="{{ route('crm.clients.destroy', $client->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Pindahkan klien {{ addslashes($client->name) }} ke Recycle Bin?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                    <span>Hapus ke Recycle Bin</span>
                                                </button>
                                            </form>
                                        </div>
                                        @endcan
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-8 text-center text-slate-400 italic">
                                Belum ada data klien terdaftar di direktori CRM.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-slate-100 dark:border-white/[0.08]">
            {{ $clients->links() }}
        </div>
    </div>

    <!-- 5. AKTIVITAS & DOKUMEN PABEAN TERKINI (CEISA) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl border border-slate-200/80 shadow-xs overflow-hidden">
        <div class="p-5 border-b border-slate-100 flex items-center justify-between">
            <div>
                <h3 class="font-bold text-slate-900 text-sm sm:text-base">Aktivitas Shipment & Status Dokumen Kepabeanan Terkini</h3>
                <p class="text-xs text-slate-500 mt-0.5">Riwayat pergerakan kargo impor/ekspor yang dipantau real-time dari respon Bea Cukai CEISA 4.0.</p>
            </div>
            <span class="text-xs text-slate-400 font-mono">Realtime Log</span>
        </div>

        <div class="divide-y divide-slate-100">
            @forelse($recentShipments as $shipment)
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-slate-50/50 transition-colors">
                    <div class="flex items-center space-x-3">
                        <div class="w-9 h-9 rounded-xl bg-blue-50 text-blue-600 flex items-center justify-center font-bold text-xs shrink-0">
                            PIB
                        </div>
                        <div>
                            <div class="font-bold text-slate-900 text-xs font-mono">{{ $shipment->nomor_aju }}</div>
                            <div class="text-[11px] text-slate-500 mt-0.5">
                                Mitra Luar Negeri: <strong>{{ $shipment->nama_mitra_luar_negeri ?: 'Overseas Shipper' }}</strong>
                                ({{ $shipment->negara_mitra_luar_negeri ?: 'CN' }})
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center space-x-3 text-right">
                        <div>
                            <span class="px-2.5 py-1 rounded-full text-[11px] font-bold {{ str_contains(strtolower($shipment->status_terakhir ?? ''), 'sppb') ? 'bg-emerald-100 text-emerald-800' : 'bg-blue-100 text-blue-800' }}">
                                {{ $shipment->status_terakhir ?: 'Billing Terbit' }}
                            </span>
                            <div class="text-[11px] text-slate-400 font-mono mt-1">
                                {{ $shipment->created_at ? $shipment->created_at->diffForHumans() : 'Hari ini' }}
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 text-xs italic">
                    Belum ada aktivitas dokumen kepabeanan terbaru.
                </div>
            @endforelse
        </div>
    </div>

    <!-- 6. MODAL: FORM TAMBAH KLIEN / PEMILIK BARANG BARU -->
    @canany(['crm.manage', 'document.create'])
    <div x-show="showCreateClientModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         x-cloak>
        <div x-show="showCreateClientModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80 backdrop-blur-md"
             @click="showCreateClientModal = false"
             aria-hidden="true"></div>

        <div x-show="showCreateClientModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-slate-200/90 dark:border-white/10 shadow-2xl w-full sm:max-w-[94vw] lg:max-w-3xl p-6 text-xs max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-4"></div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10 mb-4">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Data Klien / Pemilik Barang</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Pendaftaran importir/eksportir ke direktori kontak & opsi pilihan dokumen kargo</p>
                </div>
                <button type="button" @click="showCreateClientModal = false" class="btn-apple-gray !p-2 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('crm.clients.store') }}" method="POST" class="space-y-4">
                @csrf
                
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Perusahaan / Importir <span class="text-rose-500">*</span></label>
                    <input type="text" name="name" required placeholder="Contoh: PT. JINDI MATERIAL INDONESIA" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NPWP Perusahaan (16 Digit)</label>
                        <input type="text" name="npwp" placeholder="Contoh: 75.296.714.1-041.000" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none font-mono">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">NIB (Nomor Induk Berusaha)</label>
                        <input type="text" name="nib" placeholder="Contoh: 1234567890123" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC (Contact Person)</label>
                        <input type="text" name="pic_name" placeholder="Contoh: Bpk. Hendra / Ibu Maya" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor WhatsApp / HP</label>
                        <input type="text" name="phone" placeholder="Contoh: 081290008888" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Email Resmi Klien</label>
                        <input type="email" name="email" placeholder="import@perusahaan.co.id" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Masa Berlaku Surat Kuasa PPJK</label>
                        <input type="date" name="surat_kuasa_expired_at" value="{{ now()->addYear()->format('Y-m-d') }}" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe Klien / Usaha</label>
                    <select name="client_type" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                        @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                            <option value="{{ $tKey }}">{{ $tLabel }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kota / Kawasan Industri</label>
                        <input type="text" name="city" placeholder="Contoh: Cikarang / Jakarta Utara" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Termin Kredit (TOP Hari)</label>
                        <input type="number" name="payment_terms_days" value="14" min="0" max="365" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none font-mono">
                    </div>
                </div>

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Alamat Domisili Perusahaan</label>
                    <textarea name="address" rows="2" placeholder="Jalan, Kawasan Industri, Gedung, Kota, Kode Pos" class="w-full px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
                </div>

                <div class="pt-3 border-t border-slate-100 dark:border-white/10 flex items-center justify-end space-x-2">
                    <button type="button" @click="showCreateClientModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Simpan Data Klien</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcanany

    <!-- 7. MODAL EDIT KLIEN -->
    @can('crm.manage')
    <div x-show="showEditClientModal" x-cloak class="fixed inset-0 z-[210] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showEditClientModal = false"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-slate-200/90 dark:border-white/10 shadow-2xl w-full sm:max-w-[94vw] lg:max-w-3xl p-6 text-xs max-h-[92vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Profil Klien</h3>
                <button type="button" @click="showEditClientModal = false" aria-label="Tutup modal edit klien" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/crm/clients/' + editClient.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="sm:col-span-2">
                        <label class="block font-semibold mb-1">Nama Perusahaan *</label>
                        <input type="text" name="name" x-model="editClient.name" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Tipe Klien</label>
                        <select name="client_type" x-model="editClient.client_type" class="input-apple !h-9 !text-xs w-full">
                            @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                                <option value="{{ $tKey }}">{{ $tLabel }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold mb-1">NPWP</label>
                        <input type="text" name="npwp" x-model="editClient.npwp" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">NIB</label>
                        <input type="text" name="nib" x-model="editClient.nib" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold mb-1">Nama PIC</label>
                        <input type="text" name="pic_name" x-model="editClient.pic_name" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Telepon / WA</label>
                        <input type="text" name="phone" x-model="editClient.phone" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Email Resmi</label>
                        <input type="email" name="email" x-model="editClient.email" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold mb-1">Kota</label>
                        <input type="text" name="city" x-model="editClient.city" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">TOP (Hari)</label>
                        <input type="number" name="payment_terms_days" x-model="editClient.payment_terms_days" min="0" max="365" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1">Limit Kredit (Rp)</label>
                        <input type="number" name="credit_limit_idr" x-model="editClient.credit_limit_idr" min="0" step="1000" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Masa Berlaku Surat Kuasa PPJK</label>
                    <input type="date" name="surat_kuasa_expired_at" x-model="editClient.surat_kuasa_expired_at" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Alamat Domisili</label>
                    <textarea name="address" x-model="editClient.address" rows="2" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Catatan Klien</label>
                    <textarea name="notes" x-model="editClient.notes" rows="2" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showEditClientModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- 8. MODAL DETAIL & LEGALITAS KLIEN -->
    <div x-show="showDetailClientModal" x-cloak class="fixed inset-0 z-[210] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showDetailClientModal = false"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-3xl border border-slate-200/90 dark:border-white/10 shadow-2xl w-full sm:max-w-[94vw] lg:max-w-3xl p-6 text-xs max-h-[92vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white" x-text="detailClient ? detailClient.name : 'Detail Klien'"></h3>
                    <p class="text-[11px] font-mono text-slate-400" x-text="detailClient ? (detailClient.code + ' • ' + (detailClient.client_type_label || '')) : ''"></p>
                </div>
                <button type="button" @click="showDetailClientModal = false" aria-label="Tutup modal detail klien" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>

            <div x-show="detailLoading" class="py-8 text-center text-slate-400">Memuat detail &amp; dokumen legalitas klien...</div>

            <template x-if="!detailLoading && detailClient">
                <div class="space-y-4">
                    <div class="grid grid-cols-3 gap-2.5">
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04]">
                            <div class="text-[11px] uppercase font-bold text-slate-400">Shipment</div>
                            <div class="text-lg font-bold font-mono text-slate-900 dark:text-white" x-text="detailClient.shipments_count || 0"></div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04]">
                            <div class="text-[11px] uppercase font-bold text-slate-400">Invoice</div>
                            <div class="text-lg font-bold font-mono text-slate-900 dark:text-white" x-text="detailClient.invoices_count || 0"></div>
                        </div>
                        <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04]">
                            <div class="text-[11px] uppercase font-bold text-slate-400">TOP</div>
                            <div class="text-lg font-bold font-mono text-sky-600" x-text="(detailClient.payment_terms_days || 14) + ' hr'"></div>
                        </div>
                    </div>

                    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-2">
                        <div class="text-[11px] font-bold tracking-normal text-slate-500">Dokumen Legalitas Terunggah (Private Vault)</div>
                        <template x-if="!detailClient.legal_files || detailClient.legal_files.length === 0">
                            <div class="text-slate-400 italic">Belum ada file NIB/NPWP/Surat Kuasa yang diunggah.</div>
                        </template>
                        <div class="flex flex-wrap gap-2">
                            <template x-for="f in (detailClient.legal_files || [])" :key="f.filename">
                                <a :href="f.download_url" class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 hover:text-sky-600 dark:hover:text-sky-400 font-mono text-[11px]">
                                    <i data-lucide="file-down" class="w-3.5 h-3.5"></i>
                                    <span x-text="f.filename"></span>
                                </a>
                            </template>
                        </div>
                    </div>

                    @can('crm.manage')
                    <form :action="'/crm/clients/' + detailClient.id + '/upload-legal'" method="POST" enctype="multipart/form-data" class="rounded-xl bg-slate-50 dark:bg-white/[0.04] p-3.5 space-y-2.5">
                        @csrf
                        <div class="text-[11px] font-bold tracking-normal text-slate-600 dark:text-slate-300">Unggah Legalitas Baru (PDF/JPG/PNG)</div>
                        <div class="flex flex-wrap items-center gap-2">
                            <select name="doc_type" class="input-apple !h-8 !py-1 !text-xs w-36" required>
                                <option value="SURAT_KUASA">Surat Kuasa</option>
                                <option value="NPWP">NPWP</option>
                                <option value="NIB">NIB</option>
                                <option value="LAINNYA">Lainnya</option>
                            </select>
                            <input type="file" name="file" accept=".pdf,.jpg,.jpeg,.png" required class="text-[11px] flex-1">
                            <button type="submit" class="btn-apple-filled !h-8 !px-3 !text-xs">Upload</button>
                        </div>
                    </form>

                    <!-- Daftar PIC Kontak Klien (crm_contacts) -->
                    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold tracking-normal text-slate-600 dark:text-slate-300">Kontak PIC Klien (<span x-text="(detailClient.contacts || []).length"></span>)</span>
                        </div>
                        <template x-if="!(detailClient.contacts || []).length">
                            <div class="text-[11px] text-slate-400 italic">Belum ada PIC tambahan terdaftar.</div>
                        </template>
                        <div class="space-y-1.5" x-show="(detailClient.contacts || []).length > 0">
                            <template x-for="ct in (detailClient.contacts || [])" :key="ct.id">
                                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-lg bg-slate-50 dark:bg-white/[0.03] text-xs">
                                    <div>
                                        <span class="font-semibold text-slate-900 dark:text-white" x-text="ct.name"></span>
                                        <span x-show="ct.is_primary" class="ml-1 px-1.5 py-0.5 rounded bg-sky-100 dark:bg-sky-950/60 text-sky-700 dark:text-sky-300 text-[11px] font-bold">UTAMA</span>
                                        <div class="text-[11px] text-slate-500" x-text="[ct.position, ct.phone, ct.email].filter(Boolean).join(' • ') || '-'"></div>
                                    </div>
                                    <form :action="'/crm/contacts/' + ct.id" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus PIC ini?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-apple-gray !py-1 !px-2 !text-[11px] text-rose-600">Hapus</button>
                                    </form>
                                </div>
                            </template>
                        </div>
                        <form :action="'/crm/clients/' + detailClient.id + '/contacts'" method="POST" class="grid grid-cols-1 sm:grid-cols-5 gap-2 pt-2 border-t border-black/[0.05] dark:border-white/[0.06]">
                            @csrf
                            <input type="text" name="name" required placeholder="Nama PIC *" class="input-apple !h-8 !text-xs">
                            <input type="text" name="position" placeholder="Jabatan" class="input-apple !h-8 !text-xs">
                            <input type="text" name="phone" placeholder="No. WA/Telp" class="input-apple !h-8 !text-xs">
                            <input type="email" name="email" placeholder="Email" class="input-apple !h-8 !text-xs">
                            <button type="submit" class="btn-apple-filled !h-8 !text-xs">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah PIC</span>
                    </button>
                        </form>
                    </div>

                    <!-- Daftar Gudang / Alamat Bongkar Muat (client_warehouses) -->
                    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold tracking-normal text-slate-600 dark:text-slate-300">Gudang & Alamat Kirim (<span x-text="(detailClient.warehouses || []).length"></span>)</span>
                        </div>
                        <template x-if="!(detailClient.warehouses || []).length">
                            <div class="text-[11px] text-slate-400 italic">Belum ada gudang/alamat bongkar terdaftar.</div>
                        </template>
                        <div class="space-y-1.5" x-show="(detailClient.warehouses || []).length > 0">
                            <template x-for="wh in (detailClient.warehouses || [])" :key="wh.id">
                                <div class="flex flex-wrap items-center justify-between gap-2 px-3 py-2 rounded-lg bg-slate-50 dark:bg-white/[0.03] text-xs">
                                    <div>
                                        <span class="font-mono text-[11px] text-slate-400 mr-1" x-text="wh.code"></span>
                                        <span class="font-semibold text-slate-900 dark:text-white" x-text="wh.name"></span>
                                        <span x-show="wh.is_default" class="ml-1 px-1.5 py-0.5 rounded bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300 text-[11px] font-bold">DEFAULT</span>
                                        <div class="text-[11px] text-slate-500" x-text="[wh.address, wh.city].filter(Boolean).join(', ')"></div>
                                    </div>
                                    <form :action="'/crm/warehouses/' + wh.id" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus gudang ini?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-apple-gray !py-1 !px-2 !text-[11px] text-rose-600">Hapus</button>
                                    </form>
                                </div>
                            </template>
                        </div>
                        <form :action="'/crm/clients/' + detailClient.id + '/warehouses'" method="POST" class="grid grid-cols-1 sm:grid-cols-5 gap-2 pt-2 border-t border-black/[0.05] dark:border-white/[0.06]">
                            @csrf
                            <input type="text" name="name" required placeholder="Nama Gudang *" class="input-apple !h-8 !text-xs">
                            <input type="text" name="address" required placeholder="Alamat Lengkap *" class="input-apple !h-8 !text-xs sm:col-span-2">
                            <input type="text" name="city" placeholder="Kota" class="input-apple !h-8 !text-xs">
                            <button type="submit" class="btn-apple-filled !h-8 !text-xs">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Gudang</span>
                    </button>
                        </form>
                    </div>
                    @endcan
                </div>
            </template>
        </div>
    </div>

</div>

<script>
window.__crmClients = {{ \Illuminate\Support\Js::from($clients->getCollection()->keyBy('id')->map(fn ($c) => [
    'id' => $c->id,
    'name' => $c->name,
    'client_type' => $c->client_type ?: 'IMPORTIR_UMUM',
    'npwp' => $c->npwp ?? '',
    'nib' => $c->nib ?? '',
    'pic_name' => $c->pic_name ?? '',
    'phone' => $c->phone ?? '',
    'email' => $c->email ?? '',
    'city' => $c->city ?? '',
    'payment_terms_days' => $c->payment_terms_days ?? 14,
    'credit_limit_idr' => $c->credit_limit_idr ?? 0,
    'surat_kuasa_expired_at' => $c->surat_kuasa_expired_at ? $c->surat_kuasa_expired_at->format('Y-m-d') : '',
    'address' => $c->address ?? '',
    'notes' => $c->notes ?? '',
])) }};

function crmClientManager() {
    return {
        activeTab: @js($currentTab),
        showCreateClientModal: false,
        showEditClientModal: false,
        showDetailClientModal: false,
        detailLoading: false,
        detailClient: null,
        editClient: {
            id: '', name: '', client_type: 'IMPORTIR_UMUM', npwp: '', nib: '',
            pic_name: '', phone: '', email: '', city: '',
            payment_terms_days: 14, credit_limit_idr: 0,
            surat_kuasa_expired_at: '', address: '', notes: '',
        },
        openEditClient(id) {
            const row = (window.__crmClients || {})[id];
            if (!row) return;
            this.editClient = { ...row };
            this.showEditClientModal = true;
        },
        async openDetailClient(id) {
            this.showDetailClientModal = true;
            this.detailLoading = true;
            this.detailClient = null;
            try {
                const res = await fetch('/crm/clients/' + id, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json();
                this.detailClient = json.data || null;
            } catch (e) {
                this.detailClient = null;
            } finally {
                this.detailLoading = false;
            }
        }
    };
}
</script>
@endsection

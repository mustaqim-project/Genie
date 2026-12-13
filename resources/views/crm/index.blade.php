@extends('layouts.app')

@section('title', 'Customer Master & CRM')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="crmClientManager()"
     @keydown.escape.window="showCreateClientModal = false; showEditClientModal = false; showDetailClientModal = false">

    <!-- 1. BENTO HEADER & ACTIONS -->
    <x-module-header
        title="Customer Master & CRM"
        subtitle="Direktori resmi importir/eksportir, kontak PIC, gudang pengiriman, pipeline penjualan, dan manajemen relasi klien."
        badge="Customer Directory"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Master Data', 'url' => route('dashboard')],
            ['label' => 'Customer Master'],
        ]"
    >
        <x-slot name="actions">
            @canany(['crm.manage', 'document.create'])
            <button type="button" @click="openCreateClient()"
                class="btn-apple-filled !h-9 !px-3.5 text-xs flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Tambah Klien Baru</span>
            </button>
            @endcanany

            <x-action-menu label="Navigasi & Export" size="md">
                <a href="{{ route('crm.quotations.index') }}" class="flex items-center gap-2 px-3.5 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                    <i data-lucide="file-text" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400"></i>
                    <span>Kelola Quotation</span>
                </a>
                <a href="{{ route('crm.sales-visits.index') }}" class="flex items-center gap-2 px-3.5 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                    <i data-lucide="map-pin" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                    <span>Kunjungan Sales</span>
                </a>
                <a href="{{ route('inbox.index') }}" class="flex items-center gap-2 px-3.5 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                    <i data-lucide="message-square" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                    <span>Kotak Masuk Terpadu</span>
                </a>
                <div class="my-1 border-t border-black/[0.06] dark:border-white/[0.08]"></div>
                <a href="{{ route('crm.clients.export', ['search' => request('search'), 'client_status' => request('client_status'), 'client_type' => request('client_type')]) }}"
                   class="flex items-center gap-2 px-3.5 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                    <i data-lucide="download" class="w-3.5 h-3.5 text-slate-500"></i>
                    <span>Export CSV Klien</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- 2. QUICK ACCESS HUB (OMNICHANNEL DEDICATED MODULES) -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <a href="{{ route('inbox.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-2.5">
                        <span class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <i data-lucide="message-square" class="w-4 h-4"></i>
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300">
                            Omnichannel
                        </span>
                    </div>
                    <div class="font-semibold text-slate-900 dark:text-white text-sm group-hover:text-emerald-700 dark:group-hover:text-emerald-400 transition-colors">Kotak Masuk Terpadu</div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">Percakapan WhatsApp WABA dan interaksi komentar atau DM media sosial dalam satu meja respon.</p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-black/[0.05] dark:border-white/[0.06] flex items-center justify-between text-xs font-medium text-emerald-600 dark:text-emerald-400">
                    <span>Buka Pesan Masuk</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform"></i>
                </div>
            </a>

            <a href="{{ route('whatsapp.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-2.5">
                        <span class="w-8 h-8 rounded-lg bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center">
                            <i data-lucide="message-circle" class="w-4 h-4"></i>
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-700 dark:text-emerald-300 tabular-nums">
                            Tier 10K/hari
                        </span>
                    </div>
                    <div class="font-semibold text-slate-900 dark:text-white text-sm group-hover:text-emerald-700 dark:group-hover:text-emerald-400 transition-colors">WhatsApp WABA Cockpit</div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">Kampanye siaran jadwal kapal dan template resmi yang disetujui Meta.</p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-black/[0.05] dark:border-white/[0.06] flex items-center justify-between text-xs font-medium text-emerald-600 dark:text-emerald-400">
                    <span>Kelola Broadcast WABA</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform"></i>
                </div>
            </a>

            <a href="{{ route('social-media.index') }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-2.5">
                        <span class="w-8 h-8 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                            <i data-lucide="share-2" class="w-4 h-4"></i>
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sky-500/10 text-sky-700 dark:text-sky-300">
                            Multi-Kanal
                        </span>
                    </div>
                    <div class="font-semibold text-slate-900 dark:text-white text-sm group-hover:text-sky-700 dark:group-hover:text-sky-400 transition-colors">Media Sosial Resmi</div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">Komposer feed dua kolom dengan pratinjau langsung untuk LinkedIn, IG, FB, dan TikTok.</p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-black/[0.05] dark:border-white/[0.06] flex items-center justify-between text-xs font-medium text-sky-600 dark:text-sky-400">
                    <span>Buka Komposer Feed</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform"></i>
                </div>
            </a>

            <a href="{{ route('setting.index', ['tab' => 'waba']) }}" class="group p-4 sm:p-5 hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors flex flex-col justify-between">
                <div>
                    <div class="flex items-center justify-between mb-2.5">
                        <span class="w-8 h-8 rounded-lg bg-slate-500/10 text-slate-600 dark:text-slate-300 flex items-center justify-center">
                            <i data-lucide="settings" class="w-4 h-4"></i>
                        </span>
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold bg-black/[0.05] dark:bg-white/[0.08] text-slate-600 dark:text-slate-300">
                            Konfigurasi
                        </span>
                    </div>
                    <div class="font-semibold text-slate-900 dark:text-white text-sm group-hover:text-slate-700 dark:group-hover:text-slate-200 transition-colors">Pengaturan Gateway & API</div>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 line-clamp-2">Kredensial Meta WABA, token verifikasi webhook, dan pemicu kirim otomatis dokumen pabean.</p>
                </div>
                <div class="mt-3 pt-2.5 border-t border-black/[0.05] dark:border-white/[0.06] flex items-center justify-between text-xs font-medium text-slate-600 dark:text-slate-300">
                    <span>Konfigurasi di Setting</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5 group-hover:translate-x-0.5 transition-transform"></i>
                </div>
            </a>
        </div>
    </div>

    <!-- 3. PIPELINE STAGES & ENTERPRISE CRM CLV METRIC STRIP -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] border-b border-black/[0.06] dark:border-white/[0.08]">
            <div class="p-4">
                <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 block">1. Lead Masuk (Inquiry)</span>
                <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">4 Calon Importir</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tanya freight rate FCL Shanghai-Jkt &amp; izin Lartas</p>
            </div>
            <div class="p-4">
                <span class="text-[11px] font-semibold text-sky-600 dark:text-sky-400 block">2. Kualifikasi &amp; Cek Lartas</span>
                <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">2 Dokumen Aju</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Komoditas kosmetik &amp; mesin presisi (Verifikasi LS)</p>
            </div>
            <div class="p-4">
                <span class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 block">3. Penawaran (Quotation)</span>
                <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">3 Penawaran Aktif</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5"><a href="{{ route('crm.quotations.index') }}" class="text-sky-600 dark:text-sky-400 hover:underline font-medium">Buka modul penawaran harga &rarr;</a></p>
            </div>
            <div class="p-4">
                <span class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 block">4. Surat Kuasa PPJK Terbit</span>
                <div class="text-lg font-bold text-slate-900 dark:text-white mt-1 tabular-nums">6 Klien Aktif</div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Siap order kontainer &amp; PIB/PEB terhubung CEISA</p>
            </div>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] bg-slate-50/50 dark:bg-white/[0.02]">
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Nilai Pipeline Penawaran</div>
                <div class="text-lg font-bold font-mono text-sky-700 dark:text-sky-400 mt-1 tabular-nums">Rp {{ number_format($pipelineAnalytics['pipeline_value_idr'], 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $pipelineAnalytics['quotations_sent'] }} Terkirim &bull; {{ $pipelineAnalytics['quotations_accepted'] }} Disetujui</div>
            </div>
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Sales Order Terkonfirmasi</div>
                <div class="text-lg font-bold font-mono text-emerald-700 dark:text-emerald-400 mt-1 tabular-nums">Rp {{ number_format($pipelineAnalytics['confirmed_value_idr'], 0, ',', '.') }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $pipelineAnalytics['sales_orders_confirmed'] }} / {{ $pipelineAnalytics['sales_orders_total'] }} SO</div>
            </div>
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Quotation Win Rate</div>
                <div class="text-2xl font-bold text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">{{ $pipelineAnalytics['win_rate_pct'] }}%</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">Dari {{ $pipelineAnalytics['quotations_total'] }} penawaran</div>
            </div>
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Surat Kuasa PPJK (&lt;30 hr)</div>
                <div class="text-2xl font-bold {{ $pipelineAnalytics['expiring_sk_count'] > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-400 dark:text-slate-500' }} mt-1 tabular-nums">{{ $pipelineAnalytics['expiring_sk_count'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Klien perlu pembaruan legal</div>
            </div>
        </div>
    </div>

    <!-- 4. TABEL DAFTAR KLIEN IMPORTIR & EKSPORTIR -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div>
                <h2 class="font-semibold text-slate-900 dark:text-white text-sm sm:text-base">Master Klien (Importir, Eksportir &amp; Mitra PPJK)</h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                    Total <strong>{{ $clientStats['total'] ?? $clients->total() }}</strong> klien &bull; <strong>{{ $clientStats['active'] ?? 0 }}</strong> aktif &bull; Pengelolaan profil, TOP kredit, Surat Kuasa PPJK &amp; CLV.
                </p>
            </div>
            <form method="GET" action="{{ route('crm.index') }}" class="flex flex-wrap items-center gap-2">
                <input type="text" name="search" value="{{ request('search') }}" aria-label="Cari klien" placeholder="Cari nama, kode, NPWP, kota..." class="input-apple !h-9 !text-xs w-full sm:w-52">
                <select name="client_type" aria-label="Filter tipe klien" class="input-apple !h-9 !py-1 !text-xs w-full sm:w-36">
                    <option value="">Semua Tipe</option>
                    @foreach(\App\Models\Client::CLIENT_TYPES as $tKey => $tLabel)
                        <option value="{{ $tKey }}" {{ request('client_type') === $tKey ? 'selected' : '' }}>{{ $tLabel }}</option>
                    @endforeach
                </select>
                <select name="client_status" aria-label="Filter status klien" class="input-apple !h-9 !py-1 !text-xs w-full sm:w-32">
                    <option value="">Semua Status</option>
                    <option value="active" {{ request('client_status') === 'active' ? 'selected' : '' }}>Aktif</option>
                    <option value="inactive" {{ request('client_status') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
                </select>
                <button type="submit" class="btn-apple-gray !h-9 !px-3.5 !text-xs cursor-pointer">Filter</button>
            </form>
        </div>

        <div class="table-responsive">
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
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button" @click="openDetailClient('{{ $client->id }}')"
                                            class="btn-apple-gray !h-8 !px-2.5 !text-[11px] cursor-pointer" title="Detail, CLV &amp; Upload Legalitas">
                                        Detail
                                    </button>
                                    <x-action-menu size="sm" title="Aksi lainnya untuk {{ $client->name }}">
                                        @can('crm.manage')
                                        <button type="button" @click="openEditClient('{{ $client->id }}')"
                                                class="w-full flex items-center gap-2 px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] cursor-pointer">
                                            <i data-lucide="pencil" class="w-3.5 h-3.5 text-slate-500"></i>
                                            <span>Edit Data Klien</span>
                                        </button>
                                        @endcan
                                        @if($client->email)
                                            <a href="{{ route('email-center.index', ['account' => 'document', 'compose' => 1, 'to' => $client->email, 'subject' => 'Korespondensi ' . $client->name]) }}"
                                               class="flex items-center gap-2 px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                                                <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                                                <span>Kirim Email</span>
                                            </a>
                                        @endif
                                        <a href="{{ route('inbox.index') }}"
                                           class="flex items-center gap-2 px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06]">
                                            <i data-lucide="message-square" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                                            <span>Kotak Masuk Chat</span>
                                        </a>
                                        @can('crm.manage')
                                        <div class="my-1 border-t border-black/[0.06] dark:border-white/[0.08]"></div>
                                        <form action="{{ route('crm.clients.toggle-status', $client->id) }}" method="POST">
                                            @csrf
                                            @method('PATCH')
                                            <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-xs text-slate-700 dark:text-slate-200 hover:bg-black/[0.04] dark:hover:bg-white/[0.06] cursor-pointer">
                                                <i data-lucide="{{ $client->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600 dark:text-amber-400"></i>
                                                <span>{{ $client->is_active ? 'Nonaktifkan Klien' : 'Aktifkan Klien' }}</span>
                                            </button>
                                        </form>
                                        <form action="{{ route('crm.clients.destroy', $client->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Pindahkan klien {{ addslashes($client->name) }} ke Recycle Bin?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-xs text-rose-600 dark:text-rose-400 hover:bg-rose-500/10 cursor-pointer">
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                <span>Hapus ke Recycle Bin</span>
                                            </button>
                                        </form>
                                        @endcan
                                    </x-action-menu>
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
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div>
                <h3 class="font-semibold text-slate-900 dark:text-white text-sm sm:text-base">Aktivitas Shipment &amp; Status Dokumen Kepabeanan Terkini</h3>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Riwayat pergerakan kargo impor/ekspor yang dipantau dari respon Bea Cukai CEISA 4.0.</p>
            </div>
            <span class="text-xs text-slate-400 dark:text-slate-500 font-mono shrink-0">Log Terbaru</span>
        </div>

        <div class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
            @forelse($recentShipments as $shipment)
                <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 hover:bg-black/[0.015] dark:hover:bg-white/[0.025] transition-colors">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-lg bg-sky-500/10 text-sky-600 dark:text-sky-400 flex items-center justify-center font-bold text-xs shrink-0">
                            PIB
                        </div>
                        <div>
                            <div class="font-semibold text-slate-900 dark:text-white text-xs font-mono">{{ $shipment->nomor_aju }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">
                                Mitra Luar Negeri: <strong class="text-slate-700 dark:text-slate-200">{{ $shipment->nama_mitra_luar_negeri ?: 'Overseas Shipper' }}</strong>
                                ({{ $shipment->negara_mitra_luar_negeri ?: 'CN' }})
                            </div>
                        </div>
                    </div>

                    <div class="flex items-center justify-between sm:justify-end gap-3 text-left sm:text-right">
                        <div>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ str_contains(strtolower($shipment->status_terakhir ?? ''), 'sppb') ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300' }}">
                                {{ $shipment->status_terakhir ?: 'Billing Terbit' }}
                            </span>
                            <div class="text-[11px] text-slate-400 dark:text-slate-500 font-mono mt-1 tabular-nums">
                                {{ $shipment->created_at ? $shipment->created_at->diffForHumans() : 'Hari ini' }}
                            </div>
                        </div>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400 dark:text-slate-500 text-xs">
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
             class="fixed inset-0 bg-black/50 dark:bg-black/70"
             @click="showCreateClientModal = false"
             aria-hidden="true"></div>

        <div x-show="showCreateClientModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-6 sm:translate-y-0 sm:scale-95"
             class="app-modal-dialog app-modal-dialog-lg relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-2xl sm:rounded-2xl border border-black/[0.08] dark:border-white/[0.1] shadow-xl p-5 sm:p-6 text-xs max-h-[90vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">

            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-1 mb-3"></div>

            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Data Klien / Pemilik Barang</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Pendaftaran importir/eksportir beserta unggah beberapa berkas legalitas sekaligus</p>
                </div>
                <button type="button" @click="showCreateClientModal = false" aria-label="Tutup modal tambah klien" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form id="form-create-client" action="{{ route('crm.clients.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf

                @include('crm.partials._client_form_fields', ['mode' => 'create'])
                @include('crm.partials._client_legal_upload', ['mode' => 'create', 'canUpload' => true])

                <div class="pt-3 border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-2">
                    <button type="button" @click="showCreateClientModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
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
    <div x-show="showEditClientModal"
         class="fixed inset-0 z-[210] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         x-cloak>
        <div class="fixed inset-0 bg-black/50 dark:bg-black/70" @click="showEditClientModal = false" aria-hidden="true"></div>
        <div class="app-modal-dialog app-modal-dialog-lg relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-2xl sm:rounded-2xl border border-black/[0.08] dark:border-white/[0.1] shadow-xl p-5 sm:p-6 text-xs max-h-[90vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-4"></div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Profil &amp; Legalitas Klien</h3>
                    <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5" x-text="(editClient.name || '') + (editClient.code ? ' • ' + editClient.code : '')"></p>
                </div>
                <button type="button" @click="showEditClientModal = false" aria-label="Tutup modal edit klien" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>

            <form id="form-edit-client" :action="'/crm/clients/' + editClient.id" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                @method('PUT')

                @include('crm.partials._client_form_fields', ['mode' => 'edit', 'modelVar' => 'editClient'])
                @include('crm.partials._client_legal_upload', ['mode' => 'edit', 'modelVar' => 'editClient', 'canUpload' => true])

                <div class="flex justify-end gap-2 pt-3 border-t border-slate-100 dark:border-white/10">
                    <button type="button" @click="showEditClientModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Simpan Perubahan</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan

    <!-- 8. MODAL DETAIL & LEGALITAS KLIEN -->
    @php
        $canUploadLegalDetail = \Illuminate\Support\Facades\Gate::any(['crm.manage', 'document.create', 'document.edit']);
    @endphp
    <div x-show="showDetailClientModal"
         class="fixed inset-0 z-[210] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         x-cloak>
        <div class="fixed inset-0 bg-black/50 dark:bg-black/70" @click="showDetailClientModal = false" aria-hidden="true"></div>
        <div class="app-modal-dialog app-modal-dialog-lg relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-2xl sm:rounded-2xl border border-black/[0.08] dark:border-white/[0.1] shadow-xl p-5 sm:p-6 text-xs max-h-[90vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto -mt-2 mb-4"></div>

            <div class="flex items-center justify-between pb-3 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white" x-text="detailClient ? detailClient.name : 'Detail Klien'"></h3>
                    <p class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5" x-text="detailClient ? (detailClient.code + ' • ' + (detailClient.client_type_label || '')) : ''"></p>
                </div>
                <div class="flex items-center gap-2">
                    @can('crm.manage')
                    <button type="button"
                            x-show="detailClient"
                            @click="const cur = detailClient; showDetailClientModal = false; openEditClient(cur.id, cur);"
                            class="btn-apple-gray !h-8 !px-3 !text-xs cursor-pointer">
                        <i data-lucide="pencil" class="w-3.5 h-3.5"></i>
                        <span>Edit Klien</span>
                    </button>
                    @endcan
                    <button type="button" @click="showDetailClientModal = false" aria-label="Tutup modal detail klien" class="btn-apple-gray !p-1.5 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4"></i></button>
                </div>
            </div>

            <div x-show="detailLoading" class="py-8 text-center text-slate-400">Memuat detail &amp; dokumen legalitas klien...</div>

            <template x-if="!detailLoading && detailClient">
                <div class="space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-3 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl border border-black/[0.06] dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.03] overflow-hidden">
                        <div class="p-3">
                            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Shipment</div>
                            <div class="text-lg font-bold font-mono text-slate-900 dark:text-white tabular-nums" x-text="detailClient.shipments_count || 0"></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Invoice</div>
                            <div class="text-lg font-bold font-mono text-slate-900 dark:text-white tabular-nums" x-text="detailClient.invoices_count || 0"></div>
                        </div>
                        <div class="p-3">
                            <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">CLV (Rp)</div>
                            <div class="text-base font-bold font-mono text-sky-600 dark:text-sky-400 tabular-nums" x-text="'Rp ' + new Intl.NumberFormat('id-ID').format(Number(detailClient.clv_idr || 0))"></div>
                        </div>
                    </div>

                    @include('crm.partials._client_form_fields', ['mode' => 'detail', 'modelVar' => 'detailClient'])

                    @if($canUploadLegalDetail)
                        <form id="form-detail-legal-upload"
                              :action="'/crm/clients/' + detailClient.id + '/upload-legal'"
                              method="POST"
                              enctype="multipart/form-data"
                              class="space-y-3">
                            @csrf
                            @include('crm.partials._client_legal_upload', ['mode' => 'detail', 'modelVar' => 'detailClient', 'canUpload' => true])
                            <div class="flex justify-end">
                                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                                    <i data-lucide="upload" class="w-3.5 h-3.5"></i>
                                    <span>Unggah Legalitas Terpilih</span>
                                </button>
                            </div>
                        </form>
                    @else
                        @include('crm.partials._client_legal_upload', ['mode' => 'detail', 'modelVar' => 'detailClient', 'canUpload' => false])
                    @endif

                    @can('crm.manage')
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
                            <input type="text" name="name" required aria-label="Nama PIC" placeholder="Nama PIC *" class="input-apple !h-9 !text-xs">
                            <input type="text" name="position" aria-label="Jabatan PIC" placeholder="Jabatan" class="input-apple !h-9 !text-xs">
                            <input type="text" name="phone" aria-label="Nomor WhatsApp atau Telepon PIC" placeholder="No. WA/Telp" class="input-apple !h-9 !text-xs">
                            <input type="email" name="email" aria-label="Email PIC" placeholder="Email" class="input-apple !h-9 !text-xs">
                            <button type="submit" class="btn-apple-filled !h-9 !text-xs cursor-pointer">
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
                            <input type="text" name="name" required aria-label="Nama Gudang" placeholder="Nama Gudang *" class="input-apple !h-9 !text-xs">
                            <input type="text" name="address" required aria-label="Alamat Lengkap Gudang" placeholder="Alamat Lengkap *" class="input-apple !h-9 !text-xs sm:col-span-2">
                            <input type="text" name="city" aria-label="Kota Gudang" placeholder="Kota" class="input-apple !h-9 !text-xs">
                            <button type="submit" class="btn-apple-filled !h-9 !text-xs cursor-pointer">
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
    'code' => $c->code,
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
    'kyc_status' => $c->kyc_status ?? 'PENDING',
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
            id: '', code: '', name: '', client_type: 'IMPORTIR_UMUM', npwp: '', nib: '',
            pic_name: '', phone: '', email: '', city: '',
            payment_terms_days: 14, credit_limit_idr: 0,
            surat_kuasa_expired_at: '', address: '', notes: '',
            kyc_status: 'PENDING', legal_files: [], legal_completeness: null,
        },
        init() {
            const params = new URLSearchParams(window.location.search);
            const cid = params.get('client_id');
            if (cid) {
                this.openDetailClient(cid);
            }
        },
        openCreateClient() {
            const form = document.getElementById('form-create-client');
            if (form) form.reset();
            this.showCreateClientModal = true;
        },
        async openEditClient(id, prefetched = null) {
            const form = document.getElementById('form-edit-client');
            if (form) {
                form.querySelectorAll('input[type="file"]').forEach((el) => {
                    el.value = '';
                });
            }
            const row = (window.__crmClients || {})[id];
            if (prefetched) {
                this.editClient = {
                    ...(row || {}),
                    id: prefetched.id || id,
                    code: prefetched.code || (row ? row.code : ''),
                    name: prefetched.name ?? (row ? row.name : ''),
                    client_type: prefetched.client_type || (row ? row.client_type : 'IMPORTIR_UMUM'),
                    npwp: prefetched.npwp ?? '',
                    nib: prefetched.nib ?? '',
                    pic_name: prefetched.pic_name ?? '',
                    phone: prefetched.phone ?? '',
                    email: prefetched.email ?? '',
                    city: prefetched.city ?? '',
                    payment_terms_days: prefetched.payment_terms_days ?? 14,
                    credit_limit_idr: prefetched.credit_limit_idr ?? 0,
                    surat_kuasa_expired_at: prefetched.surat_kuasa_expired_at_input ?? (row ? row.surat_kuasa_expired_at : ''),
                    address: prefetched.address ?? '',
                    notes: prefetched.notes ?? '',
                    kyc_status: prefetched.kyc_status || 'PENDING',
                    legal_files: Array.isArray(prefetched.legal_files) ? prefetched.legal_files : [],
                    legal_completeness: prefetched.legal_completeness || null,
                };
                this.showEditClientModal = true;
                return;
            }
            if (!row) return;
            this.editClient = {
                ...row,
                legal_files: [],
                legal_completeness: null,
            };
            this.showEditClientModal = true;
            try {
                const res = await fetch('/crm/clients/' + id, {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' }
                });
                const json = await res.json();
                if (json && json.data) {
                    this.editClient = {
                        ...this.editClient,
                        legal_files: Array.isArray(json.data.legal_files) ? json.data.legal_files : [],
                        legal_completeness: json.data.legal_completeness || null,
                        kyc_status: json.data.kyc_status || this.editClient.kyc_status,
                        surat_kuasa_expired_at: json.data.surat_kuasa_expired_at_input ?? this.editClient.surat_kuasa_expired_at,
                    };
                }
            } catch (e) {
            }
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

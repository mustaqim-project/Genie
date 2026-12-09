@extends('layouts.app')

@section('title', 'Tim DO — Tracing & Delivery Order Pelayaran')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Manajemen Delivery Order & Pelayaran"
        subtitle="Email DO dengan body & subjek editable + multi-CC bebas, edit ETA, upload fleksibel + bundel 1 PDF, Surat Tugas DO & SPJM, serta pengajuan pembayaran."
        badge="Penebusan DO, ETA & Pembayaran"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Core Bisnis'],
            ['label' => 'Tim DO'],
        ]"
    >
        <x-slot name="actions">
            <x-contextual-email-trigger account-code="do" linked-module="do" linkable-type="App\Models\Shipment" label="Email Center DO" />
            <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Dokumen</span>
            </a>
            <x-action-menu label="Lainnya" size="md" :width="235">
                <a href="{{ route('reports.workflow-kpi.index') }}" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>KPI Workflow Per Step</span>
                </a>
                <a href="{{ route('crm.index') }}" class="action-menu-item">
                    <i data-lucide="building-2" class="w-4 h-4 text-emerald-500 shrink-0"></i>
                    <span>Daftar Customer &amp; KYC</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    {{-- Peringatan Operasional Free Time & SPJM (Tenang & Terintegrasi) --}}
    <div class="rounded-xl bg-amber-50/70 dark:bg-amber-950/20 border border-amber-200/80 dark:border-amber-800/40 px-4 py-3 text-[13px] text-amber-900 dark:text-amber-200 flex items-start gap-3">
        <i data-lucide="alert-triangle" aria-hidden="true" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
        <p class="leading-relaxed">
            <strong class="font-semibold">Monitoring Free Time &amp; SPJM:</strong> Kontainer wajib ditebus sebelum masa free time habis. Jika proyek berstatus <strong class="font-semibold">SPJM / Jalur Merah</strong>, terbitkan Surat Tugas SPJM untuk tim lapangan.
        </p>
    </div>

    {{-- Monitoring Masa Berlaku Valid DO (Neutral Surface + Grouped Inset List, Tanpa Card Nesting) --}}
    @php
        $summaryExpired = (int) ($validDoSummary['expired_count'] ?? 0);
        $summaryCritical = (int) ($validDoSummary['critical_count'] ?? 0);
        $summaryWarning = (int) ($validDoSummary['warning_count'] ?? 0);
        $summaryMissing = (int) ($validDoSummary['missing_date_count'] ?? 0);
        $hasValidDoAlert = ($summaryExpired + $summaryCritical + $summaryWarning + $summaryMissing) > 0;
        $activeValidStatus = request('valid_do_status');
    @endphp
    <section aria-labelledby="valid-do-monitoring-heading" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $hasValidDoAlert ? 'border-rose-200/90 dark:border-rose-900/60' : 'border-black/[0.08] dark:border-white/[0.1]' }} shadow-2xs p-4 sm:p-5 space-y-4">
        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-start gap-3 min-w-0">
                <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $hasValidDoAlert ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400' : 'bg-emerald-50 text-emerald-600 dark:bg-emerald-950/50 dark:text-emerald-400' }}">
                    <i data-lucide="{{ $hasValidDoAlert ? 'alarm-clock' : 'shield-check' }}" aria-hidden="true" class="w-4 h-4"></i>
                </div>
                <div class="min-w-0">
                    <h2 id="valid-do-monitoring-heading" class="text-[14px] font-semibold text-slate-900 dark:text-white leading-snug">
                        Monitoring Masa Berlaku Valid DO &amp; Persiapan Perpanjangan DO
                    </h2>
                    <p class="text-[12px] text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                        Tanggal Valid DO wajib dicatat saat upload Valid DO agar tim siap mengajukan perpanjangan DO (kembali ke Step 3) sebelum masa berlaku habis.
                    </p>
                </div>
            </div>

            {{-- Horizontal Snap Pill Strip on Mobile / Clean Filter Pills on Desktop --}}
            <div class="flex items-center gap-2 overflow-x-auto snap-x pb-1 lg:pb-0 text-[12px] font-medium tabular-nums shrink-0">
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expired'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expired' ? 'bg-rose-600 text-white border-rose-600 font-semibold' : ($summaryExpired > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expired' ? 'bg-white' : ($summaryExpired > 0 ? 'bg-rose-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                    <span>Expired: {{ $summaryExpired }}</span>
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expiring'])) }}"
                   class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'expiring' ? 'bg-amber-600 text-white border-amber-600 font-semibold' : (($summaryCritical + $summaryWarning) > 0 ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                    <span class="w-1.5 h-1.5 rounded-full {{ $activeValidStatus === 'expiring' ? 'bg-white' : (($summaryCritical + $summaryWarning) > 0 ? 'bg-amber-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                    <span>&le; 3 Hari: {{ $summaryCritical + $summaryWarning }} (Kritis &le;24j: {{ $summaryCritical }})</span>
                </a>
                @if($summaryMissing > 0)
                    <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'missing_date'])) }}"
                       class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $activeValidStatus === 'missing_date' ? 'bg-indigo-600 text-white border-indigo-600 font-semibold' : 'bg-indigo-50 text-indigo-800 border-indigo-200 hover:bg-indigo-100 dark:bg-indigo-950/40 dark:text-indigo-200 dark:border-indigo-800/60' }}">
                        <span>Tanpa Tgl Valid: {{ $summaryMissing }}</span>
                    </a>
                @endif
                @if($activeValidStatus)
                    <a href="{{ route('core.do.index', request()->except('valid_do_status', 'page')) }}"
                       class="snap-start inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap shrink-0">
                        <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </div>
        </div>

        @if(($expiringDoAlerts ?? collect())->isNotEmpty())
            <div class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden bg-slate-50/60 dark:bg-white/[0.02]">
                @foreach($expiringDoAlerts as $alertShp)
                    @php
                        $isPastAlert = $alertShp->do_expired_at->isPast();
                        $hoursLeft = (int) now()->diffInHours($alertShp->do_expired_at, false);
                        $alertRecipient = $alertShp->do_email_recipient ?? ($alertShp->shippingVendor?->pic_email ?? $alertShp->shippingVendor?->email ?? '');
                        $alertExtPayload = [
                            'id' => (string) $alertShp->id,
                            'project_no' => (string) ($alertShp->project_no ?? '-'),
                            'bl' => (string) ($alertShp->nomor_bl_awb ?? '-'),
                            'nomor_do' => (string) ($alertShp->nomor_do ?? $alertShp->do_number ?? ''),
                            'current_expired' => $alertShp->do_expired_at->format('d/m/Y H:i'),
                            'default_next_expired' => $alertShp->do_expired_at->copy()->addDays(5)->format('Y-m-d\TH:i'),
                            'recipient' => (string) $alertRecipient,
                            'vendor_name' => (string) ($alertShp->shippingVendor?->name ?? 'Pelayaran'),
                            'client_name' => (string) ($alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer'),
                            'extensions' => ($alertShp->doExtensions ?? collect())->sortBy('extension_no')->map(fn ($ext) => [
                                'id' => (string) $ext->id,
                                'no' => (int) $ext->extension_no,
                                'status' => (string) $ext->status,
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d\TH:i') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y H:i') : '-',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y H:i') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all(),
                        ];
                        $alertExtPayloadJson = htmlspecialchars(json_encode($alertExtPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                    @endphp
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-3.5 py-2.5">
                        <div class="min-w-0 space-y-0.5">
                            <div class="flex items-center gap-2 flex-wrap">
                                <a href="{{ route('core.document.show', $alertShp->id) }}" class="font-mono font-semibold text-[13px] text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $alertShp->project_no }}</a>
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold tabular-nums {{ $isPastAlert ? 'bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200' : 'bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200' }}">
                                    {{ $isPastAlert ? 'EXPIRED' : ($hoursLeft <= 24 ? "KRITIS ({$hoursLeft}j)" : 'ALERT SEGERA HABIS') }}
                                </span>
                            </div>
                            <div class="text-[12px] text-slate-600 dark:text-slate-300 truncate">
                                {{ $alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer' }} &bull; Valid DO s/d <strong class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">{{ $alertShp->do_expired_at->format('d/m/Y H:i') }}</strong>
                            </div>
                        </div>
                        <button type="button"
                                data-do-extension="{!! $alertExtPayloadJson !!}"
                                onclick="openDoExtensionModalFromBtn(this)"
                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] shrink-0 whitespace-nowrap cursor-pointer">
                            <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Perpanjang DO</span>
                        </button>
                    </div>
                @endforeach
            </div>
        @endif
    </section>

    {{-- Antrian Shipment Tim DO --}}
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs overflow-hidden flex flex-col">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-3">
            <div class="flex items-center gap-2.5 min-w-0">
                <h2 class="font-semibold text-[14px] text-slate-900 dark:text-white truncate">Antrian Shipment Tim DO</h2>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] bg-slate-100 dark:bg-white/[0.08] text-slate-700 dark:text-slate-200 font-mono font-medium tabular-nums shrink-0">{{ $shipments->total() }} Data</span>
            </div>
            <form method="GET" action="{{ route('core.do.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
                <select name="jenis" aria-label="Filter Jenis Layanan" onchange="this.form.submit()" class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    <option value="">Semua Jenis (PIB &amp; PEB)</option>
                    <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>PIB Impor (BC 2.0)</option>
                    <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>PEB Ekspor (BC 3.0)</option>
                </select>
                <select name="vendor_id" aria-label="Filter Maskapai Pelayaran" onchange="this.form.submit()" class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    <option value="">Semua Pelayaran</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" {{ request('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                    @endforeach
                </select>
                <select name="valid_do_status" aria-label="Filter Masa Berlaku DO" onchange="this.form.submit()" class="min-h-[44px] sm:min-h-[38px] px-3 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-slate-900 dark:text-white text-[12px] focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    <option value="">Semua Masa Berlaku DO</option>
                    <option value="expiring" {{ request('valid_do_status') === 'expiring' ? 'selected' : '' }}>Alert Valid DO (&le; 3 Hari / Expired)</option>
                    <option value="expired" {{ request('valid_do_status') === 'expired' ? 'selected' : '' }}>DO Sudah Expired</option>
                    <option value="missing_date" {{ request('valid_do_status') === 'missing_date' ? 'selected' : '' }}>DO Rilis Tanpa Tgl Valid</option>
                </select>
                @if(request()->filled('jenis') || request()->filled('vendor_id') || request()->filled('valid_do_status'))
                    <a href="{{ route('core.do.index') }}" class="inline-flex items-center gap-1 min-h-[38px] px-2.5 rounded-xl text-[12px] font-medium text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap">
                        <i data-lucide="rotate-ccw" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </form>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full text-left text-[13px]">
                <thead class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">No. Proyek &amp; B/L</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Pelayaran &amp; ETA</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Status DO &amp; SPJM</th>
                        <th scope="col" class="py-3 px-4 whitespace-nowrap">Dokumen &amp; Pembayaran</th>
                        <th scope="col" class="py-3 px-4 text-right whitespace-nowrap">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @php
                        $companyProfile = \App\Support\CompanyProfile::get();
                        $doCompanyName = $companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO';
                        $doCompanyPhone = $companyProfile['phone'] ?? '+62 21 5299 8000';
                    @endphp
                    @forelse($shipments as $shp)
                        @php
                            $defaultRecipient = $shp->do_email_recipient ?? $shp->shippingVendor?->pic_email ?? $shp->shippingVendor?->email ?? '';
                            $etaInputVal = $shp->eta_date ? $shp->eta_date->format('Y-m-d\TH:i') : now()->addDays(2)->format('Y-m-d\TH:i');
                            $isSpjm = (bool) $shp->spjm_received || strtoupper((string) $shp->customs_channel) === 'MERAH';
                            $vesselLabel = trim(($shp->nama_kapal ?? '') . ($shp->voyage_no ? ' / ' . $shp->voyage_no : '')) ?: ($shp->vessel_name ?? '-');
                            $doEmailPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'recipient' => (string) $defaultRecipient,
                                'bl' => (string) ($shp->nomor_bl_awb ?? ''),
                                'eta' => (string) $etaInputVal,
                                'eta_display' => $shp->eta_date ? $shp->eta_date->format('d/m/Y H:i') : '-',
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Pelayaran'),
                                'vessel' => (string) $vesselLabel,
                                'container' => (string) ($shp->nomor_kontainer ?? '-'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Klien'),
                            ];
                            $doEmailPayloadJson = htmlspecialchars(json_encode($doEmailPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $matchedShippingAcc = $shp->client?->shippingAccounts
                                ? ($shp->client->shippingAccounts->firstWhere('shipping_vendor_id', $shp->shipping_vendor_id) ?? $shp->client->shippingAccounts->first())
                                : null;
                            $shippingAccStatus = $shp->do_shipping_account_status ?? $matchedShippingAcc?->account_status;
                            $normalizedAccOption = match ($shippingAccStatus) {
                                'ACTIVE', 'AVAILABLE' => 'AVAILABLE',
                                'PENDING_REG', 'MISSING_NEED_REG' => 'MISSING_NEED_REG',
                                'NOT_REQUIRED' => 'NOT_REQUIRED',
                                default => 'AVAILABLE',
                            };
                            $shippingAccountPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Klien'),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran')),
                                'account_status' => $normalizedAccOption,
                                'account_code' => (string) ($matchedShippingAcc?->account_code ?? ''),
                                'account_email' => (string) ($matchedShippingAcc?->account_email ?? ''),
                                'notes' => (string) ($matchedShippingAcc?->notes ?? ''),
                                'existing_accounts' => ($shp->client?->shippingAccounts ?? collect())->map(fn ($acc) => [
                                    'line' => (string) $acc->shipping_line_name,
                                    'code' => (string) ($acc->account_code ?? '-'),
                                    'email' => (string) ($acc->account_email ?? '-'),
                                    'status' => (string) $acc->account_status,
                                ])->values()->all(),
                            ];
                            $shippingAccountPayloadJson = htmlspecialchars(json_encode($shippingAccountPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $extensionsSummary = ($shp->doExtensions ?? collect())->sortBy('extension_no')->map(fn ($ext) => [
                                'id' => (string) $ext->id,
                                'no' => (int) $ext->extension_no,
                                'status' => (string) $ext->status,
                                'requested_expired' => $ext->requested_expired_at ? $ext->requested_expired_at->format('Y-m-d\TH:i') : '',
                                'requested_display' => $ext->requested_expired_at ? $ext->requested_expired_at->format('d/m/Y H:i') : '-',
                                'approved_display' => $ext->approved_expired_at ? $ext->approved_expired_at->format('d/m/Y H:i') : '-',
                                'reason' => (string) ($ext->reason ?? ''),
                                'valid_do_uploaded' => !empty($ext->valid_do_file_path),
                            ])->values()->all();

                            $doPaymentPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? ''),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'client_email' => (string) ($shp->client?->email ?? ''),
                                'do_expired_input' => $shp->do_expired_at ? $shp->do_expired_at->format('Y-m-d\TH:i') : '',
                                'do_docs' => $shp->doDocuments->filter(fn ($d) => in_array($d->doc_category, ['INVOICE_DO', 'EXTENSION_INVOICE', null, ''], true))->map(fn ($d) => [
                                    'id' => (string) $d->id,
                                    'label' => trim(($d->doc_category ? '[' . $d->doc_category . '] ' : '') . $d->title),
                                ])->values()->all(),
                                'extensions' => $extensionsSummary,
                            ];
                            $doPaymentPayloadJson = htmlspecialchars(json_encode($doPaymentPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');

                            $doExtensionPayload = [
                                'id' => (string) $shp->id,
                                'project_no' => (string) ($shp->project_no ?? '-'),
                                'bl' => (string) ($shp->nomor_bl_awb ?? '-'),
                                'nomor_do' => (string) ($shp->nomor_do ?? $shp->do_number ?? ''),
                                'current_expired' => $shp->do_expired_at ? $shp->do_expired_at->format('d/m/Y H:i') : 'Belum diset',
                                'default_next_expired' => ($shp->do_expired_at ? $shp->do_expired_at->copy()->addDays(5) : now()->addDays(7))->format('Y-m-d\TH:i'),
                                'recipient' => (string) $defaultRecipient,
                                'vendor_name' => (string) ($shp->shippingVendor?->name ?? 'Pelayaran'),
                                'client_name' => (string) ($shp->client?->nama_perusahaan ?? $shp->client?->name ?? 'Customer'),
                                'extensions' => $extensionsSummary,
                            ];
                            $doExtensionPayloadJson = htmlspecialchars(json_encode($doExtensionPayload, JSON_UNESCAPED_UNICODE), ENT_QUOTES, 'UTF-8');
                        @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02] transition-colors align-top">
                            <td class="py-3.5 px-4 min-w-[200px]">
                                <div class="flex flex-wrap items-center gap-1.5 font-mono">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $shp->project_no }}</a>
                                    @if($shp->jenis_layanan === 'EKSPORT_BC30')
                                        <span class="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/50">BC 3.0 PEB</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded-md text-[11px] font-semibold bg-sky-50 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50">BC 2.0 PIB</span>
                                    @endif
                                </div>
                                <div class="text-[12px] text-slate-600 dark:text-slate-300 font-mono mt-1 tabular-nums">BL: {{ $shp->nomor_bl_awb ?? '-' }}</div>
                                <div class="text-[12px] text-slate-500 dark:text-slate-400 truncate max-w-[240px]">{{ $shp->client?->nama_perusahaan ?? $shp->client?->name ?? '-' }}</div>
                            </td>
                            <td class="py-3.5 px-4 min-w-[210px]">
                                <div class="font-semibold text-slate-900 dark:text-white truncate max-w-[230px]">{{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}</div>
                                <div class="text-[12px] text-slate-500 dark:text-slate-400 font-mono truncate max-w-[230px]">{{ $defaultRecipient ?: 'Email belum diset' }}</div>
                                <div class="text-[12px] mt-1.5 flex items-center gap-2">
                                    <span class="font-mono text-slate-700 dark:text-slate-300 tabular-nums">ETA: {{ $shp->eta_date?->format('d/m/Y H:i') ?? 'TBA' }}</span>
                                    <button type="button"
                                            onclick="openEtaModal('{{ $shp->id }}', '{{ $etaInputVal }}')"
                                            class="text-[12px] font-medium text-[#0284c7] dark:text-[#38bdf8] hover:underline whitespace-nowrap cursor-pointer">Edit ETA</button>
                                </div>
                                <div class="mt-2">
                                    <button type="button"
                                            data-shipping-account="{!! $shippingAccountPayloadJson !!}"
                                            onclick="openShippingAccountModalFromBtn(this)"
                                            class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg text-[11px] font-medium cursor-pointer transition-colors whitespace-nowrap
                                                {{ in_array($shippingAccStatus, ['AVAILABLE', 'ACTIVE', 'NOT_REQUIRED'], true)
                                                    ? 'bg-emerald-50 text-emerald-800 border border-emerald-200 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60'
                                                    : (in_array($shippingAccStatus, ['MISSING_NEED_REG', 'PENDING_REG'], true)
                                                        ? 'bg-amber-50 text-amber-800 border border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-300 dark:border-amber-800/60'
                                                        : 'bg-slate-100 text-slate-700 border border-slate-200 hover:bg-slate-200/70 dark:bg-white/10 dark:text-slate-200 dark:border-white/10') }}">
                                        @if($shippingAccStatus === 'NOT_REQUIRED')
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>Tanpa Akun Khusus</span>
                                        @elseif(in_array($shippingAccStatus, ['AVAILABLE', 'ACTIVE'], true))
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>Akun Pelayaran OK</span>
                                        @elseif(in_array($shippingAccStatus, ['MISSING_NEED_REG', 'PENDING_REG'], true))
                                            <i data-lucide="alert-circle" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>Akun Pelayaran: Daftar Baru</span>
                                        @else
                                            <i data-lucide="user-check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>Cek Akun Pelayaran</span>
                                        @endif
                                    </button>
                                </div>
                            </td>
                            @php
                                $isClosedShipment = in_array($shp->status_tahap, ['TRAFFIC_GATE_OUT', 'DELIVERED_POD'], true);
                                $doHoursLeft = $shp->do_expired_at ? (int) now()->diffInHours($shp->do_expired_at, false) : null;
                                $doDaysLeft = $shp->do_expired_at ? (int) now()->diffInDays($shp->do_expired_at, false) : null;
                                $needsExtendAlert = $shp->do_expired_at && !$isClosedShipment && ($shp->do_expired_at->isPast() || $doDaysLeft <= 3);
                            @endphp
                            <td class="py-3.5 px-4 space-y-1.5 min-w-[220px]">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    @if($shp->status_do === 'DO_RELEASED' || $shp->do_is_released)
                                        <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-emerald-50 text-emerald-800 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/80 dark:border-emerald-800/60">
                                            <i data-lucide="check" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                            <span>DO RELEASED</span>
                                        </span>
                                    @elseif($shp->status_tahap === 'DO_PROCESSING' || $shp->do_email_sent_at)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80 dark:border-amber-800/60">
                                            DO PROCESSING
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-slate-100 text-slate-700 dark:bg-white/[0.08] dark:text-slate-200">
                                            ANTRIAN DO
                                        </span>
                                    @endif

                                    @if($isSpjm)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">
                                            WAJIB SPJM
                                        </span>
                                    @endif
                                </div>

                                @if(($shp->status_do === 'DO_RELEASED' || $shp->do_is_released) && ($shp->nomor_do || $shp->do_number))
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">No: {{ $shp->nomor_do ?? $shp->do_number }}</div>
                                @endif

                                @if($shp->do_expired_at)
                                    <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-mono tabular-nums">
                                        <span class="{{ $shp->do_expired_at->isPast() ? 'text-rose-700 dark:text-rose-400 font-semibold' : ($doDaysLeft <= 3 ? 'text-amber-800 dark:text-amber-300 font-semibold' : 'text-slate-600 dark:text-slate-300') }}">
                                            Valid DO s/d {{ $shp->do_expired_at->format('d/m/Y H:i') }}
                                        </span>
                                        @if(!$isClosedShipment)
                                            @if($shp->do_expired_at->isPast())
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">EXPIRED</span>
                                            @elseif($doHoursLeft <= 24)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200">KRITIS ({{ max(0, $doHoursLeft) }}j lagi)</span>
                                            @elseif($doDaysLeft <= 3)
                                                <span class="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200">ALERT ({{ max(1, $doDaysLeft) }}h lagi)</span>
                                            @else
                                                <span class="text-emerald-700 dark:text-emerald-400">({{ $doDaysLeft }}h lagi)</span>
                                            @endif
                                        @endif
                                    </div>
                                @elseif(($shp->status_do === 'DO_RELEASED' || $shp->do_is_released) && !$isClosedShipment)
                                    <div class="text-[11px] font-medium text-indigo-700 dark:text-indigo-300">Tgl Valid DO Wajib Diisi</div>
                                @endif

                                @if($shp->do_paid_by_customer_remark || ($shp->doExtensions ?? collect())->isNotEmpty())
                                    <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-600 dark:text-slate-300">
                                        @if($shp->do_paid_by_customer_remark)
                                            <span class="font-medium text-indigo-700 dark:text-indigo-300">DO DIBAYAR CUSTOMER</span>
                                        @endif
                                        @if(($shp->doExtensions ?? collect())->isNotEmpty())
                                            @php $latestExt = $shp->doExtensions->sortByDesc('extension_no')->first(); @endphp
                                            <span class="font-mono text-amber-800 dark:text-amber-300 tabular-nums">Extend #{{ $latestExt->extension_no }}: {{ $latestExt->status }}</span>
                                        @endif
                                    </div>
                                @endif
                            </td>
                            <td class="py-3.5 px-4 text-xs space-y-1.5 min-w-[200px]">
                                <div class="text-slate-700 dark:text-slate-300 font-mono tabular-nums">
                                    {{ $shp->doDocuments->count() }} Berkas DO
                                    @if($shp->doDocuments->count() > 0)
                                        &bull; <a href="{{ route('core.do.download-all-pdf', $shp->id) }}" class="text-[#0284c7] dark:text-[#38bdf8] font-semibold hover:underline">Download All (1 PDF)</a>
                                    @endif
                                </div>
                                @if($shp->doDocuments->isNotEmpty())
                                    <div class="flex flex-wrap gap-1.5">
                                        @foreach($shp->doDocuments->take(4) as $catDoc)
                                            <a href="{{ route('core.do.documents.download', [$shp->id, $catDoc->id]) }}"
                                               target="_blank"
                                               rel="noopener noreferrer"
                                               title="Unduh {{ $catDoc->original_filename ?? $catDoc->title }}"
                                               class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-mono bg-slate-100 text-slate-700 hover:bg-sky-50 hover:text-[#0284c7] dark:bg-white/[0.06] dark:text-slate-200 dark:hover:bg-sky-950/50 border border-black/[0.06] dark:border-white/10 transition-colors">
                                                <i data-lucide="file-down" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                                <span>{{ $catDoc->doc_category ?: 'DO_DOC' }}</span>
                                            </a>
                                        @endforeach
                                    </div>
                                @endif
                                @foreach($shp->doPaymentRequests->take(2) as $dpr)
                                    <div class="text-[11px] font-mono tabular-nums text-slate-600 dark:text-slate-300">
                                        {{ $dpr->is_extension ? '[Extend] ' : '' }}{{ $dpr->request_no }} ({{ $dpr->payment_option === 'CLIENT_PAY' ? 'Customer' : 'Finance' }}): <strong class="font-semibold text-slate-900 dark:text-white">{{ $dpr->status }}</strong>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-2">
                                    @if($needsExtendAlert)
                                        <button type="button"
                                                data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                onclick="openDoExtensionModalFromBtn(this)"
                                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] !bg-amber-500/15 !text-amber-800 dark:!text-amber-300 whitespace-nowrap cursor-pointer">
                                            <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Perpanjang DO</span>
                                        </button>
                                    @endif
                                    @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                        <button type="button"
                                                onclick="openReleaseModal('{{ $shp->id }}', '{{ $shp->project_no }}')"
                                                class="btn-apple-filled !min-h-[36px] !px-3.5 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="check-circle" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Rilis DO</span>
                                        </button>
                                    @elseif(!$needsExtendAlert)
                                        <button type="button"
                                                data-do-email="{!! $doEmailPayloadJson !!}"
                                                onclick="openDoEmailModalFromBtn(this)"
                                                class="btn-apple-tinted !min-h-[36px] !px-3 !text-[12px] whitespace-nowrap cursor-pointer">
                                            <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Email DO</span>
                                        </button>
                                    @endif

                                    <x-action-menu :width="245" title="Opsi Dokumen DO">
                                        <button type="button"
                                                data-shipping-account="{!! $shippingAccountPayloadJson !!}"
                                                onclick="openShippingAccountModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="user-check" aria-hidden="true" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                            <span>Cek Akun Pelayaran (Step 2)</span>
                                        </button>
                                        @if((!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED') || $needsExtendAlert)
                                            <button type="button"
                                                    data-do-email="{!! $doEmailPayloadJson !!}"
                                                    onclick="openDoEmailModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item text-[#0284c7] dark:text-[#38bdf8]">
                                                <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Email Request DO (Step 3)</span>
                                            </button>
                                        @endif
                                        <button type="button"
                                                data-do-docs="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoDocsModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="upload" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Upload Inv / Valid DO (Step 4 &amp; 7)</span>
                                        </button>
                                        <button type="button"
                                                data-do-payment="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoPaymentModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="wallet" aria-hidden="true" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400 shrink-0"></i>
                                            <span>Req Bayar DO (Step 5)</span>
                                        </button>
                                        @if(!$needsExtendAlert)
                                            <button type="button"
                                                    data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                    onclick="openDoExtensionModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item text-amber-700 dark:text-amber-400">
                                                <i data-lucide="calendar-plus" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Perpanjang DO (Step 9)</span>
                                            </button>
                                        @endif

                                        <div class="action-menu-divider"></div>

                                        <a href="{{ route('pdf.do-request', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-text" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Surat DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-do', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-check" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                                            <span>Surat Tugas DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-spjm', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item {{ $isSpjm ? '!text-rose-700 dark:!text-rose-400 font-semibold' : '' }}">
                                            <i data-lucide="shield-alert" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Surat Tugas SPJM</span>
                                        </a>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
                                <i data-lucide="clipboard-check" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <p class="font-medium">Belum Ada Antrian Shipment Tim DO</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/5">{{ $shipments->links() }}</div>
    </div>
</div>

<!-- Modal 1: Release DO -->
<div id="modal-release-do" role="dialog" aria-modal="true" aria-labelledby="modal-release-do-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-release-do')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="check-circle" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-release-do-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Konfirmasi Rilis Delivery Order (DO)</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Catat nomor DO resmi, tanggal masa berlaku DO, dan lampirkan berkas DO asli.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-release-do')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-release-do" action="" method="POST" enctype="multipart/form-data" class="max-w-3xl mx-auto w-full space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_release_number" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Nomor DO Resmi *</label>
                        <input id="do_release_number" type="text" name="do_number" required placeholder="DO-MAE-2026-001"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[13px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="do_release_expired_at" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Masa Berlaku DO *</label>
                        <input id="do_release_expired_at" type="date" name="do_expired_at" required value="{{ now()->addDays(7)->format('Y-m-d') }}"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[13px] tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>
                <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4">
                    <label for="do_release_file" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Unggah Berkas DO Asli</label>
                    <input id="do_release_file" type="file" name="do_file"
                           class="w-full text-[12px] text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                </div>
                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="closeDoModal('modal-release-do')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                        <i data-lucide="check" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Simpan &amp; Rilis DO</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 2: Email DO (Real Email Client: Header, Body, Footer, Multi-CC & Attachments + Live Preview) -->
<div id="modal-do-email" role="dialog" aria-modal="true" aria-labelledby="modal-do-email-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-email')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-7xl mx-auto w-full flex flex-wrap items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="mail" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <div class="flex items-center gap-2 flex-wrap">
                            <h3 id="modal-do-email-title" class="text-[16px] font-semibold text-slate-900 dark:text-white">Komposer Email Permintaan DO Pelayaran</h3>
                            <span id="do_email_project_label" class="px-2 py-0.5 rounded-md text-[11px] font-mono font-semibold bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] tabular-nums">-</span>
                        </div>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            Pengirim: <span class="font-mono font-medium text-slate-700 dark:text-slate-200">{{ $doAccount?->email_address ?? 'do@system (Email Divisi DO)' }}</span>
                            &middot; Format email asli dengan Header, Body, Footer, Multi-CC, dan Lampiran File
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-email')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>

        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-email" action="" method="POST" enctype="multipart/form-data" class="max-w-7xl mx-auto w-full grid grid-cols-1 xl:grid-cols-12 gap-6">
                @csrf
                <input type="hidden" name="cc_finance" value="0">
                <input type="hidden" id="do_email_cc_hidden" name="cc_emails" value="">

                <!-- Kolom Kiri: Editor Email Asli -->
                <div class="xl:col-span-7 space-y-4">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_email_recipient" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Kepada (To) *</label>
                            <input type="email" id="do_email_recipient" name="recipient_email" required oninput="refreshDoEmailPreview()" placeholder="import.doc@pelayaran.com"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_email_bcc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">BCC (Opsional, pisah koma)</label>
                            <input type="text" id="do_email_bcc" name="bcc_emails" oninput="refreshDoEmailPreview()" placeholder="arsip@agungtranssolusindo.co.id"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>

                    <div>
                        <div class="flex flex-wrap items-center justify-between gap-2 mb-1.5">
                            <label for="do_cc_input" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200">CC ke Beberapa Email (Multi-CC)</label>
                            @if(!empty($financeEmail))
                                <button type="button" id="do_cc_finance_quick_btn" onclick="addDoCcEmail(@js($financeEmail))"
                                        class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer hidden">
                                    + CC Finance ({{ $financeEmail }})
                                </button>
                            @endif
                        </div>
                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-2 focus-within:ring-2 focus-within:ring-[#0284c7]">
                            <div id="do_cc_chips" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                            <div class="flex items-center gap-2">
                                <input type="text" id="do_cc_input"
                                       placeholder="Ketik atau tempel beberapa email CC (pisah koma, spasi, titik koma, atau Enter)..."
                                       class="flex-1 min-w-0 bg-transparent text-[12px] font-mono text-slate-900 dark:text-white placeholder:text-slate-400 focus:outline-none px-1.5 py-1">
                                <button type="button" onclick="addDoCcFromInput()" class="btn-apple-gray !min-h-[32px] !px-2.5 !text-[11px] shrink-0 whitespace-nowrap cursor-pointer">
                                    + Tambah CC
                                </button>
                            </div>
                        </div>
                        <p id="do_cc_error" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-3.5">
                        <div>
                            <label for="do_email_bl" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">No. B/L</label>
                            <input type="text" id="do_email_bl" name="bl_number" oninput="refreshDoEmailPreview()"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_email_eta" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">ETA Kapal</label>
                            <input type="datetime-local" id="do_email_eta" name="eta_date" oninput="refreshDoEmailPreview()"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_email_subject" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Subjek Email *</label>
                            <input type="text" id="do_email_subject" name="email_subject" required oninput="refreshDoEmailPreview()"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>

                    <div>
                        <label for="do_email_header" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Header Email (Kop / Banner Pembuka Atas)</label>
                        <textarea id="do_email_header" name="email_header" rows="2" oninput="refreshDoEmailPreview()"
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                    </div>

                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <label for="do_email_body" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200">Body / Isi Email *</label>
                            <button type="button" onclick="resetDoEmailTemplate()" class="text-[11px] font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline cursor-pointer">
                                Reset ke Template Default
                            </button>
                        </div>
                        <textarea id="do_email_body" name="email_body" rows="9" required oninput="refreshDoEmailPreview()"
                                  class="w-full px-3 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] leading-relaxed font-sans focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]"></textarea>
                    </div>

                    <div>
                        <label for="do_email_footer" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Footer Email (Signature &amp; Kontak Resmi)</label>
                        <textarea id="do_email_footer" name="email_footer" rows="3" oninput="refreshDoEmailPreview()"
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                    </div>

                    <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="do_email_attachments" class="font-semibold text-[12px] text-slate-800 dark:text-slate-200 flex items-center gap-1.5">
                                <i data-lucide="paperclip" aria-hidden="true" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                                <span>Attachment File Email (Multi-File)</span>
                            </label>
                            <label class="inline-flex items-center gap-2 text-[12px] font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="checkbox" id="do_email_attach_pdf" name="attach_do_letter" value="1" checked onchange="refreshDoEmailPreview()" class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                                <span>Lampirkan PDF Surat Permohonan Rilis DO</span>
                            </label>
                        </div>
                        <input type="file" id="do_email_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_email_attachments', 'do_email_att_list'); refreshDoEmailPreview();"
                               class="w-full text-[12px] text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                        <div id="do_email_att_list" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-email')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Kirim Email DO</span>
                        </button>
                    </div>
                </div>

                <!-- Kolom Kanan: Live Preview Email Seperti Email Asli -->
                <div class="xl:col-span-5">
                    <div class="sticky top-20 rounded-2xl border border-black/[0.08] dark:border-white/[0.1] bg-slate-50/70 dark:bg-[#141416] overflow-hidden">
                        <div class="px-4 py-3 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
                            <span class="text-xs font-semibold text-slate-800 dark:text-white flex items-center gap-1.5">
                                <i data-lucide="eye" aria-hidden="true" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                                <span>Pratinjau Email Asli</span>
                            </span>
                            <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">SMTP Ready</span>
                        </div>
                        <div class="p-4 space-y-2 text-xs border-b border-black/[0.05] dark:border-white/[0.06] bg-white/80 dark:bg-white/[0.02]">
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">From:</span><span class="font-mono font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $doAccount?->email_address ?? 'do@agungtranssolusindo.co.id' }}</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">To:</span><span id="do_prev_to" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8] break-all">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">CC:</span><span id="do_prev_cc" class="font-mono text-slate-700 dark:text-slate-300 break-all">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">Subjek:</span><span id="do_prev_subject" class="font-semibold text-slate-900 dark:text-white break-words">-</span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-500 shrink-0">Lampiran:</span><span id="do_prev_attachments" class="font-mono text-emerald-700 dark:text-emerald-300 break-words">-</span></div>
                        </div>
                        <div class="p-4">
                            <div class="rounded-xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] overflow-hidden text-xs">
                                <div id="do_prev_header" class="border-b-2 border-[#0284c7] bg-slate-50 dark:bg-white/[0.04] px-4 py-3 font-semibold text-slate-800 dark:text-slate-100 whitespace-pre-line"></div>
                                <div id="do_prev_body" class="p-4 text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line"></div>
                                <div id="do_prev_footer" class="border-t border-black/[0.08] dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.02] px-4 py-3 text-[11px] text-slate-600 dark:text-slate-400 whitespace-pre-line"></div>
                            </div>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 3: Edit ETA -->
<div id="modal-do-eta" role="dialog" aria-modal="true" aria-labelledby="modal-do-eta-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-eta')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="clock" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-eta-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Update ETA Kedatangan (Tim DO)</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Perbarui estimasi waktu sandar kapal dan catatan perubahan jadwal pelayaran.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-eta')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-eta" action="" method="POST" class="max-w-3xl mx-auto w-full space-y-5">
                @csrf
                <div>
                    <label for="do_only_eta" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tanggal &amp; Jam ETA *</label>
                    <input type="datetime-local" id="do_only_eta" name="eta_date" required
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label for="do_only_eta_notes" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Catatan Perubahan</label>
                    <input id="do_only_eta_notes" type="text" name="notes" placeholder="Alasan perubahan estimasi sandar kapal"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="closeDoModal('modal-do-eta')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">Simpan ETA</button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 4: Upload Fleksibel Dokumen DO -->
<div id="modal-do-docs" role="dialog" aria-modal="true" aria-labelledby="modal-do-docs-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-docs')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="upload" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-docs-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">
                            Upload Berkas DO Fleksibel (<span id="do_docs_proj" class="font-mono"></span>)
                        </h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Simpan Invoice DO, Valid DO Resmi, atau dokumen perpanjangan DO per kategori.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-docs')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-docs" action="" method="POST" enctype="multipart/form-data" class="max-w-3xl mx-auto w-full space-y-5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_docs_category" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Kategori Dokumen DO *</label>
                        <select id="do_docs_category" name="doc_category" onchange="toggleDoDocsCategoryFields()"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="INVOICE_DO">Invoice DO Pelayaran (Step 4)</option>
                            <option value="VALID_DO">Valid DO Resmi (Step 7)</option>
                            <option value="EXTENSION_INVOICE">Invoice Perpanjangan DO (Step 9 &rarr; Step 4)</option>
                            <option value="EXTENSION_DO">Valid DO Perpanjangan (Step 9 &rarr; Step 7)</option>
                            <option value="OTHER">Dokumen Pendukung Lainnya</option>
                        </select>
                    </div>
                    <div id="do_docs_ext_wrap" class="hidden">
                        <label for="do_docs_extension_id" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tautkan ke Perpanjangan DO (Opsional)</label>
                        <select id="do_docs_extension_id" name="do_extension_id"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="">-- Tidak Terkait Perpanjangan --</option>
                        </select>
                    </div>
                </div>
                <div id="do_docs_expired_wrap" class="hidden rounded-xl bg-amber-50/80 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 p-4">
                    <label for="do_docs_expired_at" class="block font-semibold mb-1.5 text-[12px] text-amber-900 dark:text-amber-200">Tanggal Valid / Expired DO *</label>
                    <input type="datetime-local" id="do_docs_expired_at" name="do_expired_at"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-amber-300 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[12px] tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    <p class="text-[11px] text-amber-800/90 dark:text-amber-300/90 mt-1.5">Wajib dicantumkan agar sistem menampilkan alert masa berlaku Valid DO di dashboard Tim DO.</p>
                </div>
                <div>
                    <label for="do_docs_title" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Judul / Nama Dokumen Bebas *</label>
                    <input id="do_docs_title" type="text" name="title" required placeholder="Contoh: Invoice Pelayaran / Valid DO / Surat Pengantar"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[13px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4">
                    <label for="do_docs_file" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">File Berkas *</label>
                    <input id="do_docs_file" type="file" name="file" required
                           class="w-full text-[12px] text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                </div>
                <div class="flex flex-wrap items-center justify-between gap-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <a id="do_docs_download_all" href="#" class="text-xs font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline whitespace-nowrap">Download All DO (1 PDF)</a>
                    <div class="flex items-center gap-2.5">
                        <button type="button" onclick="closeDoModal('modal-do-docs')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="upload" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Unggah Berkas</span>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 5: Pengajuan Pembayaran DO (Opsi 1 Finance vs Opsi 2 Client) -->
<div id="modal-do-payment" role="dialog" aria-modal="true" aria-labelledby="modal-do-payment-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-payment')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-5xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="wallet" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-payment-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Pengajuan Pembayaran DO</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400">Ajukan pembayaran ke Finance atau langsung ke Customer (CC Finance) beserta lampiran Invoice DO.</p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-payment')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <form id="form-do-payment" action="" method="POST" enctype="multipart/form-data" class="max-w-5xl mx-auto w-full space-y-5">
                @csrf
                <div>
                    <label for="do_pay_option" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Skema Pembayaran DO *</label>
                    <select id="do_pay_option" name="payment_option" required onchange="toggleDoPaymentOptionFields()"
                            class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-[13px] focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="FINANCE_PAY">Opsi 1 — Diajukan &amp; Dibayar oleh Finance (Email Finance + Attachment Inv DO)</option>
                        <option value="CLIENT_PAY">Opsi 2 — Dibayar Langsung oleh Customer (Email Customer + CC Finance + Attachment Inv DO)</option>
                    </select>
                </div>

                <div id="do_pay_client_notice" class="hidden rounded-xl bg-indigo-50/80 dark:bg-indigo-950/35 border border-indigo-200 dark:border-indigo-800/60 p-4 text-xs text-indigo-900 dark:text-indigo-200 space-y-3">
                    <div class="font-semibold flex items-center gap-1.5">
                        <i data-lucide="info" aria-hidden="true" class="w-4 h-4 shrink-0 text-indigo-600 dark:text-indigo-300"></i>
                        <span>Remark Pembayaran Customer &amp; Pengiriman Email (Step 5)</span>
                    </div>
                    <p class="text-[12px] leading-relaxed">
                        Sistem otomatis memberi remark <strong>DO DIBAYAR LANGSUNG OLEH CUSTOMER</strong> di sistem &amp; email, mengirim email beserta lampiran Invoice DO <strong>To Customer</strong>, dan <strong>CC Finance</strong> agar tidak tercatat sebagai beban talangan perusahaan.
                    </p>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label for="do_pay_recipient" class="block font-semibold mb-1 text-[11px]">Email Customer (To) *</label>
                            <input type="email" id="do_pay_recipient" name="recipient_email" placeholder="import@customer.co.id"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_pay_cc" class="block font-semibold mb-1 text-[11px]">CC Email (Finance Otomatis + Tambahan)</label>
                            <input type="text" id="do_pay_cc" name="cc_emails" placeholder="finance@company.co.id, pic@customer.co.id"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_pay_remark" class="block font-semibold mb-1 text-[11px]">Remark Pembayaran DO (Muncul di Email &amp; Finance)</label>
                        <input type="text" id="do_pay_remark" name="paid_by_remark" value="DO DIBAYAR LANGSUNG OLEH CUSTOMER"
                               class="w-full min-h-[38px] px-3 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_pay_amount" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Nominal Tagihan DO (Rp) *</label>
                        <input id="do_pay_amount" type="number" step="1" min="1" name="amount_idr" required
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="do_pay_vendor" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Vendor / Pelayaran</label>
                        <input type="text" id="do_pay_vendor" name="vendor_name"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                </div>
                <div>
                    <label for="do_pay_bank" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Info Rekening Transfer Pelayaran</label>
                    <input id="do_pay_bank" type="text" name="bank_account_info" placeholder="Bank Mandiri / BCA No. Rek ..."
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="do_pay_existing_doc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Pilih Invoice DO Tersimpan (Step 4)</label>
                        <select id="do_pay_existing_doc" name="existing_do_document_id"
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="">-- Atau Upload File Baru di Samping --</option>
                        </select>
                    </div>
                    <div>
                        <label for="do_pay_invoice_file" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Atau Upload File Invoice DO Baru</label>
                        <input id="do_pay_invoice_file" type="file" name="invoice_file"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                    </div>
                </div>
                <div class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-3.5 bg-slate-50/70 dark:bg-white/[0.02]">
                    <div class="text-xs font-semibold text-slate-800 dark:text-slate-100 flex items-center gap-1.5">
                        <i data-lucide="mail" aria-hidden="true" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                        <span>Kustomisasi Email Pembayaran (Opsional — Kosongkan untuk Template Otomatis Sistem)</span>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_pay_email_header" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Header Email</label>
                            <textarea id="do_pay_email_header" name="email_header" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                        </div>
                        <div>
                            <label for="do_pay_email_footer" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Footer Email</label>
                            <textarea id="do_pay_email_footer" name="email_footer" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                        </div>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                        <div>
                            <label for="do_pay_email_subject" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Subjek Email Pembayaran</label>
                            <input type="text" id="do_pay_email_subject" name="email_subject" placeholder="Otomatis dari no request jika dikosongkan"
                                   class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_pay_attachments" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Lampiran Tambahan Email (Multi-File)</label>
                            <input type="file" id="do_pay_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_pay_attachments', 'do_pay_att_list')"
                                   class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                            <div id="do_pay_att_list" class="flex flex-wrap gap-1 mt-1 empty:hidden"></div>
                        </div>
                    </div>
                    <div>
                        <label for="do_pay_email_body" class="block font-semibold mb-1 text-[11px] text-slate-700 dark:text-slate-300">Body Email Kustom (Opsional)</label>
                        <textarea id="do_pay_email_body" name="email_body" rows="3" placeholder="Isi email tambahan kepada Finance / Customer..."
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]"></textarea>
                    </div>
                </div>
                <div id="do_pay_extension_wrap" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 p-3.5 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/60">
                    <label class="inline-flex items-center gap-2 text-xs font-semibold text-amber-900 dark:text-amber-200 cursor-pointer">
                        <input type="checkbox" id="do_pay_is_extension" name="is_extension" value="1" class="rounded border-amber-300 text-amber-600">
                        <span>Pembayaran Perpanjangan DO (Extend)</span>
                    </label>
                    <select id="do_pay_extension_id" name="do_extension_id" aria-label="Pilih Pengajuan Perpanjangan DO"
                            class="w-full min-h-[38px] px-3 py-1.5 rounded-xl border border-amber-200 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                        <option value="">-- Pilih Pengajuan Perpanjangan DO --</option>
                    </select>
                </div>
                <div>
                    <label for="do_pay_notes" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Catatan Tambahan</label>
                    <input id="do_pay_notes" type="text" name="notes" placeholder="Keterangan invoice / jadwal jatuh tempo transfer"
                           class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="closeDoModal('modal-do-payment')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                        <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                        <span>Kirim Pengajuan DO (+ Email &amp; Inv)</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<!-- Modal 6: Cek Akun Pelayaran Customer (Step 2 Tim DO) -->
<div id="modal-do-shipping-account" role="dialog" aria-modal="true" aria-labelledby="modal-do-shipping-account-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-shipping-account')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-3xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-emerald-50 dark:bg-emerald-950/50 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                        <i data-lucide="user-check" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-shipping-account-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Cek Akun Pelayaran Customer (Step 2)</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            Proyek: <span id="do_acc_proj" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8]">-</span> &middot;
                            Customer: <span id="do_acc_client" class="font-medium text-slate-700 dark:text-slate-200">-</span>
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-shipping-account')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>
        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <div class="max-w-3xl mx-auto w-full space-y-5">
                <div id="do_acc_existing_list" class="space-y-1.5 empty:hidden"></div>
                <form id="form-do-shipping-account" action="" method="POST" class="space-y-4">
                    @csrf
                    <div>
                        <label for="do_acc_status" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Hasil Cek Ketersediaan Akun Pelayaran *</label>
                        <select id="do_acc_status" name="account_status" required
                                class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                            <option value="AVAILABLE">Tersedia / Aktif — Customer Sudah Terdaftar di Portal Pelayaran</option>
                            <option value="MISSING_NEED_REG">Belum Ada — Perlu Registrasi / Pembuatan Akun Baru</option>
                            <option value="NOT_REQUIRED">Tidak Perlu Akun Khusus Pelayaran</option>
                        </select>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="do_acc_line" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Nama Pelayaran *</label>
                            <input type="text" id="do_acc_line" name="shipping_line_name" required placeholder="Maersk / MSC / CMA CGM"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_acc_code" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Kode / Username Akun Pelayaran</label>
                            <input type="text" id="do_acc_code" name="account_code" placeholder="ID Portal Pelayaran"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_acc_email" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Email Terdaftar di Pelayaran</label>
                        <input type="email" id="do_acc_email" name="account_email" placeholder="account@customer.co.id"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div>
                        <label for="do_acc_notes" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Catatan Verifikasi / Tindak Lanjut</label>
                        <input type="text" id="do_acc_notes" name="notes" placeholder="Catatan registrasi atau akun aktif"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-shipping-account')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">Simpan Hasil Cek Akun</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<!-- Modal 7: Perpanjangan DO (Step 9 Tim DO) -->
<div id="modal-do-extension" role="dialog" aria-modal="true" aria-labelledby="modal-do-extension-title" class="hidden fixed inset-0 z-[200] flex items-stretch justify-stretch p-0">
    <div onclick="closeDoModal('modal-do-extension')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full min-h-[100dvh] max-h-[100dvh] overflow-y-auto bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col">
        <div class="sticky top-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
            <div class="max-w-5xl mx-auto w-full flex items-center justify-between gap-3">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-9 h-9 rounded-xl bg-amber-50 dark:bg-amber-950/50 text-amber-600 dark:text-amber-400 flex items-center justify-center shrink-0">
                        <i data-lucide="calendar-plus" aria-hidden="true" class="w-4 h-4"></i>
                    </div>
                    <div class="min-w-0">
                        <h3 id="modal-do-extension-title" class="text-[16px] font-semibold text-slate-900 dark:text-white truncate">Perpanjangan Masa Berlaku DO (Step 9)</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 truncate">
                            Proyek: <span id="do_ext_proj" class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8]">-</span> &middot;
                            Expired DO Saat Ini: <span id="do_ext_current_exp" class="font-mono font-semibold text-amber-700 dark:text-amber-300 tabular-nums">-</span>
                        </p>
                    </div>
                </div>
                <button type="button" onclick="closeDoModal('modal-do-extension')" aria-label="Tutup dialog" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                    <i data-lucide="x" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                    <span>Tutup</span>
                </button>
            </div>
        </div>

        <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-28 sm:pb-10">
            <div class="max-w-5xl mx-auto w-full space-y-5">
                <div class="rounded-xl bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800/60 p-3.5 text-[12px] text-sky-900 dark:text-sky-100 space-y-1">
                    <div class="font-semibold">Alur Siklus Perpanjangan DO (Kembali ke Step 3):</div>
                    <div class="leading-relaxed">
                        <span class="font-mono font-semibold">Step 3:</span> Kirim ulang email permohonan perpanjangan ke pelayaran &rarr;
                        <span class="font-mono font-semibold">Step 4:</span> Upload invoice perpanjangan &rarr;
                        <span class="font-mono font-semibold">Step 5-6:</span> Req &amp; tunggu pembayaran Finance/Customer &rarr;
                        <span class="font-mono font-semibold">Step 7-8:</span> Upload Valid DO &amp; tgl valid baru.
                    </div>
                </div>

                <div id="do_ext_history_wrap" class="space-y-2.5 empty:hidden"></div>

                <form id="form-do-extension" action="" method="POST" enctype="multipart/form-data" class="space-y-4 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    @csrf
                    <div class="text-xs font-semibold text-slate-800 dark:text-slate-100">Ajukan Permohonan Perpanjangan DO Baru (+ Email ke Pelayaran)</div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="do_ext_requested_at" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Tanggal Expired Baru Dimohonkan *</label>
                            <input type="datetime-local" id="do_ext_requested_at" name="requested_expired_at" required
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs tabular-nums focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_ext_recipient" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Email Pelayaran (To) *</label>
                            <input type="email" id="do_ext_recipient" name="recipient_email" required placeholder="import.doc@pelayaran.com"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_ext_reason" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Alasan Perpanjangan DO *</label>
                        <input type="text" id="do_ext_reason" name="reason" required placeholder="Contoh: Menunggu proses pemeriksaan fisik SPJM / pembongkaran kontainer"
                               class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="do_ext_cc" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">CC Email (Bebas beberapa email, pisah koma)</label>
                            <input type="text" id="do_ext_cc" name="cc_emails" placeholder="finance@company.co.id, ops@company.co.id"
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                        <div>
                            <label for="do_ext_subject" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Subjek Email Perpanjangan *</label>
                            <input type="text" id="do_ext_subject" name="email_subject" required
                                   class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        </div>
                    </div>
                    <div>
                        <label for="do_ext_header" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Header Email Perpanjangan</label>
                        <textarea id="do_ext_header" name="email_header" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailHeaderDefault ?? '' }}</textarea>
                    </div>
                    <div>
                        <label for="do_ext_body" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Isi Email Permohonan Perpanjangan DO *</label>
                        <textarea id="do_ext_body" name="email_body" rows="5" required class="w-full px-3 py-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs leading-relaxed focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]"></textarea>
                    </div>
                    <div>
                        <label for="do_ext_footer" class="block font-semibold mb-1.5 text-[12px] text-slate-800 dark:text-slate-200">Footer Email Perpanjangan</label>
                        <textarea id="do_ext_footer" name="email_footer" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">{{ $doEmailFooterDefault ?? '' }}</textarea>
                    </div>
                    <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.08] dark:border-white/[0.1] p-4 space-y-2.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <label for="do_ext_attachments" class="block font-semibold text-[12px] text-slate-800 dark:text-slate-200">Lampiran Tambahan (Multi-File)</label>
                            <label class="inline-flex items-center gap-2 text-xs font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                                <input type="checkbox" name="attach_extension_letter" value="1" checked class="rounded border-slate-300 text-[#0284c7]">
                                <span>Lampirkan PDF Surat Perpanjangan DO</span>
                            </label>
                        </div>
                        <input type="file" id="do_ext_attachments" name="attachments[]" multiple onchange="renderDoAttachmentList('do_ext_attachments', 'do_ext_att_list')"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                        <div id="do_ext_att_list" class="flex flex-wrap gap-1 empty:hidden"></div>
                    </div>
                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" onclick="closeDoModal('modal-do-extension')" class="btn-apple-gray !min-h-[40px] !px-4 whitespace-nowrap cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="send" aria-hidden="true" class="w-4 h-4 shrink-0"></i>
                            <span>Kirim Permohonan Perpanjangan DO</span>
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

<script>
const DO_CSRF_TOKEN = @json(csrf_token());
const DO_COMPANY_NAME = @json($companyProfile['name'] ?? 'PT AGUNG TRANS SOLUSINDO');
const DO_COMPANY_PHONE = @json($companyProfile['phone'] ?? '+62 21 5299 8000');
const DO_DEFAULT_FINANCE_EMAIL = @json($financeEmail ? strtolower(trim($financeEmail)) : '');
const DO_EMAIL_REGEX = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;

let currentDoEmailPayload = null;
let doCcEmails = [];

const DO_MODAL_IDS = [
    'modal-release-do',
    'modal-do-email',
    'modal-do-eta',
    'modal-do-docs',
    'modal-do-payment',
    'modal-do-shipping-account',
    'modal-do-extension',
];

function closeDoModal(modalId) {
    const el = document.getElementById(modalId);
    if (el) el.classList.add('hidden');
}

document.addEventListener('keydown', (e) => {
    if (e.key === 'Escape') {
        DO_MODAL_IDS.forEach((id) => closeDoModal(id));
    }
});

function formatDoEtaInput(etaVal, fallbackDisplay) {
    if (etaVal && etaVal.includes('T')) {
        const [datePart, timePart] = etaVal.split('T');
        const parts = datePart.split('-');
        if (parts.length === 3) {
            return `${parts[2]}/${parts[1]}/${parts[0]} ${timePart.slice(0, 5)}`;
        }
    }
    return fallbackDisplay || '-';
}

function buildDefaultDoEmail(payload) {
    const bl = (document.getElementById('do_email_bl')?.value || payload.bl || '-').trim() || '-';
    const etaInput = document.getElementById('do_email_eta')?.value || payload.eta || '';
    const etaDisplay = formatDoEtaInput(etaInput, payload.eta_display);
    const vendorName = payload.vendor_name || 'Pelayaran';
    const clientName = payload.client_name || 'Klien';
    const vessel = payload.vessel || '-';
    const container = payload.container || '-';

    const subject = `Permintaan Rilis Delivery Order (DO) — B/L ${bl} — ${clientName}`;
    const body = [
        `Kepada Yth.`,
        `Tim Finance & Rilis DO ${vendorName},`,
        ``,
        `Dengan hormat,`,
        `Kami dari ${DO_COMPANY_NAME} (PPJK Resmi) mengajukan permohonan rincian invoice tagihan pelayaran (Ocean Freight, THC, Cleaning, dan DO Release Fee) serta proses rilis Delivery Order (DO) untuk pengapalan berikut:`,
        ``,
        `- No. B/L : ${bl}`,
        `- Kapal / Voyage : ${vessel}`,
        `- No. Kontainer : ${container}`,
        `- Consignee / Importir : ${clientName}`,
        `- Estimasi Tiba (ETA) : ${etaDisplay}`,
        ``,
        `Mohon dapat mengirimkan invoice resmi beserta nomor rekening pelayaran agar kami dapat segera melakukan pelunasan sebelum masa Free Time berakhir.`,
        ``,
        `Terima kasih atas kerja samanya.`,
        ``,
        `Salam,`,
        `Tim Delivery Order (DO) — ${DO_COMPANY_NAME}`,
        `Hotline Operasional: ${DO_COMPANY_PHONE}`
    ].join('\n');

    return { subject, body };
}

function syncDoCcHidden() {
    const hidden = document.getElementById('do_email_cc_hidden');
    if (hidden) {
        hidden.value = doCcEmails.join(', ');
    }
    const quickBtn = document.getElementById('do_cc_finance_quick_btn');
    if (quickBtn && DO_DEFAULT_FINANCE_EMAIL) {
        const hasFinance = doCcEmails.includes(DO_DEFAULT_FINANCE_EMAIL);
        quickBtn.classList.toggle('hidden', hasFinance);
    }
}

function showDoCcError(msg) {
    const el = document.getElementById('do_cc_error');
    if (!el) return;
    if (msg) {
        el.textContent = msg;
        el.classList.remove('hidden');
    } else {
        el.textContent = '';
        el.classList.add('hidden');
    }
}

function renderDoCcChips() {
    const container = document.getElementById('do_cc_chips');
    if (!container) return;
    container.replaceChildren();

    doCcEmails.forEach((email, idx) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-mono bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] border border-[#0284c7]/25';

        const label = document.createElement('span');
        label.textContent = email;

        const btn = document.createElement('button');
        btn.type = 'button';
        btn.className = 'hover:text-rose-600 font-bold leading-none cursor-pointer px-0.5';
        btn.setAttribute('aria-label', `Hapus CC ${email}`);
        btn.textContent = '×';
        btn.addEventListener('click', () => {
            doCcEmails.splice(idx, 1);
            renderDoCcChips();
            syncDoCcHidden();
        });

        chip.appendChild(label);
        chip.appendChild(btn);
        container.appendChild(chip);
    });

    syncDoCcHidden();
    refreshDoEmailPreview();
}

function addDoCcEmail(raw) {
    const tokens = String(raw || '').split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean);
    if (tokens.length === 0) {
        showDoCcError('');
        return true;
    }

    const invalid = [];
    tokens.forEach((email) => {
        if (!DO_EMAIL_REGEX.test(email)) {
            invalid.push(email);
            return;
        }
        if (!doCcEmails.includes(email)) {
            doCcEmails.push(email);
        }
    });

    renderDoCcChips();

    if (invalid.length > 0) {
        showDoCcError(`Format email CC tidak valid: ${invalid.join(', ')}`);
        return false;
    }

    showDoCcError('');
    return true;
}

function addDoCcFromInput() {
    const input = document.getElementById('do_cc_input');
    if (!input) return true;
    const val = input.value.trim();
    if (!val) {
        showDoCcError('');
        return true;
    }
    const ok = addDoCcEmail(val);
    if (ok) {
        input.value = '';
    }
    return ok;
}

function resetDoEmailTemplate() {
    if (!currentDoEmailPayload) return;
    const built = buildDefaultDoEmail(currentDoEmailPayload);
    document.getElementById('do_email_subject').value = built.subject;
    document.getElementById('do_email_body').value = built.body;
    refreshDoEmailPreview();
}

function renderDoAttachmentList(inputId, listId) {
    const input = document.getElementById(inputId);
    const list = document.getElementById(listId);
    if (!input || !list) return;
    list.replaceChildren();
    const files = Array.from(input.files || []);
    files.forEach((f, idx) => {
        const chip = document.createElement('span');
        chip.className = 'inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-[11px] font-mono bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/70';
        const kb = Math.max(1, Math.round(f.size / 1024));
        const txt = document.createElement('span');
        txt.textContent = `${f.name} (${kb} KB)`;
        const rm = document.createElement('button');
        rm.type = 'button';
        rm.className = 'hover:text-rose-600 font-bold cursor-pointer';
        rm.textContent = '×';
        rm.addEventListener('click', () => {
            const dt = new DataTransfer();
            files.forEach((item, i) => {
                if (i !== idx) dt.items.add(item);
            });
            input.files = dt.files;
            renderDoAttachmentList(inputId, listId);
            if (inputId === 'do_email_attachments') refreshDoEmailPreview();
        });
        chip.appendChild(txt);
        chip.appendChild(rm);
        list.appendChild(chip);
    });
}

function refreshDoEmailPreview() {
    const toVal = document.getElementById('do_email_recipient')?.value || '-';
    const subjVal = document.getElementById('do_email_subject')?.value || '-';
    const hdrVal = document.getElementById('do_email_header')?.value || '';
    const bodyVal = document.getElementById('do_email_body')?.value || '';
    const ftrVal = document.getElementById('do_email_footer')?.value || '';
    const attachPdf = document.getElementById('do_email_attach_pdf')?.checked ?? true;
    const files = Array.from(document.getElementById('do_email_attachments')?.files || []);

    const prevTo = document.getElementById('do_prev_to');
    const prevCc = document.getElementById('do_prev_cc');
    const prevSubj = document.getElementById('do_prev_subject');
    const prevAtt = document.getElementById('do_prev_attachments');
    const prevHdr = document.getElementById('do_prev_header');
    const prevBody = document.getElementById('do_prev_body');
    const prevFtr = document.getElementById('do_prev_footer');

    if (prevTo) prevTo.textContent = toVal || '-';
    if (prevCc) prevCc.textContent = doCcEmails.length > 0 ? doCcEmails.join(', ') : '-';
    if (prevSubj) prevSubj.textContent = subjVal || '-';

    const attNames = [];
    if (attachPdf) attNames.push('Surat_Permohonan_DO.pdf');
    files.forEach(f => attNames.push(f.name));
    if (prevAtt) prevAtt.textContent = attNames.length > 0 ? attNames.join(', ') : 'Tidak ada lampiran';

    if (prevHdr) {
        prevHdr.textContent = hdrVal.trim();
        prevHdr.classList.toggle('hidden', hdrVal.trim() === '');
    }
    if (prevBody) prevBody.textContent = bodyVal;
    if (prevFtr) {
        prevFtr.textContent = ftrVal.trim();
        prevFtr.classList.toggle('hidden', ftrVal.trim() === '');
    }
}

function openDoEmailModalWithPayload(payload) {
    currentDoEmailPayload = payload;
    document.getElementById('form-do-email').action = `/core/do/${payload.id}/send-email`;
    document.getElementById('do_email_project_label').textContent = payload.project_no || '-';
    document.getElementById('do_email_recipient').value = payload.recipient || '';
    document.getElementById('do_email_bl').value = payload.bl || '';
    document.getElementById('do_email_eta').value = payload.eta || '';

    doCcEmails = [];
    const recipientLower = String(payload.recipient || '').trim().toLowerCase();
    if (DO_DEFAULT_FINANCE_EMAIL && DO_DEFAULT_FINANCE_EMAIL !== recipientLower) {
        doCcEmails.push(DO_DEFAULT_FINANCE_EMAIL);
    }
    const ccInput = document.getElementById('do_cc_input');
    if (ccInput) ccInput.value = '';
    const bccInput = document.getElementById('do_email_bcc');
    if (bccInput) bccInput.value = '';
    const fileInput = document.getElementById('do_email_attachments');
    if (fileInput) {
        fileInput.value = '';
        renderDoAttachmentList('do_email_attachments', 'do_email_att_list');
    }
    showDoCcError('');
    renderDoCcChips();

    resetDoEmailTemplate();
    refreshDoEmailPreview();
    document.getElementById('modal-do-email').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openDoEmailModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-email');
    if (!raw) return;
    openDoEmailModalWithPayload(JSON.parse(raw));
}

function openDoEmailModal(shipmentId, recipient, blNumber, etaDate) {
    openDoEmailModalWithPayload({
        id: shipmentId,
        project_no: '-',
        recipient: recipient || '',
        bl: blNumber || '',
        eta: etaDate || '',
        eta_display: '-',
        vendor_name: 'Pelayaran',
        vessel: '-',
        container: '-',
        client_name: 'Klien',
    });
}

document.addEventListener('DOMContentLoaded', () => {
    const ccInput = document.getElementById('do_cc_input');
    const emailForm = document.getElementById('form-do-email');

    if (ccInput) {
        ccInput.addEventListener('keydown', (e) => {
            if (e.key === 'Enter' || e.key === ',' || e.key === ';') {
                e.preventDefault();
                addDoCcFromInput();
            } else if (e.key === 'Backspace' && ccInput.value === '' && doCcEmails.length > 0) {
                doCcEmails.pop();
                renderDoCcChips();
            }
        });
        ccInput.addEventListener('blur', () => {
            addDoCcFromInput();
        });
        ccInput.addEventListener('paste', () => {
            setTimeout(() => addDoCcFromInput(), 0);
        });
    }

    if (emailForm) {
        emailForm.addEventListener('submit', (e) => {
            const ok = addDoCcFromInput();
            if (!ok) {
                e.preventDefault();
                if (ccInput) ccInput.focus();
            }
        });
    }
});
function openReleaseModal(shipmentId, shipmentNumber) {
    const modal = document.getElementById('modal-release-do');
    document.getElementById('form-release-do').action = `/core/do/${shipmentId}/release-do`;
    modal.classList.remove('hidden');
}
function openEtaModal(shipmentId, etaDate) {
    document.getElementById('form-do-eta').action = `/core/do/${shipmentId}/eta`;
    document.getElementById('do_only_eta').value = etaDate || '';
    document.getElementById('modal-do-eta').classList.remove('hidden');
}
function toggleDoDocsCategoryFields() {
    const catSelect = document.getElementById('do_docs_category');
    const expWrap = document.getElementById('do_docs_expired_wrap');
    const expInput = document.getElementById('do_docs_expired_at');
    if (!catSelect || !expWrap || !expInput) return;

    const needsExpired = catSelect.value === 'VALID_DO' || catSelect.value === 'EXTENSION_DO';
    expWrap.classList.toggle('hidden', !needsExpired);
    expInput.required = needsExpired;
    if (!needsExpired) {
        expInput.value = '';
    }
}

function openDoDocsModal(shipmentId, projectNo, extensions, currentExpiredInput) {
    document.getElementById('form-do-docs').action = `/core/do/${shipmentId}/documents`;
    document.getElementById('do_docs_proj').textContent = projectNo;
    document.getElementById('do_docs_download_all').href = `/core/do/${shipmentId}/download-all-pdf`;

    const expInput = document.getElementById('do_docs_expired_at');
    if (expInput) {
        expInput.value = currentExpiredInput || '';
    }
    toggleDoDocsCategoryFields();

    const extWrap = document.getElementById('do_docs_ext_wrap');
    const extSelect = document.getElementById('do_docs_extension_id');
    if (extSelect && extWrap) {
        extSelect.replaceChildren();
        const defaultOpt = document.createElement('option');
        defaultOpt.value = '';
        defaultOpt.textContent = '-- Tidak Terkait Perpanjangan --';
        extSelect.appendChild(defaultOpt);

        const list = Array.isArray(extensions) ? extensions : [];
        if (list.length > 0) {
            list.forEach((ext) => {
                const opt = document.createElement('option');
                opt.value = ext.id;
                opt.textContent = `Extend #${ext.no} (${ext.status}) — s/d ${ext.requested_display}`;
                extSelect.appendChild(opt);
            });
            extWrap.classList.remove('hidden');
        } else {
            extWrap.classList.add('hidden');
        }
    }

    document.getElementById('modal-do-docs').classList.remove('hidden');
}

function openDoDocsModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-docs');
    if (!raw) return;
    const payload = JSON.parse(raw);
    openDoDocsModal(payload.id, payload.project_no || '-', payload.extensions || [], payload.do_expired_input || '');
}

function toggleDoPaymentOptionFields() {
    const select = document.getElementById('do_pay_option');
    const notice = document.getElementById('do_pay_client_notice');
    const recipientInput = document.getElementById('do_pay_recipient');
    if (!select || !notice) return;
    const isClientPay = select.value === 'CLIENT_PAY';
    notice.classList.toggle('hidden', !isClientPay);
    if (recipientInput) {
        recipientInput.required = isClientPay;
    }
}

function openDoPaymentModal(shipmentId, vendorName, payload) {
    const p = payload || {};
    document.getElementById('form-do-payment').action = `/core/do/${shipmentId}/payment-request`;
    document.getElementById('do_pay_vendor').value = vendorName || p.vendor_name || '';

    const recipientEl = document.getElementById('do_pay_recipient');
    const ccEl = document.getElementById('do_pay_cc');
    const remarkEl = document.getElementById('do_pay_remark');
    if (recipientEl) recipientEl.value = p.client_email || '';
    if (ccEl) ccEl.value = DO_DEFAULT_FINANCE_EMAIL || '';
    if (remarkEl && !remarkEl.value) remarkEl.value = 'DO DIBAYAR LANGSUNG OLEH CUSTOMER';

    const docSelect = document.getElementById('do_pay_existing_doc');
    if (docSelect) {
        docSelect.replaceChildren();
        const emptyOpt = document.createElement('option');
        emptyOpt.value = '';
        emptyOpt.textContent = '-- Atau Upload File Baru di Samping --';
        docSelect.appendChild(emptyOpt);

        (p.do_docs || []).forEach((doc) => {
            const opt = document.createElement('option');
            opt.value = doc.id;
            opt.textContent = doc.label;
            docSelect.appendChild(opt);
        });
    }

    const extWrap = document.getElementById('do_pay_extension_wrap');
    const extCheck = document.getElementById('do_pay_is_extension');
    const extSelect = document.getElementById('do_pay_extension_id');
    const extensions = Array.isArray(p.extensions) ? p.extensions : [];
    if (extWrap && extSelect && extCheck) {
        extSelect.replaceChildren();
        const baseOpt = document.createElement('option');
        baseOpt.value = '';
        baseOpt.textContent = '-- Pilih Pengajuan Perpanjangan DO --';
        extSelect.appendChild(baseOpt);
        extensions.forEach((ext) => {
            const opt = document.createElement('option');
            opt.value = ext.id;
            opt.textContent = `Extend #${ext.no} (${ext.status}) — s/d ${ext.requested_display}`;
            extSelect.appendChild(opt);
        });
        extCheck.checked = false;
        extWrap.classList.toggle('hidden', extensions.length === 0);
    }

    toggleDoPaymentOptionFields();
    document.getElementById('modal-do-payment').classList.remove('hidden');
    if (window.lucide) window.lucide.createIcons();
}

function openDoPaymentModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-payment');
    if (!raw) return;
    const payload = JSON.parse(raw);
    openDoPaymentModal(payload.id, payload.vendor_name || '', payload);
}

function openShippingAccountModalFromBtn(btn) {
    const raw = btn.getAttribute('data-shipping-account');
    if (!raw) return;
    const p = JSON.parse(raw);

    document.getElementById('form-do-shipping-account').action = `/core/do/${p.id}/check-shipping-account`;
    document.getElementById('do_acc_proj').textContent = p.project_no || '-';
    document.getElementById('do_acc_client').textContent = p.client_name || '-';
    document.getElementById('do_acc_status').value = p.account_status || 'AVAILABLE';
    document.getElementById('do_acc_line').value = p.vendor_name || '';
    document.getElementById('do_acc_code').value = p.account_code || '';
    document.getElementById('do_acc_email').value = p.account_email || '';
    document.getElementById('do_acc_notes').value = p.notes || '';

    const listEl = document.getElementById('do_acc_existing_list');
    if (listEl) {
        listEl.replaceChildren();
        const accounts = Array.isArray(p.existing_accounts) ? p.existing_accounts : [];
        if (accounts.length > 0) {
            const heading = document.createElement('div');
            heading.className = 'text-[11px] font-bold text-slate-600 dark:text-slate-300';
            heading.textContent = 'Akun Pelayaran Tersimpan Milik Customer Ini:';
            listEl.appendChild(heading);

            accounts.forEach((acc) => {
                const row = document.createElement('div');
                row.className = 'flex flex-wrap items-center justify-between gap-2 px-3 py-1.5 rounded-lg bg-black/[0.03] dark:bg-white/[0.04] text-[11px]';
                const left = document.createElement('span');
                left.className = 'font-medium';
                left.textContent = `${acc.line} (${acc.code}) — ${acc.email}`;
                const right = document.createElement('span');
                right.className = 'font-mono font-bold text-[#0284c7]';
                right.textContent = acc.status;
                row.appendChild(left);
                row.appendChild(right);
                listEl.appendChild(row);
            });
        }
    }

    document.getElementById('modal-do-shipping-account').classList.remove('hidden');
}

function openDoExtensionModalFromBtn(btn) {
    const raw = btn.getAttribute('data-do-extension');
    if (!raw) return;
    const p = JSON.parse(raw);

    document.getElementById('form-do-extension').action = `/core/do/${p.id}/extensions`;
    document.getElementById('do_ext_proj').textContent = p.project_no || '-';
    document.getElementById('do_ext_current_exp').textContent = p.current_expired || 'Belum diset';
    document.getElementById('do_ext_requested_at').value = p.default_next_expired || '';
    document.getElementById('do_ext_recipient').value = p.recipient || '';
    document.getElementById('do_ext_cc').value = DO_DEFAULT_FINANCE_EMAIL || '';
    document.getElementById('do_ext_reason').value = '';
    document.getElementById('do_ext_subject').value = `Permohonan Perpanjangan Masa Berlaku DO — B/L ${p.bl || '-'} — ${p.client_name || 'Customer'}`;
    document.getElementById('do_ext_body').value = [
        `Kepada Yth. Tim DO ${p.vendor_name || 'Pelayaran'},`,
        ``,
        `Mohon bantuannya untuk perpanjangan masa berlaku Delivery Order (DO) B/L ${p.bl || '-'} (No. DO: ${p.nomor_do || '-'}) milik ${p.client_name || 'Customer'}.`,
        `Mohon diinfokan invoice biaya perpanjangan DO beserta nomor rekening pelayaran.`,
        ``,
        `Terima kasih,`,
        `Tim Delivery Order — ${DO_COMPANY_NAME}`,
    ].join('\n');

    const histWrap = document.getElementById('do_ext_history_wrap');
    if (histWrap) {
        histWrap.replaceChildren();
        const extensions = Array.isArray(p.extensions) ? p.extensions : [];
        if (extensions.length > 0) {
            const title = document.createElement('div');
            title.className = 'text-xs font-bold text-slate-800 dark:text-slate-100';
            title.textContent = 'Riwayat & Penyelesaian Perpanjangan DO (Upload Valid DO Perpanjangan)';
            histWrap.appendChild(title);

            extensions.forEach((ext) => {
                const card = document.createElement('div');
                card.className = 'rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3 space-y-2 text-xs';

                const topRow = document.createElement('div');
                topRow.className = 'flex flex-wrap items-center justify-between gap-2';
                const leftInfo = document.createElement('div');
                leftInfo.className = 'font-semibold';
                leftInfo.textContent = `Extend #${ext.no} — Mohon s/d ${ext.requested_display}${ext.reason ? ' (' + ext.reason + ')' : ''}`;
                const badge = document.createElement('span');
                badge.className = 'px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-amber-100 text-amber-800 dark:bg-amber-950/50 dark:text-amber-300';
                badge.textContent = ext.status === 'EXTENDED' ? `EXTENDED (s/d ${ext.approved_display})` : ext.status;
                topRow.appendChild(leftInfo);
                topRow.appendChild(badge);
                card.appendChild(topRow);

                if (ext.status !== 'EXTENDED') {
                    const compForm = document.createElement('form');
                    compForm.action = `/core/do/${p.id}/extensions/${ext.id}/complete`;
                    compForm.method = 'POST';
                    compForm.enctype = 'multipart/form-data';
                    compForm.className = 'grid grid-cols-1 sm:grid-cols-4 gap-2 items-end pt-1 border-t border-black/5 dark:border-white/5';

                    const csrfIn = document.createElement('input');
                    csrfIn.type = 'hidden';
                    csrfIn.name = '_token';
                    csrfIn.value = DO_CSRF_TOKEN;
                    compForm.appendChild(csrfIn);

                    const expInput = document.createElement('input');
                    expInput.type = 'datetime-local';
                    expInput.name = 'approved_expired_at';
                    expInput.required = true;
                    expInput.value = ext.requested_expired || '';
                    expInput.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px]';

                    const doNoIn = document.createElement('input');
                    doNoIn.type = 'text';
                    doNoIn.name = 'nomor_do';
                    doNoIn.value = p.nomor_do || '';
                    doNoIn.placeholder = 'No. DO Perpanjangan';
                    doNoIn.className = 'px-2 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-[11px]';

                    const fileIn = document.createElement('input');
                    fileIn.type = 'file';
                    fileIn.name = 'valid_do_file';
                    fileIn.required = false;
                    fileIn.title = 'Upload Valid DO Perpanjangan (opsional jika hanya perbarui tanggal)';
                    fileIn.className = 'text-[11px]';

                    const submitBtn = document.createElement('button');
                    submitBtn.type = 'submit';
                    submitBtn.className = 'btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer';
                    submitBtn.textContent = 'Simpan Valid DO Extend';

                    compForm.appendChild(expInput);
                    compForm.appendChild(doNoIn);
                    compForm.appendChild(fileIn);
                    compForm.appendChild(submitBtn);
                    card.appendChild(compForm);
                }

                histWrap.appendChild(card);
            });
        }
    }

    document.getElementById('modal-do-extension').classList.remove('hidden');
}
</script>
@endsection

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

    <div class="p-4 rounded-[14px] bg-[#FF9500]/12 border border-[#FF9500]/20 text-[13px] text-[#B25E00] dark:text-[#FF9F0A] flex items-start space-x-3 shadow-2xs backdrop-blur-md">
        <i data-lucide="alert-triangle" class="w-5 h-5 text-[#FF9500] shrink-0 mt-0.5"></i>
        <div>
            <strong class="font-bold">Monitoring Free Time &amp; SPJM:</strong> Kontainer wajib ditebus sebelum masa free time habis. Jika proyek berstatus <strong>SPJM / Jalur Merah</strong>, terbitkan Surat Tugas SPJM wajib untuk tim lapangan.
        </div>
    </div>

    @php
        $summaryExpired = (int) ($validDoSummary['expired_count'] ?? 0);
        $summaryCritical = (int) ($validDoSummary['critical_count'] ?? 0);
        $summaryWarning = (int) ($validDoSummary['warning_count'] ?? 0);
        $summaryMissing = (int) ($validDoSummary['missing_date_count'] ?? 0);
        $hasValidDoAlert = ($summaryExpired + $summaryCritical + $summaryWarning + $summaryMissing) > 0;
    @endphp
    <div class="rounded-[16px] {{ $hasValidDoAlert ? 'bg-rose-50/90 dark:bg-rose-950/25 border-rose-200 dark:border-rose-800/60' : 'bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-800/50' }} border p-4 shadow-2xs space-y-3">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
            <div class="flex items-start gap-2.5">
                <i data-lucide="{{ $hasValidDoAlert ? 'alarm-clock' : 'shield-check' }}" class="w-5 h-5 {{ $hasValidDoAlert ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400' }} shrink-0 mt-0.5"></i>
                <div>
                    <div class="text-[13px] font-bold {{ $hasValidDoAlert ? 'text-rose-900 dark:text-rose-100' : 'text-emerald-900 dark:text-emerald-100' }}">
                        Monitoring Masa Berlaku Valid DO &amp; Persiapan Perpanjangan DO
                    </div>
                    <p class="text-[11px] {{ $hasValidDoAlert ? 'text-rose-700/90 dark:text-rose-300/90' : 'text-emerald-700/85 dark:text-emerald-300/85' }}">
                        Tanggal Valid DO wajib dicatat saat upload Valid DO agar tim siap mengajukan perpanjangan DO (kembali ke Step 3) sebelum masa berlaku habis.
                    </p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-1.5 text-[11px] font-mono">
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expired'])) }}"
                   class="px-2.5 py-1 rounded-full font-bold {{ $summaryExpired > 0 ? 'bg-rose-600 text-white' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-600 dark:text-slate-300' }}">
                    Expired: {{ $summaryExpired }}
                </a>
                <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'expiring'])) }}"
                   class="px-2.5 py-1 rounded-full font-bold {{ ($summaryCritical + $summaryWarning) > 0 ? 'bg-amber-500 text-white' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-600 dark:text-slate-300' }}">
                    &le; 3 Hari: {{ $summaryCritical + $summaryWarning }} (Kritis &le;24j: {{ $summaryCritical }})
                </a>
                @if($summaryMissing > 0)
                    <a href="{{ route('core.do.index', array_merge(request()->except('valid_do_status', 'page'), ['valid_do_status' => 'missing_date'])) }}"
                       class="px-2.5 py-1 rounded-full font-bold bg-indigo-600 text-white">
                        Tanpa Tgl Valid: {{ $summaryMissing }}
                    </a>
                @endif
            </div>
        </div>

        @if(($expiringDoAlerts ?? collect())->isNotEmpty())
            <div class="grid grid-cols-1 md:grid-cols-2 gap-2 pt-1">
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
                    <div class="flex items-center justify-between gap-2 px-3 py-2 rounded-xl bg-white/90 dark:bg-[#1C1C1E]/90 border {{ $isPastAlert ? 'border-rose-300 dark:border-rose-800' : 'border-amber-300 dark:border-amber-800' }}">
                        <div class="min-w-0">
                            <div class="flex items-center gap-1.5 flex-wrap">
                                <a href="{{ route('core.document.show', $alertShp->id) }}" class="font-mono font-bold text-[12px] text-[#0284c7] hover:underline">{{ $alertShp->project_no }}</a>
                                <span class="px-1.5 py-0.5 rounded text-[10px] font-mono font-bold {{ $isPastAlert ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-200' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200' }}">
                                    {{ $isPastAlert ? 'EXPIRED' : ($hoursLeft <= 24 ? "KRITIS ({$hoursLeft}j)" : 'ALERT SEGERA HABIS') }}
                                </span>
                            </div>
                            <div class="text-[11px] text-slate-600 dark:text-slate-300 truncate">
                                {{ $alertShp->client?->nama_perusahaan ?? $alertShp->client?->name ?? 'Customer' }} &bull; Valid DO s/d <strong class="font-mono">{{ $alertShp->do_expired_at->format('d/m/Y H:i') }}</strong>
                            </div>
                        </div>
                        <button type="button"
                                data-do-extension="{!! $alertExtPayloadJson !!}"
                                onclick="openDoExtensionModalFromBtn(this)"
                                class="shrink-0 btn-apple-filled !h-7 !px-2.5 !text-[11px] cursor-pointer">
                            Perpanjang DO
                        </button>
                    </div>
                @endforeach
            </div>
        @endif
    </div>

    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10 shadow-sm overflow-hidden flex flex-col">
        <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="font-semibold text-[13px] text-black dark:text-white flex items-center space-x-2">
                <span>Antrian Shipment Tim DO</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] bg-black/[0.05] dark:bg-white/[0.08] text-black/70 dark:text-white/70 font-mono">{{ $shipments->total() }} Data</span>
            </div>
            <form method="GET" action="{{ route('core.do.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
                <select name="jenis" onchange="this.form.submit()" class="px-3 py-1.5 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[12px]">
                    <option value="">-- Semua Jenis (PIB &amp; PEB) --</option>
                    <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>PIB Impor (BC 2.0)</option>
                    <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>PEB Ekspor (BC 3.0)</option>
                </select>
                <select name="vendor_id" onchange="this.form.submit()" class="px-3 py-1.5 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[12px]">
                    <option value="">-- Semua Maskapai Pelayaran --</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" {{ request('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                    @endforeach
                </select>
                <select name="valid_do_status" onchange="this.form.submit()" class="px-3 py-1.5 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[12px]">
                    <option value="">-- Semua Masa Berlaku DO --</option>
                    <option value="expiring" {{ request('valid_do_status') === 'expiring' ? 'selected' : '' }}>Alert Valid DO (&le; 3 Hari / Expired)</option>
                    <option value="expired" {{ request('valid_do_status') === 'expired' ? 'selected' : '' }}>DO Sudah Expired</option>
                    <option value="missing_date" {{ request('valid_do_status') === 'missing_date' ? 'selected' : '' }}>DO Rilis Tanpa Tgl Valid</option>
                </select>
            </form>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full text-left text-[13px]">
                <thead class="text-[11px] font-semibold text-black/50 dark:text-white/50 tracking-normal bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/10">
                    <tr>
                        <th class="py-3 px-4">No. Proyek &amp; B/L</th>
                        <th class="py-3 px-4">Pelayaran &amp; ETA</th>
                        <th class="py-3 px-4">Status DO &amp; SPJM</th>
                        <th class="py-3 px-4">Dokumen &amp; Pembayaran</th>
                        <th class="py-3 px-4 text-right">Aksi Operasional</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/5 dark:divide-white/5">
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
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 font-mono">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-bold text-[#0284c7] hover:underline">{{ $shp->project_no }}</a>
                                    @if($shp->jenis_layanan === 'EKSPORT_BC30')
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/50">BC 3.0 PEB</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-sky-50 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50">BC 2.0 PIB</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-black/55 dark:text-white/55 font-sans mt-0.5">BL: {{ $shp->nomor_bl_awb ?? '-' }}</div>
                                <div class="text-[11px] text-black/45 dark:text-white/45 font-sans">{{ $shp->client?->nama_perusahaan ?? $shp->client?->name ?? '-' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-black dark:text-white">{{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}</div>
                                <div class="text-[11px] text-black/50 dark:text-white/50 font-mono">{{ $defaultRecipient ?: 'Email belum diset' }}</div>
                                <div class="text-[11px] mt-1 flex items-center gap-1.5">
                                    <span class="font-mono text-slate-700 dark:text-slate-300">ETA: {{ $shp->eta_date?->format('d/m/Y H:i') ?? 'TBA' }}</span>
                                    <button type="button"
                                            onclick="openEtaModal('{{ $shp->id }}', '{{ $etaInputVal }}')"
                                            class="text-[11px] font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline cursor-pointer">Edit ETA</button>
                                </div>
                                <div class="mt-1">
                                    <button type="button"
                                            data-shipping-account="{!! $shippingAccountPayloadJson !!}"
                                            onclick="openShippingAccountModalFromBtn(this)"
                                            class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[10px] font-mono font-semibold cursor-pointer
                                                {{ in_array($shippingAccStatus, ['AVAILABLE', 'ACTIVE', 'NOT_REQUIRED'], true)
                                                    ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300'
                                                    : (in_array($shippingAccStatus, ['MISSING_NEED_REG', 'PENDING_REG'], true)
                                                        ? 'bg-amber-50 text-amber-700 border border-amber-200 dark:bg-amber-950/40 dark:text-amber-300'
                                                        : 'bg-slate-100 text-slate-600 border border-slate-200 dark:bg-white/10 dark:text-slate-300') }}">
                                        @if($shippingAccStatus === 'NOT_REQUIRED')
                                            <span>&check; Tanpa Akun Khusus</span>
                                        @elseif(in_array($shippingAccStatus, ['AVAILABLE', 'ACTIVE'], true))
                                            <span>&check; Akun Pelayaran OK</span>
                                        @elseif(in_array($shippingAccStatus, ['MISSING_NEED_REG', 'PENDING_REG'], true))
                                            <span>&excl; Akun Pelayaran: Daftar Baru</span>
                                        @else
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
                            <td class="py-3 px-4 space-y-1">
                                @if($shp->status_do === 'DO_RELEASED' || $shp->do_is_released)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]">
                                        &check; DO RELEASED
                                    </span>
                                    <div class="text-[11px] text-black/45 dark:text-white/45 font-mono">No: {{ $shp->nomor_do ?? $shp->do_number }}</div>
                                @elseif($shp->status_tahap === 'DO_PROCESSING' || $shp->do_email_sent_at)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]">
                                        DO PROCESSING
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70">
                                        ANTRIAN DO
                                    </span>
                                @endif

                                @if($shp->do_expired_at)
                                    <div class="text-[11px] font-mono {{ $shp->do_expired_at->isPast() ? 'text-rose-600 dark:text-rose-400 font-bold' : ($doDaysLeft <= 3 ? 'text-amber-700 dark:text-amber-300 font-bold' : 'text-slate-600 dark:text-slate-300') }}">
                                        Valid DO s/d {{ $shp->do_expired_at->format('d/m/Y H:i') }}
                                    </div>
                                    @if(!$isClosedShipment)
                                        @if($shp->do_expired_at->isPast())
                                            <div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-200 border border-rose-200">
                                                    EXPIRED — Wajib Perpanjang DO
                                                </span>
                                            </div>
                                        @elseif($doHoursLeft <= 24)
                                            <div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-200 border border-rose-200">
                                                    KRITIS ({{ max(0, $doHoursLeft) }}j lagi)
                                                </span>
                                            </div>
                                        @elseif($doDaysLeft <= 3)
                                            <div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-bold bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-200 border border-amber-200">
                                                    ALERT ({{ max(1, $doDaysLeft) }}h lagi — Siapkan Extend)
                                                </span>
                                            </div>
                                        @else
                                            <div>
                                                <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/70">
                                                    Valid ({{ $doDaysLeft }}h lagi)
                                                </span>
                                            </div>
                                        @endif
                                    @endif
                                @elseif(($shp->status_do === 'DO_RELEASED' || $shp->do_is_released) && !$isClosedShipment)
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-100 text-indigo-800 dark:bg-indigo-900/40 dark:text-indigo-200 border border-indigo-200">
                                            Tgl Valid DO Wajib Diisi
                                        </span>
                                    </div>
                                @endif
                                @if($shp->do_paid_by_customer_remark)
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-bold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200/80">
                                            DO DIBAYAR CUSTOMER
                                        </span>
                                    </div>
                                @endif
                                @if(($shp->doExtensions ?? collect())->isNotEmpty())
                                    @php $latestExt = $shp->doExtensions->sortByDesc('extension_no')->first(); @endphp
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[10px] font-mono font-semibold bg-amber-50 text-amber-800 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80">
                                            Extend #{{ $latestExt->extension_no }}: {{ $latestExt->status }}
                                        </span>
                                    </div>
                                @endif
                                @if($isSpjm)
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                                            WAJIB SPJM
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-xs space-y-1">
                                <div class="text-slate-700 dark:text-slate-300 font-mono">
                                    {{ $shp->doDocuments->count() }} Berkas DO
                                    @if($shp->doDocuments->count() > 0)
                                        &bull; <a href="{{ route('core.do.download-all-pdf', $shp->id) }}" class="text-[#0284c7] font-bold hover:underline">Download All (1 PDF)</a>
                                    @endif
                                </div>
                                @if($shp->doDocuments->whereNotNull('doc_category')->isNotEmpty())
                                    <div class="flex flex-wrap gap-1">
                                        @foreach($shp->doDocuments->whereNotNull('doc_category')->take(3) as $catDoc)
                                            <span class="px-1.5 py-0.5 rounded text-[10px] font-mono bg-sky-50 text-[#0284c7] dark:bg-sky-950/40 dark:text-sky-300 border border-sky-200/60">{{ $catDoc->doc_category }}</span>
                                        @endforeach
                                    </div>
                                @endif
                                @foreach($shp->doPaymentRequests->take(2) as $dpr)
                                    <div class="text-[11px] font-mono px-2 py-0.5 rounded {{ $dpr->payment_option === 'CLIENT_PAY' ? 'bg-indigo-50 text-indigo-800 dark:bg-indigo-950/40 dark:text-indigo-200 border border-indigo-200/70' : 'bg-slate-100 dark:bg-white/10' }} inline-block">
                                        {{ $dpr->is_extension ? '[Extend] ' : '' }}{{ $dpr->request_no }} ({{ $dpr->payment_option === 'CLIENT_PAY' ? 'Customer' : 'Finance' }}): <strong>{{ $dpr->status }}</strong>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if($needsExtendAlert)
                                        <button type="button"
                                                data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                onclick="openDoExtensionModalFromBtn(this)"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] !bg-amber-500/15 !text-amber-700 dark:!text-amber-300 cursor-pointer">
                                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5"></i>
                                            <span>Perpanjang DO</span>
                                        </button>
                                    @endif
                                    @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                        <button type="button"
                                                onclick="openReleaseModal('{{ $shp->id }}', '{{ $shp->project_no }}')"
                                                class="btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer">
                                            <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                                            <span>Rilis DO</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                data-do-email="{!! $doEmailPayloadJson !!}"
                                                onclick="openDoEmailModalFromBtn(this)"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] cursor-pointer">
                                            <i data-lucide="mail" class="w-3.5 h-3.5"></i>
                                            <span>Email DO</span>
                                        </button>
                                    @endif

                                    <x-action-menu :width="245" title="Opsi Dokumen DO">
                                        <button type="button"
                                                data-shipping-account="{!! $shippingAccountPayloadJson !!}"
                                                onclick="openShippingAccountModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="user-check" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i>
                                            <span>Cek Akun Pelayaran (Step 2)</span>
                                        </button>
                                        @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                            <button type="button"
                                                    data-do-email="{!! $doEmailPayloadJson !!}"
                                                    onclick="openDoEmailModalFromBtn(this)"
                                                    @click="open = false"
                                                    class="action-menu-item text-sky-600 dark:text-sky-400">
                                                <i data-lucide="mail" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Email Request DO (Step 3)</span>
                                            </button>
                                        @endif
                                        <button type="button"
                                                data-do-docs="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoDocsModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="upload" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Upload Inv / Valid DO (Step 4 &amp; 7)</span>
                                        </button>
                                        <button type="button"
                                                data-do-payment="{!! $doPaymentPayloadJson !!}"
                                                onclick="openDoPaymentModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="wallet" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i>
                                            <span>Req Bayar DO (Step 5)</span>
                                        </button>
                                        <button type="button"
                                                data-do-extension="{!! $doExtensionPayloadJson !!}"
                                                onclick="openDoExtensionModalFromBtn(this)"
                                                @click="open = false"
                                                class="action-menu-item text-amber-600 dark:text-amber-400">
                                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Perpanjang DO (Step 9)</span>
                                        </button>

                                        <div class="action-menu-divider"></div>

                                        <a href="{{ route('pdf.do-request', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-text" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Surat DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-do', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-check" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Surat Tugas DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-spjm', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item {{ $isSpjm ? '!text-rose-600 dark:!text-rose-400 font-semibold' : '' }}">
                                            <i data-lucide="shield-alert" class="w-3.5 h-3.5 shrink-0"></i>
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
<div id="modal-release-do" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Konfirmasi Rilis Delivery Order (DO)</h3>
            <button type="button" onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-release-do" action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Nomor DO Resmi *</label>
                <input type="text" name="do_number" required placeholder="DO-MAE-2026-001" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Masa Berlaku DO *</label>
                <input type="date" name="do_expired_at" required value="{{ now()->addDays(7)->format('Y-m-d') }}" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Unggah Berkas DO Asli</label>
                <input type="file" name="do_file" class="w-full text-[12px]">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan &amp; Rilis DO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Email DO (Subjek & Body Editable + Multi-CC Bebas + B/L & ETA) -->
<div id="modal-do-email" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Kirim Email Permintaan DO Pelayaran</h3>
                <p class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">Proyek: <span id="do_email_project_label" class="font-mono font-semibold text-[#0284c7]">-</span></p>
            </div>
            <button type="button" onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-email" action="" method="POST" class="space-y-3.5">
            @csrf
            <input type="hidden" name="cc_finance" value="0">
            <input type="hidden" id="do_email_cc_hidden" name="cc_emails" value="">

            <div>
                <label class="block font-semibold mb-1 text-[12px]">Email Penerima (To) *</label>
                <input type="email" id="do_email_recipient" name="recipient_email" required placeholder="import.doc@pelayaran.com" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-[12px]">
            </div>

            <div>
                <div class="flex flex-wrap items-center justify-between gap-2 mb-1">
                    <label class="font-semibold text-[12px]">CC Email (Bebas Multi-Email)</label>
                    @if(!empty($financeEmail))
                        <button type="button" id="do_cc_finance_quick_btn" onclick="addDoCcEmail(@js($financeEmail))"
                                class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer hidden">
                            + CC Finance ({{ $financeEmail }})
                        </button>
                    @endif
                </div>
                <div class="rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-2">
                    <div id="do_cc_chips" class="flex flex-wrap gap-1.5 empty:hidden"></div>
                    <div class="flex items-center gap-2">
                        <input type="text" id="do_cc_input"
                               placeholder="Ketik / tempel beberapa email CC (pisah dengan koma, spasi, titik koma, atau Enter)..."
                               class="flex-1 min-w-0 bg-transparent text-[12px] font-mono text-black dark:text-white placeholder:text-black/40 dark:placeholder:text-white/40 focus:outline-none px-1 py-1">
                        <button type="button" onclick="addDoCcFromInput()" class="btn-apple-gray !h-7 !px-2.5 !text-[11px] shrink-0 cursor-pointer">
                            + Tambah
                        </button>
                    </div>
                </div>
                <p id="do_cc_error" class="hidden text-[11px] text-rose-600 dark:text-rose-400 mt-1 font-medium"></p>
                <p class="text-[11px] text-black/45 dark:text-white/45 mt-1">Bisa isi 0, 1, atau banyak email CC. Klik tanda &times; pada chip untuk menghapus.</p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">No. B/L (Auto-fill / Edit)</label>
                    <input type="text" id="do_email_bl" name="bl_number" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-[12px]">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Edit ETA Kapal</label>
                    <input type="datetime-local" id="do_email_eta" name="eta_date" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[12px]">
                </div>
            </div>

            <div>
                <label class="block font-semibold mb-1 text-[12px]">Subjek Email *</label>
                <input type="text" id="do_email_subject" name="email_subject" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[12px]">
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-semibold text-[12px]">Body / Isi Email (Editable Langsung) *</label>
                    <button type="button" onclick="resetDoEmailTemplate()" class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer">
                        Reset ke Template Default
                    </button>
                </div>
                <textarea id="do_email_body" name="email_body" rows="11" required
                          class="w-full px-3 py-2.5 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[12px] leading-relaxed font-sans"></textarea>
                <p class="text-[11px] text-black/45 dark:text-white/45 mt-1">Teks di atas akan dikirim langsung sebagai isi email beserta signature resmi akun DO.</p>
            </div>

            <div>
                <label class="inline-flex items-center gap-2 text-[12px] font-medium text-slate-700 dark:text-slate-200 cursor-pointer">
                    <input type="checkbox" name="attach_do_letter" value="1" checked class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                    <span>Lampirkan otomatis PDF Surat Permohonan Rilis DO</span>
                </label>
            </div>

            <div class="flex justify-end gap-2 pt-2 border-t border-black/5 dark:border-white/5">
                <button type="button" onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Kirim Email DO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 3: Edit ETA -->
<div id="modal-do-eta" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Update ETA Kedatangan (Tim DO)</h3>
            <button type="button" onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-eta" action="" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Tanggal &amp; Jam ETA *</label>
                <input type="datetime-local" id="do_only_eta" name="eta_date" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Catatan Perubahan</label>
                <input type="text" name="notes" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan ETA</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4: Upload Fleksibel Dokumen DO -->
<div id="modal-do-docs" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Upload Berkas DO Fleksibel (<span id="do_docs_proj"></span>)</h3>
            <button type="button" onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-docs" action="" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Kategori Dokumen DO *</label>
                    <select id="do_docs_category" name="doc_category" onchange="toggleDoDocsCategoryFields()" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                        <option value="INVOICE_DO">Invoice DO Pelayaran (Step 4)</option>
                        <option value="VALID_DO">Valid DO Resmi (Step 7)</option>
                        <option value="EXTENSION_INVOICE">Invoice Perpanjangan DO (Step 9 &rarr; Step 4)</option>
                        <option value="EXTENSION_DO">Valid DO Perpanjangan (Step 9 &rarr; Step 7)</option>
                        <option value="OTHER">Dokumen Pendukung Lainnya</option>
                    </select>
                </div>
                <div id="do_docs_ext_wrap" class="hidden">
                    <label class="block font-semibold mb-1 text-[12px]">Tautkan ke Perpanjangan DO (Opsional)</label>
                    <select id="do_docs_extension_id" name="do_extension_id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                        <option value="">-- Tidak Terkait Perpanjangan --</option>
                    </select>
                </div>
            </div>
            <div id="do_docs_expired_wrap" class="hidden rounded-xl bg-amber-50/80 dark:bg-amber-950/30 border border-amber-200 dark:border-amber-800/60 p-3">
                <label class="block font-semibold mb-1 text-[12px] text-amber-900 dark:text-amber-200">Tanggal Valid / Expired DO *</label>
                <input type="datetime-local" id="do_docs_expired_at" name="do_expired_at" class="w-full px-3 py-2 rounded-[10px] border border-amber-300 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-xs">
                <p class="text-[11px] text-amber-800/80 dark:text-amber-300/80 mt-1">Wajib dicantumkan agar sistem menampilkan alert masa berlaku Valid DO di dashboard Tim DO.</p>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Judul / Nama Dokumen Bebas *</label>
                <input type="text" name="title" required placeholder="Contoh: Invoice Pelayaran / Valid DO / Surat Pengantar" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">File Berkas *</label>
                <input type="file" name="file" required class="w-full text-xs">
            </div>
            <div class="flex justify-between items-center pt-2">
                <a id="do_docs_download_all" href="#" class="text-xs font-bold text-[#0284c7] hover:underline">Download All DO (1 PDF)</a>
                <div class="flex gap-2">
                    <button type="button" onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9">Unggah</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal 5: Pengajuan Pembayaran DO (Opsi 1 Finance vs Opsi 2 Client) -->
<div id="modal-do-payment" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Pengajuan Pembayaran DO</h3>
            <button type="button" onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-payment" action="" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Skema Pembayaran DO *</label>
                <select id="do_pay_option" name="payment_option" required onchange="toggleDoPaymentOptionFields()" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="FINANCE_PAY">Opsi 1 — Diajukan &amp; Dibayar oleh Finance (Email Finance + Attachment Inv DO)</option>
                    <option value="CLIENT_PAY">Opsi 2 — Dibayar Langsung oleh Customer (Email Customer + CC Finance + Attachment Inv DO)</option>
                </select>
            </div>

            <div id="do_pay_client_notice" class="hidden rounded-xl bg-indigo-50 dark:bg-indigo-950/40 border border-indigo-200 dark:border-indigo-800/60 p-3 text-xs text-indigo-900 dark:text-indigo-200 space-y-2">
                <div class="font-bold flex items-center gap-1.5">
                    <i data-lucide="info" class="w-4 h-4 shrink-0 text-indigo-600 dark:text-indigo-300"></i>
                    <span>Remark Pembayaran Customer &amp; Pengiriman Email (Step 5)</span>
                </div>
                <p class="text-[11px] leading-relaxed">
                    Sistem akan otomatis memberi remark <strong>DO DIBAYAR LANGSUNG OLEH CUSTOMER</strong> di sistem &amp; email, mengirim email beserta lampiran Invoice DO <strong>To Customer</strong>, dan <strong>CC Finance</strong> agar tidak tercatat sebagai beban talangan perusahaan.
                </p>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5 pt-1">
                    <div>
                        <label class="block font-semibold mb-1 text-[11px]">Email Customer (To) *</label>
                        <input type="email" id="do_pay_recipient" name="recipient_email" placeholder="import@customer.co.id"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[11px]">CC Email (Finance Otomatis + Tambahan)</label>
                        <input type="text" id="do_pay_cc" name="cc_emails" placeholder="finance@company.co.id, pic@customer.co.id"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[11px]">Remark Pembayaran DO (Muncul di Email &amp; Finance)</label>
                    <input type="text" id="do_pay_remark" name="paid_by_remark" value="DO DIBAYAR LANGSUNG OLEH CUSTOMER"
                           class="w-full px-2.5 py-1.5 rounded-lg border border-indigo-200 dark:border-indigo-700 bg-white dark:bg-[#2C2C2E] text-xs font-semibold">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Nominal Tagihan DO (Rp) *</label>
                    <input type="number" step="1" min="1" name="amount_idr" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Vendor / Pelayaran</label>
                    <input type="text" id="do_pay_vendor" name="vendor_name" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Info Rekening Transfer Pelayaran</label>
                <input type="text" name="bank_account_info" placeholder="Bank Mandiri / BCA No. Rek ..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Pilih Invoice DO Tersimpan (Step 4)</label>
                    <select id="do_pay_existing_doc" name="existing_do_document_id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                        <option value="">-- Atau Upload File Baru di Samping --</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Atau Upload File Invoice DO Baru</label>
                    <input type="file" name="invoice_file" class="w-full text-xs">
                </div>
            </div>
            <div id="do_pay_extension_wrap" class="hidden grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70">
                <label class="inline-flex items-center gap-2 text-xs font-semibold text-amber-900 dark:text-amber-200 cursor-pointer">
                    <input type="checkbox" id="do_pay_is_extension" name="is_extension" value="1" class="rounded border-amber-300 text-amber-600">
                    <span>Pembayaran Perpanjangan DO (Extend)</span>
                </label>
                <select id="do_pay_extension_id" name="do_extension_id" class="w-full px-3 py-1.5 rounded-lg border border-amber-200 dark:border-amber-700 bg-white dark:bg-[#2C2C2E] text-xs">
                    <option value="">-- Pilih Pengajuan Perpanjangan DO --</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Catatan Tambahan</label>
                <input type="text" name="notes" placeholder="Keterangan invoice / jadwal jatuh tempo transfer" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Kirim Pengajuan DO (+ Email &amp; Inv)</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 6: Cek Akun Pelayaran Customer (Step 2 Tim DO) -->
<div id="modal-do-shipping-account" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-shipping-account').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Cek Akun Pelayaran Customer (Step 2)</h3>
                <p class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">
                    Proyek: <span id="do_acc_proj" class="font-mono font-semibold text-[#0284c7]">-</span> &middot;
                    Customer: <span id="do_acc_client" class="font-semibold">-</span>
                </p>
            </div>
            <button type="button" onclick="document.getElementById('modal-do-shipping-account').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <div id="do_acc_existing_list" class="mb-4 space-y-1.5 empty:hidden"></div>
        <form id="form-do-shipping-account" action="" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Hasil Cek Ketersediaan Akun Pelayaran *</label>
                <select id="do_acc_status" name="account_status" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    <option value="AVAILABLE">Tersedia / Aktif — Customer Sudah Terdaftar di Portal Pelayaran</option>
                    <option value="MISSING_NEED_REG">Belum Ada — Perlu Registrasi / Pembuatan Akun Baru</option>
                    <option value="NOT_REQUIRED">Tidak Perlu Akun Khusus Pelayaran</option>
                </select>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Nama Pelayaran *</label>
                    <input type="text" id="do_acc_line" name="shipping_line_name" required placeholder="Maersk / MSC / CMA CGM" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Kode / Username Akun Pelayaran</label>
                    <input type="text" id="do_acc_code" name="account_code" placeholder="ID Portal Pelayaran" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Email Terdaftar di Pelayaran</label>
                <input type="email" id="do_acc_email" name="account_email" placeholder="account@customer.co.id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Catatan Verifikasi / Tindak Lanjut</label>
                <input type="text" id="do_acc_notes" name="notes" placeholder="Catatan registrasi atau akun aktif" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2 border-t border-black/5 dark:border-white/5">
                <button type="button" onclick="document.getElementById('modal-do-shipping-account').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan Hasil Cek Akun</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 7: Perpanjangan DO (Step 9 Tim DO) -->
<div id="modal-do-extension" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-extension').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px] space-y-5">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
            <div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Perpanjangan Masa Berlaku DO (Step 9)</h3>
                <p class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">
                    Proyek: <span id="do_ext_proj" class="font-mono font-semibold text-[#0284c7]">-</span> &middot;
                    Expired DO Saat Ini: <span id="do_ext_current_exp" class="font-mono font-semibold text-amber-600">-</span>
                </p>
            </div>
            <button type="button" onclick="document.getElementById('modal-do-extension').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>

        <div class="rounded-xl bg-sky-50/90 dark:bg-sky-950/30 border border-sky-200 dark:border-sky-800/60 p-3 text-[11px] text-sky-900 dark:text-sky-100 space-y-1">
            <div class="font-bold">Alur Siklus Perpanjangan DO (Kembali ke Step 3):</div>
            <div>
                <span class="font-mono font-semibold">Step 3:</span> Kirim ulang email permohonan perpanjangan ke pelayaran &rarr;
                <span class="font-mono font-semibold">Step 4:</span> Upload invoice perpanjangan &rarr;
                <span class="font-mono font-semibold">Step 5-6:</span> Req &amp; tunggu pembayaran Finance/Customer &rarr;
                <span class="font-mono font-semibold">Step 7-8:</span> Upload Valid DO &amp; tgl valid baru.
            </div>
        </div>

        <div id="do_ext_history_wrap" class="space-y-2 empty:hidden"></div>

        <form id="form-do-extension" action="" method="POST" class="space-y-3.5 pt-2 border-t border-black/5 dark:border-white/5">
            @csrf
            <div class="text-xs font-bold text-slate-800 dark:text-slate-100">Ajukan Permohonan Perpanjangan DO Baru (+ Email ke Pelayaran)</div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Tanggal Expired Baru Dimohonkan *</label>
                    <input type="datetime-local" id="do_ext_requested_at" name="requested_expired_at" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Email Pelayaran (To) *</label>
                    <input type="email" id="do_ext_recipient" name="recipient_email" required placeholder="import.doc@pelayaran.com" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Alasan Perpanjangan DO *</label>
                <input type="text" id="do_ext_reason" name="reason" required placeholder="Contoh: Menunggu proses pemeriksaan fisik SPJM / pembongkaran kontainer" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">CC Email (Bebas, pisah koma)</label>
                    <input type="text" id="do_ext_cc" name="cc_emails" placeholder="finance@company.co.id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Subjek Email Perpanjangan *</label>
                    <input type="text" id="do_ext_subject" name="email_subject" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Isi Email Permohonan Perpanjangan DO *</label>
                <textarea id="do_ext_body" name="email_body" rows="5" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-extension').classList.add('hidden')" class="btn-apple-gray !h-9">Tutup</button>
                <button type="submit" class="btn-apple-filled !h-9">Kirim Permohonan Perpanjangan DO</button>
            </div>
        </form>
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
    showDoCcError('');
    renderDoCcChips();

    resetDoEmailTemplate();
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

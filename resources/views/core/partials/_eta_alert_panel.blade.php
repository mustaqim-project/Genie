@php
    $etaHighCount = (int) ($etaAlertSummary['high_count'] ?? 0);
    $etaMediumCount = (int) ($etaAlertSummary['medium_count'] ?? 0);
    $etaActiveFilter = strtoupper((string) request('eta_alert', ''));
    $hasEtaHigh = $etaHighCount > 0;
    $modRaw = (string) ($moduleLabel ?? '');
    $etaHeading = str_contains($modRaw, 'DO')
        ? 'Kedatangan DO'
        : (str_contains($modRaw, 'Traffic') ? 'Kedatangan Traffic' : 'Kedatangan Kargo');
@endphp

<section aria-labelledby="eta-two-tier-heading"
         class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $hasEtaHigh ? 'border-rose-200/90 dark:border-rose-900/50' : 'border-black/[0.06] dark:border-white/[0.08]' }} overflow-hidden">
    <div class="p-4 sm:px-5 sm:py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-start gap-3 min-w-0">
            <div class="w-8 h-8 rounded-xl flex items-center justify-center shrink-0 {{ $hasEtaHigh ? 'bg-rose-500/10 text-rose-600 dark:text-rose-400' : 'bg-amber-500/10 text-amber-600 dark:text-amber-400' }}">
                <i data-lucide="bell-ring" aria-hidden="true" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0">
                <div class="flex flex-wrap items-center gap-2">
                    <h2 id="eta-two-tier-heading" class="text-[14px] font-semibold text-slate-900 dark:text-white leading-snug">
                        {{ $etaHeading }}
                    </h2>
                    @if($hasEtaHigh)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-rose-500/12 text-rose-700 dark:text-rose-300">
                            Prioritas tinggi
                        </span>
                    @elseif($etaMediumCount > 0)
                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-medium bg-amber-500/12 text-amber-700 dark:text-amber-300">
                            Perlu dipantau
                        </span>
                    @endif
                </div>
                <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5 leading-snug"
                   title="ETA <= H-1, Hari Ini, atau Lewat memicu Alert HIGH dan masuk To-Do List. ETA >= H-2 masuk Alert MEDIUM.">
                    Pengingat jadwal sandar dan kedatangan kapal mendekati tenggat.
                    <span class="text-slate-400 dark:text-slate-500">(≤ H-1 otomatis ke To-Do · ≥ H-2 pantau)</span>
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 overflow-x-auto snap-x pb-1 lg:pb-0 text-[12px] font-medium tabular-nums shrink-0">
            <a href="{{ route($routeName, array_merge(request()->except('eta_alert', 'page'), ['eta_alert' => 'HIGH'])) }}"
               title="ETA <= H-1, Hari Ini, atau Lewat (otomatis masuk To-Do List)"
               class="snap-start inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $etaActiveFilter === 'HIGH' ? 'bg-rose-600 text-white border-rose-600 font-semibold' : ($etaHighCount > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : 'bg-black/[0.02] text-slate-600 border-black/[0.08] hover:bg-black/[0.05] dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $etaActiveFilter === 'HIGH' ? 'bg-white' : ($etaHighCount > 0 ? 'bg-rose-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                <span>ALERT HIGH</span>
                <span class="font-mono font-semibold">{{ $etaHighCount }}</span>
            </a>
            <a href="{{ route($routeName, array_merge(request()->except('eta_alert', 'page'), ['eta_alert' => 'MEDIUM'])) }}"
               title="ETA >= H-2 (perlu dipantau)"
               class="snap-start inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] {{ $etaActiveFilter === 'MEDIUM' ? 'bg-amber-600 text-white border-amber-600 font-semibold' : ($etaMediumCount > 0 ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800/60' : 'bg-black/[0.02] text-slate-600 border-black/[0.08] hover:bg-black/[0.05] dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $etaActiveFilter === 'MEDIUM' ? 'bg-white' : ($etaMediumCount > 0 ? 'bg-amber-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                <span>ALERT MEDIUM</span>
                <span class="font-mono font-semibold">{{ $etaMediumCount }}</span>
            </a>
            @if(in_array($etaActiveFilter, ['HIGH', 'MEDIUM'], true))
                <a href="{{ route($routeName, request()->except('eta_alert', 'page')) }}"
                   class="snap-start inline-flex items-center gap-1 min-h-[44px] sm:min-h-[34px] px-2.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-black/[0.04] dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap shrink-0">
                    <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Reset</span>
                </a>
            @endif
        </div>
    </div>

    @if(($etaAlertShipments ?? collect())->isNotEmpty())
        <div class="border-t border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08]">
            @foreach($etaAlertShipments as $etaShp)
                @php
                    $etaMeta = $etaShp->eta_status_info;
                    $isHighEta = ($etaMeta['alert_level'] ?? '') === 'HIGH';
                    $etaCustomer = $etaShp->client?->nama_perusahaan ?? $etaShp->client?->name ?? 'Customer';
                    $etaVessel = $etaShp->nama_kapal ?: ($etaShp->shippingVendor?->name ?: ($etaShp->nomor_bl_awb ?: '-'));
                @endphp
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-4 sm:px-5 py-3 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors">
                    <div class="min-w-0 space-y-1">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="{{ route('core.document.show', $etaShp->id) }}"
                               class="font-mono font-semibold text-[13px] text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">
                                {{ $etaShp->project_no }}
                            </a>
                            @if($isHighEta)
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-rose-500/12 text-rose-700 dark:text-rose-300 tabular-nums">
                                    <span>ALERT HIGH</span>
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ $etaMeta['h_label'] }}</span>
                                </span>
                                <a href="{{ route('todos.index', ['division' => str_contains($modRaw, 'DO') ? 'DO' : (str_contains($modRaw, 'Traffic') ? 'TRAFFIC' : '')]) }}"
                                   class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-medium bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                                    <i data-lucide="check-square" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                    <span>Masuk To-Do List</span>
                                </a>
                            @else
                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-500/12 text-amber-800 dark:text-amber-300 tabular-nums">
                                    <span>ALERT MEDIUM</span>
                                    <span aria-hidden="true">&middot;</span>
                                    <span>{{ $etaMeta['h_label'] }}</span>
                                </span>
                            @endif
                        </div>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-[12px] text-slate-600 dark:text-slate-300">
                            <span class="font-medium text-slate-800 dark:text-slate-200">{{ $etaCustomer }}</span>
                            <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&middot;</span>
                            <span class="truncate max-w-[260px]">{{ $etaVessel }}</span>
                            <span class="text-slate-300 dark:text-slate-600" aria-hidden="true">&middot;</span>
                            <span>ETA <strong class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">{{ $etaShp->eta_date?->format('d/m/Y') ?? '-' }}</strong></span>
                        </div>
                    </div>
                    <a href="{{ route('core.document.show', $etaShp->id) }}"
                       class="inline-flex items-center gap-1 text-[12px] font-medium text-[#0284c7] dark:text-[#38bdf8] hover:underline shrink-0 whitespace-nowrap self-start sm:self-center">
                        <span>Lihat pengiriman</span>
                        <i data-lucide="arrow-right" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    </a>
                </div>
            @endforeach
        </div>
    @endif
</section>

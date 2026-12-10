@php
    $etaHighCount = (int) ($etaAlertSummary['high_count'] ?? 0);
    $etaMediumCount = (int) ($etaAlertSummary['medium_count'] ?? 0);
    $etaActiveFilter = strtoupper((string) request('eta_alert', ''));
    $hasEtaHigh = $etaHighCount > 0;
@endphp

<section aria-labelledby="eta-two-tier-heading"
         class="rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $hasEtaHigh ? 'border-rose-200/90 dark:border-rose-900/60' : 'border-black/[0.08] dark:border-white/[0.1]' }} shadow-2xs p-4 sm:p-5 space-y-4">
    <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex items-start gap-3 min-w-0">
            <div class="w-9 h-9 rounded-xl flex items-center justify-center shrink-0 {{ $hasEtaHigh ? 'bg-rose-50 text-rose-600 dark:bg-rose-950/50 dark:text-rose-400' : 'bg-amber-50 text-amber-600 dark:bg-amber-950/50 dark:text-amber-400' }}">
                <i data-lucide="bell-ring" aria-hidden="true" class="w-4 h-4"></i>
            </div>
            <div class="min-w-0">
                <h2 id="eta-two-tier-heading" class="text-[14px] font-semibold text-slate-900 dark:text-white leading-snug">
                    Alert Kedatangan ETA ({{ $moduleLabel ?? 'DO & Traffic' }}): HIGH (&le; H-1) &amp; MEDIUM (&ge; H-2)
                </h2>
                <p class="text-[12px] text-slate-600 dark:text-slate-400 mt-0.5 leading-relaxed">
                    ETA <strong>H-1, Hari Ini, atau Lewat</strong> otomatis memicu <strong>Alert HIGH</strong> dan masuk ke <strong>To-Do List</strong>. ETA <strong>H-2 ke atas</strong> masuk kategori <strong>Alert MEDIUM</strong>.
                </p>
            </div>
        </div>

        <div class="flex items-center gap-2 overflow-x-auto snap-x pb-1 lg:pb-0 text-[12px] font-medium tabular-nums shrink-0">
            <a href="{{ route($routeName, array_merge(request()->except('eta_alert', 'page'), ['eta_alert' => 'HIGH'])) }}"
               class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 {{ $etaActiveFilter === 'HIGH' ? 'bg-rose-600 text-white border-rose-600 font-semibold' : ($etaHighCount > 0 ? 'bg-rose-50 text-rose-800 border-rose-200 hover:bg-rose-100 dark:bg-rose-950/40 dark:text-rose-200 dark:border-rose-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $etaActiveFilter === 'HIGH' ? 'bg-white' : ($etaHighCount > 0 ? 'bg-rose-500 animate-pulse' : 'bg-slate-400') }}" aria-hidden="true"></span>
                <span>Alert HIGH (&le; H-1): {{ $etaHighCount }} &bull; To-Do List</span>
            </a>
            <a href="{{ route($routeName, array_merge(request()->except('eta_alert', 'page'), ['eta_alert' => 'MEDIUM'])) }}"
               class="snap-start inline-flex items-center gap-1.5 min-h-[36px] px-3 py-1.5 rounded-xl border transition-colors whitespace-nowrap shrink-0 {{ $etaActiveFilter === 'MEDIUM' ? 'bg-amber-600 text-white border-amber-600 font-semibold' : ($etaMediumCount > 0 ? 'bg-amber-50 text-amber-900 border-amber-200 hover:bg-amber-100 dark:bg-amber-950/40 dark:text-amber-200 dark:border-amber-800/60' : 'bg-slate-50 text-slate-700 border-slate-200 hover:bg-slate-100 dark:bg-white/[0.04] dark:text-slate-300 dark:border-white/10') }}">
                <span class="w-1.5 h-1.5 rounded-full {{ $etaActiveFilter === 'MEDIUM' ? 'bg-white' : ($etaMediumCount > 0 ? 'bg-amber-500' : 'bg-slate-400') }}" aria-hidden="true"></span>
                <span>Alert MEDIUM (&ge; H-2): {{ $etaMediumCount }}</span>
            </a>
            @if(in_array($etaActiveFilter, ['HIGH', 'MEDIUM'], true))
                <a href="{{ route($routeName, request()->except('eta_alert', 'page')) }}"
                   class="snap-start inline-flex items-center gap-1 min-h-[36px] px-2.5 py-1.5 rounded-xl text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.08] transition-colors whitespace-nowrap shrink-0">
                    <i data-lucide="x" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Reset</span>
                </a>
            @endif
        </div>
    </div>

    @if(($etaAlertShipments ?? collect())->isNotEmpty())
        <div class="rounded-xl border border-black/[0.08] dark:border-white/[0.1] divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden bg-slate-50/60 dark:bg-white/[0.02]">
            @foreach($etaAlertShipments as $etaShp)
                @php
                    $etaMeta = $etaShp->eta_status_info;
                    $isHighEta = ($etaMeta['alert_level'] ?? '') === 'HIGH';
                @endphp
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2.5 px-3.5 py-2.5">
                    <div class="min-w-0 space-y-0.5">
                        <div class="flex items-center gap-2 flex-wrap">
                            <a href="{{ route('core.document.show', $etaShp->id) }}" class="font-mono font-semibold text-[13px] text-[#0284c7] dark:text-[#38bdf8] hover:underline tabular-nums">{{ $etaShp->project_no }}</a>
                            @if($isHighEta)
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-bold bg-rose-100 text-rose-800 dark:bg-rose-950/60 dark:text-rose-200 tabular-nums">
                                    ALERT HIGH &bull; {{ $etaMeta['h_label'] }}
                                </span>
                                <a href="{{ route('todos.index') }}" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[10.5px] font-semibold bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                                    <i data-lucide="check-square" aria-hidden="true" class="w-3 h-3 shrink-0"></i>
                                    <span>Masuk To-Do List</span>
                                </a>
                            @else
                                <span class="inline-flex items-center px-2 py-0.5 rounded-md text-[11px] font-semibold bg-amber-100 text-amber-900 dark:bg-amber-950/60 dark:text-amber-200 tabular-nums">
                                    ALERT MEDIUM &bull; {{ $etaMeta['h_label'] }}
                                </span>
                            @endif
                        </div>
                        <div class="text-[12px] text-slate-600 dark:text-slate-300 truncate">
                            {{ $etaShp->client?->nama_perusahaan ?? $etaShp->client?->name ?? 'Customer' }}
                            &bull; {{ $etaShp->nama_kapal ?: ($etaShp->shippingVendor?->name ?: ($etaShp->nomor_bl_awb ?: '-')) }}
                            &bull; ETA <strong class="font-mono font-semibold text-slate-900 dark:text-white tabular-nums">{{ $etaShp->eta_date?->format('d/m/Y H:i') ?? '-' }}</strong>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</section>

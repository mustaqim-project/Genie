    <!-- 0B. Enterprise Risk Management & Flexible Next-Stage Progression Bar -->
    @if(isset($riskAssessment))
    <section class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs"
             x-data="{ showGates: false }">
        <div class="min-w-0 flex-1 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold
                    @if($riskAssessment['risk_level'] === 'CRITICAL') bg-rose-500/15 text-rose-600 dark:text-rose-400
                    @elseif($riskAssessment['risk_level'] === 'HIGH') bg-amber-500/15 text-amber-600 dark:text-amber-400
                    @else bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 @endif">
                    Risiko: {{ $riskAssessment['risk_level'] }}
                </span>
                <span class="font-semibold text-slate-900 dark:text-white">Kesiapan Data: {{ $riskAssessment['readiness_score'] }}%</span>
                <button type="button" @click="showGates = !showGates" class="text-[#0284c7] hover:underline font-medium cursor-pointer">
                    <span x-text="showGates ? 'Tutup Rincian Mitigasi' : 'Lihat {{ count($riskAssessment['gates']) }} Gate Mitigasi'"></span>
                </button>
            </div>
            <div x-show="showGates" x-cloak class="pt-2 border-t border-black/5 dark:border-white/10 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($riskAssessment['gates'] as $gate)
                <div class="flex items-start gap-2 text-[11px] {{ $gate['passed'] ? 'text-slate-500 dark:text-slate-400' : 'text-rose-600 dark:text-rose-400 font-medium' }}">
                    <span class="shrink-0">{{ $gate['passed'] ? '✓' : '!' }}</span>
                    <span class="min-w-0">{{ $gate['label'] }}: {{ $gate['detail'] }}</span>
                </div>
                @endforeach
            </div>
        </div>

        @if($riskAssessment['next_stage'])
        <form method="POST" action="{{ route('core.document.advance-stage', $shipment->id) }}" class="flex flex-wrap items-center gap-2 shrink-0">
            @csrf
            <input type="hidden" name="target_stage" value="{{ $riskAssessment['next_stage'] }}">
            @if(!$riskAssessment['can_proceed'])
            <input type="text" name="override_reason" required placeholder="Alasan override risiko kritis..."
                   class="min-h-[44px] px-3 rounded-xl border border-rose-300 dark:border-rose-800 bg-rose-50/50 dark:bg-rose-950/30 text-xs w-56">
            @endif
            <button type="submit"
                    class="min-h-[44px] px-4 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-semibold text-xs inline-flex items-center gap-2 whitespace-nowrap cursor-pointer">
                <span>Lanjutkan: {{ $riskAssessment['next_stage_label'] }}</span>
                <i data-lucide="arrow-right" class="w-4 h-4 shrink-0"></i>
            </button>
        </form>
        @endif
    </section>
    @endif

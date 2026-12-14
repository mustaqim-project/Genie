    <!-- 0B. Enterprise Risk Management & Flexible Next-Stage Progression Bar -->
    @if(isset($riskAssessment))
    <section class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4 text-xs"
             x-data="{ showGates: false }">
        <div class="min-w-0 flex-1 space-y-1.5">
            <div class="flex flex-wrap items-center gap-2.5">
                @php
                    $riskTone = match($riskAssessment['risk_level'] ?? '') {
                        'CRITICAL' => 'bg-rose-500/12 text-rose-700 dark:text-rose-300',
                        'HIGH' => 'bg-amber-500/12 text-amber-700 dark:text-amber-300',
                        default => 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300',
                    };
                    $riskLabel = match($riskAssessment['risk_level'] ?? '') {
                        'CRITICAL' => 'Risiko Kritis',
                        'HIGH' => 'Prioritas Tinggi',
                        default => 'Risiko Terkendali',
                    };
                @endphp
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $riskTone }}">
                    <span class="w-1.5 h-1.5 rounded-full bg-current opacity-80"></span>
                    <span>{{ $riskLabel }}</span>
                </span>
                <span class="font-semibold text-slate-900 dark:text-white tabular-nums">Kesiapan Data: {{ $riskAssessment['readiness_score'] }}%</span>
                <button type="button" @click="showGates = !showGates" class="text-[#0284c7] dark:text-[#0A84FF] hover:underline font-medium cursor-pointer">
                    <span x-text="showGates ? 'Tutup Rincian Mitigasi' : 'Lihat {{ count($riskAssessment['gates']) }} Gate Mitigasi'"></span>
                </button>
            </div>
            <div x-show="showGates" x-cloak class="pt-2.5 border-t border-black/[0.06] dark:border-white/[0.08] grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-2">
                @foreach($riskAssessment['gates'] as $gate)
                <div class="flex items-start gap-2 text-[11px] {{ $gate['passed'] ? 'text-slate-500 dark:text-slate-400' : 'text-rose-600 dark:text-rose-400 font-medium' }}">
                    <i data-lucide="{{ $gate['passed'] ? 'check' : 'alert-circle' }}" class="w-3.5 h-3.5 shrink-0 mt-0.5" aria-hidden="true"></i>
                    <span class="min-w-0">{{ $gate['label'] }}: {{ $gate['detail'] }}</span>
                </div>
                @endforeach
            </div>
        </div>

        @if($riskAssessment['next_stage'] && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit'])))
        <form method="POST" action="{{ route('core.document.advance-stage', $shipment->id) }}" class="flex flex-wrap items-center gap-2 shrink-0">
            @csrf
            <input type="hidden" name="target_stage" value="{{ $riskAssessment['next_stage'] }}">
            @if(!$riskAssessment['can_proceed'])
            <input type="text" name="override_reason" required aria-label="Alasan override risiko kritis" placeholder="Alasan override risiko kritis..."
                   class="min-h-[44px] sm:min-h-[38px] px-3 rounded-xl border border-rose-300 dark:border-rose-800 bg-rose-50/50 dark:bg-rose-950/30 text-xs text-slate-900 dark:text-white w-full sm:w-56">
            @endif
            <button type="submit"
                    class="btn-apple-filled !min-h-[44px] sm:!min-h-[38px] !px-4 !text-xs whitespace-nowrap">
                <span>Lanjutkan: {{ $riskAssessment['next_stage_label'] }}</span>
                <i data-lucide="arrow-right" class="w-4 h-4 shrink-0"></i>
            </button>
        </form>
        @endif
    </section>
    @endif

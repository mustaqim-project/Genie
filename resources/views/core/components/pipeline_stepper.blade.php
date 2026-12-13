@php
    $status = $shipment->status;
    $currentPhase = 1;
    if (in_array($status, ['DOC_COLLECTING', 'DOC_READY'])) {
        $currentPhase = 1;
    } elseif (in_array($status, ['HS_DETECTED', 'DRAFT_REVIEW', 'CEISA_SUBMITTED', 'BILLING_ISSUED'])) {
        $currentPhase = 2;
    } elseif (in_array($status, ['DO_PROCESSING', 'DO_RELEASED'])) {
        $currentPhase = 3;
    } else {
        $currentPhase = 4;
    }

    $milestones = [
        1 => ['title' => '1. Berkas & Dokumen', 'desc' => 'Invoice, Packing List, B/L'],
        2 => ['title' => '2. Pos Tarif & Pabean', 'desc' => 'HS Code, PIB/PEB, CEISA 4.0'],
        3 => ['title' => '3. DO Pelayaran', 'desc' => 'Penebusan DO & Free Time'],
        4 => ['title' => '4. Pengeluaran & POD', 'desc' => 'SPPB, Gate Out & Surat Jalan'],
    ];
@endphp

<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 sm:p-5 mb-6">
    <div class="flex items-center justify-between mb-4 flex-wrap gap-2">
        <div class="flex items-center gap-2.5">
            <span class="text-sm font-bold text-slate-900 dark:text-white tracking-tight">Tahapan Alur Kerja Proyek</span>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono tabular-nums
                @if($status === 'COMPLETED' || $status === 'DELIVERED_POD') bg-emerald-500/15 text-emerald-700 dark:text-emerald-300
                @else bg-sky-500/15 text-[#0284c7] dark:text-[#38BDF8] @endif">
                Fase {{ $currentPhase }} dari 4
            </span>
        </div>

        <div class="flex items-center gap-2.5 text-xs">
            @if($shipment->customs_channel)
                <span class="px-2 py-0.5 rounded-full font-semibold uppercase font-mono text-[11px]
                    @if($shipment->customs_channel === 'HIJAU') bg-emerald-500/15 text-emerald-700 dark:text-emerald-300
                    @elseif($shipment->customs_channel === 'KUNING') bg-amber-500/15 text-amber-700 dark:text-amber-300
                    @else bg-rose-500/15 text-rose-700 dark:text-rose-300 @endif">
                    Jalur {{ $shipment->customs_channel }}
                </span>
            @endif
            @if($shipment->ceisaDocument?->nomor_aju)
                <span class="text-slate-500 dark:text-slate-400 font-mono text-[11px] hidden sm:inline">No. Aju: {{ $shipment->ceisaDocument->nomor_aju }}</span>
            @endif
        </div>
    </div>

    <!-- 4 Milestones Unified Strip -->
    <div class="grid grid-cols-1 sm:grid-cols-2 md:grid-cols-4 rounded-xl border border-black/[0.06] dark:border-white/[0.08] divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden">
        @foreach($milestones as $step => $meta)
            @php
                $isDone = $step < $currentPhase;
                $isCurrent = $step === $currentPhase;
            @endphp
            <div class="p-3.5 transition-colors flex flex-col justify-between
                @if($isCurrent) bg-[#0284c7]/[0.06] dark:bg-[#0A84FF]/[0.1]
                @elseif($isDone) bg-emerald-500/[0.04] dark:bg-emerald-500/[0.06]
                @else bg-transparent @endif">
                <div class="flex items-center justify-between gap-2 mb-1">
                    <span class="text-xs font-semibold
                        @if($isCurrent) text-[#0284c7] dark:text-[#38BDF8]
                        @elseif($isDone) text-emerald-800 dark:text-emerald-300
                        @else text-slate-600 dark:text-slate-400 @endif">
                        {{ $meta['title'] }}
                    </span>
                    <span class="w-5 h-5 rounded-full flex items-center justify-center text-[11px] font-bold font-mono shrink-0
                        @if($isDone) bg-emerald-500 text-white
                        @elseif($isCurrent) bg-[#0284c7] dark:bg-[#0A84FF] text-white
                        @else bg-black/[0.06] dark:bg-white/[0.1] text-slate-500 dark:text-slate-400 @endif">
                        @if($isDone) &#10003; @else {{ $step }} @endif
                    </span>
                </div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 leading-snug">
                    {{ $meta['desc'] }}
                </div>
            </div>
        @endforeach
    </div>
</div>

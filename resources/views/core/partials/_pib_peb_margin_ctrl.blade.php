@php
    $marginSide = $margin ?? 'left'; // 'left' | 'right' -> positioning only, never displayed as text
    $posClass = $marginSide === 'right'
        ? '-right-[70px] top-1.5'
        : '-left-[70px] top-1.5';
@endphp
<div class="absolute {{ $posClass }} z-10 inline-flex items-center rounded-md bg-white dark:bg-[#1C1C1E] border border-slate-200/90 dark:border-white/15 shadow-xs overflow-hidden select-none"
     @click.stop>
    <button type="button"
            @click="toggleApprove('{{ $key }}')"
            :class="isApproved('{{ $key }}')
                ? 'bg-emerald-500 text-white hover:bg-emerald-600'
                : 'text-slate-400 hover:text-emerald-600 hover:bg-emerald-50'"
            class="w-7 h-6 flex items-center justify-center transition-colors cursor-pointer"
            title="Tandai Sesuai / Setujui Bagian Ini"
            aria-label="Setujui {{ $label }}">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
    </button>
    <button type="button"
            @click="openCommentModal('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}')"
            :class="isFlagged('{{ $key }}')
                ? 'bg-rose-500 text-white hover:bg-rose-600'
                : 'text-slate-400 hover:text-rose-600 hover:bg-rose-50'"
            class="relative w-7 h-6 border-l border-slate-200 dark:border-white/10 flex items-center justify-center transition-colors cursor-pointer"
            title="Beri Catatan / Tandai Revisi"
            aria-label="Catatan {{ $label }}">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        <template x-if="commentCountFor('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}') > 0">
            <span class="absolute -top-1 -right-1 min-w-[13px] h-[13px] px-0.5 rounded-full bg-amber-500 text-white text-[11px] font-bold leading-[13px] text-center"
                  x-text="commentCountFor('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}')"></span>
        </template>
    </button>
</div>

<div class="review-inline-ctrl inline-flex items-center shrink-0 rounded-md bg-white dark:bg-[#1C1C1E] border border-slate-300/90 dark:border-white/20 select-none"
     @click.stop>
    <button type="button"
            @click="toggleApprove('{{ $key }}')"
            :class="isApproved('{{ $key }}')
                ? 'bg-emerald-500 text-white hover:bg-emerald-600'
                : 'text-slate-500 dark:text-slate-400 hover:text-emerald-600 dark:hover:text-emerald-400 hover:bg-emerald-50 dark:hover:bg-emerald-950/40'"
            class="w-6 h-5 rounded-l-[5px] flex items-center justify-center transition-colors cursor-pointer"
            title="Tandai Sesuai / Setujui Bagian Ini"
            aria-label="Setujui {{ $label }}">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.7" stroke-linecap="round" stroke-linejoin="round"><polyline points="20 6 9 17 4 12"></polyline></svg>
    </button>
    <button type="button"
            @click="openCommentModal('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}')"
            :class="isFlagged('{{ $key }}')
                ? 'bg-rose-500 text-white hover:bg-rose-600'
                : 'text-slate-500 dark:text-slate-400 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/40'"
            class="relative w-6 h-5 rounded-r-[5px] border-l border-slate-200 dark:border-white/15 flex items-center justify-center transition-colors cursor-pointer"
            title="Beri Catatan / Tandai Revisi"
            aria-label="Catatan {{ $label }}">
        <svg class="w-3.5 h-3.5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.4" stroke-linecap="round" stroke-linejoin="round"><line x1="18" y1="6" x2="6" y2="18"></line><line x1="6" y1="6" x2="18" y2="18"></line></svg>
        <template x-if="commentCountFor('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}') > 0">
            <span class="absolute -top-1.5 -right-1.5 min-w-[14px] h-[14px] px-0.5 rounded-full bg-amber-500 text-white text-[10px] font-bold leading-[14px] text-center tabular-nums"
                  x-text="commentCountFor('{{ $key }}', '{{ $section }}', '{{ $side }}', '{{ $itemId ?? '' }}', '{{ addslashes($label) }}')"></span>
        </template>
    </button>
</div>

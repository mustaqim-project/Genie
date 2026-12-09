@props([
    'label' => null,
    'size' => 'sm', // sm (table row) | md (page header)
    'align' => 'right', // right | left
    'width' => 232,
    'buttonClass' => '',
    'title' => 'Aksi Lainnya',
])

@php
    $btnBase = $size === 'md'
        ? 'btn-apple-gray !h-9 !px-3 !text-xs inline-flex items-center gap-1.5 cursor-pointer'
        : 'btn-apple-gray !h-8 !px-2 !text-[11px] inline-flex items-center gap-1 cursor-pointer';
@endphp

<div class="inline-block relative"
     x-data="{
        open: false,
        top: 0,
        left: 0,
        flipUp: false,
        menuWidth: {{ (int) $width }},
        toggle() {
            if (this.open) {
                this.open = false;
                return;
            }
            const rect = this.$refs.trigger.getBoundingClientRect();
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            const w = Math.min(this.menuWidth, vw - 16);
            this.menuWidth = w;
            let x = '{{ $align }}' === 'left' ? rect.left : (rect.right - w);
            this.left = Math.max(8, Math.min(x, vw - w - 8));
            const spaceBelow = vh - rect.bottom;
            const spaceAbove = rect.top;
            this.flipUp = spaceBelow < 260 && spaceAbove > spaceBelow;
            this.top = this.flipUp ? Math.max(8, rect.top - 6) : Math.min(vh - 48, rect.bottom + 6);
            this.open = true;
            this.$nextTick(() => {
                if (window.lucide) window.lucide.createIcons();
            });
        }
     }"
     @keydown.escape.window="open = false"
     @scroll.window="if (open) open = false"
     @resize.window="if (open) open = false">
    <button type="button"
            x-ref="trigger"
            @click.stop="toggle()"
            :aria-expanded="open.toString()"
            aria-haspopup="menu"
            aria-label="{{ $title }}"
            title="{{ $title }}"
            class="{{ $btnBase }} {{ $buttonClass }}">
        @if($label)
            <span>{{ $label }}</span>
            <i data-lucide="chevron-down" class="w-3.5 h-3.5 opacity-60 shrink-0 transition-transform duration-150" :class="open ? 'rotate-180' : ''"></i>
        @else
            <i data-lucide="more-horizontal" class="w-4 h-4 shrink-0"></i>
        @endif
    </button>

    <template x-teleport="body">
        <div x-show="open"
             x-cloak
             x-transition:enter="transition ease-out duration-120"
             x-transition:enter-start="opacity-0 scale-95"
             x-transition:enter-end="opacity-100 scale-100"
             x-transition:leave="transition ease-in duration-75"
             x-transition:leave-start="opacity-100 scale-100"
             x-transition:leave-end="opacity-0 scale-95"
             @click.outside="open = false"
             role="menu"
             :style="`position: fixed; left: ${left}px; top: ${top}px; width: ${menuWidth}px; z-index: 99990; ${flipUp ? 'transform: translateY(-100%); transform-origin: bottom right;' : 'transform-origin: top right;'}`"
             class="rounded-2xl bg-white/95 dark:bg-[#2C2C2E]/95 backdrop-blur-xl border border-black/[0.08] dark:border-white/[0.12] shadow-2xl p-1.5 text-[12px] text-slate-700 dark:text-slate-200 max-h-[70vh] overflow-y-auto custom-scrollbar space-y-0.5">
            {{ $slot }}
        </div>
    </template>
</div>

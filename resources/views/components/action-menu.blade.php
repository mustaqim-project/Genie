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

@once
<style>
    @media (max-width: 639px) {
        [data-action-menu-panel] .action-menu-item,
        [data-action-menu-panel] .action-menu-item-danger,
        [data-action-menu-panel] a,
        [data-action-menu-panel] button {
            min-height: 44px;
        }
    }
</style>
@endonce

<div class="inline-block relative"
     x-data="{
        open: false,
        top: 0,
        left: 0,
        maxH: 360,
        flipUp: false,
        isMobileSheet: false,
        baseWidth: {{ (int) $width }},
        menuWidth: {{ (int) $width }},
        getItems() {
            if (!this.$refs.menu) return [];
            return Array.from(
                this.$refs.menu.querySelectorAll('[role=\'menuitem\'], .action-menu-item, .action-menu-item-danger, a[href], button')
            ).filter((el) => !el.disabled && !el.hasAttribute('disabled') && el.getAttribute('aria-disabled') !== 'true' && el.offsetParent !== null);
        },
        positionMenu() {
            const rect = this.$refs.trigger.getBoundingClientRect();
            const vw = window.innerWidth;
            const vh = window.innerHeight;
            this.isMobileSheet = vw < 640;
            if (this.isMobileSheet) {
                this.menuWidth = vw - 16;
                this.left = 8;
                this.flipUp = false;
                this.maxH = Math.min(Math.floor(vh * 0.72), vh - 24);
                return;
            }
            const w = Math.min(this.baseWidth, vw - 16);
            this.menuWidth = w;
            let x = '{{ $align }}' === 'left' ? rect.left : (rect.right - w);
            this.left = Math.max(8, Math.min(x, vw - w - 8));
            const spaceBelow = vh - rect.bottom - 12;
            const spaceAbove = rect.top - 12;
            this.flipUp = spaceBelow < 220 && spaceAbove > spaceBelow;
            if (this.flipUp) {
                this.top = Math.max(12, rect.top - 6);
                this.maxH = Math.max(140, Math.min(420, spaceAbove));
            } else {
                this.top = Math.min(vh - 56, rect.bottom + 6);
                this.maxH = Math.max(140, Math.min(420, vh - this.top - 12));
            }
        },
        openMenu(focusFirst = false) {
            this.positionMenu();
            this.open = true;
            this.$nextTick(() => {
                if (window.lucide) window.lucide.createIcons();
                if (focusFirst) {
                    const items = this.getItems();
                    if (items.length) items[0].focus();
                }
            });
        },
        closeMenu(returnFocus = false) {
            if (!this.open) return;
            this.open = false;
            if (returnFocus) {
                this.$nextTick(() => this.$refs.trigger?.focus());
            }
        },
        toggle() {
            if (this.open) {
                this.closeMenu(false);
                return;
            }
            this.openMenu(false);
        },
        onTriggerKeydown(event) {
            if (event.key === 'ArrowDown' || event.key === 'ArrowUp') {
                event.preventDefault();
                if (!this.open) {
                    this.openMenu(true);
                } else {
                    const items = this.getItems();
                    if (items.length) items[event.key === 'ArrowUp' ? items.length - 1 : 0].focus();
                }
            }
        },
        onMenuKeydown(event) {
            const items = this.getItems();
            if (!items.length) return;
            const idx = items.indexOf(document.activeElement);
            if (event.key === 'ArrowDown') {
                event.preventDefault();
                items[(idx + 1) % items.length].focus();
            } else if (event.key === 'ArrowUp') {
                event.preventDefault();
                items[(idx - 1 + items.length) % items.length].focus();
            } else if (event.key === 'Home') {
                event.preventDefault();
                items[0].focus();
            } else if (event.key === 'End') {
                event.preventDefault();
                items[items.length - 1].focus();
            } else if (event.key === 'Tab') {
                this.closeMenu(false);
            }
        },
        onMenuClick(event) {
            const item = event.target.closest('a, button');
            if (item && !item.disabled && !item.hasAttribute('data-keep-menu-open')) {
                setTimeout(() => this.closeMenu(false), 0);
            }
        }
     }"
     @keydown.escape.window="closeMenu(true)"
     @scroll.window="if (open && !isMobileSheet) closeMenu(false)"
     @resize.window="if (open) closeMenu(false)">
    <button type="button"
            x-ref="trigger"
            @click.stop="toggle()"
            @keydown="onTriggerKeydown($event)"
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
        <div>
            <div x-show="open && isMobileSheet"
                 x-cloak
                 @click="closeMenu(false)"
                 style="z-index: 99989;"
                 class="fixed inset-0 bg-black/40 sm:hidden"></div>
            <div x-ref="menu"
                 x-show="open"
                 x-cloak
                 x-transition:enter="transition ease-out duration-120"
                 x-transition:enter-start="opacity-0 scale-95"
                 x-transition:enter-end="opacity-100 scale-100"
                 x-transition:leave="transition ease-in duration-75"
                 x-transition:leave-start="opacity-100 scale-100"
                 x-transition:leave-end="opacity-0 scale-95"
                 @click.outside="closeMenu(false)"
                 @click="onMenuClick($event)"
                 @keydown="onMenuKeydown($event)"
                 role="menu"
                 data-action-menu-panel
                 aria-label="{{ $title }}"
                 :style="isMobileSheet
                    ? `position: fixed; left: 8px; right: 8px; bottom: max(8px, env(safe-area-inset-bottom)); max-height: ${maxH}px; z-index: 99990; transform-origin: bottom center;`
                    : `position: fixed; left: ${left}px; top: ${top}px; width: ${menuWidth}px; max-height: ${maxH}px; z-index: 99990; ${flipUp ? 'transform: translateY(-100%); transform-origin: bottom right;' : 'transform-origin: top right;'}`"
                 class="rounded-2xl bg-white dark:bg-[#2C2C2E] border border-black/[0.08] dark:border-white/[0.12] shadow-2xl p-1.5 text-[12px] text-slate-700 dark:text-slate-200 overflow-y-auto custom-scrollbar space-y-0.5">
                {{ $slot }}
            </div>
        </div>
    </template>
</div>

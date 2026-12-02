@props([
    'title'       => '',
    'subtitle'    => null,
    'module'      => null,
    'breadcrumbs' => [],
    'badge'       => null,
    'badgeTone'   => 'neutral', // neutral | sky | emerald | amber | rose
])

@php
    $badgeClass = match ($badgeTone) {
        'sky' => 'bg-sky-600/12 text-sky-700 dark:text-sky-300 border border-sky-600/20',
        'emerald' => 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border border-emerald-500/20',
        'amber' => 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border border-amber-500/20',
        'rose' => 'bg-rose-500/12 text-rose-700 dark:text-rose-300 border border-rose-500/20',
        default => 'bg-black/[0.06] dark:bg-white/[0.1] text-black/70 dark:text-white/70',
    };
@endphp

<header {{ $attributes->merge(['class' => 'rounded-[16px] backdrop-blur-md bg-white/80 dark:bg-[#1C1C1E]/80 border border-black/5 dark:border-white/10 px-4 sm:px-6 py-4 flex flex-col sm:flex-row items-start sm:items-center justify-between gap-4 shadow-xs transition-all']) }}>
    <div class="min-w-0 flex-1">
        @if (!empty($breadcrumbs))
            <x-breadcrumb :items="$breadcrumbs" />
        @endif
        <div class="flex flex-wrap items-center gap-2.5">
            <h1 class="text-[20px] sm:text-[22px] font-bold text-black dark:text-white tracking-tight break-words sm:truncate mb-0">{{ $title }}</h1>
            @if ($badge)
                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $badgeClass }}">
                    {{ $badge }}
                </span>
            @endif
        </div>
        @if ($subtitle)
            <p class="text-[13px] text-black/55 dark:text-white/55 mt-1 leading-snug max-w-[75ch]">{{ $subtitle }}</p>
        @endif
    </div>

    @php
        $actionContent = isset($actions) && $actions->isNotEmpty() ? $actions : (isset($slot) && $slot->isNotEmpty() ? $slot : null);
    @endphp
    @if ($actionContent)
        <div class="flex items-center gap-2 w-full sm:w-auto shrink-0 flex-wrap sm:justify-end">
            {{ $actionContent }}
        </div>
    @endif
</header>

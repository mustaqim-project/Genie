@props([
    'items' => [],
])

@if (!empty($items))
    <nav class="flex items-center gap-1.5 text-[12px] text-black/50 dark:text-white/50 mb-1" aria-label="Breadcrumb">
        @foreach ($items as $index => $item)
            @php($cleanLabel = html_entity_decode((string) ($item['label'] ?? ''), ENT_QUOTES | ENT_HTML5, 'UTF-8'))
            @if ($loop->last || empty($item['url']))
                <span class="text-black dark:text-white font-semibold truncate max-w-[200px] sm:max-w-none" aria-current="page">{{ $cleanLabel }}</span>
            @else
                <a href="{{ $item['url'] }}" class="hover:text-[#0284c7] transition-colors truncate max-w-[150px] sm:max-w-none">{{ $cleanLabel }}</a>
                <i data-lucide="chevron-right" class="w-3.5 h-3.5 opacity-40 shrink-0"></i>
            @endif
        @endforeach
    </nav>
@endif

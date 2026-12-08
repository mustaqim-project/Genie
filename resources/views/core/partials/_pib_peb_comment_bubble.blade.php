<div class="p-2.5 rounded-xl text-[11px] border {{ $cmt->status === 'RESOLVED' ? 'bg-slate-50/70 dark:bg-white/[0.02] border-black/[0.05] dark:border-white/[0.05] opacity-75' : 'bg-amber-50/70 dark:bg-amber-950/25 border-amber-200 dark:border-amber-800/40' }}">
    <div class="flex items-center justify-between gap-2 mb-1">
        <span class="font-bold text-slate-800 dark:text-slate-200">
            {{ $cmt->author_name }}
            <span class="text-[11px] font-mono px-1.5 py-0.5 rounded bg-black/5 dark:bg-white/10 ml-1">{{ $cmt->author_type }}</span>
            <span class="text-[11px] font-mono text-slate-400 ml-1">Rev-{{ $cmt->revision_no }}</span>
        </span>
        @if(!$isPortal && $cmt->status === 'OPEN')
            <form action="{{ route('core.document.review.comment.resolve', [$shipment->id, $cmt->id]) }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="text-[11px] font-bold text-emerald-700 dark:text-emerald-400 hover:underline cursor-pointer">Tandai Selesai</button>
            </form>
        @else
            <span class="text-[11px] font-mono {{ $cmt->status === 'RESOLVED' ? 'text-emerald-600' : 'text-amber-600' }}">{{ $cmt->status }}</span>
        @endif
    </div>
    <p class="text-slate-700 dark:text-slate-300 leading-snug">{{ $cmt->comment }}</p>
</div>

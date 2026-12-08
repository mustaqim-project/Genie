<div class="bg-slate-50 dark:bg-neutral-950/70 border border-slate-200 dark:border-neutral-800/80 rounded-xl p-3.5 space-y-3 hover:border-slate-300 dark:hover:border-neutral-700 transition">
    <div class="flex items-start justify-between gap-2">
        <span class="px-2 py-0.5 rounded text-[11px] font-semibold tracking-wide uppercase
            @if($todo->priority === 'URGENT') bg-rose-500/10 text-rose-600 dark:text-rose-400 border border-rose-500/20
            @elseif($todo->priority === 'HIGH') bg-amber-500/10 text-amber-600 dark:text-amber-400 border border-amber-500/20
            @elseif($todo->priority === 'LOW') bg-slate-200 dark:bg-neutral-800 text-slate-600 dark:text-neutral-400
            @else bg-blue-500/10 text-blue-600 dark:text-blue-400 border border-blue-500/20 @endif">
            {{ $todo->priority }}
        </span>

        @if($todo->due_date)
            <span class="text-[11px] text-slate-500 dark:text-neutral-400 font-mono flex items-center gap-1">
                <svg class="w-3.5 h-3.5 text-slate-400 dark:text-neutral-500" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z"></path></svg>
                {{ $todo->due_date->format('d M') }}
            </span>
        @endif
    </div>

    <div>
        <h4 class="text-xs font-semibold text-slate-900 dark:text-white leading-snug">{{ $todo->title }}</h4>
        @if($todo->description)
            <p class="text-[11px] text-slate-500 dark:text-neutral-400 mt-1 line-clamp-2 leading-relaxed">{{ $todo->description }}</p>
        @endif
    </div>

    @if($todo->shipment)
        <div class="inline-flex items-center gap-1.5 px-2 py-1 rounded bg-white dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 text-[11px] text-indigo-600 dark:text-indigo-400">
            <span class="w-1.5 h-1.5 rounded-full bg-indigo-500"></span>
            {{ $todo->shipment->project_no }}
        </div>
    @endif

    <!-- Checklists Interactive Progress -->
    @if($todo->checklists->count() > 0)
        @php
            $doneCount = $todo->checklists->where('is_completed', true)->count();
            $totalCount = $todo->checklists->count();
            $pct = round(($doneCount / $totalCount) * 100);
        @endphp
        <div class="space-y-1.5" data-todo-checklist-box="{{ $todo->id }}">
            <div class="flex items-center justify-between text-[11px] text-slate-500 dark:text-neutral-400">
                <span>Checklist</span>
                <span class="font-mono" data-checklist-counter>{{ $doneCount }}/{{ $totalCount }} ({{ $pct }}%)</span>
            </div>
            <div class="w-full h-1.5 bg-slate-200 dark:bg-neutral-900 rounded-full overflow-hidden">
                <div class="h-full bg-emerald-500 rounded-full transition-colors" data-checklist-bar style="width: {{ $pct }}%"></div>
            </div>
            <div class="space-y-1 pt-1">
                @foreach($todo->checklists as $chk)
                    <label class="flex items-center gap-2 text-[11px] text-slate-700 dark:text-neutral-300 cursor-pointer hover:text-slate-900 dark:hover:text-white">
                        <input type="checkbox"
                               {{ $chk->is_completed ? 'checked' : '' }}
                               onchange="toggleTodoChecklist('{{ route('todos.toggle-checklist', $chk->id) }}', this)"
                               class="rounded border-slate-300 dark:border-neutral-700 bg-white dark:bg-neutral-900 text-indigo-500 focus:ring-indigo-500">
                        <span class="{{ $chk->is_completed ? 'line-through text-slate-400 dark:text-neutral-500' : '' }}">{{ $chk->item_text }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Footer Card: Assignee, Delegate & Action -->
    <div class="flex items-center justify-between gap-2 pt-2 border-t border-slate-200 dark:border-neutral-800/80">
        <div class="flex items-center gap-1.5 min-w-0">
            <div class="w-5 h-5 rounded-full bg-slate-200 dark:bg-neutral-800 text-slate-700 dark:text-neutral-300 text-[11px] flex items-center justify-center font-bold shrink-0">
                {{ substr($todo->assignee?->name ?? 'U', 0, 1) }}
            </div>
            <span class="text-[11px] text-slate-700 dark:text-neutral-300 font-medium truncate">{{ $todo->assignee?->name ?? 'Belum Ditugaskan' }}</span>
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
            <button type="button"
                    onclick="openDelegateTodoModal('{{ route('todos.delegate', $todo->id) }}', '{{ addslashes($todo->title) }}', '{{ $todo->assigned_to_user_id }}')"
                    class="text-[11px] font-semibold text-amber-600 dark:text-amber-400 hover:text-amber-500 dark:hover:text-amber-300 hover:underline cursor-pointer">
                Delegasi
            </button>
            <form action="{{ route('todos.status', $todo->id) }}" method="POST">
                @csrf
                <input type="hidden" name="status" value="{{ $targetStatus }}">
                <button type="submit" class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-400 hover:text-indigo-500 dark:hover:text-indigo-300 hover:underline">
                    {{ $actionLabel }} &rarr;
                </button>
            </form>
        </div>
    </div>
</div>

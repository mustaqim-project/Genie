<div data-todo-card="{{ $todo->id }}"
     role="button"
     tabindex="0"
     aria-label="Lihat detail tugas: {{ $todo->title }}"
     onclick="handleTodoCardClick(event, '{{ $todo->id }}')"
     onkeydown="handleTodoCardKeydown(event, '{{ $todo->id }}')"
     class="rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3.5 space-y-2.5 hover:border-black/20 dark:hover:border-white/20 hover:bg-black/[0.03] dark:hover:bg-white/[0.05] focus:outline-none focus:ring-2 focus:ring-[#0284c7]/40 transition-colors cursor-pointer">
    <div class="flex items-center justify-between gap-2">
        @php
            $priorityLabel = match ($todo->priority) {
                'URGENT' => 'Mendesak',
                'HIGH' => 'Tinggi',
                'LOW' => 'Rendah',
                default => 'Normal',
            };
            $priorityTone = match ($todo->priority) {
                'URGENT' => 'bg-rose-500/12 text-rose-700 dark:text-rose-300',
                'HIGH' => 'bg-amber-500/12 text-amber-700 dark:text-amber-300',
                'LOW' => 'bg-black/[0.05] dark:bg-white/[0.08] text-black/60 dark:text-white/60',
                default => 'bg-sky-500/12 text-sky-700 dark:text-sky-300',
            };
        @endphp
        <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $priorityTone }}">
            <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
            <span>{{ $priorityLabel }}</span>
        </span>

        @if($todo->due_date)
            <span class="text-[11px] text-black/50 dark:text-white/50 font-mono tabular-nums inline-flex items-center gap-1">
                <i data-lucide="calendar" class="w-3.5 h-3.5 text-black/40 dark:text-white/40 shrink-0" aria-hidden="true"></i>
                <span>{{ $todo->due_date->format('d M') }}</span>
            </span>
        @endif
    </div>

    <div>
        <h4 class="text-[13px] font-semibold text-black dark:text-white leading-snug">{{ $todo->title }}</h4>
        @if($todo->description)
            <p class="text-[11px] text-black/55 dark:text-white/55 mt-1 line-clamp-2 leading-relaxed">{{ $todo->description }}</p>
        @endif
    </div>

    @if($todo->shipment)
        <div class="text-[11px] font-mono text-[#0284c7] dark:text-[#0A84FF] flex items-center gap-1.5">
            <span class="w-1.5 h-1.5 rounded-full bg-current shrink-0"></span>
            <span>{{ $todo->shipment->project_no }}</span>
        </div>
    @endif

    <!-- Checklists Interactive Progress -->
    @if($todo->checklists->count() > 0)
        @php
            $doneCount = $todo->checklists->where('is_completed', true)->count();
            $totalCount = $todo->checklists->count();
            $pct = round(($doneCount / $totalCount) * 100);
        @endphp
        <div class="space-y-1.5 pt-1" data-todo-checklist-box="{{ $todo->id }}">
            <div class="flex items-center justify-between text-[11px] text-black/55 dark:text-white/55">
                <span>Checklist</span>
                <span class="font-mono tabular-nums" data-checklist-counter>{{ $doneCount }}/{{ $totalCount }} ({{ $pct }}%)</span>
            </div>
            <div class="w-full h-1.5 bg-black/[0.06] dark:bg-white/[0.08] rounded-full overflow-hidden">
                <div class="h-full bg-emerald-500 rounded-full transition-colors" data-checklist-bar style="width: {{ $pct }}%"></div>
            </div>
            <div class="space-y-1 pt-1">
                @foreach($todo->checklists as $chk)
                    <label class="flex items-start gap-2 min-h-[32px] sm:min-h-0 py-0.5 text-[11px] text-black/75 dark:text-white/80 cursor-pointer hover:text-black dark:hover:text-white">
                        <input type="checkbox"
                               data-checklist-id="{{ $chk->id }}"
                               {{ $chk->is_completed ? 'checked' : '' }}
                               onchange="toggleTodoChecklist('{{ route('todos.toggle-checklist', $chk->id) }}', this)"
                               class="mt-0.5 rounded border-black/20 dark:border-white/25 bg-white dark:bg-[#2C2C2E] text-[#0284c7] focus:ring-[#0284c7]">
                        <span class="{{ $chk->is_completed ? 'line-through text-black/45 dark:text-white/45' : '' }}">{{ $chk->item_text }}</span>
                    </label>
                @endforeach
            </div>
        </div>
    @endif

    <!-- Footer Card: Assignee, Delegate & Action -->
    <div class="flex items-center justify-between gap-2 pt-2.5 border-t border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex items-center gap-1.5 min-w-0">
            <div class="w-5 h-5 rounded-full bg-black/[0.06] dark:bg-white/[0.1] text-black/75 dark:text-white/80 text-[11px] flex items-center justify-center font-semibold shrink-0">
                {{ substr($todo->assignee?->name ?? 'U', 0, 1) }}
            </div>
            <span class="text-[11px] text-black/70 dark:text-white/75 font-medium truncate">{{ $todo->assignee?->name ?? 'Belum Ditugaskan' }}</span>
        </div>

        <div class="flex items-center gap-2.5 shrink-0">
            <button type="button"
                    onclick="openDelegateTodoModal('{{ route('todos.delegate', $todo->id) }}', '{{ addslashes($todo->title) }}', '{{ $todo->assigned_to_user_id }}')"
                    class="min-h-[36px] sm:min-h-0 inline-flex items-center text-[11px] font-semibold text-amber-600 dark:text-amber-400 hover:underline cursor-pointer">
                Delegasi
            </button>
            <form action="{{ route('todos.status', $todo->id) }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="status" value="{{ $targetStatus }}">
                <button type="submit" class="min-h-[36px] sm:min-h-0 inline-flex items-center text-[11px] font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline cursor-pointer">
                    {{ $actionLabel }} &rarr;
                </button>
            </form>
        </div>
    </div>
</div>

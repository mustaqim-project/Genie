@extends('layouts.app')

@section('title', 'To-Do List & Tugas Operasional')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        title="To-Do List & Tugas"
        subtitle="Papan tugas harian, delegasi antar staf, dan pemantauan progres operasional lintas divisi."
        :breadcrumbs="[['label' => 'To-Do List']]"
    >
        <x-slot name="actions">
            <div class="inline-flex rounded-xl bg-black/[0.04] dark:bg-white/[0.06] border border-black/[0.06] dark:border-white/10 p-1 overflow-x-auto max-w-full">
                <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'my_tasks' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Tugas Saya</a>
                <a href="{{ route('todos.index', ['scope' => 'delegated']) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'delegated' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Didelegasikan</a>
                <a href="{{ route('todos.index', ['scope' => 'all']) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'all' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Semua Divisi</a>
            </div>

            <button type="button" onclick="document.getElementById('modalNewTodo').classList.remove('hidden')" class="btn-apple-filled !h-9 !px-4 !text-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Buat Tugas Baru</span>
            </button>

            @if(auth()->user()->hasPermission('setting.manage'))
            <x-action-menu label="Lainnya" size="md" :width="250">
                <form action="{{ route('todos.trigger-daily-briefing') }}" method="POST">
                    @csrf
                    <input type="hidden" name="force" value="1">
                    <input type="hidden" name="sync_eta" value="1">
                    <button type="submit" role="menuitem" class="action-menu-item">
                        <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-sky-500 shrink-0"></i>
                        <span>Sync ETA &amp; To-Do 07:00 WIB</span>
                    </button>
                </form>
                <form action="{{ route('todos.trigger-daily-briefing') }}" method="POST">
                    @csrf
                    <input type="hidden" name="force" value="1">
                    <button type="submit" role="menuitem" class="action-menu-item">
                        <i data-lucide="bell-ring" class="w-3.5 h-3.5 text-amber-500 shrink-0"></i>
                        <span>Kirim Briefing 07:00 WIB</span>
                    </button>
                </form>
            </x-action-menu>
            @endif
        </x-slot>
    </x-module-header>

    <!-- Kanban Grid (3 Kolom Unified Surface) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-5">
        <!-- Kolom 1: TODO -->
        <section class="bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-3.5">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                    <h2 class="font-semibold text-[13px] text-black dark:text-white">Antrean (To-Do)</h2>
                </div>
                <span class="text-xs font-mono tabular-nums text-black/55 dark:text-white/55">{{ $kanban['TODO']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1 custom-scrollbar">
                @forelse($kanban['TODO'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'IN_PROGRESS', 'actionLabel' => 'Mulai'])
                @empty
                    <div class="py-8 text-center text-xs text-black/45 dark:text-white/45 border border-dashed border-black/10 dark:border-white/10 rounded-xl">Tidak ada tugas antrean.</div>
                @endforelse
            </div>
        </section>

        <!-- Kolom 2: IN PROGRESS -->
        <section class="bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-3.5">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-sky-500"></span>
                    <h2 class="font-semibold text-[13px] text-black dark:text-white">Sedang Dikerjakan</h2>
                </div>
                <span class="text-xs font-mono tabular-nums text-black/55 dark:text-white/55">{{ $kanban['IN_PROGRESS']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1 custom-scrollbar">
                @forelse($kanban['IN_PROGRESS'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'DONE', 'actionLabel' => 'Selesaikan'])
                @empty
                    <div class="py-8 text-center text-xs text-black/45 dark:text-white/45 border border-dashed border-black/10 dark:border-white/10 rounded-xl">Tidak ada tugas aktif.</div>
                @endforelse
            </div>
        </section>

        <!-- Kolom 3: DONE -->
        <section class="bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-3.5">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                    <h2 class="font-semibold text-[13px] text-black dark:text-white">Selesai (Done)</h2>
                </div>
                <span class="text-xs font-mono tabular-nums text-black/55 dark:text-white/55">{{ $kanban['DONE']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1 custom-scrollbar">
                @forelse($kanban['DONE'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'TODO', 'actionLabel' => 'Buka Ulang'])
                @empty
                    <div class="py-8 text-center text-xs text-black/45 dark:text-white/45 border border-dashed border-black/10 dark:border-white/10 rounded-xl">Belum ada tugas selesai.</div>
                @endforelse
            </div>
        </section>
    </div>
</div>

<!-- Modal Buat Tugas Baru -->
<div id="modalNewTodo" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Buat Tugas Baru">
    <div onclick="document.getElementById('modalNewTodo').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl">
        <div class="flex items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h3 class="font-bold text-slate-900 dark:text-white text-base">Buat Tugas &amp; Delegasikan</h3>
            <button type="button" onclick="document.getElementById('modalNewTodo').classList.add('hidden')" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] rounded-xl flex items-center justify-center text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Tugas">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('todos.store') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <div>
                <label for="new_todo_title" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Judul Tugas *</label>
                <input id="new_todo_title" type="text" name="title" required placeholder="Contoh: Periksa Kelengkapan COO &amp; BL Project ATS-202611-001" class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-[#0284c7]">
            </div>

            <div>
                <label for="new_todo_desc" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi &amp; Catatan</label>
                <textarea id="new_todo_desc" name="description" rows="2" placeholder="Detail instruksi untuk penerima tugas..." class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-[#0284c7]"></textarea>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="new_todo_category" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori</label>
                    <select id="new_todo_category" name="category" required class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="OPERATIONAL" selected>Operasional</option>
                        <option value="CUSTOMS">Kepabeanan</option>
                        <option value="DO">Penebusan DO</option>
                        <option value="TRAFFIC">Traffic &amp; Trucking</option>
                        <option value="FINANCE">Finance &amp; Billing</option>
                    </select>
                </div>
                <div>
                    <label for="new_todo_priority" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Prioritas</label>
                    <select id="new_todo_priority" name="priority" class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="LOW">Rendah</option>
                        <option value="MEDIUM" selected>Normal</option>
                        <option value="HIGH">Tinggi</option>
                        <option value="URGENT">Mendesak</option>
                    </select>
                </div>
                <div>
                    <label for="new_todo_due_date" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Tenggat Waktu</label>
                    <input id="new_todo_due_date" type="date" name="due_date" value="{{ now()->addDays(2)->toDateString() }}" class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="new_todo_assignee" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Tugaskan Kepada (PIC)</label>
                    <select id="new_todo_assignee" name="assigned_to_user_id" class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" {{ $u->id === auth()->id() ? 'selected' : '' }}>{{ $u->name }} ({{ $u->role }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="new_todo_shipment" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Terkait Proyek Pengapalan</label>
                    <select id="new_todo_shipment" name="shipment_id" class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="">-- Umum / Tanpa Proyek --</option>
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }} - {{ $s->nomor_aju ?? $s->nomor_bl_awb }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Checklist Item Mini -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Checklist Pekerjaan (Opsional)</label>
                <div class="space-y-2">
                    <input type="text" name="checklist_items[]" aria-label="Checklist langkah 1" placeholder="Langkah 1: Verifikasi dokumen..." class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    <input type="text" name="checklist_items[]" aria-label="Checklist langkah 2" placeholder="Langkah 2: Hubungi pihak shipping line..." class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="document.getElementById('modalNewTodo').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan &amp; Delegasikan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Delegasi Tugas -->
<div id="modalDelegateTodo" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Delegasikan Tugas ke Rekan">
    <div onclick="document.getElementById('modalDelegateTodo').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[22px] shadow-2xl flex flex-col overflow-hidden">
        <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
            <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
        </div>
        <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
            <div class="min-w-0">
                <h3 class="font-bold text-slate-900 dark:text-white text-base truncate">Delegasikan Tugas ke Rekan</h3>
                <p id="delegateTodoTitle" class="text-xs text-slate-500 dark:text-slate-400 mt-0.5 truncate"></p>
            </div>
            <button type="button" onclick="document.getElementById('modalDelegateTodo').classList.add('hidden')" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-xl flex items-center justify-center text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/10 shrink-0 cursor-pointer" aria-label="Tutup Modal Delegasi">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form id="formDelegateTodo" action="" method="POST" class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">
            @csrf
            <div>
                <label for="delegateAssignedUser" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Delegasikan Kepada (PIC Baru) *</label>
                <select name="assigned_to_user_id" id="delegateAssignedUser" required class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    @foreach($users as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="delegate_reason" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">Alasan / Catatan Delegasi</label>
                <input id="delegate_reason" type="text" name="reason" placeholder="Contoh: Alih tugas karena kendala jadwal lapangan..." class="w-full bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
            </div>
            <div class="flex items-center justify-end gap-2 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" onclick="document.getElementById('modalDelegateTodo').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Delegasikan Tugas</button>
            </div>
        </form>
    </div>
</div>

<script>
if (!window.__genieTodoModalEscBound) {
    window.__genieTodoModalEscBound = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        ['modalNewTodo', 'modalDelegateTodo'].forEach(function (id) {
            var m = document.getElementById(id);
            if (m && !m.classList.contains('hidden')) {
                m.classList.add('hidden');
            }
        });
    });
}

function openDelegateTodoModal(actionUrl, title, currentAssigneeId) {
    var form = document.getElementById('formDelegateTodo');
    var modal = document.getElementById('modalDelegateTodo');
    if (!form || !modal) return;
    form.action = actionUrl;
    var titleEl = document.getElementById('delegateTodoTitle');
    if (titleEl) titleEl.textContent = title || '';
    var select = document.getElementById('delegateAssignedUser');
    if (select && currentAssigneeId) select.value = currentAssigneeId;
    modal.classList.remove('hidden');
}

async function toggleTodoChecklist(url, checkbox) {
    try {
        const res = await fetch(url, {
            method: 'POST',
            headers: {
                'X-CSRF-TOKEN': '{{ csrf_token() }}',
                'Accept': 'application/json',
                'Content-Type': 'application/json'
            }
        });
        const data = await res.json();
        if (res.ok && data.success) {
            const labelSpan = checkbox.parentElement ? checkbox.parentElement.querySelector('span') : null;
            if (labelSpan) {
                labelSpan.classList.toggle('line-through', !!data.is_completed);
                labelSpan.classList.toggle('text-black/45', !!data.is_completed);
                labelSpan.classList.toggle('dark:text-white/45', !!data.is_completed);
            }
            const box = checkbox.closest('[data-todo-checklist-box]');
            if (box) {
                const boxes = box.querySelectorAll('input[type="checkbox"]');
                const done = Array.from(boxes).filter(b => b.checked).length;
                const total = boxes.length;
                const pct = total > 0 ? Math.round((done / total) * 100) : 0;
                const counter = box.querySelector('[data-checklist-counter]');
                const bar = box.querySelector('[data-checklist-bar]');
                if (counter) counter.textContent = done + '/' + total + ' (' + pct + '%)';
                if (bar) bar.style.width = pct + '%';
            }
        }
    } catch (e) {
        console.error('Checklist toggle failed:', e);
    }
}
</script>
@endsection

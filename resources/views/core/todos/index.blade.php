@extends('layouts.app')

@section('title', 'To-Do List & Papan Delegasi Tugas')

@section('content')
<div class="space-y-6 pb-28 lg:pb-12">
    <!-- Header Page -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 border border-indigo-500/20">Manajemen Tugas</span>
                <span class="text-xs text-slate-500 dark:text-neutral-400">Auto-Briefing 07:00 WIB sesuai Role</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-1">To-Do List &amp; Delegasi Tugas</h1>
            <p class="text-sm text-slate-500 dark:text-neutral-400">Tugas otomatis harian jam 07:00 pagi sesuai role akses (AR/AP, Deadline SLA Pabean, DO, Traffic &amp; HR) serta papan delegasi kerja.</p>
        </div>

        <div class="flex items-center flex-wrap gap-2.5">
            <!-- Filter View Scope -->
            <div class="inline-flex rounded-xl bg-white dark:bg-neutral-900 border border-slate-200 dark:border-neutral-800 p-1">
                <a href="{{ route('todos.index', ['scope' => 'my_tasks']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium transition {{ $viewScope === 'my_tasks' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-neutral-400 hover:text-slate-900 dark:hover:text-white' }}">Tugas Saya</a>
                <a href="{{ route('todos.index', ['scope' => 'delegated']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium transition {{ $viewScope === 'delegated' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-neutral-400 hover:text-slate-900 dark:hover:text-white' }}">Didelegasikan</a>
                <a href="{{ route('todos.index', ['scope' => 'all']) }}" class="px-3 py-1.5 rounded-lg text-xs font-medium transition {{ $viewScope === 'all' ? 'bg-indigo-600 text-white shadow-sm' : 'text-slate-600 dark:text-neutral-400 hover:text-slate-900 dark:hover:text-white' }}">Semua Divisi</a>
            </div>

            @if(auth()->user()->isSuperAdmin() || auth()->user()->hasAnyRole(['R-ADM', 'R-OWN', 'R-MGR']) || auth()->user()->hasPermission('setting.manage'))
            <form action="{{ route('todos.trigger-daily-briefing') }}" method="POST" class="inline">
                @csrf
                <input type="hidden" name="force" value="1">
                <button type="submit" title="Jalankan & kirim ulang To-Do List Harian 07:00 WIB ke seluruh role sekarang" class="px-3.5 py-2 bg-white dark:bg-neutral-900 hover:bg-slate-50 dark:hover:bg-neutral-800 border border-slate-200 dark:border-neutral-700 text-slate-700 dark:text-neutral-200 rounded-xl text-xs font-semibold transition flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="bell-ring" class="w-3.5 h-3.5 text-amber-500"></i>
                    <span>Kirim Briefing 07:00</span>
                </button>
            </form>
            @endif

            <!-- Tombol Buat Tugas -->
            <button type="button" onclick="document.getElementById('modalNewTodo').classList.remove('hidden')" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold transition flex items-center gap-2 shadow-lg shadow-indigo-600/20 cursor-pointer">
                <svg class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"></path></svg>
                Buat Tugas Baru
            </button>
        </div>
    </div>

    <!-- Kanban Grid (3 Kolom Apple HIG Bento) -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
        <!-- Kolom 1: TODO -->
        <div class="bg-white dark:bg-neutral-900/60 backdrop-blur-xl border border-slate-200 dark:border-neutral-800/80 rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-neutral-800 mb-4">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-amber-400"></span>
                    <h3 class="font-semibold text-sm text-slate-800 dark:text-neutral-200">Antrean (To-Do)</h3>
                </div>
                <span class="text-xs px-2 py-0.5 rounded-md bg-slate-100 dark:bg-neutral-800 text-slate-600 dark:text-neutral-400 font-mono">{{ $kanban['TODO']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1">
                @forelse($kanban['TODO'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'IN_PROGRESS', 'actionLabel' => 'Mulai'])
                @empty
                    <div class="py-8 text-center text-xs text-slate-400 dark:text-neutral-500 border border-dashed border-slate-200 dark:border-neutral-800 rounded-xl">Tidak ada tugas antrean.</div>
                @endforelse
            </div>
        </div>

        <!-- Kolom 2: IN PROGRESS -->
        <div class="bg-white dark:bg-neutral-900/60 backdrop-blur-xl border border-slate-200 dark:border-neutral-800/80 rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-neutral-800 mb-4">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-blue-400 animate-pulse"></span>
                    <h3 class="font-semibold text-sm text-slate-800 dark:text-neutral-200">Sedang Dikerjakan</h3>
                </div>
                <span class="text-xs px-2 py-0.5 rounded-md bg-slate-100 dark:bg-neutral-800 text-slate-600 dark:text-neutral-400 font-mono">{{ $kanban['IN_PROGRESS']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1">
                @forelse($kanban['IN_PROGRESS'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'DONE', 'actionLabel' => 'Selesaikan'])
                @empty
                    <div class="py-8 text-center text-xs text-slate-400 dark:text-neutral-500 border border-dashed border-slate-200 dark:border-neutral-800 rounded-xl">Tidak ada tugas aktif.</div>
                @endforelse
            </div>
        </div>

        <!-- Kolom 3: DONE -->
        <div class="bg-white dark:bg-neutral-900/60 backdrop-blur-xl border border-slate-200 dark:border-neutral-800/80 rounded-2xl p-4 flex flex-col">
            <div class="flex items-center justify-between pb-3 border-b border-slate-200 dark:border-neutral-800 mb-4">
                <div class="flex items-center gap-2">
                    <span class="w-2.5 h-2.5 rounded-full bg-emerald-400"></span>
                    <h3 class="font-semibold text-sm text-slate-800 dark:text-neutral-200">Selesai (Done)</h3>
                </div>
                <span class="text-xs px-2 py-0.5 rounded-md bg-slate-100 dark:bg-neutral-800 text-slate-600 dark:text-neutral-400 font-mono">{{ $kanban['DONE']->count() }}</span>
            </div>

            <div class="space-y-3 flex-1 overflow-y-auto max-h-[calc(100vh-280px)] pr-1">
                @forelse($kanban['DONE'] as $t)
                    @include('core.todos._todo_card', ['todo' => $t, 'targetStatus' => 'TODO', 'actionLabel' => 'Buka Ulang'])
                @empty
                    <div class="py-8 text-center text-xs text-slate-400 dark:text-neutral-500 border border-dashed border-slate-200 dark:border-neutral-800 rounded-xl">Belum ada tugas selesai.</div>
                @endforelse
            </div>
        </div>
    </div>
</div>

<!-- Modal Buat Tugas Baru -->
<div id="modalNewTodo" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center bg-black/70 backdrop-blur-sm hidden p-0 sm:p-4" role="dialog" aria-modal="true">
    <div class="bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-t-[28px] sm:rounded-2xl max-w-2xl w-full p-5 sm:p-6 shadow-2xl max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-200 dark:border-white/10">
            <h3 class="font-bold text-slate-900 dark:text-white text-base">Buat Tugas & Delegasikan</h3>
            <button type="button" onclick="document.getElementById('modalNewTodo').classList.add('hidden')" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Tugas">&times;</button>
        </div>

        <form action="{{ route('todos.store') }}" method="POST" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Judul Tugas *</label>
                <input type="text" name="title" required placeholder="Contoh: Periksa Kelengkapan COO & BL Project ATS-202611-001" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-indigo-500">
            </div>

            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Deskripsi & Catatan</label>
                <textarea name="description" rows="2" placeholder="Detail instruksi untuk penerima tugas..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white focus:outline-none focus:border-indigo-500"></textarea>
            </div>

            <div class="grid grid-cols-3 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Kategori</label>
                    <select name="category" required class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="OPERATIONAL" selected>Operasional</option>
                        <option value="CUSTOMS">Kepabeanan</option>
                        <option value="DO">Penebusan DO</option>
                        <option value="TRAFFIC">Traffic &amp; Trucking</option>
                        <option value="FINANCE">Finance &amp; Billing</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Prioritas</label>
                    <select name="priority" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="LOW">Rendah (Low)</option>
                        <option value="MEDIUM" selected>Normal (Medium)</option>
                        <option value="HIGH">Tinggi (High)</option>
                        <option value="URGENT">Mendesak (Urgent)</option>
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Tenggat Waktu</label>
                    <input type="date" name="due_date" value="{{ now()->addDays(2)->toDateString() }}" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="grid grid-cols-2 gap-3">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Tugaskan Kepada (PIC)</label>
                    <select name="assigned_to_user_id" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        @foreach($users as $u)
                            <option value="{{ $u->id }}" {{ $u->id === auth()->id() ? 'selected' : '' }}>{{ $u->name }} ({{ $u->role }})</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Terkait Project Shipment</label>
                    <select name="shipment_id" class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                        <option value="">-- Umum / Tanpa Shipment --</option>
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }} - {{ $s->nomor_aju ?? $s->nomor_bl_awb }}</option>
                        @endforeach
                    </select>
                </div>
            </div>

            <!-- Checklist Item Mini -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Checklist Pekerjaan (Opsional)</label>
                <div class="space-y-2">
                    <input type="text" name="checklist_items[]" placeholder="Langkah 1: Verifikasi dokumen..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white">
                    <input type="text" name="checklist_items[]" placeholder="Langkah 2: Hubungi pihak shipping line..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-1.5 text-xs text-slate-900 dark:text-white">
                </div>
            </div>

            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-neutral-800">
                <button type="button" onclick="document.getElementById('modalNewTodo').classList.add('hidden')" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-neutral-800 dark:hover:bg-neutral-700 text-slate-700 dark:text-neutral-300 rounded-xl text-xs font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-indigo-600 hover:bg-indigo-500 text-white rounded-xl text-xs font-semibold">Simpan & Delegasikan</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal Delegasi Tugas -->
<div id="modalDelegateTodo" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center bg-black/70 backdrop-blur-sm hidden p-0 sm:p-4" role="dialog" aria-modal="true">
    <div class="bg-white dark:bg-[#1C1C1E] border border-slate-200 dark:border-white/10 rounded-t-[28px] sm:rounded-2xl max-w-xl w-full p-5 sm:p-6 shadow-2xl pb-24 sm:pb-6">
        <div class="flex items-center justify-between pb-4 border-b border-slate-200 dark:border-white/10">
            <div>
                <h3 class="font-bold text-slate-900 dark:text-white text-base">Delegasikan Tugas ke Rekan</h3>
                <p id="delegateTodoTitle" class="text-xs text-slate-500 dark:text-neutral-400 mt-0.5"></p>
            </div>
            <button type="button" onclick="document.getElementById('modalDelegateTodo').classList.add('hidden')" class="w-8 h-8 rounded-full flex items-center justify-center text-slate-400 hover:text-slate-900 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Delegasi">&times;</button>
        </div>

        <form id="formDelegateTodo" action="" method="POST" class="mt-4 space-y-4">
            @csrf
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Delegasikan Kepada (PIC Baru) *</label>
                <select name="assigned_to_user_id" id="delegateAssignedUser" required class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
                    @foreach($users as $u)
                        <option value="{{ $u->id }}">{{ $u->name }} ({{ $u->role }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block text-xs font-semibold text-slate-700 dark:text-neutral-300 mb-1">Alasan / Catatan Delegasi</label>
                <input type="text" name="reason" placeholder="Contoh: Alih tugas karena kendala jadwal lapangan..." class="w-full bg-slate-50 dark:bg-neutral-950 border border-slate-300 dark:border-neutral-800 rounded-xl px-3 py-2 text-xs text-slate-900 dark:text-white">
            </div>
            <div class="flex items-center justify-end gap-3 pt-4 border-t border-slate-200 dark:border-neutral-800">
                <button type="button" onclick="document.getElementById('modalDelegateTodo').classList.add('hidden')" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 dark:bg-neutral-800 dark:hover:bg-neutral-700 text-slate-700 dark:text-neutral-300 rounded-xl text-xs font-semibold">Batal</button>
                <button type="submit" class="px-4 py-2 bg-amber-600 hover:bg-amber-500 text-white rounded-xl text-xs font-semibold">Delegasikan Tugas</button>
            </div>
        </form>
    </div>
</div>

<script>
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
                labelSpan.classList.toggle('text-neutral-500', !!data.is_completed);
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

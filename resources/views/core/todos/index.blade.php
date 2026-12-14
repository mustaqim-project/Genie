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
            @php $activeDiv = $divisionFilter ?? ''; @endphp
            <div class="inline-flex rounded-xl bg-black/[0.04] dark:bg-white/[0.06] border border-black/[0.06] dark:border-white/10 p-1 overflow-x-auto max-w-full">
                <a href="{{ route('todos.index', ['scope' => $viewScope]) }}" class="min-h-[36px] inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $activeDiv === '' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Semua</a>
                <a href="{{ route('todos.index', ['scope' => $viewScope, 'division' => 'DO']) }}" class="min-h-[36px] inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $activeDiv === 'DO' ? 'bg-white dark:bg-[#2C2C2E] text-emerald-700 dark:text-emerald-300 font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">To-Do DO</a>
                <a href="{{ route('todos.index', ['scope' => $viewScope, 'division' => 'TRAFFIC']) }}" class="min-h-[36px] inline-flex items-center px-2.5 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $activeDiv === 'TRAFFIC' ? 'bg-white dark:bg-[#2C2C2E] text-amber-700 dark:text-amber-300 font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">To-Do Traffic</a>
            </div>

            <div class="inline-flex rounded-xl bg-black/[0.04] dark:bg-white/[0.06] border border-black/[0.06] dark:border-white/10 p-1 overflow-x-auto max-w-full">
                <a href="{{ route('todos.index', array_filter(['scope' => 'my_tasks', 'division' => $activeDiv])) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'my_tasks' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Tugas Saya</a>
                <a href="{{ route('todos.index', array_filter(['scope' => 'delegated', 'division' => $activeDiv])) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'delegated' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Didelegasikan</a>
                <a href="{{ route('todos.index', array_filter(['scope' => 'all', 'division' => $activeDiv])) }}" class="min-h-[36px] inline-flex items-center px-3 py-1.5 rounded-lg text-xs font-medium transition-colors whitespace-nowrap {{ $viewScope === 'all' ? 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-[#0A84FF] font-semibold' : 'text-black/60 dark:text-white/60 hover:text-black dark:hover:text-white' }}">Semua Divisi</a>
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

@php
    $todoDetailsMap = [];
    foreach ($todos as $t) {
        $statusKey = strtoupper((string) ($t->status ?? 'TODO'));
        $statusLabel = match ($statusKey) {
            'IN_PROGRESS' => 'Sedang Dikerjakan',
            'WAITING_EXTERNAL' => 'Menunggu Eksternal',
            'DONE' => 'Selesai (Done)',
            'CANCELLED' => 'Dibatalkan',
            default => 'Antrean (To-Do)',
        };
        $priorityKey = strtoupper((string) ($t->priority ?? 'MEDIUM'));
        $priorityLabel = match ($priorityKey) {
            'URGENT' => 'Mendesak',
            'HIGH' => 'Tinggi',
            'LOW' => 'Rendah',
            default => 'Normal',
        };
        $catKey = strtoupper((string) ($t->category ?? 'OPERATIONAL'));
        $catLabel = match ($catKey) {
            'CUSTOMS' => 'Kepabeanan',
            'DO' => 'Penebusan DO',
            'TRAFFIC' => 'Traffic & Trucking',
            'FINANCE' => 'Finance & Billing',
            'DAILY_BRIEFING' => 'Briefing Harian',
            'ETA_ALERT_HIGH' => str_contains((string) $t->title, 'Tim DO')
                ? 'Alert ETA • Tim DO'
                : (str_contains((string) $t->title, 'Tim Traffic') ? 'Alert ETA • Tim Traffic' : 'Alert ETA High'),
            'OPERATIONAL' => 'Operasional',
            default => (string) ($t->category ?? 'Operasional'),
        };
        [$nextStatus, $nextActionLabel] = match ($statusKey) {
            'IN_PROGRESS' => ['DONE', 'Tandai Selesai'],
            'DONE' => ['TODO', 'Buka Ulang'],
            default => ['IN_PROGRESS', 'Mulai Kerjakan'],
        };

        $shipInfo = null;
        if ($t->shipment) {
            $shp = $t->shipment;
            $vesselText = trim(($shp->nama_kapal ?? '') . ($shp->voyage_no ? ' / ' . $shp->voyage_no : ''));
            $etaLabel = $shp->eta_date
                ? ('ETA ' . $shp->eta_date->format('d M Y'))
                : ($shp->etd_date ? ('ETD ' . $shp->etd_date->format('d M Y')) : null);
            $shipInfo = [
                'project_no' => (string) ($shp->project_no ?? '-'),
                'client_name' => (string) ($shp->client?->name ?? '-'),
                'bl_no' => (string) ($shp->nomor_bl_awb ?? '-'),
                'vessel' => $vesselText !== '' ? $vesselText : ($shp->shippingVendor?->name ?? '-'),
                'eta_label' => $etaLabel,
                'show_url' => route('core.document.show', $shp->id),
            ];
        }

        $projInfo = null;
        if ($t->project) {
            $projLabel = trim(($t->project->code ? $t->project->code . ' — ' : '') . ($t->project->name ?? 'Proyek'));
            $projInfo = [
                'name' => $projLabel,
                'url' => route('projects.index'),
            ];
        }

        $todoDetailsMap[(string) $t->id] = [
            'id' => (string) $t->id,
            'title' => (string) $t->title,
            'description' => trim((string) ($t->description ?? '')),
            'status' => $statusKey,
            'status_label' => $statusLabel,
            'priority' => $priorityKey,
            'priority_label' => $priorityLabel,
            'category' => $catKey,
            'category_label' => $catLabel,
            'due_date' => $t->due_date?->format('d M Y'),
            'is_overdue' => $t->due_date && $t->due_date->copy()->endOfDay()->isPast() && !in_array($statusKey, ['DONE', 'CANCELLED'], true),
            'is_recurring' => (bool) $t->is_recurring,
            'recurrence_interval' => $t->recurrence_interval ? (string) $t->recurrence_interval : null,
            'created_at' => $t->created_at?->format('d M Y, H:i') ?? '-',
            'completed_at' => $t->completed_at?->format('d M Y, H:i'),
            'assignee_id' => $t->assigned_to_user_id ? (string) $t->assigned_to_user_id : '',
            'assignee_name' => (string) ($t->assignee?->name ?? 'Belum Ditugaskan'),
            'assignee_role' => (string) ($t->assignee?->role ?? ''),
            'creator_name' => (string) ($t->creator?->name ?? 'Sistem Otomatis'),
            'shipment' => $shipInfo,
            'project' => $projInfo,
            'checklists' => $t->checklists->map(fn ($chk) => [
                'id' => (string) $chk->id,
                'item_text' => (string) $chk->item_text,
                'is_completed' => (bool) $chk->is_completed,
                'completed_by' => $chk->completedBy?->name ? (string) $chk->completedBy->name : null,
                'completed_at' => $chk->completed_at?->format('d M Y, H:i'),
                'toggle_url' => route('todos.toggle-checklist', $chk->id),
            ])->values()->all(),
            'status_url' => route('todos.status', $t->id),
            'delegate_url' => route('todos.delegate', $t->id),
            'next_status' => $nextStatus,
            'next_action_label' => $nextActionLabel,
        ];
    }
@endphp

<!-- Modal Detail To-Do List -->
<div id="modalTodoDetail" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="todoDetailTitle">
    <div onclick="closeTodoDetailModal()" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[22px] shadow-2xl flex flex-col max-h-[90vh] overflow-hidden">
        <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
            <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
        </div>

        <!-- Header -->
        <div class="px-5 sm:px-6 py-4 flex items-start justify-between gap-4 border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
            <div class="min-w-0 space-y-2">
                <div class="flex flex-wrap items-center gap-1.5">
                    <span id="todoDetailStatusBadge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold"></span>
                    <span id="todoDetailPriorityBadge" class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold"></span>
                    <span id="todoDetailCategoryBadge" class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-medium bg-black/[0.05] dark:bg-white/[0.08] text-slate-700 dark:text-slate-300"></span>
                </div>
                <h3 id="todoDetailTitle" class="font-bold text-slate-900 dark:text-white text-base sm:text-lg leading-snug break-words"></h3>
            </div>
            <button type="button" onclick="closeTodoDetailModal()" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-xl flex items-center justify-center text-slate-400 hover:text-slate-900 dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/10 shrink-0 cursor-pointer" aria-label="Tutup Detail Tugas">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <!-- Scrollable Body -->
        <div class="p-5 sm:p-6 space-y-5 overflow-y-auto flex-1">
            <!-- Deskripsi -->
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wide text-slate-500 dark:text-slate-400 mb-1.5">Deskripsi &amp; Instruksi</div>
                <p id="todoDetailDesc" class="text-xs sm:text-[13px] text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line break-words"></p>
            </div>

            <!-- Metadata Grid (Unified Inset) -->
            <div class="rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3.5 sm:p-4 grid grid-cols-1 sm:grid-cols-2 gap-3.5 text-xs">
                <div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400">Ditugaskan Kepada (PIC)</div>
                    <div id="todoDetailAssignee" class="font-semibold text-slate-900 dark:text-white mt-0.5"></div>
                </div>
                <div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400">Dibuat Oleh</div>
                    <div id="todoDetailCreator" class="font-medium text-slate-800 dark:text-slate-200 mt-0.5"></div>
                </div>
                <div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400">Tenggat Waktu</div>
                    <div id="todoDetailDue" class="font-mono font-semibold mt-0.5"></div>
                </div>
                <div>
                    <div class="text-[11px] text-slate-500 dark:text-slate-400">Status Penyelesaian</div>
                    <div id="todoDetailCompleted" class="font-mono text-slate-700 dark:text-slate-300 mt-0.5"></div>
                </div>
            </div>

            <!-- Konteks Pengapalan / Shipment -->
            <div id="todoDetailShipmentSection" class="hidden rounded-xl bg-sky-500/[0.06] dark:bg-sky-500/10 border border-sky-500/20 p-3.5 sm:p-4">
                <div class="flex flex-wrap items-center justify-between gap-2 mb-2.5">
                    <div class="text-[11px] font-semibold uppercase tracking-wide text-[#0284c7] dark:text-[#38bdf8]">Proyek Pengapalan Terkait</div>
                    <a id="todoDetailShipmentLink" href="#" class="inline-flex items-center gap-1 text-xs font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline">
                        <span>Buka Pengapalan</span>
                        <span aria-hidden="true">&rarr;</span>
                    </a>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400">No. Proyek:</span>
                        <span id="todoDetailShipProject" class="font-mono font-semibold text-slate-900 dark:text-white ml-1"></span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400">Klien:</span>
                        <span id="todoDetailShipClient" class="font-medium text-slate-800 dark:text-slate-200 ml-1"></span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400">No. B/L / AWB:</span>
                        <span id="todoDetailShipBl" class="font-mono text-slate-800 dark:text-slate-200 ml-1"></span>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400">Kapal / Pelayaran:</span>
                        <span id="todoDetailShipVessel" class="text-slate-800 dark:text-slate-200 ml-1"></span>
                    </div>
                    <div id="todoDetailShipEtaWrap" class="hidden sm:col-span-2">
                        <span class="text-slate-500 dark:text-slate-400">Jadwal:</span>
                        <span id="todoDetailShipEta" class="font-mono font-semibold text-slate-900 dark:text-white ml-1"></span>
                    </div>
                </div>
            </div>

            <!-- Konteks Proyek Internal -->
            <div id="todoDetailProjectSection" class="hidden rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3.5 flex items-center justify-between gap-3 text-xs">
                <div class="min-w-0">
                    <div class="text-[11px] text-slate-500 dark:text-slate-400">Proyek Internal</div>
                    <div id="todoDetailProjectName" class="font-semibold text-slate-900 dark:text-white truncate mt-0.5"></div>
                </div>
                <a id="todoDetailProjectLink" href="#" class="text-xs font-semibold text-[#0284c7] dark:text-[#38bdf8] hover:underline shrink-0">Lihat Proyek &rarr;</a>
            </div>

            <!-- Checklist Pekerjaan Interaktif -->
            <div id="todoDetailChecklistSection" class="hidden space-y-2.5">
                <div class="flex items-center justify-between text-xs">
                    <span class="font-semibold text-slate-700 dark:text-slate-200">Checklist Pekerjaan</span>
                    <span id="todoDetailChecklistCounter" class="font-mono font-semibold tabular-nums text-slate-600 dark:text-slate-300"></span>
                </div>
                <div class="w-full h-2 bg-black/[0.06] dark:bg-white/[0.08] rounded-full overflow-hidden">
                    <div id="todoDetailChecklistBar" class="h-full bg-emerald-500 rounded-full transition-all duration-200" style="width: 0%"></div>
                </div>
                <div id="todoDetailChecklistList" class="divide-y divide-black/[0.05] dark:divide-white/[0.06] rounded-xl border border-black/[0.06] dark:border-white/[0.08] bg-black/[0.015] dark:bg-white/[0.02]"></div>
            </div>
        </div>

        <!-- Footer Actions -->
        <div class="px-5 sm:px-6 py-4 border-t border-black/[0.06] dark:border-white/[0.08] bg-black/[0.015] dark:bg-white/[0.02] flex flex-wrap items-center justify-between gap-2.5 pb-24 sm:pb-4 shrink-0">
            <button type="button" onclick="delegateFromDetailModal()" class="btn-apple-gray !h-9 !px-3.5 !text-xs text-amber-700 dark:text-amber-300 cursor-pointer">
                <i data-lucide="user-plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Delegasi</span>
            </button>

            <div class="flex flex-wrap items-center gap-2 ml-auto">
                <form id="todoDetailStatusForm" action="" method="POST" class="inline-flex items-center gap-2">
                    @csrf
                    <select id="todoDetailStatusSelect" name="status" aria-label="Ubah status tugas" class="h-9 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] px-2.5 text-xs font-medium text-slate-800 dark:text-white">
                        <option value="TODO">Antrean (To-Do)</option>
                        <option value="IN_PROGRESS">Sedang Dikerjakan</option>
                        <option value="DONE">Selesai (Done)</option>
                    </select>
                    <button type="submit" class="btn-apple-filled !h-9 !px-3.5 !text-xs cursor-pointer">
                        <span>Simpan Status</span>
                    </button>
                </form>
                <button type="button" onclick="closeTodoDetailModal()" class="btn-apple-gray !h-9 !px-3.5 !text-xs cursor-pointer">Tutup</button>
            </div>
        </div>
    </div>
</div>

<script id="genieTodoDetailsData" type="application/json">{!! json_encode($todoDetailsMap, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT) !!}</script>

<script>
(function () {
    var dataEl = document.getElementById('genieTodoDetailsData');
    try {
        window.__genieTodoDetailsMap = dataEl ? JSON.parse(dataEl.textContent || '{}') : {};
    } catch (e) {
        window.__genieTodoDetailsMap = {};
    }
})();
window.__activeDetailTodoId = null;

if (!window.__genieTodoModalEscBound) {
    window.__genieTodoModalEscBound = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        ['modalNewTodo', 'modalDelegateTodo', 'modalTodoDetail'].forEach(function (id) {
            var m = document.getElementById(id);
            if (m && !m.classList.contains('hidden')) {
                m.classList.add('hidden');
            }
        });
    });
}

function handleTodoCardClick(event, todoId) {
    if (event.target.closest('button, a, input, select, textarea, label, form')) {
        return;
    }
    openTodoDetailModal(todoId);
}

function handleTodoCardKeydown(event, todoId) {
    if (event.target !== event.currentTarget) {
        return;
    }
    if (event.key === 'Enter' || event.key === ' ') {
        event.preventDefault();
        openTodoDetailModal(todoId);
    }
}

function applyBadgeTone(el, label, toneClass) {
    if (!el) return;
    el.className = 'inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold ' + toneClass;
    el.textContent = label || '';
}

function updateDetailChecklistMetrics(todo) {
    var counterEl = document.getElementById('todoDetailChecklistCounter');
    var barEl = document.getElementById('todoDetailChecklistBar');
    var items = (todo && Array.isArray(todo.checklists)) ? todo.checklists : [];
    var total = items.length;
    var done = items.filter(function (c) { return !!c.is_completed; }).length;
    var pct = total > 0 ? Math.round((done / total) * 100) : 0;
    if (counterEl) counterEl.textContent = done + '/' + total + ' (' + pct + '%)';
    if (barEl) barEl.style.width = pct + '%';
}

function renderTodoDetailChecklists(todo) {
    var section = document.getElementById('todoDetailChecklistSection');
    var listEl = document.getElementById('todoDetailChecklistList');
    if (!section || !listEl) return;

    var items = (todo && Array.isArray(todo.checklists)) ? todo.checklists : [];
    while (listEl.firstChild) {
        listEl.removeChild(listEl.firstChild);
    }

    if (items.length === 0) {
        section.classList.add('hidden');
        return;
    }

    section.classList.remove('hidden');
    updateDetailChecklistMetrics(todo);

    items.forEach(function (chk) {
        var rowLabel = document.createElement('label');
        rowLabel.className = 'flex items-start gap-2.5 px-3.5 py-2.5 text-xs cursor-pointer hover:bg-black/[0.02] dark:hover:bg-white/[0.03]';

        var cb = document.createElement('input');
        cb.type = 'checkbox';
        cb.checked = !!chk.is_completed;
        cb.setAttribute('data-checklist-id', chk.id);
        cb.className = 'mt-0.5 rounded border-black/20 dark:border-white/25 bg-white dark:bg-[#2C2C2E] text-[#0284c7] focus:ring-[#0284c7]';
        cb.addEventListener('change', function () {
            toggleTodoChecklist(chk.toggle_url, cb, todo.id, chk.id);
        });

        var textWrap = document.createElement('div');
        textWrap.className = 'min-w-0 flex-1';

        var textSpan = document.createElement('div');
        textSpan.textContent = chk.item_text || '';
        textSpan.className = chk.is_completed
            ? 'line-through text-black/45 dark:text-white/45 break-words'
            : 'text-slate-800 dark:text-slate-100 break-words';
        textWrap.appendChild(textSpan);

        var metaSpan = document.createElement('div');
        metaSpan.setAttribute('data-checklist-meta', chk.id);
        metaSpan.className = 'text-[11px] text-slate-400 dark:text-slate-500 mt-0.5 font-mono';
        if (chk.is_completed && (chk.completed_by || chk.completed_at)) {
            metaSpan.textContent = 'Selesai' + (chk.completed_by ? ' oleh ' + chk.completed_by : '') + (chk.completed_at ? ' · ' + chk.completed_at : '');
        } else {
            metaSpan.classList.add('hidden');
        }
        textWrap.appendChild(metaSpan);

        rowLabel.appendChild(cb);
        rowLabel.appendChild(textWrap);
        listEl.appendChild(rowLabel);
    });
}

function openTodoDetailModal(todoId) {
    var todo = (window.__genieTodoDetailsMap || {})[todoId];
    var modal = document.getElementById('modalTodoDetail');
    if (!todo || !modal) return;

    window.__activeDetailTodoId = todoId;

    var statusTone = todo.status === 'DONE'
        ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300'
        : (todo.status === 'IN_PROGRESS'
            ? 'bg-sky-500/12 text-sky-700 dark:text-sky-300'
            : 'bg-amber-500/12 text-amber-700 dark:text-amber-300');
    applyBadgeTone(document.getElementById('todoDetailStatusBadge'), todo.status_label, statusTone);

    var priorityTone = todo.priority === 'URGENT'
        ? 'bg-rose-500/12 text-rose-700 dark:text-rose-300'
        : (todo.priority === 'HIGH'
            ? 'bg-amber-500/12 text-amber-700 dark:text-amber-300'
            : (todo.priority === 'LOW'
                ? 'bg-black/[0.05] dark:bg-white/[0.08] text-black/60 dark:text-white/60'
                : 'bg-sky-500/12 text-sky-700 dark:text-sky-300'));
    applyBadgeTone(document.getElementById('todoDetailPriorityBadge'), 'Prioritas ' + todo.priority_label, priorityTone);

    var catEl = document.getElementById('todoDetailCategoryBadge');
    if (catEl) catEl.textContent = todo.category_label || '';

    var titleEl = document.getElementById('todoDetailTitle');
    if (titleEl) titleEl.textContent = todo.title || '';

    var descEl = document.getElementById('todoDetailDesc');
    if (descEl) {
        if (todo.description) {
            descEl.textContent = todo.description;
            descEl.className = 'text-xs sm:text-[13px] text-slate-700 dark:text-slate-200 leading-relaxed whitespace-pre-line break-words';
        } else {
            descEl.textContent = 'Tidak ada catatan tambahan pada tugas ini.';
            descEl.className = 'text-xs text-slate-400 dark:text-slate-500 italic';
        }
    }

    var assigneeEl = document.getElementById('todoDetailAssignee');
    if (assigneeEl) {
        assigneeEl.textContent = todo.assignee_name + (todo.assignee_role ? ' (' + todo.assignee_role + ')' : '');
    }

    var creatorEl = document.getElementById('todoDetailCreator');
    if (creatorEl) {
        creatorEl.textContent = todo.creator_name + ' · ' + (todo.created_at || '-');
    }

    var dueEl = document.getElementById('todoDetailDue');
    if (dueEl) {
        var dueText = todo.due_date ? todo.due_date : 'Tidak ditentukan';
        if (todo.is_overdue) dueText += ' (Terlewat)';
        if (todo.is_recurring) {
            dueText += ' · Berulang' + (todo.recurrence_interval ? ' (' + todo.recurrence_interval + ')' : '');
        }
        dueEl.textContent = dueText;
        dueEl.className = 'font-mono font-semibold mt-0.5 ' + (todo.is_overdue ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white');
    }

    var completedEl = document.getElementById('todoDetailCompleted');
    if (completedEl) {
        completedEl.textContent = todo.completed_at ? ('Selesai pada ' + todo.completed_at) : 'Belum selesai';
    }

    var shipSec = document.getElementById('todoDetailShipmentSection');
    if (shipSec) {
        if (todo.shipment) {
            shipSec.classList.remove('hidden');
            document.getElementById('todoDetailShipmentLink').href = todo.shipment.show_url || '#';
            document.getElementById('todoDetailShipProject').textContent = todo.shipment.project_no || '-';
            document.getElementById('todoDetailShipClient').textContent = todo.shipment.client_name || '-';
            document.getElementById('todoDetailShipBl').textContent = todo.shipment.bl_no || '-';
            document.getElementById('todoDetailShipVessel').textContent = todo.shipment.vessel || '-';
            var etaWrap = document.getElementById('todoDetailShipEtaWrap');
            var etaEl = document.getElementById('todoDetailShipEta');
            if (todo.shipment.eta_label && etaWrap && etaEl) {
                etaEl.textContent = todo.shipment.eta_label;
                etaWrap.classList.remove('hidden');
            } else if (etaWrap) {
                etaWrap.classList.add('hidden');
            }
        } else {
            shipSec.classList.add('hidden');
        }
    }

    var projSec = document.getElementById('todoDetailProjectSection');
    if (projSec) {
        if (todo.project) {
            projSec.classList.remove('hidden');
            document.getElementById('todoDetailProjectName').textContent = todo.project.name || '-';
            document.getElementById('todoDetailProjectLink').href = todo.project.url || '#';
        } else {
            projSec.classList.add('hidden');
        }
    }

    renderTodoDetailChecklists(todo);

    var statusForm = document.getElementById('todoDetailStatusForm');
    var statusSelect = document.getElementById('todoDetailStatusSelect');
    if (statusForm) statusForm.action = todo.status_url || '';
    if (statusSelect) statusSelect.value = ['TODO', 'IN_PROGRESS', 'DONE'].indexOf(todo.status) !== -1 ? todo.status : 'TODO';

    modal.classList.remove('hidden');
}

function closeTodoDetailModal() {
    var modal = document.getElementById('modalTodoDetail');
    if (modal) modal.classList.add('hidden');
}

function delegateFromDetailModal() {
    var todo = (window.__genieTodoDetailsMap || {})[window.__activeDetailTodoId];
    closeTodoDetailModal();
    if (todo) {
        openDelegateTodoModal(todo.delegate_url, todo.title, todo.assignee_id);
    }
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

async function toggleTodoChecklist(url, checkbox, todoIdHint, checklistIdHint) {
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
            var isDone = !!data.is_completed;
            var chkId = checklistIdHint || checkbox.getAttribute('data-checklist-id');
            var cardBox = checkbox.closest('[data-todo-checklist-box]');
            var todoId = todoIdHint || (cardBox ? cardBox.getAttribute('data-todo-checklist-box') : null);

            if (todoId && window.__genieTodoDetailsMap && window.__genieTodoDetailsMap[todoId]) {
                var todoObj = window.__genieTodoDetailsMap[todoId];
                (todoObj.checklists || []).forEach(function (c) {
                    if (c.id === chkId) {
                        c.is_completed = isDone;
                        c.completed_by = data.completed_by || null;
                        c.completed_at = data.completed_at || null;
                    }
                });
                if (window.__activeDetailTodoId === todoId) {
                    updateDetailChecklistMetrics(todoObj);
                }
            }

            if (chkId) {
                document.querySelectorAll('input[type="checkbox"][data-checklist-id="' + chkId + '"]').forEach(function (cbEl) {
                    cbEl.checked = isDone;
                    var parentLabel = cbEl.parentElement;
                    if (parentLabel) {
                        var cardSpan = parentLabel.querySelector('span');
                        var modalText = parentLabel.querySelector('div > div:first-child');
                        var targetText = cardSpan || modalText;
                        if (targetText) {
                            targetText.classList.toggle('line-through', isDone);
                            targetText.classList.toggle('text-black/45', isDone);
                            targetText.classList.toggle('dark:text-white/45', isDone);
                        }
                        var metaEl = parentLabel.querySelector('[data-checklist-meta="' + chkId + '"]');
                        if (metaEl) {
                            if (isDone && (data.completed_by || data.completed_at)) {
                                metaEl.textContent = 'Selesai' + (data.completed_by ? ' oleh ' + data.completed_by : '') + (data.completed_at ? ' · ' + data.completed_at : '');
                                metaEl.classList.remove('hidden');
                            } else {
                                metaEl.classList.add('hidden');
                            }
                        }
                    }
                });
            }

            var targetCardBox = cardBox || (todoId ? document.querySelector('[data-todo-checklist-box="' + todoId + '"]') : null);
            if (targetCardBox) {
                const boxes = targetCardBox.querySelectorAll('input[type="checkbox"]');
                const done = Array.from(boxes).filter(b => b.checked).length;
                const total = boxes.length;
                const pct = total > 0 ? Math.round((done / total) * 100) : 0;
                const counter = targetCardBox.querySelector('[data-checklist-counter]');
                const bar = targetCardBox.querySelector('[data-checklist-bar]');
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

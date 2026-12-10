@extends('layouts.app')

@section('title', 'Project Management Enterprise')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ showCreateModal: false }">

    <x-module-header
        title="Project Management Enterprise"
        subtitle="Kelola proyek lintas divisi, anggaran, tenggat waktu, dan sinkronisasi progres tugas To-Do secara otomatis."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Project Management']
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('todos.index') }}" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="check-square" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Papan To-Do</span>
            </a>
            <button type="button" @click="showCreateModal = true" class="btn-apple-filled w-full sm:w-auto">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Buat Proyek</span>
            </button>
        </x-slot>
    </x-module-header>

    @if(session('success'))
    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ session('success') }}</div>
    @endif

    <!-- KPI (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-3.5">
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Total Proyek</div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{{ $stats['total'] }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Sedang Berjalan</div>
            <div class="text-2xl font-bold text-[#0284c7] mt-1 tabular-nums">{{ $stats['active'] }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Melewati Tenggat</div>
            <div class="text-2xl font-bold {{ $stats['overdue'] > 0 ? 'text-rose-500' : 'text-emerald-600' }} mt-1 tabular-nums">{{ $stats['overdue'] }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Total Anggaran</div>
            <div class="text-base font-bold font-mono text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ number_format($stats['total_budget_idr'], 0, ',', '.') }}</div>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Daftar Proyek -->
        <div class="lg:col-span-5 space-y-3">
            @forelse($projects as $prj)
            <a href="{{ route('projects.index', ['project_id' => $prj->id]) }}"
               class="block p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border transition {{ $selectedProject?->id === $prj->id ? 'border-[#0284c7]' : 'border-black/[0.06] dark:border-white/[0.08] hover:border-[#0284c7]/40' }}">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <div class="text-xs font-mono text-slate-400">{{ $prj->code }} &bull; {{ $prj->category }}</div>
                        <div class="text-sm font-bold text-slate-900 dark:text-white truncate">{{ $prj->name }}</div>
                    </div>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-sky-500/10 text-[#0284c7] shrink-0">{{ $prj->status }}</span>
                </div>
                <div class="mt-3">
                    <div class="flex items-center justify-between text-[11px] text-slate-500 mb-1">
                        <span>Progres ({{ $prj->tasks_count }} Tugas)</span>
                        <span class="font-bold">{{ $prj->progress_pct }}%</span>
                    </div>
                    <div class="w-full h-1.5 rounded-full bg-slate-100 dark:bg-white/10 overflow-hidden">
                        <div class="h-full bg-[#0284c7] rounded-full" style="width: {{ $prj->progress_pct }}%"></div>
                    </div>
                </div>
            </a>
            @empty
            <div class="p-8 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] text-center text-xs text-slate-400">Belum ada proyek terdaftar.</div>
            @endforelse
            {{ $projects->links() }}
        </div>

        <!-- Detail Proyek & Tugas -->
        <div class="lg:col-span-7">
            @if($selectedProject)
            <div class="p-6 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] space-y-5 text-xs">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pb-4 border-b border-black/5 dark:border-white/10">
                    <div>
                        <div class="text-[11px] font-mono text-slate-400">{{ $selectedProject->code }} &bull; PIC: {{ $selectedProject->manager?->name ?? '-' }}</div>
                        <h2 class="text-base font-bold text-slate-900 dark:text-white">{{ $selectedProject->name }}</h2>
                    </div>
                    <form method="POST" action="{{ route('projects.status', $selectedProject->id) }}" class="flex items-center gap-2">
                        @csrf
                        <select name="status" onchange="this.form.submit()" class="px-3 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-xs font-semibold">
                            @foreach(['PLANNING', 'ACTIVE', 'ON_HOLD', 'COMPLETED', 'CANCELLED'] as $st)
                                <option value="{{ $st }}" {{ $selectedProject->status === $st ? 'selected' : '' }}>{{ $st }}</option>
                            @endforeach
                        </select>
                    </form>
                </div>

                @if($selectedProject->description)
                <p class="text-slate-600 dark:text-slate-300">{{ $selectedProject->description }}</p>
                @endif

                <!-- Tambah Tugas ke Proyek -->
                <form method="POST" action="{{ route('projects.tasks.store', $selectedProject->id) }}" class="flex flex-wrap items-center gap-2 pt-2">
                    @csrf
                    <input type="text" name="title" required placeholder="Tambah tugas baru ke proyek ini..." class="flex-1 min-w-[200px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    <select name="priority" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                        <option value="MEDIUM">MEDIUM</option>
                        <option value="HIGH">HIGH</option>
                        <option value="URGENT">URGENT</option>
                        <option value="LOW">LOW</option>
                    </select>
                    <select name="assigned_to_user_id" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                        @foreach($users as $u)
                            <option value="{{ $u->id }}">{{ $u->name }}</option>
                        @endforeach
                    </select>
                    <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-[#0284c7] text-white font-semibold cursor-pointer">Tambah</button>
                </form>

                <!-- Daftar Tugas -->
                <div class="divide-y divide-black/5 dark:divide-white/5">
                    @forelse($selectedProject->tasks as $task)
                    <div class="py-3 flex items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="font-semibold {{ $task->status === 'DONE' ? 'line-through text-slate-400' : 'text-slate-900 dark:text-white' }}">{{ $task->title }}</div>
                            <div class="text-[11px] text-slate-400">{{ $task->assignee?->name ?? '-' }} &bull; {{ $task->priority }} @if($task->due_date) &bull; Tempo: {{ $task->due_date->format('d/m/Y') }} @endif</div>
                        </div>
                        <form method="POST" action="{{ route('todos.status', $task->id) }}">
                            @csrf
                            <input type="hidden" name="status" value="{{ $task->status === 'DONE' ? 'TODO' : 'DONE' }}">
                            <button type="submit" class="px-3 py-1.5 rounded-lg text-[11px] font-semibold cursor-pointer {{ $task->status === 'DONE' ? 'bg-emerald-500/15 text-emerald-600' : 'bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200' }}">
                                {{ $task->status === 'DONE' ? 'Selesai' : 'Tandai Selesai' }}
                            </button>
                        </form>
                    </div>
                    @empty
                    <div class="py-6 text-center text-slate-400">Belum ada tugas pada proyek ini.</div>
                    @endforelse
                </div>
            </div>
            @endif
        </div>
    </div>

    <!-- Modal Buat Proyek (Responsive Bottom Sheet / Full Canvas) -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md" @click="showCreateModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[92vh] rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.12] flex flex-col overflow-hidden shadow-2xl">
            <div class="sm:hidden w-10 h-1 rounded-full bg-black/15 dark:bg-white/20 mx-auto my-2 shrink-0"></div>
            <div class="px-5 py-4 bg-[#F2F2F7]/50 dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-4 shrink-0">
                <h3 class="text-base font-bold text-slate-900 dark:text-white mb-0">Buat Proyek Baru</h3>
                <button type="button" @click="showCreateModal = false" aria-label="Tutup modal buat proyek" class="w-8 h-8 rounded-full bg-black/[0.05] dark:bg-white/[0.08] flex items-center justify-center text-slate-500 hover:text-slate-900 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('projects.store') }}" class="flex-1 overflow-y-auto p-5 pb-24 sm:pb-6 space-y-4 text-xs">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Nama Proyek *</label>
                    <input type="text" name="name" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Kategori</label>
                        <select name="category" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="OPERATIONAL">OPERATIONAL</option>
                            <option value="INFRASTRUCTURE">INFRASTRUCTURE</option>
                            <option value="IT">IT</option>
                            <option value="EXPANSION">EXPANSION</option>
                            <option value="COMPLIANCE">COMPLIANCE</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Prioritas</label>
                        <select name="priority" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="MEDIUM">MEDIUM</option>
                            <option value="HIGH">HIGH</option>
                            <option value="CRITICAL">CRITICAL</option>
                            <option value="LOW">LOW</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Tenggat Waktu</label>
                        <input type="date" name="due_date" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Anggaran (IDR)</label>
                        <input type="number" step="any" name="budget_idr" min="0" value="0" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1">Deskripsi</label>
                    <textarea name="description" rows="3" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white"></textarea>
                </div>
                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showCreateModal = false" class="btn-apple-gray w-full sm:w-auto">Batal</button>
                    <button type="submit" class="btn-apple-filled w-full sm:w-auto">Simpan Proyek</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

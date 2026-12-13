@extends('layouts.app')

@section('title', 'Corporate Calendar & Schedule')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ showAddModal: false }" @keydown.escape.window="showAddModal = false">

    <x-module-header
        title="Kalender &amp; Jadwal"
        subtitle="Jadwal rapat, tenggat proyek dan tugas, pemeliharaan aset, serta sinkronisasi Google Calendar."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Kalender & Jadwal']
        ]"
    >
        <x-slot name="actions">
            <button type="button" @click="showAddModal = true" class="btn-apple-filled w-full sm:w-auto cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Tambah Agenda</span>
            </button>

            <x-action-menu label="Lainnya" size="md" :width="220" title="Opsi Kalender &amp; Sinkronisasi">
                @if($googleToken)
                    <form method="POST" action="{{ route('calendar.google.sync') }}">
                        @csrf
                        <button type="submit" role="menuitem" class="action-menu-item text-emerald-700 dark:text-emerald-300">
                            <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span>Sinkron Google</span>
                        </button>
                    </form>
                @else
                    <a href="{{ route('calendar.google.connect') }}" role="menuitem" class="action-menu-item">
                        <i data-lucide="calendar-check" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0" aria-hidden="true"></i>
                        <span>Hubungkan Google</span>
                    </a>
                @endif
                <a href="{{ route('calendar.ics') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="download" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0" aria-hidden="true"></i>
                    <span>Export .ICS</span>
                </a>
                @if($googleToken)
                    <div class="action-menu-divider"></div>
                    <form method="POST" action="{{ route('calendar.google.disconnect') }}">
                        @csrf
                        <button type="submit" role="menuitem" class="action-menu-item action-menu-item-danger">
                            <i data-lucide="unlink" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                            <span>Putuskan Google Calendar</span>
                        </button>
                    </form>
                @endif
            </x-action-menu>
        </x-slot>
    </x-module-header>

    @if(session('success'))
    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="rounded-xl bg-rose-500/10 border border-rose-500/20 px-4 py-3 text-xs font-medium text-rose-700 dark:text-rose-300">{{ session('error') }}</div>
    @endif

    <!-- Navigasi Bulan -->
    <form method="GET" action="{{ route('calendar.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
        <label for="calendar-month" class="sr-only">Bulan</label>
        <select id="calendar-month" name="month" class="min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white">
            @for($m = 1; $m <= 12; $m++)
                <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
            @endfor
        </select>
        <label for="calendar-year" class="sr-only">Tahun</label>
        <input id="calendar-year" type="number" step="any" name="year" value="{{ $year }}" min="2024" max="2035" class="min-h-[44px] sm:min-h-[38px] w-24 px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono tabular-nums">
        <button type="submit" class="btn-apple-gray !h-11 sm:!h-[38px] !px-4 cursor-pointer">Tampilkan</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Daftar Agenda Bulan Ini -->
        <div class="lg:col-span-8 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3">
            <h2 class="text-[15px] font-semibold text-slate-900 dark:text-white">Agenda Kegiatan ({{ $startOfMonth->translatedFormat('F Y') }})</h2>
            <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] text-xs">
                @forelse($events as $ev)
                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                    <div class="min-w-0">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-semibold bg-sky-500/12 text-[#0284c7] dark:text-[#0A84FF]">{{ $ev->event_type }}</span>
                            <span class="font-semibold text-slate-900 dark:text-white">{{ $ev->title }}</span>
                            @if($ev->sync_status === 'SYNCED')
                                <span class="text-[11px] font-medium text-emerald-600 dark:text-emerald-400">Tersinkron Google</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                            {{ $ev->start_at->format('d/m/Y H:i') }} @if($ev->end_at) - {{ $ev->end_at->format('H:i') }} @endif
                            @if($ev->location) &bull; {{ $ev->location }} @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ $ev->google_calendar_template_url }}" target="_blank" rel="noopener noreferrer"
                           class="btn-apple-gray !h-9 !px-3 !text-[11px]">
                            <i data-lucide="calendar-plus" class="w-3.5 h-3.5 text-[#0284c7] dark:text-[#0A84FF] shrink-0" aria-hidden="true"></i>
                            <span>+ Google Calendar</span>
                        </a>
                        @if($ev->user_id === auth()->id())
                        <x-action-menu :width="170" title="Opsi Agenda">
                            <form method="POST" action="{{ route('calendar.destroy', $ev->id) }}" onsubmit="return confirmSweetAlert(event, 'Hapus agenda ini?', { isDanger: true, confirmText: 'Ya, Hapus' });">
                                @csrf
                                @method('DELETE')
                                <button type="submit" role="menuitem" class="action-menu-item action-menu-item-danger">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Hapus Agenda</span>
                                </button>
                            </form>
                        </x-action-menu>
                        @endif
                    </div>
                </div>
                @empty
                <div class="py-8 text-center text-slate-500 dark:text-slate-400">Belum ada agenda pada bulan ini. Klik "Tambah Agenda" untuk membuat jadwal baru.</div>
                @endforelse
            </div>
        </div>

        <!-- Tenggat Otomatis Sistem (To-Do, Project, Maintenance Aset) -->
        <div class="lg:col-span-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4 text-xs">
            <h2 class="text-[15px] font-semibold text-slate-900 dark:text-white">Pengingat Otomatis Sistem</h2>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Tenggat Proyek ({{ $projectDeadlines->count() }})</div>
                @forelse($projectDeadlines as $pd)
                    <div class="py-1.5 border-b border-black/[0.05] dark:border-white/[0.06] flex justify-between gap-2">
                        <span class="truncate font-medium text-slate-800 dark:text-slate-200">{{ $pd->name }}</span>
                        <span class="font-mono tabular-nums text-slate-500 dark:text-slate-400 shrink-0">{{ $pd->due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400 dark:text-slate-500">Tidak ada tenggat proyek.</div>
                @endforelse
            </div>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Tenggat To-Do ({{ $todoDeadlines->count() }})</div>
                @forelse($todoDeadlines as $td)
                    <div class="py-1.5 border-b border-black/[0.05] dark:border-white/[0.06] flex justify-between gap-2">
                        <span class="truncate font-medium text-slate-800 dark:text-slate-200">{{ $td->title }}</span>
                        <span class="font-mono tabular-nums text-slate-500 dark:text-slate-400 shrink-0">{{ $td->due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400 dark:text-slate-500">Tidak ada tenggat tugas.</div>
                @endforelse
            </div>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 mb-1.5">Maintenance Aset ({{ $assetMaintenances->count() }})</div>
                @forelse($assetMaintenances as $am)
                    <div class="py-1.5 border-b border-black/[0.05] dark:border-white/[0.06] flex justify-between gap-2">
                        <span class="truncate font-medium text-slate-800 dark:text-slate-200">{{ $am->name }}</span>
                        <span class="font-mono tabular-nums text-amber-600 dark:text-amber-400 shrink-0">{{ $am->maintenance_due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400 dark:text-slate-500">Tidak ada jadwal maintenance.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modal Tambah Agenda -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-labelledby="modal-add-agenda-title">
        <div class="fixed inset-0 bg-black/55" @click="showAddModal = false"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-md rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-5 sm:p-6 shadow-2xl pb-24 sm:pb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 id="modal-add-agenda-title" class="text-base font-bold text-slate-900 dark:text-white">Tambah Agenda Kegiatan</h3>
                <button type="button" @click="showAddModal = false" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] flex items-center justify-center rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Agenda">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('calendar.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label for="agenda-title" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Judul Kegiatan *</label>
                    <input id="agenda-title" type="text" name="title" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="agenda-type" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Kegiatan</label>
                        <select id="agenda-type" name="event_type" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="MEETING">MEETING</option>
                            <option value="DEADLINE">DEADLINE</option>
                            <option value="AUDIT">AUDIT</option>
                            <option value="FIELD_VISIT">FIELD_VISIT</option>
                            <option value="MAINTENANCE">MAINTENANCE</option>
                            <option value="PERSONAL">PERSONAL</option>
                        </select>
                    </div>
                    <div>
                        <label for="agenda-project" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tautkan Proyek (Opsional)</label>
                        <select id="agenda-project" name="project_id" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="">Tidak ada</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}">{{ $p->code }} - {{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="agenda-start" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Mulai *</label>
                        <input id="agenda-start" type="datetime-local" name="start_at" required value="{{ now()->format('Y-m-d\TH:i') }}" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                    <div>
                        <label for="agenda-end" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Selesai</label>
                        <input id="agenda-end" type="datetime-local" name="end_at" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    </div>
                </div>
                <div>
                    <label for="agenda-location" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Lokasi / Link Meeting</label>
                    <input id="agenda-location" type="text" name="location" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label for="agenda-desc" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Catatan</label>
                    <textarea id="agenda-desc" name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="btn-apple-gray cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">Simpan Agenda</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

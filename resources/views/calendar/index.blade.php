@extends('layouts.app')

@section('title', 'Kalender Kegiatan & Agenda (Google Calendar)')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-24 lg:pb-12" x-data="{ showAddModal: false }">

    <header class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] px-5 py-4 flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">Kalender Kegiatan &amp; Agenda</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Jadwal rapat, tenggat proyek &amp; tugas, jadwal maintenance aset, dan sinkronisasi dua arah dengan Google Calendar.</p>
        </div>
        <div class="flex flex-wrap items-center gap-2 shrink-0">
            <a href="{{ route('calendar.ics') }}" class="min-h-[44px] px-3.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-2">
                <i data-lucide="download" class="w-4 h-4 shrink-0"></i>
                <span>Export .ICS</span>
            </a>

            @if($googleToken)
                <form method="POST" action="{{ route('calendar.google.sync') }}" class="inline">
                    @csrf
                    <button type="submit" class="min-h-[44px] px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-500 text-white text-xs font-semibold inline-flex items-center gap-2 cursor-pointer">
                        <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0"></i>
                        <span>Sinkron Google ({{ $googleToken->google_email ?? 'Terhubung' }})</span>
                    </button>
                </form>
                <form method="POST" action="{{ route('calendar.google.disconnect') }}" class="inline">
                    @csrf
                    <button type="submit" class="min-h-[44px] px-3 rounded-xl border border-rose-200 text-rose-600 text-xs font-semibold cursor-pointer">Putuskan</button>
                </form>
            @else
                <a href="{{ route('calendar.google.connect') }}" class="min-h-[44px] px-3.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-2">
                    <i data-lucide="calendar-check" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>Hubungkan Google Calendar</span>
                </a>
            @endif

            <button type="button" @click="showAddModal = true" class="min-h-[44px] px-4 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white text-xs font-semibold inline-flex items-center gap-2 cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Tambah Agenda</span>
            </button>
        </div>
    </header>

    @if(session('success'))
    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="rounded-xl bg-rose-500/10 border border-rose-500/20 px-4 py-3 text-xs font-medium text-rose-700 dark:text-rose-300">{{ session('error') }}</div>
    @endif

    <!-- Navigasi Bulan -->
    <form method="GET" action="{{ route('calendar.index') }}" class="flex items-center gap-2 text-xs">
        <select name="month" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E]">
            @for($m = 1; $m <= 12; $m++)
                <option value="{{ $m }}" {{ $month === $m ? 'selected' : '' }}>{{ \Carbon\Carbon::create()->month($m)->translatedFormat('F') }}</option>
            @endfor
        </select>
        <input type="number" name="year" value="{{ $year }}" min="2024" max="2035" class="w-24 px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E]">
        <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-slate-900 text-white font-semibold cursor-pointer">Tampilkan</button>
    </form>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-5">
        <!-- Daftar Agenda Bulan Ini -->
        <div class="lg:col-span-8 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Agenda Kegiatan ({{ $startOfMonth->translatedFormat('F Y') }})</h2>
            <div class="divide-y divide-black/5 dark:divide-white/5 text-xs">
                @forelse($events as $ev)
                <div class="py-3 flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div class="min-w-0">
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-sky-500/10 text-[#0284c7]">{{ $ev->event_type }}</span>
                            <span class="font-bold text-slate-900 dark:text-white">{{ $ev->title }}</span>
                            @if($ev->sync_status === 'SYNCED')
                                <span class="text-[10px] font-semibold text-emerald-600">Synced Google</span>
                            @endif
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">
                            {{ $ev->start_at->format('d/m/Y H:i') }} @if($ev->end_at) - {{ $ev->end_at->format('H:i') }} @endif
                            @if($ev->location) &bull; {{ $ev->location }} @endif
                        </div>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        <a href="{{ $ev->google_calendar_template_url }}" target="_blank" rel="noopener"
                           class="px-2.5 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-slate-50">
                            + Google Calendar
                        </a>
                        <form method="POST" action="{{ route('calendar.destroy', $ev->id) }}">
                            @csrf
                            @method('DELETE')
                            <button type="submit" class="px-2.5 py-1.5 rounded-lg text-[11px] font-semibold text-rose-600 hover:bg-rose-50 cursor-pointer">Hapus</button>
                        </form>
                    </div>
                </div>
                @empty
                <div class="py-8 text-center text-slate-400">Belum ada agenda pada bulan ini.</div>
                @endforelse
            </div>
        </div>

        <!-- Tenggat Otomatis Sistem (To-Do, Project, Maintenance Aset) -->
        <div class="lg:col-span-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4 text-xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">Pengingat Otomatis Sistem</h2>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 mb-1.5">Tenggat Proyek ({{ $projectDeadlines->count() }})</div>
                @forelse($projectDeadlines as $pd)
                    <div class="py-1.5 border-b border-black/5 dark:border-white/5 flex justify-between gap-2">
                        <span class="truncate font-medium">{{ $pd->name }}</span>
                        <span class="font-mono text-slate-400 shrink-0">{{ $pd->due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400">Tidak ada tenggat proyek.</div>
                @endforelse
            </div>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 mb-1.5">Tenggat To-Do ({{ $todoDeadlines->count() }})</div>
                @forelse($todoDeadlines as $td)
                    <div class="py-1.5 border-b border-black/5 dark:border-white/5 flex justify-between gap-2">
                        <span class="truncate font-medium">{{ $td->title }}</span>
                        <span class="font-mono text-slate-400 shrink-0">{{ $td->due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400">Tidak ada tenggat tugas.</div>
                @endforelse
            </div>

            <div>
                <div class="text-[11px] font-semibold text-slate-500 mb-1.5">Maintenance Aset ({{ $assetMaintenances->count() }})</div>
                @forelse($assetMaintenances as $am)
                    <div class="py-1.5 border-b border-black/5 dark:border-white/5 flex justify-between gap-2">
                        <span class="truncate font-medium">{{ $am->name }}</span>
                        <span class="font-mono text-amber-600 shrink-0">{{ $am->maintenance_due_date?->format('d/m') }}</span>
                    </div>
                @empty
                    <div class="text-[11px] text-slate-400">Tidak ada jadwal maintenance.</div>
                @endforelse
            </div>
        </div>
    </div>

    <!-- Modal Tambah Agenda -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full max-w-2xl rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-5 sm:p-6 shadow-2xl max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Agenda Kegiatan</h3>
                <button type="button" @click="showAddModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Agenda">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('calendar.store') }}" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Judul Kegiatan *</label>
                    <input type="text" name="title" required class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Jenis Kegiatan</label>
                        <select name="event_type" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                            <option value="MEETING">MEETING</option>
                            <option value="DEADLINE">DEADLINE</option>
                            <option value="AUDIT">AUDIT</option>
                            <option value="FIELD_VISIT">FIELD_VISIT</option>
                            <option value="MAINTENANCE">MAINTENANCE</option>
                            <option value="PERSONAL">PERSONAL</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Tautkan Proyek (Opsional)</label>
                        <select name="project_id" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                            <option value="">Tidak ada</option>
                            @foreach($projects as $p)
                                <option value="{{ $p->id }}">{{ $p->code }} - {{ $p->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Mulai *</label>
                        <input type="datetime-local" name="start_at" required value="{{ now()->format('Y-m-d\TH:i') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Selesai</label>
                        <input type="datetime-local" name="end_at" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Lokasi / Link Meeting</label>
                    <input type="text" name="location" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Catatan</label>
                    <textarea name="description" rows="2" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="min-h-[44px] px-4 rounded-xl bg-slate-100 dark:bg-white/10 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#0284c7] text-white font-semibold cursor-pointer">Simpan Agenda</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

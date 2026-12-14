@extends('layouts.app')

@section('title', 'System Logs & Diagnostics')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
    x-data="{
        showClearModal: false,
        copiedId: null,
        autoRefresh: false,
        refreshTimer: null,
        openTraces: {},
        toggleTrace(id) {
            this.openTraces[id] = !this.openTraces[id];
            this.$nextTick(() => {
                if (window.lucide) window.lucide.createIcons();
            });
        },
        openClearModal() {
            this.showClearModal = true;
            this.$nextTick(() => {
                if (window.lucide) window.lucide.createIcons();
            });
        },
        copyTrace(text, id) {
            const onCopied = () => {
                this.copiedId = id;
                this.$nextTick(() => {
                    if (window.lucide) window.lucide.createIcons();
                });
                setTimeout(() => {
                    if (this.copiedId === id) {
                        this.copiedId = null;
                        this.$nextTick(() => {
                            if (window.lucide) window.lucide.createIcons();
                        });
                    }
                }, 2000);
            };
            const onError = () => {
                if (window.SwalToast) {
                    window.SwalToast.fire({
                        icon: 'error',
                        title: 'Gagal menyalin stack trace ke clipboard.'
                    });
                } else if (window.Swal) {
                    window.Swal.fire({
                        icon: 'error',
                        title: 'Gagal Menyalin',
                        text: 'Gagal menyalin stack trace secara otomatis ke clipboard.'
                    });
                }
            };
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(text).then(onCopied).catch(onError);
            } else {
                onError();
            }
        },
        toggleAutoRefresh() {
            this.autoRefresh = !this.autoRefresh;
            if (this.autoRefresh) {
                localStorage.setItem('genie_error_log_auto_refresh', '1');
                this.refreshTimer = setInterval(() => {
                    window.location.reload();
                }, 10000);
            } else {
                localStorage.removeItem('genie_error_log_auto_refresh');
                if (this.refreshTimer) {
                    clearInterval(this.refreshTimer);
                    this.refreshTimer = null;
                }
            }
        },
        init() {
            if (localStorage.getItem('genie_error_log_auto_refresh') === '1') {
                this.autoRefresh = true;
                this.refreshTimer = setInterval(() => {
                    window.location.reload();
                }, 10000);
            }
        }
    }">

    <!-- Module Header -->
    @php
        $logSizeText = $fileSize > 1024 ? round($fileSize / 1024, 2) . ' MB' : $fileSize . ' KB';
    @endphp
    <x-module-header
        title="Pusat Diagnostik & Error Log Sistem"
        :subtitle="'Pemantauan runtime exception, query database, dan integrasi API pada ' . $selectedFile . ' (' . $logSizeText . ').'"
        :badge="$selectedMeta['type_badge'] ?? 'Log File'"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Beranda', 'url' => route('dashboard')],
            ['label' => 'Pengaturan Sistem', 'url' => route('setting.index')],
            ['label' => 'Error Log & Diagnostik'],
        ]"
    >
        <x-slot name="actions">
            @if($canManageErrorLogs)
                <a href="{{ route('settings.error-logs.download', ['file' => $selectedFile]) }}"
                    class="btn-apple-filled min-h-[44px] sm:min-h-[38px]"
                    title="Unduh berkas mentah teredaksi ({{ $selectedFile }})">
                    <i data-lucide="download" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Unduh Log</span>
                </a>
                <button type="button" @click="openClearModal()"
                    class="btn-apple-danger min-h-[44px] sm:min-h-[38px] cursor-pointer"
                    title="Kosongkan isi berkas log ini">
                    <i data-lucide="trash-2" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Bersihkan</span>
                </button>
            @endif
            <x-action-menu label="Lainnya" size="md" :width="210">
                <button type="button" @click="toggleAutoRefresh()" data-keep-menu-open aria-label="Toggle Live Refresh" class="action-menu-item justify-between">
                    <span class="inline-flex items-center gap-2">
                        <i data-lucide="zap" class="w-3.5 h-3.5 text-emerald-600 shrink-0" aria-hidden="true"></i>
                        <span x-text="autoRefresh ? 'Live (10s Aktif)' : 'Live Refresh'"></span>
                    </span>
                    <span class="w-2 h-2 rounded-full" :class="autoRefresh ? 'bg-[#34C759]' : 'bg-slate-400'"></span>
                </button>
                <button type="button" onclick="window.location.reload();" class="action-menu-item">
                    <i data-lucide="refresh-cw" class="w-3.5 h-3.5 text-slate-500 shrink-0" aria-hidden="true"></i>
                    <span>Muat Ulang Halaman</span>
                </button>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Flash Notifications -->
    @if (session('success'))
        <div class="p-4 rounded-2xl bg-[#34C759]/10 border border-[#34C759]/20 flex items-center justify-between gap-3 text-[13px] text-[#248A3D] dark:text-[#30D158]">
            <div class="flex items-center gap-2.5">
                <i data-lucide="check-circle-2" class="w-5 h-5 shrink-0" stroke-width="2" aria-hidden="true"></i>
                <span class="font-medium">{{ session('success') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" aria-label="Tutup notifikasi" class="text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
            </button>
        </div>
    @endif

    @if (session('error'))
        <div class="p-4 rounded-2xl bg-[#FF3B30]/10 border border-[#FF3B30]/20 flex items-center justify-between gap-3 text-[13px] text-[#C41E17] dark:text-[#FF453A]">
            <div class="flex items-center gap-2.5">
                <i data-lucide="alert-octagon" class="w-5 h-5 shrink-0" stroke-width="2" aria-hidden="true"></i>
                <span class="font-medium">{{ session('error') }}</span>
            </div>
            <button type="button" @click="$el.parentElement.remove()" aria-label="Tutup notifikasi" class="text-black/40 dark:text-white/40 hover:text-black dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
            </button>
        </div>
    @endif

    <!-- Unified Seamless Metric Strip -->
    @php
        $errCount = (int) ($stats['errors'] ?? 0);
        $warnCount = (int) ($stats['warnings'] ?? 0);
        $infoCount = (int) ($stats['info'] ?? 0);
    @endphp
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
        <div class="p-4 sm:p-5 space-y-1">
            <div class="text-[11px] font-semibold text-black/50 dark:text-white/50">Total Entri Log</div>
            <div class="text-[22px] sm:text-[26px] font-bold text-black dark:text-white tabular-nums tracking-tight">
                {{ number_format($stats['total'] ?? 0) }}
            </div>
            <div class="text-[11px] text-black/45 dark:text-white/45 truncate font-mono">{{ $selectedFile }}</div>
        </div>

        <div class="p-4 sm:p-5 space-y-1">
            <div class="text-[11px] font-semibold {{ $errCount > 0 ? 'text-[#FF3B30] dark:text-[#FF453A]' : 'text-black/50 dark:text-white/50' }}">Errors &amp; Critical</div>
            <div class="text-[22px] sm:text-[26px] font-bold tabular-nums tracking-tight {{ $errCount > 0 ? 'text-[#FF3B30] dark:text-[#FF453A]' : 'text-slate-400 dark:text-slate-500' }}">
                {{ number_format($errCount) }}
            </div>
            <div class="text-[11px] text-black/45 dark:text-white/45">Exception &amp; Fatal Failure</div>
        </div>

        <div class="p-4 sm:p-5 space-y-1">
            <div class="text-[11px] font-semibold {{ $warnCount > 0 ? 'text-[#C97800] dark:text-[#FF9F0A]' : 'text-black/50 dark:text-white/50' }}">Warnings</div>
            <div class="text-[22px] sm:text-[26px] font-bold tabular-nums tracking-tight {{ $warnCount > 0 ? 'text-[#FF9500] dark:text-[#FF9F0A]' : 'text-slate-400 dark:text-slate-500' }}">
                {{ number_format($warnCount) }}
            </div>
            <div class="text-[11px] text-black/45 dark:text-white/45">Peringatan Operasional</div>
        </div>

        <div class="p-4 sm:p-5 space-y-1">
            <div class="text-[11px] font-semibold text-black/50 dark:text-white/50">Info &amp; Debug</div>
            <div class="text-[22px] sm:text-[26px] font-bold tabular-nums tracking-tight {{ $infoCount > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-400 dark:text-slate-500' }}">
                {{ number_format($infoCount) }}
            </div>
            <div class="text-[11px] text-black/45 dark:text-white/45">Audit Trail &amp; Telemetri</div>
        </div>
    </div>

    <!-- Filter & File Switcher Tray -->
    <div class="rounded-2xl p-4 sm:p-5 bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
        <form method="GET" action="{{ route('settings.error-logs.index') }}" class="flex flex-col md:flex-row items-stretch md:items-center justify-between gap-3">
            <div class="flex flex-col sm:flex-row items-stretch sm:items-center gap-2.5 flex-1">
                <!-- Search Input -->
                <div class="relative flex-1 min-w-[200px]">
                    <div class="absolute inset-y-0 left-0 pl-3.5 flex items-center pointer-events-none text-black/40 dark:text-white/40">
                        <i data-lucide="search" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <input type="text" name="search" value="{{ request('search') }}" aria-label="Cari pesan error atau exception class"
                        placeholder="Cari pesan error, exception class, atau nama file..."
                        class="w-full h-11 pl-10 pr-4 rounded-xl bg-black/[0.03] dark:bg-white/[0.05] border border-black/[0.06] dark:border-white/[0.08] text-black dark:text-white text-[13px] placeholder:text-black/35 dark:placeholder:text-white/35 focus:outline-none focus:ring-2 focus:ring-[#0284c7]/40 transition-all">
                </div>

                <!-- Select File Log -->
                <div class="w-full sm:w-72 md:w-80">
                    <select name="file" aria-label="Pilih berkas log" onchange="this.form.submit()"
                        class="w-full h-11 px-3.5 rounded-xl bg-black/[0.03] dark:bg-white/[0.05] border border-black/[0.06] dark:border-white/[0.08] text-black dark:text-white text-[13px] font-mono focus:outline-none focus:ring-2 focus:ring-[#0284c7]/40 transition-all cursor-pointer">
                        @if(!empty($filesMetadata))
                            @foreach($filesMetadata as $fKey => $fMeta)
                                <option value="{{ $fKey }}" {{ $selectedFile === $fKey ? 'selected' : '' }}>
                                    {{ $fMeta['label'] }}
                                </option>
                            @endforeach
                        @else
                            @foreach($files as $f)
                                <option value="{{ $f }}" {{ $selectedFile === $f ? 'selected' : '' }}>
                                    {{ $f }}
                                </option>
                            @endforeach
                        @endif
                    </select>
                </div>

                <!-- Select Level Log -->
                <div class="w-full sm:w-48">
                    <select name="level" aria-label="Filter level log" onchange="this.form.submit()"
                        class="w-full h-11 px-3.5 rounded-xl bg-black/[0.03] dark:bg-white/[0.05] border border-black/[0.06] dark:border-white/[0.08] text-black dark:text-white text-[13px] focus:outline-none focus:ring-2 focus:ring-[#0284c7]/40 transition-all cursor-pointer">
                        <option value="all" {{ request('level', 'all') === 'all' ? 'selected' : '' }}>Semua Level Log</option>
                        <option value="error" {{ request('level') === 'error' ? 'selected' : '' }}>ERROR &amp; CRITICAL</option>
                        <option value="warning" {{ request('level') === 'warning' ? 'selected' : '' }}>WARNING</option>
                        <option value="info" {{ request('level') === 'info' ? 'selected' : '' }}>INFO</option>
                        <option value="debug" {{ request('level') === 'debug' ? 'selected' : '' }}>DEBUG</option>
                    </select>
                </div>
            </div>

            <!-- Submit & Reset CTAs -->
            <div class="flex items-center gap-2 shrink-0">
                <button type="submit" class="btn-apple-filled min-h-[44px] !px-5 cursor-pointer">
                    <i data-lucide="filter" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Terapkan Filter</span>
                </button>

                @if(request()->filled('search') || (request()->filled('level') && request('level') !== 'all'))
                    <a href="{{ route('settings.error-logs.index', ['file' => $selectedFile]) }}"
                        class="btn-apple-gray min-h-[44px] !px-3.5">
                        <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                        <span>Reset</span>
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Log Entries Feed (Unified Seamless List) -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden">
        @forelse($logs as $index => $log)
            @php
                $isErr = in_array($log['level'], ['ERROR', 'CRITICAL', 'EMERGENCY', 'ALERT'], true);
                $isWarn = $log['level'] === 'WARNING';
                $accentColor = $isErr ? '#FF3B30' : ($isWarn ? '#FF9500' : '#0284c7');
                $logKey = $log['id'] ?? $index;
            @endphp
            <div class="p-4 sm:p-5 space-y-3 hover:bg-black/[0.015] dark:hover:bg-white/[0.02] transition-colors"
                style="border-left: 3px solid {{ $accentColor }};">
                <!-- Top Meta Header -->
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex flex-wrap items-center gap-2">
                        @if($isErr)
                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold bg-[#FF3B30]/12 text-[#FF3B30] dark:text-[#FF453A] inline-flex items-center gap-1.5">
                                <i data-lucide="alert-circle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span>{{ $log['level'] }}</span>
                            </span>
                        @elseif($isWarn)
                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold bg-[#FF9500]/12 text-[#C97800] dark:text-[#FF9F0A] inline-flex items-center gap-1.5">
                                <i data-lucide="alert-triangle" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span>{{ $log['level'] }}</span>
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold bg-[#0284c7]/12 text-[#0284c7] dark:text-[#38bdf8] inline-flex items-center gap-1.5">
                                <i data-lucide="info" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                <span>{{ $log['level'] }}</span>
                            </span>
                        @endif

                        <span class="text-[11px] font-mono text-black/55 dark:text-white/55">
                            {{ $log['env'] }}
                        </span>

                        <span class="text-[12px] font-mono text-black/50 dark:text-white/50 tabular-nums inline-flex items-center gap-1">
                            <i data-lucide="clock" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span>{{ $log['timestamp'] }}</span>
                        </span>
                    </div>

                    <!-- Stack Trace Toggle Trigger -->
                    @if(!empty($log['stack']))
                        <button type="button" @click="toggleTrace('{{ $logKey }}')"
                            aria-label="Lihat atau sembunyikan stack trace"
                            class="btn-apple-gray !h-8 !px-3 !text-[12px] cursor-pointer">
                            <i data-lucide="code" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            <span x-text="openTraces['{{ $logKey }}'] ? 'Sembunyikan Trace' : 'Lihat Stack Trace'"></span>
                        </button>
                    @endif
                </div>

                <!-- Exception / Error Message -->
                <div class="font-mono text-[13px] font-semibold text-black dark:text-white break-words leading-relaxed">
                    {{ $log['message'] }}
                </div>

                <!-- Diagnostic Stack Trace Collapsible Block -->
                @if(!empty($log['stack']))
                    <div x-show="openTraces['{{ $logKey }}']" x-cloak
                        x-transition:enter="ease-out duration-200"
                        x-transition:enter-start="opacity-0 -translate-y-2"
                        x-transition:enter-end="opacity-100 translate-y-0"
                        class="pt-2 space-y-2">
                        <div class="flex items-center justify-between text-[11px] font-mono text-black/50 dark:text-white/50">
                            <span class="font-bold text-black/70 dark:text-white/70 flex items-center gap-1.5">
                                <i data-lucide="terminal" class="w-3.5 h-3.5 text-[#0284c7]" aria-hidden="true"></i>
                                <span>Diagnostic Stack Trace:</span>
                            </span>
                            <button type="button"
                                @click="copyTrace(@js($log['stack']), '{{ $logKey }}')"
                                class="btn-apple-gray !h-7 !px-2.5 !text-[11px] cursor-pointer">
                                <template x-if="copiedId === '{{ $logKey }}'">
                                    <span class="text-[#34C759] flex items-center gap-1">
                                        <i data-lucide="check" class="w-3 h-3" aria-hidden="true"></i>
                                        <span>Tersalin!</span>
                                    </span>
                                </template>
                                <template x-if="copiedId !== '{{ $logKey }}'">
                                    <span class="flex items-center gap-1">
                                        <i data-lucide="copy" class="w-3 h-3" aria-hidden="true"></i>
                                        <span>Salin Trace</span>
                                    </span>
                                </template>
                            </button>
                        </div>

                        <pre class="font-mono text-[11.5px] text-[#E5E5EA] bg-[#0A0A0C] border border-white/10 rounded-xl p-4 overflow-x-auto max-h-[380px] leading-relaxed whitespace-pre-wrap break-all select-text">{{ $log['stack'] }}</pre>
                    </div>
                @endif
            </div>
        @empty
            <div class="p-10 sm:p-14 text-center space-y-3">
                <div class="w-14 h-14 rounded-full bg-[#34C759]/12 text-[#34C759] dark:text-[#30D158] flex items-center justify-center mx-auto">
                    <i data-lucide="shield-check" class="w-7 h-7" stroke-width="2" aria-hidden="true"></i>
                </div>
                <h3 class="text-[16px] font-bold text-black dark:text-white">Semua Berjalan Normal</h3>
                <p class="text-[13px] text-black/55 dark:text-white/55 max-w-md mx-auto">
                    Tidak ditemukan catatan exception atau log error pada berkas <code class="font-mono font-bold text-black/75 dark:text-white/75">{{ $selectedFile }}</code> yang sesuai dengan kriteria filter saat ini.
                </p>
            </div>
        @endforelse
    </div>

    @if($canManageErrorLogs)
    <!-- MODAL SHEET: Konfirmasi Bersihkan Log -->
    <template x-teleport="body">
        <div x-show="showClearModal" x-cloak class="fixed inset-0 z-[220] overflow-y-auto" aria-labelledby="clear-modal-title" role="dialog" aria-modal="true" @keydown.escape.window="showClearModal = false">
            <div x-show="showClearModal"
                x-transition:enter="ease-out duration-300"
                x-transition:enter-start="opacity-0"
                x-transition:enter-end="opacity-100"
                x-transition:leave="ease-in duration-200"
                x-transition:leave-start="opacity-100"
                x-transition:leave-end="opacity-0"
                @click="showClearModal = false"
                class="fixed inset-0 bg-black/60 dark:bg-black/75"
                aria-hidden="true"></div>

            <div class="relative z-10 min-h-full flex items-end sm:items-center justify-center p-0 sm:p-4 pointer-events-none" @click.self="showClearModal = false">
                <div x-show="showClearModal"
                    x-transition:enter="ease-out duration-300 transform"
                    x-transition:enter-start="translate-y-full sm:scale-95 opacity-0"
                    x-transition:enter-end="translate-y-0 sm:scale-100 opacity-100"
                    x-transition:leave="ease-in duration-200 transform"
                    x-transition:leave-start="translate-y-0 sm:scale-100 opacity-100"
                    x-transition:leave-end="translate-y-full sm:scale-95 opacity-0"
                    @click.outside="showClearModal = false"
                    class="relative pointer-events-auto w-full app-modal-dialog-sm rounded-t-[28px] sm:rounded-2xl bg-white dark:bg-[#1C1C1E] p-6 border-t sm:border border-black/[0.08] dark:border-white/[0.12] shadow-2xl space-y-5">

                    <!-- Mobile Grabber Handle -->
                    <div class="w-12 h-1.5 rounded-full bg-black/20 dark:bg-white/20 mx-auto -mt-2 mb-3 sm:hidden"></div>

                    <!-- Header -->
                    <div class="flex items-start justify-between pb-3 border-b border-black/[0.04] dark:border-white/[0.06]">
                        <div class="flex items-center gap-3">
                            <div class="w-10 h-10 rounded-[12px] bg-[#FF3B30]/15 text-[#FF3B30] dark:text-[#FF453A] flex items-center justify-center font-bold">
                                <i data-lucide="trash-2" class="w-5 h-5" stroke-width="2"></i>
                            </div>
                            <div>
                                <h3 id="clear-modal-title" class="text-[17px] font-extrabold text-black dark:text-white">Kosongkan Berkas Log?</h3>
                                <p class="text-[12px] text-black/50 dark:text-white/50">Tindakan ini tidak dapat dibatalkan</p>
                            </div>
                        </div>
                        <button type="button" @click="showClearModal = false"
                            aria-label="Tutup modal"
                            class="w-8 h-8 rounded-full bg-black/[0.05] dark:bg-white/[0.08] text-black/50 dark:text-white/50 hover:text-black dark:hover:text-white flex items-center justify-center active:scale-95 transition-all cursor-pointer">
                            <i data-lucide="x" class="w-4 h-4" stroke-width="2" aria-hidden="true"></i>
                        </button>
                    </div>

                    <!-- Content & Warning -->
                    <div class="space-y-3 text-[13px]">
                        <div class="p-3.5 rounded-[14px] bg-black/[0.03] dark:bg-white/[0.04] space-y-2">
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-black/50 dark:text-white/50">Berkas Target</span>
                                <span class="font-mono font-bold text-black dark:text-white">{{ $selectedFile }}</span>
                            </div>
                            <div class="flex justify-between items-center text-[12px]">
                                <span class="text-black/50 dark:text-white/50">Ukuran Saat Ini</span>
                                <span class="font-bold text-black dark:text-white tabular-nums">{{ $fileSize > 1024 ? round($fileSize / 1024, 2) . ' MB' : $fileSize . ' KB' }}</span>
                            </div>
                        </div>

                        <div class="p-3 rounded-[12px] bg-[#FF9500]/10 text-[#C97800] dark:text-[#FF9F0A] text-[11px] flex items-center gap-2">
                            <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0" stroke-width="2"></i>
                            <span>Disarankan mengunduh salinan berkas log terlebih dahulu sebelum mengosongkan.</span>
                        </div>
                    </div>

                    <!-- Modal Actions -->
                    <div class="pt-2 flex flex-col gap-2.5">
                        @canany(['setting.error_log.manage', 'setting.manage'])
                        <form method="POST" action="{{ route('settings.error-logs.clear') }}">
                            @csrf
                            @method('DELETE')
                            <input type="hidden" name="file" value="{{ $selectedFile }}">
                            <button type="submit"
                                class="w-full h-12 rounded-[14px] bg-[#FF3B30] hover:bg-[#E02D23] active:scale-[0.98] text-white font-bold text-[13px] flex items-center justify-center gap-2 transition-all cursor-pointer">
                                <i data-lucide="trash-2" class="w-4 h-4" stroke-width="2"></i>
                                <span>Ya, Kosongkan Berkas Sekarang</span>
                            </button>
                        </form>

                        <a href="{{ route('settings.error-logs.download', ['file' => $selectedFile]) }}"
                            class="w-full h-11 rounded-[14px] bg-[#007AFF]/10 hover:bg-[#007AFF]/20 active:scale-[0.98] text-[#007AFF] dark:text-[#0A84FF] font-bold text-[13px] flex items-center justify-center gap-2 transition-all">
                            <i data-lucide="download" class="w-4 h-4" stroke-width="2"></i>
                            <span>Unduh Salinan Cadangan</span>
                        </a>
                        @endcanany

                        <button type="button" @click="showClearModal = false"
                            class="w-full h-11 rounded-[14px] bg-black/[0.05] dark:bg-white/[0.08] text-black/70 dark:text-white/70 font-semibold text-[13px] hover:bg-black/[0.08] dark:hover:bg-white/[0.12] active:scale-[0.98] transition-all cursor-pointer">
                            Batal
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </template>
    @endif

</div>
@endsection

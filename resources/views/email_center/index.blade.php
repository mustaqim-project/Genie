@extends('layouts.app')

@section('title', 'Email Center')
@section('page_title', 'Email Center')

@section('content')
@php
    $ecUser = auth()->user();
    $canManageAccounts = !$ecUser || $ecUser->isSuperAdmin() || $ecUser->hasAnyPermission(['email.manage', 'setting.manage']);
    $canSendEmail = !$ecUser || $ecUser->isSuperAdmin() || $ecUser->hasAnyPermission([
        'email.send', 'email.manage', 'finance.view', 'document.view', 'traffic.view', 'hrm.view', 'do.view', 'crm.view', 'setting.manage',
    ]);
    $folders = [
        'inbox' => ['label' => 'Inbox', 'icon' => 'inbox'],
        'unread' => ['label' => 'Belum Dibaca', 'icon' => 'mail'],
        'sent' => ['label' => 'Terkirim', 'icon' => 'send'],
        'drafts' => ['label' => 'Draft', 'icon' => 'file-edit'],
        'starred' => ['label' => 'Berbintang', 'icon' => 'star'],
        'flagged' => ['label' => 'Ditandai', 'icon' => 'flag'],
        'archive' => ['label' => 'Arsip', 'icon' => 'archive'],
        'spam' => ['label' => 'Spam', 'icon' => 'shield-alert'],
        'trash' => ['label' => 'Sampah', 'icon' => 'trash-2'],
    ];
    $activeFilter = $filter ?? '';
    $accountUnreadCounts = $accountUnreadCounts ?? [];
@endphp

<div x-data="emailCenterApp()" x-init="init()" class="w-full px-4 sm:px-6 lg:px-8 space-y-5 pt-4 pb-28 lg:pb-12">
    <!-- Top Header & Sub-Navigation -->
    <x-module-header
        title="Email Center"
        :subtitle="$activeAccount->name . ' (' . $activeAccount->email_address . ')'"
        badge="Enterprise Webmail"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Beranda', 'url' => route('dashboard')],
            ['label' => 'Email Center'],
        ]"
    >
        <x-slot name="actions">
            @if($canSendEmail)
                <button type="button" @click="openCompose()" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                    <i data-lucide="pen-square" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Tulis Email</span>
                </button>
            @endif
            <button type="button"
                    @click="syncImapNow()"
                    :disabled="syncingImap"
                    class="btn-apple-gray min-h-[44px] sm:min-h-[38px] cursor-pointer"
                    title="Sinkronkan Inbox IMAP untuk akun {{ $activeAccount->name }}">
                <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0" :class="syncingImap ? 'animate-spin text-sky-600' : ''" aria-hidden="true"></i>
                <span x-text="syncingImap ? 'Menyinkronkan...' : 'Sync IMAP'">Sync IMAP</span>
            </button>
            <button type="button"
                    @click="toggleAutoSync()"
                    :class="autoSyncEnabled ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/60' : 'bg-white dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 border-black/10 dark:border-white/15'"
                    class="inline-flex items-center gap-1.5 min-h-[44px] sm:min-h-[36px] px-3 rounded-xl border text-xs font-semibold transition-colors cursor-pointer"
                    title="Auto-Sync email masuk setiap 60 detik">
                <span class="w-2 h-2 rounded-full" :class="autoSyncEnabled ? 'bg-emerald-500 animate-pulse' : 'bg-slate-400'"></span>
                <span>Auto-Sync (60d)</span>
            </button>
            <x-action-menu label="Lainnya" size="md" :width="235">
                <a href="{{ route('email-center.index', ['account' => $activeAccount->code]) }}" class="action-menu-item">
                    <i data-lucide="inbox" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Kotak Email</span>
                </a>
                @if($canManageAccounts)
                    <a href="{{ route('email-center.accounts') }}" class="action-menu-item">
                        <i data-lucide="server-cog" class="w-3.5 h-3.5 text-slate-500 shrink-0" aria-hidden="true"></i>
                        <span>Akun Email Divisi (IMAP/SMTP)</span>
                    </a>
                    <a href="{{ route('email-center.automations') }}" class="action-menu-item justify-between">
                        <span class="inline-flex items-center gap-2"><i data-lucide="workflow" class="w-3.5 h-3.5 text-purple-600 shrink-0" aria-hidden="true"></i> Aturan Otomasi</span>
                        @if(($pendingApprovalCount ?? 0) > 0)
                            <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-500 text-white tabular-nums">{{ $pendingApprovalCount }}</span>
                        @endif
                    </a>
                @endif
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Live Sync Toast & New Mail Banner -->
    <div x-show="syncToast" x-cloak
         :class="syncToastOk ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/40 text-emerald-800 dark:text-emerald-300' : 'bg-amber-50 dark:bg-amber-950/30 border-amber-200 dark:border-amber-800/40 text-amber-800 dark:text-amber-300'"
         class="rounded-xl border px-4 py-2.5 text-xs font-semibold flex items-center justify-between gap-3">
        <div class="flex items-center gap-2">
            <i data-lucide="bell-ring" class="w-4 h-4 shrink-0"></i>
            <span x-text="syncToast"></span>
        </div>
        <div class="flex items-center gap-2">
            <a x-show="hasNewMail" href="{{ route('email-center.index', ['account' => $activeAccount->code, 'folder' => $folder]) }}" class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white text-[11px] font-bold hover:bg-[#0369a1]">Muat Email Baru</a>
            <button type="button" @click="syncToast = ''" aria-label="Tutup notifikasi sinkronisasi" class="text-xs opacity-70 hover:opacity-100 cursor-pointer">&times;</button>
        </div>
    </div>

    <!-- Account Switcher (5 Isolated Accounts with Live Unread Badges) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-3.5">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400 mr-1">Akun Webmail Divisi:</span>
            @foreach($accounts as $acc)
                @php $accUnread = (int) ($accountUnreadCounts[$acc->id] ?? 0); @endphp
                <a href="{{ route('email-center.index', ['account' => $acc->code, 'folder' => $folder]) }}"
                   class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors border {{ $acc->id === $activeAccount->id ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-slate-50 dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-100 dark:hover:bg-white/[0.08]' }} {{ !$acc->is_active ? 'opacity-65' : '' }}">
                    <span class="uppercase text-[11px] font-bold px-1.5 py-0.5 rounded {{ $acc->id === $activeAccount->id ? 'bg-white/20 text-white' : 'bg-black/5 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">
                        {{ $acc->code }}
                    </span>
                    <span class="truncate max-w-[180px]">{{ $acc->email_address }}</span>
                    @if(!$acc->is_active)
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold {{ $acc->id === $activeAccount->id ? 'bg-white/25 text-white' : 'bg-slate-200 dark:bg-white/10 text-slate-500 dark:text-slate-400' }}">
                            Nonaktif
                        </span>
                    @endif
                    <span data-account-unread="{{ $acc->id }}"
                          x-show="getAccountUnread('{{ $acc->id }}', {{ $accUnread }}) > 0"
                          x-text="getAccountUnread('{{ $acc->id }}', {{ $accUnread }})"
                          class="px-1.5 py-0.5 rounded-full text-[11px] font-mono font-bold {{ $acc->id === $activeAccount->id ? 'bg-white text-[#0284c7]' : 'bg-rose-500 text-white' }}">
                        {{ $accUnread }}
                    </span>
                </a>
            @endforeach
        </div>
    </div>

    <!-- Flash Banners -->
    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300 flex items-center gap-2">
            <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('success') }}</span>
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40 px-4 py-2.5 text-xs font-semibold text-rose-800 dark:text-rose-300 flex items-center gap-2">
            <i data-lucide="alert-circle" class="w-4 h-4 shrink-0"></i>
            <span>{{ session('error') }}</span>
        </div>
    @endif

    <!-- 3-Pane Gmail/Webmail Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <!-- Pane 1: Folders -->
        <div class="lg:col-span-2 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-2.5 space-y-1">
            <button type="button" @click="openCompose()" class="w-full btn-apple-filled min-h-[44px] sm:min-h-[36px] !text-xs justify-center mb-2 cursor-pointer">
                <i data-lucide="pen-square" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>Tulis Pesan</span>
            </button>
            <div class="px-2.5 py-1 text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400">
                Folder ({{ strtoupper($activeAccount->code) }})
            </div>
            @foreach($folders as $key => $meta)
                @php $cnt = (int) ($folderCounts[$key] ?? 0); @endphp
                <a href="{{ route('email-center.index', ['account' => $activeAccount->code, 'folder' => $key, 'search' => $search]) }}"
                   class="flex items-center justify-between gap-2 min-h-[44px] sm:min-h-[36px] px-2.5 py-2 rounded-xl text-xs font-semibold transition-colors {{ $folder === $key ? 'bg-[#0284c7] text-white' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.06]' }}">
                    <span class="flex items-center gap-2 min-w-0">
                        <i data-lucide="{{ $meta['icon'] }}" class="w-3.5 h-3.5 shrink-0"></i>
                        <span class="truncate">{{ $meta['label'] }}</span>
                    </span>
                    <span data-folder-count="{{ $key }}"
                          x-show="getFolderCount('{{ $key }}', {{ $cnt }}) > 0"
                          x-text="getFolderCount('{{ $key }}', {{ $cnt }})"
                          class="text-[11px] font-bold font-mono px-1.5 py-0.5 rounded-full {{ $folder === $key ? 'bg-white/25 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">
                        {{ $cnt }}
                    </span>
                </a>
            @endforeach

            <div class="pt-3 mt-2 border-t border-black/[0.06] dark:border-white/[0.08] px-2 text-[11px] text-slate-500 dark:text-slate-400 space-y-1.5">
                <div class="flex items-center justify-between">
                    <span>Status IMAP:</span>
                    <span class="font-semibold {{ $activeAccount->is_imap_enabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                        {{ $activeAccount->is_imap_enabled ? 'Aktif' : 'Belum Aktif' }}
                    </span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Sync Terakhir:</span>
                    <span class="font-mono text-[11px]" x-text="lastSyncedHuman">
                        {{ $activeAccount->last_synced_at ? $activeAccount->last_synced_at->diffForHumans() : 'Belum' }}
                    </span>
                </div>
                @if(!$activeAccount->is_imap_enabled && $canManageAccounts)
                    <a href="{{ route('email-center.accounts') }}" class="block text-center mt-1 px-2 py-1 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] font-semibold hover:underline">
                        Atur Gmail / Webmail IMAP &rarr;
                    </a>
                @endif
            </div>
        </div>

        <!-- Pane 2: Message List, Quick Filters, Bulk Actions & Search -->
        <div class="lg:col-span-4 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-3 border-b border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
                <form action="{{ route('email-center.index') }}" method="GET" class="flex items-center gap-2">
                    <input type="hidden" name="account" value="{{ $activeAccount->code }}">
                    <input type="hidden" name="folder" value="{{ $folder }}">
                    @if($activeFilter !== '')
                        <input type="hidden" name="filter" value="{{ $activeFilter }}">
                    @endif
                    <div class="relative flex-1">
                        <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2" aria-hidden="true"></i>
                        <input id="ec_search_input" type="text" name="search" value="{{ $search }}" aria-label="Cari email berdasarkan subjek, pengirim, penerima, atau isi" placeholder="Cari subjek, pengirim, penerima, isi (tekan /)..."
                               class="input-apple !h-8 !pl-8 !text-xs w-full">
                    </div>
                    <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs cursor-pointer">Cari</button>
                </form>

                <!-- Quick Filter Pills & Mark All Read -->
                <div class="flex flex-wrap items-center justify-between gap-1.5 text-[11px] font-semibold">
                    <div class="flex flex-wrap items-center gap-1.5">
                        @foreach([
                            '' => 'Semua',
                            'unread' => 'Belum Dibaca',
                            'attachments' => 'Lampiran',
                            'starred' => 'Berbintang',
                        ] as $fKey => $fLabel)
                            <a href="{{ route('email-center.index', array_filter(['account' => $activeAccount->code, 'folder' => $folder, 'search' => $search, 'filter' => $fKey ?: null])) }}"
                               class="px-2.5 py-1 rounded-lg transition-colors {{ $activeFilter === $fKey ? 'bg-[#0284c7] text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                                {{ $fLabel }}
                            </a>
                        @endforeach
                    </div>
                    @if($canSendEmail && ($folderCounts['unread'] ?? 0) > 0)
                        <form action="{{ route('email-center.accounts.mark-all-read', $activeAccount->code) }}" method="POST" class="inline">
                            @csrf
                            <button type="submit" class="px-2 py-1 rounded-lg text-[11px] font-semibold text-[#0284c7] hover:bg-sky-50 dark:hover:bg-sky-950/40 transition-colors cursor-pointer" title="Tandai semua email masuk di akun ini sudah dibaca">
                                Tandai Semua Dibaca
                            </button>
                        </form>
                    @endif
                </div>

                <!-- Bulk Action Bar -->
                @if($canSendEmail && $messages->isNotEmpty())
                    <form id="emailBulkActionForm" action="{{ route('email-center.messages.bulk-action') }}" method="POST"
                          class="flex flex-wrap items-center justify-between gap-1.5 pt-1.5 border-t border-black/[0.05] dark:border-white/[0.06] text-[11px]">
                        @csrf
                        <label class="inline-flex items-center gap-1.5 font-semibold text-slate-600 dark:text-slate-300 cursor-pointer">
                            <input type="checkbox" @change="toggleSelectAll($event.target.checked)" :checked="allPageSelected()" class="rounded border-slate-300">
                            <span x-text="selectedIds.length > 0 ? selectedIds.length + ' dipilih' : 'Pilih Semua'">Pilih Semua</span>
                        </label>
                        <template x-for="id in selectedIds" :key="id">
                            <input type="hidden" name="message_ids[]" :value="id">
                        </template>
                        <div x-show="selectedIds.length > 0" class="flex items-center gap-1">
                            <button type="submit" name="action" value="mark_read" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer" title="Tandai Dibaca">Dibaca</button>
                            <button type="submit" name="action" value="mark_unread" class="px-2 py-1 rounded bg-slate-100 hover:bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer" title="Tandai Belum Dibaca">Belum</button>
                            <button type="submit" name="action" value="archive" class="px-2 py-1 rounded bg-sky-50 hover:bg-sky-100 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 font-semibold cursor-pointer">Arsip</button>
                            <button type="submit" name="action" value="trash" class="px-2 py-1 rounded bg-rose-50 hover:bg-rose-100 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 font-semibold cursor-pointer">Hapus</button>
                        </div>
                    </form>
                @endif
            </div>

            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-[680px] overflow-y-auto">
                @forelse($messages as $msg)
                    @php
                        $isSelected = $selectedMessage && $selectedMessage->id === $msg->id;
                        $recipientsPreview = collect($msg->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        $partyLabel = $msg->direction === 'INBOUND'
                            ? ($msg->from_name ?: $msg->from_address)
                            : ('Ke: ' . ($recipientsPreview ?: '-'));
                    @endphp
                    <div class="flex items-start gap-2.5 p-3.5 transition-colors {{ $isSelected ? 'bg-blue-50/80 dark:bg-sky-500/15 border-l-4 border-[#0284c7]' : 'hover:bg-slate-50 dark:hover:bg-white/[0.03]' }}">
                        <input type="checkbox"
                               value="{{ $msg->id }}"
                               x-model="selectedIds"
                               class="mt-1 rounded border-slate-300 shrink-0 cursor-pointer"
                               aria-label="Pilih email {{ $msg->subject }}">
                        <a href="{{ route('email-center.index', array_filter(['account' => $activeAccount->code, 'folder' => $folder, 'search' => $search, 'filter' => $activeFilter ?: null, 'message' => $msg->id])) }}"
                           class="flex-1 min-w-0 block">
                            <div class="flex items-start justify-between gap-2">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    @if(!$msg->is_read)
                                        <span class="w-2 h-2 rounded-full bg-[#0284c7] shrink-0"></span>
                                    @endif
                                    <span class="text-xs {{ !$msg->is_read ? 'font-bold text-slate-900 dark:text-white' : 'font-semibold text-slate-700 dark:text-slate-200' }} truncate">
                                        {{ $partyLabel }}
                                    </span>
                                </div>
                                <span class="text-[11px] text-slate-400 shrink-0 font-mono">
                                    {{ optional($msg->sent_at ?? $msg->received_at ?? $msg->created_at)->format('d M H:i') }}
                                </span>
                            </div>
                            <div class="text-xs {{ !$msg->is_read ? 'font-bold text-slate-900 dark:text-white' : 'font-medium text-slate-800 dark:text-slate-200' }} truncate mt-1">
                                {{ $msg->subject ?: '(Tanpa Subjek)' }}
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate mt-0.5">
                                {{ $msg->snippet ?: '-' }}
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5 mt-2">
                                <span class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase {{ $msg->status === 'DRAFT' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : ($msg->status === 'FAILED' ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300' : ($msg->status === 'QUEUED' ? 'bg-purple-500/15 text-purple-700 dark:text-purple-300' : ($msg->direction === 'INBOUND' ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300'))) }}">
                                    {{ $msg->status }}
                                </span>
                                @if($msg->linked_module)
                                    <span class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase bg-blue-500/10 text-blue-700 dark:text-blue-300">
                                        {{ $msg->linked_module }}
                                    </span>
                                @endif
                                @if($msg->is_starred)
                                    <i data-lucide="star" class="w-3 h-3 text-amber-500 fill-amber-500"></i>
                                @endif
                                @if($msg->is_flagged)
                                    <i data-lucide="flag" class="w-3 h-3 text-rose-500"></i>
                                @endif
                                @if($msg->attachments->isNotEmpty())
                                    <span class="inline-flex items-center gap-0.5 text-[11px] text-slate-400">
                                        <i data-lucide="paperclip" class="w-3 h-3"></i> {{ $msg->attachments->count() }}
                                    </span>
                                @endif
                            </div>
                        </a>
                    </div>
                @empty
                    <div class="p-8 text-center space-y-2">
                        <div class="w-10 h-10 rounded-full bg-slate-100 dark:bg-white/[0.06] text-slate-400 flex items-center justify-center mx-auto">
                            <i data-lucide="mail-open" class="w-5 h-5"></i>
                        </div>
                        <div class="text-xs font-semibold text-slate-700 dark:text-slate-300">Folder ini masih kosong</div>
                        <p class="text-[11px] text-slate-400">Gunakan tombol Tulis Email atau Sync IMAP untuk memuat korespondensi {{ $activeAccount->name }}.</p>
                    </div>
                @endforelse
            </div>

            @if($messages->hasPages())
                <div class="p-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    {{ $messages->links() }}
                </div>
            @endif
        </div>

        <!-- Pane 3: Message / Thread Reader & Gmail-Style Reply/Draft Engine -->
        <div class="lg:col-span-6 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 space-y-4">
            @if($selectedMessage)
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div class="space-y-1 min-w-0">
                        <h2 class="text-base font-bold text-slate-900 dark:text-white break-words">
                            {{ $selectedMessage->subject ?: '(Tanpa Subjek)' }}
                        </h2>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                            <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $selectedMessage->from_name ? "{$selectedMessage->from_name} <{$selectedMessage->from_address}>" : $selectedMessage->from_address }}</span>
                            <span>&bull;</span>
                            <span>Thread #{{ \Illuminate\Support\Str::limit($selectedMessage->thread_id, 12, '') }}</span>
                            @if($selectedMessage->linked_module)
                                <span class="font-semibold text-[#0284c7] dark:text-[#38bdf8]">
                                    &bull; Modul: {{ strtoupper($selectedMessage->linked_module) }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <!-- Message Action Toolbar (2 Quick Icons + Contextual Action Menu) -->
                    @if($canSendEmail)
                    <div class="flex items-center gap-1.5 shrink-0">
                        <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST" class="inline">
                            @csrf
                            <input type="hidden" name="action" value="toggle_star">
                            <button type="submit" title="Bintang" aria-label="Bintang"
                                    class="btn-apple-gray !h-9 !w-9 sm:!h-8 sm:!w-8 !p-0 flex items-center justify-center {{ $selectedMessage->is_starred ? '!text-amber-500 !bg-amber-500/10' : '' }}">
                                <i data-lucide="star" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            </button>
                        </form>
                        <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST" class="inline">
                            @csrf
                            <input type="hidden" name="action" value="archive">
                            <button type="submit" title="Arsipkan" aria-label="Arsipkan"
                                    class="btn-apple-gray !h-9 !w-9 sm:!h-8 sm:!w-8 !p-0 flex items-center justify-center {{ $selectedMessage->folder === 'archive' ? '!text-sky-600 !bg-sky-500/10' : '' }}">
                                <i data-lucide="archive" class="w-3.5 h-3.5" aria-hidden="true"></i>
                            </button>
                        </form>
                        <x-action-menu size="sm" :width="210" title="Aksi Pesan">
                            <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="action" value="toggle_flag">
                                <button type="submit" class="action-menu-item">
                                    <i data-lucide="flag" class="w-3.5 h-3.5 {{ $selectedMessage->is_flagged ? 'text-amber-500' : 'text-slate-400' }} shrink-0" aria-hidden="true"></i>
                                    <span>{{ $selectedMessage->is_flagged ? 'Hapus Tanda Penting' : 'Tandai Penting' }}</span>
                                </button>
                            </form>
                            <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="action" value="toggle_read">
                                <button type="submit" class="action-menu-item">
                                    <i data-lucide="mail" class="w-3.5 h-3.5 text-slate-400 shrink-0" aria-hidden="true"></i>
                                    <span>Tandai Belum Dibaca</span>
                                </button>
                            </form>
                            @if($selectedMessage->status === 'QUEUED')
                                <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST">
                                    @csrf
                                    <input type="hidden" name="action" value="cancel_scheduled">
                                    <button type="submit" class="action-menu-item text-amber-700 dark:text-amber-300">
                                        <i data-lucide="clock" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Batalkan Jadwal</span>
                                    </button>
                                </form>
                            @endif
                            <div class="action-menu-divider"></div>
                            <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST">
                                @csrf
                                <input type="hidden" name="action" value="{{ $selectedMessage->folder === 'trash' ? 'restore' : 'trash' }}">
                                <button type="submit" class="{{ $selectedMessage->folder === 'trash' ? 'action-menu-item' : 'action-menu-item-danger' }}">
                                    <i data-lucide="{{ $selectedMessage->folder === 'trash' ? 'rotate-ccw' : 'trash-2' }}" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>{{ $selectedMessage->folder === 'trash' ? 'Pulihkan dari Sampah' : 'Pindahkan ke Sampah' }}</span>
                                </button>
                            </form>
                        </x-action-menu>
                    </div>
                    @endif
                </div>

                <!-- Draft Editor Mode with WYSIWYG Rich Editor -->
                @if($selectedMessage->status === 'DRAFT' && $canSendEmail)
                    @php
                        $draftToStr = collect($selectedMessage->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        $draftCcStr = collect($selectedMessage->cc_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        $draftBccStr = collect($selectedMessage->bcc_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        $draftInitialHtml = $selectedMessage->body_html ?: nl2br(e((string) $selectedMessage->body_text));
                    @endphp
                    <form action="{{ route('email-center.drafts.update', $selectedMessage->id) }}" method="POST" enctype="multipart/form-data"
                          @submit="syncWysiwygToTextarea('draft')"
                          class="space-y-3 bg-amber-50/40 dark:bg-amber-950/10 border border-amber-200/70 dark:border-amber-800/30 rounded-xl p-4">
                        @csrf
                        @method('PUT')
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-amber-800 dark:text-amber-300">Mode Edit Draft Email (WYSIWYG)</span>
                            <span class="text-[11px] text-slate-500">Simpan perubahan atau langsung kirim</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2.5">
                            <div>
                                <label for="ec_draft_to" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kepada (To)</label>
                                <input id="ec_draft_to" type="text" name="to" value="{{ $draftToStr }}" class="input-apple !h-8 !text-xs w-full font-mono">
                            </div>
                            <div>
                                <label for="ec_draft_cc" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">CC</label>
                                <input id="ec_draft_cc" type="text" name="cc" value="{{ $draftCcStr }}" class="input-apple !h-8 !text-xs w-full font-mono">
                            </div>
                            <div>
                                <label for="ec_draft_bcc" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">BCC</label>
                                <input id="ec_draft_bcc" type="text" name="bcc" value="{{ $draftBccStr }}" class="input-apple !h-8 !text-xs w-full font-mono">
                            </div>
                        </div>
                        <div>
                            <label for="ec_draft_subject" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Subjek</label>
                            <input id="ec_draft_subject" type="text" name="subject" value="{{ $selectedMessage->subject }}" class="input-apple !h-8 !text-xs w-full">
                        </div>
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label for="wysiwyg_textarea_draft" class="text-[11px] font-semibold text-slate-600 dark:text-slate-300">Isi Email (Rich Text Editor)</label>
                                <button type="button" @click="toggleSourceMode('draft')" aria-label="Ubah mode editor HTML atau visual untuk draft" class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer" x-text="sourceModes.draft ? 'Mode Visual' : 'Edit HTML'"></button>
                            </div>
                            <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] overflow-hidden">
                                <div class="flex flex-wrap items-center gap-1 p-1.5 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.03] text-xs">
                                    @foreach([
                                        ['cmd' => 'bold', 'label' => 'B', 'title' => 'Tebal (Bold)', 'cls' => 'font-bold'],
                                        ['cmd' => 'italic', 'label' => 'I', 'title' => 'Miring (Italic)', 'cls' => 'italic'],
                                        ['cmd' => 'underline', 'label' => 'U', 'title' => 'Garis Bawah', 'cls' => 'underline'],
                                        ['cmd' => 'strikeThrough', 'label' => 'S', 'title' => 'Coret', 'cls' => 'line-through'],
                                        ['cmd' => 'insertUnorderedList', 'label' => '• List', 'title' => 'Bullet List', 'cls' => ''],
                                        ['cmd' => 'insertOrderedList', 'label' => '1. List', 'title' => 'Numbered List', 'cls' => ''],
                                        ['cmd' => 'formatBlock:blockquote', 'label' => 'Quote', 'title' => 'Kutipan', 'cls' => ''],
                                        ['cmd' => 'createLink', 'label' => 'Link', 'title' => 'Sisipkan Tautan', 'cls' => 'text-[#0284c7]'],
                                        ['cmd' => 'removeFormat', 'label' => 'Clear', 'title' => 'Hapus Format', 'cls' => 'text-slate-500'],
                                    ] as $tb)
                                        <button type="button"
                                                data-wysiwyg-cmd="{{ $tb['cmd'] }}"
                                                @click="execWysiwyg('draft', '{{ $tb['cmd'] }}')"
                                                title="{{ $tb['title'] }}"
                                                class="px-2 py-1 rounded hover:bg-black/[0.06] dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 cursor-pointer {{ $tb['cls'] }}">
                                            {{ $tb['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                                <div id="wysiwyg_editor_draft"
                                     x-show="!sourceModes.draft"
                                     contenteditable="true"
                                     @input="syncWysiwygToTextarea('draft')"
                                     @blur="syncWysiwygToTextarea('draft')"
                                     class="min-h-[150px] max-h-[300px] overflow-y-auto p-3 text-xs text-slate-800 dark:text-slate-100 focus:outline-none prose prose-sm max-w-none">{!! app(\App\Services\Email\HtmlSanitizerService::class)->sanitize($draftInitialHtml) !!}</div>
                                <textarea id="wysiwyg_textarea_draft"
                                          name="body_html"
                                          rows="6"
                                          x-show="sourceModes.draft"
                                          x-cloak
                                          aria-label="Isi Email Draft (HTML)"
                                          class="w-full p-3 text-xs font-mono bg-transparent text-slate-800 dark:text-slate-100 focus:outline-none">{{ $draftInitialHtml }}</textarea>
                            </div>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <input type="file" name="attachments[]" multiple aria-label="Lampiran Draft Email" class="text-[11px] text-slate-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-white dark:file:bg-white/10">
                                <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs cursor-pointer">Simpan Draft</button>
                                <button type="submit" name="send_now" value="1" class="btn-apple-filled !h-8 !px-3.5 !text-xs cursor-pointer">
                                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Draft Sekarang
                                </button>
                            </div>
                            <button type="submit" form="deleteDraftForm" class="btn-apple-gray !h-8 !px-3 !text-xs !text-rose-600 cursor-pointer">
                                Hapus Draft
                            </button>
                        </div>
                    </form>
                    <form id="deleteDraftForm" action="{{ route('email-center.drafts.destroy', $selectedMessage->id) }}" method="POST" class="hidden">
                        @csrf
                        @method('DELETE')
                    </form>
                @endif

                <!-- Conversation Thread -->
                <div class="space-y-3 max-h-[440px] overflow-y-auto pr-1">
                    @foreach($threadMessages as $tMsg)
                        @php
                            $tRecipients = collect($tMsg->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                            $tCc = collect($tMsg->cc_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        @endphp
                        <div x-data="{ showDetails: false }" class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 {{ $tMsg->direction === 'OUTBOUND' ? 'bg-blue-50/40 dark:bg-[#0A84FF]/[0.07]' : 'bg-slate-50/70 dark:bg-white/[0.03]' }}">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 mb-2 border-b border-black/[0.05] dark:border-white/[0.06] text-[11px]">
                                <div class="flex flex-wrap items-center gap-2 min-w-0">
                                    <span class="text-[11px] font-bold uppercase {{ $tMsg->direction === 'OUTBOUND' ? 'text-blue-700 dark:text-blue-400' : 'text-emerald-700 dark:text-emerald-400' }}">
                                        {{ $tMsg->direction }}
                                    </span>
                                    <strong class="text-slate-900 dark:text-white truncate">{{ $tMsg->from_name ?: $tMsg->from_address }}</strong>
                                    <span class="text-slate-400 truncate">&rarr; {{ $tRecipients ?: '-' }}</span>
                                    <button type="button" @click="showDetails = !showDetails" class="text-[#0284c7] hover:underline font-semibold cursor-pointer">
                                        Detail
                                    </button>
                                </div>
                                <span class="font-mono text-[11px] text-slate-400 shrink-0">
                                    {{ optional($tMsg->sent_at ?? $tMsg->received_at ?? $tMsg->created_at)->format('d M Y H:i') }}
                                </span>
                            </div>

                            <!-- Gmail-style Expandable Header Details -->
                            <div x-show="showDetails" x-cloak class="mb-2.5 p-2.5 rounded-lg bg-white/80 dark:bg-black/20 border border-black/[0.06] dark:border-white/[0.08] text-[11px] space-y-1 font-mono text-slate-600 dark:text-slate-300">
                                <div><strong>Dari:</strong> {{ $tMsg->from_name ? "{$tMsg->from_name} <{$tMsg->from_address}>" : $tMsg->from_address }}</div>
                                <div><strong>Kepada:</strong> {{ $tRecipients ?: '-' }}</div>
                                @if($tCc !== '')
                                    <div><strong>CC:</strong> {{ $tCc }}</div>
                                @endif
                                @if($tMsg->reply_to)
                                    <div><strong>Reply-To:</strong> {{ $tMsg->reply_to }}</div>
                                @endif
                                <div><strong>Message-ID:</strong> {{ $tMsg->message_id ?: '-' }}</div>
                            </div>

                            @if($tMsg->error_message)
                                <div class="mb-2 px-2.5 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40 text-[11px] text-rose-700 dark:text-rose-300">
                                    <strong>Catatan Pengiriman:</strong> {{ $tMsg->error_message }}
                                </div>
                            @endif

                            <div class="max-w-none text-xs text-slate-800 dark:text-slate-200 leading-relaxed break-words">
                                @if(!empty($tMsg->body_html))
                                    @php
                                        $sanitizedHtml = app(\App\Services\Email\EmailCenterService::class)->renderMessageHtmlForViewer($tMsg);
                                        $srcdoc = '<!DOCTYPE html><html><head><meta charset="UTF-8"><base target="_blank"><style>body{margin:0;padding:12px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:1.55;color:#1e293b;background:#ffffff;overflow-wrap:anywhere;}img{max-width:100%;height:auto;}table{max-width:100%;}a{color:#0284c7;}</style></head><body>' . $sanitizedHtml . '</body></html>';
                                        $printPayload = json_encode([
                                            'subject' => (string) ($tMsg->subject ?: '(Tanpa Subjek)'),
                                            'from' => (string) ($tMsg->from_name ? "{$tMsg->from_name} <{$tMsg->from_address}>" : $tMsg->from_address),
                                            'to' => (string) ($tRecipients ?: '-'),
                                            'date' => (string) optional($tMsg->sent_at ?? $tMsg->received_at ?? $tMsg->created_at)->format('d M Y H:i'),
                                            'html' => $sanitizedHtml !== '' ? $sanitizedHtml : nl2br(e((string) ($tMsg->body_text ?: '-'))),
                                        ], JSON_UNESCAPED_UNICODE);
                                    @endphp
                                    <div class="flex justify-end mb-1.5">
                                        <button type="button"
                                                data-print-email="{{ htmlspecialchars((string) $printPayload, ENT_QUOTES, 'UTF-8') }}"
                                                onclick="window.__printEmailMessage && window.__printEmailMessage(this)"
                                                class="inline-flex items-center gap-1 px-2 py-0.5 rounded bg-white dark:bg-white/10 border border-black/[0.08] dark:border-white/10 text-[11px] font-semibold text-slate-600 dark:text-slate-300 hover:text-[#0284c7] cursor-pointer">
                                            <i data-lucide="printer" class="w-3 h-3"></i>
                                            <span>Cetak</span>
                                        </button>
                                    </div>
                                    <iframe
                                        sandbox="allow-popups allow-popups-to-escape-sandbox"
                                        referrerpolicy="no-referrer"
                                        loading="lazy"
                                        title="Konten Email"
                                        class="w-full min-h-[240px] h-72 rounded-xl border border-black/[0.08] dark:border-white/[0.1] bg-white dark:bg-[#1C1C1E]"
                                        srcdoc="{{ $srcdoc }}"></iframe>
                                @else
                                    <div class="whitespace-pre-wrap">{{ $tMsg->body_text ?: '-' }}</div>
                                @endif
                            </div>

                            @if($tMsg->attachments->isNotEmpty())
                                <div class="mt-3 pt-2 border-t border-black/[0.05] dark:border-white/[0.06] flex flex-wrap gap-2">
                                    @foreach($tMsg->attachments as $att)
                                        <div class="inline-flex items-center rounded-lg bg-white dark:bg-white/[0.06] border border-black/[0.08] dark:border-white/[0.1] text-[11px] overflow-hidden">
                                            <a href="{{ route('email-center.attachments.download', $att->id) }}"
                                               class="inline-flex items-center gap-1.5 px-2.5 py-1 font-medium text-slate-700 dark:text-slate-200 hover:text-[#0284c7] dark:hover:text-[#38bdf8]">
                                                <i data-lucide="paperclip" class="w-3 h-3 text-[#0284c7] dark:text-[#38bdf8]"></i>
                                                <span class="truncate max-w-[160px]">{{ $att->filename }}</span>
                                                <span class="text-[11px] text-slate-400">({{ number_format(($att->size_bytes ?? 0) / 1024, 1) }} KB)</span>
                                            </a>
                                            <button type="button"
                                                    @click="openAttachmentPreview('{{ route('email-center.attachments.preview', $att->id) }}', {{ \Illuminate\Support\Js::from($att->filename) }})"
                                                    title="Pratinjau lampiran (Word, Excel, PDF, Gambar, Teks)"
                                                    class="px-2.5 py-1 border-l border-black/[0.06] dark:border-white/[0.08] bg-sky-50/70 dark:bg-sky-950/40 text-[#0284c7] dark:text-[#38bdf8] font-semibold hover:underline cursor-pointer">
                                                Preview
                                            </button>
                                        </div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Gmail-Style Quick Action Strip & Inline WYSIWYG Reply / Reply-All / Forward Composer -->
                @if($selectedMessage->status !== 'DRAFT' && $canSendEmail)
                    <form action="{{ route('email-center.messages.reply', $selectedMessage->id) }}"
                          method="POST"
                          enctype="multipart/form-data"
                          @submit="if (!prepareReplyBeforeSubmit()) $event.preventDefault()"
                          class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
                        @csrf
                        <input type="hidden" name="mode" x-model="replyMode">

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button type="button" @click="setReplyMode('reply')"
                                        :class="replyMode === 'reply' ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-slate-50 dark:bg-white/[0.05] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/10'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer">
                                    <i data-lucide="reply" class="w-3.5 h-3.5"></i>
                                    <span>Balas</span>
                                </button>
                                <button type="button" @click="setReplyMode('reply_all')"
                                        :class="replyMode === 'reply_all' ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-slate-50 dark:bg-white/[0.05] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/10'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer">
                                    <i data-lucide="reply-all" class="w-3.5 h-3.5"></i>
                                    <span>Balas Semua</span>
                                </button>
                                <button type="button" @click="setReplyMode('forward')"
                                        :class="replyMode === 'forward' ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-slate-50 dark:bg-white/[0.05] text-slate-700 dark:text-slate-200 border-black/10 dark:border-white/10'"
                                        class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-lg border text-xs font-semibold transition-colors cursor-pointer">
                                    <i data-lucide="forward" class="w-3.5 h-3.5"></i>
                                    <span>Teruskan</span>
                                </button>
                            </div>
                            <button type="button" @click="showReplyRecipients = !showReplyRecipients" class="text-[11px] text-[#0284c7] dark:text-[#38bdf8] hover:underline font-semibold cursor-pointer">
                                Edit Penerima / CC / BCC / Subjek
                            </button>
                        </div>

                        <div x-show="replyMode === 'forward' || showReplyRecipients" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" name="to" aria-label="Kepada (Penerima Balasan atau Teruskan)" placeholder="Kepada (pisah koma untuk Forward / custom)..." class="input-apple !h-8 !text-xs w-full font-mono">
                            <input type="text" name="cc" aria-label="CC Balasan" placeholder="CC opsional..." class="input-apple !h-8 !text-xs w-full font-mono">
                            <input type="text" name="bcc" aria-label="BCC Balasan" placeholder="BCC opsional..." class="input-apple !h-8 !text-xs w-full font-mono">
                            <input type="text" name="subject" aria-label="Subjek Kustom Balasan" placeholder="Subjek kustom (opsional)..." class="input-apple !h-8 !text-xs w-full">
                        </div>

                        <div x-show="replyMode === 'forward'" class="flex items-center justify-between text-[11px]">
                            <label class="inline-flex items-center gap-1.5 text-slate-600 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" name="forward_attachments" value="1" checked class="rounded border-slate-300">
                                <span>Sertakan lampiran sebelumnya</span>
                            </label>
                        </div>

                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] overflow-hidden">
                            <div class="flex flex-wrap items-center justify-between gap-1 p-1.5 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.03] text-xs">
                                <div class="flex flex-wrap items-center gap-1">
                                    @foreach([
                                        ['cmd' => 'bold', 'label' => 'B', 'title' => 'Tebal', 'cls' => 'font-bold'],
                                        ['cmd' => 'italic', 'label' => 'I', 'title' => 'Miring', 'cls' => 'italic'],
                                        ['cmd' => 'underline', 'label' => 'U', 'title' => 'Garis Bawah', 'cls' => 'underline'],
                                        ['cmd' => 'insertUnorderedList', 'label' => '• List', 'title' => 'Bullet List', 'cls' => ''],
                                        ['cmd' => 'insertOrderedList', 'label' => '1. List', 'title' => 'Numbered List', 'cls' => ''],
                                        ['cmd' => 'createLink', 'label' => 'Link', 'title' => 'Sisipkan Link', 'cls' => 'text-[#0284c7]'],
                                        ['cmd' => 'removeFormat', 'label' => 'Clear', 'title' => 'Hapus Format', 'cls' => 'text-slate-500'],
                                    ] as $tb)
                                        <button type="button"
                                                data-wysiwyg-cmd="{{ $tb['cmd'] }}"
                                                @click="execWysiwyg('reply', '{{ $tb['cmd'] }}')"
                                                title="{{ $tb['title'] }}"
                                                class="px-2 py-1 rounded hover:bg-black/[0.06] dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 cursor-pointer {{ $tb['cls'] }}">
                                            {{ $tb['label'] }}
                                        </button>
                                    @endforeach
                                </div>
                                <button type="button" @click="toggleSourceMode('reply')" aria-label="Ubah mode editor HTML atau visual untuk balasan" class="text-[11px] font-semibold text-[#0284c7] px-2 hover:underline cursor-pointer" x-text="sourceModes.reply ? 'Visual' : 'HTML'"></button>
                            </div>
                            <div id="wysiwyg_editor_reply"
                                 x-show="!sourceModes.reply"
                                 contenteditable="true"
                                 @input="syncWysiwygToTextarea('reply')"
                                 @blur="syncWysiwygToTextarea('reply')"
                                 data-placeholder="Tulis balasan Anda di sini (otomatis menjaga RFC 5322 In-Reply-To &amp; References)..."
                                 class="min-h-[110px] max-h-[260px] overflow-y-auto p-3 text-xs text-slate-800 dark:text-slate-100 focus:outline-none"></div>
                            <textarea id="wysiwyg_textarea_reply"
                                      name="body_html"
                                      rows="4"
                                      x-show="sourceModes.reply"
                                      x-cloak
                                      aria-label="Isi Balasan Email (HTML)"
                                      placeholder="Tulis balasan Anda di sini (otomatis menjaga RFC 5322 In-Reply-To & References)..."
                                      class="w-full p-3 text-xs font-mono bg-transparent text-slate-800 dark:text-slate-100 focus:outline-none"></textarea>
                        </div>

                        <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] px-3 py-2 text-[11px] space-y-2">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <label class="inline-flex items-center gap-2 font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input type="hidden" name="append_signature" value="0">
                                    <input type="checkbox" name="append_signature" value="1" checked class="rounded border-slate-300 text-[#0284c7]">
                                    <span>Sertakan Signature Email ({{ $activeAccount->display_name ?: $activeAccount->name }})</span>
                                </label>
                                <button type="button" @click="showReplySignature = !showReplySignature" class="text-[#0284c7] dark:text-[#38bdf8] hover:underline font-semibold cursor-pointer">
                                    <span x-text="showReplySignature ? 'Sembunyikan Signature' : 'Edit / Tambah Gambar Signature'"></span>
                                </button>
                            </div>
                            <div x-show="showReplySignature" x-cloak class="space-y-2">
                                <textarea name="signature_html" x-model="replySignature" rows="3" placeholder="Signature balasan email (HTML / Teks)..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                                <div class="flex flex-wrap items-center gap-2">
                                    <label class="text-[11px] font-semibold text-slate-600 dark:text-slate-300 shrink-0">Gambar Signature (opsional):</label>
                                    <input type="file" name="signature_image" accept="image/png,image/jpeg,image/webp,image/gif" class="text-[11px] text-slate-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                                </div>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <input type="file" name="attachments[]" multiple aria-label="Lampiran Balasan Email" class="text-[11px] text-slate-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                            <button type="submit" class="btn-apple-filled !h-8 !px-4 !text-xs cursor-pointer">
                                <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Balasan
                            </button>
                        </div>
                    </form>
                @endif
            @else
                <div class="py-16 text-center space-y-2">
                    <div class="w-12 h-12 rounded-2xl bg-slate-100 dark:bg-white/[0.06] text-slate-400 flex items-center justify-center mx-auto">
                        <i data-lucide="mail" class="w-6 h-6"></i>
                    </div>
                    <h3 class="text-sm font-bold text-slate-800 dark:text-white">Pilih Email atau Tulis Pesan Baru</h3>
                    <p class="text-xs text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                        Setiap akun email divisi ({{ $accounts->pluck('code')->map(fn($c) => strtoupper($c))->implode(', ') }}) terisolasi dengan thread, template, dan lampiran masing-masing.
                    </p>
                    @if($canSendEmail)
                    <button type="button" @click="openCompose()" class="btn-apple-filled !mt-2 !text-xs cursor-pointer">
                        <i data-lucide="pen-square" class="w-3.5 h-3.5"></i> Tulis Email Baru
                    </button>
                    @endif
                </div>
            @endif
        </div>
    </div>

    <!-- Compose Email Modal (Max-Large Centered Gmail/Webmail Rich-Text Composer + Live Preview) -->
    @if($canSendEmail)
    <div x-show="showComposeModal" x-cloak @keydown.escape.window="showComposeModal = false" class="fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="compose-modal-title">
        <div class="fixed inset-0 bg-black/60" @click="showComposeModal = false"></div>
        <div class="relative z-10 w-full app-modal-dialog-xl max-h-[92vh] rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 sm:p-8 overflow-y-auto flex flex-col gap-5 pb-24 sm:pb-8 shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
            <div class="flex flex-wrap items-center justify-between gap-3 pb-4 border-b border-black/[0.08] dark:border-white/[0.08]">
                <div class="flex items-center gap-3">
                    <div class="w-10 h-10 rounded-2xl bg-[#0284c7]/15 text-[#0284c7] dark:text-[#38bdf8] flex items-center justify-center shrink-0">
                        <i data-lucide="mail-plus" class="w-5 h-5"></i>
                    </div>
                    <div>
                        <h3 id="compose-modal-title" class="text-base font-bold text-slate-900 dark:text-white">Tulis Email Baru (Gmail-Style Rich Editor)</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Edit isi pesan layaknya Gmail/Webmail (Bold, Italic, List, Link), To/CC/BCC Multi-Penerima, Drag &amp; Drop Lampiran, dan Live Preview</p>
                    </div>
                </div>
                <button type="button" @click="showComposeModal = false" class="btn-apple-gray !h-9 !px-3.5 cursor-pointer" aria-label="Tutup Komposer Email">
                    <i data-lucide="x" class="w-4 h-4"></i>
                    <span>Tutup</span>
                </button>
            </div>

            <form action="{{ route('email-center.send') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 xl:grid-cols-12 gap-6 flex-1" @submit="prepareComposeBeforeSubmit()">
                @csrf
                <input type="hidden" name="linked_module" x-model="compose.linked_module">
                <input type="hidden" name="linkable_type" x-model="compose.linkable_type">
                <input type="hidden" name="linkable_id" x-model="compose.linkable_id">
                <input type="hidden" name="to" :value="compose.to">
                <input type="hidden" name="cc" :value="compose.cc">
                <input type="hidden" name="bcc" :value="compose.bcc">

                <!-- Kolom Kiri: Form Editor -->
                <div class="xl:col-span-7 space-y-3.5">
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="ec_compose_account_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Akun Pengirim (From)</label>
                            <select id="ec_compose_account_id" name="account_id" x-model="compose.account_id" @change="applyAccountDefaults()" class="input-apple !h-9 !text-xs w-full" required>
                                @foreach($accounts as $acc)
                                    <option value="{{ $acc->id }}" {{ !$acc->is_active ? 'disabled' : '' }}>
                                        {{ $acc->name }} ({{ $acc->email_address }}){{ !$acc->is_active ? ' — [Nonaktif]' : '' }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="ec_compose_template_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Gunakan Template (Opsional)</label>
                            <select id="ec_compose_template_id" name="template_id" x-model="compose.template_id" @change="applyTemplate()" class="input-apple !h-9 !text-xs w-full">
                                <option value="">-- Tanpa Template / Manual --</option>
                                @foreach($templates as $tpl)
                                    <option value="{{ $tpl->id }}">[{{ strtoupper($tpl->division ?: $tpl->category) }}] {{ $tpl->name }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- To Multi-Chips -->
                    <div>
                        <label for="ec_compose_to_input" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kepada (To) *</label>
                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-1.5">
                            <div class="flex flex-wrap gap-1.5" x-show="toChips.length > 0">
                                <template x-for="(email, idx) in toChips" :key="email">
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-mono bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 border border-emerald-200/70">
                                        <span x-text="email"></span>
                                        <button type="button" @click="removeRecipientChip('to', idx)" aria-label="Hapus penerima To" class="hover:text-rose-600 font-bold leading-none cursor-pointer">&times;</button>
                                    </span>
                                </template>
                            </div>
                            <div class="flex items-center gap-2">
                                <input id="ec_compose_to_input"
                                       type="text"
                                       x-model="toInput"
                                       @keydown.enter.prevent="addRecipientFromInput('to')"
                                       @keydown.,.prevent="addRecipientFromInput('to')"
                                       @keydown.;.prevent="addRecipientFromInput('to')"
                                       @blur="addRecipientFromInput('to')"
                                       placeholder="Ketik alamat email penerima lalu Enter / koma..."
                                       class="flex-1 min-w-0 bg-transparent text-xs font-mono text-black dark:text-white placeholder:text-slate-400 focus:outline-none px-1 py-0.5">
                                <button type="button" @click="addRecipientFromInput('to')" class="btn-apple-gray !h-7 !px-2.5 !text-[11px] shrink-0 cursor-pointer">+ To</button>
                            </div>
                        </div>
                    </div>

                    <!-- CC & BCC Multi-Chips -->
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label for="ec_compose_cc_input" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">CC (Multi-CC)</label>
                            <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-1.5">
                                <div class="flex flex-wrap gap-1.5" x-show="ccChips.length > 0">
                                    <template x-for="(email, idx) in ccChips" :key="email">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-mono bg-[#0284c7]/10 text-[#0284c7] dark:text-[#38bdf8] border border-[#0284c7]/25">
                                            <span x-text="email"></span>
                                            <button type="button" @click="removeRecipientChip('cc', idx)" aria-label="Hapus penerima CC" class="hover:text-rose-600 font-bold leading-none cursor-pointer">&times;</button>
                                        </span>
                                    </template>
                                </div>
                                <div class="flex items-center gap-2">
                                    <input id="ec_compose_cc_input"
                                           type="text"
                                           x-model="ccInput"
                                           @keydown.enter.prevent="addRecipientFromInput('cc')"
                                           @keydown.,.prevent="addRecipientFromInput('cc')"
                                           @keydown.;.prevent="addRecipientFromInput('cc')"
                                           @blur="addRecipientFromInput('cc')"
                                           placeholder="Email CC (Enter / koma)..."
                                           class="flex-1 min-w-0 bg-transparent text-xs font-mono text-black dark:text-white placeholder:text-slate-400 focus:outline-none px-1 py-0.5">
                                    <button type="button" @click="addRecipientFromInput('cc')" class="btn-apple-gray !h-7 !px-2 !text-[11px] shrink-0 cursor-pointer">+ CC</button>
                                </div>
                            </div>
                        </div>
                        <div>
                            <label for="ec_compose_bcc_input" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">BCC (Opsional)</label>
                            <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] p-2 space-y-1.5">
                                <div class="flex flex-wrap gap-1.5" x-show="bccChips.length > 0">
                                    <template x-for="(email, idx) in bccChips" :key="email">
                                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-mono bg-slate-100 text-slate-700 dark:bg-white/10 dark:text-slate-200 border border-slate-200/70">
                                            <span x-text="email"></span>
                                            <button type="button" @click="removeRecipientChip('bcc', idx)" aria-label="Hapus penerima BCC" class="hover:text-rose-600 font-bold leading-none cursor-pointer">&times;</button>
                                        </span>
                                    </template>
                                </div>
                                <div class="flex items-center gap-2">
                                    <input id="ec_compose_bcc_input"
                                           type="text"
                                           x-model="bccInput"
                                           @keydown.enter.prevent="addRecipientFromInput('bcc')"
                                           @keydown.,.prevent="addRecipientFromInput('bcc')"
                                           @keydown.;.prevent="addRecipientFromInput('bcc')"
                                           @blur="addRecipientFromInput('bcc')"
                                           placeholder="Email BCC (Enter / koma)..."
                                           class="flex-1 min-w-0 bg-transparent text-xs font-mono text-black dark:text-white placeholder:text-slate-400 focus:outline-none px-1 py-0.5">
                                    <button type="button" @click="addRecipientFromInput('bcc')" class="btn-apple-gray !h-7 !px-2 !text-[11px] shrink-0 cursor-pointer">+ BCC</button>
                                </div>
                            </div>
                        </div>
                    </div>
                    <p x-show="recipientError" x-text="recipientError" class="text-[11px] text-rose-600 dark:text-rose-400 font-medium"></p>

                    <div>
                        <label for="ec_compose_subject" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Subjek Email</label>
                        <input id="ec_compose_subject" type="text" name="subject" x-model="compose.subject" placeholder="Masukkan subjek email..." class="input-apple !h-9 !text-xs w-full">
                    </div>

                    <!-- Toggle Header/Footer Formal Kop Surat -->
                    <div class="flex flex-wrap items-center justify-between gap-2 text-[11px]">
                        <button type="button" @click="showHeaderFooter = !showHeaderFooter" aria-label="Tampilkan atau sembunyikan kop header dan footer resmi" class="font-semibold text-[#0284c7] hover:underline cursor-pointer">
                            <span x-text="showHeaderFooter ? '− Sembunyikan Kop Header & Footer Resmi' : '+ Edit Kop Header & Footer Resmi (Opsional)'"></span>
                        </button>
                        <button type="button" @click="toggleSourceMode('compose')" aria-label="Ubah mode editor HTML atau visual" class="font-semibold text-slate-500 hover:text-[#0284c7] cursor-pointer" x-text="sourceModes.compose ? 'Mode Visual (WYSIWYG)' : 'Mode Edit HTML'"></button>
                    </div>

                    <div x-show="showHeaderFooter" x-cloak class="grid grid-cols-1 sm:grid-cols-2 gap-3 p-3 rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08]">
                        <div>
                            <label for="ec_compose_email_header" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Header Email (Kop Atas)</label>
                            <textarea id="ec_compose_email_header" name="email_header" x-model="compose.email_header" rows="2" placeholder="Kop / banner pembuka..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                        </div>
                        <div>
                            <label for="ec_compose_email_footer" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Footer Email (Signature)</label>
                            <textarea id="ec_compose_email_footer" name="email_footer" x-model="compose.email_footer" rows="2" placeholder="Tanda tangan & kontak..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                        </div>
                    </div>

                    <!-- Gmail-Style Rich Text WYSIWYG Editor -->
                    <div>
                        <label for="wysiwyg_textarea_compose" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Body Email (Rich Text Editor)</label>
                        <div class="rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] overflow-hidden">
                            <div class="flex flex-wrap items-center gap-1 p-2 border-b border-black/[0.06] dark:border-white/[0.08] bg-slate-50 dark:bg-white/[0.03] text-xs">
                                @foreach([
                                    ['cmd' => 'bold', 'label' => 'B', 'title' => 'Tebal (Ctrl+B)', 'cls' => 'font-bold'],
                                    ['cmd' => 'italic', 'label' => 'I', 'title' => 'Miring (Ctrl+I)', 'cls' => 'italic'],
                                    ['cmd' => 'underline', 'label' => 'U', 'title' => 'Garis Bawah (Ctrl+U)', 'cls' => 'underline'],
                                    ['cmd' => 'strikeThrough', 'label' => 'S', 'title' => 'Coret', 'cls' => 'line-through'],
                                    ['cmd' => 'insertUnorderedList', 'label' => '• List', 'title' => 'Bullet List', 'cls' => ''],
                                    ['cmd' => 'insertOrderedList', 'label' => '1. List', 'title' => 'Numbered List', 'cls' => ''],
                                    ['cmd' => 'justifyLeft', 'label' => 'Kiri', 'title' => 'Rata Kiri', 'cls' => ''],
                                    ['cmd' => 'justifyCenter', 'label' => 'Tengah', 'title' => 'Rata Tengah', 'cls' => ''],
                                    ['cmd' => 'formatBlock:blockquote', 'label' => 'Quote', 'title' => 'Kutipan', 'cls' => ''],
                                    ['cmd' => 'createLink', 'label' => 'Link', 'title' => 'Sisipkan Tautan', 'cls' => 'text-[#0284c7]'],
                                    ['cmd' => 'removeFormat', 'label' => 'Clear', 'title' => 'Hapus Format', 'cls' => 'text-slate-500'],
                                ] as $tb)
                                    <button type="button"
                                            data-wysiwyg-cmd="{{ $tb['cmd'] }}"
                                            @click="execWysiwyg('compose', '{{ $tb['cmd'] }}')"
                                            title="{{ $tb['title'] }}"
                                            class="px-2 py-1 rounded hover:bg-black/[0.06] dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 cursor-pointer {{ $tb['cls'] }}">
                                        {{ $tb['label'] }}
                                    </button>
                                @endforeach
                            </div>
                            <div id="wysiwyg_editor_compose"
                                 x-show="!sourceModes.compose"
                                 contenteditable="true"
                                 @input="syncWysiwygToTextarea('compose')"
                                 @blur="syncWysiwygToTextarea('compose')"
                                 class="min-h-[210px] max-h-[380px] overflow-y-auto p-3.5 text-xs text-slate-800 dark:text-slate-100 leading-relaxed focus:outline-none"></div>
                            <textarea id="wysiwyg_textarea_compose"
                                      name="body_html"
                                      x-model="compose.body_html"
                                      @input="syncTextareaToWysiwyg('compose')"
                                      rows="9"
                                      x-show="sourceModes.compose"
                                      x-cloak
                                      aria-label="Body Email (HTML)"
                                      placeholder="Tulis isi email..."
                                      class="w-full p-3 text-xs font-mono bg-transparent text-slate-800 dark:text-slate-100 focus:outline-none"></textarea>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-start pt-1">
                        <div @dragover.prevent="draggingFiles = true"
                             @dragleave.prevent="draggingFiles = false"
                             @drop.prevent="handleDropFiles($event)"
                             :class="draggingFiles ? 'border-[#0284c7] bg-sky-50/70 dark:bg-sky-950/30' : 'border-black/10 dark:border-white/10'"
                             class="rounded-xl border border-dashed p-3 space-y-2 transition-colors">
                            <label for="ec_compose_attachments" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">Tarik &amp; Lepas atau Pilih Lampiran (maks 20MB/file)</label>
                            <input type="file" id="ec_compose_attachments" name="attachments[]" multiple @change="onAttachmentChange($event)"
                                   class="text-[11px] text-slate-500 w-full file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                            <div class="flex flex-wrap gap-1.5" x-show="attachmentNames.length > 0">
                                <template x-for="(att, idx) in attachmentNames" :key="att.name + idx">
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-mono bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200/70">
                                        <span x-text="att.name + ' (' + att.kb + ' KB)'"></span>
                                        <button type="button" @click="removeAttachment(idx)" aria-label="Hapus lampiran" class="hover:text-rose-600 font-bold cursor-pointer">&times;</button>
                                    </span>
                                </template>
                            </div>
                        </div>
                        <div class="space-y-2.5">
                            <div>
                                <label for="ec_compose_scheduled_at" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jadwalkan Pengiriman (Opsional)</label>
                                <input id="ec_compose_scheduled_at" type="datetime-local" name="scheduled_at" x-model="compose.scheduled_at" class="input-apple !h-9 !text-xs w-full">
                            </div>
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-200 font-medium cursor-pointer">
                                <input type="hidden" name="append_signature" value="0">
                                <input type="checkbox" name="append_signature" value="1" x-model="compose.append_signature" class="rounded border-slate-300 text-[#0284c7]">
                                <span>Sertakan Signature Email (Teks &amp; Gambar)</span>
                            </label>
                            <div>
                                <label for="ec_compose_signature_image" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Upload Gambar Signature (Opsional, PNG/JPG/WEBP)</label>
                                <input id="ec_compose_signature_image" type="file" name="signature_image" accept="image/png,image/jpeg,image/webp,image/gif" @change="onComposeSigImageChange($event)"
                                       class="w-full text-[11px] text-slate-500 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" @click="showComposeModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs cursor-pointer">Batal</button>
                        <button type="submit" name="is_draft" value="1" class="btn-apple-gray !h-9 !px-4 !text-xs cursor-pointer">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Draft
                        </button>
                        <button type="submit" class="btn-apple-filled !h-9 !px-5 !text-xs cursor-pointer">
                            <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Email
                        </button>
                    </div>
                </div>

                <!-- Kolom Kanan: Pratinjau Real-Time Rich HTML Email -->
                <div class="xl:col-span-5">
                    <div class="sticky top-0 rounded-2xl border border-black/10 dark:border-white/10 bg-[#F8FAFC] dark:bg-[#141416] overflow-hidden">
                        <div class="px-4 py-3 bg-white dark:bg-[#1C1C1E] border-b border-black/10 dark:border-white/10 flex items-center justify-between">
                            <span class="text-xs font-bold text-slate-800 dark:text-white flex items-center gap-1.5">
                                <i data-lucide="eye" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                                <span>Pratinjau Email Asli</span>
                            </span>
                            <span class="text-[11px] font-mono text-slate-400">Rich HTML Preview</span>
                        </div>
                        <div class="p-4 space-y-1.5 text-xs border-b border-black/5 dark:border-white/5 bg-white/70 dark:bg-white/[0.02]">
                            <div class="flex gap-2"><span class="w-16 text-slate-400 shrink-0">From:</span><span class="font-mono font-semibold truncate" x-text="activeAccountLabel()"></span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-400 shrink-0">To:</span><span class="font-mono font-semibold text-[#0284c7] break-all" x-text="compose.to || '-'"></span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-400 shrink-0">CC:</span><span class="font-mono text-slate-600 dark:text-slate-300 break-all" x-text="compose.cc || '-'"></span></div>
                            <div class="flex gap-2" x-show="compose.bcc"><span class="w-16 text-slate-400 shrink-0">BCC:</span><span class="font-mono text-slate-600 dark:text-slate-300 break-all" x-text="compose.bcc"></span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-400 shrink-0">Subjek:</span><span class="font-bold text-slate-900 dark:text-white break-words" x-text="compose.subject || '(Tanpa Subjek)'"></span></div>
                            <div class="flex gap-2"><span class="w-16 text-slate-400 shrink-0">Lampiran:</span><span class="font-mono text-emerald-700 dark:text-emerald-300 break-words" x-text="attachmentNames.length ? attachmentNames.map(a => a.name).join(', ') : 'Tidak ada lampiran'"></span></div>
                        </div>
                        <div class="p-4">
                            <iframe sandbox="" title="Pratinjau Rich HTML Email" class="w-full h-[360px] rounded-xl bg-white border border-black/10 dark:border-white/10" :srcdoc="composePreviewSrcdoc()"></iframe>
                        </div>
                    </div>
                </div>
            </form>
        </div>
    </div>
    @endif

    <!-- Modal Preview Lampiran Email (Word, Excel, PDF, Gambar, Teks) -->
    <div x-show="previewAtt.open"
         x-cloak
         role="dialog"
         aria-modal="true"
         aria-label="Pratinjau Lampiran Email"
         @keydown.escape.window="if (previewAtt.open) previewAtt.open = false"
         class="fixed inset-0 z-[220] flex items-center justify-center p-3 sm:p-6">
        <div @click="previewAtt.open = false" class="fixed inset-0 bg-black/65"></div>
        <div class="relative z-10 w-full max-w-4xl max-h-[90vh] flex flex-col rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl overflow-hidden">
            <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
                <div class="min-w-0">
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white truncate" x-text="previewAtt.filename || 'Pratinjau Lampiran'"></h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 font-mono" x-text="(previewAtt.mime_type || '-') + (previewAtt.size_kb ? ' · ' + previewAtt.size_kb + ' KB' : '')"></p>
                </div>
                <div class="flex items-center gap-2 shrink-0">
                    <a x-show="previewAtt.kind === 'pdf' || previewAtt.kind === 'image'" :href="previewAtt.inline_url" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-8 !px-3 !text-xs">
                        Tab Baru
                    </a>
                    <a :href="previewAtt.download_url" class="btn-apple-tinted !h-8 !px-3 !text-xs">
                        Unduh Asli
                    </a>
                    <button type="button" @click="previewAtt.open = false" class="btn-apple-gray !h-8 !px-3 !text-xs cursor-pointer">Tutup</button>
                </div>
            </div>
            <div class="flex-1 min-h-[380px] max-h-[75vh] overflow-auto bg-slate-50 dark:bg-[#141416] p-4 flex items-center justify-center">
                <template x-if="previewAtt.loading">
                    <div class="text-xs text-slate-500 dark:text-slate-400">Memuat pratinjau dokumen...</div>
                </template>
                <template x-if="!previewAtt.loading && previewAtt.error">
                    <div class="text-xs text-rose-600 dark:text-rose-400" x-text="previewAtt.error"></div>
                </template>
                <template x-if="!previewAtt.loading && !previewAtt.error && previewAtt.kind === 'image'">
                    <img :src="previewAtt.inline_url" :alt="previewAtt.filename" class="max-w-full max-h-[68vh] rounded-xl border border-black/10 dark:border-white/10 shadow-sm object-contain">
                </template>
                <template x-if="!previewAtt.loading && !previewAtt.error && previewAtt.kind === 'pdf'">
                    <iframe :src="previewAtt.inline_url" title="Pratinjau PDF" class="w-full h-[68vh] rounded-xl border border-black/10 bg-white"></iframe>
                </template>
                <template x-if="!previewAtt.loading && !previewAtt.error && previewAtt.kind === 'html'">
                    <iframe sandbox="" :srcdoc="previewAtt.srcdoc" title="Pratinjau Dokumen" class="w-full h-[68vh] rounded-xl border border-black/10 bg-white"></iframe>
                </template>
                <template x-if="!previewAtt.loading && !previewAtt.error && previewAtt.kind === 'unsupported'">
                    <div class="text-center space-y-2 py-10">
                        <p class="text-xs text-slate-600 dark:text-slate-300">Pratinjau langsung belum tersedia untuk tipe berkas ini.</p>
                        <a :href="previewAtt.download_url" class="btn-apple-filled !h-9 !px-4 !text-xs">Unduh Berkas</a>
                    </div>
                </template>
            </div>
        </div>
    </div>
</div>

<script>
window.__emailTemplates = {{ \Illuminate\Support\Js::from($templates->keyBy('id')->map(fn ($t) => [
    'id' => $t->id,
    'subject' => $t->subject,
    'body' => $t->body,
])) }};
window.__emailAccountsMeta = {{ \Illuminate\Support\Js::from($accounts->keyBy('id')->map(fn ($a) => [
    'id' => $a->id,
    'code' => $a->code,
    'name' => $a->name,
    'email' => $a->email_address,
    'signature_html' => app(\App\Services\Email\EmailCenterService::class)->buildDefaultSignatureHtml($a),
    'signature_text' => $a->signature_html ? trim(html_entity_decode(strip_tags(preg_replace('/<br\s*\/?>/i', "\n", $a->signature_html)))) : '',
])) }};
window.__emailPrefill = {{ \Illuminate\Support\Js::from($prefillCompose) }};
window.__activeEmailAccountId = {{ \Illuminate\Support\Js::from($activeAccount->id) }};
window.__activeEmailAccountCode = {{ \Illuminate\Support\Js::from($activeAccount->code) }};
window.__activeEmailFolder = {{ \Illuminate\Support\Js::from($folder) }};
window.__activeLastSyncedHuman = {{ \Illuminate\Support\Js::from($activeAccount->last_synced_at ? $activeAccount->last_synced_at->diffForHumans() : 'Belum') }};
window.__initialLatestMsgId = {{ \Illuminate\Support\Js::from($messages->first()?->id) }};
window.__pageMessageIds = {{ \Illuminate\Support\Js::from($messages->pluck('id')->values()) }};
window.__companyName = {{ \Illuminate\Support\Js::from(\App\Support\CompanyProfile::get()['name'] ?? 'PT AGUNG TRANS SOLUSINDO') }};
window.__emailCsrfToken = {{ \Illuminate\Support\Js::from(csrf_token()) }};

function emailCenterApp() {
    return {
        showComposeModal: false,
        showHeaderFooter: false,
        showReplySignature: false,
        replySignature: '',
        composeSigImgDataUrl: '',
        previewAtt: {
            open: false,
            loading: false,
            error: '',
            kind: '',
            filename: '',
            mime_type: '',
            size_kb: 0,
            inline_url: '',
            download_url: '',
            srcdoc: '',
        },
        draggingFiles: false,
        replyMode: 'reply',
        showReplyRecipients: false,
        toChips: [],
        toInput: '',
        ccChips: [],
        ccInput: '',
        bccChips: [],
        bccInput: '',
        recipientError: '',
        attachmentNames: [],
        selectedIds: [],
        syncingImap: false,
        autoSyncEnabled: true,
        syncToast: '',
        syncToastOk: true,
        hasNewMail: false,
        lastSyncedHuman: window.__activeLastSyncedHuman || 'Belum',
        liveFolderCounts: {},
        liveAccountUnreadCounts: {},
        latestMsgId: window.__initialLatestMsgId || null,
        pollTimer: null,
        sourceModes: { compose: false, reply: false, draft: false },
        compose: {
            account_id: window.__activeEmailAccountId || '',
            template_id: '',
            to: '',
            cc: '',
            bcc: '',
            subject: '',
            email_header: '',
            body_html: '',
            email_footer: '',
            append_signature: true,
            scheduled_at: '',
            linked_module: '',
            linkable_type: '',
            linkable_id: '',
        },
        init() {
            this.applyAccountDefaults(true);
            const pre = window.__emailPrefill || {};
            if (pre.open) {
                this.parseInitialList('to', pre.to || '');
                this.parseInitialList('cc', pre.cc || '');
                this.compose.subject = pre.subject || '';
                this.compose.body_html = pre.body || '';
                this.compose.linked_module = pre.linked_module || '';
                this.compose.linkable_type = pre.linkable_type || '';
                this.compose.linkable_id = pre.linkable_id || '';
                this.compose.template_id = pre.template_id || '';
                this.showComposeModal = true;
                this.$nextTick(() => this.syncTextareaToWysiwyg('compose'));
            }
            this.startAutoSyncTimer();
            document.addEventListener('keydown', (e) => {
                if (e.key === 'Escape' && this.showComposeModal) {
                    this.showComposeModal = false;
                    return;
                }
                const target = e.target;
                if (!target) return;
                const tag = (target.tagName || '').toUpperCase();
                if (['INPUT', 'TEXTAREA', 'SELECT'].includes(tag) || target.isContentEditable) {
                    return;
                }
                if (e.metaKey || e.ctrlKey || e.altKey) return;
                if (e.key === 'c' || e.key === 'C') {
                    e.preventDefault();
                    this.openCompose();
                } else if (e.key === '/') {
                    e.preventDefault();
                    document.getElementById('ec_search_input')?.focus();
                }
            });
        },
        startAutoSyncTimer() {
            if (this.pollTimer) clearInterval(this.pollTimer);
            this.pollTimer = setInterval(() => {
                if (!this.autoSyncEnabled || document.visibilityState !== 'visible') return;
                this.pollInbox(true);
            }, 60000);
        },
        toggleAutoSync() {
            this.autoSyncEnabled = !this.autoSyncEnabled;
            if (this.autoSyncEnabled) this.pollInbox(false);
        },
        async syncImapNow() {
            if (this.syncingImap) return;
            this.syncingImap = true;
            this.syncToast = '';
            try {
                const code = window.__activeEmailAccountCode;
                const res = await fetch(`/email-center/accounts/${encodeURIComponent(code)}/sync`, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': window.__emailCsrfToken,
                    },
                });
                const data = await res.json();
                this.syncToastOk = Boolean(data.success);
                this.syncToast = data.message || (res.ok ? 'Sinkronisasi IMAP selesai.' : 'Gagal sinkronisasi IMAP.');
                await this.pollInbox(false);
                if (data.synced > 0) {
                    this.hasNewMail = true;
                }
            } catch (e) {
                this.syncToastOk = false;
                this.syncToast = 'Gagal menghubungi server sinkronisasi IMAP: ' + e.message;
            } finally {
                this.syncingImap = false;
            }
        },
        async pollInbox(allowSync = false) {
            try {
                const params = new URLSearchParams({
                    account: window.__activeEmailAccountCode || '',
                    folder: window.__activeEmailFolder || 'inbox',
                    sync: allowSync ? '1' : '0',
                });
                const res = await fetch('/email-center/poll?' + params.toString(), {
                    headers: { 'Accept': 'application/json', 'X-Requested-With': 'XMLHttpRequest' },
                });
                if (!res.ok) return;
                const data = await res.json();
                if (!data.success) return;
                if (data.last_synced_human) this.lastSyncedHuman = data.last_synced_human;
                if (data.folder_counts) this.liveFolderCounts = data.folder_counts;
                if (data.account_unread_counts) this.liveAccountUnreadCounts = data.account_unread_counts;
                if (data.synced_count > 0 || (data.latest_message_id && this.latestMsgId && data.latest_message_id !== this.latestMsgId)) {
                    this.hasNewMail = true;
                    this.syncToastOk = true;
                    this.syncToast = data.sync_message || 'Email masuk baru terdeteksi di kotak masuk Anda.';
                }
            } catch (e) {
            }
        },
        getFolderCount(key, fallback) {
            return Object.prototype.hasOwnProperty.call(this.liveFolderCounts, key) ? this.liveFolderCounts[key] : fallback;
        },
        getAccountUnread(accId, fallback) {
            return Object.prototype.hasOwnProperty.call(this.liveAccountUnreadCounts, accId) ? this.liveAccountUnreadCounts[accId] : fallback;
        },
        allPageSelected() {
            const ids = window.__pageMessageIds || [];
            return ids.length > 0 && ids.every((id) => this.selectedIds.includes(id));
        },
        toggleSelectAll(checked) {
            const ids = window.__pageMessageIds || [];
            this.selectedIds = checked ? [...ids] : [];
        },
        setReplyMode(mode) {
            this.replyMode = mode;
            if (mode === 'forward') this.showReplyRecipients = true;
            this.$nextTick(() => {
                const ed = document.getElementById('wysiwyg_editor_reply');
                if (ed && !this.sourceModes.reply) ed.focus();
            });
        },
        execWysiwyg(scope, cmd) {
            const ed = document.getElementById('wysiwyg_editor_' + scope);
            if (!ed) return;
            if (this.sourceModes[scope]) {
                this.toggleSourceMode(scope);
            }
            ed.focus();
            if (cmd === 'createLink') {
                const url = prompt('Masukkan URL tautan (contoh: https://agungtranssolusindo.co.id):', 'https://');
                if (url && /^https?:\/\//i.test(url.trim())) {
                    document.execCommand('createLink', false, url.trim());
                }
            } else if (cmd.startsWith('formatBlock:')) {
                document.execCommand('formatBlock', false, cmd.split(':')[1]);
            } else {
                document.execCommand(cmd, false, null);
            }
            this.syncWysiwygToTextarea(scope);
        },
        toggleSourceMode(scope) {
            if (!this.sourceModes[scope]) {
                this.syncWysiwygToTextarea(scope);
                this.sourceModes[scope] = true;
            } else {
                this.sourceModes[scope] = false;
                this.$nextTick(() => this.syncTextareaToWysiwyg(scope));
            }
        },
        syncWysiwygToTextarea(scope) {
            const ed = document.getElementById('wysiwyg_editor_' + scope);
            const ta = document.getElementById('wysiwyg_textarea_' + scope);
            if (!ed || !ta || this.sourceModes[scope]) return;
            const html = ed.innerHTML.trim();
            const isEffectivelyEmpty = html === '' || html === '<br>' || html === '<p><br></p>';
            ta.value = isEffectivelyEmpty ? '' : html;
            if (scope === 'compose') {
                this.compose.body_html = ta.value;
            }
        },
        syncTextareaToWysiwyg(scope) {
            const ed = document.getElementById('wysiwyg_editor_' + scope);
            const ta = document.getElementById('wysiwyg_textarea_' + scope);
            if (!ed || !ta) return;
            const val = scope === 'compose' ? (this.compose.body_html || '') : (ta.value || '');
            const hasHtmlTag = /<[a-z][\s\S]*>/i.test(val);
            const html = hasHtmlTag
                ? window.__sanitizeEmailHtml(val)
                : String(val).replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])).replace(/\n/g, '<br>');
            ed.innerHTML = html;
        },
        activeAccountLabel() {
            const meta = (window.__emailAccountsMeta || {})[this.compose.account_id];
            return meta ? `${meta.name} (${meta.email})` : '-';
        },
        applyAccountDefaults(force = false) {
            const meta = (window.__emailAccountsMeta || {})[this.compose.account_id];
            if (!meta) return;
            const defaultSig = meta.signature_text || `Hormat kami,\n${meta.name} - ${window.__companyName || 'PT AGUNG TRANS SOLUSINDO'}\nEmail: ${meta.email}`;
            if (force || !this.compose.email_header) {
                this.compose.email_header = `${window.__companyName || 'PT AGUNG TRANS SOLUSINDO'} - ${meta.name}`;
            }
            if (force || !this.replySignature) {
                this.replySignature = meta.signature_html || defaultSig;
            }
        },
        onComposeSigImageChange(event) {
            const file = event?.target?.files?.[0];
            if (!file) {
                this.composeSigImgDataUrl = '';
                return;
            }
            const reader = new FileReader();
            reader.onload = () => {
                this.composeSigImgDataUrl = typeof reader.result === 'string' ? reader.result : '';
            };
            reader.readAsDataURL(file);
        },
        async openAttachmentPreview(url, filename) {
            this.previewAtt = {
                open: true,
                loading: true,
                error: '',
                kind: '',
                filename: filename || 'Pratinjau Lampiran',
                mime_type: '',
                size_kb: 0,
                inline_url: '',
                download_url: '',
                srcdoc: '',
            };
            try {
                const res = await fetch(url, { headers: { 'Accept': 'application/json' } });
                if (!res.ok) throw new Error('Gagal mengambil pratinjau lampiran (HTTP ' + res.status + ')');
                const data = await res.json();
                this.previewAtt = {
                    open: true,
                    loading: false,
                    error: '',
                    kind: data.kind || 'unsupported',
                    filename: data.filename || filename || 'Lampiran',
                    mime_type: data.mime_type || '',
                    size_kb: data.size_kb || 0,
                    inline_url: data.inline_url || '',
                    download_url: data.download_url || '',
                    srcdoc: data.srcdoc || '',
                };
            } catch (err) {
                this.previewAtt.loading = false;
                this.previewAtt.error = err?.message || 'Gagal membuka pratinjau lampiran.';
            }
        },
        parseInitialList(field, raw) {
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
            const chips = [];
            String(raw || '').split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean).forEach((email) => {
                if (emailRegex.test(email) && !chips.includes(email)) chips.push(email);
            });
            this[field + 'Chips'] = chips;
            this.compose[field] = chips.join(', ');
        },
        addRecipientFromInput(field) {
            const raw = String(this[field + 'Input'] || '').trim();
            if (!raw) {
                this.recipientError = '';
                return true;
            }
            const emailRegex = /^[^\s@]+@[^\s@]+\.[^\s@]{2,}$/;
            const tokens = raw.split(/[\s,;]+/).map(s => s.trim().toLowerCase()).filter(Boolean);
            const chips = this[field + 'Chips'];
            const invalid = [];
            tokens.forEach((email) => {
                if (!emailRegex.test(email)) invalid.push(email);
                else if (!chips.includes(email)) chips.push(email);
            });
            this.compose[field] = chips.join(', ');
            if (invalid.length > 0) {
                this.recipientError = 'Format email tidak valid: ' + invalid.join(', ');
                return false;
            }
            this.recipientError = '';
            this[field + 'Input'] = '';
            return true;
        },
        removeRecipientChip(field, idx) {
            this[field + 'Chips'].splice(idx, 1);
            this.compose[field] = this[field + 'Chips'].join(', ');
        },
        prepareComposeBeforeSubmit() {
            this.addRecipientFromInput('to');
            this.addRecipientFromInput('cc');
            this.addRecipientFromInput('bcc');
            this.syncWysiwygToTextarea('compose');
        },
        prepareReplyBeforeSubmit() {
            this.syncWysiwygToTextarea('reply');
            const ta = document.getElementById('wysiwyg_textarea_reply');
            if (ta && !ta.value.trim()) {
                this.syncToastOk = false;
                this.syncToast = 'Isi balasan email tidak boleh kosong.';
                const ed = document.getElementById('wysiwyg_editor_reply');
                if (ed && !this.sourceModes.reply) ed.focus();
                return false;
            }
            return true;
        },
        handleDropFiles(event) {
            this.draggingFiles = false;
            const input = document.getElementById('ec_compose_attachments');
            if (!input || !event.dataTransfer?.files?.length) return;
            const dt = new DataTransfer();
            Array.from(input.files || []).forEach((f) => dt.items.add(f));
            Array.from(event.dataTransfer.files).forEach((f) => dt.items.add(f));
            input.files = dt.files;
            this.onAttachmentChange({ target: input });
        },
        onAttachmentChange(event) {
            const files = Array.from(event.target.files || []);
            this.attachmentNames = files.map(f => ({
                name: f.name,
                kb: Math.max(1, Math.round(f.size / 1024)),
            }));
        },
        removeAttachment(idx) {
            const input = document.getElementById('ec_compose_attachments');
            if (!input) return;
            const dt = new DataTransfer();
            Array.from(input.files || []).forEach((file, i) => {
                if (i !== idx) dt.items.add(file);
            });
            input.files = dt.files;
            this.onAttachmentChange({ target: input });
        },
        openCompose() {
            this.applyAccountDefaults(false);
            this.showComposeModal = true;
            this.$nextTick(() => {
                this.syncTextareaToWysiwyg('compose');
                const ed = document.getElementById('wysiwyg_editor_compose');
                if (ed && !this.sourceModes.compose) ed.focus();
            });
        },
        applyTemplate() {
            const tpl = (window.__emailTemplates || {})[this.compose.template_id];
            if (!tpl) return;
            if (tpl.subject) this.compose.subject = tpl.subject;
            if (tpl.body) {
                this.compose.body_html = tpl.body;
                this.$nextTick(() => this.syncTextareaToWysiwyg('compose'));
            }
        },
        composePreviewSrcdoc() {
            const esc = (v) => String(v || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
            const hdr = this.compose.email_header && this.compose.email_header.trim() !== ''
                ? `<div style="border-bottom:2px solid #0284c7;background:#f8fafc;padding:10px 14px;font-weight:600;color:#0f172a;white-space:pre-line;">${esc(this.compose.email_header)}</div>`
                : '';
            const rawBody = this.compose.body_html || '';
            const cleanBody = /<[a-z][\s\S]*>/i.test(rawBody)
                ? window.__sanitizeEmailHtml(rawBody)
                : (rawBody ? esc(rawBody).replace(/\n/g, '<br>') : '<span style="color:#94a3b8;">(Tulis isi pesan email...)</span>');
            const customSigImg = this.composeSigImgDataUrl
                ? `<div style="margin-top:8px;"><img src="${this.composeSigImgDataUrl}" alt="Signature" style="max-width:240px;height:auto;"></div>`
                : '';
            const meta = (window.__emailAccountsMeta || {})[this.compose.account_id];
            let ftr = '';
            if (this.compose.email_footer && this.compose.email_footer.trim() !== '') {
                ftr = `<div style="border-top:1px solid #e2e8f0;background:#f8fafc;padding:10px 14px;font-size:11px;color:#64748b;white-space:pre-line;">${esc(this.compose.email_footer)}${customSigImg}</div>`;
            } else if (this.compose.append_signature && meta?.signature_html) {
                const safeSig = window.__sanitizeEmailHtml(meta.signature_html);
                ftr = `<div style="border-top:1px solid #e2e8f0;background:#f8fafc;padding:10px 14px;font-size:11px;color:#64748b;">${safeSig}${customSigImg}</div>`;
            } else if (customSigImg !== '') {
                ftr = `<div style="border-top:1px solid #e2e8f0;background:#f8fafc;padding:10px 14px;">${customSigImg}</div>`;
            }
            return `<!DOCTYPE html><html><head><meta charset="UTF-8"><style>body{margin:0;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:12.5px;line-height:1.55;color:#1e293b;background:#fff;}</style></head><body>${hdr}<div style="padding:14px;">${cleanBody}</div>${ftr}</body></html>`;
        }
    };
}

window.__sanitizeEmailHtml = function (rawHtml) {
    try {
        const doc = new DOMParser().parseFromString(String(rawHtml || ''), 'text/html');
        const blocked = new Set(['script', 'iframe', 'object', 'embed', 'style', 'link', 'meta', 'base', 'form', 'svg', 'math', 'template']);
        const walk = (node) => {
            Array.from(node.childNodes).forEach((child) => {
                if (child.nodeType === 1) {
                    const tag = child.tagName.toLowerCase();
                    if (blocked.has(tag)) {
                        child.remove();
                        return;
                    }
                    Array.from(child.attributes).forEach((attr) => {
                        const name = attr.name.toLowerCase();
                        const val = String(attr.value || '').trim();
                        if (name.startsWith('on') || name === 'srcdoc') {
                            child.removeAttribute(attr.name);
                        } else if ((name === 'href' || name === 'src' || name === 'action' || name === 'formaction')
                            && (/^(?:javascript|vbscript|data\s*:\s*text\/html)/i.test(val))) {
                            child.removeAttribute(attr.name);
                        }
                    });
                    walk(child);
                }
            });
        };
        walk(doc.body);
        return doc.body.innerHTML;
    } catch (e) {
        return String(rawHtml || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
    }
};

window.__printEmailMessage = function (btn) {
    try {
        const payload = JSON.parse(btn.getAttribute('data-print-email') || '{}');
        const esc = (v) => String(v || '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m]));
        const safeBodyHtml = window.__sanitizeEmailHtml(payload.html || '');
        const w = window.open('', '_blank', 'noopener,noreferrer,width=860,height=680');
        if (!w) return;
        try { w.opener = null; } catch (e) {}
        w.document.open();
        w.document.write(`<!DOCTYPE html><html lang="id"><head><meta charset="UTF-8"><title>${esc(payload.subject)}</title><style>body{font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Arial,sans-serif;color:#0f172a;padding:24px;line-height:1.55;font-size:13px;}h1{font-size:18px;margin:0 0 10px;} .meta{background:#f8fafc;border:1px solid #e2e8f0;border-radius:8px;padding:12px;margin-bottom:16px;font-size:12px;} .meta div{margin:2px 0;} img{max-width:100%;height:auto;}</style></head><body><h1>${esc(payload.subject)}</h1><div class="meta"><div><strong>Dari:</strong> ${esc(payload.from)}</div><div><strong>Kepada:</strong> ${esc(payload.to)}</div><div><strong>Tanggal:</strong> ${esc(payload.date)}</div></div><div>${safeBodyHtml}</div></body></html>`);
        w.document.close();
        setTimeout(() => { w.focus(); w.print(); }, 200);
    } catch (e) {
    }
};
</script>
@endsection

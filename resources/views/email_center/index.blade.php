@extends('layouts.app')

@section('title', 'Email Center (5 Akun Terintegrasi) - GENIE ERP')
@section('page_title', 'Enterprise Email Center')

@section('content')
@php
    $canManageAccounts = !auth()->check() || auth()->user()->hasPermission('setting.manage');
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
    $divisionBadges = [
        'finance' => 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 border-emerald-500/20',
        'document' => 'bg-blue-500/12 text-blue-700 dark:text-blue-300 border-blue-500/20',
        'traffic' => 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/20',
        'hrm' => 'bg-purple-500/12 text-purple-700 dark:text-purple-300 border-purple-500/20',
        'do' => 'bg-cyan-500/12 text-cyan-700 dark:text-cyan-300 border-cyan-500/20',
    ];
@endphp

<div x-data="emailCenterApp()" x-init="init()" class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <!-- Top Header & Sub-Navigation -->
    <x-module-header
        title="Enterprise Email Center"
        :subtitle="$activeAccount->name . ' (' . $activeAccount->email_address . ')'"
        badge="5 Akun Terintegrasi"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Komunikasi & Saluran'],
            ['label' => 'Email Center'],
        ]"
    >
        <x-slot name="actions">
            <button type="button" @click="openCompose()" class="btn-apple-filled cursor-pointer">
                <i data-lucide="pen-square" class="w-4 h-4 shrink-0"></i>
                <span>Tulis Email</span>
            </button>
            <form action="{{ route('email-center.accounts.sync', $activeAccount->code) }}" method="POST" class="inline">
                @csrf
                <button type="submit" class="btn-apple-gray cursor-pointer" title="Sinkronkan Inbox IMAP untuk akun {{ $activeAccount->name }}">
                    <i data-lucide="refresh-cw" class="w-4 h-4 shrink-0"></i>
                    <span>Sync IMAP</span>
                </button>
            </form>
            <div class="relative" x-data="{ openMore: false }">
                <button type="button"
                        @click="openMore = !openMore"
                        @click.outside="openMore = false"
                        class="btn-apple-gray cursor-pointer">
                    <span>Lainnya</span>
                    @if($canManageAccounts && ($pendingApprovalCount ?? 0) > 0)
                        <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-500 text-white">{{ $pendingApprovalCount }}</span>
                    @endif
                    <i data-lucide="chevron-down" class="w-3.5 h-3.5"></i>
                </button>
                <div x-show="openMore" x-cloak class="absolute right-0 mt-1.5 w-56 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 shadow-xl z-[60] py-1 text-xs divide-y divide-black/5 dark:divide-white/10">
                    <a href="{{ route('email-center.index', ['account' => $activeAccount->code]) }}"
                       class="flex items-center gap-2 px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                        <i data-lucide="inbox" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                        <span>Kotak Email</span>
                    </a>
                    @if($canManageAccounts)
                        <a href="{{ route('email-center.accounts') }}"
                           class="flex items-center gap-2 px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                            <i data-lucide="server-cog" class="w-3.5 h-3.5 text-slate-500"></i>
                            <span>5 Akun SMTP &amp; IMAP</span>
                        </a>
                        <a href="{{ route('email-center.automations') }}"
                           class="flex items-center justify-between gap-2 px-3.5 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                            <span class="inline-flex items-center gap-2"><i data-lucide="workflow" class="w-3.5 h-3.5 text-purple-600"></i> Automation Rules</span>
                            @if(($pendingApprovalCount ?? 0) > 0)
                                <span class="px-1.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-500 text-white">{{ $pendingApprovalCount }}</span>
                            @endif
                        </a>
                    @endif
                </div>
            </div>
        </x-slot>
    </x-module-header>

    <!-- Account Switcher (5 Isolated Accounts based on User Permissions) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 shadow-sm">
        <div class="flex flex-wrap items-center gap-2">
            <span class="text-[11px] font-bold tracking-normal text-slate-400 dark:text-slate-500 mr-1">Akun Divisi:</span>
            @foreach($accounts as $acc)
                <a href="{{ route('email-center.index', ['account' => $acc->code, 'folder' => $folder]) }}"
                   class="inline-flex items-center gap-2 px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors border {{ $acc->id === $activeAccount->id ? 'bg-sky-600 text-white border-sky-600 shadow-sm' : 'bg-slate-50 dark:bg-white/[0.04] text-slate-700 dark:text-slate-200 border-black/[0.06] dark:border-white/[0.08] hover:bg-slate-100 dark:hover:bg-white/[0.08]' }}">
                    <span class="uppercase text-[11px] font-bold px-1.5 py-0.5 rounded {{ $acc->id === $activeAccount->id ? 'bg-white/20 text-white' : 'bg-black/5 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">
                        {{ $acc->code }}
                    </span>
                    <span class="truncate max-w-[170px]">{{ $acc->email_address }}</span>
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

    <!-- 3-Pane Email Client Workspace -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">
        <!-- Pane 1: Folders -->
        <div class="lg:col-span-2 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-2.5 space-y-1 shadow-sm">
            <div class="px-2.5 py-1 text-[11px] font-bold tracking-normal text-slate-400 dark:text-slate-500">
                Folder ({{ strtoupper($activeAccount->code) }})
            </div>
            @foreach($folders as $key => $meta)
                @php $cnt = $folderCounts[$key] ?? 0; @endphp
                <a href="{{ route('email-center.index', ['account' => $activeAccount->code, 'folder' => $key, 'search' => $search]) }}"
                   class="flex items-center justify-between gap-2 px-2.5 py-2 rounded-xl text-xs font-semibold transition-colors {{ $folder === $key ? 'bg-sky-600 text-white shadow-sm' : 'text-slate-700 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/[0.06]' }}">
                    <span class="flex items-center gap-2 min-w-0">
                        <i data-lucide="{{ $meta['icon'] }}" class="w-3.5 h-3.5 shrink-0"></i>
                        <span class="truncate">{{ $meta['label'] }}</span>
                    </span>
                    @if($cnt > 0)
                        <span class="text-[11px] font-bold px-1.5 py-0.5 rounded-full {{ $folder === $key ? 'bg-white/25 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">
                            {{ $cnt }}
                        </span>
                    @endif
                </a>
            @endforeach

            <div class="pt-3 mt-2 border-t border-black/[0.06] dark:border-white/[0.08] px-2 text-[11px] text-slate-500 dark:text-slate-400 space-y-1">
                <div class="flex items-center justify-between">
                    <span>Status IMAP:</span>
                    <span class="font-semibold {{ $activeAccount->is_imap_enabled ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                        {{ $activeAccount->is_imap_enabled ? 'Aktif' : 'Belum Aktif' }}
                    </span>
                </div>
                <div class="flex items-center justify-between">
                    <span>Sync Terakhir:</span>
                    <span class="font-mono text-[11px]">
                        {{ $activeAccount->last_synced_at ? $activeAccount->last_synced_at->diffForHumans() : 'Belum' }}
                    </span>
                </div>
            </div>
        </div>

        <!-- Pane 2: Message List & Search -->
        <div class="lg:col-span-4 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-sm">
            <form action="{{ route('email-center.index') }}" method="GET" class="p-3 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center gap-2">
                <input type="hidden" name="account" value="{{ $activeAccount->code }}">
                <input type="hidden" name="folder" value="{{ $folder }}">
                <div class="relative flex-1">
                    <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                    <input type="text" name="search" value="{{ $search }}" placeholder="Cari subjek, pengirim, isi..."
                           class="input-apple !h-8 !pl-8 !text-xs w-full">
                </div>
                <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs">Cari</button>
            </form>

            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-[680px] overflow-y-auto">
                @forelse($messages as $msg)
                    @php
                        $isSelected = $selectedMessage && $selectedMessage->id === $msg->id;
                        $recipientsPreview = collect($msg->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        $partyLabel = $msg->direction === 'INBOUND'
                            ? ($msg->from_name ?: $msg->from_address)
                            : ('Ke: ' . ($recipientsPreview ?: '-'));
                    @endphp
                    <a href="{{ route('email-center.index', ['account' => $activeAccount->code, 'folder' => $folder, 'search' => $search, 'message' => $msg->id]) }}"
                       class="block p-3.5 transition-colors {{ $isSelected ? 'bg-blue-50/80 dark:bg-sky-500/15 border-l-4 border-sky-600' : 'hover:bg-slate-50 dark:hover:bg-white/[0.03]' }}">
                        <div class="flex items-start justify-between gap-2">
                            <div class="flex items-center gap-1.5 min-w-0">
                                @if(!$msg->is_read)
                                    <span class="w-2 h-2 rounded-full bg-sky-600 shrink-0"></span>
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
                            <span class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase {{ $msg->status === 'DRAFT' ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : ($msg->status === 'FAILED' ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300' : ($msg->status === 'QUEUED' ? 'bg-purple-500/15 text-purple-700 dark:text-purple-300' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300')) }}">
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

        <!-- Pane 3: Message / Thread Detail & Reply Engine -->
        <div class="lg:col-span-6 bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-sm space-y-4">
            @if($selectedMessage)
                <div class="flex flex-col sm:flex-row sm:items-start justify-between gap-3 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div class="space-y-1 min-w-0">
                        <h2 class="text-base font-bold text-slate-900 dark:text-white break-words">
                            {{ $selectedMessage->subject ?: '(Tanpa Subjek)' }}
                        </h2>
                        <div class="flex flex-wrap items-center gap-2 text-[11px] text-slate-500 dark:text-slate-400">
                            <span class="font-semibold text-slate-700 dark:text-slate-200">{{ $selectedMessage->from_address }}</span>
                            <span>&bull;</span>
                            <span>Thread #{{ \Illuminate\Support\Str::limit($selectedMessage->thread_id, 12, '') }}</span>
                            @if($selectedMessage->linked_module)
                                <span class="px-2 py-0.5 rounded-full bg-blue-500/10 text-blue-700 dark:text-blue-300 font-semibold text-[11px]">
                                    Modul: {{ strtoupper($selectedMessage->linked_module) }}
                                </span>
                            @endif
                        </div>
                    </div>

                    <!-- Message Action Toolbar -->
                    <div class="flex flex-wrap items-center gap-1.5 shrink-0">
                        @foreach([
                            ['action' => 'toggle_star', 'icon' => 'star', 'title' => 'Bintang', 'active' => $selectedMessage->is_starred],
                            ['action' => 'toggle_flag', 'icon' => 'flag', 'title' => 'Tandai Penting', 'active' => $selectedMessage->is_flagged],
                            ['action' => 'toggle_read', 'icon' => 'mail', 'title' => 'Tandai Belum Dibaca', 'active' => false],
                            ['action' => 'archive', 'icon' => 'archive', 'title' => 'Arsipkan', 'active' => $selectedMessage->folder === 'archive'],
                            ['action' => $selectedMessage->folder === 'trash' ? 'restore' : 'trash', 'icon' => $selectedMessage->folder === 'trash' ? 'rotate-ccw' : 'trash-2', 'title' => $selectedMessage->folder === 'trash' ? 'Pulihkan' : 'Pindahkan ke Sampah', 'active' => false],
                        ] as $btn)
                            <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST" class="inline">
                                @csrf
                                <input type="hidden" name="action" value="{{ $btn['action'] }}">
                                <button type="submit" title="{{ $btn['title'] }}" aria-label="{{ $btn['title'] }}"
                                        class="btn-apple-gray !h-8 !w-8 !p-0 flex items-center justify-center {{ $btn['active'] ? '!text-amber-500 !bg-amber-500/10' : '' }}">
                                    <i data-lucide="{{ $btn['icon'] }}" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                        @endforeach

                        @if($selectedMessage->status === 'QUEUED')
                            <form action="{{ route('email-center.messages.action', $selectedMessage->id) }}" method="POST" class="inline">
                                @csrf
                                <input type="hidden" name="action" value="cancel_scheduled">
                                <button type="submit" class="btn-apple-gray !h-8 !px-2.5 !text-[11px] !text-rose-600">
                                    Batalkan Jadwal
                                </button>
                            </form>
                        @endif
                    </div>
                </div>

                <!-- Draft Editor Mode -->
                @if($selectedMessage->status === 'DRAFT')
                    <form action="{{ route('email-center.drafts.update', $selectedMessage->id) }}" method="POST" enctype="multipart/form-data" class="space-y-3 bg-amber-50/40 dark:bg-amber-950/10 border border-amber-200/70 dark:border-amber-800/30 rounded-xl p-4">
                        @csrf
                        @method('PUT')
                        <div class="flex items-center justify-between">
                            <span class="text-xs font-bold text-amber-800 dark:text-amber-300">Mode Edit Draft Email</span>
                            <span class="text-[11px] text-slate-500">Simpan perubahan atau langsung kirim</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kepada (To)</label>
                                <input type="text" name="to" value="{{ collect($selectedMessage->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ') }}" class="input-apple !h-8 !text-xs w-full">
                            </div>
                            <div>
                                <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">CC</label>
                                <input type="text" name="cc" value="{{ collect($selectedMessage->cc_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ') }}" class="input-apple !h-8 !text-xs w-full">
                            </div>
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Subjek</label>
                            <input type="text" name="subject" value="{{ $selectedMessage->subject }}" class="input-apple !h-8 !text-xs w-full">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Isi Email (HTML / Teks)</label>
                            <textarea name="body_html" rows="6" class="input-apple !py-2 !text-xs w-full">{{ $selectedMessage->body_text ?: strip_tags((string) $selectedMessage->body_html) }}</textarea>
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                            <div class="flex items-center gap-2">
                                <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs">Simpan Draft</button>
                                <button type="submit" name="send_now" value="1" class="btn-apple-filled !h-8 !px-3.5 !text-xs">
                                    <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Draft Sekarang
                                </button>
                            </div>
                            <button type="submit" form="deleteDraftForm" class="btn-apple-gray !h-8 !px-3 !text-xs !text-rose-600">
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
                <div class="space-y-3 max-h-[420px] overflow-y-auto pr-1">
                    @foreach($threadMessages as $tMsg)
                        @php
                            $tRecipients = collect($tMsg->to_addresses ?? [])->map(fn ($x) => is_array($x) ? ($x['email'] ?? '') : $x)->filter()->implode(', ');
                        @endphp
                        <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 {{ $tMsg->direction === 'OUTBOUND' ? 'bg-blue-50/40 dark:bg-[#0A84FF]/[0.07]' : 'bg-slate-50/70 dark:bg-white/[0.03]' }}">
                            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 mb-2 border-b border-black/[0.05] dark:border-white/[0.06] text-[11px]">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="px-1.5 py-0.5 rounded text-[11px] font-bold uppercase {{ $tMsg->direction === 'OUTBOUND' ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300' : 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' }}">
                                        {{ $tMsg->direction }}
                                    </span>
                                    <strong class="text-slate-900 dark:text-white">{{ $tMsg->from_address }}</strong>
                                    <span class="text-slate-400">&rarr; {{ $tRecipients ?: '-' }}</span>
                                </div>
                                <span class="font-mono text-[11px] text-slate-400">
                                    {{ optional($tMsg->sent_at ?? $tMsg->received_at ?? $tMsg->created_at)->format('d M Y H:i') }}
                                </span>
                            </div>

                            @if($tMsg->error_message)
                                <div class="mb-2 px-2.5 py-1.5 rounded-lg bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40 text-[11px] text-rose-700 dark:text-rose-300">
                                    <strong>Catatan Pengiriman:</strong> {{ $tMsg->error_message }}
                                </div>
                            @endif

                            <div class="max-w-none text-xs text-slate-800 dark:text-slate-200 leading-relaxed break-words">
                                @if(!empty($tMsg->body_html))
                                    @php
                                        $sanitizedHtml = app(\App\Services\Email\HtmlSanitizerService::class)->sanitize($tMsg->body_html);
                                        $srcdoc = '<!DOCTYPE html><html><head><meta charset="UTF-8"><base target="_blank"><style>body{margin:0;padding:12px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,Helvetica,Arial,sans-serif;font-size:13px;line-height:1.55;color:#1e293b;background:#ffffff;overflow-wrap:anywhere;}img{max-width:100%;height:auto;}table{max-width:100%;}a{color:#0284c7;}</style></head><body>' . $sanitizedHtml . '</body></html>';
                                    @endphp
                                    <iframe
                                        sandbox="allow-popups allow-popups-to-escape-sandbox"
                                        referrerpolicy="no-referrer"
                                        loading="lazy"
                                        title="Konten Email"
                                        class="w-full min-h-[260px] h-72 rounded-xl border border-black/[0.08] dark:border-white/[0.1] bg-white dark:bg-[#1C1C1E]"
                                        srcdoc="{{ $srcdoc }}"></iframe>
                                @else
                                    <div class="whitespace-pre-wrap">{{ $tMsg->body_text ?: '-' }}</div>
                                @endif
                            </div>

                            @if($tMsg->attachments->isNotEmpty())
                                <div class="mt-3 pt-2 border-t border-black/[0.05] dark:border-white/[0.06] flex flex-wrap gap-2">
                                    @foreach($tMsg->attachments as $att)
                                        <a href="{{ route('email-center.attachments.download', $att->id) }}"
                                           class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-white dark:bg-white/[0.06] border border-black/[0.08] dark:border-white/[0.1] text-[11px] font-medium text-slate-700 dark:text-slate-200 hover:border-sky-600 dark:hover:border-sky-400">
                                            <i data-lucide="paperclip" class="w-3 h-3 text-sky-600 dark:text-sky-400"></i>
                                            <span class="truncate max-w-[160px]">{{ $att->filename }}</span>
                                            <span class="text-[11px] text-slate-400">({{ number_format(($att->size_bytes ?? 0) / 1024, 1) }} KB)</span>
                                        </a>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>

                <!-- Inline Reply / Reply-All / Forward Form -->
                @if($selectedMessage->status !== 'DRAFT')
                    <form action="{{ route('email-center.messages.reply', $selectedMessage->id) }}" method="POST" enctype="multipart/form-data"
                          class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
                        @csrf
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-xs font-bold text-slate-800 dark:text-white flex items-center gap-1.5">
                                <i data-lucide="reply" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i> Balas / Teruskan Thread
                            </span>
                            <div class="flex items-center gap-1.5">
                                <label class="text-[11px] font-semibold text-slate-500">Mode:</label>
                                <select name="mode" x-model="replyMode" class="input-apple !h-8 !py-1 !text-xs w-36">
                                    <option value="reply">Reply</option>
                                    <option value="reply_all">Reply All</option>
                                    <option value="forward">Forward</option>
                                </select>
                            </div>
                        </div>

                        <div x-show="replyMode === 'forward' || showReplyRecipients" class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" name="to" placeholder="Kepada (pisahkan koma jika Forward / custom)..." class="input-apple !h-8 !text-xs w-full">
                            <input type="text" name="cc" placeholder="CC opsional..." class="input-apple !h-8 !text-xs w-full">
                        </div>

                        <div class="flex items-center justify-between text-[11px]">
                            <button type="button" @click="showReplyRecipients = !showReplyRecipients" class="text-sky-600 dark:text-sky-400 hover:underline font-semibold">
                                + Ubah Penerima / CC
                            </button>
                            <label x-show="replyMode === 'forward'" class="inline-flex items-center gap-1.5 text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="forward_attachments" value="1" checked class="rounded border-slate-300">
                                <span>Sertakan lampiran sebelumnya</span>
                            </label>
                        </div>

                        <textarea name="body_html" rows="4" required placeholder="Tulis balasan Anda di sini (otomatis menjaga RFC 5322 In-Reply-To & References)..."
                                  class="input-apple !py-2 !text-xs w-full"></textarea>

                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <input type="file" name="attachments[]" multiple class="text-[11px] text-slate-500 file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                            <button type="submit" class="btn-apple-filled !h-8 !px-4 !text-xs">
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
                    <button type="button" @click="openCompose()" class="btn-apple-filled !mt-2 !text-xs">
                        <i data-lucide="pen-square" class="w-3.5 h-3.5"></i> Tulis Email Baru
                    </button>
                </div>
            @endif
        </div>
    </div>

    <!-- Compose Email Modal -->
    <div x-show="showComposeModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md" @click="showComposeModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 max-h-[92vh] overflow-y-auto space-y-4 pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-sky-600/15 text-sky-600 dark:text-sky-400 flex items-center justify-center">
                        <i data-lucide="mail-plus" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tulis Email Baru</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Kirim via SMTP akun divisi terisolasi, simpan sebagai Draft, atau jadwalkan</p>
                    </div>
                </div>
                <button type="button" @click="showComposeModal = false" class="btn-apple-gray !p-2 rounded-full" aria-label="Tutup Komposer Email">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('email-center.send') }}" method="POST" enctype="multipart/form-data" class="space-y-3">
                @csrf
                <input type="hidden" name="linked_module" x-model="compose.linked_module">
                <input type="hidden" name="linkable_type" x-model="compose.linkable_type">
                <input type="hidden" name="linkable_id" x-model="compose.linkable_id">

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Akun Pengirim</label>
                        <select name="account_id" x-model="compose.account_id" class="input-apple !h-9 !text-xs w-full" required>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->email_address }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Gunakan Template (Opsional)</label>
                        <select name="template_id" x-model="compose.template_id" @change="applyTemplate()" class="input-apple !h-9 !text-xs w-full">
                            <option value="">-- Tanpa Template / Manual --</option>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">[{{ strtoupper($tpl->division ?: $tpl->category) }}] {{ $tpl->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kepada (To)</label>
                    <input type="text" name="to" x-model="compose.to" placeholder="klien@perusahaan.co.id, finance@klien.co.id" class="input-apple !h-9 !text-xs w-full">
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">CC (Opsional)</label>
                        <input type="text" name="cc" x-model="compose.cc" placeholder="opsional@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">BCC (Opsional)</label>
                        <input type="text" name="bcc" x-model="compose.bcc" placeholder="arsip@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Subjek Email</label>
                    <input type="text" name="subject" x-model="compose.subject" placeholder="Masukkan subjek email..." class="input-apple !h-9 !text-xs w-full">
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Isi Pesan (HTML / Teks)</label>
                    <textarea name="body_html" x-model="compose.body_html" rows="7" placeholder="Tulis isi email..." class="input-apple !py-2 !text-xs w-full"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 items-center pt-1">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Lampiran Berkas</label>
                        <input type="file" name="attachments[]" multiple class="text-[11px] text-slate-500 w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Jadwalkan Pengiriman (Opsional)</label>
                        <input type="datetime-local" name="scheduled_at" x-model="compose.scheduled_at" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 text-xs text-slate-600 dark:text-slate-300">
                    <input type="checkbox" name="append_signature" value="1" checked class="rounded border-slate-300">
                    <span>Sertakan signature akun pengirim secara otomatis</span>
                </label>

                <div class="flex flex-wrap items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showComposeModal = false" class="btn-apple-gray !h-9 !px-3.5 !text-xs">Batal</button>
                    <button type="submit" name="is_draft" value="1" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                        <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Draft
                    </button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">
                        <i data-lucide="send" class="w-3.5 h-3.5"></i> Kirim Email
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.__emailTemplates = {{ \Illuminate\Support\Js::from($templates->keyBy('id')->map(fn ($t) => [
    'id' => $t->id,
    'subject' => $t->subject,
    'body' => $t->body,
])) }};
window.__emailPrefill = {{ \Illuminate\Support\Js::from($prefillCompose) }};
window.__activeEmailAccountId = {{ \Illuminate\Support\Js::from($activeAccount->id) }};

function emailCenterApp() {
    return {
        showComposeModal: false,
        replyMode: 'reply',
        showReplyRecipients: false,
        compose: {
            account_id: window.__activeEmailAccountId || '',
            template_id: '',
            to: '',
            cc: '',
            bcc: '',
            subject: '',
            body_html: '',
            scheduled_at: '',
            linked_module: '',
            linkable_type: '',
            linkable_id: '',
        },
        init() {
            const pre = window.__emailPrefill || {};
            if (pre.open) {
                this.compose.to = pre.to || '';
                this.compose.cc = pre.cc || '';
                this.compose.subject = pre.subject || '';
                this.compose.body_html = pre.body || '';
                this.compose.linked_module = pre.linked_module || '';
                this.compose.linkable_type = pre.linkable_type || '';
                this.compose.linkable_id = pre.linkable_id || '';
                this.compose.template_id = pre.template_id || '';
                this.showComposeModal = true;
            }
        },
        openCompose() {
            this.showComposeModal = true;
        },
        applyTemplate() {
            const tpl = (window.__emailTemplates || {})[this.compose.template_id];
            if (!tpl) return;
            if (tpl.subject) this.compose.subject = tpl.subject;
            if (tpl.body) this.compose.body_html = tpl.body;
        }
    };
}
</script>
@endsection

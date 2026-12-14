@extends('layouts.app')

@section('title', 'Email Accounts (IMAP/SMTP)')
@section('page_title', 'Email Accounts (IMAP/SMTP)')

@php
    $initialAccountsMeta = $accounts->map(function ($acc) {
        return [
            'id' => (string) $acc->id,
            'code' => strtolower((string) $acc->code),
            'name' => (string) $acc->name,
            'email' => (string) $acc->email_address,
            'is_active' => (bool) $acc->is_active,
            'is_imap_enabled' => (bool) $acc->is_imap_enabled,
        ];
    })->values()->all();
@endphp

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-5 pt-4 pb-28 lg:pb-12"
     x-data="emailAccountsManager()">

    <!-- Top Header -->
    <x-module-header
        title="Email Accounts (IMAP/SMTP)"
        subtitle="Kelola konfigurasi aktif, server SMTP pengiriman, dan sinkronisasi IMAP penerimaan untuk tiap akun email divisi."
        badge="SMTP & IMAP"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Pengaturan Sistem', 'url' => route('setting.index')],
            ['label' => 'Email Center', 'url' => route('email-center.index')],
            ['label' => 'Akun Email Divisi'],
        ]"
    >
        <x-slot name="actions">
            <button type="button" @click="showAddAccountModal = true" class="btn-apple-filled whitespace-nowrap min-h-[44px] sm:min-h-[38px] cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>
                <span>Tambah Akun</span>
            </button>
            <x-action-menu label="Lainnya" size="md" :width="210">
                <a href="{{ route('email-center.index') }}" class="action-menu-item">
                    <i data-lucide="inbox" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Kotak Email (Inbox)</span>
                </a>
                <a href="{{ route('email-center.automations') }}" class="action-menu-item">
                    <i data-lucide="workflow" class="w-3.5 h-3.5 text-purple-600 shrink-0" aria-hidden="true"></i>
                    <span>Aturan Otomasi</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Server Flash Banners -->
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

    <!-- Live AJAX Feedback Banner -->
    <div x-show="statusMessage" x-cloak
         :class="statusOk ? 'bg-emerald-50 dark:bg-emerald-950/30 border-emerald-200 dark:border-emerald-800/40 text-emerald-800 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/30 border-rose-200 dark:border-rose-800/40 text-rose-800 dark:text-rose-300'"
         class="rounded-xl border px-4 py-2.5 text-xs font-semibold flex items-center justify-between gap-3">
        <span x-text="statusMessage"></span>
        <button type="button" @click="statusMessage = ''" class="opacity-70 hover:opacity-100 cursor-pointer text-xs font-bold">Tutup</button>
    </div>

    <!-- Compact Summary & Filter Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] px-4 py-3.5 flex flex-col lg:flex-row lg:items-center lg:justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2">
            <button type="button" @click="statusFilter = 'all'"
                    :class="statusFilter === 'all' ? 'bg-slate-900 text-white dark:bg-white dark:text-slate-900' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-white/10'"
                    class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors cursor-pointer tabular-nums">
                Semua (<span x-text="totalCount()"></span>)
            </button>
            <button type="button" @click="statusFilter = 'active'"
                    :class="statusFilter === 'active' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-white/10'"
                    class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors cursor-pointer tabular-nums">
                Aktif (<span x-text="activeCount()"></span>)
            </button>
            <button type="button" @click="statusFilter = 'inactive'"
                    :class="statusFilter === 'inactive' ? 'bg-amber-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200/70 dark:hover:bg-white/10'"
                    class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl text-xs font-semibold transition-colors cursor-pointer tabular-nums">
                Nonaktif (<span x-text="inactiveCount()"></span>)
            </button>
            <span class="hidden sm:inline-block h-4 w-px bg-black/10 dark:bg-white/10 mx-1"></span>
            <span class="text-xs text-slate-500 dark:text-slate-400 tabular-nums">
                IMAP Aktif: <strong class="text-slate-800 dark:text-slate-200 font-semibold" x-text="imapCount()"></strong>
            </span>
        </div>

        <div class="w-full lg:w-72">
            <input type="search" x-model="searchQuery" aria-label="Cari akun email divisi"
                   placeholder="Cari nama divisi, kode, atau email..."
                   class="input-apple !h-9 !text-xs w-full">
        </div>
    </div>

    <!-- Grouped Inset List of Accounts (Single Outer Container, Progressive Disclosure) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.06] dark:divide-white/[0.08]">
        @foreach($accounts as $account)
            @php
                $isCoreAccount = in_array($account->code, \App\Models\EmailAccount::CODES, true);
            @endphp
            <div x-show="matchesFilter('{{ $account->id }}')" class="p-4 sm:px-5 sm:py-4 transition-colors">
                <!-- Scannable Summary Row -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                    <div class="min-w-0 flex-1 space-y-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="px-2 py-0.5 rounded-md text-[11px] font-bold uppercase tracking-wide bg-sky-600/12 text-sky-700 dark:text-sky-300">
                                {{ $account->code }}
                            </span>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white truncate">
                                {{ $account->name }}
                            </h2>
                            <span :class="isAccountActive('{{ $account->id }}') ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200/80 dark:bg-white/10 text-slate-600 dark:text-slate-300'"
                                  class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                                  x-text="isAccountActive('{{ $account->id }}') ? 'Aktif' : 'Nonaktif'">
                                {{ $account->is_active ? 'Aktif' : 'Nonaktif' }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-600 dark:text-slate-300">
                            <span class="font-mono truncate max-w-full">{{ $account->email_address }}</span>
                            <span class="text-slate-400">&bull;</span>
                            <span>{{ $account->is_custom_smtp ? 'SMTP Custom' : 'SMTP Default' }}</span>
                            <span class="text-slate-400">&bull;</span>
                            <span class="{{ $account->is_imap_enabled ? 'text-blue-600 dark:text-blue-400 font-semibold' : '' }}">
                                IMAP {{ $account->is_imap_enabled ? 'ON' : 'OFF' }}
                            </span>
                            <span class="hidden md:inline text-slate-400">&bull;</span>
                            <span class="hidden md:inline text-slate-500 dark:text-slate-400">
                                Sync: {{ $account->last_synced_at ? $account->last_synced_at->format('d M Y H:i') : 'Belum pernah' }}
                            </span>
                        </div>
                    </div>

                    <!-- Direct Controls: 1-Click Toggle Switch + Expand Configuration -->
                    <div class="shrink-0 flex items-center justify-between sm:justify-end gap-3 pt-1 sm:pt-0">
                        <button type="button"
                                role="switch"
                                aria-label="Aktifkan atau nonaktifkan akun {{ $account->name }}"
                                :aria-checked="isAccountActive('{{ $account->id }}') ? 'true' : 'false'"
                                :disabled="isToggling('{{ $account->id }}')"
                                @click="toggleAccountStatus('{{ $account->id }}', '{{ route('email-center.accounts.toggle', $account->id) }}')"
                                class="inline-flex items-center gap-2 min-h-[44px] sm:min-h-[38px] px-2.5 rounded-xl hover:bg-slate-100/80 dark:hover:bg-white/[0.06] transition-colors cursor-pointer disabled:opacity-50"
                                title="Aktifkan atau nonaktifkan akun email ini">
                            <span :class="isAccountActive('{{ $account->id }}') ? 'bg-emerald-500' : 'bg-slate-300 dark:bg-slate-600'"
                                  class="relative inline-flex h-6 w-11 shrink-0 items-center rounded-full transition-colors duration-200">
                                <span :class="isAccountActive('{{ $account->id }}') ? 'translate-x-5' : 'translate-x-1'"
                                      class="inline-block h-4 w-4 transform rounded-full bg-white shadow transition-transform duration-200"></span>
                            </span>
                            <span class="text-xs font-semibold text-slate-700 dark:text-slate-200 w-14 text-left"
                                  x-text="isToggling('{{ $account->id }}') ? 'Proses...' : (isAccountActive('{{ $account->id }}') ? 'Aktif' : 'Nonaktif')">
                            </span>
                        </button>

                        <button type="button"
                                @click="toggleExpand('{{ $account->id }}')"
                                class="btn-apple-gray !h-10 sm:!h-9 !px-3.5 !text-xs whitespace-nowrap cursor-pointer">
                            <span x-text="expandedId === '{{ $account->id }}' ? 'Tutup' : 'Atur'">Atur</span>
                            <i data-lucide="chevron-down"
                               :class="expandedId === '{{ $account->id }}' ? 'rotate-180' : ''"
                               class="w-3.5 h-3.5 transition-transform duration-200"></i>
                        </button>
                    </div>
                </div>

                <!-- Inline Expanded Configuration Panel (Flat Sections, Zero Nested Cards) -->
                <div x-show="expandedId === '{{ $account->id }}'" x-cloak
                     class="mt-4 pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-5">

                    <form x-ref="form_{{ $account->id }}"
                          action="{{ route('email-center.accounts.update', $account->id) }}"
                          method="POST"
                          enctype="multipart/form-data"
                          class="space-y-5 text-xs">
                        @csrf
                        @method('PUT')

                        <!-- Provider Presets (1-Line Strip) -->
                        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                            <div class="space-y-0.5">
                                <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Isi Cepat Pengaturan Provider</span>
                                <p x-show="presetTips['{{ $account->id }}']" x-cloak x-text="presetTips['{{ $account->id }}']"
                                   class="text-[11px] text-sky-700 dark:text-sky-300 font-medium"></p>
                            </div>
                            <div class="flex flex-wrap items-center gap-1.5">
                                <button type="button" @click="applyProviderPreset('{{ $account->id }}', 'gmail')" class="min-h-[44px] sm:min-h-[28px] px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.06] text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 dark:hover:bg-sky-900/40 cursor-pointer">Gmail / Workspace</button>
                                <button type="button" @click="applyProviderPreset('{{ $account->id }}', 'hostinger')" class="min-h-[44px] sm:min-h-[28px] px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.06] text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 dark:hover:bg-sky-900/40 cursor-pointer">Hostinger Webmail</button>
                                <button type="button" @click="applyProviderPreset('{{ $account->id }}', 'cpanel')" class="min-h-[44px] sm:min-h-[28px] px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.06] text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 dark:hover:bg-sky-900/40 cursor-pointer">cPanel / Roundcube</button>
                                <button type="button" @click="applyProviderPreset('{{ $account->id }}', 'outlook')" class="min-h-[44px] sm:min-h-[28px] px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.06] text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 dark:hover:bg-sky-900/40 cursor-pointer">Outlook / M365</button>
                                <button type="button" @click="applyProviderPreset('{{ $account->id }}', 'zoho')" class="min-h-[44px] sm:min-h-[28px] px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.06] text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 dark:hover:bg-sky-900/40 cursor-pointer">Zoho Mail</button>
                            </div>
                        </div>

                        <!-- Section 1: Identitas Pengirim -->
                        <div class="space-y-3">
                            <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Identitas Pengirim</h3>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_email_address" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Alamat Email Pengirim</label>
                                    <input id="ea_acc_{{ $loop->index }}_email_address" type="email" name="email_address" value="{{ $account->email_address }}" required class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_display_name" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Pengirim (Display Name)</label>
                                    <input id="ea_acc_{{ $loop->index }}_display_name" type="text" name="display_name" value="{{ $account->display_name }}" required class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_reply_to" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Reply-To Default</label>
                                    <input id="ea_acc_{{ $loop->index }}_reply_to" type="email" name="reply_to" value="{{ $account->reply_to }}" class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_default_template_id" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Default Template</label>
                                    <select id="ea_acc_{{ $loop->index }}_default_template_id" name="default_template_id" class="input-apple !h-9 !text-xs w-full">
                                        <option value="">-- Tidak ada default --</option>
                                        @foreach($templates as $tpl)
                                            <option value="{{ $tpl->id }}" {{ $account->default_template_id === $tpl->id ? 'selected' : '' }}>
                                                [{{ strtoupper($tpl->division ?: $tpl->category) }}] {{ $tpl->name }}
                                            </option>
                                        @endforeach
                                    </select>
                                </div>
                            </div>
                        </div>

                        <!-- Section 2: Outbound SMTP -->
                        <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-4">
                                    <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Outbound SMTP (Kirim Email)</h3>
                                    <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300 cursor-pointer">
                                        <input type="hidden" name="is_custom_smtp" value="0">
                                        <input type="checkbox" name="is_custom_smtp" value="1" {{ $account->is_custom_smtp ? 'checked' : '' }} class="rounded border-slate-300">
                                        <span>Gunakan Custom SMTP</span>
                                    </label>
                                </div>
                                <button type="button"
                                        @click="runTest('{{ $account->id }}', '{{ route('email-center.accounts.test-smtp', $account->id) }}', 'SMTP')"
                                        class="btn-apple-gray !h-8 !px-3 !text-[11px] whitespace-nowrap cursor-pointer">
                                    Test SMTP
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3">
                                <div class="lg:col-span-2">
                                    <label for="ea_acc_{{ $loop->index }}_smtp_host" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">SMTP Host</label>
                                    <input id="ea_acc_{{ $loop->index }}_smtp_host" type="text" name="smtp_host" value="{{ $account->smtp_host }}" placeholder="smtp.domain.co.id" class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_smtp_port" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Port &amp; Enkripsi</label>
                                    <div class="flex gap-1.5">
                                        <input id="ea_acc_{{ $loop->index }}_smtp_port" type="number" step="any" name="smtp_port" value="{{ $account->smtp_port ?? 587 }}" placeholder="587" class="input-apple !h-9 !text-xs w-20 font-mono">
                                        <select name="smtp_encryption" aria-label="Enkripsi SMTP" class="input-apple !h-9 !py-1 !text-xs flex-1">
                                            <option value="tls" {{ $account->smtp_encryption === 'tls' ? 'selected' : '' }}>TLS</option>
                                            <option value="ssl" {{ $account->smtp_encryption === 'ssl' ? 'selected' : '' }}>SSL</option>
                                            <option value="none" {{ $account->smtp_encryption === 'none' ? 'selected' : '' }}>None</option>
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_smtp_username" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Username SMTP</label>
                                    <input id="ea_acc_{{ $loop->index }}_smtp_username" type="text" name="smtp_username" value="{{ $account->smtp_username }}" placeholder="Username SMTP" class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_smtp_password" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Password / App Password</label>
                                    <input id="ea_acc_{{ $loop->index }}_smtp_password" type="password" name="smtp_password" value="" autocomplete="new-password"
                                           placeholder="{{ $account->smtp_password ? 'Tersimpan (kosongkan jika tetap)' : 'Password SMTP' }}"
                                           class="input-apple !h-9 !text-xs w-full">
                                </div>
                            </div>
                        </div>

                        <!-- Section 3: Inbound IMAP -->
                        <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex flex-wrap items-center gap-4">
                                    <h3 class="text-xs font-bold text-slate-800 dark:text-slate-100">Inbound IMAP (Terima Email)</h3>
                                    <label class="inline-flex items-center gap-1.5 text-xs font-semibold text-slate-600 dark:text-slate-300 cursor-pointer">
                                        <input type="hidden" name="is_imap_enabled" value="0">
                                        <input type="checkbox" name="is_imap_enabled" value="1" {{ $account->is_imap_enabled ? 'checked' : '' }} class="rounded border-slate-300">
                                        <span>Aktifkan Sync IMAP</span>
                                    </label>
                                </div>
                                <button type="button"
                                        @click="runTest('{{ $account->id }}', '{{ route('email-center.accounts.test-imap', $account->id) }}', 'IMAP')"
                                        class="btn-apple-gray !h-8 !px-3 !text-[11px] whitespace-nowrap cursor-pointer">
                                    Test IMAP
                                </button>
                            </div>
                            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3">
                                <div class="lg:col-span-2">
                                    <label for="ea_acc_{{ $loop->index }}_imap_host" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">IMAP Host</label>
                                    <input id="ea_acc_{{ $loop->index }}_imap_host" type="text" name="imap_host" value="{{ $account->imap_host }}" placeholder="imap.domain.co.id" class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_imap_port" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Port &amp; Enkripsi</label>
                                    <div class="flex gap-1.5">
                                        <input id="ea_acc_{{ $loop->index }}_imap_port" type="number" step="any" name="imap_port" value="{{ $account->imap_port ?? 993 }}" placeholder="993" class="input-apple !h-9 !text-xs w-20 font-mono">
                                        <select name="imap_encryption" aria-label="Enkripsi IMAP" class="input-apple !h-9 !py-1 !text-xs flex-1">
                                            <option value="ssl" {{ $account->imap_encryption === 'ssl' ? 'selected' : '' }}>SSL</option>
                                            <option value="tls" {{ $account->imap_encryption === 'tls' ? 'selected' : '' }}>TLS</option>
                                            <option value="none" {{ $account->imap_encryption === 'none' ? 'selected' : '' }}>None</option>
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_imap_username" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Username IMAP</label>
                                    <input id="ea_acc_{{ $loop->index }}_imap_username" type="text" name="imap_username" value="{{ $account->imap_username }}" placeholder="Username IMAP" class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_imap_password" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Password IMAP</label>
                                    <input id="ea_acc_{{ $loop->index }}_imap_password" type="password" name="imap_password" value="" autocomplete="new-password"
                                           placeholder="{{ $account->imap_password ? 'Tersimpan (kosongkan jika tetap)' : 'Password IMAP' }}"
                                           class="input-apple !h-9 !text-xs w-full">
                                </div>
                                <div>
                                    <label for="ea_acc_{{ $loop->index }}_imap_inbox_folder" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Folder Inbox</label>
                                    <input id="ea_acc_{{ $loop->index }}_imap_inbox_folder" type="text" name="imap_inbox_folder" value="{{ $account->imap_inbox_folder ?: 'INBOX' }}" placeholder="INBOX" class="input-apple !h-9 !text-xs font-mono w-full">
                                </div>
                            </div>
                        </div>

                        <!-- Inline Test Result Banner -->
                        <div x-show="testStates['{{ $account->id }}']?.message" x-cloak
                             :class="testStates['{{ $account->id }}']?.ok ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/40' : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800/40'"
                             class="p-3 rounded-xl border text-xs font-semibold"
                             x-text="testStates['{{ $account->id }}']?.message">
                        </div>

                        <!-- Section 4: Signature & Status -->
                        <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3">
                            <div class="grid grid-cols-1 lg:grid-cols-2 gap-3.5">
                                <div class="space-y-2.5">
                                    <div>
                                        <label for="ea_acc_{{ $loop->index }}_signature_html" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Signature Email (HTML / Teks)</label>
                                        <textarea id="ea_acc_{{ $loop->index }}_signature_html" name="signature_html" rows="4" placeholder="Contoh: Hormat kami,&#10;Tim DO PT Agung Trans Solusindo" class="input-apple !py-2 !text-xs w-full">{{ $account->signature_html }}</textarea>
                                    </div>
                                    <div class="rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3 space-y-2">
                                        <label for="ea_acc_{{ $loop->index }}_signature_image" class="block text-[11px] font-semibold text-slate-700 dark:text-slate-200">Upload Gambar / Logo Signature (PNG, JPG, WEBP, maks 2MB)</label>
                                        <input id="ea_acc_{{ $loop->index }}_signature_image" type="file" name="signature_image" accept="image/png,image/jpeg,image/webp,image/gif"
                                               class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                                        @if(str_contains((string) $account->signature_html, '<img'))
                                            <label class="inline-flex items-center gap-1.5 text-[11px] text-rose-600 dark:text-rose-400 font-medium cursor-pointer">
                                                <input type="checkbox" name="remove_signature_image" value="1" class="rounded border-slate-300">
                                                <span>Hapus gambar signature saat simpan</span>
                                            </label>
                                        @endif
                                    </div>
                                </div>
                                <div class="space-y-1.5">
                                    <span class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300">Pratinjau Signature Tersimpan</span>
                                    @php
                                        $sigPreviewInner = trim((string) $account->signature_html) !== ''
                                            ? app(\App\Services\Email\EmailCenterService::class)->buildDefaultSignatureHtml($account)
                                            : '<span style="color:#94a3b8;">Belum ada custom signature (menggunakan signature default perusahaan).</span>';
                                        $sigPreviewSrcdoc = '<!DOCTYPE html><html><head><meta charset="UTF-8"><style>body{margin:10px;font-family:-apple-system,BlinkMacSystemFont,"Segoe UI",Roboto,sans-serif;font-size:12px;color:#334155;background:#fff;}</style></head><body>' . $sigPreviewInner . '</body></html>';
                                    @endphp
                                    <iframe sandbox="" title="Pratinjau Signature {{ $account->name }}" class="w-full h-36 rounded-xl border border-black/10 dark:border-white/15 bg-white" srcdoc="{{ $sigPreviewSrcdoc }}"></iframe>
                                </div>
                            </div>
                            <div class="flex flex-wrap items-center justify-between gap-3">
                                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer">
                                    <input type="hidden" name="is_active" value="0">
                                    <input type="checkbox"
                                           name="is_active"
                                           value="1"
                                           :checked="isAccountActive('{{ $account->id }}')"
                                           @change="setLocalActive('{{ $account->id }}', $event.target.checked)"
                                           class="rounded border-slate-300">
                                    <span>Akun Aktif (dapat mengirim &amp; sinkronisasi email)</span>
                                </label>
                                <span class="text-[11px] text-slate-500 dark:text-slate-400">
                                    Izin Akses: <code class="font-mono">{{ $account->required_permission }}</code>
                                </span>
                            </div>
                        </div>

                        <!-- Action Footer -->
                        <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex flex-col-reverse sm:flex-row sm:items-center sm:justify-end gap-2.5">
                            <button type="button" @click="expandedId = null" class="btn-apple-gray !h-10 sm:!h-9 !px-4 !text-xs cursor-pointer">
                                Batal
                            </button>
                            <button type="submit" class="btn-apple-filled !h-10 sm:!h-9 !px-5 !text-xs cursor-pointer">
                                <i data-lucide="save" class="w-3.5 h-3.5"></i>
                                <span>Simpan Perubahan</span>
                            </button>
                        </div>
                    </form>

                    @if(!$isCoreAccount)
                        <div class="pt-2 flex justify-start">
                            <form action="{{ route('email-center.accounts.destroy', $account->id) }}"
                                  method="POST"
                                  data-confirm="Pindahkan akun email [{{ $account->name }}] ke Recycle Bin?">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="inline-flex items-center gap-1.5 text-xs font-semibold text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    <span>Hapus Akun Kustom Ini</span>
                                </button>
                            </form>
                        </div>
                    @endif
                </div>
            </div>
        @endforeach

        <div x-show="visibleCount() === 0" x-cloak class="p-8 text-center text-xs text-slate-500 dark:text-slate-400">
            Tidak ada akun email yang cocok dengan filter atau pencarian Anda.
        </div>
    </div>

    <!-- Modal Tambah Akun Email Baru (Full-Size & Mobile Adaptive Sheet) -->
    <div x-show="showAddAccountModal" x-cloak @keydown.escape.window="showAddAccountModal = false" role="dialog" aria-modal="true" aria-label="Tambah Akun Email Divisi Baru" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60" @click="showAddAccountModal = false"></div>
        <div class="relative z-10 w-full app-modal-dialog max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-5 text-xs shadow-2xl border border-black/[0.08] dark:border-white/[0.1]">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.08] dark:border-white/[0.1]">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Tambah Akun Email Divisi Baru</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Setiap akun terisolasi dengan kredensial SMTP/IMAP &amp; hak akses modul sendiri.</p>
                </div>
                <button type="button" @click="showAddAccountModal = false" aria-label="Tutup Modal Tambah Akun" class="btn-apple-gray !p-2 rounded-full cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>

            <form action="{{ route('email-center.accounts.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3.5">
                    <div>
                        <label for="ea_new_code" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kode Divisi *</label>
                        <input id="ea_new_code" type="text" name="code" required placeholder="cth: marketing" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label for="ea_new_required_permission" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Permission Modul *</label>
                        <input id="ea_new_required_permission" type="text" name="required_permission" required value="crm.view" placeholder="cth: crm.view" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div class="sm:col-span-2">
                        <label for="ea_new_name" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Divisi / Deskripsi Akun *</label>
                        <input id="ea_new_name" type="text" name="name" required placeholder="cth: Marketing & Penjualan" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="ea_new_email_address" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Alamat Email Pengirim *</label>
                        <input id="ea_new_email_address" type="email" name="email_address" required placeholder="marketing@domain.co.id" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="ea_new_display_name" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Display Name *</label>
                        <input id="ea_new_display_name" type="text" name="display_name" required placeholder="PT Agung Trans Marketing" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="ea_new_smtp_host" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">SMTP Host (Opsional)</label>
                        <input id="ea_new_smtp_host" type="text" name="smtp_host" placeholder="smtp.domain.co.id" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="ea_new_smtp_port" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">SMTP Port</label>
                        <input id="ea_new_smtp_port" type="number" step="any" name="smtp_port" value="587" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div class="sm:col-span-2 grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                        <div>
                            <label for="ea_new_signature_html" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Signature Email (Teks / HTML)</label>
                            <textarea id="ea_new_signature_html" name="signature_html" rows="2" placeholder="Hormat kami, ..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                        </div>
                        <div>
                            <label for="ea_new_signature_image" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Gambar / Logo Signature (Opsional)</label>
                            <input id="ea_new_signature_image" type="file" name="signature_image" accept="image/png,image/jpeg,image/webp,image/gif" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                        </div>
                    </div>
                </div>

                <label class="inline-flex items-center gap-2 text-xs font-semibold text-slate-700 dark:text-slate-200 cursor-pointer pt-1">
                    <input type="hidden" name="is_active" value="0">
                    <input type="checkbox" name="is_active" value="1" checked class="rounded border-slate-300">
                    <span>Langsung aktifkan akun setelah disimpan</span>
                </label>

                <div class="pt-3 border-t border-black/[0.08] dark:border-white/[0.1] flex flex-col-reverse sm:flex-row sm:justify-end gap-2.5">
                    <button type="button" @click="showAddAccountModal = false" class="btn-apple-gray !h-10 sm:!h-9 !px-4 cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-10 sm:!h-9 !px-5 cursor-pointer">Simpan Akun Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function emailAccountsManager() {
    const rawAccounts = @json($initialAccountsMeta);
    const stateMap = {};
    rawAccounts.forEach((a) => {
        stateMap[a.id] = {
            ...a,
            toggling: false,
        };
    });

    return {
        accounts: stateMap,
        expandedId: null,
        showAddAccountModal: false,
        statusFilter: 'all',
        searchQuery: '',
        statusMessage: '',
        statusOk: true,
        presetTips: {},
        testStates: {},

        isAccountActive(id) {
            return Boolean(this.accounts[id]?.is_active);
        },

        isToggling(id) {
            return Boolean(this.accounts[id]?.toggling);
        },

        setLocalActive(id, checked) {
            if (this.accounts[id]) {
                this.accounts[id].is_active = Boolean(checked);
            }
        },

        totalCount() {
            return Object.keys(this.accounts).length;
        },

        activeCount() {
            return Object.values(this.accounts).filter((a) => a.is_active).length;
        },

        inactiveCount() {
            return Object.values(this.accounts).filter((a) => !a.is_active).length;
        },

        imapCount() {
            return Object.values(this.accounts).filter((a) => a.is_imap_enabled).length;
        },

        matchesFilter(id) {
            const acc = this.accounts[id];
            if (!acc) return true;
            if (this.statusFilter === 'active' && !acc.is_active) return false;
            if (this.statusFilter === 'inactive' && acc.is_active) return false;
            const q = this.searchQuery.trim().toLowerCase();
            if (!q) return true;
            return acc.name.toLowerCase().includes(q)
                || acc.code.toLowerCase().includes(q)
                || acc.email.toLowerCase().includes(q);
        },

        visibleCount() {
            return Object.keys(this.accounts).filter((id) => this.matchesFilter(id)).length;
        },

        toggleExpand(id) {
            this.expandedId = this.expandedId === id ? null : id;
            this.$nextTick(() => {
                if (window.lucide && typeof window.lucide.createIcons === 'function') {
                    window.lucide.createIcons();
                }
            });
        },

        async toggleAccountStatus(id, url) {
            const acc = this.accounts[id];
            if (!acc || acc.toggling) return;

            const previous = Boolean(acc.is_active);
            const nextState = !previous;
            acc.toggling = true;
            acc.is_active = nextState;

            try {
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'Content-Type': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body: JSON.stringify({ is_active: nextState }),
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Gagal memperbarui status akun.');
                }
                acc.is_active = Boolean(data.is_active);
                this.statusOk = true;
                this.statusMessage = data.message;
            } catch (e) {
                acc.is_active = previous;
                this.statusOk = false;
                this.statusMessage = e.message || 'Terjadi kesalahan saat mengubah status akun.';
            } finally {
                acc.toggling = false;
            }
        },

        applyProviderPreset(id, provider) {
            const form = this.$refs['form_' + id];
            if (!form) return;
            const emailVal = (form.querySelector('[name="email_address"]')?.value || '').trim();
            const domain = emailVal.includes('@') ? emailVal.split('@')[1] : 'domainanda.co.id';
            const presets = {
                gmail: {
                    smtp_host: 'smtp.gmail.com', smtp_port: 587, smtp_encryption: 'tls',
                    imap_host: 'imap.gmail.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Gmail: Aktifkan 2FA lalu buat App Password 16 karakter di Google Account -> Security -> App Passwords.',
                },
                hostinger: {
                    smtp_host: 'smtp.hostinger.com', smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'imap.hostinger.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Hostinger Webmail: Gunakan alamat email lengkap sebagai username dan password akun Hostinger.',
                },
                cpanel: {
                    smtp_host: 'mail.' + domain, smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'mail.' + domain, imap_port: 993, imap_encryption: 'ssl',
                    tip: 'cPanel / Roundcube: Pastikan host mail.' + domain + ' aktif dengan SSL valid.',
                },
                outlook: {
                    smtp_host: 'smtp.office365.com', smtp_port: 587, smtp_encryption: 'tls',
                    imap_host: 'outlook.office365.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Microsoft 365 / Outlook: Pastikan Authenticated SMTP & IMAP diaktifkan pada M365 Admin Center.',
                },
                zoho: {
                    smtp_host: 'smtp.zoho.com', smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'imap.zoho.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Zoho Mail: Aktifkan akses IMAP di Zoho Mail Settings -> Mail Accounts -> IMAP Access.',
                },
            };
            const p = presets[provider];
            if (!p) return;
            const setVal = (name, val) => { const el = form.querySelector(`[name="${name}"]`); if (el) el.value = val; };
            const setCheck = (name, checked) => {
                const boxes = form.querySelectorAll(`input[type="checkbox"][name="${name}"]`);
                boxes.forEach((el) => { el.checked = checked; });
            };
            setCheck('is_custom_smtp', true);
            setCheck('is_imap_enabled', true);
            setVal('smtp_host', p.smtp_host);
            setVal('smtp_port', p.smtp_port);
            setVal('smtp_encryption', p.smtp_encryption);
            setVal('imap_host', p.imap_host);
            setVal('imap_port', p.imap_port);
            setVal('imap_encryption', p.imap_encryption);
            if (emailVal) {
                const smtpUser = form.querySelector('[name="smtp_username"]');
                const imapUser = form.querySelector('[name="imap_username"]');
                if (smtpUser && !smtpUser.value) smtpUser.value = emailVal;
                if (imapUser && !imapUser.value) imapUser.value = emailVal;
            }
            this.presetTips[id] = p.tip + ' Klik Simpan Perubahan lalu Test SMTP/IMAP.';
        },

        async runTest(id, url, label) {
            const form = this.$refs['form_' + id];
            if (!form) return;
            this.testStates[id] = { ok: true, message: 'Menguji koneksi ' + label + '...' };
            try {
                const formData = new FormData(form);
                const body = new URLSearchParams();
                for (const [k, v] of formData.entries()) {
                    if (k !== '_method') body.append(k, v);
                }
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    },
                    body,
                });
                const data = await res.json();
                this.testStates[id] = {
                    ok: Boolean(data.success),
                    message: (label + ': ') + (data.message || (res.ok ? 'OK' : 'Gagal')),
                };
            } catch (e) {
                this.testStates[id] = {
                    ok: false,
                    message: label + ' Error: ' + e.message,
                };
            }
        },
    };
}
</script>
@endsection

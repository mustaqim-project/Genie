@extends('layouts.app')

@section('title', 'Konfigurasi 5 Akun SMTP & IMAP - GENIE ERP')
@section('page_title', '5 Akun Email Divisi (SMTP & IMAP)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ showAddAccountModal: false }">
    <!-- Top Header -->
    <x-module-header
        title="Integrasi Akun Email Divisi Terisolasi"
        subtitle="Setiap akun memiliki kredensial SMTP & IMAP terenkripsi secara independen; Anda dapat menambah akun baru untuk divisi tambahan."
        badge="SMTP & IMAP"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Email Center', 'url' => route('email-center.index')],
            ['label' => 'Konfigurasi Akun SMTP & IMAP'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('email-center.index') }}" class="btn-apple-gray">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Kembali ke Inbox</span>
            </a>
            <button type="button" @click="showAddAccountModal = true" class="btn-apple-filled cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Akun Email</span>
            </button>
            <a href="{{ route('email-center.automations') }}" class="btn-apple-gray">
                <i data-lucide="workflow" class="w-4 h-4"></i>
                <span>Automation Rules</span>
            </a>
        </x-slot>
    </x-module-header>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif
    @if(session('error'))
        <div class="rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40 px-4 py-2.5 text-xs font-semibold text-rose-800 dark:text-rose-300">
            {{ session('error') }}
        </div>
    @endif

    <div class="grid grid-cols-1 xl:grid-cols-2 gap-4">
        @foreach($accounts as $account)
            <div x-data="accountTestPanel('{{ $account->id }}')"
                 class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 shadow-sm space-y-4">
                <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <div>
                        <div class="flex items-center gap-2">
                            <span class="px-2 py-0.5 rounded-lg text-[11px] font-bold uppercase bg-sky-600/12 text-sky-600 dark:text-sky-400">
                                {{ $account->code }}
                            </span>
                            <h2 class="text-sm font-bold text-slate-900 dark:text-white">{{ $account->name }}</h2>
                        </div>
                        <p class="text-[11px] text-slate-500 mt-0.5">
                            Permission: <code class="font-mono">{{ $account->required_permission }}</code>
                            &bull; Terakhir sync: {{ $account->last_synced_at ? $account->last_synced_at->format('d M Y H:i') : 'Belum pernah' }}
                        </p>
                    </div>
                    <div class="flex items-center gap-1.5">
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $account->is_active ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 text-slate-600' }}">
                            {{ $account->is_active ? 'AKTIF' : 'NONAKTIF' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $account->is_imap_enabled ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300' : 'bg-slate-100 dark:bg-white/10 text-slate-500' }}">
                            IMAP {{ $account->is_imap_enabled ? 'ON' : 'OFF' }}
                        </span>
                    </div>
                </div>

                <form x-ref="form" action="{{ route('email-center.accounts.update', $account->id) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    @method('PUT')

                    <!-- 1-Click Gmail / Webmail Provider Presets -->
                    <div class="rounded-xl bg-sky-50/70 dark:bg-sky-950/20 border border-sky-200/80 dark:border-sky-800/40 p-2.5 space-y-1.5">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <span class="text-[11px] font-bold text-sky-900 dark:text-sky-200">Preset Cepat SMTP &amp; IMAP:</span>
                            <div class="flex flex-wrap items-center gap-1">
                                <button type="button" @click="applyProviderPreset('gmail')" class="px-2 py-0.5 rounded-md bg-white dark:bg-white/10 border border-sky-200/80 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 cursor-pointer">Gmail / Workspace</button>
                                <button type="button" @click="applyProviderPreset('hostinger')" class="px-2 py-0.5 rounded-md bg-white dark:bg-white/10 border border-sky-200/80 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 cursor-pointer">Hostinger Webmail</button>
                                <button type="button" @click="applyProviderPreset('cpanel')" class="px-2 py-0.5 rounded-md bg-white dark:bg-white/10 border border-sky-200/80 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 cursor-pointer">cPanel / Roundcube</button>
                                <button type="button" @click="applyProviderPreset('outlook')" class="px-2 py-0.5 rounded-md bg-white dark:bg-white/10 border border-sky-200/80 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 cursor-pointer">Outlook / M365</button>
                                <button type="button" @click="applyProviderPreset('zoho')" class="px-2 py-0.5 rounded-md bg-white dark:bg-white/10 border border-sky-200/80 dark:border-white/15 text-[11px] font-semibold text-slate-700 dark:text-slate-200 hover:bg-sky-100 cursor-pointer">Zoho Mail</button>
                            </div>
                        </div>
                        <p x-show="presetTip" x-cloak x-text="presetTip" class="text-[11px] text-sky-800 dark:text-sky-300 font-medium"></p>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Alamat Email Pengirim</label>
                            <input type="email" name="email_address" value="{{ $account->email_address }}" required class="input-apple !h-9 !text-xs w-full">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Pengirim (Display Name)</label>
                            <input type="text" name="display_name" value="{{ $account->display_name }}" required class="input-apple !h-9 !text-xs w-full">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Reply-To Default</label>
                            <input type="email" name="reply_to" value="{{ $account->reply_to }}" class="input-apple !h-9 !text-xs w-full">
                        </div>
                        <div>
                            <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Default Template</label>
                            <select name="default_template_id" class="input-apple !h-9 !text-xs w-full">
                                <option value="">-- Tidak ada default --</option>
                                @foreach($templates as $tpl)
                                    <option value="{{ $tpl->id }}" {{ $account->default_template_id === $tpl->id ? 'selected' : '' }}>
                                        [{{ strtoupper($tpl->division ?: $tpl->category) }}] {{ $tpl->name }}
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <!-- Outbound SMTP Config -->
                    <div class="rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.07] p-3 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold tracking-normal text-slate-700 dark:text-slate-200">Outbound SMTP</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="is_custom_smtp" value="1" {{ $account->is_custom_smtp ? 'checked' : '' }} class="rounded border-slate-300">
                                <span>Gunakan Custom SMTP Akun Ini</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <input type="text" name="smtp_host" value="{{ $account->smtp_host }}" placeholder="smtp.domain.co.id" class="input-apple !h-8 !text-xs sm:col-span-2">
                            <div class="flex gap-1.5">
                                <input type="number" step="any" name="smtp_port" value="{{ $account->smtp_port ?? 587 }}" placeholder="587" class="input-apple !h-8 !text-xs w-20">
                                <select name="smtp_encryption" class="input-apple !h-8 !py-1 !text-xs flex-1">
                                    <option value="tls" {{ $account->smtp_encryption === 'tls' ? 'selected' : '' }}>TLS</option>
                                    <option value="ssl" {{ $account->smtp_encryption === 'ssl' ? 'selected' : '' }}>SSL</option>
                                    <option value="none" {{ $account->smtp_encryption === 'none' ? 'selected' : '' }}>None</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" name="smtp_username" value="{{ $account->smtp_username }}" placeholder="Username SMTP" class="input-apple !h-8 !text-xs">
                            <input type="password" name="smtp_password" value="" autocomplete="new-password"
                                   placeholder="{{ $account->smtp_password ? 'Tersimpan (kosongkan jika tidak diubah)' : 'Password / App Password SMTP' }}"
                                   class="input-apple !h-8 !text-xs">
                        </div>
                    </div>

                    <!-- Inbound IMAP Config -->
                    <div class="rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.07] p-3 space-y-2.5">
                        <div class="flex items-center justify-between">
                            <span class="text-[11px] font-bold tracking-normal text-slate-700 dark:text-slate-200">Inbound IMAP</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="is_imap_enabled" value="1" {{ $account->is_imap_enabled ? 'checked' : '' }} class="rounded border-slate-300">
                                <span>Aktifkan Sync IMAP</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <input type="text" name="imap_host" value="{{ $account->imap_host }}" placeholder="imap.domain.co.id" class="input-apple !h-8 !text-xs sm:col-span-2">
                            <div class="flex gap-1.5">
                                <input type="number" step="any" name="imap_port" value="{{ $account->imap_port ?? 993 }}" placeholder="993" class="input-apple !h-8 !text-xs w-20">
                                <select name="imap_encryption" class="input-apple !h-8 !py-1 !text-xs flex-1">
                                    <option value="ssl" {{ $account->imap_encryption === 'ssl' ? 'selected' : '' }}>SSL</option>
                                    <option value="tls" {{ $account->imap_encryption === 'tls' ? 'selected' : '' }}>TLS</option>
                                    <option value="none" {{ $account->imap_encryption === 'none' ? 'selected' : '' }}>None</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <input type="text" name="imap_username" value="{{ $account->imap_username }}" placeholder="Username IMAP" class="input-apple !h-8 !text-xs">
                            <input type="password" name="imap_password" value="" autocomplete="new-password"
                                   placeholder="{{ $account->imap_password ? 'Tersimpan (kosongkan jika tidak diubah)' : 'Password / App Password IMAP' }}"
                                   class="input-apple !h-8 !text-xs">
                            <input type="text" name="imap_inbox_folder" value="{{ $account->imap_inbox_folder ?: 'INBOX' }}" placeholder="Folder Inbox (INBOX)" class="input-apple !h-8 !text-xs font-mono">
                        </div>
                    </div>

                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Signature Email (HTML / Teks)</label>
                        <textarea name="signature_html" rows="2" class="input-apple !py-1.5 !text-xs w-full">{{ $account->signature_html }}</textarea>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <div class="flex flex-wrap items-center gap-2">
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300 mr-2">
                                <input type="checkbox" name="is_active" value="1" {{ $account->is_active ? 'checked' : '' }} class="rounded border-slate-300">
                                <span>Akun Aktif</span>
                            </label>
                            <button type="button" @click="runTest('{{ route('email-center.accounts.test-smtp', $account->id) }}', 'SMTP')"
                                    class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                                Test SMTP
                            </button>
                            <button type="button" @click="runTest('{{ route('email-center.accounts.test-imap', $account->id) }}', 'IMAP')"
                                    class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                                Test IMAP
                            </button>
                        </div>
                        <button type="submit" class="btn-apple-filled !h-8 !px-4 !text-xs">
                            <i data-lucide="save" class="w-3.5 h-3.5"></i> Simpan Akun
                        </button>
                    </div>

                    <div x-show="testMessage" x-cloak
                         :class="testOk ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/30 dark:text-emerald-300 dark:border-emerald-800/40' : 'bg-rose-50 text-rose-700 border-rose-200 dark:bg-rose-950/30 dark:text-rose-300 dark:border-rose-800/40'"
                         class="p-2.5 rounded-xl border text-[11px] font-semibold" x-text="testMessage">
                    </div>
                </form>
            </div>
        @endforeach
    </div>

    <!-- Modal Tambah Akun Email Baru (Dinamis) -->
    <div x-show="showAddAccountModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAddAccountModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/10">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Akun Email Divisi Baru</h3>
                <button type="button" @click="showAddAccountModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('email-center.accounts.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-2">
                    <input type="text" name="code" required placeholder="Kode (cth: marketing) *" class="input-apple !h-9 !text-xs font-mono">
                    <input type="text" name="required_permission" required value="crm.view" placeholder="Permission (cth: crm.view) *" class="input-apple !h-9 !text-xs font-mono">
                </div>
                <input type="text" name="name" required placeholder="Nama Divisi / Akun *" class="input-apple !h-9 !text-xs w-full">
                <div class="grid grid-cols-2 gap-2">
                    <input type="email" name="email_address" required placeholder="Email (marketing@...) *" class="input-apple !h-9 !text-xs">
                    <input type="text" name="display_name" required placeholder="Display Name *" class="input-apple !h-9 !text-xs">
                </div>
                <div class="grid grid-cols-3 gap-2">
                    <input type="text" name="smtp_host" placeholder="SMTP Host (opsional)" class="input-apple !h-9 !text-xs col-span-2">
                    <input type="number" step="any" name="smtp_port" value="587" class="input-apple !h-9 !text-xs font-mono">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddAccountModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Akun Baru</button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
function accountTestPanel(accountId) {
    return {
        testMessage: '',
        testOk: false,
        presetTip: '',
        applyProviderPreset(provider) {
            const form = this.$refs.form;
            if (!form) return;
            const emailVal = (form.querySelector('[name="email_address"]')?.value || '').trim();
            const domain = emailVal.includes('@') ? emailVal.split('@')[1] : 'domainanda.co.id';
            const presets = {
                gmail: {
                    smtp_host: 'smtp.gmail.com', smtp_port: 587, smtp_encryption: 'tls',
                    imap_host: 'imap.gmail.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Gmail: Aktifkan 2FA lalu buat App Password 16 karakter di Google Account -> Security -> App Passwords untuk password SMTP & IMAP.'
                },
                hostinger: {
                    smtp_host: 'smtp.hostinger.com', smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'imap.hostinger.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Hostinger Webmail: Gunakan alamat email lengkap sebagai username dan password akun email Hostinger Anda.'
                },
                cpanel: {
                    smtp_host: 'mail.' + domain, smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'mail.' + domain, imap_port: 993, imap_encryption: 'ssl',
                    tip: 'cPanel / Roundcube: Pastikan host mail.' + domain + ' aktif dengan SSL valid, atau sesuaikan hostname server cPanel Anda.'
                },
                outlook: {
                    smtp_host: 'smtp.office365.com', smtp_port: 587, smtp_encryption: 'tls',
                    imap_host: 'outlook.office365.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Microsoft 365 / Outlook: Pastikan Authenticated SMTP & IMAP diaktifkan pada Microsoft 365 Admin Center.'
                },
                zoho: {
                    smtp_host: 'smtp.zoho.com', smtp_port: 465, smtp_encryption: 'ssl',
                    imap_host: 'imap.zoho.com', imap_port: 993, imap_encryption: 'ssl',
                    tip: 'Zoho Mail: Aktifkan akses IMAP di Zoho Mail Settings -> Mail Accounts -> IMAP Access.'
                },
            };
            const p = presets[provider];
            if (!p) return;
            const setVal = (name, val) => { const el = form.querySelector(`[name="${name}"]`); if (el) el.value = val; };
            const setCheck = (name, checked) => { const el = form.querySelector(`[name="${name}"]`); if (el) el.checked = checked; };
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
            this.presetTip = p.tip + ' Klik Simpan Akun lalu Test SMTP/IMAP.';
        },
        async runTest(url, label) {
            this.testMessage = 'Menguji koneksi ' + label + '...';
            this.testOk = true;
            try {
                const formData = new FormData(this.$refs.form);
                const body = new URLSearchParams();
                for (const [k, v] of formData.entries()) {
                    if (k !== '_method') body.append(k, v);
                }
                const res = await fetch(url, {
                    method: 'POST',
                    headers: {
                        'Accept': 'application/json',
                        'X-Requested-With': 'XMLHttpRequest',
                    },
                    body,
                });
                const data = await res.json();
                this.testOk = Boolean(data.success);
                this.testMessage = (label + ': ') + (data.message || (res.ok ? 'OK' : 'Gagal'));
            } catch (e) {
                this.testOk = false;
                this.testMessage = label + ' Error: ' + e.message;
            }
        }
    };
}
</script>
@endsection

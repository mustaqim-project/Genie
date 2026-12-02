@extends('layouts.app')

@section('title', 'Konfigurasi 5 Akun SMTP & IMAP - GENIE ERP')
@section('page_title', '5 Akun Email Divisi (SMTP & IMAP)')

@section('content')
<div class="space-y-4">
    <!-- Top Header -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-3">
        <div>
            <div class="flex items-center gap-2 text-[11px] font-semibold text-slate-400 uppercase tracking-wider">
                <a href="{{ route('email-center.index') }}" class="hover:text-sky-600 dark:hover:text-sky-400">Email Center</a>
                <span>/</span>
                <span class="text-sky-600 dark:text-sky-400">Konfigurasi 5 Akun SMTP &amp; IMAP</span>
            </div>
            <h1 class="text-lg font-bold text-slate-900 dark:text-white mt-1">
                Integrasi 5 Akun Email Terisolasi (Finance, Document, Traffic, HRM, DO)
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Setiap akun memiliki kredensial SMTP &amp; IMAP terenkripsi secara independen. Password yang sudah tersimpan tidak pernah ditampilkan kembali.
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('email-center.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Kembali ke Inbox
            </a>
            <a href="{{ route('email-center.automations') }}" class="btn-apple-filled !h-9 !px-3.5 !text-xs">
                <i data-lucide="workflow" class="w-3.5 h-3.5"></i> Automation Rules
            </a>
        </div>
    </div>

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
                            <span class="px-2 py-0.5 rounded-lg text-[10px] font-bold uppercase bg-sky-600/12 text-sky-600 dark:text-sky-400">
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
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $account->is_active ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 text-slate-600' }}">
                            {{ $account->is_active ? 'AKTIF' : 'NONAKTIF' }}
                        </span>
                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ $account->is_imap_enabled ? 'bg-blue-500/15 text-blue-700 dark:text-blue-300' : 'bg-slate-100 dark:bg-white/10 text-slate-500' }}">
                            IMAP {{ $account->is_imap_enabled ? 'ON' : 'OFF' }}
                        </span>
                    </div>
                </div>

                <form x-ref="form" action="{{ route('email-center.accounts.update', $account->id) }}" method="POST" class="space-y-3 text-xs">
                    @csrf
                    @method('PUT')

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
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Outbound SMTP</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="is_custom_smtp" value="1" {{ $account->is_custom_smtp ? 'checked' : '' }} class="rounded border-slate-300">
                                <span>Gunakan Custom SMTP Akun Ini</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <input type="text" name="smtp_host" value="{{ $account->smtp_host }}" placeholder="smtp.domain.co.id" class="input-apple !h-8 !text-xs sm:col-span-2">
                            <div class="flex gap-1.5">
                                <input type="number" name="smtp_port" value="{{ $account->smtp_port ?? 587 }}" placeholder="587" class="input-apple !h-8 !text-xs w-20">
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
                            <span class="text-[11px] font-bold uppercase tracking-wider text-slate-700 dark:text-slate-200">Inbound IMAP</span>
                            <label class="inline-flex items-center gap-1.5 text-[11px] font-semibold text-slate-600 dark:text-slate-300">
                                <input type="checkbox" name="is_imap_enabled" value="1" {{ $account->is_imap_enabled ? 'checked' : '' }} class="rounded border-slate-300">
                                <span>Aktifkan Sync IMAP</span>
                            </label>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                            <input type="text" name="imap_host" value="{{ $account->imap_host }}" placeholder="imap.domain.co.id" class="input-apple !h-8 !text-xs sm:col-span-2">
                            <div class="flex gap-1.5">
                                <input type="number" name="imap_port" value="{{ $account->imap_port ?? 993 }}" placeholder="993" class="input-apple !h-8 !text-xs w-20">
                                <select name="imap_encryption" class="input-apple !h-8 !py-1 !text-xs flex-1">
                                    <option value="ssl" {{ $account->imap_encryption === 'ssl' ? 'selected' : '' }}>SSL</option>
                                    <option value="tls" {{ $account->imap_encryption === 'tls' ? 'selected' : '' }}>TLS</option>
                                    <option value="none" {{ $account->imap_encryption === 'none' ? 'selected' : '' }}>None</option>
                                </select>
                            </div>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <input type="text" name="imap_username" value="{{ $account->imap_username }}" placeholder="Username IMAP" class="input-apple !h-8 !text-xs">
                            <input type="password" name="imap_password" value="" autocomplete="new-password"
                                   placeholder="{{ $account->imap_password ? 'Tersimpan (kosongkan jika tidak diubah)' : 'Password / App Password IMAP' }}"
                                   class="input-apple !h-8 !text-xs">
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
</div>

<script>
function accountTestPanel(accountId) {
    return {
        testMessage: '',
        testOk: false,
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

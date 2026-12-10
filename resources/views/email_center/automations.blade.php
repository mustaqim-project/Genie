@extends('layouts.app')

@section('title', 'Email Automation Rules & Guardrails - GENIE ERP')
@section('page_title', 'Otomasi Email Aman & Approval Gate')

@section('content')
<div x-data="{ showCreateModal: false, editRule: null }" class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <!-- Top Header -->
    <x-module-header
        title="Otomasi Email Multi-Modul"
        subtitle="Seluruh aturan baru dan rule bawaan dimulai dalam keadaan NONAKTIF agar tidak mengirim email ke eksternal secara tidak sengaja sebelum diuji (Rate-Limit, Idempotency & Approval Gate)."
        badge="Guardrails"
        badge-tone="purple"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Email Center', 'url' => route('email-center.index')],
            ['label' => 'Automation Rules'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('email-center.index') }}" class="btn-apple-gray">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Email Center</span>
            </a>
            <a href="{{ route('email-center.accounts') }}" class="btn-apple-gray">
                <i data-lucide="server-cog" class="w-4 h-4"></i>
                <span>5 Akun Email</span>
            </a>
            <button type="button" @click="showCreateModal = true" class="btn-apple-filled cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Rule</span>
            </button>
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

    <!-- Rules Table -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
            <h2 class="text-xs font-bold tracking-normal text-slate-700 dark:text-slate-200">
                Daftar Aturan Otomasi ({{ $rules->count() }})
            </h2>
            <span class="text-[11px] text-slate-400">Anti-duplicate SHA1 Idempotency &amp; Hourly Throttle aktif otomatis</span>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-[11px] tracking-normal text-slate-500">
                    <tr>
                        <th class="px-4 py-2.5">Nama Rule &amp; Event</th>
                        <th class="px-4 py-2.5">Modul / Akun</th>
                        <th class="px-4 py-2.5">Template</th>
                        <th class="px-4 py-2.5">Safety Guard</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @foreach($rules as $rule)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                            <td class="px-4 py-3">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $rule->name }}</div>
                                <div class="text-[11px] font-mono text-slate-400 mt-0.5">{{ $rule->trigger_event }} ({{ $rule->code }})</div>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded bg-blue-500/10 text-blue-700 dark:text-blue-300 font-bold uppercase text-[11px]">
                                    {{ $rule->source_module }}
                                </span>
                                <div class="text-[11px] text-slate-500 mt-1">{{ $rule->account->email_address ?? '-' }}</div>
                            </td>
                            <td class="px-4 py-3 text-slate-700 dark:text-slate-200">
                                {{ $rule->template->name ?? '-' }}
                            </td>
                            <td class="px-4 py-3 text-[11px] text-slate-600 dark:text-slate-300 space-y-1">
                                <div>Limit: <strong>{{ $rule->rate_limit_per_hour }}/jam</strong></div>
                                <form action="{{ route('email-center.automations.toggle-approval', $rule->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="inline-flex items-center gap-1 px-2 py-0.5 rounded-md text-[11px] font-bold border transition-colors {{ $rule->requires_approval ? 'bg-amber-500/12 text-amber-700 dark:text-amber-300 border-amber-500/25' : 'bg-sky-500/12 text-sky-700 dark:text-sky-300 border-sky-500/25' }}">
                                        {{ $rule->requires_approval ? 'Wajib Approval (Approve = Kirim)' : 'Otomatis Tanpa Antrian' }}
                                    </button>
                                </form>
                            </td>
                            <td class="px-4 py-3">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $rule->is_active ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">
                                    {{ $rule->is_active ? 'AKTIF' : 'NONAKTIF' }}
                                </span>
                            </td>
                            <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                                <button type="button" @click="editRule = {{ \Illuminate\Support\Js::from(['id'=>$rule->id,'name'=>$rule->name,'source_module'=>$rule->source_module,'trigger_event'=>$rule->trigger_event,'email_account_id'=>$rule->email_account_id,'template_id'=>$rule->template_id,'recipient_mode'=>$rule->recipient_mode,'rate_limit_per_hour'=>$rule->rate_limit_per_hour]) }}" class="btn-apple-gray !h-8 !px-2.5 !text-[11px]">Edit</button>
                                <form action="{{ route('email-center.automations.toggle', $rule->id) }}" method="POST" class="inline">
                                    @csrf
                                    <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-[11px]">
                                        {{ $rule->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                    </button>
                                </form>
                                @can('setting.manage')
                                <form action="{{ route('email-center.automations.destroy', $rule->id) }}" method="POST" class="inline" onsubmit="return confirmSweetAlert(event, 'Hapus rule otomasi {{ addslashes($rule->name) }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf @method('DELETE')
                                    <button type="submit" class="btn-apple-gray !h-8 !px-2.5 !text-[11px] !text-rose-600">Hapus</button>
                                </form>
                                @endcan
                            </td>
                        </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>

    <!-- Execution & Pending Approval Logs -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-sm">
        <div class="px-4 py-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-xs font-bold tracking-normal text-slate-700 dark:text-slate-200">
                Riwayat Eksekusi &amp; Antrian Approval ({{ $logs->count() }})
            </h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-xs text-left">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-[11px] tracking-normal text-slate-500">
                    <tr>
                        <th class="px-4 py-2.5">Waktu</th>
                        <th class="px-4 py-2.5">Rule / Event</th>
                        <th class="px-4 py-2.5">Penerima</th>
                        <th class="px-4 py-2.5">Status</th>
                        <th class="px-4 py-2.5">Catatan</th>
                        <th class="px-4 py-2.5 text-right">Approval</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($logs as $log)
                        <tr>
                            <td class="px-4 py-2.5 font-mono text-[11px] text-slate-400">{{ $log->created_at->format('d M Y H:i') }}</td>
                            <td class="px-4 py-2.5">
                                <div class="font-semibold text-slate-800 dark:text-white">{{ $log->rule->name ?? '-' }}</div>
                                <div class="text-[11px] font-mono text-slate-400">{{ $log->trigger_event }}</div>
                            </td>
                            <td class="px-4 py-2.5">{{ $log->recipient ?: '-' }}</td>
                            <td class="px-4 py-2.5">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ $log->status === 'SENT' ? 'bg-emerald-500/15 text-emerald-700' : ($log->status === 'PENDING_APPROVAL' ? 'bg-amber-500/15 text-amber-700' : ($log->status === 'FAILED' ? 'bg-rose-500/15 text-rose-700' : 'bg-slate-200 text-slate-600')) }}">
                                    {{ $log->status }}
                                </span>
                            </td>
                            <td class="px-4 py-2.5 text-[11px] text-slate-500">{{ $log->error_message ?: ($log->entity_id ? 'Entity: ' . $log->entity_id : '-') }}</td>
                            <td class="px-4 py-2.5 text-right">
                                @if($log->status === 'PENDING_APPROVAL')
                                    <div class="inline-flex items-center gap-1.5">
                                        <form action="{{ route('email-center.automations.approve-log', $log->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn-apple-filled !h-7 !px-3 !text-[11px]">Setujui &amp; Kirim</button>
                                        </form>
                                        <form action="{{ route('email-center.automations.reject-log', $log->id) }}" method="POST" class="inline">
                                            @csrf
                                            <button type="submit" class="btn-apple-gray !h-7 !px-2.5 !text-[11px] !text-rose-600">Tolak</button>
                                        </form>
                                    </div>
                                @else
                                    <span class="text-[11px] text-slate-400">-</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="px-4 py-8 text-center text-xs text-slate-400">Belum ada riwayat eksekusi otomasi email.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Create Rule Modal -->
    <div x-show="showCreateModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md" @click="showCreateModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Rule Otomasi Email</h3>
                <button type="button" @click="showCreateModal = false" class="btn-apple-gray !p-1.5 rounded-full">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('email-center.automations.store') }}" method="POST" class="space-y-3 text-xs">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold mb-1">Nama Aturan</label>
                    <input type="text" name="name" required placeholder="Contoh: Pengingat Invoice Jatuh Tempo" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Modul Sumber</label>
                        <select name="source_module" class="input-apple !h-9 !text-xs w-full" required>
                            <option value="finance">Finance</option>
                            <option value="document">Document / Pabean</option>
                            <option value="traffic">Traffic / Pelabuhan</option>
                            <option value="hrm">HRM / Kepegawaian</option>
                            <option value="do">DO / Pelayaran</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Trigger Event</label>
                        <input type="text" name="trigger_event" required placeholder="invoice.overdue" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Akun Pengirim</label>
                        <select name="email_account_id" class="input-apple !h-9 !text-xs w-full" required>
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->code }})</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Template Email</label>
                        <select name="template_id" class="input-apple !h-9 !text-xs w-full" required>
                            @foreach($templates as $tpl)
                                <option value="{{ $tpl->id }}">{{ $tpl->name }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Mode Penerima</label>
                        <select name="recipient_mode" class="input-apple !h-9 !text-xs w-full" required>
                            <option value="entity_contact">Kontak Entitas (Klien/Vendor/Pegawai)</option>
                            <option value="custom">Email Khusus (Custom)</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Rate Limit / Jam</label>
                        <input type="number" step="any" name="rate_limit_per_hour" value="60" min="1" max="500" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div>
                    <label class="block text-[11px] font-semibold mb-1">Custom Recipients (jika Mode Custom)</label>
                    <input type="text" name="custom_recipients" placeholder="tim@perusahaan.co.id" class="input-apple !h-9 !text-xs w-full">
                </div>
                <label class="inline-flex items-center gap-2 text-xs">
                    <input type="checkbox" name="requires_approval" value="1" checked class="rounded border-slate-300">
                    <span>Wajibkan persetujuan manual (PENDING_APPROVAL) sebelum email keluar</span>
                </label>

                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showCreateModal = false" class="btn-apple-gray !h-9 !px-3.5 !text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Simpan Rule (Nonaktif)</button>
                </div>
            </form>
        </div>
    </div>

    <template x-if="editRule">
        <div class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-4">
            <div class="fixed inset-0 bg-black/55 backdrop-blur-md" @click="editRule = null"></div>
            <div class="relative z-10 w-full sm:max-w-2xl max-h-[94vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.10] rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-3 text-xs shadow-2xl">
                <h3 class="text-sm font-semibold text-black dark:text-white">Edit Rule Otomasi Email</h3>
                <form :action="'/email-center/automations/' + editRule.id" method="POST" class="space-y-3">@csrf @method('PUT')
                    <input type="text" name="name" x-model="editRule.name" required class="input-apple !h-9 !text-xs w-full">
                    <div class="grid grid-cols-2 gap-2">
                        <input type="text" name="source_module" x-model="editRule.source_module" required class="input-apple !h-9 !text-xs">
                        <input type="text" name="trigger_event" x-model="editRule.trigger_event" required class="input-apple !h-9 !text-xs">
                    </div>
                    <div class="grid grid-cols-2 gap-2">
                        <select name="email_account_id" x-model="editRule.email_account_id" class="input-apple !h-9 !text-xs">
                            @foreach($accounts as $acc)<option value="{{ $acc->id }}">{{ $acc->name }}</option>@endforeach
                        </select>
                        <select name="template_id" x-model="editRule.template_id" class="input-apple !h-9 !text-xs">
                            @foreach($templates as $tpl)<option value="{{ $tpl->id }}">{{ $tpl->name }}</option>@endforeach
                        </select>
                    </div>
                    <input type="hidden" name="recipient_mode" x-model="editRule.recipient_mode">
                    <input type="number" step="any" name="rate_limit_per_hour" x-model="editRule.rate_limit_per_hour" min="1" max="500" class="input-apple !h-9 !text-xs w-full">
                    <div class="flex justify-end gap-2"><button type="button" @click="editRule = null" class="btn-apple-gray">Batal</button><button type="submit" class="btn-apple-filled">Simpan</button></div>
                </form>
            </div>
        </div>
    </template>
</div>
@endsection

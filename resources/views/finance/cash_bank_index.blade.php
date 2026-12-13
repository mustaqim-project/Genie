@extends('layouts.app')

@section('title', 'Cash & Bank (Treasury)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ 
         activeTab: 'mutasi', 
         showTrxModal: false, 
         showTransferModal: false, 
         showAccountModal: false,
         showEditAccountModal: false,
         editAcc: { id: '', name: '', bank: '', account_no: '', coa_account_id: '' }
     }"
     @keydown.escape.window="showTrxModal = false; showTransferModal = false; showAccountModal = false; showEditAccountModal = false">

    <x-module-header
        title="Cash & Bank (Treasury)"
        subtitle="Pantau saldo multi-rekening, mutasi kas real-time, pindah buku antar-bank, dan rekonsiliasi rekening koran."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Cash & Bank'],
        ]"
    >
        <x-slot name="actions">
            <x-action-menu label="Lainnya" size="md" :width="215">
                <a href="{{ route('finance.cash-bank.recon.index') }}" class="action-menu-item">
                    <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Rekonsiliasi Bank</span>
                </a>
                <a href="{{ route('finance.approvals') }}" class="action-menu-item">
                    <i data-lucide="check-square" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Pusat Persetujuan</span>
                </a>
                <a href="{{ route('finance.reports') }}" class="action-menu-item">
                    <i data-lucide="bar-chart-3" class="w-3.5 h-3.5 text-indigo-600 shrink-0"></i>
                    <span>Laporan Finance</span>
                </a>
                @can('finance.manage')
                <div class="action-menu-divider"></div>
                <button type="button" @click="showTransferModal = true; open = false" class="action-menu-item">
                    <i data-lucide="arrow-left-right" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Pindah Buku</span>
                </button>
                <button type="button" @click="showAccountModal = true; open = false" class="action-menu-item">
                    <i data-lucide="landmark" class="w-3.5 h-3.5 text-emerald-600 shrink-0"></i>
                    <span>Buka Rekening Baru</span>
                </button>
                @endcan
            </x-action-menu>
            @can('finance.manage')
            <button type="button" @click="showTrxModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                <span>Catat Mutasi Kas</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    {{-- Unified Seamless Metric Strip --}}
    <section aria-label="Ringkasan Likuiditas Kas dan Bank"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Total Likuiditas Kas &amp; Bank</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">Rp {{ number_format($totalLiquidity, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Saldo aktif seluruh rekening</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Kas Masuk Bulan Ini</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ ($totalInThisMonth ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($totalInThisMonth, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Pelunasan invoice &amp; setoran</div>
            </div>

            <div class="p-4 sm:p-5">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Kas Keluar Bulan Ini</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ ($totalOutThisMonth ?? 0) > 0 ? 'text-rose-600 dark:text-rose-400' : 'text-slate-900 dark:text-white' }}">Rp {{ number_format($totalOutThisMonth, 0, ',', '.') }}</span>
                <div class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Pencairan vendor &amp; talangan</div>
            </div>

            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <span class="text-slate-500 dark:text-slate-400 font-semibold block text-[11px] mb-1">Rekening Kas/Bank</span>
                <span class="text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ $accounts->count() }} <span class="text-xs font-sans font-semibold text-slate-500 dark:text-slate-400">Rekening</span></span>
                <div class="mt-1 text-[11px] text-[#0284c7] dark:text-[#38bdf8] font-medium">Bank Mandiri, BCA &amp; Kas Kecil</div>
            </div>
        </div>
    </section>

    {{-- Unified Strip Rekening Per Bank --}}
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            @foreach($accounts as $acc)
                <div class="p-4 sm:p-5 flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1.5">
                            <span class="text-[11px] font-bold text-[#0284c7] dark:text-[#38bdf8]">{{ $acc->bank }}</span>
                            <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400 tabular-nums">{{ $acc->transactions->count() }} Mutasi</span>
                        </div>
                        <div class="font-bold text-slate-900 dark:text-white text-sm">{{ $acc->name }}</div>
                        <div class="font-mono text-xs text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">{{ $acc->account_no }}</div>
                    </div>
                    <div class="mt-3 pt-2.5 border-t border-black/[0.05] dark:border-white/[0.06] flex items-baseline justify-between">
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Saldo Saat Ini</span>
                        <span class="text-base font-mono font-semibold text-slate-900 dark:text-white tabular-nums">
                            Rp {{ number_format($acc->current_balance, 0, ',', '.') }}
                        </span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- Segmented Tab Switcher -->
    <div class="inline-flex p-1 rounded-xl bg-black/[0.05] dark:bg-white/[0.08] text-xs font-semibold">
        <button type="button" @click="activeTab = 'mutasi'"
                :class="activeTab === 'mutasi' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors flex items-center gap-2 cursor-pointer">
            <span>Buku Mutasi Kas &amp; Bank</span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">({{ $transactions->total() }})</span>
        </button>
        <button type="button" @click="activeTab = 'accounts'"
                :class="activeTab === 'accounts' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-0 py-2 px-4 rounded-lg transition-colors flex items-center gap-2 cursor-pointer">
            <span>Daftar Rekening Bank</span>
            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">({{ $accounts->count() }})</span>
        </button>
    </div>

    <!-- TAB 1: BUKU MUTASI TRANSAKSI -->
    <div x-show="activeTab === 'mutasi'" class="space-y-4">
        <!-- Filter Bar -->
        <div class="bg-white dark:bg-[#1C1C1E] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] text-xs">
            <form action="{{ route('finance.cash-bank.index') }}" method="GET" class="flex flex-col sm:flex-row items-stretch sm:items-center justify-between gap-3">
                <div class="flex items-center gap-2 w-full sm:w-auto flex-wrap">
                    <select name="account_id" aria-label="Filter rekening kas atau bank" onchange="this.form.submit()" 
                            class="px-3 py-2 bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 dark:text-white rounded-xl focus:outline-none">
                        <option value="ALL" {{ request('account_id') === 'ALL' || !request('account_id') ? 'selected' : '' }}>Semua Rekening Bank</option>
                        @foreach($accounts as $acc)
                            <option value="{{ $acc->id }}" {{ request('account_id') === $acc->id ? 'selected' : '' }}>
                                {{ $acc->name }} ({{ $acc->bank }})
                            </option>
                        @endforeach
                    </select>

                    <select name="direction" aria-label="Filter arah arus kas" onchange="this.form.submit()" 
                            class="px-3 py-2 bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 dark:text-white rounded-xl focus:outline-none">
                        <option value="" {{ !request('direction') ? 'selected' : '' }}>Semua Arus Kas</option>
                        <option value="IN" {{ request('direction') === 'IN' ? 'selected' : '' }}>Kas Masuk (+) Saja</option>
                        <option value="OUT" {{ request('direction') === 'OUT' ? 'selected' : '' }}>Kas Keluar (-) Saja</option>
                    </select>
                </div>

                <div class="flex items-center gap-2 w-full sm:w-72">
                    <input type="text" name="search" aria-label="Cari uraian transaksi atau referensi" value="{{ request('search') }}" placeholder="Cari uraian transaksi / ref..."
                           class="w-full px-3 py-2 bg-slate-50 dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 dark:text-white rounded-xl focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                    <button type="submit" class="btn-apple-filled !h-9 !px-3.5">Cari</button>
                </div>
            </form>
        </div>

        <!-- Table Mutasi -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
            <div class="table-responsive relative">
                <table class="w-full text-left border-separate border-spacing-0 min-w-max whitespace-nowrap">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Tanggal &amp; Ref</th>
                            <th class="py-3 px-4">Rekening Kas / Bank</th>
                            <th class="py-3 px-4">Uraian Transaksi</th>
                            <th class="py-3 px-4 text-right">Kas Masuk (IDR)</th>
                            <th class="py-3 px-4 text-right">Kas Keluar (IDR)</th>
                            <th class="py-3 px-4 text-center">Rekonsiliasi</th>
                            <th class="py-3 px-4 text-right sticky right-0 z-20 bg-slate-50 dark:bg-[#2C2C2E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100 dark:divide-white/5 font-mono">
                        @forelse($transactions as $t)
                            <tr class="hover:bg-slate-50/50 dark:hover:bg-white/[0.02]">
                                <td class="py-3 px-4">
                                    <div class="font-sans font-bold text-slate-800 dark:text-slate-200 tabular-nums">
                                        {{ $t->trx_date ? $t->trx_date->format('d/m/Y') : '-' }}
                                    </div>
                                    <span class="text-[11px] text-slate-400 dark:text-slate-500 font-mono">
                                        {{ $t->ref_type ?? 'TRX' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 font-sans">
                                    <span class="font-semibold text-slate-800 dark:text-white block">{{ $t->account->name ?? '-' }}</span>
                                    <span class="text-[11px] text-slate-400 dark:text-slate-500 font-mono tabular-nums">{{ $t->account->account_no ?? '' }}</span>
                                </td>
                                <td class="py-3 px-4 font-sans text-slate-700 dark:text-slate-300">
                                    {{ $t->description }}
                                </td>
                                <td class="py-3 px-4 text-right tabular-nums">
                                    @if($t->amount > 0)
                                        <span class="font-bold text-emerald-600 dark:text-emerald-400">
                                            + Rp {{ number_format($t->amount, 0, ',', '.') }}
                                        </span>
                                    @else
                                        <span class="text-slate-300 dark:text-slate-600">-</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-right tabular-nums">
                                    @if($t->amount < 0)
                                        <span class="font-bold text-rose-600 dark:text-rose-400">
                                            - Rp {{ number_format(abs($t->amount), 0, ',', '.') }}
                                        </span>
                                    @else
                                        <span class="text-slate-300 dark:text-slate-600">-</span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-center font-sans">
                                    @if($t->reconciled)
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800">
                                            ✓ Match
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-400">
                                            Belum
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3 px-4 text-right font-sans whitespace-nowrap sticky right-0 z-10 bg-white dark:bg-[#1C1C1E] border-l border-black/[0.06] dark:border-white/[0.08] table-freeze-right">
                                    @can('finance.manage')
                                    <form action="{{ route('finance.cash-bank.transactions.reconcile', $t->id) }}" method="POST" class="inline-block">
                                        @csrf
                                        <button type="submit" 
                                                class="px-2 py-1 rounded-lg text-[11px] font-bold {{ $t->reconciled ? 'bg-slate-100 hover:bg-slate-200 text-slate-600 dark:bg-white/10 dark:hover:bg-white/15 dark:text-slate-300' : 'bg-emerald-50 hover:bg-emerald-100 text-emerald-700 dark:bg-emerald-950/50 dark:hover:bg-emerald-900/50 dark:text-emerald-300' }}"
                                                title="Ubah status rekonsiliasi bank">
                                            {{ $t->reconciled ? 'Batal Rekon' : 'Tandai Match' }}
                                        </button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-8 text-center text-slate-400 dark:text-slate-500 font-sans">
                                    Belum ada transaksi mutasi kas & bank yang tercatat.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <div class="p-4 border-t border-slate-100 dark:border-white/10 font-sans">
                {{ $transactions->links() }}
            </div>
        </div>
    </div>

    <!-- TAB 2: DAFTAR REKENING MASTER -->
    <div x-show="activeTab === 'accounts'" x-cloak>
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden text-xs">
            <div class="p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
                <div>
                    <h2 class="font-bold text-sm text-slate-900 dark:text-white">Daftar Rekening Bank &amp; Kas Perusahaan</h2>
                    <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Daftar akun kas penampung operasional forwarder, billing pabean, dan kas kecil</p>
                </div>
                @can('finance.manage')
                <button type="button" @click="showAccountModal = true"
                        class="btn-apple-filled !h-9 !px-3.5">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Buka Akun Rekening Baru</span>
                </button>
                @endcan
            </div>

            <div class="table-responsive">
                <table class="w-full text-left">
                    <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="py-3 px-4">Nama Rekening</th>
                            <th class="py-3 px-4">Nama Bank / Institusi</th>
                            <th class="py-3 px-4">Nomor Rekening</th>
                            <th class="py-3 px-4">Akun COA</th>
                            <th class="py-3 px-4 text-right">Saldo Saat Ini (IDR)</th>
                            <th class="py-3 px-4 text-center">Status</th>
                            <th class="py-3 px-4 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        @foreach($accounts as $acc)
                            <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                                <td class="py-3 px-4 font-bold text-slate-900 dark:text-white">
                                    {{ $acc->name }}
                                </td>
                                <td class="py-3 px-4 text-slate-700 dark:text-slate-300">
                                    {{ $acc->bank }}
                                </td>
                                <td class="py-3 px-4 font-mono text-slate-800 dark:text-slate-200 tabular-nums">
                                    {{ $acc->account_no }}
                                </td>
                                <td class="py-3 px-4 font-mono text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ $acc->coaAccount ? $acc->coaAccount->code . ' - ' . $acc->coaAccount->name : '-' }}
                                </td>
                                <td class="py-3 px-4 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums">
                                    Rp {{ number_format($acc->current_balance, 0, ',', '.') }}
                                </td>
                                <td class="py-3 px-4 text-center">
                                    <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold {{ ($acc->is_active ?? true) ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-400' }}">
                                        {{ ($acc->is_active ?? true) ? 'Aktif' : 'Nonaktif' }}
                                    </span>
                                </td>
                                <td class="py-3 px-4 text-right whitespace-nowrap">
                                    @can('finance.manage')
                                    <x-action-menu :width="195" :title="'Opsi Rekening ' . $acc->name">
                                        <button type="button"
                                                @click="editAcc = {{ \Illuminate\Support\Js::from(['id'=>$acc->id,'name'=>$acc->name,'bank'=>$acc->bank,'account_no'=>$acc->account_no,'coa_account_id'=>$acc->coa_account_id ?? '']) }}; showEditAccountModal = true; open = false"
                                                class="action-menu-item">
                                            <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Edit Rekening</span>
                                        </button>
                                        <form action="{{ route('finance.cash-bank.accounts.toggle', $acc->id) }}" method="POST">
                                            @csrf @method('PATCH')
                                            <button type="submit" class="action-menu-item">
                                                <i data-lucide="{{ ($acc->is_active ?? true) ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                                <span>{{ ($acc->is_active ?? true) ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                            </button>
                                        </form>
                                        <div class="action-menu-divider"></div>
                                        <form action="{{ route('finance.cash-bank.accounts.destroy', $acc->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus rekening {{ $acc->name }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                            @csrf @method('DELETE')
                                            <button type="submit" class="action-menu-item-danger">
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Hapus Rekening</span>
                                            </button>
                                        </form>
                                    </x-action-menu>
                                    @endcan
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>
        </div>
    </div>

    <!-- MODAL 1: CATAT MUTASI KAS MANUAL -->
    <div x-show="showTrxModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="trx-modal-title"
         x-cloak>
        <div x-show="showTrxModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80"
             @click="showTrxModal = false"
             aria-hidden="true"></div>

        <div x-show="showTrxModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] w-full rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] flex flex-col overflow-hidden shadow-2xl border border-slate-200/80 dark:border-white/10 text-xs">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto mt-3 mb-1"></div>

            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 id="trx-modal-title" class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">Pencatatan Mutasi Kas Operasional</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Catat penerimaan atau pengeluaran kas kecil & operasional</p>
                </div>
                <button type="button" 
                        @click="showTrxModal = false" 
                        class="btn-apple-gray !p-2 rounded-full"
                        aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('finance.cash-bank.transactions.store') }}" method="POST" class="flex flex-col flex-1 overflow-hidden">
                @csrf

                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div>
                        <label for="account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Rekening Kas / Bank *</label>
                        <select name="account_id" id="account_id" required
                                class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-medium">
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">
                                    {{ $acc->name }} (Saldo: Rp {{ number_format($acc->current_balance, 0, ',', '.') }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div role="radiogroup" aria-labelledby="trx_type_label">
                        <span id="trx_type_label" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Arus Kas Masuk / Keluar *</span>
                        <div class="grid grid-cols-2 gap-3">
                            <label for="trx_type_in" class="p-3 rounded-xl border border-slate-200 dark:border-white/15 flex items-center gap-2.5 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/5 transition-colors">
                                <input id="trx_type_in" type="radio" name="type" value="IN" checked class="text-emerald-600 focus:ring-emerald-500">
                                <span class="font-bold text-emerald-700 dark:text-emerald-400">Kas Masuk (+)</span>
                            </label>
                            <label for="trx_type_out" class="p-3 rounded-xl border border-slate-200 dark:border-white/15 flex items-center gap-2.5 cursor-pointer hover:bg-slate-50 dark:hover:bg-white/5 transition-colors">
                                <input id="trx_type_out" type="radio" name="type" value="OUT" class="text-rose-600 focus:ring-rose-500">
                                <span class="font-bold text-rose-700 dark:text-rose-400">Kas Keluar (-)</span>
                            </label>
                        </div>
                    </div>

                    <div>
                        <label for="trx_amount" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal (IDR) *</label>
                        <input type="number" name="amount" id="trx_amount" required min="1" step="any" placeholder="Contoh: 1500000"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-mono font-bold">
                    </div>

                    <div>
                        <label for="trx_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Transaksi *</label>
                        <input type="date" name="trx_date" id="trx_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>

                    <div>
                        <label for="counter_coa_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun Lawan Pembukuan (COA, Opsional)</label>
                        <select name="counter_coa_id" id="counter_coa_id"
                                class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-medium">
                            <option value="">-- Otomatis (Keluar: 5-2400 Perlengkapan Kantor / Masuk: 4-2100 Pendapatan Lain) --</option>
                            @foreach(($counterCoaAccounts ?? collect()) as $coa)
                                <option value="{{ $coa->id }}">[{{ $coa->code }}] {{ $coa->name }} ({{ $coa->type }})</option>
                            @endforeach
                        </select>
                        <p class="mt-1 text-[11px] text-slate-500 dark:text-slate-400">Untuk kebutuhan non-proyek (mis. beli galon/ATK pilih 5-2400, listrik/air 5-2300, atau pemasukan lain-lain).</p>
                    </div>

                    <div>
                        <label for="description" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian / Keterangan Mutasi *</label>
                        <input type="text" name="description" id="description" required placeholder="Contoh: Beli galon air kantor / Pengisian kas kecil / Pendapatan lain-lain"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>
                </div>

                <!-- Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 dark:bg-[#252528] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3">
                    <button type="button" @click="showTrxModal = false"
                            class="btn-apple-gray">
                        Batal
                    </button>
                    <button type="submit"
                            class="btn-apple-filled">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Simpan Mutasi Kas</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 2: PINDAH BUKU / TRANSFER ANTAR-REKENING -->
    <div x-show="showTransferModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="transfer-modal-title"
         x-cloak>
        <div x-show="showTransferModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80"
             @click="showTransferModal = false"
             aria-hidden="true"></div>

        <div x-show="showTransferModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] w-full rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] flex flex-col overflow-hidden shadow-2xl border border-slate-200/80 dark:border-white/10 text-xs">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto mt-3 mb-1"></div>

            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 id="transfer-modal-title" class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">Pindah Buku Antar-Rekening Bank</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Transfer likuiditas kas operasional internal perusahaan</p>
                </div>
                <button type="button" 
                        @click="showTransferModal = false" 
                        class="btn-apple-gray !p-2 rounded-full"
                        aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('finance.cash-bank.transfer') }}" method="POST" class="flex flex-col flex-1 overflow-hidden">
                @csrf

                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div>
                        <label for="from_account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Dari Rekening Asal *</label>
                        <select name="from_account_id" id="from_account_id" required
                                class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-medium">
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">
                                    {{ $acc->name }} (Saldo: Rp {{ number_format($acc->current_balance, 0, ',', '.') }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="to_account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Ke Rekening Tujuan *</label>
                        <select name="to_account_id" id="to_account_id" required
                                class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-medium">
                            @foreach($accounts as $acc)
                                <option value="{{ $acc->id }}">
                                    {{ $acc->name }} (Saldo: Rp {{ number_format($acc->current_balance, 0, ',', '.') }})
                                </option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="transfer_amount" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nominal Pindah Buku (IDR) *</label>
                        <input type="number" name="amount" id="transfer_amount" required min="1" step="any" placeholder="Contoh: 50000000"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-mono font-bold">
                    </div>

                    <div>
                        <label for="transfer_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Transfer *</label>
                        <input type="date" name="transfer_date" id="transfer_date" value="{{ date('Y-m-d') }}" required
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>

                    <div>
                        <label for="notes" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Catatan Pindah Buku</label>
                        <input type="text" name="notes" id="notes" placeholder="Contoh: Top-up saldo deposit MPN G3 Mandiri"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>
                </div>

                <!-- Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 dark:bg-[#252528] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3">
                    <button type="button" @click="showTransferModal = false"
                            class="btn-apple-gray">
                        Batal
                    </button>
                    <button type="submit"
                            class="btn-apple-tinted !bg-[#0284c7] !text-white hover:!bg-[#0062CC]">
                        <i data-lucide="arrow-right" class="w-4 h-4"></i>
                        <span>Eksekusi Pindah Buku</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 3: TAMBAH REKENING BARU -->
    <div x-show="showAccountModal" 
         class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4 md:p-6"
         role="dialog"
         aria-modal="true"
         aria-labelledby="account-modal-title"
         x-cloak>
        <div x-show="showAccountModal"
             x-transition:enter="transition ease-out duration-200"
             x-transition:enter-start="opacity-0"
             x-transition:enter-end="opacity-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100"
             x-transition:leave-end="opacity-0"
             class="fixed inset-0 bg-black/60 dark:bg-black/80"
             @click="showAccountModal = false"
             aria-hidden="true"></div>

        <div x-show="showAccountModal"
             x-transition:enter="transition ease-out duration-250"
             x-transition:enter-start="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             x-transition:enter-end="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave="transition ease-in duration-150"
             x-transition:leave-start="opacity-100 translate-y-0 sm:scale-100"
             x-transition:leave-end="opacity-0 translate-y-8 sm:translate-y-0 sm:scale-95"
             class="relative z-10 bg-white dark:bg-[#1C1C1E] w-full rounded-t-[28px] sm:rounded-[24px] sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] flex flex-col overflow-hidden shadow-2xl border border-slate-200/80 dark:border-white/10 text-xs">
            
            <div class="sm:hidden w-12 h-1.5 bg-slate-200 dark:bg-white/20 rounded-full mx-auto mt-3 mb-1"></div>

            <div class="flex items-center justify-between px-6 py-4 border-b border-slate-100 dark:border-white/10">
                <div>
                    <h3 id="account-modal-title" class="font-bold text-slate-900 dark:text-white text-sm sm:text-base">Buka Rekening Kas / Bank Baru</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Daftarkan rekening bank atau kas operasional baru ke sistem</p>
                </div>
                <button type="button" 
                        @click="showAccountModal = false" 
                        class="btn-apple-gray !p-2 rounded-full"
                        aria-label="Tutup modal">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('finance.cash-bank.accounts.store') }}" method="POST" class="flex flex-col flex-1 overflow-hidden">
                @csrf

                <div class="p-6 space-y-4 overflow-y-auto flex-1">
                    <div>
                        <label for="name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Rekening / Deskripsi *</label>
                        <input type="text" name="name" id="name" required placeholder="Contoh: Bank BNI Escrow Logistik"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>

                    <div>
                        <label for="bank" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Bank / Institusi *</label>
                        <input type="text" name="bank" id="bank" required placeholder="Contoh: Bank Negara Indonesia (BNI)"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors">
                    </div>

                    <div>
                        <label for="account_no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Rekening *</label>
                        <input type="text" name="account_no" id="account_no" required placeholder="Contoh: 0918-2831-928"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-mono">
                    </div>

                    <div>
                        <label for="coa_account_id" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun COA Terkait (Opsional)</label>
                        <select name="coa_account_id" id="coa_account_id" class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs">
                            <option value="">-- Mapping Otomatis / Pilih Akun COA --</option>
                            @foreach($coaAccounts ?? [] as $coa)
                                <option value="{{ $coa->id }}">{{ $coa->code }} - {{ $coa->name }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="initial_balance" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Saldo Awal Pembukaan (IDR)</label>
                        <input type="number" name="initial_balance" id="initial_balance" min="0" step="any" placeholder="0"
                               class="w-full px-3.5 py-2.5 border border-slate-300 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white rounded-xl text-xs focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7] transition-colors font-mono">
                    </div>
                </div>

                <!-- Sticky Footer -->
                <div class="px-6 py-4 bg-slate-50 dark:bg-[#252528] border-t border-slate-100 dark:border-white/10 flex items-center justify-end gap-3">
                    <button type="button" @click="showAccountModal = false"
                            class="btn-apple-gray">
                        Batal
                    </button>
                    <button type="submit"
                            class="btn-apple-filled">
                        <i data-lucide="check" class="w-4 h-4"></i>
                        <span>Buka Rekening</span>
                    </button>
                </div>
            </form>
        </div>
    </div>

    <!-- MODAL 4: EDIT MASTER REKENING KAS / BANK -->
    <div x-show="showEditAccountModal" x-cloak class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="edit-acc-title">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="showEditAccountModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="edit-acc-title" class="text-sm font-bold text-slate-900 dark:text-white">Edit Rekening Kas / Bank</h3>
                <button type="button" @click="showEditAccountModal = false" aria-label="Tutup modal edit rekening" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/finance/cash-bank/accounts/' + editAcc.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div>
                    <label for="edit_acc_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Rekening *</label>
                    <input id="edit_acc_name" type="text" name="name" x-model="editAcc.name" required placeholder="Nama Rekening *" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="edit_acc_bank" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Bank *</label>
                    <input id="edit_acc_bank" type="text" name="bank" x-model="editAcc.bank" required placeholder="Nama Bank *" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="edit_acc_no" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Rekening *</label>
                    <input id="edit_acc_no" type="text" name="account_no" x-model="editAcc.account_no" required placeholder="Nomor Rekening *" class="input-apple !h-9 !text-xs w-full font-mono">
                </div>
                <div>
                    <label for="edit_acc_coa" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun COA</label>
                    <select id="edit_acc_coa" name="coa_account_id" x-model="editAcc.coa_account_id" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Mapping Akun COA --</option>
                        @foreach($coaAccounts ?? [] as $coa)
                            <option value="{{ $coa->id }}">{{ $coa->code }} - {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditAccountModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

</div>
@endsection

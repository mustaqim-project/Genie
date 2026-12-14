@extends('layouts.app')

@section('title', 'Chart of Accounts (COA)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         showAddModal: false,
         showEditModal: false,
         editCoa: { id: '', code: '', name: '', type: 'EXPENSE', parent_id: '', description: '', is_active: true }
     }"
     @keydown.escape.window="showAddModal = false; showEditModal = false">

    <x-module-header
        title="Chart of Accounts (COA)"
        subtitle="Kelola kode akun pembukuan Double-Entry, hierarki parent-child, dan pemetaan ke Master Komponen Biaya serta Cash &amp; Bank."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Accounting', 'url' => route('accounting.index')],
            ['label' => 'Chart of Accounts (COA)'],
        ]"
    >
        <x-slot name="actions">
            <x-action-menu label="Lainnya" size="md" :width="215">
                <a href="{{ route('finance.cost-items.index') }}" class="action-menu-item">
                    <i data-lucide="layers" class="w-3.5 h-3.5 text-[#0284c7] shrink-0"></i>
                    <span>Master Komponen Biaya</span>
                </a>
                <a href="{{ route('accounting.index') }}" class="action-menu-item">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5 text-slate-500 shrink-0"></i>
                    <span>General Ledger (GL)</span>
                </a>
            </x-action-menu>
            @canany(['accounting.coa.manage', 'accounting.manage'])
            <button type="button" @click="showAddModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Akun COA</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    @php
        $coaTotal = $accounts->count();
        $coaAsset = $accounts->where('type', 'ASSET')->count();
        $coaLiabEq = $accounts->whereIn('type', ['LIABILITY', 'EQUITY'])->count();
        $coaRevExp = $accounts->whereIn('type', ['REVENUE', 'EXPENSE'])->count();
    @endphp
    <section aria-label="Ringkasan Chart of Accounts"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Akun COA</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ number_format($coaTotal) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Struktur akun aktif &amp; nonaktif</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Akun Aset (1-xxxx)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-[#0284c7] dark:text-[#38bdf8]">{{ number_format($coaAsset) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Saldo normal Debit</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Kewajiban &amp; Ekuitas (2/3-xxxx)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ number_format($coaLiabEq) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Saldo normal Kredit</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Pendapatan &amp; Beban (4/5-xxxx)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($coaRevExp) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Akun nominal Laba Rugi</div>
            </div>
        </div>
    </section>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4">
        <form method="GET" action="{{ route('accounting.coa.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" name="search" aria-label="Cari kode atau nama akun COA" value="{{ request('search') }}" placeholder="Cari kode akun atau nama akun..." class="input-apple !h-9 !text-xs flex-1 min-w-[200px]">
            <select name="type" aria-label="Filter tipe akun COA" class="input-apple !h-9 !text-xs w-full sm:w-48" onchange="this.form.submit()">
                <option value="">Semua Tipe Akun</option>
                @foreach(['ASSET' => 'ASSET (Aset)', 'LIABILITY' => 'LIABILITY (Kewajiban)', 'EQUITY' => 'EQUITY (Ekuitas)', 'REVENUE' => 'REVENUE (Pendapatan)', 'EXPENSE' => 'EXPENSE (Beban)'] as $tKey => $tLbl)
                    <option value="{{ $tKey }}" {{ request('type') === $tKey ? 'selected' : '' }}>{{ $tLbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Cari</button>
            @if(request('search') || request('type'))
                <a href="{{ route('accounting.coa.index') }}" class="btn-apple-gray !h-9 !px-3 !text-xs">Reset</a>
            @endif
        </form>
    </div>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Kode Akun</th>
                        <th class="px-4 py-3">Nama Akun</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3 text-center">Saldo Normal</th>
                        <th class="px-4 py-3">Induk</th>
                        <th class="px-4 py-3 text-center">Jurnal / Biaya</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($accounts as $acc)
                    <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900 dark:text-white">{{ $acc->code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $acc->name }}</div>
                            @if($acc->description)
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $acc->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px] text-slate-700 dark:text-slate-300">{{ $acc->type }}</td>
                        <td class="px-4 py-3 text-center">
                            @php $isDebitNormal = in_array($acc->type, ['ASSET', 'EXPENSE'], true); @endphp
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $isDebitNormal ? 'bg-sky-500/10 text-sky-700 dark:text-sky-300' : 'bg-indigo-500/10 text-indigo-700 dark:text-indigo-300' }}">
                                {{ $isDebitNormal ? 'Debit' : 'Kredit' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-slate-500 dark:text-slate-400 font-mono text-[11px]">{{ $acc->parent ? $acc->parent->code . ' - ' . $acc->parent->name : '-' }}</td>
                        <td class="px-4 py-3 text-center font-mono tabular-nums text-slate-700 dark:text-slate-300">{{ $acc->journal_lines_count }} / {{ $acc->master_cost_items_count }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ ($acc->is_active ?? true) ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-400' }}">
                                {{ ($acc->is_active ?? true) ? 'AKTIF' : 'NONAKTIF' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @canany(['accounting.coa.manage', 'accounting.manage'])
                            <x-action-menu :width="185" :title="'Opsi Akun ' . $acc->code">
                                <button type="button"
                                        @click="editCoa = {{ \Illuminate\Support\Js::from([
                                            'id' => $acc->id,
                                            'code' => $acc->code,
                                            'name' => $acc->name,
                                            'type' => $acc->type,
                                            'parent_id' => $acc->parent_id ?? '',
                                            'description' => $acc->description ?? '',
                                            'is_active' => (bool) ($acc->is_active ?? true),
                                        ]) }}; showEditModal = true; open = false"
                                        class="action-menu-item">
                                    <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                    <span>Edit Akun</span>
                                </button>
                                <form action="{{ route('accounting.coa.toggle', $acc->id) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="action-menu-item">
                                        <i data-lucide="{{ ($acc->is_active ?? true) ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                        <span>{{ ($acc->is_active ?? true) ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                    </button>
                                </form>
                                <div class="action-menu-divider"></div>
                                <form action="{{ route('accounting.coa.destroy', $acc->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus akun COA {{ $acc->code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Hapus Akun</span>
                                    </button>
                                </form>
                            </x-action-menu>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada akun COA ditemukan.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah COA -->
    <div x-show="showAddModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="add-coa-title" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="add-coa-title" class="text-sm font-bold text-slate-900 dark:text-white">Tambah Akun COA Baru</h3>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah COA" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('accounting.coa.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_coa_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode *</label>
                        <input id="add_coa_code" type="text" name="code" required placeholder="cth: 5-2500" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label for="add_coa_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe *</label>
                        <select id="add_coa_type" name="type" required class="input-apple !h-9 !text-xs w-full">
                            <option value="ASSET">ASSET</option>
                            <option value="LIABILITY">LIABILITY</option>
                            <option value="EQUITY">EQUITY</option>
                            <option value="REVENUE">REVENUE</option>
                            <option value="EXPENSE" selected>EXPENSE</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label for="add_coa_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Akun Pembukuan *</label>
                    <input id="add_coa_name" type="text" name="name" required placeholder="Nama Akun Pembukuan *" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="add_coa_parent" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun Induk</label>
                    <select id="add_coa_parent" name="parent_id" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Tanpa Akun Induk --</option>
                        @foreach($parentOptions as $po)
                            <option value="{{ $po->id }}">{{ $po->code }} - {{ $po->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="add_coa_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan</label>
                    <input id="add_coa_desc" type="text" name="description" placeholder="Keterangan fungsi akun (opsional)" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit COA -->
    <div x-show="showEditModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-coa-title" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 id="edit-coa-title" class="text-sm font-bold text-slate-900 dark:text-white">Edit Akun COA</h3>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit COA" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/accounting/coa/' + editCoa.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="edit_coa_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode *</label>
                        <input id="edit_coa_code" type="text" name="code" required x-model="editCoa.code" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label for="edit_coa_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe *</label>
                        <select id="edit_coa_type" name="type" required x-model="editCoa.type" class="input-apple !h-9 !text-xs w-full">
                            <option value="ASSET">ASSET</option>
                            <option value="LIABILITY">LIABILITY</option>
                            <option value="EQUITY">EQUITY</option>
                            <option value="REVENUE">REVENUE</option>
                            <option value="EXPENSE">EXPENSE</option>
                        </select>
                    </div>
                </div>
                <div>
                    <label for="edit_coa_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Akun *</label>
                    <input id="edit_coa_name" type="text" name="name" required x-model="editCoa.name" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="edit_coa_parent" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Akun Induk</label>
                    <select id="edit_coa_parent" name="parent_id" x-model="editCoa.parent_id" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Tanpa Akun Induk --</option>
                        @foreach($parentOptions as $po)
                            <option value="{{ $po->id }}">{{ $po->code }} - {{ $po->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label for="edit_coa_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Keterangan</label>
                    <input id="edit_coa_desc" type="text" name="description" x-model="editCoa.description" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Perbarui Akun</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

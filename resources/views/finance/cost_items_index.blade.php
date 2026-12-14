@extends('layouts.app')

@section('title', 'Cost & Tariff Master')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         showAddModal: false,
         showEditModal: false,
         editItem: { id: '', code: '', name: '', category: 'JASA_PPJK', account_id: '', default_unit: 'SHIPMENT', default_price_idr: 0, is_taxable_ppn: true, is_reimbursable: false, description: '' }
     }"
     @keydown.escape.window="showAddModal = false; showEditModal = false">

    <x-module-header
        title="Master Komponen Biaya"
        subtitle="Standarisasi item jasa PPJK, pelayaran, DO, trucking, dan talangan pabean beserta pemetaan akun COA otomatis."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Master Data', 'url' => route('finance.index')],
            ['label' => 'Master Komponen Biaya'],
        ]"
    >
        <x-slot name="actions">
            @can('accounting.view')
            <a href="{{ route('accounting.coa.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="book-open" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Chart of Accounts (COA)</span>
            </a>
            @endcan
            @canany(['cost_item.manage', 'finance.manage', 'accounting.manage', 'setting.manage'])
            <button type="button" @click="showAddModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Komponen Biaya</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    @php
        $ciTotal = $items->count();
        $ciTaxable = $items->where('is_taxable_ppn', true)->count();
        $ciRembes = $items->where('is_reimbursable', true)->count();
        $ciActive = $items->where('is_active', true)->count();
    @endphp
    <section aria-label="Ringkasan Komponen Biaya"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Komponen Biaya</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ number_format($ciTotal) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Katalog tarif standar</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Objek PPN (PMK 71/2022)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-[#0284c7] dark:text-[#38bdf8]">{{ number_format($ciTaxable) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Komponen kena PPN jasa</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Talangan / Reimbursable</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-amber-600 dark:text-amber-400">{{ number_format($ciRembes) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Pass-through non-PPN</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Status Aktif</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($ciActive) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Tersedia di invoice &amp; quotation</div>
            </div>
        </div>
    </section>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4">
        <form method="GET" action="{{ route('finance.cost-items.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" name="search" aria-label="Cari kode atau nama komponen biaya" value="{{ request('search') }}" placeholder="Cari kode atau nama komponen biaya..." class="input-apple !h-9 !text-xs flex-1 min-w-[200px]">
            <select name="category" aria-label="Filter kategori biaya" class="input-apple !h-9 !text-xs w-full sm:w-60" onchange="this.form.submit()">
                <option value="">Semua Kategori Biaya</option>
                @foreach($categories as $cKey => $cLbl)
                    <option value="{{ $cKey }}" {{ request('category') === $cKey ? 'selected' : '' }}>{{ $cLbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Filter</button>
        </form>
    </div>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Kode</th>
                        <th class="px-4 py-3">Nama Komponen Biaya</th>
                        <th class="px-4 py-3">Kategori</th>
                        <th class="px-4 py-3">Akun COA</th>
                        <th class="px-4 py-3 text-right">Tarif Standar (IDR)</th>
                        <th class="px-4 py-3 text-center">Pajak / Sifat</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($items as $it)
                    <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900 dark:text-white">{{ $it->code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $it->name }}</div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $it->description ?: '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-[11px] text-slate-700 dark:text-slate-300">{{ $categories[$it->category] ?? $it->category }}</td>
                        <td class="px-4 py-3 font-mono text-[11px] text-slate-600 dark:text-slate-400">{{ $it->account ? $it->account->code . ' - ' . $it->account->name : '-' }}</td>
                        <td class="px-4 py-3 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">
                            Rp {{ number_format((float) $it->default_price_idr, 0, ',', '.') }}
                            <span class="text-[11px] font-normal text-slate-500 dark:text-slate-400">/{{ $it->default_unit }}</span>
                        </td>
                        <td class="px-4 py-3 text-center text-[11px] font-semibold">
                            @if($it->is_taxable_ppn && $it->is_reimbursable)
                                <span class="text-sky-700 dark:text-sky-400">PPN</span> &middot; <span class="text-amber-700 dark:text-amber-400">Rembes</span>
                            @elseif($it->is_taxable_ppn)
                                <span class="text-sky-700 dark:text-sky-400">PPN</span>
                            @elseif($it->is_reimbursable)
                                <span class="text-amber-700 dark:text-amber-400">Rembes</span>
                            @else
                                <span class="text-slate-500 dark:text-slate-400">-</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $it->is_active ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-400' }}">{{ $it->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @canany(['cost_item.manage', 'finance.manage', 'accounting.manage', 'setting.manage'])
                            <x-action-menu :width="190" :title="'Opsi ' . $it->code">
                                <button type="button"
                                        @click="editItem = {{ \Illuminate\Support\Js::from([
                                            'id' => $it->id,
                                            'code' => $it->code,
                                            'name' => $it->name,
                                            'category' => $it->category,
                                            'account_id' => $it->account_id ?? '',
                                            'default_unit' => $it->default_unit,
                                            'default_price_idr' => (float) $it->default_price_idr,
                                            'is_taxable_ppn' => (bool) $it->is_taxable_ppn,
                                            'is_reimbursable' => (bool) $it->is_reimbursable,
                                            'description' => $it->description ?? '',
                                        ]) }}; showEditModal = true; open = false"
                                        class="action-menu-item">
                                    <i data-lucide="edit-3" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                    <span>Edit Komponen</span>
                                </button>
                                <form action="{{ route('finance.cost-items.toggle', $it->id) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="action-menu-item">
                                        <i data-lucide="{{ $it->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600 shrink-0"></i>
                                        <span>{{ $it->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                    </button>
                                </form>
                                <div class="action-menu-divider"></div>
                                <form action="{{ route('finance.cost-items.destroy', $it->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus komponen biaya {{ $it->code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span>Hapus Komponen</span>
                                    </button>
                                </form>
                            </x-action-menu>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada komponen biaya terdaftar.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">{{ $items->links() }}</div>
    </div>

    <!-- Modal Tambah -->
    <div x-show="showAddModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="add-cost-title" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/10">
                <h3 id="add-cost-title" class="text-sm font-bold text-slate-900 dark:text-white">Tambah Komponen Biaya Baru</h3>
                <button type="button" @click="showAddModal = false" aria-label="Tutup modal tambah komponen" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('finance.cost-items.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_cost_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode *</label>
                        <input id="add_cost_code" type="text" name="code" required placeholder="cth: FEE-LARTAS" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label for="add_cost_cat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori *</label>
                        <select id="add_cost_cat" name="category" required class="input-apple !h-9 !text-xs w-full">
                            @foreach($categories as $cKey => $cLbl)
                                <option value="{{ $cKey }}">{{ $cLbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label for="add_cost_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Komponen Biaya *</label>
                    <input id="add_cost_name" type="text" name="name" required placeholder="Nama Komponen Biaya" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="add_cost_coa" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Mapping Akun COA</label>
                    <select id="add_cost_coa" name="account_id" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Mapping Akun COA --</option>
                        @foreach($coaAccounts as $coa)
                            <option value="{{ $coa->id }}">{{ $coa->code }} - {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_cost_unit" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Satuan *</label>
                        <input id="add_cost_unit" type="text" name="default_unit" required value="SHIPMENT" placeholder="SHIPMENT/CONTAINER/DOC" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="add_cost_price" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Default (IDR) *</label>
                        <input id="add_cost_price" type="number" name="default_price_idr" required min="0" step="any" value="0" class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-slate-700 dark:text-slate-300">
                    <label for="add_cost_ppn" class="inline-flex items-center gap-1.5"><input id="add_cost_ppn" type="checkbox" name="is_taxable_ppn" value="1" checked> Kena PPN Jasa</label>
                    <label for="add_cost_reimbursable" class="inline-flex items-center gap-1.5"><input id="add_cost_reimbursable" type="checkbox" name="is_reimbursable" value="1"> Sifat Talangan/Rembes</label>
                </div>
                <div>
                    <label for="add_cost_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi</label>
                    <textarea id="add_cost_desc" name="description" rows="2" placeholder="Deskripsi komponen biaya..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Komponen</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit -->
    <div x-show="showEditModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="edit-cost-title" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/80" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/10">
                <h3 id="edit-cost-title" class="text-sm font-bold text-slate-900 dark:text-white">Edit Komponen Biaya</h3>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit komponen" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/finance/cost-items/' + editItem.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="edit_cost_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode *</label>
                        <input id="edit_cost_code" type="text" name="code" required x-model="editItem.code" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label for="edit_cost_cat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori *</label>
                        <select id="edit_cost_cat" name="category" required x-model="editItem.category" class="input-apple !h-9 !text-xs w-full">
                            @foreach($categories as $cKey => $cLbl)
                                <option value="{{ $cKey }}">{{ $cLbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>
                <div>
                    <label for="edit_cost_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Komponen Biaya *</label>
                    <input id="edit_cost_name" type="text" name="name" required x-model="editItem.name" class="input-apple !h-9 !text-xs w-full">
                </div>
                <div>
                    <label for="edit_cost_coa" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Mapping Akun COA</label>
                    <select id="edit_cost_coa" name="account_id" x-model="editItem.account_id" class="input-apple !h-9 !text-xs w-full">
                        <option value="">-- Mapping Akun COA --</option>
                        @foreach($coaAccounts as $coa)
                            <option value="{{ $coa->id }}">{{ $coa->code }} - {{ $coa->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="edit_cost_unit" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Satuan *</label>
                        <input id="edit_cost_unit" type="text" name="default_unit" required x-model="editItem.default_unit" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="edit_cost_price" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Default (IDR) *</label>
                        <input id="edit_cost_price" type="number" name="default_price_idr" required min="0" step="any" x-model="editItem.default_price_idr" class="input-apple !h-9 !text-xs font-mono w-full tabular-nums">
                    </div>
                </div>
                <div class="flex flex-wrap items-center gap-4 text-slate-700 dark:text-slate-300">
                    <label for="edit_cost_ppn" class="inline-flex items-center gap-1.5"><input id="edit_cost_ppn" type="checkbox" name="is_taxable_ppn" value="1" x-model="editItem.is_taxable_ppn"> Kena PPN Jasa</label>
                    <label for="edit_cost_reimbursable" class="inline-flex items-center gap-1.5"><input id="edit_cost_reimbursable" type="checkbox" name="is_reimbursable" value="1" x-model="editItem.is_reimbursable"> Sifat Talangan/Rembes</label>
                </div>
                <div>
                    <label for="edit_cost_desc" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Deskripsi</label>
                    <textarea id="edit_cost_desc" name="description" rows="2" x-model="editItem.description" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Perbarui Komponen</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

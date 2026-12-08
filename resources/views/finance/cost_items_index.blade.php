@extends('layouts.app')

@section('title', 'Master Komponen Biaya (Cost Items) - GENIE')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         showAddModal: false,
         showEditModal: false,
         editItem: { id: '', code: '', name: '', category: 'JASA_PPJK', account_id: '', default_unit: 'SHIPMENT', default_price_idr: 0, is_taxable_ppn: true, is_reimbursable: false, description: '' }
     }">

    <x-module-header
        title="Master Komponen Biaya Operasional &amp; Tarif"
        subtitle="Standarisasi item jasa PPJK, pelayaran, DO, trucking, dan talangan pabean beserta mapping akun COA otomatis"
        badge="Cost Catalog"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Master Komponen Biaya'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('accounting.coa.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="book-open" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Master COA</span>
            </a>
            @canany(['finance.manage', 'accounting.manage'])
            <button type="button" @click="showAddModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Komponen Biaya</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
        <form method="GET" action="{{ route('finance.cost-items.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode atau nama komponen biaya..." class="input-apple !h-9 !text-xs flex-1 min-w-[200px]">
            <select name="category" class="input-apple !h-9 !text-xs w-60" onchange="this.form.submit()">
                <option value="">Semua Kategori Biaya</option>
                @foreach($categories as $cKey => $cLbl)
                    <option value="{{ $cKey }}" {{ request('category') === $cKey ? 'selected' : '' }}>{{ $cLbl }}</option>
                @endforeach
            </select>
            <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Filter</button>
        </form>
    </div>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-[11px] tracking-normal text-slate-500 border-b border-black/[0.05] dark:border-white/[0.08]">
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
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900 dark:text-white">{{ $it->code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $it->name }}</div>
                            <div class="text-[11px] text-slate-500">{{ $it->description ?: '-' }}</div>
                        </td>
                        <td class="px-4 py-3 text-[11px]">{{ $categories[$it->category] ?? $it->category }}</td>
                        <td class="px-4 py-3 font-mono text-[11px]">{{ $it->account ? $it->account->code . ' — ' . $it->account->name : '-' }}</td>
                        <td class="px-4 py-3 text-right font-mono font-bold tabular-nums">
                            Rp {{ number_format((float) $it->default_price_idr, 0, ',', '.') }}
                            <span class="text-[11px] font-normal text-slate-400">/{{ $it->default_unit }}</span>
                        </td>
                        <td class="px-4 py-3 text-center space-x-1">
                            @if($it->is_taxable_ppn)
                                <span class="px-1.5 py-0.5 rounded bg-sky-100 text-sky-700 text-[11px] font-bold">PPN</span>
                            @endif
                            @if($it->is_reimbursable)
                                <span class="px-1.5 py-0.5 rounded bg-amber-100 text-amber-700 text-[11px] font-bold">REMBES</span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $it->is_active ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">{{ $it->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                            @canany(['finance.manage', 'accounting.manage'])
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
                                    ]) }}; showEditModal = true"
                                    class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">Edit</button>
                            <form action="{{ route('finance.cost-items.toggle', $it->id) }}" method="POST" class="inline-block">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">{{ $it->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            <form action="{{ route('finance.cost-items.destroy', $it->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Hapus komponen biaya {{ $it->code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-apple-gray !py-1 !px-2.5 !text-[11px] text-rose-600">Hapus</button>
                            </form>
                            @endcanany
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="8" class="px-4 py-8 text-center text-slate-400">Belum ada komponen biaya terdaftar.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/[0.05]">{{ $items->links() }}</div>
    </div>

    <!-- Modal Tambah -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Komponen Biaya Baru</h3>
                <button type="button" @click="showAddModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('finance.cost-items.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="code" required placeholder="Kode (cth: FEE-LARTAS) *" class="input-apple !h-9 !text-xs font-mono">
                    <select name="category" required class="input-apple !h-9 !text-xs">
                        @foreach($categories as $cKey => $cLbl)
                            <option value="{{ $cKey }}">{{ $cLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="text" name="name" required placeholder="Nama Komponen Biaya *" class="input-apple !h-9 !text-xs w-full">
                <select name="account_id" class="input-apple !h-9 !text-xs w-full">
                    <option value="">-- Mapping Akun COA --</option>
                    @foreach($coaAccounts as $coa)
                        <option value="{{ $coa->id }}">{{ $coa->code }} — {{ $coa->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="default_unit" required value="SHIPMENT" placeholder="Satuan (SHIPMENT/CONTAINER/DOC)" class="input-apple !h-9 !text-xs">
                    <input type="number" name="default_price_idr" required min="0" step="100" value="0" placeholder="Tarif Default IDR" class="input-apple !h-9 !text-xs font-mono">
                </div>
                <div class="flex items-center gap-4">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_taxable_ppn" value="1" checked> Kena PPN Jasa</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_reimbursable" value="1"> Sifat Talangan/Rembes</label>
                </div>
                <textarea name="description" rows="2" placeholder="Deskripsi komponen biaya..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Komponen</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Komponen Biaya</h3>
                <button type="button" @click="showEditModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/finance/cost-items/' + editItem.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="code" required x-model="editItem.code" class="input-apple !h-9 !text-xs font-mono">
                    <select name="category" required x-model="editItem.category" class="input-apple !h-9 !text-xs">
                        @foreach($categories as $cKey => $cLbl)
                            <option value="{{ $cKey }}">{{ $cLbl }}</option>
                        @endforeach
                    </select>
                </div>
                <input type="text" name="name" required x-model="editItem.name" class="input-apple !h-9 !text-xs w-full">
                <select name="account_id" x-model="editItem.account_id" class="input-apple !h-9 !text-xs w-full">
                    <option value="">-- Mapping Akun COA --</option>
                    @foreach($coaAccounts as $coa)
                        <option value="{{ $coa->id }}">{{ $coa->code }} — {{ $coa->name }}</option>
                    @endforeach
                </select>
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="default_unit" required x-model="editItem.default_unit" class="input-apple !h-9 !text-xs">
                    <input type="number" name="default_price_idr" required min="0" step="100" x-model="editItem.default_price_idr" class="input-apple !h-9 !text-xs font-mono">
                </div>
                <div class="flex items-center gap-4">
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_taxable_ppn" value="1" x-model="editItem.is_taxable_ppn"> Kena PPN Jasa</label>
                    <label class="inline-flex items-center gap-1.5"><input type="checkbox" name="is_reimbursable" value="1" x-model="editItem.is_reimbursable"> Sifat Talangan/Rembes</label>
                </div>
                <textarea name="description" rows="2" x-model="editItem.description" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Perbarui Komponen</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

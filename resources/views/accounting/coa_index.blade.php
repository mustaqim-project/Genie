@extends('layouts.app')

@section('title', 'Master Bagan Akun (Chart of Accounts) - GENIE')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         showAddModal: false,
         showEditModal: false,
         editCoa: { id: '', code: '', name: '', type: 'EXPENSE', parent_id: '', description: '', is_active: true }
     }">

    <x-module-header
        title="Master Bagan Akun (Chart of Accounts)"
        subtitle="Kelola kode akun pembukuan Double-Entry, hierarki parent-child, dan pemetaan ke komponen biaya & kas/bank"
        badge="COA Ledger"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Akuntansi & GL', 'url' => route('accounting.index')],
            ['label' => 'Master Bagan Akun (COA)'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.cost-items.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="layers" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Komponen Biaya</span>
            </a>
            <a href="{{ route('accounting.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
                <span>Buku Besar</span>
            </a>
            @can('accounting.manage')
            <button type="button" @click="showAddModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-4 h-4"></i>
                <span>Tambah Akun COA</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
        <form method="GET" action="{{ route('accounting.coa.index') }}" class="flex flex-wrap items-center gap-2 text-xs">
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Cari kode akun atau nama akun..." class="input-apple !h-9 !text-xs flex-1 min-w-[200px]">
            <select name="type" class="input-apple !h-9 !text-xs w-48" onchange="this.form.submit()">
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

    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-xs">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-[11px] tracking-normal text-slate-500 border-b border-black/[0.05] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Kode Akun</th>
                        <th class="px-4 py-3">Nama Akun</th>
                        <th class="px-4 py-3">Tipe</th>
                        <th class="px-4 py-3">Induk</th>
                        <th class="px-4 py-3 text-center">Jurnal / Biaya</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($accounts as $acc)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3 font-mono font-bold text-slate-900 dark:text-white">{{ $acc->code }}</td>
                        <td class="px-4 py-3">
                            <div class="font-semibold text-slate-900 dark:text-white">{{ $acc->name }}</div>
                            @if($acc->description)
                                <div class="text-[11px] text-slate-500">{{ $acc->description }}</div>
                            @endif
                        </td>
                        <td class="px-4 py-3 font-mono text-[11px]">{{ $acc->type }}</td>
                        <td class="px-4 py-3 text-slate-500 font-mono text-[11px]">{{ $acc->parent ? $acc->parent->code . ' — ' . $acc->parent->name : '-' }}</td>
                        <td class="px-4 py-3 text-center font-mono tabular-nums">{{ $acc->journal_lines_count }} / {{ $acc->master_cost_items_count }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ ($acc->is_active ?? true) ? 'bg-emerald-100 text-emerald-700' : 'bg-slate-200 text-slate-600' }}">
                                {{ ($acc->is_active ?? true) ? 'AKTIF' : 'NONAKTIF' }}
                            </span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap space-x-1">
                            @can('accounting.manage')
                            <button type="button"
                                    @click="editCoa = {{ \Illuminate\Support\Js::from([
                                        'id' => $acc->id,
                                        'code' => $acc->code,
                                        'name' => $acc->name,
                                        'type' => $acc->type,
                                        'parent_id' => $acc->parent_id ?? '',
                                        'description' => $acc->description ?? '',
                                        'is_active' => (bool) ($acc->is_active ?? true),
                                    ]) }}; showEditModal = true"
                                    class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">Edit</button>
                            <form action="{{ route('accounting.coa.toggle', $acc->id) }}" method="POST" class="inline-block">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-apple-gray !py-1 !px-2.5 !text-[11px]">{{ ($acc->is_active ?? true) ? 'Nonaktifkan' : 'Aktifkan' }}</button>
                            </form>
                            <form action="{{ route('accounting.coa.destroy', $acc->id) }}" method="POST" class="inline-block" onsubmit="return confirmSweetAlert(event, 'Hapus akun COA {{ $acc->code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                @csrf
                                @method('DELETE')
                                <button type="submit" class="btn-apple-gray !py-1 !px-2.5 !text-[11px] text-rose-600">Hapus</button>
                            </form>
                            @endcan
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-400">Belum ada akun COA ditemukan.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal Tambah COA -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Akun COA Baru</h3>
                <button type="button" @click="showAddModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('accounting.coa.store') }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="code" required placeholder="Kode (cth: 5-2500) *" class="input-apple !h-9 !text-xs font-mono">
                    <select name="type" required class="input-apple !h-9 !text-xs">
                        <option value="ASSET">ASSET</option>
                        <option value="LIABILITY">LIABILITY</option>
                        <option value="EQUITY">EQUITY</option>
                        <option value="REVENUE">REVENUE</option>
                        <option value="EXPENSE" selected>EXPENSE</option>
                    </select>
                </div>
                <input type="text" name="name" required placeholder="Nama Akun Pembukuan *" class="input-apple !h-9 !text-xs w-full">
                <select name="parent_id" class="input-apple !h-9 !text-xs w-full">
                    <option value="">-- Tanpa Akun Induk --</option>
                    @foreach($parentOptions as $po)
                        <option value="{{ $po->id }}">{{ $po->code }} — {{ $po->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="description" placeholder="Keterangan fungsi akun (opsional)" class="input-apple !h-9 !text-xs w-full">
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Akun</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit COA -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Akun COA</h3>
                <button type="button" @click="showEditModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form :action="'/accounting/coa/' + editCoa.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-2 gap-3">
                    <input type="text" name="code" required x-model="editCoa.code" class="input-apple !h-9 !text-xs font-mono">
                    <select name="type" required x-model="editCoa.type" class="input-apple !h-9 !text-xs">
                        <option value="ASSET">ASSET</option>
                        <option value="LIABILITY">LIABILITY</option>
                        <option value="EQUITY">EQUITY</option>
                        <option value="REVENUE">REVENUE</option>
                        <option value="EXPENSE">EXPENSE</option>
                    </select>
                </div>
                <input type="text" name="name" required x-model="editCoa.name" class="input-apple !h-9 !text-xs w-full">
                <select name="parent_id" x-model="editCoa.parent_id" class="input-apple !h-9 !text-xs w-full">
                    <option value="">-- Tanpa Akun Induk --</option>
                    @foreach($parentOptions as $po)
                        <option value="{{ $po->id }}">{{ $po->code }} — {{ $po->name }}</option>
                    @endforeach
                </select>
                <input type="text" name="description" x-model="editCoa.description" class="input-apple !h-9 !text-xs w-full">
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Perbarui Akun</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

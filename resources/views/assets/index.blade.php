@extends('layouts.app')

@section('title', 'Manajemen Aset Perusahaan & Karyawan')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
        showAddModal: false,
        showCategoryModal: false,
        showEditModal: false,
        editAsset: { id: '', code: '', name: '', category: 'IT_EQUIPMENT', ownership_scope: 'COMPANY_FACILITY', serial_or_cert_no: '', location: '', condition: 'GOOD', purchase_value: 0, useful_life_years: 5 },
        showAssignModal: false,
        assignAssetId: '',
        assignAssetName: ''
     }">

    <x-module-header
        title="Manajemen Aset Perusahaan &amp; Karyawan"
        subtitle="Pendataan bangunan, tanah, kendaraan, mesin, peralatan IT, penyusutan nilai buku, dan serah terima aset karyawan."
        :breadcrumbs="[
            ['label' => 'Dashboard', 'url' => route('dashboard')],
            ['label' => 'Manajemen Aset']
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('assets.export') }}" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="download" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Export CSV</span>
            </a>
            @can('hrm.manage')
            <button type="button" @click="showCategoryModal = true" class="btn-apple-gray w-full sm:w-auto">
                <i data-lucide="tags" class="w-4 h-4 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                <span>Kategori Aset</span>
            </button>
            <button type="button" @click="showAddModal = true" class="btn-apple-filled w-full sm:w-auto">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Daftarkan Aset</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    @if(session('success'))
    <div class="rounded-xl bg-emerald-500/10 border border-emerald-500/20 px-4 py-3 text-xs font-medium text-emerald-700 dark:text-emerald-300">{{ session('success') }}</div>
    @endif
    @if(session('error'))
    <div class="rounded-xl bg-rose-500/10 border border-rose-500/20 px-4 py-3 text-xs font-medium text-rose-700 dark:text-rose-300">{{ session('error') }}</div>
    @endif

    <!-- KPI Ringkasan (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-5 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-3.5">
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Total Aset Terdaftar</div>
            <div class="text-2xl font-bold text-slate-900 dark:text-white mt-1 tabular-nums">{{ number_format($stats['total_assets']) }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Fasilitas &amp; Properti</div>
            <div class="text-2xl font-bold text-[#0284c7] mt-1 tabular-nums">{{ number_format($stats['company_assets']) }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Dipegang Karyawan</div>
            <div class="text-2xl font-bold text-emerald-600 mt-1 tabular-nums">{{ number_format($stats['employee_assigned']) }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Nilai Perolehan</div>
            <div class="text-base font-bold font-mono text-slate-900 dark:text-white mt-1 tabular-nums">Rp {{ number_format($stats['total_acquisition_idr'], 0, ',', '.') }}</div>
        </div>
        <div class="snap-start shrink-0 w-[200px] sm:w-auto p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08]">
            <div class="text-[11px] font-medium text-slate-500">Nilai Buku Saat Ini</div>
            <div class="text-base font-bold font-mono text-indigo-600 dark:text-indigo-400 mt-1 tabular-nums">Rp {{ number_format($stats['total_book_value_idr'], 0, ',', '.') }}</div>
        </div>
    </div>

    <!-- Filter -->
    <form method="GET" action="{{ route('assets.index') }}" class="p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-end gap-3 text-xs">
        <div>
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Lingkup Aset</label>
            <select name="scope" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                <option value="">Semua Lingkup</option>
                <option value="COMPANY_FACILITY" {{ request('scope') === 'COMPANY_FACILITY' ? 'selected' : '' }}>Aset Perusahaan (Bangunan/Kendaraan)</option>
                <option value="EMPLOYEE_ASSIGNABLE" {{ request('scope') === 'EMPLOYEE_ASSIGNABLE' ? 'selected' : '' }}>Inventaris Karyawan</option>
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Kategori</label>
            <select name="category" class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                <option value="">Semua Kategori</option>
                @foreach($categories as $k => $label)
                    <option value="{{ $k }}" {{ request('category') === $k ? 'selected' : '' }}>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div>
            <label class="block text-[11px] font-semibold text-slate-500 mb-1">Cari Kode / Nama / Lokasi</label>
            <input type="text" name="search" value="{{ request('search') }}" placeholder="Ketik kata kunci..." class="px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
        </div>
        <button type="submit" class="min-h-[40px] px-4 rounded-xl bg-slate-900 text-white font-semibold cursor-pointer">Filter</button>
    </form>

    <!-- Tabel Aset -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/5 text-slate-500 border-b border-black/5 dark:border-white/10">
                    <tr>
                        <th class="px-4 py-3">Kode &amp; Nama Aset</th>
                        <th class="px-4 py-3">Kategori &amp; Lokasi</th>
                        <th class="px-4 py-3">Pemegang / Status</th>
                        <th class="px-4 py-3 text-right">Perolehan</th>
                        <th class="px-4 py-3 text-right">Nilai Buku</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/5 dark:divide-white/5">
                    @forelse($assets as $asset)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.02]">
                        <td class="px-4 py-3">
                            <div class="font-bold text-slate-900 dark:text-white">{{ $asset->name }}</div>
                            <div class="text-[11px] font-mono text-slate-400">{{ $asset->code }} @if($asset->serial_or_cert_no) &bull; {{ $asset->serial_or_cert_no }} @endif</div>
                        </td>
                        <td class="px-4 py-3">
                            <div class="font-medium text-slate-700 dark:text-slate-200">{{ $categories[$asset->category] ?? $asset->category }}</div>
                            <div class="text-[11px] text-slate-400">{{ $asset->location ?? '-' }}</div>
                        </td>
                        <td class="px-4 py-3">
                            @if($asset->status === 'ASSIGNED' && $asset->currentAssignment?->employee)
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-sky-500/10 text-sky-600">
                                    {{ $asset->currentAssignment->employee->full_name }}
                                </span>
                            @else
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/10 text-emerald-600">
                                    {{ $asset->ownership_scope === 'COMPANY_FACILITY' ? 'Fasilitas Aktif' : 'Tersedia' }}
                                </span>
                            @endif
                        </td>
                        <td class="px-4 py-3 text-right font-mono">Rp {{ number_format((float) $asset->purchase_value, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right font-mono font-semibold text-indigo-600 dark:text-indigo-400">Rp {{ number_format($asset->book_value, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 text-right space-x-1 whitespace-nowrap">
                            @can('hrm.manage')
                                <button type="button"
                                        @click="editAsset = {{ \Illuminate\Support\Js::from([
                                            'id' => $asset->id,
                                            'code' => $asset->code,
                                            'name' => $asset->name,
                                            'category' => $asset->category,
                                            'ownership_scope' => $asset->ownership_scope,
                                            'serial_or_cert_no' => $asset->serial_or_cert_no ?? '',
                                            'location' => $asset->location ?? '',
                                            'condition' => $asset->condition ?? 'GOOD',
                                            'purchase_value' => (float) $asset->purchase_value,
                                            'useful_life_years' => (int) ($asset->useful_life_years ?? 5),
                                        ]) }}; showEditModal = true"
                                        class="px-2.5 py-1.5 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 text-[11px] font-semibold cursor-pointer">
                                    Edit
                                </button>
                                @if($asset->ownership_scope === 'EMPLOYEE_ASSIGNABLE' && $asset->status !== 'ASSIGNED')
                                    <button type="button" @click="assignAssetId = '{{ $asset->id }}'; assignAssetName = '{{ addslashes($asset->name) }}'; showAssignModal = true"
                                            class="px-3 py-1.5 rounded-lg bg-[#0284c7] text-white text-[11px] font-semibold cursor-pointer">
                                        Serahkan
                                    </button>
                                @elseif($asset->status === 'ASSIGNED')
                                    <form method="POST" action="{{ route('assets.return', $asset->id) }}" class="inline">
                                        @csrf
                                        <button type="submit" class="px-3 py-1.5 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 text-[11px] font-semibold cursor-pointer">
                                            Kembalikan
                                        </button>
                                    </form>
                                @endif
                                @if($asset->status !== 'ASSIGNED')
                                    <form method="POST" action="{{ route('assets.destroy', $asset->id) }}" class="inline" onsubmit="return confirm('Hapus aset {{ $asset->code }} ke Recycle Bin?');">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="px-2.5 py-1.5 rounded-lg bg-rose-50 text-rose-600 text-[11px] font-semibold cursor-pointer">Hapus</button>
                                    </form>
                                @endif
                            @endcan
                        </td>
                    </tr>
                    @empty
                    <tr><td colspan="6" class="px-4 py-8 text-center text-slate-400">Belum ada data aset terdaftar.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/10">{{ $assets->links() }}</div>
    </div>

    <!-- Modal Tambah Aset -->
    <div x-show="showAddModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAddModal = false"></div>
        <div class="relative z-10 w-full max-w-3xl rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-5 sm:p-6 shadow-2xl max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
            <div class="flex items-center justify-between mb-4">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Daftarkan Aset Perusahaan / Karyawan</h3>
                <button type="button" @click="showAddModal = false" class="p-2 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer" aria-label="Tutup Modal Tambah Aset">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <form method="POST" action="{{ route('assets.store') }}" class="space-y-3 text-xs">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Kode Aset *</label>
                        <input type="text" name="code" required placeholder="AST-BLD-001" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] font-mono">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Nama Aset *</label>
                        <input type="text" name="name" required placeholder="Gedung Kantor Pusat / Laptop" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Kategori *</label>
                        <select name="category" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                            @foreach($categories as $k => $label)
                                <option value="{{ $k }}">{{ $label }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Lingkup *</label>
                        <select name="ownership_scope" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                            <option value="COMPANY_FACILITY">Aset Perusahaan (Bangunan/Kendaraan)</option>
                            <option value="EMPLOYEE_ASSIGNABLE">Inventaris Karyawan</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">No. Seri / Sertifikat SHM / BPKB</label>
                        <input type="text" name="serial_or_cert_no" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Lokasi Gedung / Cabang</label>
                        <input type="text" name="location" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Nilai Perolehan (IDR) *</label>
                        <input type="number" name="purchase_value" required min="0" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Masa Manfaat (Tahun)</label>
                        <input type="number" name="useful_life_years" value="5" min="1" max="100" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Tanggal Perolehan</label>
                        <input type="date" name="purchase_date" value="{{ now()->toDateString() }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-500 mb-1">Jadwal Maintenance</label>
                        <input type="date" name="maintenance_due_date" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3">
                    <button type="button" @click="showAddModal = false" class="min-h-[44px] px-4 rounded-xl bg-slate-100 dark:bg-white/10 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#0284c7] text-white font-semibold cursor-pointer">Simpan Aset</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Serah Terima Karyawan -->
    <div x-show="showAssignModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showAssignModal = false"></div>
        <div class="relative z-10 w-full max-w-xl rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-6 shadow-2xl max-h-[92vh] overflow-y-auto pb-24 sm:pb-6">
            <div class="flex items-start justify-between gap-4 mb-2">
                <div>
                    <h3 class="text-base font-bold text-slate-900 dark:text-white">Serahkan Aset ke Karyawan</h3>
                    <p class="text-xs text-slate-500 dark:text-zinc-400 mt-1" x-text="assignAssetName"></p>
                </div>
                <button type="button" @click="showAssignModal = false" aria-label="Tutup modal serah terima aset" class="p-1.5 rounded-lg text-slate-400 hover:text-slate-600 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <form method="POST" :action="'/assets/' + assignAssetId + '/assign'" class="space-y-3 text-xs mt-3">
                @csrf
                <div>
                    <label class="block text-[11px] font-semibold text-slate-500 mb-1">Pilih Karyawan *</label>
                    <select name="employee_id" required class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                        @foreach($employees as $emp)
                            <option value="{{ $emp->id }}">{{ $emp->full_name }} ({{ $emp->nik }} - {{ $emp->team }})</option>
                        @endforeach
                    </select>
                </div>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAssignModal = false" class="min-h-[44px] px-4 rounded-xl bg-slate-100 dark:bg-white/10 font-semibold cursor-pointer">Batal</button>
                    <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#0284c7] text-white font-semibold cursor-pointer">Serahkan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Edit Aset -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-[201] flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full max-w-2xl rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] p-6 shadow-2xl space-y-4 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-black/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Master Aset</h3>
                <button type="button" @click="showEditModal = false" class="p-1.5 rounded-lg text-slate-400">x</button>
            </div>
            <form method="POST" :action="'/assets/' + editAsset.id" class="grid grid-cols-2 gap-3">
                @csrf @method('PUT')
                <input type="text" name="code" x-model="editAsset.code" required class="input-apple !h-9 !text-xs font-mono">
                <input type="text" name="name" x-model="editAsset.name" required class="input-apple !h-9 !text-xs">
                <select name="category" x-model="editAsset.category" class="input-apple !h-9 !text-xs">
                    @foreach($categories as $k => $label)
                        <option value="{{ $k }}">{{ $label }}</option>
                    @endforeach
                </select>
                <select name="ownership_scope" x-model="editAsset.ownership_scope" class="input-apple !h-9 !text-xs">
                    <option value="COMPANY_FACILITY">Aset Perusahaan</option>
                    <option value="EMPLOYEE_ASSIGNABLE">Inventaris Karyawan</option>
                </select>
                <input type="text" name="serial_or_cert_no" x-model="editAsset.serial_or_cert_no" placeholder="No Seri / Sertifikat" class="input-apple !h-9 !text-xs">
                <input type="text" name="location" x-model="editAsset.location" placeholder="Lokasi" class="input-apple !h-9 !text-xs">
                <input type="number" name="purchase_value" x-model="editAsset.purchase_value" min="0" required class="input-apple !h-9 !text-xs font-mono">
                <input type="number" name="useful_life_years" x-model="editAsset.useful_life_years" min="1" max="100" class="input-apple !h-9 !text-xs font-mono">
                <div class="col-span-2 flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Modal Kategori Aset Dinamis -->
    <div x-show="showCategoryModal" x-cloak class="fixed inset-0 z-[202] flex items-end sm:items-center justify-center p-0 sm:p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-md" @click="showCategoryModal = false"></div>
        <div class="relative z-10 w-full max-w-lg rounded-t-[28px] sm:rounded-3xl bg-white dark:bg-[#1C1C1E] p-6 shadow-2xl space-y-4 text-xs">
            <div class="flex items-center justify-between pb-2 border-b border-black/10">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Master Kategori Aset (Dinamis)</h3>
                <button type="button" @click="showCategoryModal = false" class="p-1.5 rounded-lg text-slate-400">x</button>
            </div>
            <form method="POST" action="{{ route('assets.categories.store') }}" class="flex gap-2">
                @csrf
                <input type="text" name="code" required placeholder="KODE (cth: COLD_CHAIN)" class="input-apple !h-9 !text-xs font-mono w-40">
                <input type="text" name="label" required placeholder="Label Kategori *" class="input-apple !h-9 !text-xs flex-1">
                <button type="submit" class="btn-apple-filled !h-9 !px-3">+ Tambah</button>
            </form>
            <div class="divide-y divide-black/5 max-h-60 overflow-y-auto">
                @foreach($categories as $cCode => $cLbl)
                <div class="py-2 flex items-center justify-between">
                    <div><span class="font-mono font-bold">{{ $cCode }}</span> — {{ $cLbl }}</div>
                    <form method="POST" action="{{ route('assets.categories.destroy', $cCode) }}">@csrf @method('DELETE')<button type="submit" class="text-rose-600 font-bold hover:underline">Hapus</button></form>
                </div>
                @endforeach
            </div>
        </div>
    </div>
</div>
@endsection

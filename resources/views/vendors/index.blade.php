@extends('layouts.app')

@section('title', 'Master Vendor Pelayaran & Pengiriman Truk - GENIE ERP')
@section('page_title', 'Master Vendor Pelayaran & Truk')

@section('content')
<div x-data="vendorManagerApp()" class="space-y-5 pb-28 lg:pb-12">
    <!-- 1. Header -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 shadow-sm flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-1.5 text-[11px] font-semibold uppercase tracking-wider text-slate-400">
                @if(auth()->user()?->hasPermission('crm.view'))
                    <a href="{{ route('crm.index') }}" class="hover:text-sky-600 dark:hover:text-sky-400">CRM &amp; Relasi</a>
                @else
                    <a href="{{ route('dashboard') }}" class="hover:text-sky-600 dark:hover:text-sky-400">Operasional</a>
                @endif
                <span>/</span>
                <span class="text-sky-600 dark:text-sky-400">Master Vendor</span>
            </div>
            <h1 class="text-xl sm:text-2xl font-bold tracking-tight text-slate-900 dark:text-white mt-1">
                Master Vendor Pelayaran &amp; Pengiriman Truk
            </h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                Direktori terpusat mitra <strong>Vendor Pelayaran (Shipping Line &amp; DO)</strong> dan <strong>Vendor Pengiriman Truk (Ekspedisi / Trucking)</strong> lengkap dengan info armada, area layanan, rekening pembayaran, serta histori proyek.
            </p>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('vendors.export', ['vendor_type' => $vendorType, 'search' => $search]) }}"
               class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="download" class="w-3.5 h-3.5"></i> Export CSV
            </a>
            <button type="button" @click="openAdd('TRUCKING')"
                    class="btn-apple-gray !h-9 !px-3.5 !text-xs !text-amber-700 dark:!text-amber-300">
                <i data-lucide="truck" class="w-3.5 h-3.5 shrink-0"></i>
                <span>+ Vendor Truk</span>
            </button>
            <button type="button" @click="openAdd('SHIPPING_LINE')"
                    class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                <span>+ Vendor Pelayaran</span>
            </button>
        </div>
    </div>

    <!-- Flash -->
    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif
    @if($errors->any())
        <div class="rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/40 px-4 py-2.5 text-xs font-semibold text-rose-800 dark:text-rose-300">
            {{ $errors->first() }}
        </div>
    @endif

    <!-- 2. Bento KPI Cards (Horizontal Snap Slider Mobile + Grid Desktop) -->
    <div class="flex gap-3 overflow-x-auto snap-x snap-mandatory no-scrollbar -mx-4 px-4 pb-1 sm:grid sm:grid-cols-2 lg:grid-cols-4 sm:overflow-visible sm:mx-0 sm:px-0 sm:pb-0 sm:gap-3.5">
        <div class="snap-start shrink-0 w-[220px] sm:w-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400">Total Vendor</div>
            <div class="text-2xl font-bold font-mono text-slate-900 dark:text-white mt-1 tabular-nums">{{ $stats['total'] ?? $vendors->total() }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Mitra terdaftar di sistem</div>
        </div>
        <div class="snap-start shrink-0 w-[220px] sm:w-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-sky-600 dark:text-sky-400">Vendor Pelayaran</div>
            <div class="text-2xl font-bold font-mono text-sky-600 dark:text-sky-400 mt-1 tabular-nums">{{ $stats['shipping'] ?? 0 }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Shipping Line &amp; Penebusan DO</div>
        </div>
        <div class="snap-start shrink-0 w-[220px] sm:w-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-amber-600 dark:text-amber-400">Vendor Pengiriman Truk</div>
            <div class="text-2xl font-bold font-mono text-amber-600 dark:text-amber-400 mt-1 tabular-nums">{{ $stats['trucking'] ?? 0 }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Trailer, Wingbox, Fuso &amp; Inland</div>
        </div>
        <div class="snap-start shrink-0 w-[220px] sm:w-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-4 shadow-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-emerald-600 dark:text-emerald-400">Vendor Aktif</div>
            <div class="text-2xl font-bold font-mono text-emerald-600 dark:text-emerald-400 mt-1 tabular-nums">{{ $stats['active'] ?? 0 }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Siap dipilih di DO &amp; Traffic</div>
        </div>
    </div>

    <!-- 3. Filter Tabs + Search Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-3.5 shadow-xs flex flex-col lg:flex-row lg:items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-1.5">
            <a href="{{ route('vendors.index', array_filter(['search' => $search, 'status' => $statusFilter])) }}"
               class="px-3 py-1.5 rounded-xl text-xs font-semibold transition-all {{ empty($vendorType) ? 'bg-sky-600 text-white shadow-xs' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/[0.1]' }}">
                Semua ({{ $stats['total'] ?? 0 }})
            </a>
            <a href="{{ route('vendors.index', array_filter(['vendor_type' => 'SHIPPING_LINE', 'search' => $search, 'status' => $statusFilter])) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $vendorType === 'SHIPPING_LINE' ? 'bg-sky-600 text-white shadow-xs' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/[0.1]' }}">
                <i data-lucide="ship" class="w-3.5 h-3.5"></i> Vendor Pelayaran ({{ $stats['shipping'] ?? 0 }})
            </a>
            <a href="{{ route('vendors.index', array_filter(['vendor_type' => 'TRUCKING', 'search' => $search, 'status' => $statusFilter])) }}"
               class="inline-flex items-center gap-1.5 px-3 py-1.5 rounded-xl text-xs font-semibold transition-all {{ $vendorType === 'TRUCKING' ? 'bg-amber-600 text-white shadow-xs' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-700 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/[0.1]' }}">
                <i data-lucide="truck" class="w-3.5 h-3.5"></i> Vendor Pengiriman Truk ({{ $stats['trucking'] ?? 0 }})
            </a>
        </div>

        <form method="GET" action="{{ route('vendors.index') }}" class="flex flex-wrap items-center gap-2">
            @if(!empty($vendorType))
                <input type="hidden" name="vendor_type" value="{{ $vendorType }}">
            @endif
            <div class="relative">
                <i data-lucide="search" class="w-3.5 h-3.5 text-slate-400 absolute left-3 top-1/2 -translate-y-1/2"></i>
                <input type="text" name="search" value="{{ $search ?? '' }}" placeholder="Cari nama, kode, area, armada..."
                       class="input-apple !h-8 !pl-8 !text-xs w-56 sm:w-64">
            </div>
            <select name="status" class="input-apple !h-8 !py-1 !text-xs w-32">
                <option value="">Semua Status</option>
                <option value="active" {{ ($statusFilter ?? '') === 'active' ? 'selected' : '' }}>Aktif</option>
                <option value="inactive" {{ ($statusFilter ?? '') === 'inactive' ? 'selected' : '' }}>Nonaktif</option>
            </select>
            <button type="submit" class="btn-apple-gray !h-8 !px-3 !text-xs">Filter</button>
        </form>
    </div>

    <!-- 4. Vendor Table -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-xs">
        <div class="overflow-x-auto custom-scrollbar relative">
            <table class="w-full text-left text-xs text-slate-700 dark:text-slate-200 border-separate border-spacing-0 min-w-max whitespace-nowrap">
                <thead class="bg-slate-50 dark:bg-white/[0.04] text-[10px] uppercase tracking-wider text-slate-500 dark:text-slate-400 font-bold border-b border-black/5 dark:border-white/10">
                    <tr>
                        <th class="px-5 py-3.5">Tipe &amp; Vendor</th>
                        <th class="px-5 py-3.5">PIC &amp; Kontak</th>
                        <th class="px-5 py-3.5">Armada / Area Layanan</th>
                        <th class="px-5 py-3.5">Rekening Pembayaran</th>
                        <th class="px-5 py-3.5 text-center">Proyek</th>
                        <th class="px-5 py-3.5 text-center">Status</th>
                        <th class="px-5 py-3.5 text-right sticky right-0 z-20 bg-slate-50/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/5 dark:border-white/10">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($vendors as $vendor)
                        @php $isTruck = ($vendor->vendor_type ?? 'SHIPPING_LINE') === 'TRUCKING'; @endphp
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                            <td class="px-5 py-3.5">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded-md text-[10px] font-bold uppercase {{ $isTruck ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300' }}">
                                        {{ $isTruck ? 'Truk' : 'Pelayaran' }}
                                    </span>
                                    <a href="{{ route('vendors.show', $vendor->id) }}" class="font-bold text-slate-900 dark:text-white hover:text-sky-600 dark:hover:text-sky-400 transition-colors">
                                        {{ $vendor->name }}
                                    </a>
                                </div>
                                <div class="font-mono text-[11px] text-slate-400 mt-0.5">{{ $vendor->code }}</div>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $vendor->pic_name ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">
                                    {{ $vendor->pic_phone ?? '-' }} {{ $vendor->pic_email ? '• ' . $vendor->pic_email : '' }}
                                </div>
                            </td>
                            <td class="px-5 py-3.5">
                                <div class="font-medium text-slate-800 dark:text-slate-200 max-w-[220px] truncate">{{ $vendor->fleet_types ?: ($isTruck ? 'Armada Umum' : 'Layanan Shipping Line') }}</div>
                                <div class="text-[11px] text-slate-400 max-w-[220px] truncate">{{ $vendor->service_area ?: ($vendor->portal_url ?: '-') }}</div>
                            </td>
                            <td class="px-5 py-3.5">
                                @if($vendor->bank_name)
                                    <div class="font-mono font-semibold text-slate-800 dark:text-slate-200">{{ $vendor->bank_name }}: {{ $vendor->bank_account_no }}</div>
                                    <div class="text-[11px] text-slate-400">a.n {{ $vendor->bank_account_name }}</div>
                                @else
                                    <span class="text-slate-400 italic">Belum diisi</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-bold bg-slate-100 dark:bg-white/10">
                                    {{ $vendor->shipments_count ?? 0 }}
                                </span>
                            </td>
                            <td class="px-5 py-3.5 text-center">
                                @if($vendor->is_active)
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-500/15 text-emerald-700 dark:text-emerald-300">Aktif</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-rose-500/15 text-rose-700 dark:text-rose-300">Nonaktif</span>
                                @endif
                            </td>
                            <td class="px-5 py-3.5 text-right whitespace-nowrap sticky right-0 z-10 bg-white/95 dark:bg-[#1C1C1E]/95 backdrop-blur-md border-l border-black/5 dark:border-white/10">
                                <div class="inline-flex items-center justify-end gap-1.5"
                                     x-data="{ openMenu: false, mTop: 0, mRight: 16, toggleMenu(btn) { const r = btn.getBoundingClientRect(); this.mTop = Math.min(r.bottom + 4, window.innerHeight - 170); this.mRight = Math.max(12, window.innerWidth - r.right); this.openMenu = !this.openMenu; } }">
                                    <a href="{{ route('vendors.show', $vendor->id) }}" class="btn-apple-gray !h-8 !px-2.5 !text-[11px]" title="Detail Vendor">
                                        Detail
                                    </a>
                                    <button type="button" @click="openEdit('{{ $vendor->id }}')" class="btn-apple-gray !h-8 !px-2.5 !text-[11px]" title="Edit Vendor">
                                        Edit
                                    </button>
                                    <button type="button"
                                            @click="toggleMenu($el)"
                                            @keydown.escape.window="openMenu = false"
                                            class="btn-apple-gray !h-8 !w-8 !p-0 flex items-center justify-center"
                                            title="Aksi lainnya"
                                            aria-label="Aksi lainnya untuk {{ $vendor->name }}">
                                        <i data-lucide="more-horizontal" class="w-4 h-4"></i>
                                    </button>

                                    <div x-show="openMenu"
                                         x-cloak
                                         @click.outside="openMenu = false"
                                         :style="'top:' + mTop + 'px; right:' + mRight + 'px;'"
                                         class="fixed z-[60] w-48 rounded-xl bg-white dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 shadow-xl py-1 text-left text-xs divide-y divide-black/5 dark:divide-white/10">
                                        <div class="py-1">
                                            @if($vendor->pic_email)
                                                <a href="{{ route('email-center.index', ['account' => $isTruck ? 'traffic' : 'do', 'compose' => 1, 'to' => $vendor->pic_email, 'subject' => 'Koordinasi Operasional ' . $vendor->name]) }}"
                                                   class="flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10">
                                                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                                                    <span>Kirim Email</span>
                                                </a>
                                            @endif
                                            <form action="{{ route('vendors.toggle-status', $vendor->id) }}" method="POST">
                                                @csrf
                                                @method('PATCH')
                                                <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-slate-700 dark:text-slate-200 hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
                                                    <i data-lucide="{{ $vendor->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 text-amber-600"></i>
                                                    <span>{{ $vendor->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                                </button>
                                            </form>
                                        </div>
                                        <div class="py-1">
                                            <form action="{{ route('vendors.destroy', $vendor->id) }}" method="POST" onsubmit="return confirm('Hapus vendor {{ addslashes($vendor->name) }}?');">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="w-full flex items-center gap-2 px-3 py-2 text-rose-600 dark:text-rose-400 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                                    <span>Hapus Vendor</span>
                                                </button>
                                            </form>
                                        </div>
                                    </div>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="7" class="px-6 py-12 text-center text-slate-400">
                                Belum ada data vendor sesuai filter. Klik tombol <strong>Vendor Pelayaran</strong> atau <strong>Vendor Truk</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        @if($vendors->hasPages())
            <div class="px-5 py-3.5 border-t border-black/5 dark:border-white/10">
                {{ $vendors->links() }}
            </div>
        @endif
    </div>

    <!-- 5. Add / Edit Vendor Modal (Shared Clean Modal) -->
    <div x-show="showModal" x-cloak class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showModal = false"></div>
        <div class="relative z-10 w-full max-w-4xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-2xl border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 max-h-[92vh] overflow-y-auto space-y-4 text-xs pb-24 sm:pb-6">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-base font-bold text-slate-900 dark:text-white" x-text="isEditing ? 'Edit Data Vendor' : 'Daftarkan Vendor Baru'"></h3>
                <button type="button" @click="showModal = false" class="btn-apple-gray !p-2 rounded-full" aria-label="Tutup Modal Vendor">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form :action="isEditing ? '/vendors/' + form.id : '{{ route('vendors.store') }}'" method="POST" class="space-y-3.5">
                @csrf
                <template x-if="isEditing"><input type="hidden" name="_method" value="PUT"></template>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Kategori Vendor *</label>
                        <select name="vendor_type" x-model="form.vendor_type" class="input-apple !h-9 !text-xs w-full" required>
                            <option value="SHIPPING_LINE">Vendor Pelayaran (Shipping Line)</option>
                            <option value="TRUCKING">Vendor Pengiriman Truk</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold mb-1">Nama Perusahaan Vendor *</label>
                        <input type="text" name="name" x-model="form.name" required placeholder="Contoh: PT Maersk Indonesia / PT Dunex Trucking" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Nama PIC</label>
                        <input type="text" name="pic_name" x-model="form.pic_name" placeholder="Nama kontak" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">No. Telepon / WhatsApp</label>
                        <input type="text" name="pic_phone" x-model="form.pic_phone" placeholder="+62812..." class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Email Resmi</label>
                        <input type="email" name="pic_email" x-model="form.pic_email" placeholder="ops@vendor.co.id" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1" x-text="form.vendor_type === 'TRUCKING' ? 'Jenis Armada Truk' : 'Jenis Layanan Pelayaran'"></label>
                        <input type="text" name="fleet_types" x-model="form.fleet_types" placeholder="Contoh: Trailer 20ft/40ft, Wingbox, CDD / FCL Reefer" class="input-apple !h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Rute / Area Operasional</label>
                        <input type="text" name="service_area" x-model="form.service_area" placeholder="Contoh: Tanjung Priok - Jabodetabek - Cikarang" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">NPWP Vendor</label>
                        <input type="text" name="npwp" x-model="form.npwp" placeholder="01.234.567.8-901.000" class="input-apple !h-9 !text-xs font-mono w-full">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Portal / Website Tracking (URL)</label>
                        <input type="url" name="portal_url" x-model="form.portal_url" placeholder="https://portal.vendor.com" class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold mb-1">Alamat Kantor / Pool Armada</label>
                    <textarea name="address" x-model="form.address" rows="2" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>

                <div class="rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.05] dark:border-white/[0.08] p-3 space-y-2">
                    <div class="text-[11px] font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Rekening Bank Pembayaran</div>
                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                        <input type="text" name="bank_name" x-model="form.bank_name" placeholder="Nama Bank (BCA/Mandiri)" class="input-apple !h-8 !text-xs">
                        <input type="text" name="bank_account_no" x-model="form.bank_account_no" placeholder="Nomor Rekening" class="input-apple !h-8 !text-xs font-mono sm:col-span-2">
                    </div>
                    <input type="text" name="bank_account_name" x-model="form.bank_account_name" placeholder="Atas Nama Rekening" class="input-apple !h-8 !text-xs w-full">
                </div>

                <div>
                    <label class="block text-[11px] font-semibold mb-1">Catatan SLA / Kontrak</label>
                    <textarea name="notes" x-model="form.notes" rows="2" placeholder="Catatan tarif kontrak, termin pembayaran, atau SLA pengiriman..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs" x-text="isEditing ? 'Simpan Perubahan' : 'Simpan Vendor'"></button>
                </div>
            </form>
        </div>
    </div>
</div>

<script>
window.__vendorRows = {{ \Illuminate\Support\Js::from($vendors->getCollection()->keyBy('id')->map(fn ($v) => [
    'id' => $v->id,
    'vendor_type' => $v->vendor_type ?: 'SHIPPING_LINE',
    'name' => $v->name,
    'pic_name' => $v->pic_name ?? '',
    'pic_phone' => $v->pic_phone ?? '',
    'pic_email' => $v->pic_email ?? '',
    'portal_url' => $v->portal_url ?? '',
    'address' => $v->address ?? '',
    'npwp' => $v->npwp ?? '',
    'fleet_types' => $v->fleet_types ?? '',
    'service_area' => $v->service_area ?? '',
    'bank_name' => $v->bank_name ?? '',
    'bank_account_no' => $v->bank_account_no ?? '',
    'bank_account_name' => $v->bank_account_name ?? '',
    'notes' => $v->notes ?? '',
])) }};

function vendorManagerApp() {
    return {
        showModal: false,
        isEditing: false,
        form: {
            id: '',
            vendor_type: 'SHIPPING_LINE',
            name: '',
            pic_name: '',
            pic_phone: '',
            pic_email: '',
            portal_url: '',
            address: '',
            npwp: '',
            fleet_types: '',
            service_area: '',
            bank_name: '',
            bank_account_no: '',
            bank_account_name: '',
            notes: '',
        },
        openAdd(defaultType) {
            this.isEditing = false;
            this.form = {
                id: '',
                vendor_type: defaultType || 'SHIPPING_LINE',
                name: '', pic_name: '', pic_phone: '', pic_email: '',
                portal_url: '', address: '', npwp: '', fleet_types: '',
                service_area: '', bank_name: '', bank_account_no: '',
                bank_account_name: '', notes: '',
            };
            this.showModal = true;
        },
        openEdit(id) {
            const row = (window.__vendorRows || {})[id];
            if (!row) return;
            this.isEditing = true;
            this.form = { ...row };
            this.showModal = true;
        }
    };
}
</script>
@endsection

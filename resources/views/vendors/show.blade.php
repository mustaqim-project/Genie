@extends('layouts.app')

@section('title', "Detail Vendor - {$vendor->name}")
@section('page_title', $vendor->name)

@section('content')
@php $isTruck = ($vendor->vendor_type ?? 'SHIPPING_LINE') === 'TRUCKING'; @endphp
<div x-data="{ showEditModal: false, showAddRateModal: false, showEditRateModal: false, editRate: { id: '', rate_code: '', service_type: 'TRUCKING', route_origin: '', route_destination: '', container_size: '', unit: 'CONTAINER', currency: 'IDR', rate_amount: 0, valid_from: '', valid_to: '', notes: '' } }"
     @keydown.escape.window="showEditModal = false; showAddRateModal = false; showEditRateModal = false"
     class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    <x-module-header
        :title="$vendor->name"
        :subtitle="'Kode Mitra: ' . $vendor->code"
        :badge="$vendor->vendor_type_label . ' · ' . ($vendor->is_active ? 'Aktif' : 'Nonaktif')"
        :badge-tone="$isTruck ? 'amber' : 'sky'"
        :breadcrumbs="[
            ['label' => 'Master Vendor', 'url' => route('vendors.index')],
            ['label' => $vendor->code],
        ]"
    >
        <x-slot name="actions">
            @if($vendor->pic_email)
                <a href="{{ route('email-center.index', ['account' => $isTruck ? 'traffic' : 'do', 'compose' => 1, 'to' => $vendor->pic_email, 'subject' => 'Koordinasi ' . $vendor->name]) }}"
                   class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400 shrink-0"></i>
                    <span>Kirim Email</span>
                </a>
            @endif
            @if($vendor->portal_url)
                <a href="{{ $vendor->portal_url }}" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                    <i data-lucide="external-link" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Buka Portal</span>
                </a>
            @endif
            @canany(['vendor.edit', 'do.manage', 'setting.manage', 'crm.manage', 'traffic.process'])
            <button type="button" @click="showEditModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="edit-3" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Edit Vendor</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <!-- Overview Unified Surface -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-5 space-y-3 text-xs">
                <div class="text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Kontak PIC &amp; Legal</div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Nama PIC</span><strong class="text-slate-900 dark:text-white">{{ $vendor->pic_name ?? '-' }}</strong></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Email Resmi</span><span class="text-sky-600 dark:text-sky-400">{{ $vendor->pic_email ?? '-' }}</span></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Telepon / WhatsApp</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->pic_phone ?? '-' }}</span></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">NPWP</span><span class="font-mono text-slate-800 dark:text-slate-200 tabular-nums">{{ $vendor->npwp ?? '-' }}</span></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Alamat Kantor / Pool</span><span class="text-slate-600 dark:text-slate-300">{{ $vendor->address ?? '-' }}</span></div>
            </div>

            <div class="p-5 space-y-3 text-xs">
                <div class="text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Spesifikasi Layanan &amp; Armada</div>
                <div><span class="text-slate-500 dark:text-slate-400 block">{{ $isTruck ? 'Jenis Armada Truk' : 'Layanan Pelayaran' }}</span><strong class="text-slate-900 dark:text-white">{{ $vendor->fleet_types ?: '-' }}</strong></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Area / Rute Layanan</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->service_area ?: '-' }}</span></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Catatan Kontrak / SLA</span><span class="text-slate-600 dark:text-slate-300 whitespace-pre-wrap">{{ $vendor->notes ?: '-' }}</span></div>
            </div>

            <div class="p-5 space-y-3 text-xs">
                <div class="text-[11px] font-bold tracking-normal text-slate-500 dark:text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Rekening Pembayaran &amp; Aktivitas</div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Bank</span><strong class="text-slate-900 dark:text-white">{{ $vendor->bank_name ?? '-' }}</strong></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">No. Rekening</span><strong class="font-mono text-slate-900 dark:text-white tabular-nums">{{ $vendor->bank_account_no ?? '-' }}</strong></div>
                <div><span class="text-slate-500 dark:text-slate-400 block">Atas Nama</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->bank_account_name ?? '-' }}</span></div>
                <div class="pt-2 border-t border-black/[0.05] dark:border-white/[0.08]">
                    <span class="text-slate-500 dark:text-slate-400 block">Total Shipment Terhubung</span>
                    @php $totalShipmentsCount = $vendor->shipments_count + ($truckingShipments->count() ?? 0); @endphp
                    <span class="text-lg font-bold font-mono tabular-nums {{ $totalShipmentsCount > 0 ? 'text-sky-600 dark:text-sky-400' : 'text-slate-900 dark:text-white' }}">{{ $totalShipmentsCount }} Proyek</span>
                </div>
            </div>
        </div>
    </div>

    <!-- Riwayat Shipment -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-xs font-bold tracking-normal text-slate-700 dark:text-slate-200">Riwayat Penugasan Terbaru</h2>
        </div>
        <div class="table-responsive">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-5 py-2.5">No. Proyek</th>
                        <th class="px-5 py-2.5">No. B/L / AWB</th>
                        <th class="px-5 py-2.5">Tahap</th>
                        <th class="px-5 py-2.5 text-right">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                    @php $allJobs = $vendor->shipments->merge($truckingShipments ?? collect())->unique('id')->take(10); @endphp
                    @forelse($allJobs as $shp)
                        <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                            <td class="px-5 py-3 font-mono font-bold text-sky-600 dark:text-sky-400">
                                <a href="{{ route('core.document.show', $shp->id) }}" class="hover:underline">{{ $shp->project_no }}</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $shp->nomor_bl_awb ?: '-' }}</td>
                            <td class="px-5 py-3"><span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[11px] font-bold">{{ $shp->status_tahap }}</span></td>
                            <td class="px-5 py-3 text-right font-mono text-slate-500 dark:text-slate-400 tabular-nums">{{ $shp->created_at?->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada penugasan proyek untuk vendor ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Master Tarif Vendor (vendor_rates) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white">Daftar Tarif Layanan Vendor</h2>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Referensi tarif kontrak untuk Quotation, Penebusan DO, dan Surat Jalan Trucking</p>
            </div>
            @canany(['vendor.create', 'do.manage', 'setting.manage', 'crm.manage', 'traffic.process'])
            <button type="button" @click="showAddRateModal = true" class="btn-apple-filled !h-9 !px-3.5 !text-xs cursor-pointer">
                <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Tambah Tarif</span>
            </button>
            @endcanany
        </div>
        <div class="table-responsive">
            <table class="w-full text-left text-xs border-collapse">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] uppercase tracking-wider text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-4 py-3">Kode &amp; Layanan</th>
                        <th class="px-4 py-3">Rute Asal &rarr; Tujuan</th>
                        <th class="px-4 py-3">Ukuran / Satuan</th>
                        <th class="px-4 py-3 text-right">Tarif</th>
                        <th class="px-4 py-3">Masa Berlaku</th>
                        <th class="px-4 py-3 text-center">Status</th>
                        <th class="px-4 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-slate-800 dark:text-slate-100">
                    @forelse($vendorRates ?? [] as $rate)
                    <tr class="hover:bg-slate-50/70 dark:hover:bg-white/[0.03] transition-colors">
                        <td class="px-4 py-3">
                            <span class="font-mono font-bold text-slate-900 dark:text-white">{{ $rate->rate_code }}</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $rate->service_type }}</div>
                        </td>
                        <td class="px-4 py-3">{{ $rate->route_origin ?: '-' }} &rarr; {{ $rate->route_destination ?: '-' }}</td>
                        <td class="px-4 py-3 font-mono">{{ $rate->container_size ?: '-' }} / {{ $rate->unit }}</td>
                        <td class="px-4 py-3 text-right font-mono font-bold tabular-nums">{{ $rate->currency }} {{ number_format($rate->rate_amount, 0, ',', '.') }}</td>
                        <td class="px-4 py-3 font-mono text-[11px] tabular-nums">{{ $rate->valid_from ? $rate->valid_from->format('d/m/Y') : '-' }} s/d {{ $rate->valid_to ? $rate->valid_to->format('d/m/Y') : '-' }}</td>
                        <td class="px-4 py-3 text-center">
                            <span class="inline-flex px-2 py-0.5 rounded-full text-[11px] font-bold {{ $rate->is_active ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-slate-200 dark:bg-white/10 text-slate-600 dark:text-slate-300' }}">{{ $rate->is_active ? 'AKTIF' : 'NONAKTIF' }}</span>
                        </td>
                        <td class="px-4 py-3 text-right whitespace-nowrap">
                            @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['vendor.edit', 'vendor.delete', 'do.manage', 'setting.manage', 'crm.manage', 'traffic.process']))
                            <x-action-menu label="Aksi Tarif {{ $rate->rate_code }}" size="sm">
                                @canany(['vendor.edit', 'do.manage', 'setting.manage', 'crm.manage', 'traffic.process'])
                                <button type="button"
                                        @click="editRate = {{ \Illuminate\Support\Js::from([
                                            'id' => $rate->id,
                                            'rate_code' => $rate->rate_code,
                                            'service_type' => $rate->service_type,
                                            'route_origin' => $rate->route_origin,
                                            'route_destination' => $rate->route_destination,
                                            'container_size' => $rate->container_size,
                                            'unit' => $rate->unit,
                                            'currency' => $rate->currency,
                                            'rate_amount' => $rate->rate_amount,
                                            'valid_from' => $rate->valid_from?->format('Y-m-d') ?? '',
                                            'valid_to' => $rate->valid_to?->format('Y-m-d') ?? '',
                                            'notes' => $rate->notes ?? '',
                                        ]) }}; showEditRateModal = true; open = false"
                                        class="action-menu-item">
                                    <i data-lucide="pencil" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                    <span>Edit Tarif</span>
                                </button>
                                <form action="{{ route('vendors.rates.toggle', $rate->id) }}" method="POST">
                                    @csrf
                                    @method('PATCH')
                                    <button type="submit" class="action-menu-item">
                                        <i data-lucide="{{ $rate->is_active ? 'pause-circle' : 'play-circle' }}" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>{{ $rate->is_active ? 'Nonaktifkan' : 'Aktifkan' }}</span>
                                    </button>
                                </form>
                                @endcanany
                                @canany(['vendor.delete', 'do.manage', 'setting.manage', 'crm.manage', 'traffic.process'])
                                <div class="action-menu-divider"></div>
                                <form action="{{ route('vendors.rates.destroy', $rate->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus tarif {{ $rate->rate_code }}?', { isDanger: true, confirmText: 'Ya, Lanjutkan' });">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="action-menu-item action-menu-item-danger">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Hapus Tarif</span>
                                    </button>
                                </form>
                                @endcanany
                            </x-action-menu>
                            @endif
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-4 py-8 text-center text-slate-500 dark:text-slate-400">Belum ada tarif layanan terdaftar untuk vendor ini.</td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Datalist Master Pelabuhan dari DB (Zero Hardcoding) -->
    <datalist id="vendor-ports-list">
        @foreach($ports ?? [] as $portCode => $portLabel)
            <option value="{{ $portCode }}">{{ $portLabel }}</option>
        @endforeach
    </datalist>

    <!-- Add Rate Modal -->
    <div x-show="showAddRateModal" x-cloak role="dialog" aria-modal="true" aria-label="Tambah Tarif Vendor" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60" @click="showAddRateModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-xl max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Tarif Vendor: {{ $vendor->name }}</h3>
                <button type="button" @click="showAddRateModal = false" aria-label="Tutup modal tambah tarif" class="btn-apple-gray !p-2 rounded-full"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>
            <form action="{{ route('vendors.rates.store', $vendor->id) }}" method="POST" class="space-y-3">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="rate_code" aria-label="Kode Tarif" placeholder="Kode Tarif (opsional)" class="input-apple !h-10 sm:!h-9 !text-xs font-mono">
                    <input type="text" name="service_type" required aria-label="Jenis Layanan" value="{{ $isTruck ? 'TRUCKING' : 'DO_FEE' }}" placeholder="Jenis Layanan (TRUCKING, DO_FEE, THC)" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="container_size" aria-label="Ukuran Kontainer atau Armada" placeholder="Ukuran (20FT/40HC/FUSO)" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="text" name="route_origin" list="vendor-ports-list" aria-label="Rute Asal" placeholder="Asal (Cari kode/kota)" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="route_destination" list="vendor-ports-list" aria-label="Rute Tujuan" placeholder="Tujuan (Cari kode/kota)" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="unit" required aria-label="Satuan" value="CONTAINER" placeholder="Satuan (CONTAINER/DOC/TRIP)" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="currency" required aria-label="Mata Uang" value="IDR" class="input-apple !h-10 sm:!h-9 !text-xs font-mono">
                    <input type="number" name="rate_amount" required min="0" step="any" aria-label="Nominal Tarif" placeholder="Nominal Tarif *" class="input-apple !h-10 sm:!h-9 !text-xs font-mono tabular-nums">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <div>
                        <label for="add_rate_valid_from" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Berlaku Dari</label>
                        <input id="add_rate_valid_from" type="date" name="valid_from" class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                    </div>
                    <div>
                        <label for="add_rate_valid_to" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Berlaku Sampai</label>
                        <input id="add_rate_valid_to" type="date" name="valid_to" class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                    </div>
                </div>
                <textarea name="notes" rows="2" aria-label="Catatan tarif" placeholder="Catatan tarif..." class="input-apple !py-1.5 !text-xs w-full"></textarea>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showAddRateModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">Simpan Tarif</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Rate Modal -->
    <div x-show="showEditRateModal" x-cloak role="dialog" aria-modal="true" aria-label="Edit Tarif Vendor" class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60" @click="showEditRateModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-xl max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 rounded-t-[28px] sm:rounded-[24px] p-5 sm:p-6 pb-24 sm:pb-6 space-y-4 text-xs shadow-2xl">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Tarif Vendor</h3>
                <button type="button" @click="showEditRateModal = false" aria-label="Tutup modal edit tarif" class="btn-apple-gray !p-2 rounded-full"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>
            <form :action="'/vendors/rates/' + editRate.id" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="rate_code" x-model="editRate.rate_code" aria-label="Kode Tarif" class="input-apple !h-10 sm:!h-9 !text-xs font-mono">
                    <input type="text" name="service_type" required x-model="editRate.service_type" aria-label="Jenis Layanan" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="container_size" x-model="editRate.container_size" aria-label="Ukuran" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="text" name="route_origin" list="vendor-ports-list" x-model="editRate.route_origin" aria-label="Rute Asal" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="route_destination" list="vendor-ports-list" x-model="editRate.route_destination" aria-label="Rute Tujuan" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="unit" required x-model="editRate.unit" aria-label="Satuan" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="currency" required x-model="editRate.currency" aria-label="Mata Uang" class="input-apple !h-10 sm:!h-9 !text-xs font-mono">
                    <input type="number" name="rate_amount" required min="0" step="any" x-model="editRate.rate_amount" aria-label="Nominal Tarif" class="input-apple !h-10 sm:!h-9 !text-xs font-mono tabular-nums">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                    <input type="date" name="valid_from" x-model="editRate.valid_from" aria-label="Berlaku Dari" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="date" name="valid_to" x-model="editRate.valid_to" aria-label="Berlaku Sampai" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <textarea name="notes" rows="2" x-model="editRate.notes" aria-label="Catatan tarif" class="input-apple !py-1.5 !text-xs w-full"></textarea>
                <div class="flex justify-end gap-2 pt-2">
                    <button type="button" @click="showEditRateModal = false" class="btn-apple-gray">Batal</button>
                    <button type="submit" class="btn-apple-filled cursor-pointer">Perbarui Tarif</button>
                </div>
            </form>
        </div>
    </div>

    <!-- Edit Modal -->
    <div x-show="showEditModal" x-cloak role="dialog" aria-modal="true" aria-label="Edit Data Vendor" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showEditModal = false"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 max-h-[92vh] sm:max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Data {{ $vendor->name }}</h3>
                <button type="button" @click="showEditModal = false" aria-label="Tutup modal edit vendor" class="btn-apple-gray !p-2 rounded-full"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>
            <form action="{{ route('vendors.update', $vendor->id) }}" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="vshow_type" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Kategori Vendor</label>
                        <select id="vshow_type" name="vendor_type" class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                            <option value="SHIPPING_LINE" {{ !$isTruck ? 'selected' : '' }}>Vendor Pelayaran</option>
                            <option value="TRUCKING" {{ $isTruck ? 'selected' : '' }}>Vendor Pengiriman Truk</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label for="vshow_name" class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Vendor *</label>
                        <input id="vshow_name" type="text" name="name" value="{{ $vendor->name }}" required class="input-apple !h-10 sm:!h-9 !text-xs w-full">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="text" name="pic_name" value="{{ $vendor->pic_name }}" aria-label="Nama PIC" placeholder="PIC" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="pic_phone" value="{{ $vendor->pic_phone }}" aria-label="No Telepon / WhatsApp" placeholder="Telp / WA" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="email" name="pic_email" value="{{ $vendor->pic_email }}" aria-label="Email Resmi" placeholder="Email" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" name="fleet_types" value="{{ $vendor->fleet_types }}" aria-label="Jenis Armada / Layanan" placeholder="Jenis Armada / Layanan" class="input-apple !h-10 sm:!h-9 !text-xs">
                    <input type="text" name="service_area" value="{{ $vendor->service_area }}" aria-label="Area Operasional" placeholder="Area Operasional" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" name="npwp" value="{{ $vendor->npwp }}" aria-label="NPWP Vendor" placeholder="NPWP" class="input-apple !h-10 sm:!h-9 !text-xs font-mono">
                    <input type="url" name="portal_url" value="{{ $vendor->portal_url }}" aria-label="URL Portal" placeholder="URL Portal" class="input-apple !h-10 sm:!h-9 !text-xs">
                </div>
                <textarea name="address" rows="2" aria-label="Alamat Vendor" placeholder="Alamat" class="input-apple !py-1.5 !text-xs w-full">{{ $vendor->address }}</textarea>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="bank_name" value="{{ $vendor->bank_name }}" aria-label="Nama Bank" placeholder="Bank" class="input-apple !h-9 !text-xs">
                    <input type="text" name="bank_account_no" value="{{ $vendor->bank_account_no }}" aria-label="Nomor Rekening" placeholder="No. Rekening" class="input-apple !h-9 !text-xs font-mono">
                    <input type="text" name="bank_account_name" value="{{ $vendor->bank_account_name }}" aria-label="Atas Nama Rekening" placeholder="Atas Nama" class="input-apple !h-9 !text-xs">
                </div>
                <textarea name="notes" rows="2" aria-label="Catatan SLA atau Kontrak" placeholder="Catatan SLA / Kontrak" class="input-apple !py-1.5 !text-xs w-full">{{ $vendor->notes }}</textarea>
                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray">Batal</button>
                    @canany(['do.manage', 'setting.manage', 'crm.manage', 'traffic.process'])
                    <button type="submit" class="btn-apple-filled cursor-pointer">Simpan Perubahan</button>
                    @endcanany
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', "Detail Vendor - {$vendor->name}")
@section('page_title', $vendor->name)

@section('content')
@php $isTruck = ($vendor->vendor_type ?? 'SHIPPING_LINE') === 'TRUCKING'; @endphp
<div x-data="{ showEditModal: false }" class="space-y-5">
    <!-- Header -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 shadow-sm flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-400">
                <a href="{{ route('vendors.index') }}" class="hover:text-sky-600 dark:hover:text-sky-400 font-semibold flex items-center gap-1">
                    <i data-lucide="arrow-left" class="w-3.5 h-3.5"></i> Master Vendor
                </a>
                <span>/</span>
                <span class="font-mono text-slate-700 dark:text-slate-200">{{ $vendor->code }}</span>
            </div>
            <div class="flex flex-wrap items-center gap-2.5 mt-1.5">
                <h1 class="text-xl sm:text-2xl font-bold text-slate-900 dark:text-white">{{ $vendor->name }}</h1>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold uppercase {{ $isTruck ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-sky-500/15 text-sky-700 dark:text-sky-300' }}">
                    {{ $vendor->vendor_type_label }}
                </span>
                <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $vendor->is_active ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300' : 'bg-rose-500/15 text-rose-700 dark:text-rose-300' }}">
                    {{ $vendor->is_active ? 'Aktif' : 'Nonaktif' }}
                </span>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2">
            @if($vendor->pic_email)
                <a href="{{ route('email-center.index', ['account' => $isTruck ? 'traffic' : 'do', 'compose' => 1, 'to' => $vendor->pic_email, 'subject' => 'Koordinasi ' . $vendor->name]) }}"
                   class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                    <i data-lucide="mail" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i> Kirim Email
                </a>
            @endif
            @if($vendor->portal_url)
                <a href="{{ $vendor->portal_url }}" target="_blank" rel="noopener noreferrer" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i> Buka Portal
                </a>
            @endif
            <button type="button" @click="showEditModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="edit-3" class="w-3.5 h-3.5"></i> Edit Vendor
            </button>
        </div>
    </div>

    @if(session('success'))
        <div class="rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 px-4 py-2.5 text-xs font-semibold text-emerald-800 dark:text-emerald-300">
            {{ session('success') }}
        </div>
    @endif

    <!-- Overview Cards -->
    <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3 text-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Kontak PIC &amp; Legal</div>
            <div><span class="text-slate-400 block">Nama PIC</span><strong class="text-slate-900 dark:text-white">{{ $vendor->pic_name ?? '-' }}</strong></div>
            <div><span class="text-slate-400 block">Email Resmi</span><span class="text-sky-600 dark:text-sky-400">{{ $vendor->pic_email ?? '-' }}</span></div>
            <div><span class="text-slate-400 block">Telepon / WhatsApp</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->pic_phone ?? '-' }}</span></div>
            <div><span class="text-slate-400 block">NPWP</span><span class="font-mono text-slate-800 dark:text-slate-200">{{ $vendor->npwp ?? '-' }}</span></div>
            <div><span class="text-slate-400 block">Alamat Kantor / Pool</span><span class="text-slate-600 dark:text-slate-300">{{ $vendor->address ?? '-' }}</span></div>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3 text-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Spesifikasi Layanan &amp; Armada</div>
            <div><span class="text-slate-400 block">{{ $isTruck ? 'Jenis Armada Truk' : 'Layanan Pelayaran' }}</span><strong class="text-slate-900 dark:text-white">{{ $vendor->fleet_types ?: '-' }}</strong></div>
            <div><span class="text-slate-400 block">Area / Rute Layanan</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->service_area ?: '-' }}</span></div>
            <div><span class="text-slate-400 block">Catatan Kontrak / SLA</span><span class="text-slate-600 dark:text-slate-300 whitespace-pre-wrap">{{ $vendor->notes ?: '-' }}</span></div>
        </div>

        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3 text-xs">
            <div class="text-[11px] font-bold uppercase tracking-wider text-slate-400 pb-2 border-b border-black/[0.05] dark:border-white/[0.08]">Rekening Pembayaran &amp; Aktivitas</div>
            <div><span class="text-slate-400 block">Bank</span><strong class="text-slate-900 dark:text-white">{{ $vendor->bank_name ?? '-' }}</strong></div>
            <div><span class="text-slate-400 block">No. Rekening</span><strong class="font-mono text-slate-900 dark:text-white">{{ $vendor->bank_account_no ?? '-' }}</strong></div>
            <div><span class="text-slate-400 block">Atas Nama</span><span class="text-slate-800 dark:text-slate-200">{{ $vendor->bank_account_name ?? '-' }}</span></div>
            <div class="pt-2 border-t border-black/[0.05] dark:border-white/[0.08]">
                <span class="text-slate-400 block">Total Shipment Terhubung</span>
                <span class="text-lg font-bold font-mono text-sky-600 dark:text-sky-400">{{ $vendor->shipments_count + ($truckingShipments->count() ?? 0) }} Proyek</span>
            </div>
        </div>
    </div>

    <!-- Riwayat Shipment -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden shadow-xs">
        <div class="px-5 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08]">
            <h2 class="text-xs font-bold uppercase tracking-wider text-slate-600 dark:text-slate-300">Riwayat Penugasan Terbaru</h2>
        </div>
        <div class="overflow-x-auto">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] text-[10px] uppercase tracking-wider text-slate-500">
                    <tr>
                        <th class="px-5 py-2.5">No. Proyek</th>
                        <th class="px-5 py-2.5">No. B/L / AWB</th>
                        <th class="px-5 py-2.5">Tahap</th>
                        <th class="px-5 py-2.5 text-right">Tanggal</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @php $allJobs = $vendor->shipments->merge($truckingShipments ?? collect())->unique('id')->take(10); @endphp
                    @forelse($allJobs as $shp)
                        <tr>
                            <td class="px-5 py-3 font-mono font-bold text-sky-600 dark:text-sky-400">
                                <a href="{{ route('core.document.show', $shp->id) }}" class="hover:underline">{{ $shp->project_no }}</a>
                            </td>
                            <td class="px-5 py-3 font-mono">{{ $shp->nomor_bl_awb ?: '-' }}</td>
                            <td class="px-5 py-3"><span class="px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 text-[10px] font-bold">{{ $shp->status_tahap }}</span></td>
                            <td class="px-5 py-3 text-right font-mono text-slate-400">{{ $shp->created_at?->format('d/m/Y') }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="4" class="px-5 py-8 text-center text-slate-400">Belum ada penugasan proyek untuk vendor ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Edit Modal -->
    <div x-show="showEditModal" x-cloak class="fixed inset-0 z-50 flex items-center justify-center p-4">
        <div class="fixed inset-0 bg-black/60 backdrop-blur-sm" @click="showEditModal = false"></div>
        <div class="relative w-full max-w-2xl bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/10 dark:border-white/10 shadow-2xl p-6 max-h-[90vh] overflow-y-auto space-y-4 text-xs">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Edit Data {{ $vendor->name }}</h3>
                <button type="button" @click="showEditModal = false" class="btn-apple-gray !p-1.5 rounded-full"><i data-lucide="x" class="w-4 h-4"></i></button>
            </div>
            <form action="{{ route('vendors.update', $vendor->id) }}" method="POST" class="space-y-3">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Kategori Vendor</label>
                        <select name="vendor_type" class="input-apple !h-9 !text-xs w-full">
                            <option value="SHIPPING_LINE" {{ !$isTruck ? 'selected' : '' }}>Vendor Pelayaran</option>
                            <option value="TRUCKING" {{ $isTruck ? 'selected' : '' }}>Vendor Pengiriman Truk</option>
                        </select>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block text-[11px] font-semibold mb-1">Nama Vendor *</label>
                        <input type="text" name="name" value="{{ $vendor->name }}" required class="input-apple !h-9 !text-xs w-full">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <input type="text" name="pic_name" value="{{ $vendor->pic_name }}" placeholder="PIC" class="input-apple !h-9 !text-xs">
                    <input type="text" name="pic_phone" value="{{ $vendor->pic_phone }}" placeholder="Telp / WA" class="input-apple !h-9 !text-xs">
                    <input type="email" name="pic_email" value="{{ $vendor->pic_email }}" placeholder="Email" class="input-apple !h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" name="fleet_types" value="{{ $vendor->fleet_types }}" placeholder="Jenis Armada / Layanan" class="input-apple !h-9 !text-xs">
                    <input type="text" name="service_area" value="{{ $vendor->service_area }}" placeholder="Area Operasional" class="input-apple !h-9 !text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <input type="text" name="npwp" value="{{ $vendor->npwp }}" placeholder="NPWP" class="input-apple !h-9 !text-xs font-mono">
                    <input type="url" name="portal_url" value="{{ $vendor->portal_url }}" placeholder="URL Portal" class="input-apple !h-9 !text-xs">
                </div>
                <textarea name="address" rows="2" placeholder="Alamat" class="input-apple !py-1.5 !text-xs w-full">{{ $vendor->address }}</textarea>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <input type="text" name="bank_name" value="{{ $vendor->bank_name }}" placeholder="Bank" class="input-apple !h-8 !text-xs">
                    <input type="text" name="bank_account_no" value="{{ $vendor->bank_account_no }}" placeholder="No. Rekening" class="input-apple !h-8 !text-xs font-mono">
                    <input type="text" name="bank_account_name" value="{{ $vendor->bank_account_name }}" placeholder="Atas Nama" class="input-apple !h-8 !text-xs">
                </div>
                <textarea name="notes" rows="2" placeholder="Catatan SLA / Kontrak" class="input-apple !py-1.5 !text-xs w-full">{{ $vendor->notes }}</textarea>
                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray !h-9 !px-4 !text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection

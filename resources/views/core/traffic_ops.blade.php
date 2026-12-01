@extends('layouts.app')

@section('title', 'Traffic Ops — Surat Tugas, Vendor Portal & Messenger')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ tab: 'surat' }">

    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 shadow-xs flex flex-col sm:flex-row sm:items-center justify-between gap-4">
        <div>
            <h1 class="text-xl font-bold text-slate-900 dark:text-white tracking-tight">Pusat Operasional Traffic Lapangan</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Surat Tugas Pengeluaran Barang (Laut/Udara, Tonase FCL &amp; Kubikasi LCL), Expense Traffic, Link Vendor Trucking &amp; Tugas Messenger.</p>
        </div>
        <a href="{{ route('core.traffic.index') }}" class="btn-apple-gray">
            <i data-lucide="arrow-left" class="w-4 h-4"></i>
            <span>Kembali ke Traffic Radar</span>
        </a>
    </div>

    <!-- Tab Bar -->
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
        <button type="button" @click="tab = 'surat'" :class="tab === 'surat' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10 dark:border-white/10'" class="px-4 py-2 rounded-xl cursor-pointer">1. Surat Tugas Pengeluaran</button>
        <button type="button" @click="tab = 'expense'" :class="tab === 'expense' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10 dark:border-white/10'" class="px-4 py-2 rounded-xl cursor-pointer">2. Expense Traffic &rarr; Finance</button>
        <button type="button" @click="tab = 'trucking'" :class="tab === 'trucking' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10 dark:border-white/10'" class="px-4 py-2 rounded-xl cursor-pointer">3. Link Portal Vendor Trucking</button>
        <button type="button" @click="tab = 'messenger'" :class="tab === 'messenger' ? 'bg-[#0284c7] text-white' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/10 dark:border-white/10'" class="px-4 py-2 rounded-xl cursor-pointer">4. Manajemen Messenger</button>
    </div>

    <!-- TAB 1: Surat Tugas Pengeluaran -->
    <div x-show="tab === 'surat'" class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
            <h2 class="text-sm font-bold mb-3">Buat Surat Tugas Pengeluaran Barang</h2>
            <form action="{{ route('core.traffic.ops.surat-tugas.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">Proyek *</label>
                    <select name="shipment_id" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }} — {{ $s->client?->name ?? '-' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Moda Transportasi *</label>
                    <select name="transport_mode" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="SEA">Laut (Sea Freight)</option>
                        <option value="AIR">Udara (Air Freight)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Jenis Muatan *</label>
                    <select name="cargo_type" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="FCL">FCL (Tonase Kg)</option>
                        <option value="LCL">LCL (Kubikasi CBM)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Gudang Muat / TPS</label>
                    <input type="text" name="warehouse_name" placeholder="Gudang Sunter / TPS Priok" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Tonase (Kg) — FCL</label>
                    <input type="number" step="0.01" name="tonnage_kg" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Kubikasi (CBM) — LCL</label>
                    <input type="number" step="0.01" name="volume_cbm" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Nama Kapal / Penerbangan</label>
                    <input type="text" name="vessel_flight_name" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Terbitkan Surat Tugas</button>
                </div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[10px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">No. Surat</th><th class="p-3">Proyek &amp; Klien</th><th class="p-3">Moda / Muatan</th><th class="p-3">Gudang</th><th class="p-3 text-right">Cetak PDF</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($suratList as $st)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $st->surat_no }}</td>
                            <td class="p-3">{{ $st->shipment?->project_no }} — {{ $st->client_name }}</td>
                            <td class="p-3">{{ $st->transport_mode }} / {{ $st->cargo_type }} ({{ number_format((float) $st->tonnage_kg, 0) }} Kg / {{ number_format((float) $st->volume_cbm, 2) }} CBM)</td>
                            <td class="p-3">{{ $st->warehouse_name ?? '-' }}</td>
                            <td class="p-3 text-right"><a href="{{ route('core.traffic.ops.surat-tugas.print', ['suratId' => $st->id, 'download' => 1]) }}" class="text-[#0284c7] font-bold hover:underline">Download PDF</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="5" class="p-6 text-center text-slate-400">Belum ada surat tugas pengeluaran diterbitkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Expense Traffic -> Finance -->
    <div x-show="tab === 'expense'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
            <h2 class="text-sm font-bold mb-3">Pengajuan Expense Lapangan Traffic (Approval Finance)</h2>
            <form action="{{ route('finance.expenses.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs items-end">
                @csrf
                <input type="hidden" name="requester_division" value="TRAFFIC">
                <div>
                    <label class="block font-semibold mb-1">Proyek</label>
                    <select name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Kategori Biaya *</label>
                    <input type="text" name="category" required placeholder="THC / LOLO / Gudang" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Deskripsi *</label>
                    <input type="text" name="description" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Nominal (Rp) *</label>
                    <input type="number" step="1" min="1" name="amount_idr" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Ajukan ke Finance</button></div>
            </form>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 divide-y divide-black/[0.05] text-xs">
            @forelse($expenseRequests as $er)
                <div class="p-3.5 flex justify-between">
                    <div><strong class="font-mono">{{ $er->request_no }}</strong> ({{ $er->category }}) — {{ $er->description }}</div>
                    <div class="font-mono font-bold">Rp {{ number_format((float) $er->amount_idr, 0, ',', '.') }} • <span class="text-[#0284c7]">{{ $er->status }}</span></div>
                </div>
            @empty
                <div class="p-6 text-center text-slate-400">Belum ada pengajuan expense Traffic.</div>
            @endforelse
        </div>
    </div>

    <!-- TAB 3: Trucking Vendor Portal Link -->
    <div x-show="tab === 'trucking'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
            <h2 class="text-sm font-bold mb-3">Generate Link Portal Vendor Trucking (Upload SJ/Invoice/LOLO + Driver/HP/Nopol)</h2>
            <form action="{{ route('core.traffic.ops.trucking-portal.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">Proyek *</label>
                    <select name="shipment_id" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Vendor Trucking</label>
                    <select name="vendor_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="">-- Pilih / Ketik Nama --</option>
                        @foreach($truckingVendors as $tv)
                            <option value="{{ $tv->id }}">{{ $tv->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Nama Vendor Manual</label>
                    <input type="text" name="vendor_name" placeholder="Opsional" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Generate Link Portal Trucking</button></div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[10px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">Proyek</th><th class="p-3">Vendor</th><th class="p-3">Driver / HP / Nopol</th><th class="p-3">Link Portal</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($truckingTokens as $tt)
                        <tr>
                            <td class="p-3 font-mono font-bold">{{ $tt->shipment?->project_no }}</td>
                            <td class="p-3">{{ $tt->vendor_name }}</td>
                            <td class="p-3">{{ $tt->driver_name ? "{$tt->driver_name} ({$tt->driver_phone}) • {$tt->truck_plate_number}" : 'Menunggu input vendor' }}</td>
                            <td class="p-3"><a href="{{ route('trucking.portal.show', $tt->token) }}" target="_blank" class="text-[#0284c7] font-bold hover:underline">Buka Portal Vendor</a></td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-400">Belum ada link portal trucking dibuat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: Manajemen Tugas Messenger -->
    <div x-show="tab === 'messenger'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10">
            <h2 class="text-sm font-bold mb-3">Assign Tugas Kurir / Messenger (Auto Image Compression + GPS)</h2>
            <form action="{{ route('core.traffic.ops.messenger.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-semibold mb-1">Proyek (Opsional)</label>
                    <select name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="">-- Non-Proyek --</option>
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Petugas Messenger</label>
                    <select name="messenger_user_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="">-- Pilih Staff --</option>
                        @foreach($staffUsers as $su)
                            <option value="{{ $su->id }}">{{ $su->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Jenis Tugas *</label>
                    <select name="task_type" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                        <option value="KIRIM">Kirim Berkas / Barang</option>
                        <option value="AMBIL">Ambil Berkas / Barang</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold mb-1">Tujuan / Lokasi *</label>
                    <input type="text" name="destination" required placeholder="Kantor Pelayaran / Bea Cukai" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1">Dokumen / Paket *</label>
                    <input type="text" name="document_item" required placeholder="BL Asli & Surat Kuasa" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Assign Tugas</button></div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-black/[0.02] text-[10px] font-bold uppercase text-slate-500">
                    <tr><th class="p-3">Task</th><th class="p-3">Petugas &amp; Tujuan</th><th class="p-3">Status</th><th class="p-3 text-right">Update (Sudah Kirim / Ambil)</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05]">
                    @forelse($messengerTasks as $mt)
                        <tr>
                            <td class="p-3"><strong class="font-mono">{{ $mt->task_no }}</strong><div class="text-[11px] text-slate-500">{{ $mt->task_type }}: {{ $mt->document_item }}</div></td>
                            <td class="p-3"><strong>{{ $mt->messenger_name }}</strong><div>{{ $mt->destination }}</div></td>
                            <td class="p-3"><span class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-white/10">{{ $mt->status }}</span></td>
                            <td class="p-3 text-right">
                                @if($mt->status === 'ASSIGNED')
                                    <form action="{{ route('core.traffic.ops.messenger.complete', $mt->id) }}" method="POST" enctype="multipart/form-data" class="inline-flex flex-wrap items-center justify-end gap-1">
                                        @csrf
                                        <input type="file" name="photo" accept="image/*" class="text-[10px] w-32">
                                        <button type="submit" name="action_status" value="DELIVERED" class="px-2.5 py-1 rounded bg-emerald-600 text-white text-[10px] font-bold cursor-pointer">Sudah Kirim</button>
                                        <button type="submit" name="action_status" value="PICKED_UP" class="px-2.5 py-1 rounded bg-[#0284c7] text-white text-[10px] font-bold cursor-pointer">Sudah Ambil</button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-emerald-600 font-bold">Selesai {{ $mt->completed_at?->format('d/m H:i') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-6 text-center text-slate-400">Belum ada tugas messenger.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>
@endsection

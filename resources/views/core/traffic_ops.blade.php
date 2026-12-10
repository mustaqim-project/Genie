@extends('layouts.app')

@section('title', 'Traffic Ops - Surat Tugas, Vendor Portal & Messenger')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{ tab: 'surat' }">

    <x-module-header
        title="Pusat Operasional Traffic Lapangan"
        subtitle="Surat Tugas Pengeluaran Barang (Laut/Udara, Tonase FCL & Kubikasi LCL), Expense Traffic, Link Vendor Trucking & Tugas Messenger."
        badge="Traffic Command Center"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Tim Traffic', 'url' => route('core.traffic.index')],
            ['label' => 'Pusat Operasional Traffic'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('core.traffic.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Traffic Radar</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Enterprise KPI Strip -->
    @php
        $totalExpenseTraffic = (float) ($expenseRequests->sum('amount_idr') ?? 0);
        $activePortals = $truckingTokens->filter(fn ($t) => !$t->expires_at || !$t->expires_at->isPast())->count();
        $pendingMessenger = $messengerTasks->where('status', 'ASSIGNED')->count();
    @endphp
    <div class="grid grid-cols-2 lg:grid-cols-4 gap-3 text-[12px]">
        <button type="button" @click="tab = 'surat'" class="text-left rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] p-4 shadow-2xs hover:border-[#0284c7]/40 transition-colors cursor-pointer">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Surat Tugas Pengeluaran</span>
                <i data-lucide="file-check" class="w-4 h-4 text-[#0284c7]"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-slate-900 dark:text-white font-mono tabular-nums">{{ $suratList->count() }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">FCL &amp; LCL Gate-Out</div>
        </button>
        <button type="button" @click="tab = 'expense'" class="text-left rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] p-4 shadow-2xs hover:border-amber-400 transition-colors cursor-pointer">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Pengajuan Expense Traffic</span>
                <i data-lucide="wallet" class="w-4 h-4 text-amber-500"></i>
            </div>
            <div class="mt-1.5 text-xl font-bold text-amber-600 dark:text-amber-400 font-mono tabular-nums">Rp {{ number_format($totalExpenseTraffic, 0, ',', '.') }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">{{ $expenseRequests->count() }} pengajuan tercatat</div>
        </button>
        <button type="button" @click="tab = 'trucking'" class="text-left rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] p-4 shadow-2xs hover:border-emerald-400 transition-colors cursor-pointer">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Portal Vendor Trucking</span>
                <i data-lucide="truck" class="w-4 h-4 text-emerald-500"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-emerald-600 dark:text-emerald-400 font-mono tabular-nums">{{ $activePortals }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Tautan aktif dari {{ $truckingTokens->count() }} total</div>
        </button>
        <button type="button" @click="tab = 'messenger'" class="text-left rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] p-4 shadow-2xs hover:border-indigo-400 transition-colors cursor-pointer">
            <div class="flex items-center justify-between text-slate-500 dark:text-slate-400 font-medium">
                <span>Tugas Messenger Aktif</span>
                <i data-lucide="navigation" class="w-4 h-4 text-indigo-500"></i>
            </div>
            <div class="mt-1.5 text-2xl font-bold text-indigo-600 dark:text-indigo-400 font-mono tabular-nums">{{ $pendingMessenger }}</div>
            <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Dari {{ $messengerTasks->count() }} total penugasan</div>
        </button>
    </div>

    <!-- Enterprise Pill Tab Bar -->
    <div class="flex flex-wrap gap-2 text-xs font-semibold">
        <button type="button" @click="tab = 'surat'" :class="tab === 'surat' ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/[0.08] dark:border-white/[0.1] hover:bg-slate-50 dark:hover:bg-white/[0.03]'" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl transition-colors cursor-pointer">
            <i data-lucide="file-text" class="w-3.5 h-3.5"></i>
            <span>1. Surat Tugas Pengeluaran</span>
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono" :class="tab === 'surat' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300'">{{ $suratList->count() }}</span>
        </button>
        <button type="button" @click="tab = 'expense'" :class="tab === 'expense' ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/[0.08] dark:border-white/[0.1] hover:bg-slate-50 dark:hover:bg-white/[0.03]'" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl transition-colors cursor-pointer">
            <i data-lucide="wallet" class="w-3.5 h-3.5"></i>
            <span>2. Expense Traffic &rarr; Finance</span>
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono" :class="tab === 'expense' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300'">{{ $expenseRequests->count() }}</span>
        </button>
        <button type="button" @click="tab = 'trucking'" :class="tab === 'trucking' ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/[0.08] dark:border-white/[0.1] hover:bg-slate-50 dark:hover:bg-white/[0.03]'" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl transition-colors cursor-pointer">
            <i data-lucide="truck" class="w-3.5 h-3.5"></i>
            <span>3. Link Portal Vendor Trucking</span>
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono" :class="tab === 'trucking' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300'">{{ $truckingTokens->count() }}</span>
        </button>
        <button type="button" @click="tab = 'messenger'" :class="tab === 'messenger' ? 'bg-[#0284c7] text-white shadow-xs' : 'bg-white dark:bg-[#1C1C1E] text-slate-600 dark:text-slate-300 border border-black/[0.08] dark:border-white/[0.1] hover:bg-slate-50 dark:hover:bg-white/[0.03]'" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl transition-colors cursor-pointer">
            <i data-lucide="navigation" class="w-3.5 h-3.5"></i>
            <span>4. Manajemen Messenger</span>
            <span class="px-1.5 py-0.5 rounded-md text-[10px] font-mono" :class="tab === 'messenger' ? 'bg-white/20 text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300'">{{ $messengerTasks->count() }}</span>
        </button>
    </div>

    <!-- TAB 1: Surat Tugas Pengeluaran -->
    <div x-show="tab === 'surat'" class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.08] dark:border-white/[0.1] shadow-2xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
                <i data-lucide="file-plus-2" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Buat Surat Tugas Pengeluaran Barang</span>
            </h2>
            <form action="{{ route('core.traffic.ops.surat-tugas.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3 text-xs">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Proyek *</label>
                    <select name="shipment_id" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }} - {{ $s->client?->name ?? '-' }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Moda Transportasi *</label>
                    <select name="transport_mode" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="SEA">Laut (Sea Freight)</option>
                        <option value="AIR">Udara (Air Freight)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Jenis Muatan *</label>
                    <select name="cargo_type" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                        <option value="FCL">FCL (Tonase Kg)</option>
                        <option value="LCL">LCL (Kubikasi CBM)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Gudang Muat / TPS</label>
                    <input type="text" name="warehouse_name" placeholder="Gudang Sunter / TPS Priok" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Tonase (Kg) - FCL</label>
                    <input type="number" step="any" name="tonnage_kg" placeholder="0.00" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Kubikasi (CBM) - LCL</label>
                    <input type="number" step="any" name="volume_cbm" placeholder="0.00" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Nama Kapal / Penerbangan</label>
                    <input type="text" name="vessel_flight_name" placeholder="Contoh: MV WAN HAI 315" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus-visible:ring-2 focus-visible:ring-[#0284c7]">
                </div>
                <div class="flex items-end">
                    <button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Terbitkan Surat Tugas</button>
                </div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">
                    <tr><th class="p-3.5">No. Surat</th><th class="p-3.5">Proyek &amp; Klien</th><th class="p-3.5">Moda / Muatan</th><th class="p-3.5">Armada &amp; Supir</th><th class="p-3.5">Gudang</th><th class="p-3.5 text-right">Cetak PDF</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @forelse($suratList as $st)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="p-3.5 font-mono font-bold text-slate-900 dark:text-white whitespace-nowrap">{{ $st->surat_no }}</td>
                            <td class="p-3.5">
                                <div class="font-mono font-semibold text-[#0284c7] dark:text-[#38bdf8]">{{ $st->shipment?->project_no ?? '-' }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $st->client_name ?? '-' }}</div>
                            </td>
                            <td class="p-3.5 font-mono">{{ $st->transport_mode }} / {{ $st->cargo_type }} ({{ number_format((float) $st->tonnage_kg, 0) }} Kg / {{ number_format((float) $st->volume_cbm, 2) }} CBM)</td>
                            <td class="p-3.5">
                                @if($st->shipment?->truck_plate_number || $st->shipment?->driver_name || $st->shipment?->driver_phone)
                                    <div class="font-mono font-semibold text-slate-900 dark:text-white">{{ $st->shipment?->truck_plate_number ?: '-' }}</div>
                                    <div class="text-[11px] text-slate-600 dark:text-slate-300">
                                        {{ $st->shipment?->driver_name ?: '-' }}
                                        @if($st->shipment?->driver_phone)
                                            &bull; <a href="tel:{{ $st->shipment->driver_phone }}" class="font-mono text-[#0284c7] hover:underline">{{ $st->shipment->driver_phone }}</a>
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Belum Gate Out</span>
                                @endif
                            </td>
                            <td class="p-3.5">{{ $st->warehouse_name ?? '-' }}</td>
                            <td class="p-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <a href="{{ route('core.traffic.ops.surat-tugas.print', ['suratId' => $st->id]) }}" target="_blank" rel="noopener noreferrer" class="text-slate-600 dark:text-slate-300 font-semibold hover:underline">Preview</a>
                                    <a href="{{ route('core.traffic.ops.surat-tugas.print', ['suratId' => $st->id, 'download' => 1]) }}" class="text-[#0284c7] dark:text-[#38bdf8] font-bold hover:underline">Download PDF</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="6" class="p-8 text-center text-slate-400">Belum ada surat tugas pengeluaran diterbitkan.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 2: Expense Traffic -> Finance -->
    <div x-show="tab === 'expense'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.08] dark:border-white/[0.1] shadow-2xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
                <i data-lucide="wallet" class="w-4 h-4 text-amber-500"></i>
                <span>Pengajuan Expense Lapangan Traffic (Approval Finance)</span>
            </h2>
            <form action="{{ route('finance.expenses.store') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-5 gap-3 text-xs items-end">
                @csrf
                <input type="hidden" name="requester_division" value="TRAFFIC">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Proyek</label>
                    <select name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Kategori Biaya *</label>
                    <input type="text" name="category" required placeholder="THC / LOLO / Gudang" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Deskripsi *</label>
                    <input type="text" name="description" required placeholder="Keterangan pengeluaran" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Nominal (Rp) *</label>
                    <input type="number" step="any" min="1" name="amount_idr" required placeholder="500000" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Ajukan ke Finance</button></div>
            </form>
        </div>
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs divide-y divide-black/[0.06] dark:divide-white/[0.06] text-xs">
            @forelse($expenseRequests as $er)
                <div class="p-3.5 flex flex-wrap items-center justify-between gap-2 hover:bg-slate-50/60 dark:hover:bg-white/[0.02]">
                    <div>
                        <strong class="font-mono text-slate-900 dark:text-white">{{ $er->request_no }}</strong>
                        <span class="ml-1 px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 font-mono text-[10.5px]">{{ $er->category }}</span>
                        <span class="ml-1 text-slate-600 dark:text-slate-300">- {{ $er->description }}</span>
                    </div>
                    <div class="font-mono font-bold text-slate-900 dark:text-white">
                        Rp {{ number_format((float) $er->amount_idr, 0, ',', '.') }} &bull; <span class="text-[#0284c7] dark:text-[#38bdf8]">{{ $er->status }}</span>
                    </div>
                </div>
            @empty
                <div class="p-8 text-center text-slate-400">Belum ada pengajuan expense Traffic.</div>
            @endforelse
        </div>
    </div>

    <!-- TAB 3: Trucking Vendor Portal Link -->
    <div x-show="tab === 'trucking'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.08] dark:border-white/[0.1] shadow-2xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
                <i data-lucide="link-2" class="w-4 h-4 text-emerald-500"></i>
                <span>Generate Link Portal Vendor Trucking (Upload SJ/Invoice/LOLO + Driver/HP/Nopol)</span>
            </h2>
            <form action="{{ route('core.traffic.ops.trucking-portal.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Proyek *</label>
                    <select name="shipment_id" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Vendor Trucking</label>
                    <select name="vendor_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="">-- Pilih / Ketik Nama --</option>
                        @foreach($truckingVendors as $tv)
                            <option value="{{ $tv->id }}">{{ $tv->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Nama Vendor Manual</label>
                    <input type="text" name="vendor_name" placeholder="Opsional" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Generate Link Portal Trucking</button></div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">
                    <tr><th class="p-3.5">Proyek</th><th class="p-3.5">Vendor</th><th class="p-3.5">Driver / No. HP / Nopol</th><th class="p-3.5 text-right">Link Portal</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @forelse($truckingTokens as $tt)
                        @php
                            $ttUrl = route('trucking.portal.show', $tt->token);
                            $ttWa = preg_replace('/\D+/', '', (string) ($tt->driver_phone ?? ''));
                            if ($ttWa !== '' && str_starts_with($ttWa, '0')) {
                                $ttWa = '62' . substr($ttWa, 1);
                            }
                        @endphp
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="p-3.5 font-mono font-bold text-slate-900 dark:text-white">{{ $tt->shipment?->project_no ?? '-' }}</td>
                            <td class="p-3.5 font-medium text-slate-800 dark:text-slate-200">{{ $tt->vendor_name }}</td>
                            <td class="p-3.5">
                                @if($tt->driver_name || $tt->truck_plate_number || $tt->driver_phone)
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span class="font-semibold text-slate-900 dark:text-white">{{ $tt->driver_name ?: '-' }}</span>
                                        <span class="px-1.5 py-0.5 rounded bg-slate-100 dark:bg-white/10 font-mono font-bold">{{ $tt->truck_plate_number ?: '-' }}</span>
                                        @if($tt->driver_phone)
                                            <a href="tel:{{ $tt->driver_phone }}" class="font-mono text-[#0284c7] hover:underline">{{ $tt->driver_phone }}</a>
                                            @if($ttWa !== '')
                                                <a href="https://wa.me/{{ $ttWa }}" target="_blank" rel="noopener noreferrer" class="px-1.5 py-0.5 rounded bg-emerald-50 text-emerald-700 dark:bg-emerald-950/50 dark:text-emerald-300 font-bold text-[10px]">WA</a>
                                            @endif
                                        @endif
                                    </div>
                                @else
                                    <span class="text-slate-400 italic">Menunggu input vendor</span>
                                @endif
                            </td>
                            <td class="p-3.5 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-2">
                                    <button type="button"
                                            onclick="copyTruckingPortalLink(this, @js($ttUrl))"
                                            class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/15 text-slate-700 dark:text-slate-200 font-semibold text-[11px] cursor-pointer">
                                        <i data-lucide="copy" class="w-3 h-3"></i>
                                        <span>Salin Link</span>
                                    </button>
                                    <a href="{{ $ttUrl }}" target="_blank" class="text-[#0284c7] dark:text-[#38bdf8] font-bold hover:underline" rel="noopener noreferrer">Buka Portal Vendor</a>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-8 text-center text-slate-400">Belum ada link portal trucking dibuat.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- TAB 4: Manajemen Tugas Messenger -->
    <div x-show="tab === 'messenger'" x-cloak class="space-y-4">
        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.08] dark:border-white/[0.1] shadow-2xs">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
                <i data-lucide="navigation" class="w-4 h-4 text-indigo-500"></i>
                <span>Assign Tugas Kurir / Messenger (Auto Image Compression + GPS)</span>
            </h2>
            <form action="{{ route('core.traffic.ops.messenger.store') }}" method="POST" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 text-xs items-end">
                @csrf
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Proyek (Opsional)</label>
                    <select name="shipment_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="">-- Non-Proyek --</option>
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}">{{ $s->project_no }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Petugas Messenger</label>
                    <select name="messenger_user_id" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="">-- Pilih Staff --</option>
                        @foreach($staffUsers as $su)
                            <option value="{{ $su->id }}">{{ $su->name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Jenis Tugas *</label>
                    <select name="task_type" required class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        <option value="KIRIM">Kirim Berkas / Barang</option>
                        <option value="AMBIL">Ambil Berkas / Barang</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Tujuan / Lokasi *</label>
                    <input type="text" name="destination" required placeholder="Kantor Pelayaran / Bea Cukai" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-200 mb-1">Dokumen / Paket *</label>
                    <input type="text" name="document_item" required placeholder="BL Asli & Surat Kuasa" class="w-full h-9 px-2.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                </div>
                <div><button type="submit" class="btn-apple-filled w-full h-9 justify-center cursor-pointer">Assign Tugas</button></div>
            </form>
        </div>

        <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.08] dark:border-white/[0.1] shadow-2xs overflow-x-auto text-xs">
            <table class="w-full text-left">
                <thead class="bg-slate-50/80 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] text-[11px] font-bold uppercase text-slate-500 dark:text-slate-400">
                    <tr><th class="p-3.5">Task</th><th class="p-3.5">Petugas &amp; Tujuan</th><th class="p-3.5">Status</th><th class="p-3.5 text-right">Update (Sudah Kirim / Ambil)</th></tr>
                </thead>
                <tbody class="divide-y divide-black/[0.06] dark:divide-white/[0.06]">
                    @forelse($messengerTasks as $mt)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="p-3.5"><strong class="font-mono text-slate-900 dark:text-white">{{ $mt->task_no }}</strong><div class="text-[11px] text-slate-500 dark:text-slate-400">{{ $mt->task_type }}: {{ $mt->document_item }}</div></td>
                            <td class="p-3.5"><strong class="text-slate-900 dark:text-white">{{ $mt->messenger_name }}</strong><div class="text-slate-600 dark:text-slate-300">{{ $mt->destination }}</div></td>
                            <td class="p-3.5"><span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200">{{ $mt->status }}</span></td>
                            <td class="p-3.5 text-right">
                                @if($mt->status === 'ASSIGNED')
                                    <form action="{{ route('core.traffic.ops.messenger.complete', $mt->id) }}" method="POST" enctype="multipart/form-data" class="inline-flex flex-wrap items-center justify-end gap-1.5">
                                        @csrf
                                        <input type="file" name="photo" accept="image/*" class="text-[11px] w-32">
                                        <button type="submit" name="action_status" value="DELIVERED" class="px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white text-[11px] font-bold cursor-pointer">Sudah Kirim</button>
                                        <button type="submit" name="action_status" value="PICKED_UP" class="px-2.5 py-1 rounded-lg bg-[#0284c7] hover:bg-[#0369a1] text-white text-[11px] font-bold cursor-pointer">Sudah Ambil</button>
                                    </form>
                                @else
                                    <span class="text-[11px] text-emerald-600 dark:text-emerald-400 font-bold">Selesai {{ $mt->completed_at?->format('d/m H:i') }}</span>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr><td colspan="4" class="p-8 text-center text-slate-400">Belum ada tugas messenger.</td></tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<script>
function copyTruckingPortalLink(btn, url) {
    if (!url || !navigator.clipboard) return;
    navigator.clipboard.writeText(url).then(() => {
        const span = btn.querySelector('span');
        const orig = span ? span.textContent : '';
        if (span) span.textContent = 'Tersalin!';
        setTimeout(() => {
            if (span) span.textContent = orig || 'Salin Link';
        }, 1800);
    });
}
</script>
@endsection

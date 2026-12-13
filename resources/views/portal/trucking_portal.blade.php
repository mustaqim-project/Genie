<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Vendor Trucking - {{ $portal->shipment?->project_no }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script>
        if (localStorage.getItem('genie-portal-theme') === 'dark' || (!('genie-portal-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
</head>
<body class="bg-[#F2F2F7] dark:bg-[#0E0E10] text-slate-800 dark:text-slate-100 min-h-screen py-6 sm:py-8 px-4">
    <div class="max-w-3xl mx-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-7 space-y-5">
        <div class="border-b border-black/[0.06] dark:border-white/[0.08] pb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] dark:text-[#38bdf8] border border-sky-200 dark:border-sky-800/60">GENIE Trucking Vendor Portal</span>
                <h1 class="text-xl font-bold text-slate-900 dark:text-white mt-1.5">Penugasan Armada &amp; Upload Berkas</h1>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">
                    Vendor: <strong class="text-slate-800 dark:text-slate-200">{{ $portal->vendor_name }}</strong> &bull; Proyek: <strong class="font-mono text-[#0284c7] dark:text-[#38bdf8]">{{ $portal->shipment?->project_no ?? '-' }}</strong>
                </p>
            </div>
            @if($portal->expires_at)
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/[0.08] text-slate-600 dark:text-slate-300 text-[11px] font-mono tabular-nums">
                    Berlaku s/d {{ $portal->expires_at->format('d/m/Y H:i') }}
                </span>
            @endif
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] text-xs">
            <div class="p-3">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">B/L / AWB</div>
                <div class="font-mono font-bold text-slate-900 dark:text-white mt-0.5 truncate">{{ $portal->shipment?->nomor_bl_awb ?? '-' }}</div>
            </div>
            <div class="p-3">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">No. Kontainer</div>
                <div class="font-mono font-bold text-slate-900 dark:text-white mt-0.5 truncate">{{ $portal->shipment?->nomor_kontainer ?? '-' }}</div>
            </div>
            <div class="p-3">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Kapal / Voyage</div>
                <div class="font-semibold text-slate-900 dark:text-white mt-0.5 truncate">{{ trim(($portal->shipment?->nama_kapal ?? '') . ' ' . ($portal->shipment?->voyage_no ?? '')) ?: '-' }}</div>
            </div>
            <div class="p-3">
                <div class="text-[11px] text-slate-500 dark:text-slate-400 font-semibold">Lokasi TPS / Tujuan</div>
                <div class="font-semibold text-slate-900 dark:text-white mt-0.5 truncate">{{ $portal->shipment?->tps_location ?? ($portal->shipment?->client?->address ?? '-') }}</div>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/50 text-emerald-800 dark:text-emerald-300 text-xs font-semibold">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/50 text-rose-800 dark:text-rose-300 text-xs space-y-1">
                @foreach($errors->all() as $err)
                    <div>&bull; {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('trucking.portal.submit', $portal->token) }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label for="tp_driver_name" class="block font-bold text-slate-800 dark:text-slate-200 mb-1">Nama Driver / Supir *</label>
                    <input id="tp_driver_name" type="text" name="driver_name" value="{{ old('driver_name', $portal->driver_name) }}" required placeholder="Contoh: Joko Susilo" class="w-full min-h-[44px] sm:min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label for="tp_driver_phone" class="block font-bold text-slate-800 dark:text-slate-200 mb-1">No. HP / WhatsApp Driver *</label>
                    <input id="tp_driver_phone" type="tel" name="driver_phone" value="{{ old('driver_phone', $portal->driver_phone) }}" required placeholder="Contoh: 0812-3456-7890" class="w-full min-h-[44px] sm:min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label for="tp_truck_plate" class="block font-bold text-slate-800 dark:text-slate-200 mb-1">No. Polisi Truk *</label>
                    <input id="tp_truck_plate" type="text" name="truck_plate_number" value="{{ old('truck_plate_number', $portal->truck_plate_number) }}" required placeholder="B 9123 UVW" class="w-full min-h-[44px] sm:min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono uppercase focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label for="tp_event_type" class="block font-bold text-slate-800 dark:text-slate-200 mb-1">Status Event Armada</label>
                    <select id="tp_event_type" name="event_type" class="w-full min-h-[44px] sm:min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:border-[#0284c7]">
                        <option value="DISPATCH">DISPATCH (Penugasan Driver &amp; Armada)</option>
                        <option value="GATE_IN">GATE_IN (Masuk Terminal TPS / Muat)</option>
                        <option value="GATE_OUT">GATE_OUT (Keluar Pelabuhan Menuju Klien)</option>
                        <option value="POD_DELIVERED">POD_DELIVERED (Tiba &amp; Bongkar di Gudang Klien)</option>
                    </select>
                </div>
                <div>
                    <label for="tp_notes" class="block font-bold text-slate-800 dark:text-slate-200 mb-1">Catatan Lapangan (Opsional)</label>
                    <input id="tp_notes" type="text" name="operational_notes" value="{{ old('operational_notes') }}" placeholder="Nomor segel, jam antrean TPS, atau kendala..." class="w-full min-h-[44px] sm:min-h-[40px] px-3 rounded-xl border border-slate-300 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="tp_sj" class="block font-bold text-slate-800 dark:text-slate-200 mb-1.5">Upload Surat Jalan</label>
                    <input id="tp_sj" type="file" name="surat_jalan_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                </div>
                <div>
                    <label for="tp_inv" class="block font-bold text-slate-800 dark:text-slate-200 mb-1.5">Upload Invoice Trucking</label>
                    <input id="tp_inv" type="file" name="invoice_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                </div>
                <div>
                    <label for="tp_lolo" class="block font-bold text-slate-800 dark:text-slate-200 mb-1.5">Upload Bukti LOLO</label>
                    <input id="tp_lolo" type="file" name="lolo_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                </div>
                <div>
                    <label for="tp_pod" class="block font-bold text-slate-800 dark:text-slate-200 mb-1.5">Upload Foto POD Serah Terima</label>
                    <input id="tp_pod" type="file" name="pod_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2.5 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-slate-100 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200">
                </div>
            </div>

            <button type="submit" class="w-full min-h-[44px] py-2.5 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-bold text-xs cursor-pointer transition-colors">
                Simpan Data Driver &amp; Kirim Berkas ke GENIE
            </button>
        </form>
    </div>
</body>
</html>

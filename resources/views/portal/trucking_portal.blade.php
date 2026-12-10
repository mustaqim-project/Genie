<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Vendor Trucking - {{ $portal->shipment?->project_no }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen py-8 px-4">
    <div class="max-w-3xl mx-auto bg-white rounded-2xl border border-slate-200 shadow-sm p-6 sm:p-7 space-y-5">
        <div class="border-b border-slate-100 pb-4 flex flex-wrap items-start justify-between gap-3">
            <div>
                <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-sky-50 text-[#0284c7] border border-sky-200">GENIE Trucking Vendor Portal</span>
                <h1 class="text-xl font-bold text-slate-900 mt-1.5">Penugasan Armada &amp; Upload Berkas</h1>
                <p class="text-xs text-slate-500 mt-1">
                    Vendor: <strong class="text-slate-800">{{ $portal->vendor_name }}</strong> &bull; Proyek: <strong class="font-mono text-[#0284c7]">{{ $portal->shipment?->project_no ?? '-' }}</strong>
                </p>
            </div>
            @if($portal->expires_at)
                <span class="px-2.5 py-1 rounded-lg bg-slate-100 text-slate-600 text-[11px] font-mono">
                    Berlaku s/d {{ $portal->expires_at->format('d/m/Y H:i') }}
                </span>
            @endif
        </div>

        <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5 p-3.5 rounded-xl bg-slate-50 border border-slate-200/80 text-xs">
            <div>
                <div class="text-[10.5px] text-slate-500 uppercase font-semibold">B/L / AWB</div>
                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ $portal->shipment?->nomor_bl_awb ?? '-' }}</div>
            </div>
            <div>
                <div class="text-[10.5px] text-slate-500 uppercase font-semibold">No. Kontainer</div>
                <div class="font-mono font-bold text-slate-900 mt-0.5">{{ $portal->shipment?->nomor_kontainer ?? '-' }}</div>
            </div>
            <div>
                <div class="text-[10.5px] text-slate-500 uppercase font-semibold">Kapal / Voyage</div>
                <div class="font-semibold text-slate-900 mt-0.5 truncate">{{ trim(($portal->shipment?->nama_kapal ?? '') . ' ' . ($portal->shipment?->voyage_no ?? '')) ?: '-' }}</div>
            </div>
            <div>
                <div class="text-[10.5px] text-slate-500 uppercase font-semibold">Lokasi TPS / Tujuan</div>
                <div class="font-semibold text-slate-900 mt-0.5 truncate">{{ $portal->shipment?->tps_location ?? ($portal->shipment?->client?->address ?? '-') }}</div>
            </div>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">{{ session('success') }}</div>
        @endif

        @if($errors->any())
            <div class="p-3 rounded-xl bg-rose-50 border border-rose-200 text-rose-800 text-xs space-y-1">
                @foreach($errors->all() as $err)
                    <div>&bull; {{ $err }}</div>
                @endforeach
            </div>
        @endif

        <form action="{{ route('trucking.portal.submit', $portal->token) }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">Nama Driver / Supir *</label>
                    <input type="text" name="driver_name" value="{{ old('driver_name', $portal->driver_name) }}" required placeholder="Contoh: Joko Susilo" class="w-full h-10 px-3 rounded-xl border border-slate-300 focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label class="block font-bold text-slate-800 mb-1">No. HP / WhatsApp Driver *</label>
                    <input type="tel" name="driver_phone" value="{{ old('driver_phone', $portal->driver_phone) }}" required placeholder="Contoh: 0812-3456-7890" class="w-full h-10 px-3 rounded-xl border border-slate-300 font-mono focus:outline-none focus:border-[#0284c7]">
                </div>
                <div>
                    <label class="block font-bold text-slate-800 mb-1">No. Polisi Truk *</label>
                    <input type="text" name="truck_plate_number" value="{{ old('truck_plate_number', $portal->truck_plate_number) }}" required placeholder="B 9123 UVW" class="w-full h-10 px-3 rounded-xl border border-slate-300 font-mono uppercase focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-bold text-slate-800 mb-1">Status Event Armada</label>
                    <select name="event_type" class="w-full h-10 px-3 rounded-xl border border-slate-300 bg-white focus:outline-none focus:border-[#0284c7]">
                        <option value="DISPATCH">DISPATCH (Penugasan Driver &amp; Armada)</option>
                        <option value="GATE_IN">GATE_IN (Masuk Terminal TPS / Muat)</option>
                        <option value="GATE_OUT">GATE_OUT (Keluar Pelabuhan Menuju Klien)</option>
                        <option value="POD_DELIVERED">POD_DELIVERED (Tiba &amp; Bongkar di Gudang Klien)</option>
                    </select>
                </div>
                <div>
                    <label class="block font-bold text-slate-800 mb-1">Catatan Lapangan (Opsional)</label>
                    <input type="text" name="operational_notes" value="{{ old('operational_notes') }}" placeholder="Nomor segel, jam antrean TPS, atau kendala..." class="w-full h-10 px-3 rounded-xl border border-slate-300 focus:outline-none focus:border-[#0284c7]">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-1">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Surat Jalan</label>
                    <input type="file" name="surat_jalan_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Invoice Trucking</label>
                    <input type="file" name="invoice_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Bukti LOLO</label>
                    <input type="file" name="lolo_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Foto POD Serah Terima</label>
                    <input type="file" name="pod_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                </div>
            </div>

            <button type="submit" class="w-full py-2.5 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-bold text-xs cursor-pointer shadow-xs transition-colors">
                Simpan Data Driver &amp; Kirim Berkas ke GENIE
            </button>
        </form>
    </div>
</body>
</html>

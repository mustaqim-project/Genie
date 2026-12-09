<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Vendor Trucking - {{ $portal->shipment?->project_no }}</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="bg-slate-50 text-slate-800 min-h-screen py-8 px-4">
    <div class="max-w-2xl mx-auto bg-white dark:bg-[#1C1C1E] rounded-2xl border border-slate-200 shadow-sm p-6 space-y-5">
        <div class="border-b border-slate-100 pb-4">
            <span class="text-xs font-bold tracking-normal text-sky-600">GENIE Trucking Vendor Portal</span>
            <h1 class="text-xl font-bold text-slate-900 mt-1">Penugasan Armada &amp; Upload Berkas</h1>
            <p class="text-xs text-slate-500 mt-1">
                Vendor: <strong>{{ $portal->vendor_name }}</strong> • Proyek: <strong>{{ $portal->shipment?->project_no }}</strong> • B/L: {{ $portal->shipment?->nomor_bl_awb ?? '-' }}
            </p>
        </div>

        @if(session('success'))
            <div class="p-3 rounded-xl bg-emerald-50 border border-emerald-200 text-emerald-800 text-xs font-semibold">{{ session('success') }}</div>
        @endif

        <form action="{{ route('trucking.portal.submit', $portal->token) }}" method="POST" enctype="multipart/form-data" class="space-y-4 text-xs">
            @csrf
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                <div>
                    <label class="block font-bold mb-1">Nama Driver *</label>
                    <input type="text" name="driver_name" value="{{ old('driver_name', $portal->driver_name) }}" required class="w-full h-10 px-3 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold mb-1">No. HP Driver *</label>
                    <input type="text" name="driver_phone" value="{{ old('driver_phone', $portal->driver_phone) }}" required class="w-full h-10 px-3 rounded-xl border border-slate-300">
                </div>
                <div>
                    <label class="block font-bold mb-1">No. Polisi Truk *</label>
                    <input type="text" name="truck_plate_number" value="{{ old('truck_plate_number', $portal->truck_plate_number) }}" required placeholder="B 9123 UVW" class="w-full h-10 px-3 rounded-xl border border-slate-300 uppercase">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 pt-2">
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Surat Jalan</label>
                    <input type="file" name="surat_jalan_file" class="w-full text-[11px]">
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Invoice Trucking</label>
                    <input type="file" name="invoice_file" class="w-full text-[11px]">
                </div>
                <div class="p-3 rounded-xl bg-slate-50 border border-slate-200">
                    <label class="block font-bold mb-1">Upload Bukti LOLO</label>
                    <input type="file" name="lolo_file" class="w-full text-[11px]">
                </div>
            </div>

            <button type="submit" class="w-full py-2.5 rounded-xl bg-sky-600 hover:bg-sky-700 text-white font-bold text-xs cursor-pointer">
                Simpan Data Driver &amp; Kirim Berkas ke GENIE
            </button>
        </form>
    </div>
</body>
</html>

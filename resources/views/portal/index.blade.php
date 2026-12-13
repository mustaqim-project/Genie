<!DOCTYPE html>
<html lang="id" class="h-full">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Portal Klien - {{ $client->name }} | Genie</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    <script src="https://cdn.jsdelivr.net/npm/lucide@0.475.0/dist/umd/lucide.min.js" integrity="sha384-prOTt12iGU6/k2uoXJ3az4BWS2qoxykgxJb6pjfmRK7MYOMnMe7bWWBMPZqxwVks" crossorigin="anonymous" referrerpolicy="no-referrer"></script>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&family=JetBrains+Mono:wght@400;500;600&display=swap" rel="stylesheet">
    <style>
        :root {
            --f: -apple-system, BlinkMacSystemFont, "SF Pro Text", "SF Pro Display", "Plus Jakarta Sans", sans-serif;
            --fd: -apple-system, BlinkMacSystemFont, "SF Pro Display", "Plus Jakarta Sans", sans-serif;
            --ease: cubic-bezier(.25, .1, .25, 1);
        }
        body { font-family: var(--f); background-color: #F2F2F7; color: #1E293B; }
        .dark body { background-color: #0E0E10; color: #F1F5F9; }
        .mk {
            display: grid; place-items: center; width: 34px; height: 34px; border-radius: 9px;
            background-color: #0284c7;
            color: #fff; font-family: var(--fd); font-weight: 700; font-size: 18px;
        }
        .btn-apple { border-radius: 980px; transition: all .2s var(--ease); }
        .btn-apple:hover { filter: brightness(1.05); }
    </style>
    <script>
        if (localStorage.getItem('genie-portal-theme') === 'dark' || (!('genie-portal-theme' in localStorage) && window.matchMedia('(prefers-color-scheme: dark)').matches)) {
            document.documentElement.classList.add('dark');
        }
    </script>
</head>
<body class="min-h-screen flex flex-col bg-[#F2F2F7] dark:bg-[#0E0E10] text-slate-800 dark:text-slate-100">

    <!-- 1. Portal Header Bar -->
    <header class="sticky top-0 z-30 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.06] dark:border-white/[0.08] px-4 sm:px-8 py-3.5 flex items-center justify-between flex-wrap gap-3">
        <div class="flex items-center space-x-3.5 min-w-0">
            <div class="mk shrink-0">G</div>
            <div class="min-w-0">
                <div class="flex items-center space-x-2">
                    <span class="font-semibold text-sm sm:text-base text-slate-900 dark:text-white tracking-tight">Portal Klien</span>
                    <span class="text-slate-300 dark:text-slate-600">|</span>
                    <span class="text-sm font-bold text-[#0284c7] dark:text-[#38bdf8] truncate">{{ $client->name }}</span>
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Akses terenkripsi khusus data pengapalan perusahaan Anda.</p>
            </div>
        </div>

        @auth
        <div>
            <a href="{{ route('dashboard') }}" class="btn-apple min-h-[44px] sm:min-h-[38px] inline-flex items-center gap-1.5 px-4 py-2 bg-slate-100 dark:bg-white/[0.08] hover:bg-slate-200 dark:hover:bg-white/[0.14] text-slate-700 dark:text-slate-200 text-xs font-bold transition-colors">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Kembali ke Aplikasi Internal</span>
            </a>
        </div>
        @endauth
    </header>

    <!-- 2. Main Container -->
    <main class="flex-1 max-w-5xl w-full mx-auto p-4 sm:p-8 space-y-6">

        <!-- Flash Notification -->
        @if(session('success'))
            <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800/40 text-emerald-800 dark:text-emerald-300 text-xs flex items-center gap-2">
                <i data-lucide="check-circle-2" class="w-4 h-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true"></i>
                <span>{{ session('success') }}</span>
            </div>
        @endif

        <!-- List Shipment Klien -->
        @forelse($shipments as $shp)
            @php
                $idx = $shp->stage_index;
                $clientPhase = match(true) {
                    $idx >= 10 => 5, // Selesai
                    $idx >= 8  => 4, // Pengiriman Truk & POD
                    $idx >= 5  => 3, // Kedatangan Pelabuhan & Gate Out
                    $idx === 4 => 2, // Pelayaran & DO
                    $idx >= 2  => 1, // Pabean (PIB/Billing)
                    default    => 0, // Dokumen
                };

                $phases = ['Dokumen', 'Pabean', 'Pelayaran', 'Kedatangan', 'Pengiriman', 'Selesai'];
            @endphp

            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-7 space-y-6">
                <!-- Header Kartu Shipment -->
                <div class="flex flex-col sm:flex-row sm:items-center justify-between pb-4 border-b border-black/[0.06] dark:border-white/[0.08] gap-2">
                    <div>
                        <div class="flex items-center space-x-2">
                            <h2 class="text-lg sm:text-xl font-semibold font-mono text-slate-900 dark:text-white tracking-tight">
                                {{ $shp->project_no }}
                            </h2>
                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-bold font-mono {{ $shp->type === 'EXPORT' ? 'bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300' : 'bg-sky-100 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300' }}">
                                {{ $shp->type === 'EXPORT' ? 'EKSPOR' : 'IMPOR' }}
                            </span>
                        </div>
                        <div class="flex flex-wrap items-center gap-x-2 gap-y-0.5 text-xs text-slate-500 dark:text-slate-400 mt-1">
                            <span>No. B/L: <strong class="text-slate-800 dark:text-slate-200 font-mono">{{ $shp->nomor_bl_awb }}</strong></span>
                            <span class="text-slate-300 dark:text-slate-600">/</span>
                            <span>Kapal: {{ $shp->nama_kapal ?? '-' }}</span>
                            <span class="text-slate-300 dark:text-slate-600">/</span>
                            <span>Pelabuhan: {{ $shp->pelabuhan_bongkar ?? 'Tanjung Priok' }}</span>
                        </div>
                    </div>

                    <div class="text-left sm:text-right">
                        <span class="text-xs text-slate-500 dark:text-slate-400 block">Estimasi Tiba (ETA):</span>
                        <span class="text-sm font-semibold font-mono tabular-nums text-slate-900 dark:text-white">
                            {{ $shp->eta_date?->format('d M Y') ?? 'Segera Diperbarui' }}
                        </span>
                    </div>
                </div>

                <!-- 6-Phase Client Stepper -->
                <div>
                    <h3 class="text-xs font-bold text-slate-500 dark:text-slate-400 tracking-normal mb-3">Status Perjalanan Pengapalan</h3>
                    <div class="overflow-x-auto pb-2">
                        <div class="flex items-center min-w-[560px] gap-1">
                            @foreach($phases as $pIdx => $pName)
                                @php
                                    $isDone = $pIdx < $clientPhase;
                                    $isCur = $pIdx === $clientPhase;
                                @endphp
                                <div class="flex-1 flex flex-col items-center text-center">
                                    <div class="w-full flex items-center mb-1.5">
                                        <div class="h-1 flex-1 {{ $pIdx === 0 ? 'invisible' : ($isDone || $isCur ? 'bg-[#0284c7]' : 'bg-slate-200 dark:bg-white/10') }}"></div>
                                        <div class="w-7 h-7 rounded-full flex items-center justify-center text-xs font-bold transition-colors
                                            {{ $isDone ? 'bg-emerald-500 text-white' : ($isCur ? 'bg-[#0284c7] text-white' : 'bg-slate-100 dark:bg-white/10 text-slate-500 dark:text-slate-400 border border-slate-300 dark:border-white/15') }}">
                                            @if($isDone)
                                                <i data-lucide="check" class="w-3.5 h-3.5" aria-hidden="true"></i>
                                            @else
                                                {{ $pIdx + 1 }}
                                            @endif
                                        </div>
                                        <div class="h-1 flex-1 {{ $pIdx === count($phases) - 1 ? 'invisible' : ($isDone ? 'bg-[#0284c7]' : 'bg-slate-200 dark:bg-white/10') }}"></div>
                                    </div>
                                    <span class="text-xs font-bold {{ $isCur ? 'text-[#0284c7] dark:text-[#38bdf8]' : ($isDone ? 'text-slate-800 dark:text-slate-200' : 'text-slate-500 dark:text-slate-400') }}">
                                        {{ $pName }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </div>

                <!-- Checklist Dokumen Klien & Form Unggah Mandiri -->
                <div class="pt-2">
                    <div class="flex items-center justify-between mb-3">
                        <h3 class="text-xs font-bold text-slate-800 dark:text-slate-200 tracking-normal">Kelengkapan Berkas Dokumen</h3>
                        <span class="text-xs text-slate-500 dark:text-slate-400">Format: PDF, JPG, PNG (Maks 10 MB)</span>
                    </div>

                    <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-hidden text-xs">
                        @foreach($shp->documents as $doc)
                            @php
                                $isVerified = $doc->status === 'VERIFIED';
                                $isUploaded = $doc->status === 'UPLOADED';
                            @endphp
                            <div class="p-4 flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-[#1C1C1E] hover:bg-slate-50/60 dark:hover:bg-white/[0.02]">
                                <div>
                                    <div class="font-bold text-slate-800 dark:text-white text-sm flex flex-wrap items-center gap-2">
                                        <span>{{ $doc->catatan ?? $doc->jenis_dokumen }}</span>
                                        @if($isVerified)
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/50 text-emerald-800 dark:text-emerald-300">Terverifikasi</span>
                                        @elseif($isUploaded)
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-sky-100 dark:bg-sky-950/50 text-sky-800 dark:text-sky-300">Menunggu Verifikasi</span>
                                        @else
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-amber-100 dark:bg-amber-950/50 text-amber-800 dark:text-amber-300">Belum Ada</span>
                                        @endif
                                    </div>
                                    <span class="text-slate-500 dark:text-slate-400 text-xs font-mono mt-0.5 block">
                                        {{ $doc->nama_file ? $doc->nama_file . ' (' . ($doc->file_size_kb ?? 0) . ' KB)' : 'Mohon lengkapi berkas ini agar pabean dapat diproses.' }}
                                    </span>
                                </div>

                                <div class="shrink-0">
                                    @if(!$isVerified)
                                        @if(!empty($shp->portal_token))
                                            <form action="{{ route('portal.upload-token', $shp->portal_token) }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-2">
                                                @csrf
                                                <input type="hidden" name="document_type" value="{{ $doc->jenis_dokumen }}">
                                                <label class="btn-apple cursor-pointer min-h-[44px] sm:min-h-[36px] inline-flex items-center px-4 py-1.5 bg-[#0284c7] hover:bg-[#0369a1] text-white text-xs font-bold transition-colors">
                                                    <span>{{ $doc->nama_file ? 'Ganti Berkas' : 'Unggah Sekarang' }}</span>
                                                    <input type="file" name="document_file" required accept=".pdf,.jpg,.jpeg,.png,.doc,.docx,.xlsx,.xls" class="hidden" onchange="this.form.submit()">
                                                </label>
                                            </form>
                                        @else
                                            <span class="text-xs font-semibold text-amber-600 dark:text-amber-400">Tautan Unggah Belum Aktif</span>
                                        @endif
                                    @else
                                        <span class="text-xs font-semibold text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                            <i data-lucide="check" class="w-4 h-4" aria-hidden="true"></i>
                                            <span>Selesai Disetujui</span>
                                        </span>
                                    @endif
                                </div>
                            </div>
                        @endforeach
                    </div>
                </div>

            </div>
        @empty
            <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-12 text-center border border-black/[0.06] dark:border-white/[0.08]">
                <p class="text-slate-500 dark:text-slate-400 text-sm">Belum ada pengapalan aktif yang terdaftar untuk klien ini.</p>
            </div>
        @endforelse

    </main>

    <!-- 3. Portal Footer -->
    <footer class="bg-white dark:bg-[#1C1C1E] border-t border-black/[0.06] dark:border-white/[0.08] py-6 text-center text-xs text-slate-500 dark:text-slate-400">
        <p>&copy; {{ date('Y') }} PT Agung Trans Solusindo - Platform Operasional Kepabeanan &amp; Logistik Terpadu</p>
    </footer>

    <script>
        document.addEventListener('DOMContentLoaded', function() {
            if (window.lucide) lucide.createIcons();
        });
    </script>
</body>
</html>

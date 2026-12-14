@php
    $lastResp = is_array($doc->last_response ?? null) ? $doc->last_response : [];
    $dataRespon = is_array($lastResp['dataRespon'] ?? null) ? $lastResp['dataRespon'] : [];
    $dataStatus = is_array($lastResp['dataStatus'] ?? null) ? $lastResp['dataStatus'] : [];
    $docStatusUpper = strtoupper((string) ($doc->status ?? 'DRAFT'));
@endphp

@if(!empty($dataRespon) || !empty($dataStatus))
<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 text-xs space-y-4">
    <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex items-center gap-2.5">
            <div class="w-8 h-8 rounded-xl bg-emerald-500/10 text-emerald-600 dark:text-emerald-400 flex items-center justify-center shrink-0">
                <i data-lucide="activity" class="w-4 h-4"></i>
            </div>
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Riwayat Status &amp; Respon Resmi CEISA 4.0</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    Data resmi dari gateway DJBC (`dataRespon` &amp; `dataStatus`) untuk Nomor Aju <span class="font-mono font-semibold">{{ $doc->nomor_aju }}</span>.
                </p>
            </div>
        </div>
        <div class="flex flex-wrap items-center gap-1.5 font-mono text-[11px] tabular-nums">
            <span class="px-2.5 py-1 rounded-full bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold">
                Respon: {{ count($dataRespon) }}
            </span>
            <span class="px-2.5 py-1 rounded-full bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] font-semibold">
                Log Status: {{ count($dataStatus) }}
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        {{-- Kolom 1: Daftar Respon Resmi (dataRespon) --}}
        <div class="space-y-2">
            <div class="font-semibold text-slate-700 dark:text-slate-200 flex items-center justify-between">
                <span>Respon DJBC (`dataRespon`)</span>
            </div>

            @if(!empty($dataRespon))
                <div class="space-y-2">
                    @foreach($dataRespon as $idx => $resp)
                        @php
                            $kodeResp = trim((string) ($resp['kodeRespon'] ?? '-'));
                            $ketResp = trim((string) ($resp['keterangan'] ?? 'Respon CEISA'));
                            $noResp = trim((string) ($resp['nomorRespon'] ?? ($resp['kodeBilling'] ?? ($resp['nomorBilling'] ?? ''))));
                            $waktuResp = trim((string) ($resp['waktuRespon'] ?? ($resp['tanggalRespon'] ?? '')));
                            $hasPdf = !empty($resp['pdf']) && is_string($resp['pdf']) && isset($downloadResponRoute);
                            $pesanRaw = $resp['pesan'] ?? null;
                            $pesanLines = is_array($pesanRaw)
                                ? array_values(array_filter(array_map(fn ($v) => is_scalar($v) ? trim((string) $v) : json_encode($v), $pesanRaw)))
                                : ((is_string($pesanRaw) && trim($pesanRaw) !== '') ? [trim($pesanRaw)] : []);
                        @endphp
                        <div class="p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.08] bg-slate-50/70 dark:bg-white/[0.03] space-y-1.5">
                            <div class="flex flex-wrap items-center justify-between gap-2">
                                <div class="flex items-center gap-1.5 min-w-0">
                                    <span class="px-2 py-0.5 rounded-md font-mono font-bold text-[11px] bg-[#0284c7]/10 text-[#0284c7] shrink-0">
                                        {{ $kodeResp }}
                                    </span>
                                    <span class="font-semibold text-slate-900 dark:text-white truncate">{{ $ketResp }}</span>
                                </div>
                                @if($waktuResp !== '')
                                    <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400 tabular-nums shrink-0">{{ $waktuResp }}</span>
                                @endif
                            </div>

                            @if($noResp !== '' || $hasPdf)
                                <div class="flex flex-wrap items-center justify-between gap-2 pt-1">
                                    <span class="font-mono text-[11px] text-slate-700 dark:text-slate-200 tabular-nums">
                                        @if($noResp !== '')
                                            Nomor: <strong>{{ $noResp }}</strong>
                                        @else
                                            <span class="text-slate-500 dark:text-slate-400 italic">Nomor respon tersedia di PDF lampiran</span>
                                        @endif
                                    </span>
                                    @if($hasPdf)
                                        <a href="{{ $downloadResponRoute }}?index={{ $idx }}"
                                           target="_blank"
                                           rel="noopener"
                                           class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg bg-emerald-600 hover:bg-emerald-700 text-white font-semibold text-[11px] transition-colors">
                                            <i data-lucide="file-down" class="w-3 h-3 shrink-0"></i>
                                            <span>Unduh PDF Respon</span>
                                        </a>
                                    @endif
                                </div>
                            @endif

                            @if(!empty($pesanLines))
                                <div class="pt-1 border-t border-black/[0.05] dark:border-white/[0.05] text-[11px] text-slate-600 dark:text-slate-300 space-y-0.5">
                                    @foreach($pesanLines as $line)
                                        <div class="font-mono break-words">&bull; {{ $line }}</div>
                                    @endforeach
                                </div>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-3.5 rounded-xl border border-amber-200/80 dark:border-amber-800/50 bg-amber-50/70 dark:bg-amber-950/25 text-amber-800 dark:text-amber-300 text-[11px]">
                    Server CEISA 4.0 belum mengembalikan item pada <code class="font-mono">dataRespon</code>
                    @if($docStatusUpper === 'BILLING')
                        meskipun status dokumen sudah berada di tahap <strong>BILLING</strong>. Coba klik <strong>Tarik Data dari CEISA (Realtime)</strong> atau cek <em>Respon Gateway DJBC</em> di bagian bawah halaman.
                    @else
                        (status saat ini: <strong>{{ $docStatusUpper }}</strong>). Klik <strong>Tarik Data dari CEISA (Realtime)</strong> setelah dokumen diproses lebih lanjut di Bea Cukai.
                    @endif
                </div>
            @endif
        </div>

        {{-- Kolom 2: Linimasa Proses (dataStatus) --}}
        <div class="space-y-2">
            <div class="font-semibold text-slate-700 dark:text-slate-200">
                Linimasa Proses CEISA (`dataStatus`)
            </div>

            @if(!empty($dataStatus))
                <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @foreach($dataStatus as $st)
                        @php
                            $kodeProses = trim((string) ($st['kodeProses'] ?? ($st['kodeStatus'] ?? '-')));
                            $ketStatus = trim((string) ($st['keterangan'] ?? '-'));
                            $noDaftar = trim((string) ($st['nomorDaftar'] ?? ''));
                            $tglDaftar = trim((string) ($st['tanggalDaftar'] ?? ''));
                            $waktuStatus = trim((string) ($st['waktuStatus'] ?? ''));
                        @endphp
                        <div class="px-3.5 py-2.5 flex items-start justify-between gap-3 bg-white dark:bg-[#1C1C1E]">
                            <div class="flex items-start gap-2.5 min-w-0">
                                <span class="px-2 py-0.5 rounded-md font-mono font-bold text-[11px] bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 shrink-0 tabular-nums">
                                    {{ $kodeProses }}
                                </span>
                                <div class="min-w-0">
                                    <div class="font-semibold text-slate-900 dark:text-white">{{ $ketStatus }}</div>
                                    @if($noDaftar !== '')
                                        <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 tabular-nums">
                                            No. Daftar: {{ $noDaftar }}{{ $tglDaftar !== '' ? ' · ' . $tglDaftar : '' }}
                                        </div>
                                    @endif
                                </div>
                            </div>
                            @if($waktuStatus !== '')
                                <span class="font-mono text-[11px] text-slate-500 dark:text-slate-400 tabular-nums shrink-0">{{ $waktuStatus }}</span>
                            @endif
                        </div>
                    @endforeach
                </div>
            @else
                <div class="p-3.5 rounded-xl border border-black/[0.06] dark:border-white/[0.08] text-slate-500 dark:text-slate-400 text-[11px]">
                    Belum ada riwayat <code class="font-mono">dataStatus</code> tersimpan.
                </div>
            @endif
        </div>
    </div>
</div>
@endif

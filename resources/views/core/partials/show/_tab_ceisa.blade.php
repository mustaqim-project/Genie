        <!-- ============================================== -->
        <!-- TAB 4: DRAF PABEAN & LOG GATEWAY CEISA 4.0     -->
        <!-- ============================================== -->
        <div x-show="activeTab === 'ceisa'" class="p-5 sm:p-6 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-black/[0.06] dark:border-white/[0.08] pb-3">
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Draf Dokumen Pabean &amp; Log Gateway CEISA 4.0</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Detail integrasi Host-to-Host dengan sistem DJBC.</p>
                </div>
                @if($shipment->ceisaDocument)
                    <a href="{{ $shipment->ceisaDocument->jenis_dokumen === '20' ? route('bc20.show', $shipment->ceisaDocument->id) : route('bc30.show', $shipment->ceisaDocument->id) }}"
                       class="btn-apple-tinted !h-8 px-3.5 text-xs inline-flex items-center gap-1.5 self-start sm:self-center">
                        <span>Lihat Data JSON Pabean</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @endif
            </div>

            @if($shipment->ceisaDocument)
                <div class="grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] text-xs overflow-hidden">
                    <div class="p-4 space-y-2">
                        <div class="font-bold text-slate-800 dark:text-white">Informasi Pendaftaran</div>
                        <div class="text-[11px] space-y-1.5 text-slate-600 dark:text-slate-400">
                            <div>Nomor Aju: <strong class="font-mono text-slate-900 dark:text-white">{{ $shipment->ceisaDocument->nomor_aju }}</strong></div>
                            <div>Kantor Pabean: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->ceisaDocument->nama_kantor }}</strong> ({{ $shipment->ceisaDocument->kode_kantor }})</div>
                            <div>Nilai Pabean: <strong class="text-slate-800 dark:text-slate-200 tabular-nums">{{ $shipment->ceisaDocument->kode_valuta }} {{ number_format($shipment->ceisaDocument->total_nilai, 2) }}</strong></div>
                            <div>Status Dokumen: <strong class="text-[#0284c7] dark:text-[#0A84FF]">{{ $shipment->ceisaDocument->status }}</strong></div>
                        </div>
                    </div>

                    <div class="p-4 space-y-2">
                        <div class="font-bold text-slate-800 dark:text-white">Respon Resmi &amp; Billing</div>
                        <div class="text-[11px] space-y-1.5 text-slate-600 dark:text-slate-400">
                            <div>Kode Billing: <strong class="font-mono text-indigo-600 dark:text-indigo-400 tabular-nums">{{ $shipment->ceisaDocument->kode_billing ?? 'Belum Terbit' }}</strong></div>
                            <div>Total Billing: <strong class="text-slate-800 dark:text-white tabular-nums">Rp {{ number_format($shipment->ceisaDocument->total_billing ?? 0, 0, ',', '.') }}</strong></div>
                            <div>Jatuh Tempo: <strong class="text-slate-800 dark:text-slate-200 tabular-nums">{{ $shipment->ceisaDocument->tgl_jatuh_tempo_billing?->format('d/m/Y') ?? '-' }}</strong></div>
                            <div>SPPB/NPE: <strong class="text-emerald-600 dark:text-emerald-400">{{ $shipment->ceisaDocument->nomor_sppb_npe ?? '-' }}</strong></div>
                        </div>
                    </div>
                </div>

                <div class="pt-1">
                    <div class="font-bold text-xs text-slate-800 dark:text-white mb-2">Riwayat Pertukaran Data API:</div>
                    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.08] divide-y divide-black/[0.05] dark:divide-white/[0.06] max-h-56 overflow-y-auto custom-scrollbar">
                        @forelse($shipment->ceisaDocument->logs as $log)
                            <div class="px-3.5 py-2.5 text-xs flex items-center justify-between gap-2 font-mono">
                                <div class="flex items-center gap-2 min-w-0">
                                    <span class="text-[11px] font-bold shrink-0 {{ $log->method === 'POST' ? 'text-emerald-700 dark:text-emerald-300' : 'text-[#0284c7] dark:text-[#0A84FF]' }}">{{ $log->method }}</span>
                                    <span class="text-slate-700 dark:text-slate-300 truncate">{{ $log->endpoint }}</span>
                                </div>
                                <div class="flex items-center gap-3 text-slate-500 dark:text-slate-400 text-[11px] shrink-0 tabular-nums">
                                    <span class="font-bold {{ $log->status_code === 200 ? 'text-emerald-700 dark:text-emerald-300' : 'text-rose-700 dark:text-rose-300' }}">{{ $log->status_code }}</span>
                                    <span>{{ $log->created_at->format('d/m/Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <div class="p-4 text-slate-500 dark:text-slate-400 text-xs italic">Belum ada riwayat transmisi ke gateway CEISA 4.0.</div>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="p-8 text-center text-slate-500 dark:text-slate-400 text-xs">
                    Dokumen pabean draf belum dibuat. Lengkapi berkas dan item kargo terlebih dahulu sebelum pengajuan ke CEISA 4.0.
                </div>
            @endif
        </div>

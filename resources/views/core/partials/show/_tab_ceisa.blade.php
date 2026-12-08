        <!-- ============================================== -->
        <!-- TAB 4: DRAF PABEAN & LOG GATEWAY CEISA 4.0     -->
        <!-- ============================================== -->
        <div x-show="activeTab === 'ceisa'" class="p-5 sm:p-6 space-y-6">
            <div class="flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.06] pb-3">
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Draf Dokumen Pabean &amp; Log Gateway CEISA 4.0</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Detail integrasi Host-to-Host dengan sistem DJBC.</p>
                </div>
                @if($shipment->ceisaDocument)
                    <a href="{{ $shipment->ceisaDocument->jenis_dokumen === '20' ? route('bc20.show', $shipment->ceisaDocument->id) : route('bc30.show', $shipment->ceisaDocument->id) }}"
                       class="btn-apple-tinted px-3.5 py-1.5 text-xs inline-flex items-center gap-1.5">
                        <span>Lihat Data JSON Pabean</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @endif
            </div>

            @if($shipment->ceisaDocument)
                <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
                    <div class="p-4 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] space-y-2">
                        <div class="font-bold text-slate-800 dark:text-white">Informasi Pendaftaran</div>
                        <div class="text-[11px] space-y-1.5 text-slate-600 dark:text-slate-400">
                            <div>Nomor Aju: <strong class="font-mono text-slate-900 dark:text-white">{{ $shipment->ceisaDocument->nomor_aju }}</strong></div>
                            <div>Kantor Pabean: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->ceisaDocument->nama_kantor }}</strong> ({{ $shipment->ceisaDocument->kode_kantor }})</div>
                            <div>Nilai Pabean: <strong class="text-slate-800 dark:text-slate-200 tabular-nums">{{ $shipment->ceisaDocument->kode_valuta }} {{ number_format($shipment->ceisaDocument->total_nilai, 2) }}</strong></div>
                            <div>Status Dokumen: <strong class="text-[#0284c7]">{{ $shipment->ceisaDocument->status }}</strong></div>
                        </div>
                    </div>

                    <div class="p-4 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] space-y-2">
                        <div class="font-bold text-slate-800 dark:text-white">Respon Resmi &amp; Billing</div>
                        <div class="text-[11px] space-y-1.5 text-slate-600 dark:text-slate-400">
                            <div>Kode Billing: <strong class="font-mono text-purple-600 dark:text-purple-400 tabular-nums">{{ $shipment->ceisaDocument->kode_billing ?? 'Belum Terbit' }}</strong></div>
                            <div>Total Billing: <strong class="text-slate-800 dark:text-white tabular-nums">Rp {{ number_format($shipment->ceisaDocument->total_billing ?? 0, 0, ',', '.') }}</strong></div>
                            <div>Jatuh Tempo: <strong class="text-slate-800 dark:text-slate-200 tabular-nums">{{ $shipment->ceisaDocument->tgl_jatuh_tempo_billing?->format('d/m/Y') ?? '-' }}</strong></div>
                            <div>SPPB/NPE: <strong class="text-emerald-600 dark:text-emerald-400">{{ $shipment->ceisaDocument->nomor_sppb_npe ?? '-' }}</strong></div>
                        </div>
                    </div>
                </div>

                <div class="pt-2">
                    <div class="font-bold text-xs text-slate-800 dark:text-white mb-2">Riwayat Pertukaran Data API:</div>
                    <div class="space-y-2 max-h-56 overflow-y-auto">
                        @forelse($shipment->ceisaDocument->logs as $log)
                            <div class="p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.06] bg-black/[0.02] dark:bg-white/[0.02] text-xs flex items-center justify-between font-mono">
                                <div class="flex items-center gap-2">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $log->method === 'POST' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-[#0284c7]/10 text-[#0284c7]' }}">{{ $log->method }}</span>
                                    <span class="text-slate-700 dark:text-slate-300">{{ $log->endpoint }}</span>
                                </div>
                                <div class="flex items-center gap-3 text-slate-400 dark:text-slate-500 text-[11px]">
                                    <span class="px-2 py-0.5 rounded {{ $log->status_code === 200 ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300' }} font-bold tabular-nums">{{ $log->status_code }}</span>
                                    <span class="tabular-nums">{{ $log->created_at->format('d/m/Y H:i') }}</span>
                                </div>
                            </div>
                        @empty
                            <div class="text-slate-400 dark:text-slate-500 text-xs italic">Belum ada riwayat transmisi ke gateway CEISA 4.0.</div>
                        @endforelse
                    </div>
                </div>
            @else
                <div class="p-8 text-center text-slate-400 dark:text-slate-500 text-xs">
                    Dokumen pabean draf belum dibuat. Lengkapi berkas dan item kargo terlebih dahulu, lalu klik tombol <strong>Kirim Dokumen ke CEISA 4.0</strong>.
                </div>
            @endif
        </div>

    <!-- 2. Ringkasan Proyek 3 Kolom Bento -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5 text-xs">

        <!-- Card 1: Identitas Kargo, Kapal & Pelayaran -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.06] pb-3 flex items-center justify-between">
                    <span class="flex items-center gap-2">
                        <i data-lucide="ship" class="w-4 h-4 text-[#0284c7]"></i>
                        <span>Identitas Kargo &amp; Pengangkutan</span>
                    </span>
                    <span class="px-2 py-0.5 bg-[#0284c7]/10 text-[#0284c7] rounded-md text-[11px] font-bold font-mono">
                        {{ $shipment->bl_number ?? '-' }}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-3 text-[11px]">
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Vendor Pelayaran:</span>
                        <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $shipment->shippingVendor?->name ?? 'MAERSK LINE INDONESIA' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Sarana Pengangkut:</span>
                        <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $shipment->vessel_name ?? '-' }} (Voy: {{ $shipment->voyage_number ?? '-' }})</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Pelabuhan Muat (POL):</span>
                        <div class="font-medium text-slate-700 dark:text-slate-300 truncate">{{ $shipment->port_of_loading ?? '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Pelabuhan Bongkar (POD):</span>
                        <div class="font-medium text-slate-700 dark:text-slate-300 truncate">{{ $shipment->port_of_discharge ?? '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Kontainer:</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200">{{ $shipment->nomor_kontainer ?? '1x40HC' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Kemasan &amp; Paket:</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200">{{ $shipment->total_kemasan }} {{ $shipment->jenis_kemasan ?? 'CTN' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Bruto / Netto (Kg):</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200 tabular-nums">{{ number_format($shipment->total_bruto, 2) }} / {{ number_format($shipment->total_netto, 2) }}</div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Nilai CIF Deklarasi:</span>
                        <div class="font-bold font-mono text-emerald-600 dark:text-emerald-400 tabular-nums">{{ $shipment->currency }} {{ number_format($shipment->total_cif, 2) }}</div>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between text-[11px] text-slate-400 dark:text-slate-500">
                <span>Free Time: <strong class="text-slate-700 dark:text-slate-300">{{ $shipment->free_time_days ?? 7 }} Hari</strong></span>
                <span>ETA: <strong class="text-slate-700 dark:text-slate-300">{{ $shipment->eta ? $shipment->eta->format('d/m/Y') : '-' }}</strong></span>
            </div>
        </div>

        <!-- Card 2: Audit Berkas & Kepatuhan Tiga Dokumen -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.06] pb-3 flex items-center justify-between">
                    <span class="flex items-center gap-2">
                        <i data-lucide="file-check-2" class="w-4 h-4 text-emerald-600"></i>
                        <span>Verifikasi Tiga Berkas Utama</span>
                    </span>
                    <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-xs tabular-nums">{{ $completionRate }}% Lengkap</span>
                </div>
                <div class="mt-3">
                    <div class="w-full bg-slate-100 dark:bg-white/10 rounded-full h-2 overflow-hidden">
                        <div class="h-2 rounded-full transition-colors duration-500 {{ $completionRate >= 100 ? 'bg-emerald-500' : ($completionRate >= 50 ? 'bg-[#0284c7]' : 'bg-amber-500') }}" 
                             style="width: {{ $completionRate }}%"></div>
                    </div>
                </div>
                <div class="mt-3.5 space-y-2 text-[11px] text-slate-500 dark:text-slate-400">
                    <div class="flex items-center justify-between">
                        <span>Commercial Invoice:</span>
                        <span class="font-semibold {{ $shipment->documents->where('jenis_dokumen', 'INVOICE')->where('status', 'VERIFIED')->isNotEmpty() ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $shipment->documents->where('jenis_dokumen', 'INVOICE')->where('status', 'VERIFIED')->isNotEmpty() ? 'VERIFIED' : 'Belum Diverifikasi' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span>Packing List:</span>
                        <span class="font-semibold {{ $shipment->documents->where('jenis_dokumen', 'PACKING_LIST')->where('status', 'VERIFIED')->isNotEmpty() ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $shipment->documents->where('jenis_dokumen', 'PACKING_LIST')->where('status', 'VERIFIED')->isNotEmpty() ? 'VERIFIED' : 'Belum Diverifikasi' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span>Bill of Lading (B/L):</span>
                        <span class="font-semibold {{ $shipment->documents->where('jenis_dokumen', 'BL_AWB')->where('status', 'VERIFIED')->isNotEmpty() ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $shipment->documents->where('jenis_dokumen', 'BL_AWB')->where('status', 'VERIFIED')->isNotEmpty() ? 'VERIFIED' : 'Belum Diverifikasi' }}
                        </span>
                    </div>
                    <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between text-[11px]">
                        <span>Kesesuaian Tiga Dokumen:</span>
                        <span class="font-semibold font-mono {{ $threeWay['is_matched'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $threeWay['is_matched'] ? 'MATCH (Sesuai)' : 'Ada Selisih' }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.06]">
                @can('document.verify')
                    @if($completionRate < 100)
                    <form action="{{ route('core.document.verify-all', $shipment->id) }}" method="POST">
                        @csrf
                        <button type="submit" 
                                class="w-full py-2 px-3 rounded-xl bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 dark:hover:bg-emerald-900/60 text-emerald-700 dark:text-emerald-300 font-semibold text-xs border border-emerald-200/80 dark:border-emerald-800/40 transition-colors flex items-center justify-center gap-1.5">
                            <i data-lucide="check-check" class="w-3.5 h-3.5 text-emerald-600"></i>
                            <span>Setujui Semua Berkas Sekaligus</span>
                        </button>
                    </form>
                    @else
                    <div class="p-2 rounded-xl bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 text-[11px] font-semibold text-center border border-emerald-200/80 dark:border-emerald-800/40 flex items-center justify-center gap-1.5">
                        <i data-lucide="check-circle-2" class="w-3.5 h-3.5"></i>
                        <span>Seluruh berkas wajib telah diverifikasi sah</span>
                    </div>
                    @endif
                @endcan
            </div>
        </div>

        <!-- Card 3: Gateway Pabean CEISA 4.0 & Billing MPN G3 -->
        <div class="p-5 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] shadow-xs flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.06] pb-3 flex items-center justify-between">
                    <span class="flex items-center gap-2">
                        <i data-lucide="landmark" class="w-4 h-4 text-purple-600"></i>
                        <span>Gateway Pabean CEISA 4.0</span>
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono
                        @if($shipment->ceisaDocument?->status === 'SPPB') bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80
                        @elseif($shipment->ceisaDocument?->status === 'SUBMITTED' || $shipment->ceisaDocument?->status === 'BILLING') bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20
                        @else bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-400 border border-slate-200 dark:border-white/10 @endif">
                        {{ $shipment->ceisaDocument?->status ?? 'DRAFT' }}
                    </span>
                </div>
                <div class="space-y-3 pt-3 text-[11px]">
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Nomor Aju Pabean (26 Digit):</span>
                        <div class="font-mono font-semibold text-slate-800 dark:text-slate-200 text-[11px] break-all bg-black/[0.02] dark:bg-white/[0.04] p-2.5 rounded-xl border border-black/[0.06] dark:border-white/[0.06] mt-1">
                            {{ $shipment->ceisaDocument->nomor_aju ?? 'Belum ada pengajuan pabean dibuat' }}
                        </div>
                    </div>
                    <div>
                        <span class="text-slate-400 dark:text-slate-500 block text-[11px]">Kode Billing MPN G3 (15 Digit):</span>
                        @if($shipment->billing_code || $shipment->ceisaDocument?->kode_billing)
                            <div class="font-mono font-bold text-purple-600 dark:text-purple-400 text-base tracking-wider mt-0.5 tabular-nums">
                                {{ $shipment->billing_code ?? $shipment->ceisaDocument?->kode_billing }}
                            </div>
                            <div class="text-[11px] text-slate-400 dark:text-slate-500 mt-0.5">
                                Total: <strong class="text-slate-800 dark:text-white tabular-nums">Rp {{ number_format($shipment->ceisaDocument?->total_billing ?? $taxes['total_billing'], 0, ',', '.') }}</strong>
                                <span class="text-black/20 dark:text-white/20 mx-1">/</span> Jatuh Tempo: {{ $shipment->ceisaDocument?->tgl_jatuh_tempo_billing?->format('d/m/Y') ?? '3 Hari Kerja' }}
                            </div>
                        @else
                            <div class="text-slate-400 dark:text-slate-500 text-xs italic mt-0.5">Diterbitkan otomatis saat dokumen disubmit ke CEISA.</div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.06] space-y-2">
                @if($shipment->ceisaDocument && $shipment->ceisaDocument->jenis_dokumen === '20' && !$shipment->ceisaDocument->isBillingLocked())
                    <a href="{{ route('bc20.edit', $shipment->ceisaDocument->id) }}"
                       class="btn-apple-filled w-full py-2.5 px-4 font-semibold text-xs flex items-center justify-center gap-2">
                        <i data-lucide="layout-list" class="w-3.5 h-3.5"></i>
                        <span>Buka Wizard PIB 9 Tahap &amp; Preview</span>
                    </a>
                @elseif($shipment->ceisaDocument && $shipment->ceisaDocument->status !== 'DRAFT')
                    <a href="{{ $shipment->ceisaDocument->jenis_dokumen === '20' ? route('bc20.show', $shipment->ceisaDocument->id) : route('bc30.show', $shipment->ceisaDocument->id) }}"
                       class="btn-apple-tinted w-full py-2.5 px-4 font-semibold text-xs flex items-center justify-center gap-2">
                        <span>Buka Draf Resmi BC {{ $shipment->ceisaDocument->jenis_dokumen }}</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @endif

                @if((bool) config('ceisa.api.read_only', true))
                    @if($shipment->ceisaDocument?->nomor_aju)
                        @can('setting.manage')
                        <form action="{{ route('config.sync-document') }}" method="POST">
                            @csrf
                            <input type="hidden" name="nomor_aju" value="{{ $shipment->ceisaDocument->nomor_aju }}">
                            <button type="submit" class="btn-apple-filled w-full py-2.5 px-4 font-semibold text-xs flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700">
                                <i data-lucide="download-cloud" class="w-3.5 h-3.5"></i>
                                <span>Tarik Status Terbaru dari CEISA</span>
                            </button>
                        </form>
                        @endcan
                    @endif
                    <div class="px-3 py-2 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800/50 text-[11px] text-sky-800 dark:text-sky-300 font-medium text-center flex items-center justify-center gap-1.5">
                        <i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Mode Tarik Data Saja (Read-Only) aktif — Upload ke CEISA dinonaktifkan</span>
                    </div>
                @elseif(!$shipment->ceisaDocument || $shipment->ceisaDocument->status === 'DRAFT')
                    @can('document.submit')
                    <button type="button"
                            onclick="openLazyShowModal('submit-ceisa', 'modal-submit-ceisa')"
                            {{ !$shipment->is_all_mandatory_documents_verified ? 'disabled' : '' }}
                            class="w-full py-2.5 px-4 rounded-xl font-semibold text-xs transition-colors flex items-center justify-center gap-2
                                {{ $shipment->is_all_mandatory_documents_verified 
                                    ? 'btn-apple-filled' 
                                    : 'bg-black/5 dark:bg-white/5 text-slate-400 dark:text-slate-600 cursor-not-allowed' }}">
                        <span>Kirim Dokumen ke CEISA 4.0</span>
                        <i data-lucide="send" class="w-3.5 h-3.5"></i>
                    </button>
                    @endcan
                @endif
            </div>
        </div>

    </div>

    {{-- Step 1 Paralel: Status & Pengisian Data Legalitas Customer (NIB, NPWP, KTP, Surat Kuasa, Akta/API) --}}
    @if($shipment->client)
        @php
            $clientLegal = $shipment->client->legal_completeness ?? [];
            $clientKycComplete = (bool) ($clientLegal['is_complete'] ?? false);
            $clientKycScore = (int) ($clientLegal['score_pct'] ?? 0);
        @endphp
        <div x-data="{ openLegalForm: false }" class="mb-4 p-4 rounded-2xl border {{ $clientKycComplete ? 'bg-emerald-50/70 dark:bg-emerald-950/20 border-emerald-200/80 dark:border-emerald-800/40' : 'bg-amber-50/80 dark:bg-amber-950/25 border-amber-200/80 dark:border-amber-800/40' }} text-xs space-y-2.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-bold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="shield-check" class="w-4 h-4 {{ $clientKycComplete ? 'text-emerald-600' : 'text-amber-600' }}"></i>
                        <span>Legalitas Customer (Step 1 — Paralel dengan PIB/PEB): {{ $shipment->client->name }}</span>
                    </span>
                    <span class="px-2 py-0.5 rounded-full font-mono text-[11px] font-bold {{ $clientKycComplete ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-800' }}">
                        KYC {{ $shipment->client->kyc_status ?? ($clientKycComplete ? 'COMPLETE' : 'PENDING') }} ({{ $clientKycScore }}%)
                    </span>
                </div>
                @canany(['document.create', 'document.edit', 'crm.manage'])
                <button type="button" @click="openLegalForm = !openLegalForm" class="btn-apple-tinted !h-8 !px-3 !text-[11px] cursor-pointer shrink-0">
                    <i data-lucide="folder-plus" class="w-3.5 h-3.5"></i>
                    <span x-text="openLegalForm ? 'Tutup Form Legal' : 'Input / Upload Legalitas Customer'">Input / Upload Legalitas Customer</span>
                </button>
                @endcanany
            </div>
            <div class="flex flex-wrap items-center gap-2 text-[11px]">
                <span class="px-2 py-0.5 rounded bg-white/80 dark:bg-white/10 font-mono">NPWP: {{ $shipment->client->npwp ?: '-' }}</span>
                <span class="px-2 py-0.5 rounded bg-white/80 dark:bg-white/10 font-mono">NIB: {{ $shipment->client->nib ?: '-' }}</span>
                @foreach([
                    ['KTP', !empty($clientLegal['has_ktp_file'])],
                    ['NIB File', !empty($clientLegal['has_nib_file'])],
                    ['NPWP File', !empty($clientLegal['has_npwp_file'])],
                    ['Surat Kuasa', !empty($clientLegal['has_valid_surat_kuasa'])],
                    ['Akta/SK', !empty($clientLegal['has_akta_file'])],
                    ['API', !empty($clientLegal['has_api_file'])],
                ] as [$lbl, $ok])
                    <span class="px-2 py-0.5 rounded font-mono {{ $ok ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-950/60 dark:text-emerald-300' : 'bg-slate-200/70 text-slate-600 dark:bg-white/10 dark:text-slate-400' }}">
                        {!! $ok ? '&check;' : '&middot;' !!} {{ $lbl }}
                    </span>
                @endforeach
                @foreach($shipment->client->legal_files_meta ?? [] as $lf)
                    <a href="{{ route('crm.clients.legal-download', ['id' => $shipment->client->id, 'filename' => $lf['filename']]) }}" target="_blank" rel="noopener noreferrer"
                       class="px-2 py-0.5 rounded bg-sky-100 text-[#0284c7] hover:underline font-mono">
                        {{ $lf['doc_type'] }} &darr;
                    </a>
                @endforeach
            </div>

            @canany(['document.create', 'document.edit', 'crm.manage'])
            <form x-show="openLegalForm" x-cloak action="{{ route('core.document.client-legal.store', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="pt-3 border-t border-black/10 dark:border-white/10 space-y-2.5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">NPWP Perusahaan</label>
                        <input type="text" name="npwp" value="{{ $shipment->client->npwp }}" placeholder="01.234.567.8-901.000" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">NIB Perusahaan</label>
                        <input type="text" name="nib" value="{{ $shipment->client->nib }}" placeholder="9120001234567" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Masa Berlaku Surat Kuasa</label>
                        <input type="date" name="surat_kuasa_expired_at" value="{{ $shipment->client->surat_kuasa_expired_at?->format('Y-m-d') }}" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Scan KTP PIC/Direktur</label>
                        <input type="file" name="ktp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Scan NIB</label>
                        <input type="file" name="nib_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Scan NPWP</label>
                        <input type="file" name="npwp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Surat Kuasa PPJK</label>
                        <input type="file" name="surat_kuasa_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">Akta / SK Kemenkumham</label>
                        <input type="file" name="akta_sk_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1">API (Angka Pengenal Importir)</label>
                        <input type="file" name="api_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px]">
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-apple-filled !h-8 !px-3.5 !text-[11px] cursor-pointer">
                        Simpan &amp; Sinkronkan KPI Step 1 (Paralel)
                    </button>
                </div>
            </form>
            @endcanany
        </div>
    @endif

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

                {{-- Link Review & Approval Draft PIB/PEB (Step 3-4) --}}
                <a href="{{ route('core.document.review', $shipment->id) }}"
                   class="btn-apple-gray w-full py-2 px-3 font-semibold text-xs flex items-center justify-center gap-1.5">
                    <i data-lucide="check-circle" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                    <span>Review &amp; Approval Draft ke Customer (Step 3–4)</span>
                </a>

                {{-- Step 8: Info Billing MPN G3 & Upload BPN Customer --}}
                <div x-data="{ showBillingForm: false }" class="rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-3 space-y-2">
                    <div class="flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-bold text-slate-700 dark:text-slate-200">Billing &amp; BPN (Step 8)</span>
                        @if($shipment->isBillingPaid())
                            <span class="px-2 py-0.5 rounded-full font-mono font-bold bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300 border border-emerald-200">
                                LUNAS ({{ $shipment->billing_payment_by === 'CUSTOMER' ? 'Bayar Customer' : 'Company' }})
                            </span>
                        @elseif($shipment->billing_email_sent_at)
                            <span class="px-2 py-0.5 rounded-full font-mono font-semibold bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200">
                                Email Terkirim &middot; Tunggu BPN
                            </span>
                        @else
                            <span class="px-2 py-0.5 rounded-full font-mono bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300">
                                Belum Info Customer
                            </span>
                        @endif
                    </div>

                    @if($shipment->billing_bpn_number)
                        <div class="text-[11px] font-mono text-slate-600 dark:text-slate-300">
                            NTPN/BPN: <strong class="text-slate-900 dark:text-white">{{ $shipment->billing_bpn_number }}</strong>
                        </div>
                    @endif

                    <div class="flex flex-wrap items-center gap-1.5">
                        @canany(['document.edit', 'document.create'])
                        <button type="button" @click="showBillingForm = !showBillingForm"
                                class="btn-apple-tinted !h-7 !px-2.5 !text-[11px] flex-1 cursor-pointer">
                            <i data-lucide="mail" class="w-3 h-3"></i>
                            <span>Kirim Email Billing + Link BPN</span>
                        </button>
                        @endcanany
                        @if($shipment->portal_token)
                        <a href="{{ route('portal.track', $shipment->portal_token) }}#billing-bpn" target="_blank" rel="noopener noreferrer"
                           class="btn-apple-gray !h-7 !px-2.5 !text-[11px]" title="Buka link portal upload BPN">
                            <span>Portal BPN</span>
                        </a>
                        @endif
                    </div>

                    @canany(['document.edit', 'document.create'])
                    <form x-show="showBillingForm" x-cloak action="{{ route('core.document.send-billing-email', $shipment->id) }}" method="POST" class="space-y-2 pt-2 border-t border-black/5 dark:border-white/5 text-xs">
                        @csrf
                        <input type="email" name="recipient_email" required value="{{ $shipment->client?->email ?? '' }}" placeholder="Email Customer (To) *"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px] font-mono">
                        <input type="text" name="cc_emails" placeholder="CC tambahan (pisah koma, opsional)"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px] font-mono">
                        <input type="text" name="custom_notes" placeholder="Catatan jatuh tempo / rekening billing (opsional)"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-[11px]">
                        <button type="submit" class="btn-apple-filled !h-8 w-full !text-[11px] cursor-pointer">
                            Kirim Email Billing (+ PDF &amp; Link Portal BPN)
                        </button>
                    </form>
                    @endcanany
                </div>

                {{-- Step 10: Tandai Tim Dok Drafter Done --}}
                @php
                    $drafterDoneLog = $shipment->stepLogs?->firstWhere('step_code', 'DRAFTER_10_DONE');
                @endphp
                @canany(['document.edit', 'document.create'])
                    @if(!$drafterDoneLog || $drafterDoneLog->status !== 'COMPLETED')
                        <form action="{{ route('core.document.complete-drafter', $shipment->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-apple-gray w-full py-2 px-3 font-semibold text-xs flex items-center justify-center gap-1.5 cursor-pointer hover:bg-emerald-50 dark:hover:bg-emerald-950/30">
                                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600"></i>
                                <span>Tandai Tim Dok Drafter Done (Step 10)</span>
                            </button>
                        </form>
                    @else
                        <div class="px-3 py-1.5 rounded-xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/80 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 text-center">
                            &check; Tim Dok Drafter Done ({{ $drafterDoneLog->completed_at?->format('d/m H:i') }})
                        </div>
                    @endif
                @endcanany
            </div>
        </div>

    </div>

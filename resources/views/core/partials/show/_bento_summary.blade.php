    {{-- Legalitas Customer (Paralel dengan PIB/PEB) --}}
    @if($shipment->client)
        @php
            $clientLegal = $shipment->client->legal_completeness ?? [];
            $clientKycComplete = (bool) ($clientLegal['is_complete'] ?? false);
            $clientKycScore = (int) ($clientLegal['score_pct'] ?? 0);
        @endphp
        <div x-data="{ openLegalForm: false }" class="mb-4 p-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border {{ $clientKycComplete ? 'border-emerald-500/25 dark:border-emerald-500/30' : 'border-amber-500/30 dark:border-amber-500/35' }} text-xs space-y-2.5">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                <div class="flex flex-wrap items-center gap-2">
                    <span class="font-semibold text-slate-900 dark:text-white flex items-center gap-1.5">
                        <i data-lucide="shield-check" class="w-4 h-4 {{ $clientKycComplete ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}"></i>
                        <span>Legalitas Customer: {{ $shipment->client->name }}</span>
                    </span>
                    <span class="inline-flex items-center gap-1.5 px-2 py-0.5 rounded-full font-mono tabular-nums text-[11px] font-semibold {{ $clientKycComplete ? 'bg-emerald-500/12 text-emerald-700 dark:text-emerald-300' : 'bg-amber-500/12 text-amber-700 dark:text-amber-300' }}">
                        <span class="w-1.5 h-1.5 rounded-full bg-current"></span>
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
            <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-[11px] text-black/65 dark:text-white/65">
                <span class="font-mono">NPWP: {{ $shipment->client->npwp ?: '-' }}</span>
                <span class="text-black/20 dark:text-white/20">&middot;</span>
                <span class="font-mono">NIB: {{ $shipment->client->nib ?: '-' }}</span>
                <span class="text-black/20 dark:text-white/20">&middot;</span>
                @foreach([
                    ['KTP', !empty($clientLegal['has_ktp_file'])],
                    ['NIB File', !empty($clientLegal['has_nib_file'])],
                    ['NPWP File', !empty($clientLegal['has_npwp_file'])],
                    ['Surat Kuasa', !empty($clientLegal['has_valid_surat_kuasa'])],
                    ['Akta/SK', !empty($clientLegal['has_akta_file'])],
                    ['API', !empty($clientLegal['has_api_file'])],
                ] as [$lbl, $ok])
                    <span class="inline-flex items-center gap-1 font-mono {{ $ok ? 'text-emerald-700 dark:text-emerald-300 font-medium' : 'text-black/45 dark:text-white/45' }}">
                        <span>{!! $ok ? '&check;' : '&middot;' !!}</span>
                        <span>{{ $lbl }}</span>
                    </span>
                @endforeach
                @foreach($shipment->client->legal_files_meta ?? [] as $lf)
                    <a href="{{ route('crm.clients.legal-download', ['id' => $shipment->client->id, 'filename' => $lf['filename']]) }}" target="_blank" rel="noopener noreferrer"
                       class="text-[#0284c7] dark:text-[#0A84FF] hover:underline font-mono font-medium">
                        {{ $lf['doc_type'] }} &darr;
                    </a>
                @endforeach
            </div>

            @canany(['document.create', 'document.edit', 'crm.manage'])
            <form x-show="openLegalForm" x-cloak action="{{ route('core.document.client-legal.store', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <label for="legal_npwp" class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">NPWP Perusahaan</label>
                        <input id="legal_npwp" type="text" name="npwp" value="{{ $shipment->client->npwp }}" placeholder="01.234.567.8-901.000" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                    </div>
                    <div>
                        <label for="legal_nib" class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">NIB Perusahaan</label>
                        <input id="legal_nib" type="text" name="nib" value="{{ $shipment->client->nib }}" placeholder="9120001234567" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                    </div>
                    <div>
                        <label for="legal_sk_exp" class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Masa Berlaku Surat Kuasa</label>
                        <input id="legal_sk_exp" type="date" name="surat_kuasa_expired_at" value="{{ $shipment->client->surat_kuasa_expired_at?->format('Y-m-d') }}" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-2">
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Scan KTP PIC/Direktur</label>
                        <input type="file" name="ktp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Scan NIB</label>
                        <input type="file" name="nib_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Scan NPWP</label>
                        <input type="file" name="npwp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Surat Kuasa PPJK</label>
                        <input type="file" name="surat_kuasa_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">Akta / SK Kemenkumham</label>
                        <input type="file" name="akta_sk_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold mb-1 text-slate-700 dark:text-slate-300">API (Angka Pengenal Importir)</label>
                        <input type="file" name="api_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-[11px] text-black/70 dark:text-white/70">
                    </div>
                </div>
                <div class="flex justify-end">
                    <button type="submit" class="btn-apple-filled !h-8 !px-3.5 !text-[11px] cursor-pointer">
                        Simpan &amp; Sinkronkan Legalitas
                    </button>
                </div>
            </form>
            @endcanany
        </div>
    @endif

    @php
        $isExportFlow = ($shipment->type === 'EXPORT' || $shipment->ceisaDocument?->jenis_dokumen === '30');
        $bcLabel = $isExportFlow ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
        $bcEditUrl = $shipment->ceisaDocument
            ? ($isExportFlow ? route('bc30.edit', $shipment->ceisaDocument->id) : route('bc20.edit', $shipment->ceisaDocument->id))
            : ($isExportFlow ? route('bc30.create', ['shipment_id' => $shipment->id]) : route('bc20.create', ['shipment_id' => $shipment->id]));
        $bcShowUrl = $shipment->ceisaDocument
            ? ($isExportFlow ? route('bc30.show', $shipment->ceisaDocument->id) : route('bc20.show', $shipment->ceisaDocument->id))
            : $bcEditUrl;
        $hasInvoiceDoc = $shipment->documents->where('jenis_dokumen', 'INVOICE')->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->isNotEmpty();
        $hasPlDoc = $shipment->documents->where('jenis_dokumen', 'PACKING_LIST')->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->isNotEmpty();
        $hasBlDoc = $shipment->documents->where('jenis_dokumen', 'BL_AWB')->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->isNotEmpty();
        $coreAttachedCount = ($hasInvoiceDoc ? 1 : 0) + ($hasPlDoc ? 1 : 0) + ($hasBlDoc ? 1 : 0);
        $coreAttachedPct = (int) round(($coreAttachedCount / 3) * 100);
    @endphp

    <!-- 2. Ringkasan Proyek 3 Kolom (Unified Surface, Hairline Divided) -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-1 lg:grid-cols-3 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">

        <!-- Kolom 1: Identitas Kargo, Kapal & Pelayaran -->
        <div class="p-5 flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.08] pb-3 flex items-center justify-between gap-2">
                    <span class="flex items-center gap-2">
                        <i data-lucide="ship" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF]"></i>
                        <span>Identitas Kargo &amp; Pengangkutan</span>
                    </span>
                    <span class="text-[#0284c7] dark:text-[#0A84FF] text-[11px] font-semibold font-mono truncate">
                        {{ $shipment->bl_number ?? '-' }}
                    </span>
                </div>
                <div class="grid grid-cols-2 gap-3 pt-3 text-[11px]">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Vendor Pelayaran:</span>
                        <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $shipment->shippingVendor?->name ?? '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Sarana Pengangkut:</span>
                        <div class="font-semibold text-slate-800 dark:text-slate-200 truncate">{{ $shipment->vessel_name ?? '-' }} (Voy: {{ $shipment->voyage_number ?? '-' }})</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Pelabuhan Muat (POL):</span>
                        <div class="font-medium text-slate-700 dark:text-slate-300 truncate">{{ $shipment->port_of_loading ?? '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Pelabuhan Bongkar (POD):</span>
                        <div class="font-medium text-slate-700 dark:text-slate-300 truncate">{{ $shipment->port_of_discharge ?? '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Kontainer:</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200">{{ $shipment->nomor_kontainer ?: '-' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Kemasan &amp; Paket:</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200 tabular-nums">{{ $shipment->total_kemasan }} {{ $shipment->jenis_kemasan ?? 'CTN' }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Bruto / Netto (Kg):</span>
                        <div class="font-semibold font-mono text-slate-800 dark:text-slate-200 tabular-nums">{{ number_format($shipment->total_bruto, 2) }} / {{ number_format($shipment->total_netto, 2) }}</div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Nilai CIF Deklarasi:</span>
                        <div class="font-bold font-mono text-emerald-600 dark:text-emerald-400 tabular-nums">{{ $shipment->currency }} {{ number_format($shipment->total_cif, 2) }}</div>
                    </div>
                </div>
            </div>
            <div class="mt-3 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                <span>Free Time: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->free_time_days !== null ? ($shipment->free_time_days . ' Hari') : '-' }}</strong></span>
                <span>ETA: <strong class="text-slate-800 dark:text-slate-200">{{ $shipment->eta ? $shipment->eta->format('d/m/Y') : '-' }}</strong></span>
            </div>
        </div>

        <!-- Kolom 2: Kelengkapan Arsip Tiga Berkas Pengapalan -->
        <div class="p-5 flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.08] pb-3 flex items-center justify-between gap-2">
                    <span class="flex items-center gap-2">
                        <i data-lucide="folder-check" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF]"></i>
                        <span>Kelengkapan Berkas Pengapalan</span>
                    </span>
                    <span class="font-mono font-bold text-[#0284c7] dark:text-[#0A84FF] text-xs tabular-nums">{{ $coreAttachedPct }}% Terlampir</span>
                </div>
                <div class="mt-3">
                    <div class="w-full bg-black/[0.06] dark:bg-white/10 rounded-full h-2 overflow-hidden">
                        <div class="h-2 rounded-full transition-colors duration-500 {{ $coreAttachedPct >= 100 ? 'bg-emerald-500' : ($coreAttachedPct >= 50 ? 'bg-[#0284c7]' : 'bg-amber-500') }}" 
                             style="width: {{ $coreAttachedPct }}%"></div>
                    </div>
                </div>
                <div class="mt-3.5 space-y-2 text-[11px] text-slate-600 dark:text-slate-300">
                    <div class="flex items-center justify-between">
                        <span>Commercial Invoice:</span>
                        <span class="font-semibold {{ $hasInvoiceDoc ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $hasInvoiceDoc ? 'Tersedia' : 'Belum Diunggah' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span>Packing List:</span>
                        <span class="font-semibold {{ $hasPlDoc ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $hasPlDoc ? 'Tersedia' : 'Belum Diunggah' }}
                        </span>
                    </div>
                    <div class="flex items-center justify-between">
                        <span>Bill of Lading (B/L):</span>
                        <span class="font-semibold {{ $hasBlDoc ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400' }}">
                            {{ $hasBlDoc ? 'Tersedia' : 'Belum Diunggah' }}
                        </span>
                    </div>
                    <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[11px]">
                        <span>Kesesuaian Tiga Dokumen:</span>
                        <span class="font-semibold font-mono {{ $threeWay['is_matched'] ? 'text-emerald-600 dark:text-emerald-400' : 'text-amber-600 dark:text-amber-400' }}">
                            {{ $threeWay['is_matched'] ? 'MATCH (Sesuai)' : 'Ada Selisih' }}
                        </span>
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
                <p class="text-[11px] text-slate-500 dark:text-slate-400 leading-relaxed">
                    Verifikasi, approval, dan pengiriman dokumen pabean dikelola terpusat di modul <strong class="text-slate-900 dark:text-white">{{ $bcLabel }}</strong>.
                </p>
                <a href="{{ $bcShowUrl }}"
                   class="btn-apple-tinted w-full !h-9 px-3 font-semibold text-xs flex items-center justify-center gap-1.5">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                    <span>Buka Modul {{ $bcLabel }}</span>
                </a>
            </div>
        </div>

        <!-- Kolom 3: Integrasi Dokumen Pabean (BC 2.0 / BC 3.0) & Billing MPN G3 -->
        <div class="p-5 flex flex-col justify-between">
            <div>
                <div class="font-bold text-slate-900 dark:text-white border-b border-black/[0.06] dark:border-white/[0.08] pb-3 flex items-center justify-between gap-2">
                    <span class="flex items-center gap-2">
                        <i data-lucide="landmark" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                        <span>Integrasi Pabean ({{ $bcLabel }})</span>
                    </span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono
                        @if($shipment->ceisaDocument?->status === 'SPPB' || $shipment->ceisaDocument?->status === 'NPE') bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                        @elseif($shipment->ceisaDocument?->status === 'SUBMITTED' || $shipment->ceisaDocument?->status === 'BILLING') bg-[#0284c7]/12 text-[#0284c7] dark:text-[#0A84FF]
                        @else bg-black/[0.05] dark:bg-white/10 text-slate-600 dark:text-slate-300 @endif">
                        {{ $shipment->ceisaDocument?->status ?? 'DRAFT' }}
                    </span>
                </div>
                <div class="space-y-3 pt-3 text-[11px]">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Nomor Aju Pabean (26 Digit):</span>
                        <div class="font-mono font-semibold text-slate-800 dark:text-slate-200 text-[11px] break-all mt-0.5">
                            {{ $shipment->ceisaDocument->nomor_aju ?? 'Belum ada pengajuan pabean dibuat' }}
                        </div>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block">Kode Billing MPN G3 (15 Digit):</span>
                        @if($shipment->billing_code || $shipment->ceisaDocument?->kode_billing)
                            <div class="font-mono font-bold text-indigo-600 dark:text-indigo-400 text-base tracking-wider mt-0.5 tabular-nums">
                                {{ $shipment->billing_code ?? $shipment->ceisaDocument?->kode_billing }}
                            </div>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">
                                Total: <strong class="text-slate-800 dark:text-white">Rp {{ number_format($shipment->ceisaDocument?->total_billing ?? $taxes['total_billing'], 0, ',', '.') }}</strong>
                                <span class="text-black/20 dark:text-white/20 mx-1">/</span> Jatuh Tempo: {{ $shipment->ceisaDocument?->tgl_jatuh_tempo_billing?->format('d/m/Y') ?? 'Sesuai Masa Berlaku SIMPONI' }}
                            </div>
                        @else
                            <div class="text-slate-500 dark:text-slate-400 text-xs italic mt-0.5">Diterbitkan otomatis saat dokumen disubmit dari modul {{ $bcLabel }}.</div>
                        @endif
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2">
                @if($shipment->ceisaDocument)
                    @if(!$shipment->ceisaDocument->isBillingLocked())
                        <a href="{{ $bcEditUrl }}"
                           class="btn-apple-filled w-full !h-9 px-4 font-semibold text-xs flex items-center justify-center gap-2">
                            <i data-lucide="layout-list" class="w-3.5 h-3.5"></i>
                            <span>Buka Wizard {{ $bcLabel }} &amp; Edit Pabean</span>
                        </a>
                    @endif
                    <a href="{{ $bcShowUrl }}"
                       class="btn-apple-tinted w-full !h-9 px-4 font-semibold text-xs flex items-center justify-center gap-2">
                        <span>Detail, Approval &amp; Log CEISA {{ $bcLabel }}</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                @else
                    <a href="{{ $bcEditUrl }}"
                       class="btn-apple-filled w-full !h-9 px-4 font-semibold text-xs flex items-center justify-center gap-2">
                        <i data-lucide="file-plus-2" class="w-3.5 h-3.5"></i>
                        <span>Buat Dokumen {{ $bcLabel }}</span>
                    </a>
                @endif

                @if((bool) config('ceisa.api.read_only', true))
                    @if($shipment->ceisaDocument?->nomor_aju)
                        @can('setting.manage')
                        <form action="{{ route('config.sync-document') }}" method="POST">
                            @csrf
                            <input type="hidden" name="nomor_aju" value="{{ $shipment->ceisaDocument->nomor_aju }}">
                            <button type="submit" class="btn-apple-filled w-full !h-9 px-4 font-semibold text-xs flex items-center justify-center gap-2 bg-emerald-600 hover:bg-emerald-700">
                                <i data-lucide="download-cloud" class="w-3.5 h-3.5"></i>
                                <span>Tarik Status Terbaru dari CEISA</span>
                            </button>
                        </form>
                        @endcan
                    @endif
                    <div class="px-3 py-1.5 rounded-xl bg-sky-500/8 text-[11px] text-sky-700 dark:text-sky-300 font-medium text-center flex items-center justify-center gap-1.5">
                        <i data-lucide="lock" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Mode Tarik Data Saja (Read-Only) aktif</span>
                    </div>
                @endif

                {{-- Link Preview & Review Draft PIB/PEB ke Customer --}}
                <a href="{{ route('core.document.review', $shipment->id) }}"
                   class="btn-apple-gray w-full !h-9 px-3 font-semibold text-xs flex items-center justify-center gap-1.5">
                    <i data-lucide="eye" class="w-3.5 h-3.5 text-[#0284c7] dark:text-[#0A84FF]"></i>
                    <span>Preview &amp; Review Draft ke Customer</span>
                </a>

                {{-- Info Billing MPN G3 & Upload BPN Customer --}}
                <div x-data="{ showBillingForm: false }" class="pt-2.5 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2">
                    <div class="flex items-center justify-between gap-2 text-[11px]">
                        <span class="font-semibold text-slate-700 dark:text-slate-200">Billing &amp; BPN</span>
                        @if($shipment->isBillingPaid())
                            <span class="px-2 py-0.5 rounded-full font-mono font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300">
                                LUNAS ({{ $shipment->billing_payment_by === 'CUSTOMER' ? 'Bayar Customer' : 'Company' }})
                            </span>
                        @elseif($shipment->billing_email_sent_at)
                            <span class="px-2 py-0.5 rounded-full font-mono font-semibold bg-amber-500/12 text-amber-700 dark:text-amber-300">
                                Email Terkirim &middot; Tunggu BPN
                            </span>
                        @else
                            <span class="font-mono text-slate-500 dark:text-slate-400">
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
                                class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] flex-1 cursor-pointer">
                            <i data-lucide="mail" class="w-3 h-3"></i>
                            <span>Kirim Email Billing + Link BPN</span>
                        </button>
                        @endcanany
                        @if($shipment->portal_token)
                        <a href="{{ route('portal.track', $shipment->portal_token) }}#billing-bpn" target="_blank" rel="noopener noreferrer"
                           class="btn-apple-gray !h-8 !px-2.5 !text-[11px]" title="Buka link portal upload BPN">
                            <span>Portal BPN</span>
                        </a>
                        @endif
                    </div>

                    @canany(['document.edit', 'document.create'])
                    <form x-show="showBillingForm" x-cloak action="{{ route('core.document.send-billing-email', $shipment->id) }}" method="POST" class="space-y-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.08] text-xs">
                        @csrf
                        <input type="email" name="recipient_email" required aria-label="Email Customer tujuan billing" value="{{ $shipment->client?->email ?? '' }}" placeholder="Email Customer (To) *"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-[11px] font-mono">
                        <input type="text" name="cc_emails" aria-label="CC tambahan" placeholder="CC tambahan (pisah koma, opsional)"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-[11px] font-mono">
                        <input type="text" name="custom_notes" aria-label="Catatan billing" placeholder="Catatan jatuh tempo / rekening billing (opsional)"
                               class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-[11px]">
                        <button type="submit" class="btn-apple-filled !h-8 w-full !text-[11px] cursor-pointer">
                            Kirim Email Billing (+ PDF &amp; Link Portal BPN)
                        </button>
                    </form>
                    @endcanany
                </div>

                {{-- Tandai Tim Dok Drafter Done --}}
                @php
                    $drafterDoneLog = $shipment->stepLogs?->firstWhere('step_code', 'DRAFTER_10_DONE');
                @endphp
                @canany(['document.edit', 'document.create'])
                    @if(!$drafterDoneLog || $drafterDoneLog->status !== 'COMPLETED')
                        <form action="{{ route('core.document.complete-drafter', $shipment->id) }}" method="POST">
                            @csrf
                            <button type="submit" class="btn-apple-gray w-full !h-9 px-3 font-semibold text-xs flex items-center justify-center gap-1.5 cursor-pointer hover:bg-emerald-500/10">
                                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 text-emerald-600 dark:text-emerald-400"></i>
                                <span>Tandai Tim Dok Selesai</span>
                            </button>
                        </form>
                    @else
                        <div class="px-3 py-1.5 rounded-xl bg-emerald-500/10 text-[11px] font-semibold text-emerald-700 dark:text-emerald-300 text-center tabular-nums">
                            &check; Tim Dok Selesai ({{ $drafterDoneLog->completed_at?->format('d/m H:i') }})
                        </div>
                    @endif
                @endcanany
            </div>
        </div>

        </div>
    </div>

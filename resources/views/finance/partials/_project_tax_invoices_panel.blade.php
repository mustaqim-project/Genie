@php
    $ptiList = $projectTaxInvoices ?? collect();
    $ptiSummary = $projectTaxSummary ?? [
        'total_count' => $ptiList->count(),
        'keluaran_count' => $ptiList->where('tax_direction', 'KELUARAN')->count(),
        'masukan_count' => $ptiList->where('tax_direction', 'MASUKAN')->count(),
        'uploaded_coretax_count' => $ptiList->filter(fn ($p) => !empty($p->efaktur_file_path))->count(),
        'reported_spt_count' => $ptiList->whereIn('reporting_status', ['REPORTED_SPT', 'APPROVED_DJP'])->count(),
        'pending_count' => $ptiList->whereIn('reporting_status', ['DRAFT', 'READY_UPLOAD'])->count(),
    ];
    $ptiShipments = $availableShipments ?? collect();
    $ptiInvoices = $availableInvoices ?? collect();
    $canManageTax = auth()->user()?->hasAnyPermission(['tax.manage', 'finance.manage', 'accounting.manage']) ?? false;
    $canExportTax = auth()->user()?->hasAnyPermission(['tax.export', 'tax.view', 'finance.view', 'accounting.view']) ?? false;
@endphp

<div class="space-y-5" x-data="{
    showCreateTaxModal: false,
    uploadModalOpen: false,
    uploadTargetId: '',
    uploadTargetLabel: '',
    selectedShipmentId: '',
    selectedInvoiceId: '',
    taxDirection: 'KELUARAN',
    kodeTransaksi: '04',
    npwpLawan: '',
    namaLawan: '',
    dppIdr: 0,
    dppLainIdr: 0,
    ppnIdr: 0,
    applyInvoiceDefaults() {
        const opt = document.querySelector('#pti_client_invoice_id option:checked');
        if (!opt || !opt.value) return;
        const shp = opt.dataset.shipment || '';
        if (shp) this.selectedShipmentId = shp;
        if (opt.dataset.npwp) this.npwpLawan = opt.dataset.npwp;
        if (opt.dataset.nama) this.namaLawan = opt.dataset.nama;
        const dpp = parseFloat(opt.dataset.dpp || '0');
        const ppn = parseFloat(opt.dataset.ppn || '0');
        this.dppIdr = dpp;
        this.dppLainIdr = Math.round(dpp * 0.1);
        this.ppnIdr = ppn;
    },
    applyShipmentDefaults() {
        const opt = document.querySelector('#pti_shipment_id option:checked');
        if (!opt || !opt.value) return;
        if (!this.npwpLawan && opt.dataset.npwp) this.npwpLawan = opt.dataset.npwp;
        if (!this.namaLawan && opt.dataset.nama) this.namaLawan = opt.dataset.nama;
    },
    openUploadModal(id, label) {
        this.uploadTargetId = id;
        this.uploadTargetLabel = label;
        this.uploadModalOpen = true;
    }
}"
@keydown.escape.window="showCreateTaxModal = false; uploadModalOpen = false">
    <!-- Unified Seamless Metric Strip -->
    <section aria-label="Ringkasan Faktur Pajak Project"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Faktur Project</div>
                <div class="text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white mt-1">{{ $ptiSummary['total_count'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 tabular-nums">Keluaran: {{ $ptiSummary['keluaran_count'] }} &bull; Masukan: {{ $ptiSummary['masukan_count'] }}</div>
            </div>
            <div class="p-4 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">e-Faktur Coretax Terunggah</div>
                <div class="text-2xl font-semibold font-mono tabular-nums mt-1 {{ ($ptiSummary['uploaded_coretax_count'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#38bdf8]' : 'text-slate-900 dark:text-white' }}">{{ $ptiSummary['uploaded_coretax_count'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Dokumen PDF / XML / CSV Coretax</div>
            </div>
            <div class="p-4">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Sah DJP / Lapor SPT Masa</div>
                <div class="text-2xl font-semibold font-mono tabular-nums mt-1 {{ ($ptiSummary['reported_spt_count'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-900 dark:text-white' }}">{{ $ptiSummary['reported_spt_count'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tervalidasi pelaporan SPT PPN</div>
            </div>
            <div class="p-4 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Draft / Menunggu Coretax</div>
                <div class="text-2xl font-semibold font-mono tabular-nums mt-1 {{ ($ptiSummary['pending_count'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ $ptiSummary['pending_count'] }}</div>
                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Belum diunggah / dilaporkan</div>
            </div>
        </div>
    </section>

    <!-- Header & Table Surface -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="file-check-2" class="w-4 h-4 text-[#0284c7]"></i>
                    <span>Pelaporan Faktur Pajak per Project &amp; Upload e-Faktur Coretax</span>
                </h3>
                <p class="text-[11.5px] text-slate-500 dark:text-slate-400 mt-0.5">
                    Catat nomor seri faktur pajak (NSFP/Coretax), status pelaporan SPT Masa PPN per project/shipment, dan unggah arsip e-Faktur dari Coretax DJP.
                </p>
            </div>
            <div class="flex flex-wrap items-center gap-2 shrink-0">
                @if($canExportTax)
                <a href="{{ route('finance.tax.export-coretax-xml', ['source' => 'project_faktur', 'year' => $year ?? now()->year, 'month' => $month ?? now()->month]) }}"
                   class="btn-apple-tinted !h-9 !px-3.5 !text-xs shrink-0 whitespace-nowrap">
                    <i data-lucide="file-code-2" class="w-4 h-4 shrink-0"></i>
                    <span>Export XML Coretax</span>
                </a>
                @endif
                @if($canManageTax)
                    <button type="button" @click="showCreateTaxModal = true"
                            class="btn-apple-filled !h-9 !px-4 !text-xs shrink-0 whitespace-nowrap cursor-pointer">
                        <i data-lucide="plus" class="w-4 h-4 shrink-0"></i>
                        <span>Catat Faktur Pajak &amp; Upload Coretax</span>
                    </button>
                @endif
            </div>
        </div>

        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-slate-600 dark:text-slate-300 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="py-3 px-4">Project &amp; Invoice</th>
                        <th class="py-3 px-4">Arah &amp; Kode</th>
                        <th class="py-3 px-4">Nomor Faktur &amp; Masa</th>
                        <th class="py-3 px-4">Lawan Transaksi (NPWP)</th>
                        <th class="py-3 px-4 text-right">DPP &amp; PPN (IDR)</th>
                        <th class="py-3 px-4">Arsip e-Faktur Coretax</th>
                        <th class="py-3 px-4 text-center">Status Pelaporan</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-slate-100 dark:divide-white/5">
                    @forelse($ptiList as $pti)
                        @php
                            $stCls = match ($pti->reporting_status) {
                                'REPORTED_SPT' => 'bg-emerald-100 text-emerald-800 border-emerald-200 dark:bg-emerald-950/50 dark:text-emerald-300 dark:border-emerald-800',
                                'APPROVED_DJP' => 'bg-teal-100 text-teal-800 border-teal-200 dark:bg-teal-950/50 dark:text-teal-300 dark:border-teal-800',
                                'UPLOADED_CORETAX' => 'bg-sky-100 text-sky-800 border-sky-200 dark:bg-sky-950/50 dark:text-sky-300 dark:border-sky-800',
                                'READY_UPLOAD' => 'bg-indigo-100 text-indigo-800 border-indigo-200 dark:bg-indigo-950/50 dark:text-indigo-300 dark:border-indigo-800',
                                'REPLACED' => 'bg-slate-100 text-slate-600 border-slate-200 dark:bg-white/10 dark:text-slate-300',
                                default => 'bg-amber-100 text-amber-800 border-amber-200 dark:bg-amber-950/50 dark:text-amber-300 dark:border-amber-800',
                            };
                        @endphp
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors align-top">
                            <td class="py-3 px-4 min-w-[180px]">
                                @if($pti->shipment)
                                    <a href="{{ route('core.document.show', $pti->shipment->id) }}" class="font-mono font-bold text-[#0284c7] hover:underline">{{ $pti->shipment->project_no }}</a>
                                    <div class="text-[11px] text-slate-500 font-mono">BL: {{ $pti->shipment->nomor_bl_awb ?? '-' }}</div>
                                @else
                                    <span class="text-slate-400">Non-Project</span>
                                @endif
                                @if($pti->clientInvoice)
                                    <div class="mt-0.5">
                                        <a href="{{ route('finance.invoices.show', $pti->clientInvoice->id) }}" class="text-[11px] font-mono text-indigo-600 dark:text-indigo-400 hover:underline">{{ $pti->clientInvoice->invoice_no }}</a>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold {{ $pti->tax_direction === 'KELUARAN' ? 'bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800/50' : 'bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-800/50' }}">
                                    {{ $pti->tax_direction }}
                                </span>
                                <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-1">Kode: {{ $pti->faktur_kode_transaksi ?? '04' }}</div>
                            </td>
                            <td class="py-3 px-4 min-w-[175px]">
                                <div class="font-mono font-bold text-slate-900 dark:text-white">{{ $pti->nomor_faktur_pajak ?: 'Belum ada NSFP' }}</div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums mt-0.5">
                                    Tgl: {{ $pti->tanggal_faktur?->format('d/m/Y') ?? '-' }} &bull; Masa: {{ $pti->masa_pajak ?? '-' }}
                                </div>
                                @if($pti->coretax_reference)
                                    <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-0.5">Ref Coretax: {{ $pti->coretax_reference }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 min-w-[170px]">
                                <div class="font-semibold text-slate-800 dark:text-slate-100">{{ $pti->nama_lawan_transaksi ?: ($pti->shipment?->client?->name ?? '-') }}</div>
                                <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400">{{ $pti->npwp_lawan_transaksi ?: ($pti->shipment?->client?->npwp ?? '-') }}</div>
                            </td>
                            <td class="py-3 px-4 text-right font-mono tabular-nums whitespace-nowrap">
                                <div class="text-slate-700 dark:text-slate-300">DPP: Rp {{ number_format((float) $pti->dpp_idr, 0, ',', '.') }}</div>
                                @if((float) $pti->dpp_nilai_lain_idr > 0)
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400">DPP Lain: Rp {{ number_format((float) $pti->dpp_nilai_lain_idr, 0, ',', '.') }}</div>
                                @endif
                                <div class="font-bold text-[#0284c7] dark:text-[#38bdf8]">PPN: Rp {{ number_format((float) $pti->ppn_idr, 0, ',', '.') }}</div>
                            </td>
                            <td class="py-3 px-4 min-w-[190px]">
                                @if($pti->efaktur_file_path)
                                    <a href="{{ route('finance.tax.project-faktur.download', $pti->id) }}"
                                       class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-lg bg-emerald-50 hover:bg-emerald-100 dark:bg-emerald-950/40 text-emerald-800 dark:text-emerald-300 border border-emerald-200 dark:border-emerald-800/60 text-[11px] font-semibold">
                                        <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                        <span class="truncate max-w-[140px]">{{ $pti->efaktur_file_name ?: 'e-Faktur Coretax' }}</span>
                                    </a>
                                    @if(!empty($pti->coretax_parsed_meta['source_format']))
                                        <div class="text-[11px] font-mono text-slate-500 dark:text-slate-400 mt-1">Auto-parse: {{ $pti->coretax_parsed_meta['source_format'] }}</div>
                                    @endif
                                @else
                                    <span class="text-[11px] text-slate-500 dark:text-slate-400 italic">Belum ada file Coretax</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-center whitespace-nowrap">
                                <span class="px-2 py-0.5 rounded-md text-[11px] font-bold border {{ $stCls }}">
                                    {{ $pti->status_label }}
                                </span>
                                @if($pti->reported_at)
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums mt-1">Lapor: {{ $pti->reported_at->format('d/m/Y H:i') }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center gap-1.5">
                                    @if($pti->tax_direction === 'KELUARAN')
                                        <a href="{{ route('finance.tax.export-coretax-xml', ['project_tax_id' => $pti->id]) }}"
                                           title="Export XML Coretax untuk Faktur ini"
                                           class="btn-apple-gray !min-h-[30px] !px-2.5 !text-[11px]">
                                            <i data-lucide="file-code-2" class="w-3 h-3 shrink-0"></i>
                                            <span>XML</span>
                                        </a>
                                    @endif
                                    @if($canManageTax)
                                        <button type="button"
                                                @click="openUploadModal('{{ $pti->id }}', '{{ addslashes(($pti->shipment?->project_no ?? 'Project') . ' • ' . ($pti->nomor_faktur_pajak ?: 'Draft Faktur')) }}')"
                                                class="btn-apple-tinted !min-h-[30px] !px-2.5 !text-[11px] cursor-pointer">
                                            <i data-lucide="upload" class="w-3 h-3 shrink-0"></i>
                                            <span>{{ $pti->efaktur_file_path ? 'Ganti Coretax' : 'Upload Coretax' }}</span>
                                        </button>
                                        @if(!in_array($pti->reporting_status, ['REPORTED_SPT', 'APPROVED_DJP'], true))
                                            <form method="POST" action="{{ route('finance.tax.project-faktur.report', $pti->id) }}" class="inline">
                                                @csrf
                                                <input type="hidden" name="reporting_status" value="REPORTED_SPT">
                                                <button type="submit" class="btn-apple-filled !min-h-[30px] !px-2.5 !text-[11px] cursor-pointer">
                                                    Lapor SPT
                                                </button>
                                            </form>
                                        @endif
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-8 text-center text-slate-400 dark:text-slate-500">
                                Belum ada pelaporan faktur pajak per project yang dicatat pada periode ini. Klik <strong>Catat Faktur Pajak &amp; Upload Coretax</strong> untuk menambahkan.
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Modal: Catat Faktur Pajak per Project & Upload e-Faktur Coretax -->
    <div x-show="showCreateTaxModal" x-cloak role="dialog" aria-modal="true" aria-labelledby="pti-create-title" class="fixed inset-0 z-[200] flex items-center justify-center p-3 sm:p-6">
        <div @click="showCreateTaxModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
            <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
                <div class="max-w-4xl mx-auto w-full flex items-center justify-between gap-3">
                    <div class="flex items-center gap-3">
                        <div class="w-9 h-9 rounded-xl bg-sky-50 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center">
                            <i data-lucide="file-check-2" class="w-4 h-4"></i>
                        </div>
                        <div>
                            <h3 id="pti-create-title" class="text-[16px] font-semibold text-slate-900 dark:text-white">Catat Pelaporan Faktur Pajak Project &amp; Upload e-Faktur Coretax</h3>
                            <p class="text-[12px] text-slate-500 dark:text-slate-400">Terhubung otomatis ke Finance &amp; Accounting. Upload XML/CSV Coretax akan otomatis membaca NSFP, NPWP, DPP &amp; PPN bila dikosongkan.</p>
                        </div>
                    </div>
                    <button type="button" @click="showCreateTaxModal = false" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs cursor-pointer">Tutup</button>
                </div>
            </div>
            <div class="flex-1 w-full px-5 sm:px-8 py-6 pb-24">
                <form method="POST" action="{{ route('finance.tax.project-faktur.store') }}" enctype="multipart/form-data" class="max-w-4xl mx-auto w-full space-y-5">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="pti_shipment_id" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Project / Shipment *</label>
                            <select id="pti_shipment_id" name="shipment_id" x-model="selectedShipmentId" @change="applyShipmentDefaults()"
                                    class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                                <option value="">-- Pilih Project / Shipment --</option>
                                @foreach($ptiShipments as $shpOpt)
                                    <option value="{{ $shpOpt->id }}"
                                            data-npwp="{{ $shpOpt->client?->npwp ?? '' }}"
                                            data-nama="{{ $shpOpt->client?->name ?? '' }}">
                                        {{ $shpOpt->project_no }} &bull; {{ $shpOpt->client?->name ?? 'Klien' }} (BL: {{ $shpOpt->nomor_bl_awb ?? '-' }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="pti_client_invoice_id" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Tautkan Invoice Klien (Opsional)</label>
                            <select id="pti_client_invoice_id" name="client_invoice_id" x-model="selectedInvoiceId" @change="applyInvoiceDefaults()"
                                    class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                                <option value="">-- Tanpa Tautan Invoice / Input Manual --</option>
                                @foreach($ptiInvoices as $invOpt)
                                    <option value="{{ $invOpt->id }}"
                                            data-shipment="{{ $invOpt->shipment_id ?? '' }}"
                                            data-npwp="{{ $invOpt->client?->npwp ?? '' }}"
                                            data-nama="{{ $invOpt->client?->name ?? '' }}"
                                            data-dpp="{{ (float) ($invOpt->biaya_pelayaran_idr + $invOpt->jasa_ppjk_idr + $invOpt->biaya_trucking_idr) }}"
                                            data-ppn="{{ (float) $invOpt->ppn_jasa_idr }}">
                                        {{ $invOpt->invoice_no }} &bull; {{ $invOpt->client?->name ?? 'Klien' }} (PPN: Rp {{ number_format((float) $invOpt->ppn_jasa_idr, 0, ',', '.') }})
                                    </option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="pti_tax_direction" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Jenis Faktur Pajak *</label>
                            <select id="pti_tax_direction" name="tax_direction" x-model="taxDirection" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                                <option value="KELUARAN">Faktur Pajak KELUARAN</option>
                                <option value="MASUKAN">Faktur Pajak MASUKAN (Kredit)</option>
                            </select>
                        </div>
                        <div>
                            <label for="pti_faktur_kode_transaksi" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Kode Transaksi Coretax</label>
                            <select id="pti_faktur_kode_transaksi" name="faktur_kode_transaksi" x-model="kodeTransaksi" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                                @foreach(\App\Models\ProjectTaxInvoice::KODE_TRANSAKSI_OPTIONS as $code => $lbl)
                                    <option value="{{ $code }}">{{ $lbl }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="pti_reporting_status" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Status Pelaporan</label>
                            <select id="pti_reporting_status" name="reporting_status" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                                @foreach(\App\Models\ProjectTaxInvoice::REPORTING_STATUSES as $stKey => $stLbl)
                                    <option value="{{ $stKey }}">{{ $stLbl }}</option>
                                @endforeach
                            </select>
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-3 gap-4">
                        <div>
                            <label for="pti_nomor_faktur_pajak" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Nomor Seri Faktur Pajak (NSFP / Coretax)</label>
                            <input id="pti_nomor_faktur_pajak" type="text" name="nomor_faktur_pajak" placeholder="0400260000123456" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_tanggal_faktur" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Tanggal Faktur</label>
                            <input id="pti_tanggal_faktur" type="date" name="tanggal_faktur" value="{{ now()->format('Y-m-d') }}" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                        </div>
                        <div>
                            <label for="pti_masa_pajak" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Masa Pajak (YYYY-MM)</label>
                            <input id="pti_masa_pajak" type="text" name="masa_pajak" value="{{ now()->format('Y-m') }}" placeholder="2026-12" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="pti_npwp_lawan_transaksi" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">NPWP Lawan Transaksi</label>
                            <input id="pti_npwp_lawan_transaksi" type="text" name="npwp_lawan_transaksi" x-model="npwpLawan" placeholder="01.234.567.8-901.000 / NITKU 16 digit" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_nama_lawan_transaksi" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Nama Lawan Transaksi</label>
                            <input id="pti_nama_lawan_transaksi" type="text" name="nama_lawan_transaksi" x-model="namaLawan" placeholder="Nama Perusahaan Klien / Vendor" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-4">
                        <div>
                            <label for="pti_dpp_idr" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">DPP Jasa (IDR)</label>
                            <input id="pti_dpp_idr" type="number" step="any" name="dpp_idr" x-model="dppIdr" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_dpp_nilai_lain_idr" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">DPP Nilai Lain (IDR)</label>
                            <input id="pti_dpp_nilai_lain_idr" type="number" step="any" name="dpp_nilai_lain_idr" x-model="dppLainIdr" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_ppn_idr" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">PPN (IDR)</label>
                            <input id="pti_ppn_idr" type="number" step="any" name="ppn_idr" x-model="ppnIdr" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_coretax_reference" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Ref / No. SPT Coretax</label>
                            <input id="pti_coretax_reference" type="text" name="coretax_reference" placeholder="CTX-SPT-2026-12" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                        </div>
                    </div>

                    <div class="rounded-2xl bg-sky-50/60 dark:bg-sky-950/20 border border-sky-200/80 dark:border-sky-800/50 p-4 space-y-2">
                        <label for="pti_efaktur_file" class="block font-semibold text-xs text-sky-900 dark:text-sky-200">
                            Upload e-Faktur dari Coretax (PDF / XML / CSV / XLSX / Gambar)
                        </label>
                        <input id="pti_efaktur_file" type="file" name="efaktur_file" accept=".pdf,.xml,.csv,.xlsx,.xls,.jpg,.jpeg,.png"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7] file:text-white cursor-pointer">
                        <p class="text-[11px] text-sky-800/80 dark:text-sky-300/85">Opsional saat pencatatan awal. Bisa juga diunggah menyusul setelah e-Faktur terbit di Coretax.</p>
                    </div>

                    <div>
                        <label for="pti_notes" class="block font-semibold mb-1.5 text-xs text-slate-800 dark:text-slate-200">Catatan Pelaporan</label>
                        <textarea id="pti_notes" name="notes" rows="2" placeholder="Catatan pemeriksaan / pembetulan SPT..." class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs"></textarea>
                    </div>

                    <div class="flex items-center justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" @click="showCreateTaxModal = false" class="btn-apple-gray !min-h-[40px] !px-4 cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 cursor-pointer">Simpan Pelaporan Faktur Pajak</button>
                    </div>
                </form>
            </div>
        </div>
    </div>

    <!-- Modal Upload / Ganti File e-Faktur Coretax untuk Faktur Eksisting -->
    <div x-show="uploadModalOpen" x-cloak role="dialog" aria-modal="true" aria-labelledby="pti-upload-title" class="fixed inset-0 z-[210] flex items-center justify-center p-3 sm:p-6">
        <div @click="uploadModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full max-w-7xl max-h-[92vh] overflow-y-auto rounded-2xl sm:rounded-3xl bg-white dark:bg-[#1C1C1E] text-[13px] flex flex-col shadow-2xl border border-black/[0.08] dark:border-white/[0.12]">
            <div class="sticky top-0 z-10 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.08] dark:border-white/[0.1] px-5 sm:px-8 py-4">
                <div class="max-w-2xl mx-auto w-full flex items-center justify-between gap-3">
                    <div>
                        <h3 id="pti-upload-title" class="text-[16px] font-semibold text-slate-900 dark:text-white">Upload File e-Faktur Coretax</h3>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400" x-text="uploadTargetLabel"></p>
                    </div>
                    <button type="button" @click="uploadModalOpen = false" class="btn-apple-gray !min-h-[36px] !px-3 !text-xs cursor-pointer">Tutup</button>
                </div>
            </div>
            <div class="flex-1 w-full px-5 sm:px-8 py-6">
                <form :action="'/finance/tax/project-faktur/' + uploadTargetId + '/upload-efaktur'" method="POST" enctype="multipart/form-data" class="max-w-2xl mx-auto w-full space-y-4">
                    @csrf
                    <div>
                        <label for="pti_upload_file" class="block font-semibold mb-1.5 text-xs text-slate-700 dark:text-slate-300">File e-Faktur Coretax (PDF / XML / CSV / XLSX / Gambar) *</label>
                        <input id="pti_upload_file" type="file" name="efaktur_file" required accept=".pdf,.xml,.csv,.xlsx,.xls,.jpg,.jpeg,.png"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-1.5 file:px-3 file:rounded-lg file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7] file:text-white cursor-pointer">
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                        <div>
                            <label for="pti_upload_nsfp" class="block font-semibold mb-1.5 text-xs text-slate-700 dark:text-slate-300">Nomor Faktur Pajak (Opsional / Auto dari XML)</label>
                            <input id="pti_upload_nsfp" type="text" name="nomor_faktur_pajak" placeholder="0400260000123456" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                        </div>
                        <div>
                            <label for="pti_upload_status" class="block font-semibold mb-1.5 text-xs text-slate-700 dark:text-slate-300">Referensi / Status Coretax</label>
                            <select id="pti_upload_status" name="reporting_status" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                                <option value="UPLOADED_CORETAX">Terunggah ke Coretax</option>
                                <option value="APPROVED_DJP">Approved DJP (e-Faktur Sah)</option>
                                <option value="REPORTED_SPT">Dilaporkan SPT Masa PPN</option>
                            </select>
                        </div>
                    </div>
                    <div>
                        <label for="pti_upload_ref" class="block font-semibold mb-1.5 text-xs text-slate-700 dark:text-slate-300">No. Referensi Coretax / SPT</label>
                        <input id="pti_upload_ref" type="text" name="coretax_reference" placeholder="CTX-REF-202612" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                    </div>
                    <div class="flex justify-end gap-2.5 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                        <button type="button" @click="uploadModalOpen = false" class="btn-apple-gray !min-h-[40px] !px-4 cursor-pointer">Batal</button>
                        <button type="submit" class="btn-apple-filled !min-h-[40px] !px-5 cursor-pointer">Upload &amp; Simpan e-Faktur</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
</div>

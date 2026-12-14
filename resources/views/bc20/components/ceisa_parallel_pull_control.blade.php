@php
    $docLabel = $docLabel ?? ((string) ($doc->jenis_dokumen ?? '20') === '30' ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)');
    $canPullCeisa = auth()->user()?->isSuperAdmin()
        || auth()->user()?->hasAnyPermission(['document.edit', 'document.edit_after_ceisa', 'ceisa.submit']);
    $activeChannel = strtoupper((string) ($doc->jalur ?: ($shipment?->customs_channel ?? '')));
    $isSpjmActive = (bool) ($shipment?->spjm_received) || strtoupper((string) $doc->status) === 'SPJM' || $activeChannel === 'MERAH';
    $isSppbActive = (bool) ($shipment?->sppb_received) || !empty($doc->nomor_sppb_npe) || in_array(strtoupper((string) $doc->status), ['SPPB', 'NPE'], true);
    $isNpdActive = (bool) ($shipment?->npd_received);
    $isDnpActive = (bool) ($shipment?->dnp_received);
    $isNhiActive = (bool) ($shipment?->nhi_received);
@endphp

<div class="rounded-2xl bg-sky-50/70 dark:bg-sky-950/25 border border-sky-200 dark:border-sky-800/50 p-4 text-xs space-y-3">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-2.5">
        <div class="flex items-start gap-2.5">
            <div class="w-8 h-8 rounded-xl bg-[#0284c7]/15 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="refresh-cw" class="w-4 h-4"></i>
            </div>
            <div>
                <div class="font-bold text-slate-900 dark:text-white flex flex-wrap items-center gap-1.5">
                    <span>Tarik Data Paralel CEISA 4.0 ({{ $docLabel }})</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-[#0284c7]/10 text-[#0284c7] tabular-nums">
                        STATUS: {{ $doc->status ?: 'DRAFT' }}
                    </span>
                </div>
                <p class="text-[11px] text-slate-600 dark:text-slate-300 mt-0.5">
                    Tarik data terbaru dari CEISA berdasarkan Nomor Aju untuk memperbarui data {{ $docLabel }}, Nomor Daftar, Billing, Jalur, serta respon SPJM / SPPB / NPD / DNP / NHI di GENIE secara realtime.
                </p>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5 font-mono text-[11px] font-semibold shrink-0 tabular-nums">
            @if(!empty($doc->nomor_daftar))
                <span class="px-2 py-0.5 rounded bg-white dark:bg-[#1C1C1E] text-slate-700 dark:text-slate-200 border border-slate-200 dark:border-white/15">
                    No. Daftar: {{ $doc->nomor_daftar }}
                </span>
            @endif
            @if($activeChannel !== '')
                <span class="px-2 py-0.5 rounded {{ $activeChannel === 'HIJAU' ? 'bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300' : ($activeChannel === 'MERAH' || $activeChannel === 'HOLD' ? 'bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300' : 'bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300') }}">
                    JALUR {{ $activeChannel }}
                </span>
            @endif
            @if(!empty($doc->kode_billing))
                <span class="px-2 py-0.5 rounded bg-indigo-100 text-indigo-700 dark:bg-indigo-900/50 dark:text-indigo-300">
                    Billing: {{ $doc->kode_billing }} ({{ $doc->status_billing ?? 'UNPAID' }})
                </span>
            @endif
            @if($isSppbActive)
                <span class="px-2 py-0.5 rounded bg-emerald-100 text-emerald-700 dark:bg-emerald-900/50 dark:text-emerald-300">
                    {{ (string) ($doc->jenis_dokumen ?? '20') === '30' ? 'NPE' : 'SPPB' }}{{ $doc->nomor_sppb_npe ? ': ' . $doc->nomor_sppb_npe : '' }}
                </span>
            @endif
            @if($isSpjmActive)
                <span class="px-2 py-0.5 rounded bg-rose-100 text-rose-700 dark:bg-rose-900/50 dark:text-rose-300">
                    SPJM{{ !empty($shipment?->spjm_ticket) ? ': ' . $shipment->spjm_ticket : '' }}
                </span>
            @endif
            @if($isNpdActive)
                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">NPD</span>
            @endif
            @if($isDnpActive)
                <span class="px-2 py-0.5 rounded bg-amber-100 text-amber-800 dark:bg-amber-900/50 dark:text-amber-300">DNP</span>
            @endif
            @if($isNhiActive)
                <span class="px-2 py-0.5 rounded bg-purple-100 text-purple-800 dark:bg-purple-900/50 dark:text-purple-300">NHI</span>
            @endif
        </div>
    </div>

    @if($canPullCeisa)
        <form action="{{ $pullRoute }}" method="POST" enctype="multipart/form-data" x-data="{ hasExcel: false }" class="flex flex-col sm:flex-row sm:items-center gap-2 pt-2 border-t border-sky-200/70 dark:border-sky-800/40">
            @csrf
            <div class="flex-1 min-w-0">
                <label class="sr-only" for="pull_nomor_aju_{{ $doc->id }}">Nomor Aju CEISA</label>
                <input id="pull_nomor_aju_{{ $doc->id }}"
                       type="text"
                       name="nomor_aju"
                       value="{{ $doc->nomor_aju }}"
                       maxlength="35"
                       :required="!hasExcel"
                       placeholder="Masukkan 26 digit Nomor Aju CEISA atau unggah Excel .xlsx di sebelah..."
                       class="w-full h-9 px-3 rounded-xl border border-sky-300/80 dark:border-sky-700/60 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>
            <label class="inline-flex items-center gap-1.5 h-9 px-3 rounded-xl border border-dashed border-sky-300 dark:border-sky-700 bg-white/80 dark:bg-white/[0.04] text-[11px] font-medium text-sky-700 dark:text-sky-300 cursor-pointer shrink-0 hover:bg-sky-50 dark:hover:bg-sky-900/20">
                <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5 shrink-0"></i>
                <span x-text="hasExcel ? 'Excel Siap' : 'Impor Excel (.xlsx)'">Impor Excel (.xlsx)</span>
                <input type="file"
                       name="ceisa_file"
                       accept=".xlsx,.xls,.json,.pdf"
                       @change="hasExcel = ($event.target.files && $event.target.files.length > 0)"
                       class="sr-only">
            </label>
            <button type="submit" class="btn-apple-filled !h-9 !px-3.5 text-xs shrink-0 inline-flex items-center justify-center gap-1.5 cursor-pointer">
                <i data-lucide="download-cloud" class="w-3.5 h-3.5 shrink-0"></i>
                <span x-text="hasExcel ? 'Impor & Sinkron CEISA' : 'Tarik Data dari CEISA (Realtime)'">Tarik Data dari CEISA (Realtime)</span>
            </button>
        </form>
    @endif
</div>

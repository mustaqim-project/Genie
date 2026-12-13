@php
    $mode = $mode ?? 'create';
    $modelVar = $modelVar ?? ($mode === 'detail' ? 'detailClient' : 'editClient');
    $canUpload = $canUpload ?? true;
    $legalInputSlots = [
        ['name' => 'nib_file', 'label' => 'Scan NIB (OSS RBA)'],
        ['name' => 'npwp_file', 'label' => 'Scan NPWP Perusahaan'],
        ['name' => 'ktp_file', 'label' => 'Scan KTP Direktur / PIC'],
        ['name' => 'surat_kuasa_file', 'label' => 'Surat Kuasa PPJK'],
        ['name' => 'akta_sk_file', 'label' => 'Akta & SK Kemenkumham'],
        ['name' => 'api_file', 'label' => 'Dokumen API-U / API-P'],
    ];
@endphp

<div class="space-y-4">
    @if($mode !== 'create')
        <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-2.5">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-500 dark:text-slate-400">
                    Dokumen Legalitas Terunggah (Private Vault)
                </div>
                <div class="flex items-center gap-1.5" x-show="{{ $modelVar }}">
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold font-mono"
                          :class="{{ $modelVar }}.kyc_status === 'COMPLETE'
                              ? 'bg-emerald-500/15 text-emerald-700 dark:text-emerald-300'
                              : ({{ $modelVar }}.kyc_status === 'EXPIRED'
                                  ? 'bg-rose-500/15 text-rose-700 dark:text-rose-300'
                                  : 'bg-amber-500/15 text-amber-700 dark:text-amber-300')"
                          x-text="'KYC: ' + ({{ $modelVar }}.kyc_status || 'PENDING') + ' (' + ({{ $modelVar }}.legal_completeness ? {{ $modelVar }}.legal_completeness.score_pct : 0) + '%)'"></span>
                </div>
            </div>

            <template x-if="{{ $modelVar }}.legal_completeness && ({{ $modelVar }}.legal_completeness.missing_items || []).length > 0">
                <div class="text-[11px] text-amber-700 dark:text-amber-300 bg-amber-50/70 dark:bg-amber-950/30 border border-amber-200/70 dark:border-amber-800/50 rounded-lg px-2.5 py-1.5">
                    Belum lengkap: <span class="font-semibold" x-text="({{ $modelVar }}.legal_completeness.missing_items || []).join(', ')"></span>
                </div>
            </template>

            <template x-if="!{{ $modelVar }}.legal_files || {{ $modelVar }}.legal_files.length === 0">
                <div class="text-slate-400 italic text-xs">Belum ada file NIB/NPWP/KTP/Surat Kuasa yang diunggah.</div>
            </template>

            <div class="flex flex-wrap gap-2" x-show="({{ $modelVar }}.legal_files || []).length > 0">
                <template x-for="f in ({{ $modelVar }}.legal_files || [])" :key="f.filename">
                    <a :href="f.download_url"
                       class="inline-flex items-center gap-1.5 px-2.5 py-1.5 rounded-lg bg-black/[0.04] dark:bg-white/10 text-slate-700 dark:text-slate-200 hover:text-[#0284c7] dark:hover:text-[#0A84FF] font-mono text-[11px] border border-black/5 dark:border-white/10">
                        <span class="px-1.5 py-0.5 rounded bg-sky-500/15 text-sky-700 dark:text-sky-300 text-[10px] font-bold"
                              x-text="f.doc_type || 'LEGAL'"></span>
                        <span x-text="f.filename"></span>
                    </a>
                </template>
            </div>
        </div>
    @endif

    @if($canUpload)
        <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08] space-y-3"
             x-data="{ pickedExtraNames: [] }">
            <div>
                <div class="text-[11px] font-semibold uppercase tracking-wider text-slate-600 dark:text-slate-300">
                    Upload Dokumen Legalitas
                </div>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">
                    Pilih beberapa dokumen legal sekaligus (PDF, JPG, PNG &bull; maks. 10MB per berkas).
                </p>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                @foreach($legalInputSlots as $slot)
                    <div class="rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] p-2.5">
                        <label for="crm-{{ $mode }}-{{ $slot['name'] }}" class="block font-semibold text-slate-700 dark:text-slate-200 text-[11px] mb-1">{{ $slot['label'] }}</label>
                        <input id="crm-{{ $mode }}-{{ $slot['name'] }}"
                               type="file"
                               name="{{ $slot['name'] }}"
                               accept=".pdf,.jpg,.jpeg,.png"
                               class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-sky-500/15 file:text-sky-700 dark:file:text-sky-300 cursor-pointer">
                    </div>
                @endforeach
            </div>

            <div class="rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-dashed border-sky-400/60 dark:border-sky-700/60 p-3 space-y-1.5">
                <label for="crm-{{ $mode }}-extra-legal" class="block font-semibold text-slate-700 dark:text-slate-200 text-[11px]">
                    Dokumen Legalitas Tambahan (Multi-File)
                </label>
                <input id="crm-{{ $mode }}-extra-legal"
                       type="file"
                       name="extra_legal_files[]"
                       multiple
                       accept=".pdf,.jpg,.jpeg,.png"
                       @change="pickedExtraNames = Array.from($event.target.files || []).map(f => f.name)"
                       class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-indigo-500/15 file:text-indigo-700 dark:file:text-indigo-300 cursor-pointer">
                <template x-if="pickedExtraNames.length > 0">
                    <div class="flex flex-wrap items-center gap-1 pt-1">
                        <span class="text-[11px] font-semibold text-indigo-600 dark:text-indigo-300"
                              x-text="pickedExtraNames.length + ' file tambahan dipilih:'"></span>
                        <template x-for="(nm, idx) in pickedExtraNames" :key="idx">
                            <span class="px-1.5 py-0.5 rounded bg-indigo-500/12 text-indigo-700 dark:text-indigo-200 font-mono text-[11px]"
                                  x-text="nm"></span>
                        </template>
                    </div>
                </template>
            </div>
        </div>
    @endif
</div>

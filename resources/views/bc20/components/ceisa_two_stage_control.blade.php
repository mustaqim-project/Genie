{{-- Step 5 -> 6 -> 7: Alur Dua Tahap Submit CEISA, Cek Ulang Kesesuaian & Submit Final (BC 2.0 & BC 3.0) --}}
@php
    $docModel = $doc ?? ($bc20 ?? ($bc30 ?? null));
    $docLabel = $docLabel ?? (($docModel && (string) $docModel->jenis_dokumen === '30') ? 'PEB' : 'PIB');
    $verifyRouteName = $verifyRouteName ?? (($docLabel === 'PEB') ? 'bc30.verify-submission' : 'bc20.verify-submission');
    $finalRouteName = $finalRouteName ?? (($docLabel === 'PEB') ? 'bc30.submit-final' : 'bc20.submit-final');
    $ceisaStage = $shipment->ceisa_submitted_stage ?? null;
    $docUpperStatus = strtoupper((string) ($docModel->status ?? 'DRAFT'));
    $hasSubmittedToCeisa = in_array($docUpperStatus, ['SUBMITTED', 'TERKIRIM', 'PROSES', 'PAID', 'BILLING', 'SPPB', 'NPE', 'SPJM', 'GATE_IN', 'GATE_OUT', 'SELESAI'], true);
    $lastResData = is_array($docModel?->last_response) ? $docModel->last_response : [];
    $rawDocPayload = is_array($docModel?->raw_payload) ? $docModel->raw_payload : [];
    $localValuta = $docModel?->kode_valuta ?? ($rawDocPayload['kodeValuta'] ?? 'USD');
    $localAmount = ($docLabel === 'PEB')
        ? ($docModel?->total_nilai ?? ($rawDocPayload['header']['fob'] ?? null))
        : ($docModel?->cif ?? ($docModel?->total_nilai ?? ($rawDocPayload['cif'] ?? null)));
@endphp
@if(isset($shipment) && $docModel)
<div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4">
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-3">
        <div>
            <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="shield-check" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Kontrol Submit CEISA : Cek Ulang Hasil Submit Sebelum {{ $docLabel }} Final</span>
            </h3>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                Pastikan hasil respon CEISA 4.0 (Nopen, Kode Billing, &amp; Valuta) cocok dengan data GENIE sebelum mengirim {{ $docLabel }} Final (<code class="font-mono">isFinal=true</code>).
            </p>
        </div>
        <div class="flex flex-wrap items-center gap-2 text-[11px] font-mono">
            <span class="px-2.5 py-1 rounded-full border {{ $hasSubmittedToCeisa || $ceisaStage ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-white/5 dark:text-slate-400' }}">
                5. Submit CEISA
            </span>
            <span class="text-slate-300 dark:text-slate-600">&rarr;</span>
            <span class="px-2.5 py-1 rounded-full border {{ in_array($ceisaStage, ['VERIFIED', 'FINAL_SUBMITTED'], true) ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300' : ($hasSubmittedToCeisa ? 'bg-amber-50 text-amber-700 border-amber-200 dark:bg-amber-950/40 dark:text-amber-300' : 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-white/5 dark:text-slate-400') }}">
                6. Cek Ulang ({{ in_array($ceisaStage, ['VERIFIED', 'FINAL_SUBMITTED'], true) ? 'SESUAI' : ($hasSubmittedToCeisa ? 'MENUNGGU CEK' : 'PENDING') }})
            </span>
            <span class="text-slate-300 dark:text-slate-600">&rarr;</span>
            <span class="px-2.5 py-1 rounded-full border {{ $ceisaStage === 'FINAL_SUBMITTED' ? 'bg-emerald-50 text-emerald-700 border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-slate-100 text-slate-500 border-slate-200 dark:bg-white/5 dark:text-slate-400' }}">
                7. Submit {{ $docLabel }} Final
            </span>
        </div>
    </div>

    <div class="rounded-xl border border-black/[0.06] dark:border-white/[0.06] bg-slate-50/70 dark:bg-white/[0.02] grid grid-cols-1 md:grid-cols-2 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.06] text-xs">
        <div class="p-3.5 space-y-1.5">
            <div class="font-semibold text-slate-700 dark:text-slate-200">Data Lokal GENIE ({{ $docLabel }})</div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Nomor Aju</span><span class="font-mono font-semibold tabular-nums">{{ $docModel->nomor_aju ?? '-' }}</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Nilai {{ $docLabel === 'PEB' ? 'FOB' : 'CIF' }} / Valuta</span><span class="font-mono font-semibold tabular-nums">{{ $localValuta }} {{ $localAmount !== null ? number_format((float) $localAmount, 2, ',', '.') : '-' }}</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Status Approval Draft</span><span class="font-mono">{{ $shipment->doc_review_status ?? 'DRAFT' }}</span></div>
        </div>
        <div class="p-3.5 space-y-1.5">
            <div class="font-semibold text-slate-700 dark:text-slate-200">Hasil Respon Gateway CEISA 4.0</div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Status Gateway</span><span class="font-mono font-semibold">{{ $docUpperStatus }}</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">No. Daftar / Billing</span><span class="font-mono tabular-nums">{{ $docModel->nomor_daftar ?? '-' }} / {{ $docModel->kode_billing ?? ($lastResData['kodeBilling'] ?? '-') }}</span></div>
            <div class="flex justify-between gap-2"><span class="text-slate-500 dark:text-slate-400">Pesan CEISA</span><span class="truncate max-w-[260px]" title="{{ $docModel->status_description }}">{{ $lastResData['message'] ?? ($docModel->status_description ?: '-') }}</span></div>
        </div>
    </div>

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-1">
        @if($ceisaStage === 'FINAL_SUBMITTED')
            <div class="inline-flex items-center gap-2 text-xs font-semibold text-emerald-700 dark:text-emerald-300">
                <i data-lucide="check-circle-2" class="w-4 h-4"></i>
                <span>{{ $docLabel }} Final (<code class="font-mono">isFinal=true</code>) sudah disubmit &amp; diverifikasi oleh {{ $shipment->ceisa_verified_at?->format('d/m/Y H:i') ?? 'Tim Dok' }}.</span>
            </div>
        @elseif($ceisaStage === 'VERIFIED')
            <div class="text-xs text-emerald-700 dark:text-emerald-300 font-medium">
                &check; Hasil submit CEISA telah diverifikasi sesuai pada {{ $shipment->ceisa_verified_at?->format('d/m/Y H:i') }}. Lanjutkan Submit {{ $docLabel }} Final di sebelah kanan.
            </div>
            @can('ceisa.submit')
            <form action="{{ route($finalRouteName, $docModel->id) }}" method="POST" class="shrink-0">
                @csrf
                <button type="submit" class="btn-apple-filled !h-9 !px-4 text-xs inline-flex items-center gap-1.5 cursor-pointer">
                    <i data-lucide="send" class="w-3.5 h-3.5"></i>
                    <span>Submit {{ $docLabel }} Final ke CEISA (Step 7)</span>
                </button>
            </form>
            @endcan
        @elseif($hasSubmittedToCeisa)
            @canany(['ceisa.submit', 'document.verify'])
            <form action="{{ route($verifyRouteName, $docModel->id) }}" method="POST" class="flex flex-col sm:flex-row sm:items-center gap-2 w-full justify-between">
                @csrf
                <label class="sr-only" for="ceisa_verify_notes_{{ $docModel->id }}">Catatan Verifikasi CEISA</label>
                <input id="ceisa_verify_notes_{{ $docModel->id }}" type="text" name="notes" placeholder="Catatan hasil cek kesesuaian data CEISA vs GENIE (opsional)..."
                       class="flex-1 min-w-0 px-3 py-1.5 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                <button type="submit" class="btn-apple-filled !h-9 !px-4 text-xs inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                    <i data-lucide="check-square" class="w-3.5 h-3.5"></i>
                    <span>Verifikasi Hasil CEISA Sesuai (Step 6)</span>
                </button>
            </form>
            @endcanany
        @else
            <span class="text-xs text-slate-500 dark:text-slate-400">
                Lakukan kirim dokumen ke CEISA (Step 5) terlebih dahulu untuk mengaktifkan Verifikasi Step 6 dan Submit {{ $docLabel }} Final Step 7.
            </span>
        @endif
    </div>
</div>
@endif

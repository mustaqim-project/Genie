<!-- Modal 1: Konfirmasi Submit CEISA 4.0 -->
<div id="modal-submit-ceisa" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Pengajuan Dokumen Pabean CEISA 4.0">
    <div onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Pengajuan Dokumen Pabean CEISA 4.0</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Dokumen akan disubmit ke Host-to-Host Gateway DJBC untuk diterbitkan Kode Billing MPN G3.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" aria-label="Tutup modal submit CEISA" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="space-y-2.5 bg-black/[0.02] dark:bg-white/[0.03] p-4 rounded-xl border border-black/[0.06] dark:border-white/[0.08] text-[11px]">
            <div class="flex justify-between gap-2">
                <span class="text-slate-500 dark:text-slate-400">Tipe Dokumen:</span>
                <span class="font-semibold text-slate-800 dark:text-white">{{ $shipment->type === 'EXPORT' ? 'BC 3.0 (PEB EKSPOR)' : 'BC 2.0 (PIB IMPOR)' }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500 dark:text-slate-400">Nomor B/L:</span>
                <span class="font-mono font-semibold text-slate-800 dark:text-white">{{ $shipment->bl_number }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500 dark:text-slate-400">Total CIF Rupiah:</span>
                <span class="font-mono font-semibold text-slate-800 dark:text-white tabular-nums">Rp {{ number_format($taxes['cif_idr'], 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between gap-2">
                <span class="text-slate-500 dark:text-slate-400">Estimasi Total Billing:</span>
                <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-sm tabular-nums">Rp {{ number_format($taxes['total_billing'], 0, ',', '.') }}</span>
            </div>
            @if($shipment->itemCustomsDocuments->isNotEmpty() && !$shipment->is_all_lartas_documents_complete)
            <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/80 dark:border-amber-800/50 text-amber-900 dark:text-amber-300 text-[11px] flex items-start gap-2">
                <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5"></i>
                <div>
                    <strong>Peringatan Dokumen Lartas:</strong> Masih terdapat dokumen izin lartas yang belum dilengkapi.
                </div>
            </div>
            @endif
            <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.08] text-slate-500 dark:text-slate-400 text-[11px]">
                Setelah submit berhasil, status pengapalan beralih ke <strong>BILLING_ISSUED</strong> dan diteruskan ke antrean <strong>Tim DO</strong>.
            </div>
        </div>

        <form action="{{ route('core.document.submit-ceisa', $shipment->id) }}" method="POST">
            @csrf
            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" class="btn-apple-gray !h-9 px-4 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9 px-5 text-xs">Ya, Submit ke CEISA 4.0</button>
            </div>
        </form>
    </div>
</div>
<script>
if (!window.__genieModalEscBound_submitCeisa) {
    window.__genieModalEscBound_submitCeisa = true;
    document.addEventListener('keydown', function (e) {
        if (e.key !== 'Escape') return;
        var m = document.getElementById('modal-submit-ceisa');
        if (m && !m.classList.contains('hidden')) m.classList.add('hidden');
    });
}
</script>

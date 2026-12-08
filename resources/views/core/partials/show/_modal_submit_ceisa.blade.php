<!-- Modal 1: Konfirmasi Submit CEISA 4.0 -->
<div id="modal-submit-ceisa" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="text-base font-bold text-slate-900 dark:text-white">Pengajuan Dokumen Pabean CEISA 4.0</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Dokumen akan disubmit ke Host-to-Host Gateway DJBC untuk diterbitkan Kode Billing MPN G3.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" class="btn-apple-plain p-1.5 rounded-lg text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <div class="space-y-2.5 bg-black/[0.02] dark:bg-white/[0.03] p-4 rounded-2xl border border-black/[0.06] dark:border-white/[0.06] text-[11px]">
            <div class="flex justify-between">
                <span class="text-slate-500 dark:text-slate-400">Tipe Dokumen:</span>
                <span class="font-semibold text-slate-800 dark:text-white">{{ $shipment->type === 'EXPORT' ? 'BC 3.0 (PEB EKSPOR)' : 'BC 2.0 (PIB IMPOR)' }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500 dark:text-slate-400">Nomor B/L:</span>
                <span class="font-mono font-semibold text-slate-800 dark:text-white">{{ $shipment->bl_number }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500 dark:text-slate-400">Total CIF Rupiah:</span>
                <span class="font-mono font-semibold text-slate-800 dark:text-white tabular-nums">Rp {{ number_format($taxes['cif_idr'], 0, ',', '.') }}</span>
            </div>
            <div class="flex justify-between">
                <span class="text-slate-500 dark:text-slate-400">Estimasi Total Billing:</span>
                <span class="font-mono font-bold text-emerald-600 dark:text-emerald-400 text-sm tabular-nums">Rp {{ number_format($taxes['total_billing'], 0, ',', '.') }}</span>
            </div>
            @if($shipment->itemCustomsDocuments->isNotEmpty() && !$shipment->is_all_lartas_documents_complete)
            <div class="p-3 rounded-xl bg-amber-50 dark:bg-amber-950/30 border border-amber-200/80 text-amber-900 dark:text-amber-300 text-[11px] flex items-start gap-2">
                <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 shrink-0 mt-0.5"></i>
                <div>
                    <strong>Peringatan Dokumen Lartas:</strong> Masih terdapat dokumen izin lartas yang belum dilengkapi.
                </div>
            </div>
            @endif
            <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.06] text-slate-500 dark:text-slate-400 text-[11px]">
                Setelah submit berhasil, status pengapalan akan beralih ke <strong>BILLING_ISSUED</strong> dan tugas diteruskan ke antrean <strong>Tim DO</strong>.
            </div>
        </div>

        <form action="{{ route('core.document.submit-ceisa', $shipment->id) }}" method="POST">
            @csrf
            <div class="flex items-center justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-submit-ceisa').classList.add('hidden')" class="btn-apple-gray px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled px-5 py-2 text-xs">Ya, Submit ke CEISA 4.0</button>
            </div>
        </form>
    </div>
</div>

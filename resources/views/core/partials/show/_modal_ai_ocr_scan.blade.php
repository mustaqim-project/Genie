<!-- Modal 5: Ekstraksi Berkas Packing List -->
<div id="modal-ai-ocr-scan" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-ai-ocr-scan').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-xs space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="text-sm font-bold text-slate-900 dark:text-white">Ekstraksi Berkas Packing List</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Pencocokan pos tarif HS Code dan rincian kemasan otomatis dari berkas dokumen.</p>
            </div>
            <button type="button" onclick="document.getElementById('modal-ai-ocr-scan').classList.add('hidden')" class="btn-apple-plain p-1.5 rounded-lg text-slate-400 hover:text-slate-600">
                <i data-lucide="x" class="w-4 h-4"></i>
            </button>
        </div>

        <form action="{{ route('core.document.detect-hs', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="p-5 rounded-2xl border-2 border-dashed border-black/10 dark:border-white/10 hover:border-[#0284c7] transition-colors bg-black/[0.02] dark:bg-white/[0.02]">
                <label class="block font-semibold text-slate-800 dark:text-white mb-1">Unggah Berkas Packing List (PDF, Excel XLSX/XLS, Gambar, CSV)</label>
                <p class="text-xs text-slate-500 dark:text-slate-400 mb-3">Sistem mengekstrak tabel barang, jumlah kemasan, bobot bruto/netto, dan nilai kargo.</p>
                <input type="file" name="packing_list_file" id="scanner_file_input" accept=".pdf,.xlsx,.xls,.csv,.txt,.jpg,.jpeg,.png"
                       class="text-xs text-slate-600 dark:text-slate-300 w-full file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7] file:text-white hover:file:bg-[#0062CC]">
            </div>

            <div>
                <div class="flex items-center justify-between mb-1">
                    <label class="font-semibold text-slate-800 dark:text-white">Atau Tempel Teks Tabel Barang:</label>
                    <span class="text-[11px] text-slate-400">Format baris teks tabel</span>
                </div>
                <textarea name="raw_text" id="scanner_raw_text" rows="4" placeholder="Contoh:
1. INDUSTRIAL SEWING MACHINE HEAVY DUTY 50 CTN 2500 KGS {{ $shipment->currency }} 12500 (HS: 8452.29.00)
2. SPARE PARTS AND NEEDLES 100 BOX 5300 KGS {{ $shipment->currency }} 12500 (HS: 8452.90.00)" 
                    class="w-full px-3.5 py-2.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-[11px] focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>
            </div>

            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-end gap-2">
                <button type="button" onclick="document.getElementById('modal-ai-ocr-scan').classList.add('hidden')" class="btn-apple-gray px-4 py-2 text-xs">Batal</button>
                <button type="submit" class="btn-apple-filled px-5 py-2 text-xs">Ekstrak &amp; Terapkan ke Manifes Proyek</button>
            </div>
        </form>
    </div>
</div>

@if(!empty($commentAction))
<form action="{{ $commentAction }}" method="POST" class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-[#0284c7]/30 space-y-2.5 text-xs">
    @csrf
    <input type="hidden" name="section_key" :value="modalSection">
    <input type="hidden" name="side" :value="modalSide">
    <input type="hidden" name="shipment_item_id" :value="modalItemId">
    <input type="hidden" name="field_label" :value="modalLabel">
    <input type="hidden" name="checklist_key" :value="modalKey">

    @if($isPortal)
        <div>
            <label for="review-comment-author-{{ $shipment->id }}" class="sr-only">Nama Anda (Opsional)</label>
            <input id="review-comment-author-{{ $shipment->id }}" type="text" name="author_name" placeholder="Nama Anda (Opsional)" class="w-full h-8 px-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
        </div>
    @else
        <label class="inline-flex items-center gap-1.5 text-[11px] text-slate-600 dark:text-slate-300 cursor-pointer">
            <input type="checkbox" name="request_revision" value="1" checked class="rounded text-[#0284c7]">
            <span>Tandai perlu revisi (kunci billing/submit)</span>
        </label>
    @endif
    <div>
        <label for="review-comment-body-{{ $shipment->id }}" class="sr-only">Catatan Review</label>
        <textarea id="review-comment-body-{{ $shipment->id }}" name="comment" rows="3" required placeholder="Tulis koreksi atau catatan review untuk bagian ini..." class="w-full p-2.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-sky-500/30 focus:border-sky-500"></textarea>
    </div>
    <div class="flex items-center justify-end gap-2">
        <button type="button" @click="commentModalOpen = false" class="px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 text-slate-600 dark:text-slate-300 hover:bg-slate-100 dark:hover:bg-white/10 text-[11px] font-semibold cursor-pointer">Batal</button>
        <button type="submit" class="px-3.5 py-1.5 rounded-lg bg-[#0284c7] hover:bg-[#0071E3] text-white text-[11px] font-semibold cursor-pointer">Simpan Catatan</button>
    </div>
</form>
@endif

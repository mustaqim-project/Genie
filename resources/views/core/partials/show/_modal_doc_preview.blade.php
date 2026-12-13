<!-- Inline Document Preview Modal -->
<div id="inline-document-preview-modal"
     x-data="{
         previewModalOpen: false,
         previewTitle: '',
         previewUrl: '',
         previewIsImage: false,
         open(url, title, isImg) {
             this.previewUrl = url || '';
             this.previewTitle = title || '';
             this.previewIsImage = !!isImg;
             this.previewModalOpen = true;
         },
         close() {
             this.previewModalOpen = false;
         }
     }"
     x-on:open-doc-preview.window="open($event.detail.url, $event.detail.title, $event.detail.isImg)"
     @keydown.escape.window="close()"
     x-show="previewModalOpen" 
     x-cloak 
     role="dialog"
     aria-modal="true"
     aria-label="Pratinjau Dokumen"
     class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div @click="close()" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
    <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/15 shadow-2xl sm:max-w-[94vw] lg:max-w-5xl w-full h-[90vh] sm:h-[85vh] flex flex-col overflow-hidden">
        <div class="px-5 py-3.5 bg-black/[0.02] dark:bg-white/[0.04] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div class="flex items-center gap-2 min-w-0">
                <i data-lucide="file-text" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0"></i>
                <span class="font-mono font-bold text-xs text-slate-800 dark:text-white truncate" x-text="previewTitle"></span>
            </div>
            <div class="flex items-center gap-2 shrink-0">
                <a :href="previewUrl" target="_blank" class="btn-apple-gray !h-8 text-xs px-3 inline-flex items-center gap-1" rel="noopener noreferrer">
                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                    <span>Buka Penuh</span>
                </a>
                <button type="button" @click="close()" class="btn-apple-gray !h-8 px-3 text-xs font-semibold cursor-pointer">
                    Tutup
                </button>
            </div>
        </div>
        <div class="flex-1 bg-slate-100 dark:bg-[#111113] overflow-auto flex items-center justify-center p-2">
            <template x-if="previewIsImage && previewUrl">
                <img :src="previewUrl" :alt="previewTitle" class="max-w-full max-h-full rounded-xl shadow-md object-contain">
            </template>
            <template x-if="!previewIsImage && previewUrl">
                <object :data="previewUrl + '#toolbar=1'" type="application/pdf" class="w-full h-full rounded-xl border-0 bg-white dark:bg-[#1C1C1E]">
                    <iframe :src="previewUrl" class="w-full h-full rounded-xl border-0 bg-white dark:bg-[#1C1C1E]"></iframe>
                </object>
            </template>
        </div>
    </div>
</div>

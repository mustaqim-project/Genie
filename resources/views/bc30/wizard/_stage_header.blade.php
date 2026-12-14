<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] space-y-5">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">1. Header Dokumen Pabean (PEB / BC 3.0)</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tentukan pelabuhan muat ekspor, kantor pabean pengawas, jenis ekspor, kategori, dan flag khusus CEISA 4.0.</p>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] text-[11px] font-bold font-mono">TAHAP 1 / 9</span>
    </div>

    <!-- Banner Skema PEB Aktif (Auto-Deteksi OCR — Dapat Diedit Staff) -->
    <div class="rounded-xl border border-sky-200 dark:border-sky-800/60 bg-sky-50/70 dark:bg-sky-950/30 px-3.5 py-2.5 text-[11px] space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold text-sky-900 dark:text-sky-200 inline-flex items-center gap-1.5">
                <i data-lucide="sparkles" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                Skema PEB Aktif (Auto-Deteksi OCR — Dapat Diedit Staff)
            </span>
            <span class="text-[11px] font-medium text-sky-700 dark:text-sky-300" x-show="w.header.detected_schema_label" x-text="w.header.detected_schema_label"></span>
        </div>
        <div class="flex flex-wrap gap-1.5 text-[11px] font-semibold">
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Jenis: ' + ({'1':'1 - Ekspor Biasa','2':'2 - Terikat (KITE/KB)','3':'3 - Re-Ekspor','4':'4 - Komoditas Khusus'}[w.header.kode_jenis_ekspor] || w.header.kode_jenis_ekspor)"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Kategori: ' + ({'1':'1 - Umum','2':'2 - Curah/BK','3':'3 - Migas','4':'4 - Perikanan/Pertanian'}[w.header.kode_kategori_ekspor] || w.header.kode_kategori_ekspor)"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Dagang: ' + ({'1':'1 - Biasa','2':'2 - Barter','3':'3 - Konsinyasi','4':'4 - Maklon','9':'9 - Lainnya'}[w.header.kode_cara_dagang] || w.header.kode_cara_dagang)"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Bayar: ' + ({'1':'1 - Open Account','2':'2 - L/C','3':'3 - Advance T/T','4':'4 - Collection','9':'9 - Lainnya'}[w.header.kode_cara_bayar] || w.header.kode_cara_bayar)"></span>
            <span x-show="w.header.flag_curah === '1'" class="px-2 py-0.5 rounded-md bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Curah (1)</span>
            <span x-show="w.header.flag_migas === '1'" class="px-2 py-0.5 rounded-md bg-rose-100 dark:bg-rose-950/60 text-rose-800 dark:text-rose-300 border border-rose-200 dark:border-rose-800">Migas (1)</span>
            <span x-show="w.header.flag_barkir === 'Y'" class="px-2 py-0.5 rounded-md bg-indigo-100 dark:bg-indigo-950/60 text-indigo-800 dark:text-indigo-300 border border-indigo-200 dark:border-indigo-800">Barang Kiriman (Y)</span>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        <div>
            <label for="bc30_hdr_pelabuhan_muat" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Muat Asal <span class="text-rose-500">*</span>
            </label>
            <input id="bc30_hdr_pelabuhan_muat" type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_muat"
                   @input="w.header.pelabuhan_muat = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: IDTPP"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label for="bc30_hdr_pelabuhan_ekspor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Muat Ekspor (Singgah/Akhir) <span class="text-rose-500">*</span>
            </label>
            <input id="bc30_hdr_pelabuhan_ekspor" type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_ekspor"
                   @input="w.header.pelabuhan_ekspor = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: IDTPP"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label for="bc30_hdr_pelabuhan_bongkar" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Tujuan LN <span class="text-rose-500">*</span>
            </label>
            <input id="bc30_hdr_pelabuhan_bongkar" type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_bongkar"
                   @input="w.header.pelabuhan_bongkar = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: SGSIN, USLAX"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label for="bc30_hdr_kode_kantor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Kantor Pabean Pemuatan <span class="text-rose-500">*</span>
            </label>
            <select id="bc30_hdr_kode_kantor" x-model="w.header.kode_kantor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($kantorList as $code => $name)
                    <option value="{{ $code }}">{{ $code }} - {{ strtoupper($name) }}</option>
                @endforeach
                <template x-if="w.header.kode_kantor && !@js(array_map('strval', array_keys($kantorList))).includes(String(w.header.kode_kantor))">
                    <option :value="w.header.kode_kantor" x-text="w.header.kode_kantor"></option>
                </template>
            </select>
        </div>

        <div>
            <label for="bc30_hdr_jenis_ekspor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Jenis Ekspor <span class="text-rose-500">*</span>
            </label>
            <select id="bc30_hdr_jenis_ekspor" x-model="w.header.kode_jenis_ekspor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['jenis_ekspor'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc30_hdr_kategori_ekspor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Kategori Ekspor <span class="text-rose-500">*</span>
            </label>
            <select id="bc30_hdr_kategori_ekspor" x-model="w.header.kode_kategori_ekspor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['kategori_ekspor'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc30_hdr_cara_dagang" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Cara Dagang <span class="text-rose-500">*</span>
            </label>
            <select id="bc30_hdr_cara_dagang" x-model="w.header.kode_cara_dagang"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['cara_dagang'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc30_hdr_cara_bayar" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Cara Pembayaran <span class="text-rose-500">*</span>
            </label>
            <select id="bc30_hdr_cara_bayar" x-model="w.header.kode_cara_bayar"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['cara_bayar'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>
    </div>

    <!-- Flags Khusus Ekspor CEISA 4.0 -->
    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
        <div>
            <label for="bc30_hdr_flag_curah" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Komoditas Curah</label>
            <select id="bc30_hdr_flag_curah" x-model="w.header.flag_curah" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="2">2 - Non Curah</option>
                <option value="1">1 - Curah (Bulk)</option>
            </select>
        </div>
        <div>
            <label for="bc30_hdr_flag_migas" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Komoditas Migas</label>
            <select id="bc30_hdr_flag_migas" x-model="w.header.flag_migas" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="2">2 - Non Migas</option>
                <option value="1">1 - Minyak &amp; Gas</option>
            </select>
        </div>
        <div>
            <label for="bc30_hdr_flag_barkir" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Barang Kiriman</label>
            <select id="bc30_hdr_flag_barkir" x-model="w.header.flag_barkir" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="T">T - Tidak (Ekspor Reguler)</option>
                <option value="Y">Y - Ya (Barang Kiriman)</option>
            </select>
        </div>
    </div>

    <datalist id="bc30-pelabuhan-list">
        @foreach($refOptions['pelabuhan'] as $code => $label)
            <option value="{{ $code }}">{{ $label }}</option>
        @endforeach
        <template x-for="[code, label] in extraOptions('pelabuhan', @js(array_keys($refOptions['pelabuhan'] ?? [])))" :key="'dl-' + code">
            <option :value="code" x-text="label"></option>
        </template>
    </datalist>
</div>

<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs space-y-5">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">1. Header Dokumen Pabean (PEB / BC 3.0)</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tentukan pelabuhan muat ekspor, kantor pabean pengawas, jenis ekspor, kategori, dan flag khusus CEISA 4.0.</p>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] text-[11px] font-bold font-mono">TAHAP 1 / 9</span>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Muat Asal <span class="text-rose-500">*</span>
            </label>
            <input type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_muat"
                   @input="w.header.pelabuhan_muat = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: IDTPP"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Muat Ekspor (Singgah/Akhir) <span class="text-rose-500">*</span>
            </label>
            <input type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_ekspor"
                   @input="w.header.pelabuhan_ekspor = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: IDTPP"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan Tujuan LN <span class="text-rose-500">*</span>
            </label>
            <input type="text" list="bc30-pelabuhan-list" x-model="w.header.pelabuhan_bongkar"
                   @input="w.header.pelabuhan_bongkar = ($event.target.value || '').toUpperCase().slice(0, 5)"
                   :disabled="isReadOnly"
                   placeholder="Contoh: SGSIN, USLAX"
                   class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase focus:ring-2 focus:ring-[#0284c7]">
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Kantor Pabean Pemuatan <span class="text-rose-500">*</span>
            </label>
            <select x-model="w.header.kode_kantor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($kantorList as $code => $name)
                    <option value="{{ $code }}">{{ $code }} - {{ strtoupper($name) }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Jenis Ekspor <span class="text-rose-500">*</span>
            </label>
            <select x-model="w.header.kode_jenis_ekspor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['jenis_ekspor'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Kategori Ekspor <span class="text-rose-500">*</span>
            </label>
            <select x-model="w.header.kode_kategori_ekspor"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['kategori_ekspor'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Cara Dagang <span class="text-rose-500">*</span>
            </label>
            <select x-model="w.header.kode_cara_dagang"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['cara_dagang'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Cara Pembayaran <span class="text-rose-500">*</span>
            </label>
            <select x-model="w.header.kode_cara_bayar"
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
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Komoditas Curah</label>
            <select x-model="w.header.flag_curah" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="2">2 - Non Curah</option>
                <option value="1">1 - Curah (Bulk)</option>
            </select>
        </div>
        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Komoditas Migas</label>
            <select x-model="w.header.flag_migas" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="2">2 - Non Migas</option>
                <option value="1">1 - Minyak &amp; Gas</option>
            </select>
        </div>
        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Barang Kiriman</label>
            <select x-model="w.header.flag_barkir" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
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

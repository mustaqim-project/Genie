<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] space-y-5">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white">1. Header Dokumen Pabean (PIB / BC 2.0)</h2>
            <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tentukan pelabuhan tujuan, kantor pabean pengawas, jenis PIB, jenis impor, dan cara pembayaran.</p>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] text-[11px] font-bold font-mono">TAHAP 1 / 9</span>
    </div>

    <!-- Banner Skema PIB Aktif (Auto-Deteksi OCR — Dapat Diedit Staff) -->
    <div class="rounded-xl border border-sky-200 dark:border-sky-800/60 bg-sky-50/70 dark:bg-sky-950/30 px-3.5 py-2.5 text-[11px] space-y-1.5">
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="font-bold text-sky-900 dark:text-sky-200 inline-flex items-center gap-1.5">
                <i data-lucide="sparkles" class="w-3.5 h-3.5 text-sky-600 dark:text-sky-400"></i>
                Skema PIB Aktif (Auto-Deteksi OCR — Dapat Diedit Staff)
            </span>
            <span class="text-[11px] font-medium text-sky-700 dark:text-sky-300" x-show="w.header.detected_schema_label" x-text="w.header.detected_schema_label"></span>
        </div>
        <div class="flex flex-wrap gap-1.5 text-[11px] font-semibold">
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'PIB: ' + (w.header.kode_jenis_prosedur === '2' ? '2 - Berkala' : '1 - Biasa')"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Impor: ' + ({'1':'1 - Untuk Dipakai','2':'2 - Sementara','5':'5 - Pelayanan Segera','6':'6 - Vooruitslag','9':'9 - Gabungan'}[w.header.kode_jenis_impor] || w.header.kode_jenis_impor)"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Bayar: ' + ({'1':'1 - Tunai/Biasa','2':'2 - Berkala','3':'3 - Dengan Jaminan','9':'9 - Lainnya'}[w.header.kode_cara_bayar] || w.header.kode_cara_bayar)"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Tutup PU: ' + ({'11':'BC 1.1','12':'BC 1.2','14':'BC 1.4'}[w.pengangkut.kode_tutup_pu || w.header.kode_tutup_pu || '11'] || 'BC 1.1')"></span>
            <span class="px-2 py-0.5 rounded-md bg-white dark:bg-[#2C2C2E] border border-sky-200 dark:border-white/10 text-slate-700 dark:text-slate-200"
                  x-text="'Nilai: ' + (w.transaksi.kode_jenis_nilai || w.header.kode_jenis_nilai || 'NTR')"></span>
            <span x-show="(w.header.flag_vd || 'T') === 'Y'"
                  class="px-2 py-0.5 rounded-md bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-200 dark:border-amber-800">Voluntary Declaration (Y)</span>
        </div>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-2 gap-4 text-xs">
        <div>
            <label for="bc20_hdr_pelabuhan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Pelabuhan <span class="text-rose-500">*</span>
            </label>
            <select id="bc20_hdr_pelabuhan" x-model="w.header.pelabuhan_bongkar"
                    @change="w.pengangkut.pelabuhan_bongkar = w.header.pelabuhan_bongkar"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['pelabuhan'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
                <template x-for="[code, label] in extraOptions('pelabuhan', @js(array_keys($refOptions['pelabuhan'] ?? [])))" :key="'hdr-pod-' + code">
                    <option :value="code" x-text="label"></option>
                </template>
                <template x-if="w.header.pelabuhan_bongkar && !(refOptions.pelabuhan || {})[w.header.pelabuhan_bongkar]">
                    <option :value="w.header.pelabuhan_bongkar" x-text="w.header.pelabuhan_bongkar"></option>
                </template>
            </select>
        </div>

        <div>
            <label for="bc20_hdr_kode_kantor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Kantor Pabean <span class="text-rose-500">*</span>
            </label>
            <select id="bc20_hdr_kode_kantor" x-model="w.header.kode_kantor"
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
            <label for="bc20_hdr_pib_jenis" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                PIB <span class="text-rose-500">*</span>
            </label>
            <select id="bc20_hdr_pib_jenis" x-model="w.header.kode_jenis_prosedur"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['pib_jenis'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc20_hdr_jenis_impor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Jenis Impor <span class="text-rose-500">*</span>
            </label>
            <select id="bc20_hdr_jenis_impor" x-model="w.header.kode_jenis_impor"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['jenis_impor'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc20_hdr_cara_bayar" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Cara Bayar <span class="text-rose-500">*</span>
            </label>
            <select id="bc20_hdr_cara_bayar" x-model="w.header.kode_cara_bayar"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['cara_bayar'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc20_hdr_tutup_pu" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Jenis Dokumen Penutupan (Tutup PU)
            </label>
            <select id="bc20_hdr_tutup_pu" x-model="w.pengangkut.kode_tutup_pu"
                    @change="w.header.kode_tutup_pu = w.pengangkut.kode_tutup_pu"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                <option value="11">11 - BC 1.1 (Manifes Inward Umum)</option>
                <option value="12">12 - BC 1.2 (Pemberitahuan Angkut Terusan)</option>
                <option value="14">14 - BC 1.4 (Barang Tertentu / Kawasan Pabean)</option>
            </select>
        </div>

        <div>
            <label for="bc20_hdr_jenis_nilai" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Jenis Nilai Transaksi (Kolom 16 &amp; 36)
            </label>
            <select id="bc20_hdr_jenis_nilai" x-model="w.transaksi.kode_jenis_nilai"
                    @change="w.header.kode_jenis_nilai = w.transaksi.kode_jenis_nilai"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                @foreach($refOptions['jenis_transaksi'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc20_hdr_flag_vd" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1.5">
                Voluntary Declaration (VD / Royalti / Assist)
            </label>
            <select id="bc20_hdr_flag_vd" x-model="w.header.flag_vd"
                    :disabled="isReadOnly"
                    class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                <option value="T">T - Tidak Ada Nilai Ditambahkan (Non-VD)</option>
                <option value="Y">Y - Ya (Voluntary Declaration)</option>
            </select>
        </div>
    </div>
</div>


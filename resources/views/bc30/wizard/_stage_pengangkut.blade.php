<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4 text-xs">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h3 class="font-bold text-sm text-slate-900 dark:text-white">Sarana Pengangkut, TPS &amp; Jadwal Ekspor</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Informasi moda pengangkutan sesuai referensi resmi CEISA 4.0 DJBC dan jadwal keberangkatan.</p>
        </div>
        <div class="flex items-center gap-2">
            <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting || isReadOnly"
                    class="px-3 py-1.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-40 text-white text-[11px] font-semibold inline-flex items-center gap-1.5 cursor-pointer">
                <i data-lucide="radar" class="w-3.5 h-3.5" :class="{ 'animate-spin': carrierDetecting }"></i>
                <span x-text="carrierDetecting ? 'Mendeteksi...' : 'Deteksi Bendera & Posisi Live'"></span>
            </button>
            <span class="px-2 py-0.5 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] font-bold font-mono text-[11px]">
                TRANSPORT &amp; ROUTING
            </span>
        </div>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div>
            <label for="bc30_png_cara_angkut" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Cara Pengangkutan (CEISA) <span class="text-rose-500">*</span></label>
            <select id="bc30_png_cara_angkut" x-model="w.pengangkut.cara_angkut" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-semibold">
                @foreach($refOptions['cara_angkut'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label for="bc30_png_sarana" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Sarana Pengangkut <span class="text-rose-500">*</span></label>
            <input id="bc30_png_sarana" type="text" x-model="w.pengangkut.nama_sarana_pengangkut" :disabled="isReadOnly" placeholder="Contoh: MV CMA CGM SINGAPORE / GA-820" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
        </div>

        <div>
            <label for="bc30_png_voyage" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor Voyage / Flight</label>
            <input id="bc30_png_voyage" type="text" x-model="w.pengangkut.voyage_no" :disabled="isReadOnly" placeholder="Contoh: 045N" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
        </div>

        <div>
            <div class="flex items-center justify-between mb-1">
                <label for="bc30_png_bendera" class="block font-semibold text-slate-600 dark:text-slate-300">Bendera Sarana Pengangkut</label>
                <button type="button" :disabled="carrierDetecting || isReadOnly" @click="detectCarrierLive()"
                        class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer disabled:opacity-40"
                        x-text="carrierDetecting ? 'Mencari...' : 'Deteksi Auto'"></button>
            </div>
            <input id="bc30_png_bendera" type="text" x-model="w.pengangkut.bendera_sarana_pengangkut"
                   @input="w.pengangkut.bendera_sarana_pengangkut = ($event.target.value || '').toUpperCase().slice(0, 2)"
                   :disabled="isReadOnly" placeholder="ISO 2 Huruf: ID, SG, PA, LR"
                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
        </div>

        <div>
            <label for="bc30_png_tgl_ekspor" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Perkiraan Tanggal Ekspor (ETD) <span class="text-rose-500">*</span></label>
            <input id="bc30_png_tgl_ekspor" type="date" x-model="w.pengangkut.tanggal_ekspor" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
        </div>

        <div x-data="{ manualTps: false, tpsKeys: @js(array_keys($refOptions['tps'] ?? [])) }">
            <div class="flex items-center justify-between mb-1">
                <label for="bc30_png_tps" class="block font-semibold text-slate-600 dark:text-slate-300">Kode Gudang TPS / CY Muat</label>
                <button type="button" :disabled="isReadOnly" @click="manualTps = !manualTps"
                        class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer disabled:opacity-40"
                        x-text="manualTps ? 'Pilih Daftar' : 'Ketik Manual'"></button>
            </div>
            <select id="bc30_png_tps" x-show="!manualTps" :disabled="isReadOnly"
                    :value="w.pengangkut.kode_tps || ''"
                    @change="if ($event.target.value === '__CUSTOM__') { manualTps = true; } else { w.pengangkut.kode_tps = $event.target.value; }"
                    class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                <option value="">-- Pilih Gudang TPS / CY Muat --</option>
                @foreach(($refOptions['tps'] ?? []) as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
                <template x-for="[code, label] in extraOptions('tps', tpsKeys)" :key="'tps30-' + code">
                    <option :value="code" x-text="label"></option>
                </template>
                <template x-if="w.pengangkut.kode_tps && !(refOptions.tps || {})[w.pengangkut.kode_tps]">
                    <option :value="w.pengangkut.kode_tps" x-text="w.pengangkut.kode_tps + ' (Kode Manual)'"></option>
                </template>
                <option value="__CUSTOM__">+ Ketik Kode TPS Lainnya...</option>
            </select>
            <input x-show="manualTps" x-cloak type="text" x-model="w.pengangkut.kode_tps"
                   aria-label="Kode TPS Ekspor Manual"
                   @input="w.pengangkut.kode_tps = ($event.target.value || '').toUpperCase()"
                   :disabled="isReadOnly" placeholder="Contoh: JICT, KOJA, TPK3"
                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
        </div>
    </div>

    <template x-if="carrierRadar">
        <div class="p-3 rounded-xl border text-[11px] space-y-1"
             :class="carrierRadar.is_estimated ? 'bg-amber-50/70 dark:bg-amber-950/25 border-amber-200 dark:border-amber-800/50' : 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-800/50'">
            <div class="flex items-center justify-between gap-2">
                <span class="font-bold text-slate-800 dark:text-white" x-text="carrierRadar.status"></span>
                <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                      :class="carrierRadar.is_estimated ? 'bg-amber-200/80 dark:bg-amber-900/60 text-amber-900 dark:text-amber-200' : 'bg-emerald-200/80 dark:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200'"
                      x-text="carrierRadar.badge"></span>
            </div>
            <div class="text-slate-600 dark:text-slate-300 flex flex-wrap gap-x-4 gap-y-0.5">
                <template x-if="carrierRadar.flag">
                    <span>Bendera: <strong class="font-mono" x-text="carrierRadar.flag + (carrierRadar.flag_name ? ' - ' + carrierRadar.flag_name : '')"></strong></span>
                </template>
                <template x-if="carrierRadar.imo"><span>IMO: <strong class="font-mono" x-text="carrierRadar.imo"></strong></span></template>
                <template x-if="carrierRadar.mmsi"><span>MMSI: <strong class="font-mono" x-text="carrierRadar.mmsi"></strong></span></template>
                <template x-if="carrierRadar.position">
                    <span>Posisi: <span class="font-mono" x-text="carrierRadar.position.lat + ', ' + carrierRadar.position.lon"></span></span>
                </template>
                <span x-text="'ETA/ATA: ' + (carrierRadar.eta_display || '-')"></span>
                <span class="text-[11px] text-slate-500" x-text="'Sumber: ' + (carrierRadar.source || '-')"></span>
            </div>
        </div>
    </template>
</div>

<div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] shadow-xs space-y-4 text-xs">
    <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
        <div>
            <h3 class="font-bold text-sm text-slate-900 dark:text-white">Sarana Pengangkut, TPS &amp; Jadwal Ekspor</h3>
            <p class="text-[11px] text-slate-500 dark:text-slate-400">Informasi moda pengangkutan sesuai referensi resmi CEISA 4.0 DJBC dan jadwal keberangkatan.</p>
        </div>
        <span class="px-2 py-0.5 rounded-lg bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] font-bold font-mono text-[10px]">
            TRANSPORT &amp; ROUTING
        </span>
    </div>

    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Cara Pengangkutan (CEISA) <span class="text-rose-500">*</span></label>
            <select x-model="w.pengangkut.cara_angkut" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-semibold">
                @foreach($refOptions['cara_angkut'] as $code => $label)
                    <option value="{{ $code }}">{{ $label }}</option>
                @endforeach
            </select>
        </div>

        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Sarana Pengangkut <span class="text-rose-500">*</span></label>
            <input type="text" x-model="w.pengangkut.nama_sarana_pengangkut" :disabled="isReadOnly" placeholder="Contoh: MV CMA CGM SINGAPORE / GA-820" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
        </div>

        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor Voyage / Flight</label>
            <input type="text" x-model="w.pengangkut.voyage_no" :disabled="isReadOnly" placeholder="Contoh: 045N" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
        </div>

        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Bendera Sarana Pengangkut</label>
            <input type="text" x-model="w.pengangkut.bendera_sarana_pengangkut"
                   @input="w.pengangkut.bendera_sarana_pengangkut = ($event.target.value || '').toUpperCase().slice(0, 2)"
                   :disabled="isReadOnly" placeholder="ISO 2 Huruf: ID, SG, PA, LR"
                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
        </div>

        <div>
            <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Perkiraan Tanggal Ekspor (ETD) <span class="text-rose-500">*</span></label>
            <input type="date" x-model="w.pengangkut.tanggal_ekspor" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
        </div>

        <div x-data="{ manualTps: false, tpsKeys: @js(array_keys($refOptions['tps'] ?? [])) }">
            <div class="flex items-center justify-between mb-1">
                <label class="block font-semibold text-slate-600 dark:text-slate-300">Kode Gudang TPS / CY Muat</label>
                <button type="button" :disabled="isReadOnly" @click="manualTps = !manualTps"
                        class="text-[10px] font-semibold text-[#0284c7] hover:underline cursor-pointer disabled:opacity-40"
                        x-text="manualTps ? 'Pilih Daftar' : 'Ketik Manual'"></button>
            </div>
            <select x-show="!manualTps" :disabled="isReadOnly"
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
                   @input="w.pengangkut.kode_tps = ($event.target.value || '').toUpperCase()"
                   :disabled="isReadOnly" placeholder="Contoh: JICT, KOJA, TPK3"
                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
        </div>
    </div>
</div>

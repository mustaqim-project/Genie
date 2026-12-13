<div class="space-y-4">
    <div class="flex flex-wrap items-center justify-end gap-2">
        <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting"
                class="px-3.5 py-2 rounded-xl bg-emerald-600 hover:bg-emerald-700 disabled:opacity-50 text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="radar" class="w-3.5 h-3.5" :class="{ 'animate-spin': carrierDetecting }"></i>
            <span x-text="carrierDetecting ? 'Mendeteksi AIS/ADS-B...' : 'Deteksi Bendera & ETA Live (Open API)'"></span>
        </button>
        <button type="button" @click="smartSyncBc11()"
                class="px-3.5 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white text-xs font-semibold inline-flex items-center gap-1.5 cursor-pointer">
            <i data-lucide="wand-2" class="w-3.5 h-3.5"></i>
            <span>Smart Sync dengan BC 1.1</span>
        </button>
    </div>

    <div class="grid grid-cols-1 md:grid-cols-3 gap-4 text-xs">
        <!-- Card 1: BC 1.1 -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/10 font-bold text-slate-800 dark:text-white">BC 1.1</span>

            <div>
                <label for="bc20_png_tutup_pu" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Kode Tutup PU</label>
                <select id="bc20_png_tutup_pu" x-model="w.pengangkut.kode_tutup_pu" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="11">11 - BC 1.1</option>
                    <option value="12">12 - BC 1.2</option>
                    <option value="14">14 - BC 1.4</option>
                </select>
            </div>
            <div>
                <label for="bc20_png_nomor_bc11" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor BC 1.1</label>
                <input id="bc20_png_nomor_bc11" type="text" x-model="w.pengangkut.nomor_bc11" placeholder="Nomor BC 1.1" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
            </div>
            <div>
                <label for="bc20_png_tgl_bc11" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Tutup PU</label>
                <input id="bc20_png_tgl_bc11" type="date" x-model="w.pengangkut.tanggal_bc11" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
            </div>
            <div class="grid grid-cols-3 gap-2">
                <div>
                    <label for="bc20_png_pos_bc11" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor Pos</label>
                    <input id="bc20_png_pos_bc11" type="text" x-model="w.pengangkut.pos_bc11" placeholder="0001" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
                <div>
                    <label for="bc20_png_subpos_bc11" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Subpos</label>
                    <input id="bc20_png_subpos_bc11" type="text" x-model="w.pengangkut.subpos_bc11" placeholder="0000" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
                <div>
                    <label for="bc20_png_subsubpos_bc11" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Subsubpos</label>
                    <input id="bc20_png_subsubpos_bc11" type="text" x-model="w.pengangkut.subsubpos_bc11" placeholder="0000" class="w-full px-2.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
            </div>
        </div>

        <!-- Card 2: Pengangkutan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/10 font-bold text-slate-800 dark:text-white">Pengangkutan</span>

            <div>
                <label for="bc20_png_cara_angkut" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Cara Pengangkutan <span class="text-rose-500">*</span></label>
                <select id="bc20_png_cara_angkut" x-model="w.pengangkut.cara_angkut" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="1">1 - LAUT</option>
                    <option value="2">2 - KERETA API</option>
                    <option value="3">3 - DARAT</option>
                    <option value="4">4 - UDARA</option>
                    <option value="5">5 - POS</option>
                    <option value="9">9 - LAINNYA</option>
                </select>
            </div>
            <div>
                <label for="bc20_png_sarana" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama Sarana Pengangkut <span class="text-rose-500">*</span></label>
                <input id="bc20_png_sarana" type="text" x-model="w.pengangkut.nama_sarana_pengangkut" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
            <div>
                <label for="bc20_png_voyage" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor Voy/Flight/No. Pol <span class="text-rose-500">*</span></label>
                <input id="bc20_png_voyage" type="text" x-model="w.pengangkut.nomor_voyage" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
            </div>
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="bc20_png_bendera" class="block font-semibold text-slate-600 dark:text-slate-300">Bendera <span class="text-rose-500">*</span></label>
                    <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting"
                            class="text-[11px] font-semibold text-emerald-600 dark:text-emerald-400 hover:underline cursor-pointer disabled:opacity-40"
                            x-text="carrierDetecting ? 'Mencari...' : 'Deteksi Auto'"></button>
                </div>
                <select id="bc20_png_bendera" x-model="w.pengangkut.bendera_kapal" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="">-- Pilih Bendera Kapal --</option>
                    @foreach($refOptions['negara'] as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('negara', @js(array_keys($refOptions['negara'] ?? [])))" :key="'flag-' + code">
                        <option :value="code" x-text="label"></option>
                    </template>
                    <template x-if="w.pengangkut.bendera_kapal && !(refOptions.negara || {})[w.pengangkut.bendera_kapal]">
                        <option :value="w.pengangkut.bendera_kapal" x-text="w.pengangkut.bendera_kapal"></option>
                    </template>
                </select>
            </div>
            <div>
                <div class="flex items-center justify-between mb-1">
                    <label for="bc20_png_tgl_tiba" class="block font-semibold text-slate-600 dark:text-slate-300">Perkiraan Tanggal Tiba</label>
                    <button type="button" @click="detectCarrierLive()" :disabled="carrierDetecting"
                            class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer disabled:opacity-40"
                            x-text="carrierDetecting ? 'Mencari...' : 'Sync ETA Live'"></button>
                </div>
                <input id="bc20_png_tgl_tiba" type="date" x-ref="tanggalTibaInput" x-model="w.pengangkut.tanggal_tiba" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
            </div>

            <!-- Live AIS / Radar Telemetry Card -->
            <template x-if="carrierRadar">
                <div class="p-3 rounded-xl border text-[11px] space-y-1.5"
                     :class="carrierRadar.is_estimated ? 'bg-amber-50/70 dark:bg-amber-950/25 border-amber-200 dark:border-amber-800/50' : 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200 dark:border-emerald-800/50'">
                    <div class="flex items-center justify-between gap-2">
                        <span class="font-bold text-slate-800 dark:text-white" x-text="carrierRadar.status"></span>
                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold"
                              :class="carrierRadar.is_estimated ? 'bg-amber-200/80 dark:bg-amber-900/60 text-amber-900 dark:text-amber-200' : 'bg-emerald-200/80 dark:bg-emerald-900/60 text-emerald-900 dark:text-emerald-200'"
                              x-text="carrierRadar.badge"></span>
                    </div>
                    <div class="text-slate-600 dark:text-slate-300 space-y-0.5">
                        <template x-if="carrierRadar.flag">
                            <div>Bendera: <strong class="font-mono" x-text="carrierRadar.flag + (carrierRadar.flag_name ? ' - ' + carrierRadar.flag_name : '')"></strong>
                                <template x-if="carrierRadar.imo"><span class="ml-1.5 font-mono text-[11px] text-slate-500" x-text="'IMO ' + carrierRadar.imo"></span></template>
                                <template x-if="carrierRadar.mmsi"><span class="ml-1.5 font-mono text-[11px] text-slate-500" x-text="'MMSI ' + carrierRadar.mmsi"></span></template>
                            </div>
                        </template>
                        <template x-if="carrierRadar.position">
                            <div>Posisi: <span class="font-mono" x-text="carrierRadar.position.lat + ', ' + carrierRadar.position.lon"></span>
                                <span x-show="carrierRadar.position.location_label" x-text="' • ' + carrierRadar.position.location_label"></span>
                            </div>
                        </template>
                        <div>
                            <span x-show="carrierRadar.nav_status_label" x-text="carrierRadar.nav_status_label + ' • '"></span>
                            <span x-show="carrierRadar.position?.speed_knots !== null && carrierRadar.position?.speed_knots !== undefined" x-text="carrierRadar.position.speed_knots + ' Knots • '"></span>
                            <span x-text="'ETA/ATA: ' + (carrierRadar.eta_display || '-')"></span>
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400" x-text="'Sumber: ' + (carrierRadar.source || '-')"></div>
                        <template x-if="carrierRadar.arrival_date_ymd || carrierRadar.eta_date_ymd || carrierRadar.actual_arrival_date_ymd">
                            <div class="pt-1.5 flex flex-wrap items-center gap-1.5"
                                 x-data="{ get primaryDate() { return carrierRadar.arrival_date_ymd || carrierRadar.eta_date_ymd || carrierRadar.actual_arrival_date_ymd; } }">
                                <button type="button"
                                        :disabled="isReadOnly"
                                        @click="applyCarrierEta(primaryDate, carrierRadar.is_arrived ? 'ATA Sandar API' : 'ETA Live API')"
                                        :class="w.pengangkut.tanggal_tiba === primaryDate
                                            ? 'bg-emerald-600 text-white border-emerald-600'
                                            : 'bg-white dark:bg-[#2C2C2E] text-emerald-700 dark:text-emerald-300 border-emerald-300 dark:border-emerald-700 hover:bg-emerald-100/70 dark:hover:bg-emerald-900/40'"
                                        class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer disabled:opacity-40 transition-colors"
                                        x-text="w.pengangkut.tanggal_tiba === primaryDate
                                            ? ('Terpasang: ' + formatYmdToId(primaryDate))
                                            : ((carrierRadar.is_arrived && carrierRadar.actual_arrival_date_ymd ? 'Pakai ATA API (' : 'Pakai ETA API (') + formatYmdToId(primaryDate) + ')')">
                                </button>
                                <template x-if="carrierRadar.actual_arrival_date_ymd && carrierRadar.eta_date_ymd && carrierRadar.actual_arrival_date_ymd !== carrierRadar.eta_date_ymd">
                                    <button type="button"
                                            :disabled="isReadOnly"
                                            @click="applyCarrierEta(carrierRadar.eta_date_ymd, 'ETA AIS')"
                                            :class="w.pengangkut.tanggal_tiba === carrierRadar.eta_date_ymd
                                                ? 'bg-[#0284c7] text-white border-[#0284c7]'
                                                : 'bg-white dark:bg-[#2C2C2E] text-[#0284c7] dark:text-sky-300 border-sky-300 dark:border-sky-700 hover:bg-sky-50 dark:hover:bg-sky-900/30'"
                                            class="px-2.5 py-1 rounded-lg border text-[11px] font-semibold inline-flex items-center gap-1 cursor-pointer disabled:opacity-40 transition-colors"
                                            x-text="w.pengangkut.tanggal_tiba === carrierRadar.eta_date_ymd
                                                ? ('Terpasang ETA AIS: ' + formatYmdToId(carrierRadar.eta_date_ymd))
                                                : ('Pakai ETA AIS (' + formatYmdToId(carrierRadar.eta_date_ymd) + ')')">
                                    </button>
                                </template>
                            </div>
                        </template>
                    </div>
                </div>
            </template>
        </div>

        <!-- Card 3: Pelabuhan & Tempat Penimbunan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] space-y-3">
            <span class="inline-block px-2.5 py-1 rounded-lg bg-slate-100 dark:bg-white/10 font-bold text-slate-800 dark:text-white">Pelabuhan & Tempat Penimbunan</span>

            <div>
                <label for="bc20_png_pol" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Pelabuhan Muat <span class="text-rose-500">*</span></label>
                <select id="bc20_png_pol" x-model="w.pengangkut.pelabuhan_muat" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="">-- Pilih Pelabuhan Muat --</option>
                    @foreach($refOptions['pelabuhan'] as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('pelabuhan', @js(array_keys($refOptions['pelabuhan'] ?? [])))" :key="'pol-' + code">
                        <option :value="code" x-text="label"></option>
                    </template>
                    <template x-if="w.pengangkut.pelabuhan_muat && !(refOptions.pelabuhan || {})[w.pengangkut.pelabuhan_muat]">
                        <option :value="w.pengangkut.pelabuhan_muat" x-text="w.pengangkut.pelabuhan_muat"></option>
                    </template>
                </select>
            </div>
            <div>
                <label for="bc20_png_pot" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Pelabuhan Transit</label>
                <select id="bc20_png_pot" x-model="w.pengangkut.pelabuhan_transit" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="">-- Tanpa Transit --</option>
                    @foreach($refOptions['pelabuhan'] as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('pelabuhan', @js(array_keys($refOptions['pelabuhan'] ?? [])))" :key="'pot-' + code">
                        <option :value="code" x-text="label"></option>
                    </template>
                    <template x-if="w.pengangkut.pelabuhan_transit && !(refOptions.pelabuhan || {})[w.pengangkut.pelabuhan_transit]">
                        <option :value="w.pengangkut.pelabuhan_transit" x-text="w.pengangkut.pelabuhan_transit"></option>
                    </template>
                </select>
            </div>
            <div>
                <label for="bc20_png_pod" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Pelabuhan Tujuan <span class="text-rose-500">*</span></label>
                <select id="bc20_png_pod" x-model="w.pengangkut.pelabuhan_bongkar" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    @foreach($refOptions['pelabuhan'] as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('pelabuhan', @js(array_keys($refOptions['pelabuhan'] ?? [])))" :key="'pod-' + code">
                        <option :value="code" x-text="label"></option>
                    </template>
                    <template x-if="w.pengangkut.pelabuhan_bongkar && !(refOptions.pelabuhan || {})[w.pengangkut.pelabuhan_bongkar]">
                        <option :value="w.pengangkut.pelabuhan_bongkar" x-text="w.pengangkut.pelabuhan_bongkar"></option>
                    </template>
                </select>
            </div>
            <div x-data="{ manualTps: false, tpsKeys: @js(array_keys($refOptions['tps'] ?? [])) }">
                <div class="flex items-center justify-between mb-1">
                    <label for="bc20_png_tps" class="block font-semibold text-slate-600 dark:text-slate-300">Tempat Penimbunan (TPS)</label>
                    <button type="button" @click="manualTps = !manualTps"
                            class="text-[11px] font-semibold text-[#0284c7] hover:underline cursor-pointer"
                            x-text="manualTps ? 'Pilih Daftar' : 'Ketik Manual'"></button>
                </div>
                <select id="bc20_png_tps" x-show="!manualTps"
                        :value="w.pengangkut.kode_tps || ''"
                        @change="if ($event.target.value === '__CUSTOM__') { manualTps = true; } else { w.pengangkut.kode_tps = $event.target.value; }"
                        class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="">-- Pilih Gudang TPS / Terminal --</option>
                    @foreach(($refOptions['tps'] ?? []) as $code => $label)
                        <option value="{{ $code }}">{{ $label }}</option>
                    @endforeach
                    <template x-for="[code, label] in extraOptions('tps', tpsKeys)" :key="'tps20-' + code">
                        <option :value="code" x-text="label"></option>
                    </template>
                    <template x-if="w.pengangkut.kode_tps && !(refOptions.tps || {})[w.pengangkut.kode_tps]">
                        <option :value="w.pengangkut.kode_tps" x-text="w.pengangkut.kode_tps + ' (Kode Manual)'"></option>
                    </template>
                    <option value="__CUSTOM__">+ Ketik Kode TPS Lainnya...</option>
                </select>
                <input x-show="manualTps" x-cloak type="text" x-model="w.pengangkut.kode_tps"
                       aria-label="Kode TPS Manual"
                       @input="w.pengangkut.kode_tps = ($event.target.value || '').toUpperCase()"
                       placeholder="Ketik kode TPS (cth: TPS1 / JICT / NPCT1)"
                       class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
            </div>
            <div>
                <label for="bc20_noa_file" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Notice of Arrival (NOA)</label>
                <div class="flex items-center gap-2 p-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E]">
                    <input id="bc20_noa_file" type="file" accept=".pdf,.png,.jpg,.jpeg" @change="handleWizardDocUpload($event, 'noa')" class="text-[11px] w-full text-slate-600 dark:text-slate-300">
                    <button type="button" x-show="w.pengangkut.noa_document_id" @click="previewByDocId(w.pengangkut.noa_document_id)"
                            class="px-2 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] font-semibold text-[11px] shrink-0 cursor-pointer">
                        Preview NOA
                    </button>
                </div>
                <span class="text-[11px] text-slate-500 dark:text-slate-400">Ukuran file maksimum: 10MB</span>
            </div>
        </div>
    </div>
</div>


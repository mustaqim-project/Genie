<div class="space-y-4 text-xs">
    <div class="grid grid-cols-1 lg:grid-cols-2 gap-4">
        <!-- Left Card: Multi-Row Kemasan -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
                <div class="flex items-center gap-2">
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Kemasan Ekspor</h3>
                    <span class="px-2 py-0.5 rounded-md bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-mono font-bold text-[11px]" x-text="'TOTAL: ' + totalHeaderKemasan()"></span>
                </div>
                <button type="button" @click="addKemasanRow()" :disabled="isReadOnly"
                        class="px-3 py-1.5 rounded-xl border border-[#0284c7]/30 text-[#0284c7] hover:bg-[#0284c7]/10 font-semibold inline-flex items-center gap-1 cursor-pointer disabled:opacity-50">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Tambah Kemasan</span>
                </button>
            </div>

            <div class="table-responsive rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-3 py-2 w-10 text-center">Seri</th>
                            <th class="px-3 py-2 w-24">Jumlah</th>
                            <th class="px-3 py-2">Jenis</th>
                            <th class="px-3 py-2">Merek</th>
                            <th class="px-3 py-2 text-center w-14">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        <template x-for="(k, kIdx) in w.kemasan.rows" :key="kIdx">
                            <tr>
                                <td class="px-3 py-2 text-center font-mono font-bold text-slate-700 dark:text-slate-200 tabular-nums" x-text="kIdx + 1"></td>
                                <td class="px-3 py-2">
                                    <input type="number" step="any" min="1" x-model.number="k.jumlah" :disabled="isReadOnly" aria-label="Jumlah Kemasan" class="w-20 px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono tabular-nums">
                                </td>
                                <td class="px-3 py-2">
                                    <select x-model="k.jenis" :disabled="isReadOnly" aria-label="Jenis Kemasan" class="w-full px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                                        @foreach(($refOptions['kemasan'] ?? ['PK' => 'PK - PACKAGE', 'BG' => 'BG - BAG', 'CT' => 'CT - CARTON', 'PX' => 'PX - PALLET', 'DR' => 'DR - DRUM', 'CS' => 'CS - CASE', 'RO' => 'RO - ROLL']) as $code => $label)
                                            <option value="{{ $code }}">{{ $label }}</option>
                                        @endforeach
                                        <template x-for="[code, label] in extraOptions('kemasan', @js(array_keys($refOptions['kemasan'] ?? [])))" :key="'k30-' + kIdx + '-' + code">
                                            <option :value="code" x-text="label"></option>
                                        </template>
                                        <template x-if="k.jenis && !(refOptions.kemasan || {})[k.jenis]">
                                            <option :value="k.jenis" x-text="k.jenis"></option>
                                        </template>
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <input type="text" x-model="k.merk" :disabled="isReadOnly" aria-label="Merek Kemasan" class="w-full px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase">
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeKemasanRow(kIdx)" x-show="!isReadOnly && w.kemasan.rows.length > 1" title="Hapus" aria-label="Hapus Kemasan" class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="grid grid-cols-2 gap-3 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                <div>
                    <label for="bc30_kms_bruto" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Berat Kotor (Bruto KG) <span class="text-rose-500">*</span></label>
                    <input id="bc30_kms_bruto" type="number" step="any" x-model.number="w.kemasan.bruto" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                </div>
                <div>
                    <label for="bc30_kms_netto" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Berat Bersih (Netto KG) <span class="text-rose-500">*</span></label>
                    <input id="bc30_kms_netto" type="number" step="any" x-model.number="w.kemasan.netto" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                </div>
            </div>
            <div x-show="Number(w.kemasan.bruto || 0) > 0 && Number(w.kemasan.netto || 0) > Number(w.kemasan.bruto || 0)" x-cloak
                 class="p-2.5 rounded-xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800/60 text-rose-700 dark:text-rose-300 text-[11px] font-semibold">
                Peringatan: Berat Kotor (Bruto) harus lebih besar atau sama dengan Berat Bersih (Netto).
            </div>
        </div>

        <!-- Right Card: Multi-Row Peti Kemas (Mendukung 0 kontainer untuk LCL/Udara) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
                <div class="flex items-center gap-2">
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Peti Kemas (Kontainer FCL)</h3>
                    <span class="px-2 py-0.5 rounded-md bg-[#0284c7]/10 text-[#0284c7] font-mono font-bold text-[11px] tabular-nums" x-text="'TOTAL: ' + w.kemasan.kontainer_rows.length"></span>
                </div>
                <button type="button" @click="addKontainerRow()" :disabled="isReadOnly"
                        class="px-3 py-1.5 rounded-xl border border-[#0284c7]/30 text-[#0284c7] hover:bg-[#0284c7]/10 font-semibold inline-flex items-center gap-1 cursor-pointer disabled:opacity-50">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Tambah Kontainer</span>
                </button>
            </div>

            <div class="table-responsive rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                <table class="w-full text-xs text-left">
                    <thead class="bg-slate-50 dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="px-3 py-2 w-10 text-center">Seri</th>
                            <th class="px-3 py-2">Nomor Kontainer</th>
                            <th class="px-3 py-2 w-24">Ukuran</th>
                            <th class="px-3 py-2 w-24">Jenis</th>
                            <th class="px-3 py-2 text-center w-14">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                        <template x-for="(c, cIdx) in w.kemasan.kontainer_rows" :key="cIdx">
                            <tr>
                                <td class="px-3 py-2 text-center font-mono font-bold text-slate-700 dark:text-slate-200 tabular-nums" x-text="cIdx + 1"></td>
                                <td class="px-3 py-2">
                                    <input type="text" x-model="c.nomor"
                                           aria-label="Nomor Kontainer Ekspor"
                                           @input="c.nomor = ($event.target.value || '').toUpperCase().replace(/\s+/g, '')"
                                           :disabled="isReadOnly" placeholder="MSKU1234567"
                                           class="w-full min-w-[120px] px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
                                    <div x-show="c.nomor && !isValidContainerNumber(c.nomor)" class="text-[11px] text-amber-600 dark:text-amber-400 mt-0.5 font-medium">
                                        Format ISO 6346: 4 huruf + 7 angka
                                    </div>
                                </td>
                                <td class="px-3 py-2">
                                    <select x-model="c.ukuran" :disabled="isReadOnly" aria-label="Ukuran Kontainer Ekspor" class="w-full px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                                        <option value="20">20 Feet</option>
                                        <option value="40">40 Feet</option>
                                        <option value="45">45 Feet</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2">
                                    <select x-model="c.jenis" :disabled="isReadOnly" aria-label="Jenis Kontainer Ekspor" class="w-full px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                                        <option value="8">8 - FCL</option>
                                        <option value="7">7 - LCL</option>
                                        <option value="4">4 - Empty</option>
                                    </select>
                                </td>
                                <td class="px-3 py-2 text-center">
                                    <button type="button" @click="removeKontainerRow(cIdx)" x-show="!isReadOnly" title="Hapus" aria-label="Hapus Kontainer" class="p-1.5 rounded-lg text-rose-600 hover:bg-rose-50 dark:hover:bg-rose-950/30 cursor-pointer">
                                        <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                    </button>
                                </td>
                            </tr>
                        </template>
                        <template x-if="!w.kemasan.kontainer_rows || w.kemasan.kontainer_rows.length === 0">
                            <tr>
                                <td colspan="5" class="px-3 py-4 text-center text-slate-400 text-[11px]">
                                    Mode Non-Kontainer (LCL / Udara). Klik "Tambah Kontainer" jika pengiriman menggunakan peti kemas FCL.
                                </td>
                            </tr>
                        </template>
                    </tbody>
                </table>
            </div>

            <div class="p-2.5 rounded-xl bg-slate-50 dark:bg-white/[0.03] border border-black/[0.05] dark:border-white/[0.06] flex items-center justify-between text-[11px] font-mono">
                <span class="text-slate-500">Rekap Ukuran Kontainer PKB:</span>
                <span class="font-bold text-slate-800 dark:text-white" x-text="countContainersBySize('20') + 'x 20ft  |  ' + countContainersBySize('40') + 'x 40ft/45ft'"></span>
            </div>
        </div>
    </div>

    <!-- Card 3: Kesiapan Barang Ekspor (PKB - Mandatory CEISA 4.0 BC 3.0) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
            <div>
                <h3 class="font-bold text-sm text-slate-900 dark:text-white">Kesiapan Barang Ekspor (PKB)</h3>
                <p class="text-[11px] text-slate-500 dark:text-slate-400">Informasi tempat stuffing/pemeriksaan fisik dan PIC lapangan sesuai array wajib <code>kesiapanBarang</code> CEISA 4.0.</p>
            </div>
            <span class="px-2 py-0.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 font-bold font-mono text-[11px]">
                MANDATORY PKB
            </span>
        </div>

        <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
            <div>
                <label for="bc30_pkb_jenis_gudang" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Jenis Gudang / Tempat Periksa</label>
                <select id="bc30_pkb_jenis_gudang" x-model="w.kesiapan.kode_jenis_gudang" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="1">1 - Gudang Eksportir / Kawasan</option>
                    <option value="2">2 - Gudang Pabrik / Stuffing Dalam</option>
                    <option value="3">3 - Tempat Penimbunan Sementara (TPS)</option>
                    <option value="4">4 - Konsolidasi Ekspor</option>
                </select>
            </div>
            <div>
                <label for="bc30_pkb_pic" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Nama PIC Lapangan <span class="text-rose-500">*</span></label>
                <input id="bc30_pkb_pic" type="text" x-model="w.kesiapan.pic_pembuat" :disabled="isReadOnly" placeholder="Nama penanggung jawab stuffing" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
            <div>
                <label for="bc30_pkb_telepon" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">No. Telepon / HP PIC <span class="text-rose-500">*</span></label>
                <input id="bc30_pkb_telepon" type="text" x-model="w.kesiapan.telepon_pembuat" :disabled="isReadOnly" placeholder="0812xxxxxxxx" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
            </div>
            <div>
                <label for="bc30_pkb_lokasi" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Lokasi Siap Periksa <span class="text-rose-500">*</span></label>
                <input id="bc30_pkb_lokasi" type="text" x-model="w.kesiapan.lokasi_siap_periksa" :disabled="isReadOnly" placeholder="Contoh: JICT CY / GUDANG CIKARANG" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
            </div>
            <div>
                <label for="bc30_pkb_tanggal" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Tanggal Kesiapan (PKB) <span class="text-rose-500">*</span></label>
                <input id="bc30_pkb_tanggal" type="date" x-model="w.kesiapan.tanggal_periksa" :disabled="isReadOnly" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
            </div>
            <div>
                <label for="bc30_pkb_alamat" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Alamat Lengkap Kesiapan Barang</label>
                <input id="bc30_pkb_alamat" type="text" x-model="w.kesiapan.alamat_kesiapan" :disabled="isReadOnly" placeholder="Alamat gudang stuffing/pemeriksaan" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
            </div>
        </div>
    </div>
</div>

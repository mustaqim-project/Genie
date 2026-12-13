        <!-- ============================================== -->
        <!-- TAB 2: ITEM BARANG & POS TARIF (HS CODE)       -->
        <!-- ============================================== -->
        <div x-show="activeTab === 'items'" class="p-5 sm:p-6 space-y-6">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-black/[0.06] dark:border-white/[0.06] pb-3">
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Daftar Item Kargo &amp; Pos Tarif (HS Code)</h3>
                    <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Klasifikasi pos tarif 8 digit, tarif Bea Masuk, PPN Impor, dan PPh Pasal 22.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2">
                    @can('document.create')
                    <form action="{{ route('core.document.import-packing-list-excel', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="inline-flex items-center gap-1.5 bg-slate-50 dark:bg-white/[0.04] border border-black/[0.08] dark:border-white/10 rounded-xl px-2.5 py-1">
                        @csrf
                        <label for="items_excel_file" class="sr-only">Pilih file Excel Packing List</label>
                        <input id="items_excel_file" type="file" name="excel_file" accept=".xlsx,.xls,.csv" required aria-label="Pilih file Excel Packing List" class="text-[11px] w-44 text-slate-600 dark:text-slate-300">
                        <button type="submit" class="btn-apple-tinted text-[11px] px-2.5 py-1 inline-flex items-center gap-1 cursor-pointer">
                            <i data-lucide="file-spreadsheet" class="w-3.5 h-3.5"></i>
                            <span>Import PL Excel &amp; Cek HS</span>
                        </button>
                    </form>
                    @endcan
                    <button type="button" onclick="openLazyShowModal('ai-ocr-scan', 'modal-ai-ocr-scan')"
                            class="btn-apple-gray text-xs px-3.5 py-2 inline-flex items-center gap-1.5">
                        <i data-lucide="scan-text" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                        <span>Ekstraksi Packing List</span>
                    </button>
                    @can('document.create')
                    <button type="button" onclick="openLazyShowModal('add-item', 'modal-add-item')"
                            class="btn-apple-filled text-xs px-3.5 py-2 inline-flex items-center gap-1.5">
                        <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                        <span>Tambah Item Manual</span>
                    </button>
                    @endcan
                </div>
            </div>

            <!-- Tabel Item Barang -->
            <div class="table-responsive border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-x-auto">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.08]">
                        <tr>
                            <th class="p-3.5 w-10">No</th>
                            <th class="p-3.5">Pos Tarif (HS)</th>
                            <th class="p-3.5">Uraian Komoditas</th>
                            <th class="p-3.5 text-right">Kemasan</th>
                            <th class="p-3.5 text-right">Berat (Kg)</th>
                            <th class="p-3.5 text-right">Nilai CIF ({{ $shipment->currency }})</th>
                            <th class="p-3.5 text-center">Tarif Pabean</th>
                            <th class="p-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                        @forelse($shipment->items as $idx => $it)
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="p-3.5 text-slate-400 dark:text-slate-500 font-mono">{{ $idx + 1 }}</td>
                                <td class="p-3.5 font-mono font-bold text-[#0284c7] whitespace-nowrap">
                                    {{ $it->kode_hs }}
                                    @if($it->has_lartas)
                                        <span class="inline-flex items-center gap-1 text-[11px] font-sans font-semibold text-amber-600 dark:text-amber-400 mt-0.5"><i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i> Wajib Lartas</span>
                                    @endif
                                </td>
                                <td class="p-3.5 font-medium text-slate-800 dark:text-white">
                                    {{ $it->uraian_barang }}
                                </td>
                                <td class="p-3.5 text-right font-mono text-slate-700 dark:text-slate-300 tabular-nums">
                                    {{ number_format($it->jumlah_kemasan) }} {{ $it->jenis_kemasan }}
                                </td>
                                <td class="p-3.5 text-right font-mono text-slate-700 dark:text-slate-300 tabular-nums">
                                    {{ number_format($it->berat_netto, 2) }}
                                </td>
                                <td class="p-3.5 text-right font-mono font-bold text-slate-900 dark:text-white tabular-nums">
                                    {{ number_format($it->nilai_fob, 2) }}
                                </td>
                                <td class="p-3.5 text-center text-[11px] text-slate-600 dark:text-slate-400 font-mono tabular-nums">
                                    BM: {{ $it->tarif_bm_persen }}% <span class="text-black/20 dark:text-white/20 mx-1">/</span> PPN: {{ $it->tarif_ppn_persen }}% <span class="text-black/20 dark:text-white/20 mx-1">/</span> PPh: {{ $it->tarif_pph_persen }}%
                                </td>
                                <td class="p-3.5 text-right whitespace-nowrap space-x-1">
                                    <button type="button" 
                                            onclick="openEditItemModal({{ json_encode($it) }})"
                                            class="btn-apple-gray text-[11px] px-2.5 py-1">
                                        Koreksi
                                    </button>
                                    @can('document.create')
                                    <form action="{{ route('core.document.items.destroy', [$shipment->id, $it->id]) }}" method="POST" class="inline" onsubmit="return confirmSweetAlert(event, 'Hapus item ini?')">
                                        @csrf
                                        @method('DELETE')
                                        <button type="submit" class="btn-apple-danger text-[11px] px-2.5 py-1">
                                            Hapus
                                        </button>
                                    </form>
                                    @endcan
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="8" class="p-8 text-center text-slate-400 dark:text-slate-500 text-xs">
                                    Belum ada item barang tercatat. Silakan unggah berkas Packing List atau gunakan tombol Tambah Item Manual.
                                </td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>

            <!-- Ringkasan Perhitungan Pungutan Pabean -->
            <div class="rounded-2xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
                <div class="px-4 py-3 border-b border-black/[0.06] dark:border-white/[0.08] font-bold text-slate-900 dark:text-white text-xs flex items-center justify-between">
                    <span class="tabular-nums">Estimasi Pungutan Impor Pabean (Kurs NDBM: Rp {{ number_format($taxes['kurs'], 0, ',', '.') }})</span>
                    <span class="text-slate-500 dark:text-slate-400 font-mono text-[11px]">Perhitungan Otomatis</span>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Nilai CIF Rupiah:</span>
                        <strong class="font-mono text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($taxes['cif_idr'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="p-3.5 border-l border-black/[0.06] dark:border-white/[0.08] sm:border-l-0">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Bea Masuk (BM):</span>
                        <strong class="font-mono text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($taxes['bea_masuk'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">PPN Impor (11%):</span>
                        <strong class="font-mono text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($taxes['ppn'], 0, ',', '.') }}</strong>
                    </div>
                    <div class="p-3.5 border-l border-black/[0.06] dark:border-white/[0.08] sm:border-l-0">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">PPh Pasal 22 (2.5%):</span>
                        <strong class="font-mono text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($taxes['pph'], 0, ',', '.') }}</strong>
                    </div>
                </div>
                <div class="px-4 py-3 border-t border-black/[0.06] dark:border-white/[0.08] flex justify-between items-center">
                    <span class="font-semibold text-slate-700 dark:text-slate-300 text-xs">Total Estimasi Billing MPN G3:</span>
                    <span class="font-mono font-bold text-base text-emerald-600 dark:text-emerald-400 tabular-nums">Rp {{ number_format($taxes['total_billing'], 0, ',', '.') }}</span>
                </div>
            </div>
        </div>

        <!-- ============================================== -->
        <!-- TAB 1: ARSIP BERKAS PROYEK & LAMPIRAN          -->
        <!-- ============================================== -->
        @php
            $tabIsExport = ($shipment->type === 'EXPORT' || $shipment->ceisaDocument?->jenis_dokumen === '30');
            $tabBcLabel = $tabIsExport ? 'BC 3.0 (PEB)' : 'BC 2.0 (PIB)';
            $tabBcEditUrl = $shipment->ceisaDocument
                ? ($tabIsExport ? route('bc30.edit', $shipment->ceisaDocument->id) : route('bc20.edit', $shipment->ceisaDocument->id))
                : ($tabIsExport ? route('bc30.create', ['shipment_id' => $shipment->id]) : route('bc20.create', ['shipment_id' => $shipment->id]));
            $attachedDocsCount = $shipment->documents->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->count();
        @endphp
        <div x-show="activeTab === 'docs'" class="p-5 sm:p-6 space-y-6">
            <div>
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 border-b border-black/[0.06] dark:border-white/[0.06] pb-3 mb-4">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Arsip Berkas Pengapalan</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Unggah berkas Invoice, Packing List, dan Bill of Lading klien sebagai arsip proyek. Approval &amp; pengajuan pabean dilakukan di modul {{ $tabBcLabel }}.</p>
                    </div>
                    <span class="text-xs font-mono font-semibold text-slate-500 dark:text-slate-400 tabular-nums shrink-0">
                        {{ $attachedDocsCount }} / {{ $shipment->documents->count() }} Berkas Terlampir
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-2 lg:grid-cols-3 gap-4">
                    @foreach($shipment->documents as $doc)
                        @php
                            $docHasFile = !empty($doc->file_path) || in_array($doc->status, ['UPLOADED', 'VERIFIED'], true);
                            $docStatusLabel = $doc->status === 'REJECTED' ? 'Perlu Revisi' : ($docHasFile ? 'Terlampir' : 'Belum Diunggah');
                        @endphp
                        <div class="p-4 rounded-2xl border transition-colors flex flex-col justify-between
                            @if($doc->status === 'REJECTED') bg-rose-500/[0.04] dark:bg-rose-950/20 border-rose-500/25 dark:border-rose-800/40
                            @elseif($docHasFile) bg-emerald-500/[0.04] dark:bg-emerald-950/15 border-emerald-500/25 dark:border-emerald-800/40
                            @else bg-black/[0.015] dark:bg-white/[0.03] border-black/[0.06] dark:border-white/[0.08] @endif">
                            
                            <div>
                                <div class="flex items-center justify-between mb-2">
                                    <span class="font-mono font-bold text-xs text-slate-800 dark:text-white">
                                        {{ $doc->jenis_dokumen }}
                                    </span>
                                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold
                                        @if($doc->status === 'REJECTED') bg-rose-500/12 text-rose-700 dark:text-rose-300
                                        @elseif($docHasFile) bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                                        @else bg-black/[0.06] dark:bg-white/10 text-slate-600 dark:text-slate-400 @endif">
                                        <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                                        <span>{{ $docStatusLabel }}</span>
                                    </span>
                                </div>

                                <div class="text-xs text-slate-700 dark:text-slate-300 font-medium mb-1.5 leading-snug">
                                    {{ $doc->title_label }}
                                </div>

                                <div class="text-[11px] text-slate-400 dark:text-slate-500 mb-3 truncate flex items-center gap-1.5">
                                    @if($doc->nama_file)
                                        <i data-lucide="file" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                        <span class="truncate">{{ $doc->nama_file }}</span>
                                        @if($doc->file_size_kb) <span class="tabular-nums">({{ $doc->file_size_kb }} KB)</span> @endif
                                    @else
                                        <span class="italic text-slate-400">Belum ada berkas terlampir</span>
                                    @endif
                                </div>
                            </div>

                            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] space-y-2">
                                @can('document.create')
                                <form action="{{ route('core.document.upload-document', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="flex items-center gap-2">
                                    @csrf
                                    <input type="hidden" name="document_type" value="{{ $doc->jenis_dokumen }}">
                                    <label for="doc_file_{{ $doc->id }}" class="sr-only">Unggah berkas {{ $doc->title_label }}</label>
                                    <input id="doc_file_{{ $doc->id }}" type="file" name="document_file" required aria-label="Unggah berkas {{ $doc->title_label }}" class="text-[11px] text-slate-500 dark:text-slate-400 w-full file:mr-2 file:py-1 file:px-2.5 file:rounded-lg file:border-0 file:text-[11px] file:font-semibold file:bg-black/5 dark:file:bg-white/10 file:text-slate-700 dark:file:text-slate-200 hover:file:bg-black/10">
                                    <button type="submit" class="btn-apple-filled px-2.5 py-1 text-[11px] shrink-0">
                                        Upload
                                    </button>
                                </form>
                                @endcan

                                <div class="flex items-center justify-between pt-1">
                                    @if($doc->file_path)
                                        @php
                                            $docExt = strtolower(pathinfo((string) ($doc->nama_file ?? $doc->file_path), PATHINFO_EXTENSION));
                                            $isImgDoc = in_array($docExt, ['png', 'jpg', 'jpeg', 'webp', 'gif'], true);
                                        @endphp
                                        <div class="flex items-center gap-3">
                                            <button type="button"
                                                    @click="openDocPreview('{{ route('core.document.preview-doc', [$shipment->id, $doc->id]) }}', '{{ addslashes($doc->nama_file ?? $doc->jenis_dokumen) }}', {{ $isImgDoc ? 'true' : 'false' }})"
                                                    class="text-[11px] text-[#0284c7] hover:underline font-semibold inline-flex items-center gap-1 cursor-pointer">
                                                <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                                <span>Preview</span>
                                            </button>
                                            <a href="{{ route('core.document.download-doc', [$shipment->id, $doc->id]) }}" target="_blank"
                                               class="text-[11px] text-slate-600 dark:text-slate-300 hover:underline font-semibold inline-flex items-center gap-1" rel="noopener noreferrer">
                                                <i data-lucide="download" class="w-3 h-3"></i>
                                                <span>Unduh</span>
                                            </a>
                                        </div>
                                    @else
                                        <span class="text-[11px] text-slate-400">Belum diunggah</span>
                                    @endif
                                </div>
                            </div>
                        </div>
                    @endforeach
                </div>
            </div>

            <!-- Seksi 2: Dokumen Perizinan Lartas Tambahan -->
            <div class="pt-4 border-t border-black/[0.06] dark:border-white/[0.06]">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 mb-4">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Dokumen Perizinan Khusus &amp; Lartas (Bila Ada)</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Surat Persetujuan Impor (PI Kemendag), Laporan Surveyor (LS), Sertifikat SNI, atau dokumen karantina. Pengelolaan lengkap per seri barang tersedia di {{ $tabBcLabel }}.</p>
                    </div>
                    <div class="flex items-center gap-2 shrink-0">
                        @canany(['document.edit', 'document.edit_after_ceisa'])
                        <a href="{{ $tabBcEditUrl }}"
                           class="btn-apple-tinted px-3 py-1.5 text-xs inline-flex items-center gap-1.5">
                            <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                            <span>Kelola di {{ $tabBcLabel }}</span>
                        </a>
                        @endcanany
                        @canany(['document.create', 'document.edit'])
                        <button type="button" onclick="openLazyShowModal('add-item-customs-doc', 'modal-add-item-customs-doc')"
                                class="btn-apple-filled px-3 py-1.5 text-xs inline-flex items-center gap-1.5">
                            <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                            <span>Tambah Dokumen Lartas</span>
                        </button>
                        @endcanany
                    </div>
                </div>

                @if($shipment->itemCustomsDocuments->isNotEmpty())
                    <div class="table-responsive border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-x-auto">
                        <table class="w-full text-left text-xs">
                            <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal border-b border-black/[0.06] dark:border-white/[0.08]">
                                <tr>
                                    <th class="p-3.5">Kode &amp; Nama Dokumen</th>
                                    <th class="p-3.5">Item Kargo Terkait</th>
                                    <th class="p-3.5">Instansi Penerbit</th>
                                    <th class="p-3.5">No. &amp; Tanggal Dokumen</th>
                                    <th class="p-3.5">Status</th>
                                    <th class="p-3.5 text-right">Aksi</th>
                                </tr>
                            </thead>
                            <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                                @foreach($shipment->itemCustomsDocuments as $customDoc)
                                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                        <td class="p-3.5 font-medium text-slate-800 dark:text-white">
                                            <span class="font-mono font-bold text-[#0284c7]">[{{ $customDoc->kode_dokumen }}]</span> {{ $customDoc->nama_dokumen }}
                                        </td>
                                        <td class="p-3.5 text-slate-600 dark:text-slate-300">
                                            <span class="font-mono text-[#0284c7] font-semibold">{{ $customDoc->item->kode_hs ?? '-' }}</span> <span class="text-slate-300 dark:text-slate-600">/</span> {{ Str::limit($customDoc->item->uraian_barang ?? 'Seluruh Barang', 35) }}
                                        </td>
                                        <td class="p-3.5 text-slate-500 dark:text-slate-400">
                                            {{ $customDoc->instansi_penerbit ?? '-' }}
                                        </td>
                                        <td class="p-3.5 font-mono text-slate-800 dark:text-slate-200">
                                            {{ $customDoc->nomor_dokumen ?? 'Belum ada nomor' }}
                                            @if($customDoc->tanggal_dokumen)
                                                <div class="text-[11px] text-slate-400 dark:text-slate-500 font-sans tabular-nums">{{ $customDoc->tanggal_dokumen->format('d/m/Y') }}</div>
                                            @endif
                                        </td>
                                        <td class="p-3.5">
                                            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono
                                                @if($customDoc->status === 'VERIFIED') bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80
                                                @elseif($customDoc->status === 'UPLOADED') bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20
                                                @else bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80 @endif">
                                                {{ $customDoc->status }}
                                            </span>
                                        </td>
                                        <td class="p-3.5 text-right">
                                            @canany(['document.create', 'document.edit'])
                                            <button type="button" 
                                                    onclick="openFulfillDocModal({{ json_encode($customDoc) }}, '{{ addslashes($customDoc->item->uraian_barang ?? '') }}', '{{ $customDoc->item->kode_hs ?? '' }}')"
                                                    class="btn-apple-gray text-[11px] px-2.5 py-1">
                                                Lengkapi
                                            </button>
                                            @endcanany
                                        </td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @else
                    <div class="p-6 rounded-2xl bg-black/[0.02] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.06] text-slate-500 dark:text-slate-400 text-xs text-center">
                        Tidak ada persyaratan izin lartas khusus yang terdeteksi untuk pengapalan ini.
                    </div>
                @endif
            </div>

            {{-- Step 11: Pantau Proses & Upload Dokumen Tambahan / Respon NPD ke CEISA --}}
            <div class="pt-6 border-t border-black/[0.06] dark:border-white/[0.06] space-y-3">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                            <i data-lucide="file-plus-2" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF]"></i>
                            <span>Pantau Proses &amp; Upload Dokumen Tambahan / NPD ke CEISA</span>
                        </h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">
                            Unggah dokumen susulan (NPD, Dokumen Tambahan, COO/SKA, atau Revisi) ke arsip pengapalan dan CEISA 4.0.
                        </p>
                    </div>
                    @php
                        $drafterMonitorStep = $shipment->stepLogs?->firstWhere('step_code', 'DRAFTER_11_MONITOR_DOCS');
                    @endphp
                    @if($drafterMonitorStep)
                        <span class="px-2.5 py-1 rounded-full text-[11px] font-mono tabular-nums font-semibold bg-sky-500/12 text-[#0284c7] dark:text-[#0A84FF] shrink-0">
                            KPI Step 11: {{ $drafterMonitorStep->status }} ({{ $drafterMonitorStep->duration_minutes !== null ? $drafterMonitorStep->duration_minutes . 'm' : 'Aktif' }})
                        </span>
                    @endif
                </div>

                @canany(['document.create', 'document.edit'])
                <form action="{{ route('core.document.upload-ceisa-supporting', $shipment->id) }}" method="POST" enctype="multipart/form-data"
                      class="rounded-2xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] p-4 space-y-3">
                    @csrf
                    <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                        <div>
                            <label for="ceisa_sup_jenis" class="block font-semibold mb-1 text-slate-700 dark:text-slate-300">Jenis Dokumen Tambahan *</label>
                            <select id="ceisa_sup_jenis" name="jenis_dokumen" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                                <option value="NPD (Nota Permintaan Data)">NPD (Nota Permintaan Data / Jalur Kuning-Merah)</option>
                                <option value="DOKUMEN_TAMBAHAN">Dokumen Tambahan / Susulan Pabean</option>
                                <option value="COO_SKA">Certificate of Origin (COO / SKA / Form D/E)</option>
                                <option value="PACKING_LIST_REVISI">Revisi Packing List</option>
                                <option value="INVOICE_REVISI">Revisi Commercial Invoice</option>
                                <option value="LAINNYA">Lainnya</option>
                            </select>
                        </div>
                        <div>
                            <label for="ceisa_sup_seri" class="block font-semibold mb-1 text-slate-700 dark:text-slate-300">Seri Dokumen CEISA</label>
                            <input id="ceisa_sup_seri" type="number" step="any" name="seri_dokumen" min="1" value="1"
                                   class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs font-mono tabular-nums">
                        </div>
                        <div>
                            <label for="ceisa_sup_file" class="block font-semibold mb-1 text-slate-700 dark:text-slate-300">File Dokumen (PDF / Gambar) *</label>
                            <input id="ceisa_sup_file" type="file" name="document_file" accept=".pdf,.jpg,.jpeg,.png" required class="w-full text-xs text-slate-600 dark:text-slate-300">
                        </div>
                    </div>
                    <div class="grid grid-cols-1 md:grid-cols-2 gap-3 text-xs items-center">
                        <div>
                            <input type="text" name="notes" aria-label="Catatan untuk CEISA atau Tim Dok" placeholder="Catatan untuk CEISA / Tim Dok (mis. Respon NPD Bea Cukai tgl...)"
                                   class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                        </div>
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <label class="inline-flex items-center gap-2 text-xs text-slate-700 dark:text-slate-300 cursor-pointer">
                                <input type="checkbox" name="push_to_ceisa" value="1" {{ $shipment->ceisaDocument && !config('ceisa.api.read_only', true) ? 'checked' : '' }}
                                       class="rounded border-slate-300 text-[#0284c7] focus:ring-[#0284c7]">
                                <span>Push otomatis ke CEISA 4.0 (<code class="font-mono">/file/dokumen</code>)</span>
                            </label>
                            <button type="submit" class="btn-apple-filled !h-9 !px-4 text-xs cursor-pointer">
                                Upload Dokumen Tambahan
                            </button>
                        </div>
                    </div>
                </form>
                @endcanany
            </div>
        </div>

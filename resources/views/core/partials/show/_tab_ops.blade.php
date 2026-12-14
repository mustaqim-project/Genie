        <!-- ============================================== -->
        <!-- TAB 3: DO PELAYARAN & LAPANGAN (TRAFFIC)       -->
        <!-- ============================================== -->
        <div x-show="activeTab === 'ops'" class="divide-y divide-black/[0.06] dark:divide-white/[0.08]">
            {{-- Seksi 1: Penebusan Delivery Order (DO) Pelayaran --}}
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Penebusan Delivery Order (DO) Pelayaran</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Pengurusan pembayaran biaya pelayaran (THC, Ocean Freight, Cleaning) dan surat rilis DO.</p>
                    </div>
                    <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold font-mono shrink-0 self-start sm:self-center
                        @if($shipment->nomor_do) bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                        @else bg-amber-500/12 text-amber-700 dark:text-amber-300 @endif">
                        <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                        <span>{{ $shipment->nomor_do ? 'DO RILIS' : 'PROSES PENEBUSAN' }}</span>
                    </span>
                </div>

                <div class="grid grid-cols-1 md:grid-cols-3 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] text-xs overflow-hidden">
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Pelayaran Vendor:</span>
                        <strong class="text-slate-800 dark:text-white text-xs font-semibold">{{ $shipment->shippingVendor?->name ?? '-' }}</strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Nomor B/L:</span>
                        <strong class="font-mono text-slate-800 dark:text-white text-xs">{{ $shipment->bl_number ?? '-' }}</strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Batas Waktu Free Time:</span>
                        <strong class="text-slate-800 dark:text-white text-xs font-semibold tabular-nums">
                            {{ $shipment->free_time_expired_at ? $shipment->free_time_expired_at->format('d/m/Y') : ($shipment->free_time_days . ' Hari setelah kedatangan') }}
                        </strong>
                    </div>
                </div>

                <div class="flex flex-wrap items-center gap-2.5">
                    @canany(['do.process', 'do.release', 'do.manage'])
                    <form action="{{ route('core.do.send-email', $shipment->id) }}" method="POST"
                          onsubmit="return confirmSweetAlert(event, 'Kirim email permohonan invoice DO otomatis ke vendor pelayaran?');">
                        @csrf
                        <button type="submit" 
                                class="btn-apple-filled !min-h-[38px] !px-4 !text-xs inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                            <i data-lucide="mail" aria-hidden="true" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Kirim Permohonan Tagihan DO</span>
                        </button>
                    </form>
                    @endcanany

                    <a href="{{ route('pdf.do-request', $shipment->id) }}" target="_blank"
                       class="btn-apple-gray !min-h-[38px] !px-3.5 !text-xs inline-flex items-center gap-1.5 whitespace-nowrap" rel="noopener noreferrer">
                        <i data-lucide="printer" aria-hidden="true" class="w-3.5 h-3.5 text-slate-500 dark:text-slate-400 shrink-0"></i>
                        <span>Cetak Surat Permohonan DO</span>
                    </a>
                </div>
            </div>

            {{-- Seksi 2: Traffic Pelabuhan & Pengeluaran Barang --}}
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Traffic Pelabuhan &amp; Pengeluaran Barang</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Status respon penjaluran kepabeanan, SPPB/NPE, gate out kontainer, dan tanda terima POD.</p>
                    </div>
                    @if($shipment->customs_channel)
                        <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-xs font-semibold uppercase font-mono shrink-0 self-start sm:self-center
                            @if($shipment->customs_channel === 'HIJAU') bg-emerald-500/12 text-emerald-700 dark:text-emerald-300
                            @elseif($shipment->customs_channel === 'KUNING') bg-amber-500/12 text-amber-700 dark:text-amber-300
                            @else bg-rose-500/12 text-rose-700 dark:text-rose-300 @endif">
                            <span class="w-1.5 h-1.5 rounded-full bg-current opacity-75"></span>
                            <span>Jalur {{ $shipment->customs_channel }}</span>
                        </span>
                    @endif
                </div>

                <div class="grid grid-cols-1 md:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08] rounded-xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] text-xs overflow-hidden">
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Status SPPB / NPE:</span>
                        <strong class="font-mono text-slate-800 dark:text-white">
                            {{ $shipment->ceisaDocument?->nomor_sppb_npe ?? 'Belum terbit' }}
                        </strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Nomor Peti Kemas:</span>
                        <strong class="font-mono text-slate-800 dark:text-white">{{ $shipment->nomor_kontainer ?? '-' }}</strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Status Gate Out:</span>
                        <strong class="text-slate-800 dark:text-white font-medium">
                            {{ in_array($shipment->status, ['GATE_OUT', 'TRAFFIC_GATE_OUT', 'DELIVERED_POD', 'COMPLETED']) ? 'Sudah Keluar Pelabuhan' : 'Menunggu Pengeluaran' }}
                        </strong>
                    </div>
                    <div class="p-3.5">
                        <span class="text-slate-500 dark:text-slate-400 text-[11px] block">Surat Jalan (POD):</span>
                        <strong class="text-slate-800 dark:text-white font-medium tabular-nums">
                            {{ $shipment->pod_signed_at ? 'Diterima: ' . $shipment->pod_signed_at->format('d/m/Y') : 'Belum Ditandatangani' }}
                        </strong>
                    </div>
                </div>

                @can('traffic.view')
                <div class="flex items-center gap-2">
                    <a href="{{ route('core.traffic.index') }}" 
                       class="btn-apple-filled !h-9 px-4 text-xs inline-flex items-center gap-1.5">
                        <span>Buka Cockpit Tim Traffic</span>
                        <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
                @endcan
            </div>

            {{-- Seksi 3: Respon Pabean (SPJM / SPPB / NPD / DNP / NHI) & Penggantian Segel --}}
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Respon Bea Cukai (SPJM / SPPB / NPD / DNP / NHI) &amp; Segel Kontainer</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Catat status penjaluran, nomor SPJM/SPPB, dokumen NPD/DNP/SLIM, dan nomor segel baru setelah pemeriksaan.</p>
                    </div>
                    <div class="flex flex-wrap gap-1.5">
                        @foreach($shipment->customs_responses as $rKey => $rActive)
                            <span class="px-2 py-0.5 rounded-full text-[11px] font-bold uppercase {{ $rActive ? 'bg-rose-500/12 text-rose-600 dark:text-rose-400' : 'bg-black/[0.04] dark:bg-white/[0.06] text-slate-500 dark:text-slate-400' }}">
                                {{ strtoupper($rKey) }} {{ $rActive ? '✓' : '' }}
                            </span>
                        @endforeach
                    </div>
                </div>

                @canany(['traffic.process', 'traffic.manage'])
                <form action="{{ route('core.traffic.customs-responses', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div>
                            <label for="ops_customs_channel" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jalur Pabean</label>
                            <select id="ops_customs_channel" name="customs_channel" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                                <option value="">-- Pilih Jalur --</option>
                                <option value="HIJAU" {{ $shipment->customs_channel === 'HIJAU' ? 'selected' : '' }}>HIJAU (SPPB Langsung)</option>
                                <option value="KUNING" {{ $shipment->customs_channel === 'KUNING' ? 'selected' : '' }}>KUNING (NPD / DNP)</option>
                                <option value="MERAH" {{ $shipment->customs_channel === 'MERAH' ? 'selected' : '' }}>MERAH (SPJM Periksa Fisik)</option>
                            </select>
                        </div>
                        <div>
                            <label for="ops_spjm_ticket" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tiket &amp; Tgl SPJM</label>
                            <div class="flex gap-1.5">
                                <input id="ops_spjm_ticket" type="text" name="spjm_ticket" value="{{ $shipment->spjm_ticket }}" placeholder="Tiket SPJM" class="w-1/2 px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                                <input type="date" name="spjm_received_at" aria-label="Tanggal SPJM diterima" value="{{ $shipment->spjm_received_at?->format('Y-m-d') }}" class="w-1/2 px-2 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                            </div>
                        </div>
                        <div>
                            <label for="ops_inspection_date" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jadwal Behandle</label>
                            <input id="ops_inspection_date" type="date" name="inspection_scheduled_at" value="{{ $shipment->inspection_scheduled_at?->format('Y-m-d') }}" class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                        </div>
                        <div>
                            <label for="ops_tps_location" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Lokasi Behandle / TPS</label>
                            <input id="ops_tps_location" type="text" name="tps_location" value="{{ $shipment->tps_location }}" placeholder="TPS Koja / JICT" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div>
                            <label for="ops_old_seal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Segel Lama (Sebelum Bongkar)</label>
                            <input id="ops_old_seal" type="text" name="old_seal_number" value="{{ $shipment->old_seal_number }}" placeholder="EMCU-019283" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="ops_new_seal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Segel Baru (Setelah Diperiksa)</label>
                            <input id="ops_new_seal" type="text" name="new_seal_number" value="{{ $shipment->new_seal_number }}" placeholder="BC-SEAL-8821" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="ops_trucking_vendor" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Vendor Trucking / Pengiriman Truk</label>
                            <input id="ops_trucking_vendor" type="text" name="trucking_vendor_name" list="ops_trucking_vendor_list" value="{{ $shipment->trucking_vendor_name }}" placeholder="Pilih atau ketik vendor truk" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                            <datalist id="ops_trucking_vendor_list">
                                @foreach(collect($shippingVendors ?? [])->where('vendor_type', 'TRUCKING') as $tv)
                                    <option value="{{ $tv->name }}">{{ $tv->fleet_types ?? '' }}</option>
                                @endforeach
                            </datalist>
                        </div>
                        <div>
                            <label for="ops_resp_doc_type" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Upload PDF Respon (SPJM/NPD/DNP)</label>
                            <div class="flex gap-1.5">
                                <select id="ops_resp_doc_type" name="response_doc_type" class="w-24 px-2 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                                    <option value="SPJM">SPJM</option>
                                    <option value="SPPB">SPPB</option>
                                    <option value="NPD">NPD</option>
                                    <option value="DNP">DNP</option>
                                    <option value="NHI">NHI</option>
                                    <option value="SLIM">SLIM</option>
                                    <option value="BERITA_ACARA">BA</option>
                                </select>
                                <input type="file" name="response_doc_file" aria-label="Berkas PDF respon bea cukai" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:bg-black/5 dark:file:bg-white/10">
                            </div>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center justify-between gap-3 pt-1">
                        <div class="flex flex-wrap items-center gap-4 text-slate-700 dark:text-slate-300">
                            <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                <input type="checkbox" name="spjm_received" value="1" {{ $shipment->spjm_received ? 'checked' : '' }}>
                                <span>SPJM</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                <input type="checkbox" name="sppb_received" value="1" {{ $shipment->sppb_received ? 'checked' : '' }}>
                                <span>SPPB</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                <input type="checkbox" name="npd_received" value="1" {{ $shipment->npd_received ? 'checked' : '' }}>
                                <span>NPD</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                <input type="checkbox" name="dnp_received" value="1" {{ $shipment->dnp_received ? 'checked' : '' }}>
                                <span>DNP</span>
                            </label>
                            <label class="inline-flex items-center gap-1.5 font-semibold cursor-pointer">
                                <input type="checkbox" name="nhi_received" value="1" {{ $shipment->nhi_received ? 'checked' : '' }}>
                                <span>NHI</span>
                            </label>
                        </div>
                        <button type="submit" class="btn-apple-filled !h-9 px-4 text-xs">Simpan Respon &amp; Segel</button>
                    </div>
                </form>
                @endcanany
            </div>

            {{-- Seksi 4: Dokumentasi Foto Pemeriksaan Fisik (SPJM) / Stuffing (Ekspor) & Segel Kembali --}}
            @php
                $isExportShip = $shipment->jenis_layanan === 'EKSPORT_BC30';
                $photoStages = $isExportShip ? \App\Models\InspectionPhoto::EXPORT_STAGES : \App\Models\InspectionPhoto::IMPORT_STAGES;
            @endphp
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">
                            {{ $isExportShip ? 'Dokumentasi Foto Stuffing & Segel Ekspor' : 'Dokumentasi Foto Pembongkaran, Pengecekan Fisik (SPJM) & Segel Kembali' }}
                        </h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Unggah bukti foto lapangan per tahapan hingga kontainer disegel kembali dan siap Gate Out.</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold tabular-nums bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF] shrink-0 self-start sm:self-center">
                        {{ $shipment->inspectionPhotos->count() }} Foto Tersimpan
                    </span>
                </div>

                @canany(['traffic.behandle', 'traffic.process', 'traffic.manage'])
                <form action="{{ route('core.traffic.inspection-photos.store', $shipment->id) }}" method="POST" enctype="multipart/form-data" class="p-4 rounded-xl bg-black/[0.015] dark:bg-white/[0.02] border border-black/[0.06] dark:border-white/[0.08] space-y-3 text-xs">
                    @csrf
                    <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-4 gap-3">
                        <div>
                            <label for="ops_photo_stage" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tahap Dokumentasi</label>
                            <select id="ops_photo_stage" name="stage" required class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                                @foreach($photoStages as $stKey => $stLabel)
                                    <option value="{{ $stKey }}">{{ $stLabel }}</option>
                                @endforeach
                            </select>
                        </div>
                        <div>
                            <label for="ops_photo_old_seal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. Segel Lama</label>
                            <input id="ops_photo_old_seal" type="text" name="old_seal_number" value="{{ $shipment->old_seal_number }}" class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="ops_photo_new_seal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. Segel Baru (Jika Segel Kembali)</label>
                            <input id="ops_photo_new_seal" type="text" name="seal_number" value="{{ $shipment->new_seal_number }}" placeholder="BC-SEAL-XXXX" class="w-full px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white font-mono">
                        </div>
                        <div>
                            <label for="ops_photo_files" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Foto (Bisa Multi-Foto)</label>
                            <input id="ops_photo_files" type="file" name="photos[]" multiple required accept=".jpg,.jpeg,.png,.webp,.pdf" class="w-full text-[11px] text-slate-600 dark:text-slate-300 file:mr-2 file:py-1.5 file:px-2.5 file:rounded-lg file:border-0 file:bg-[#0284c7]/10 file:text-[#0284c7]">
                        </div>
                    </div>
                    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2">
                        <input type="text" name="caption" aria-label="Catatan lapangan pemeriksaan" placeholder="Catatan lapangan: kondisi segel, petugas pemeriksa, temuan fisik..." class="flex-1 px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-black dark:text-white">
                        <button type="submit" class="btn-apple-filled !h-9 px-4 text-xs shrink-0">
                            <i data-lucide="camera" class="w-3.5 h-3.5"></i>
                            <span>Upload Foto Pemeriksaan</span>
                        </button>
                    </div>
                </form>
                @endcanany

                @if($shipment->inspectionPhotos->isNotEmpty())
                <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                    @foreach($shipment->inspectionPhotos as $photo)
                    <div class="p-3 rounded-xl border border-black/[0.06] dark:border-white/[0.08] bg-black/[0.015] dark:bg-white/[0.02] flex flex-col justify-between gap-2 text-xs">
                        <div class="flex items-start justify-between gap-2">
                            <div>
                                <span class="px-2 py-0.5 rounded-full text-[11px] font-semibold bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF]">
                                    {{ $photo->stage_label }}
                                </span>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">
                                    {{ $photo->taken_at?->format('d/m/Y H:i') }} <span class="text-black/20 dark:text-white/20 mx-1">/</span> {{ $photo->uploader?->name ?? 'Tim Lapangan' }}
                                </div>
                            </div>
                            @if(auth()->user()?->hasAnyPermission(['traffic.process', 'traffic.manage']))
                            <form action="{{ route('core.traffic.inspection-photos.destroy', [$shipment->id, $photo->id]) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Hapus foto ini?')">
                                @csrf
                                @method('DELETE')
                                <button type="submit" aria-label="Hapus foto pemeriksaan" class="p-1.5 text-rose-500 hover:bg-rose-500/10 rounded-lg cursor-pointer" title="Hapus">
                                    <i data-lucide="trash-2" class="w-3.5 h-3.5"></i>
                                </button>
                            </form>
                            @endif
                        </div>
                        @if(Str::endsWith(strtolower($photo->file_path), ['.jpg', '.jpeg', '.png', '.webp']))
                        <a href="{{ $photo->url }}" target="_blank" class="block overflow-hidden rounded-lg border border-black/5 bg-black/5 h-36" rel="noopener noreferrer">
                            <img src="{{ $photo->url }}" alt="{{ $photo->file_name }}" class="w-full h-full object-cover">
                        </a>
                        @else
                        <a href="{{ $photo->url }}" target="_blank" class="px-3 py-2 rounded-lg bg-black/5 dark:bg-white/5 text-[#0284c7] dark:text-[#0A84FF] font-semibold truncate inline-flex items-center gap-1.5" rel="noopener noreferrer">
                            <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                            <span class="truncate">{{ $photo->file_name }}</span>
                        </a>
                        @endif
                        <div class="text-[11px] text-slate-600 dark:text-slate-400">
                            @if($photo->seal_number)
                                <div class="font-mono font-bold text-emerald-600 dark:text-emerald-400">Segel: {{ $photo->seal_number }}</div>
                            @endif
                            <div>{{ $photo->caption ?: $photo->file_name }}</div>
                        </div>
                    </div>
                    @endforeach
                </div>
                @endif
            </div>

            {{-- Seksi 5: Rincian Biaya Operasional Pelabuhan --}}
            <div class="p-5 sm:p-6 space-y-4">
                <div class="flex items-center justify-between gap-3">
                    <div>
                        <h3 class="font-bold text-sm text-slate-900 dark:text-white">Biaya Operasional Lapangan &amp; Pelabuhan</h3>
                        <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Rekap biaya DO, Extend DO 1/2/3, BHDL, Storage, TKC, LOLO, dan Trucking.</p>
                    </div>
                    <strong class="font-mono text-sm tabular-nums text-slate-900 dark:text-white shrink-0">
                        Rp {{ number_format((float) $shipment->operationCosts->sum('amount'), 0, ',', '.') }}
                    </strong>
                </div>

                @canany(['traffic.process', 'traffic.manage'])
                <form action="{{ route('core.traffic.operation-costs.store', $shipment->id) }}" method="POST" class="grid grid-cols-1 sm:grid-cols-5 gap-2.5 text-xs">
                    @csrf
                    <select name="cost_category" required aria-label="Kategori biaya operasional" class="px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                        @foreach(\App\Models\ShipmentOperationCost::CATEGORIES as $cKey => $cLabel)
                            <option value="{{ $cKey }}">{{ $cLabel }}</option>
                        @endforeach
                    </select>
                    <input type="text" name="vendor_name" aria-label="Nama vendor atau pelayaran" placeholder="Nama Vendor / Pelayaran" class="px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="text" name="invoice_number" aria-label="Nomor kwitansi atau invoice" placeholder="No. Kwitansi / INV" class="px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white">
                    <input type="number" step="any" name="amount" required aria-label="Nominal biaya IDR" placeholder="Nominal (IDR)" class="px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white tabular-nums">
                    <button type="submit" class="btn-apple-filled !h-9 text-xs">+ Catat Biaya</button>
                </form>
                @endcanany

                @if($shipment->operationCosts->isNotEmpty())
                <div class="table-responsive overflow-x-auto rounded-xl border border-black/[0.06] dark:border-white/[0.08]">
                    <table class="w-full text-left text-xs">
                        <thead class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 bg-black/[0.02] dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08]">
                            <tr>
                                <th class="py-2.5 px-3.5">Kategori</th>
                                <th class="py-2.5 px-3.5">Vendor</th>
                                <th class="py-2.5 px-3.5">No. Invoice</th>
                                <th class="py-2.5 px-3.5 text-right">Nominal</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                            @foreach($shipment->operationCosts as $cost)
                            <tr>
                                <td class="py-2.5 px-3.5 font-semibold text-slate-900 dark:text-white">{{ $cost->category_label }}</td>
                                <td class="py-2.5 px-3.5 text-slate-700 dark:text-slate-300">{{ $cost->vendor_name ?: '-' }}</td>
                                <td class="py-2.5 px-3.5 font-mono text-slate-600 dark:text-slate-400">{{ $cost->invoice_number ?: '-' }}</td>
                                <td class="py-2.5 px-3.5 text-right font-mono font-bold tabular-nums text-slate-900 dark:text-white">IDR {{ number_format((float) $cost->amount, 0, ',', '.') }}</td>
                            </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
                @endif
            </div>
        </div>

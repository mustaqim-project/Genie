    <!-- 4. DATA LEDGER TABLE GABUNGAN (BC 2.0 PIB + BC 3.0 PEB + PROYEK PENGAPALAN) -->
    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10 shadow-sm overflow-hidden flex flex-col">
        <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex items-center justify-between gap-3 flex-wrap">
            <div class="font-semibold text-[13px] text-black dark:text-white flex items-center space-x-2">
                <span>Ledger Gabungan BC 2.0 (PIB Impor) &amp; BC 3.0 (PEB Ekspor)</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] bg-black/[0.05] dark:bg-white/[0.08] text-black/70 dark:text-white/70 font-mono">{{ $shipments->total() }} Data</span>
            </div>
            <div class="text-[12px] text-black/45 dark:text-white/45 hidden sm:block">
                Menampilkan pengajuan PIB BC 2.0, PEB BC 3.0, Nomor Aju/Nopen, Lartas, Valuasi CIF/FOB, Billing/SPPB/NPE &amp; Audit Berkas
            </div>
        </div>

        <div class="table-responsive flex-1 overflow-x-auto relative">
            <table class="w-full text-left border-separate border-spacing-0 min-w-max text-[13px] whitespace-nowrap">
                <thead class="text-[11px] font-semibold text-black/50 dark:text-white/50 tracking-normal bg-black/[0.02] dark:bg-white/[0.02] whitespace-nowrap">
                    <tr>
                        <th class="py-3 px-4 border-b border-black/10 dark:border-white/10 whitespace-nowrap">Jenis, No. Aju &amp; Proyek</th>
                        <th class="py-3 px-4 border-b border-black/10 dark:border-white/10 whitespace-nowrap">Kantor &amp; Pengangkutan</th>
                        <th class="py-3 px-4 border-b border-black/10 dark:border-white/10 whitespace-nowrap">Entitas &amp; Mitra LN</th>
                        <th class="py-3 px-4 border-b border-black/10 dark:border-white/10 whitespace-nowrap">Produk, Lartas &amp; Berkas</th>
                        <th class="py-3 px-4 text-right border-b border-black/10 dark:border-white/10 whitespace-nowrap">Valuasi (CIF / FOB)</th>
                        <th class="py-3 px-4 text-center border-b border-black/10 dark:border-white/10 whitespace-nowrap">Status CEISA &amp; Siklus</th>
                        <th class="py-3 px-4 border-b border-black/10 dark:border-white/10 whitespace-nowrap">Billing MPN / SPPB / NPE</th>
                        <th class="py-3 px-4 text-center sticky right-0 z-30 bg-white dark:bg-[#1C1C1E] border-b border-l border-black/10 dark:border-white/10 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] whitespace-nowrap table-freeze-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y-0">
                    @php
                        $statusMap = [
                            'DOC_COLLECTING' => ['label' => 'Kumpul Berkas', 'class' => 'bg-black/[0.05] text-black/70 dark:bg-white/[0.08] dark:text-white/70'],
                            'DOC_READY' => ['label' => 'Berkas Lengkap', 'class' => 'bg-[#5856D6]/12 text-[#5856D6] dark:text-[#5E5CE6]'],
                            'HS_DETECTED' => ['label' => 'HS Terdeteksi', 'class' => 'bg-[#5856D6]/12 text-[#5856D6] dark:text-[#5E5CE6]'],
                            'DRAFT_REVIEW' => ['label' => 'Review SPV', 'class' => 'bg-[#0284c7]/12 text-[#0284c7]'],
                            'CEISA_SUBMITTED' => ['label' => 'Terkirim CEISA', 'class' => 'bg-[#0284c7]/12 text-[#0284c7]'],
                            'BILLING_ISSUED' => ['label' => 'Billing Terbit', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                            'DO_PROCESSING' => ['label' => 'Proses DO', 'class' => 'bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]'],
                            'DO_RELEASED' => ['label' => 'DO Rilis', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                            'TRAFFIC_HOLD' => ['label' => 'Hold TPS', 'class' => 'bg-[#FF3B30]/15 text-[#C41E17] dark:text-[#FF453A]'],
                            'TRAFFIC_SPPB' => ['label' => 'SPPB Rilis', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                            'TRAFFIC_GATE_OUT' => ['label' => 'Gate Out TPS', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                            'DELIVERED_POD' => ['label' => 'Tiba di Gudang', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                            'INVOICED_P19' => ['label' => 'Invoice Terbit', 'class' => 'bg-[#5856D6]/12 text-[#5856D6]'],
                            'COMPLETED' => ['label' => 'Selesai', 'class' => 'bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold'],
                        ];
                    @endphp
                    @forelse($shipments as $entry)
                        @php
                            $shp = $entry->shipment;
                            $ceisa = $entry->ceisa;
                            $isExport = $entry->flow === 'EXPORT';
                            $lInfo = $entry->lartas_info;
                            $ceisaDetailRoute = $ceisa
                                ? ($isExport ? route('bc30.show', $ceisa->id) : route('bc20.show', $ceisa->id))
                                : null;
                            $ceisaEditRoute = $ceisa
                                ? ($isExport ? route('bc30.edit', $ceisa->id) : route('bc20.edit', $ceisa->id))
                                : null;
                            $canEditCeisa = false;
                            if ($ceisa && !$ceisa->isBillingLocked()) {
                                if ($ceisa->status === 'DRAFT') {
                                    $canEditCeisa = auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.edit', 'document.edit_after_ceisa']);
                                } else {
                                    $canEditCeisa = auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('document.edit_after_ceisa');
                                }
                            }
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4 font-mono">
                                <div class="flex items-center gap-1.5 flex-wrap">
                                    <span class="inline-block px-2 py-0.5 rounded-[6px] text-[11px] font-bold {{ $isExport ? 'bg-indigo-500/12 text-indigo-700 dark:text-indigo-300 border border-indigo-500/20' : 'bg-[#0284c7]/12 text-[#0284c7] border border-[#0284c7]/20' }}">
                                        {{ $isExport ? 'BC 3.0 EKSPOR' : 'BC 2.0 IMPOR' }}
                                    </span>
                                    @if($shp)
                                        <a href="{{ route('core.document.show', $shp->id) }}" class="font-bold text-[#0284c7] hover:underline text-[12px]">
                                            {{ $shp->shipment_number ?? $shp->project_no }}
                                        </a>
                                    @endif
                                </div>

                                @if($ceisa)
                                    <div class="mt-1">
                                        <a href="{{ $ceisaDetailRoute }}" class="text-[11px] font-bold text-slate-900 dark:text-white hover:text-[#0284c7] hover:underline">
                                            {{ $ceisa->nomor_aju }}
                                        </a>
                                    </div>
                                    @if($ceisa->nomor_daftar)
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">
                                            No Pen: {{ $ceisa->nomor_daftar }} ({{ $ceisa->tanggal_daftar?->format('d/m/Y') }})
                                        </div>
                                    @endif
                                @endif

                                @if($shp)
                                    <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 font-sans">
                                        B/L: <strong class="text-black dark:text-white font-mono">{{ $shp->bl_number ?? '-' }}</strong>
                                    </div>
                                @elseif($ceisa && $ceisa->created_at)
                                    <div class="text-[11px] text-slate-400 dark:text-slate-500 font-sans mt-0.5 tabular-nums">
                                        {{ $ceisa->created_at->format('d M Y, H:i') }}
                                    </div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 text-black/80 dark:text-white/80">
                                @if($entry->kode_kantor)
                                    <div class="font-mono font-semibold text-slate-800 dark:text-white text-[12px]">
                                        {{ $entry->kode_kantor }}
                                    </div>
                                    <div class="text-[11px] text-slate-500 dark:text-slate-400 truncate max-w-[160px]" title="{{ $entry->nama_kantor }}">
                                        {{ $entry->nama_kantor }}
                                    </div>
                                @endif
                                @if($shp)
                                    <div class="font-medium text-black dark:text-white text-[12px] truncate max-w-[160px] {{ $entry->kode_kantor ? 'mt-1 pt-1 border-t border-black/5 dark:border-white/5' : '' }}">
                                        {{ $shp->vessel_name ?? '-' }}
                                    </div>
                                    <div class="text-[11px] text-black/45 dark:text-white/45">
                                        Voy: {{ $shp->voyage_number ?? '-' }} &bull; ETA: {{ $shp->eta ? $shp->eta->format('d/m/Y') : '-' }}
                                    </div>
                                    <div class="text-[11px] font-mono text-black/50 dark:text-white/50">{{ $shp->nomor_kontainer ?? '1 Kontainer' }}</div>
                                @elseif(!$entry->kode_kantor)
                                    <span class="text-black/30 dark:text-white/30 text-[11px]">-</span>
                                @endif
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-semibold text-black dark:text-white text-[12px] leading-tight truncate max-w-[190px]" title="{{ $entry->local_name }}">
                                    {{ $entry->local_name }}
                                </div>
                                <div class="text-[11px] text-black/45 dark:text-white/45 font-mono mt-0.5">
                                    {{ $isExport ? 'Eksportir' : 'Importir' }} &bull; {{ $entry->local_npwp }}
                                </div>
                                @if($entry->partner_name)
                                    <div class="mt-1 pt-1 border-t border-black/5 dark:border-white/5">
                                        <div class="text-[11px] font-medium text-slate-700 dark:text-slate-300 truncate max-w-[190px]" title="{{ $entry->partner_name }}">
                                            {{ $isExport ? 'Pembeli LN:' : 'Supplier:' }} {{ $entry->partner_name }}
                                        </div>
                                        <div class="text-[11px] text-slate-400 font-mono">
                                            {{ $isExport ? 'Tujuan:' : 'Asal:' }} {{ $entry->partner_country ?? 'LN' }}
                                        </div>
                                    </div>
                                @endif
                                @if($shp?->shippingVendor)
                                    <div class="text-[11px] text-black/55 dark:text-white/55 mt-0.5">Pelayaran: <strong>{{ $shp->shippingVendor?->name ?? 'Pelayaran' }}</strong></div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4">
                                <div class="font-bold text-black dark:text-white text-[12px] flex items-center gap-1.5 mb-1">
                                    <span class="font-mono tabular-nums">{{ $lInfo['total_products'] ?? 0 }}</span> Barang
                                </div>
                                @if(!empty($lInfo['has_lartas']))
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-bold bg-amber-500/15 text-amber-700 dark:text-amber-300 border border-amber-500/25">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 text-amber-600 shrink-0"></i>
                                        <span>{{ $lInfo['lartas_count'] }} Kena Lartas</span>
                                    </span>
                                    @if(!empty($lInfo['primary_lartas']))
                                        <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5 truncate max-w-[165px]" title="{{ $lInfo['primary_lartas'] }}">
                                            {{ $lInfo['primary_lartas'] }}
                                        </div>
                                    @endif
                                @else
                                    <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/15 text-emerald-700 dark:text-emerald-400 border border-emerald-500/25">
                                        <i data-lucide="check" class="w-3 h-3 text-emerald-600 shrink-0"></i>
                                        <span>Bebas Lartas</span>
                                    </span>
                                @endif

                                @if($shp)
                                    @php
                                        $attachedDocCount = $shp->documents->filter(fn($d) => !empty($d->file_path) || in_array($d->status, ['UPLOADED', 'VERIFIED'], true))->count();
                                        $totalDocCount = $shp->documents->count();
                                        $percent = $totalDocCount > 0 ? (int) round(($attachedDocCount / $totalDocCount) * 100) : 0;
                                    @endphp
                                    <div class="mt-2 pt-1.5 border-t border-black/5 dark:border-white/5">
                                        <div class="flex items-center space-x-2">
                                            <div class="w-14 bg-black/[0.06] dark:bg-white/[0.08] rounded-full h-1.5 overflow-hidden">
                                                <div class="h-1.5 rounded-full {{ $percent >= 100 ? 'bg-[#34C759]' : ($percent >= 50 ? 'bg-[#0284c7]' : 'bg-[#FF9500]') }}"
                                                     style="width: {{ $percent }}%"></div>
                                            </div>
                                            <span class="font-mono font-bold text-[11px] tabular-nums {{ $percent >= 100 ? 'text-[#248A3D] dark:text-[#30D158]' : 'text-black/70 dark:text-white/70' }}">{{ $percent }}%</span>
                                        </div>
                                        <div class="text-[11px] text-black/45 dark:text-white/45">{{ $attachedDocCount }} / {{ $totalDocCount }} berkas terlampir</div>
                                    </div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 text-right font-mono">
                                <span class="inline-block px-1.5 py-0.5 rounded text-[11px] font-bold uppercase mb-0.5 {{ $isExport ? 'bg-indigo-500/10 text-indigo-600 dark:text-indigo-400' : 'bg-sky-500/10 text-[#0284c7]' }}">
                                    {{ $entry->valuation_label }}
                                </span>
                                <div class="font-bold text-slate-900 dark:text-white text-[12px] tabular-nums">
                                    {{ $entry->kode_valuta }} {{ number_format($entry->total_nilai, 2) }}
                                </div>
                                <div class="text-[11px] text-slate-400 dark:text-slate-500 tabular-nums">
                                    Rp {{ number_format($entry->total_nilai_idr, 0, ',', '.') }}
                                </div>
                            </td>

                            <td class="py-3.5 px-4 text-center space-y-1">
                                @if($ceisa)
                                    <div>
                                        <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $ceisa->status_badge_class }}">
                                            {{ $ceisa->status }}
                                        </span>
                                    </div>
                                    @if($ceisa->jalur)
                                        <div>
                                            <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-bold font-mono {{ $ceisa->jalur === 'HIJAU' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200' : ($ceisa->jalur === 'KUNING' ? 'bg-amber-50 text-amber-700 border border-amber-200' : 'bg-rose-50 text-rose-700 border border-rose-200') }}">
                                                Jalur {{ $ceisa->jalur }}
                                            </span>
                                        </div>
                                    @endif
                                @endif

                                @if($shp)
                                    @php
                                        $rawStatus = $shp->status ?? $shp->status_tahap;
                                        $statusInfo = $statusMap[$rawStatus] ?? ['label' => str_replace('_', ' ', $rawStatus), 'class' => 'bg-black/[0.05] text-black/70'];
                                    @endphp
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-[11px] font-semibold {{ $statusInfo['class'] }}">
                                            {{ $statusInfo['label'] }}
                                        </span>
                                    </div>
                                @endif
                            </td>

                            <td class="py-3.5 px-4 font-mono">
                                @if($shp?->billing_code || $ceisa?->kode_billing)
                                    <div class="font-bold text-purple-600 dark:text-purple-400 text-[12px] tracking-wider tabular-nums">
                                        {{ $shp?->billing_code ?? $ceisa?->kode_billing }}
                                    </div>
                                    @if($ceisa?->total_billing)
                                        <div class="text-[11px] text-slate-500 dark:text-slate-400 tabular-nums">Rp {{ number_format($ceisa->total_billing, 0, ',', '.') }}</div>
                                    @endif
                                @endif

                                @if($ceisa?->nomor_sppb_npe)
                                    <div class="{{ ($shp?->billing_code || $ceisa?->kode_billing) ? 'mt-1 pt-1 border-t border-black/5 dark:border-white/5' : '' }}">
                                        <span class="text-[11px] font-bold uppercase text-emerald-600 dark:text-emerald-400">
                                            {{ $isExport ? 'NPE:' : 'SPPB:' }}
                                        </span>
                                        <span class="text-emerald-700 dark:text-emerald-300 font-bold text-[11px] tabular-nums">{{ $ceisa->nomor_sppb_npe }}</span>
                                        @if($ceisa->tanggal_sppb_npe)
                                            <div class="text-[11px] text-slate-400 tabular-nums">{{ $ceisa->tanggal_sppb_npe->format('d/m/Y') }}</div>
                                        @endif
                                    </div>
                                @elseif(!($shp?->billing_code || $ceisa?->kode_billing))
                                    <span class="text-black/30 dark:text-white/30 text-[11px]">-</span>
                                @endif
                            </td>

                            <td class="py-3.5 px-3 text-center whitespace-nowrap sticky right-0 z-20 bg-white dark:bg-[#1C1C1E] border-b border-l border-black/5 dark:border-white/10 shadow-[-6px_0_12px_rgba(0,0,0,0.06)] group-hover:bg-[#F9F9FA] dark:group-hover:bg-[#202022] table-freeze-right">
                                @php
                                    $hasExtraLedgerMenu = ($canEditCeisa && $ceisaEditRoute) || $shp || ($entry->is_draft_deletable && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])));
                                @endphp
                                <div class="inline-flex items-center justify-center gap-1.5">
                                    <a href="{{ $shp ? route('core.document.show', $shp->id) : route('core.document.show', $ceisa->id) }}"
                                       class="btn-apple-gray !h-7 !px-2.5 !text-[11px] inline-flex items-center gap-1"
                                       title="Buka Detail Proyek">
                                        <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                        <span>Detail</span>
                                    </a>

                                    @if($ceisaDetailRoute)
                                        <a href="{{ $ceisaDetailRoute }}"
                                           class="inline-flex items-center justify-center gap-1 h-7 px-2 rounded-lg border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 {{ $isExport ? 'text-indigo-600 dark:text-indigo-400' : 'text-[#0284c7]' }} text-[11px] font-semibold transition-colors"
                                           title="Buka pelacakan alur 11 Pos dan detail pabean {{ $isExport ? 'BC 3.0' : 'BC 2.0' }}"
                                           aria-label="Pelacakan 11 Pos">
                                            <i data-lucide="compass" class="w-3.5 h-3.5"></i>
                                            <span>11 Pos</span>
                                        </a>
                                    @endif

                                    @if($hasExtraLedgerMenu)
                                        <x-action-menu :width="225" title="Opsi Dokumen">
                                            @if($canEditCeisa && $ceisaEditRoute)
                                                <a href="{{ $ceisaEditRoute }}" class="action-menu-item text-amber-700 dark:text-amber-400">
                                                    <i data-lucide="edit-3" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Edit {{ $isExport ? 'BC 3.0 PEB' : 'BC 2.0 PIB' }}</span>
                                                </a>
                                            @endif
                                            @if($shp)
                                                <button type="button"
                                                        onclick="openPortalModal('{{ $shp->id }}', '{{ $shp->project_no }}', '{{ addslashes($shp->client->name ?? '-') }}', '{{ $shp->portal_token ? route('portal.track', $shp->portal_token) : '' }}', '{{ $shp->portal_status }}', '{{ $shp->portal_expires_at ? $shp->portal_expires_at->format('d/m/Y H:i') : '' }}', '{{ $shp->portal_duration_days ?? 7 }}', '{{ $shp->client->pic_phone ?? ($shp->client->phone ?? '') }}', '{{ $shp->nomor_bl_awb ?? '' }}')"
                                                        @click="open = false"
                                                        class="action-menu-item {{ $shp->isPortalActive() ? 'text-[#0284c7]' : '' }}">
                                                    <i data-lucide="share-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Bagikan Portal Klien</span>
                                                </button>
                                                @if($isExport)
                                                    <a href="{{ route('pdf.peb', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                                       class="action-menu-item">
                                                        <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                                        <span>Cetak PEB BC 3.0 (PDF)</span>
                                                    </a>
                                                @else
                                                    <a href="{{ route('pdf.pib', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                                       class="action-menu-item">
                                                        <i data-lucide="printer" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                                        <span>Cetak PIB BC 2.0 (PDF)</span>
                                                    </a>
                                                @endif
                                            @endif

                                            @if($entry->is_draft_deletable && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                                                @php
                                                    $destroyAction = $shp
                                                        ? route('core.document.destroy', $shp->id)
                                                         : ($isExport ? route('bc30.destroy', $ceisa->id) : route('bc20.destroy', $ceisa->id));
                                                    $destroyLabel = $shp ? $shp->project_no : ($ceisa?->nomor_aju ?? 'Draft');
                                                @endphp
                                                <div class="action-menu-divider"></div>
                                                <form action="{{ $destroyAction }}" method="POST"
                                                      onsubmit="return confirmSweetAlert(event, 'Hapus draft {{ $destroyLabel }} beserta seluruh aset berkas fisiknya? Tindakan ini tidak dapat dibatalkan.');">
                                                    @csrf
                                                    @method('DELETE')
                                                    <button type="submit" class="action-menu-item-danger">
                                                        <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                        <span>Hapus Draft</span>
                                                    </button>
                                                </form>
                                            @endif
                                        </x-action-menu>
                                    @endif
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="8" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
                                <i data-lucide="package-open" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <div>Tidak ada dokumen BC 2.0, BC 3.0, atau proyek shipment yang cocok dengan filter.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        <div class="p-4 border-t border-black/5 dark:border-white/5">
            {{ $shipments->links() }}
        </div>
    </div>

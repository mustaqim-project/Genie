    <!-- 3. FILTER & SEARCH BAR -->
    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10 shadow-sm p-4 space-y-3">
        <form method="GET" action="{{ route('core.document.index') }}" class="grid grid-cols-1 sm:grid-cols-12 gap-3 text-[13px]">
            <div class="sm:col-span-4 relative">
                <i data-lucide="search" class="w-4 h-4 absolute left-3 top-1/2 -translate-y-1/2 text-black/40 dark:text-white/40"></i>
                <input type="text" name="search" value="{{ request('search') }}"
                       placeholder="Cari No. Aju, Nopen, No. Proyek, B/L, Kantor, Mitra LN, Importir/Eksportir..."
                       class="w-full pl-9 pr-3.5 py-2 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 transition-colors placeholder:text-black/40 dark:placeholder:text-white/40">
            </div>

            <div class="sm:col-span-2">
                <select name="type" class="w-full px-3 py-2 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 transition-colors">
                    <option value="">Semua (BC 2.0 + BC 3.0)</option>
                    <option value="IMPORT" {{ request('type') === 'IMPORT' ? 'selected' : '' }}>Impor - BC 2.0 (PIB)</option>
                    <option value="EXPORT" {{ request('type') === 'EXPORT' ? 'selected' : '' }}>Ekspor - BC 3.0 (PEB)</option>
                </select>
            </div>

            <div class="sm:col-span-2">
                <select name="status" class="w-full px-3 py-2 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 transition-colors">
                    <option value="">Semua Status</option>
                    <optgroup label="Status CEISA 4.0">
                        <option value="DRAFT" {{ request('status') === 'DRAFT' ? 'selected' : '' }}>DRAFT (Pengisian Awal)</option>
                        <option value="SUBMITTED" {{ request('status') === 'SUBMITTED' ? 'selected' : '' }}>SUBMITTED (Terkirim)</option>
                        <option value="PROSES" {{ request('status') === 'PROSES' ? 'selected' : '' }}>PROSES (Validasi)</option>
                        <option value="BILLING" {{ request('status') === 'BILLING' ? 'selected' : '' }}>BILLING (MPN G3)</option>
                        <option value="SPPB" {{ request('status') === 'SPPB' ? 'selected' : '' }}>SPPB (BC 2.0 Keluar)</option>
                        <option value="NPE" {{ request('status') === 'NPE' ? 'selected' : '' }}>NPE (BC 3.0 Muat)</option>
                        <option value="REJECT" {{ request('status') === 'REJECT' ? 'selected' : '' }}>REJECT (Ditolak)</option>
                    </optgroup>
                    <optgroup label="Status Siklus Proyek">
                        <option value="DOC_COLLECTING" {{ request('status') === 'DOC_COLLECTING' ? 'selected' : '' }}>Kumpul Berkas</option>
                        <option value="DOC_READY" {{ request('status') === 'DOC_READY' ? 'selected' : '' }}>Dokumen Lengkap</option>
                        <option value="HS_DETECTED" {{ request('status') === 'HS_DETECTED' ? 'selected' : '' }}>HS Terdeteksi</option>
                        <option value="DRAFT_REVIEW" {{ request('status') === 'DRAFT_REVIEW' ? 'selected' : '' }}>Draft Review</option>
                        <option value="BILLING_ISSUED" {{ request('status') === 'BILLING_ISSUED' ? 'selected' : '' }}>Billing Terbit</option>
                        <option value="DO_PROCESSING" {{ request('status') === 'DO_PROCESSING' ? 'selected' : '' }}>Proses Tim DO</option>
                        <option value="DELIVERED_POD" {{ request('status') === 'DELIVERED_POD' ? 'selected' : '' }}>Selesai (POD)</option>
                    </optgroup>
                </select>
            </div>

            <div class="sm:col-span-2">
                <select name="lartas" class="w-full px-3 py-2 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[13px] focus:outline-none focus:border-[#0284c7] focus:ring-2 focus:ring-[#0284c7]/20 transition-colors font-medium">
                    <option value="">Semua Status Lartas</option>
                    <option value="yes" {{ request('lartas') === 'yes' ? 'selected' : '' }}>Wajib Izin Lartas ({{ $stats['lartas_shipments'] ?? 0 }})</option>
                    <option value="no" {{ request('lartas') === 'no' ? 'selected' : '' }}>Bebas Lartas ({{ $stats['non_lartas_shipments'] ?? 0 }})</option>
                </select>
            </div>

            <div class="sm:col-span-2 flex items-center space-x-2">
                <button type="submit" class="btn-apple-gray w-full !h-9 text-[12px] font-semibold hover:!bg-[#0284c7]/10 hover:!text-[#0284c7]">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    <span>Terapkan</span>
                </button>
                <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3 text-[12px]">
                    <span>Reset</span>
                </a>
            </div>
        </form>

        <div class="flex items-center gap-2 pt-2 border-t border-black/5 dark:border-white/5 text-[12px] overflow-x-auto pb-1">
            <span class="text-black/45 dark:text-white/45 font-medium shrink-0">Filter Cepat:</span>
            <a href="{{ route('core.document.index', array_merge(request()->except('type', 'lartas', 'page'))) }}"
               class="px-3 py-1 rounded-full border transition-colors shrink-0 {{ !request()->filled('type') && !request()->filled('lartas') ? 'bg-[#0284c7] text-white border-transparent font-medium shadow-sm' : 'bg-black/[0.03] dark:bg-white/[0.05] border-black/5 dark:border-white/10 text-black/70 dark:text-white/70 hover:bg-black/[0.06]' }}">
                Semua ({{ $stats['total'] ?? 0 }})
            </a>
            <a href="{{ route('core.document.index', array_merge(request()->except('page'), ['type' => 'IMPORT'])) }}"
               class="px-3 py-1 rounded-full border transition-colors shrink-0 {{ request('type') === 'IMPORT' ? 'bg-[#0284c7] text-white border-transparent font-semibold shadow-sm' : 'bg-sky-500/10 border-sky-500/20 text-[#0284c7] hover:bg-sky-500/20' }}">
                BC 2.0 Impor / PIB ({{ $stats['bc20_total'] ?? 0 }})
            </a>
            <a href="{{ route('core.document.index', array_merge(request()->except('page'), ['type' => 'EXPORT'])) }}"
               class="px-3 py-1 rounded-full border transition-colors shrink-0 {{ request('type') === 'EXPORT' ? 'bg-indigo-600 text-white border-transparent font-semibold shadow-sm' : 'bg-indigo-500/10 border-indigo-500/20 text-indigo-700 dark:text-indigo-300 hover:bg-indigo-500/20' }}">
                BC 3.0 Ekspor / PEB ({{ $stats['bc30_total'] ?? 0 }})
            </a>
            <a href="{{ route('core.document.index', array_merge(request()->except('page'), ['lartas' => 'yes'])) }}"
               class="px-3 py-1 rounded-full border transition-colors shrink-0 flex items-center gap-1.5 {{ request('lartas') === 'yes' ? 'bg-amber-500 text-white border-transparent font-semibold shadow-sm' : 'bg-amber-500/10 border-amber-500/20 text-amber-700 dark:text-amber-400 hover:bg-amber-500/20' }}">
                <i data-lucide="alert-triangle" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Wajib Lartas ({{ $stats['lartas_shipments'] ?? 0 }} dok &bull; {{ $stats['lartas_products'] ?? 0 }} produk)</span>
            </a>
            <a href="{{ route('core.document.index', array_merge(request()->except('page'), ['lartas' => 'no'])) }}"
               class="px-3 py-1 rounded-full border transition-colors shrink-0 flex items-center gap-1.5 {{ request('lartas') === 'no' ? 'bg-emerald-600 text-white border-transparent font-semibold shadow-sm' : 'bg-emerald-500/10 border-emerald-500/20 text-emerald-700 dark:text-emerald-400 hover:bg-emerald-500/20' }}">
                <i data-lucide="check-circle-2" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                <span>Bebas Lartas ({{ $stats['non_lartas_shipments'] ?? 0 }})</span>
            </a>
        </div>
    </div>

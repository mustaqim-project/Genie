    <!-- MODAL: TARIK DATA DARI SISTEM (Sales Order / Quotation / Clone Proyek) -->
    <div id="modal-pull-system-source" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md" onclick="document.getElementById('modal-pull-system-source').classList.add('hidden')"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between border-b border-black/5 dark:border-white/10 pb-3">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tarik Data dari Sistem ke Proyek Baru</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Ambil data akurat dari Sales Order, Quotation, atau Proyek sebelumnya tanpa input ulang.</p>
                </div>
                <button type="button" aria-label="Tutup modal" onclick="document.getElementById('modal-pull-system-source').classList.add('hidden')" class="min-h-[44px] min-w-[44px] inline-flex items-center justify-center text-slate-400 hover:text-slate-700">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form method="POST" action="{{ route('core.document.create-from-source') }}" class="space-y-4 text-xs"
                  x-data="{ srcType: 'sales_order' }">
                @csrf
                <div class="grid grid-cols-2 gap-3">
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Sumber Data Sistem</label>
                        <select name="source_type" x-model="srcType" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="sales_order">Sales Order (SO)</option>
                            <option value="quotation">Quotation (Penawaran)</option>
                            <option value="shipment">Clone Proyek Sebelumnya</option>
                        </select>
                    </div>
                    <div>
                        <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Tipe Kepabeanan</label>
                        <select name="type" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                            <option value="IMPORT">IMPOR (BC 2.0 PIB)</option>
                            <option value="EXPORT">EKSPOR (BC 3.0 PEB)</option>
                        </select>
                    </div>
                </div>

                <div x-show="srcType === 'sales_order'">
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pilih Sales Order</label>
                    <select name="source_id" :disabled="srcType !== 'sales_order'" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @forelse($systemSources['sales_orders'] ?? [] as $so)
                            <option value="{{ $so->id }}">{{ $so->order_number }} — {{ $so->client?->name ?? 'Klien' }} (Rp {{ number_format($so->total_amount_idr, 0, ',', '.') }})</option>
                        @empty
                            <option value="">Belum ada Sales Order tersedia</option>
                        @endforelse
                    </select>
                </div>

                <div x-show="srcType === 'quotation'" x-cloak>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pilih Quotation Accepted</label>
                    <select name="source_id" :disabled="srcType !== 'quotation'" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @forelse($systemSources['quotations'] ?? [] as $q)
                            <option value="{{ $q->id }}">{{ $q->quotation_no }} — {{ $q->client?->name ?? 'Klien' }} ({{ $q->pelabuhan_asal }} → {{ $q->pelabuhan_tujuan }})</option>
                        @empty
                            <option value="">Belum ada Quotation Accepted</option>
                        @endforelse
                    </select>
                </div>

                <div x-show="srcType === 'shipment'" x-cloak>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Pilih Proyek Template</label>
                    <select name="source_id" :disabled="srcType !== 'shipment'" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                        @forelse($systemSources['shipments'] ?? [] as $shp)
                            <option value="{{ $shp->id }}">{{ $shp->project_no }} — {{ $shp->client?->name ?? 'Klien' }} ({{ $shp->pelabuhan_muat }} → {{ $shp->pelabuhan_bongkar }})</option>
                        @empty
                            <option value="">Belum ada Proyek tersedia</option>
                        @endforelse
                    </select>
                </div>

                <div>
                    <label class="block text-[11px] font-semibold text-slate-600 dark:text-slate-300 mb-1">Nomor B/L / AWB Baru <span class="text-rose-500">*</span></label>
                    <input type="text" name="bl_number" required placeholder="Contoh: MAEU99887766" class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono">
                </div>

                <div class="flex flex-col-reverse sm:flex-row sm:justify-end gap-2 pt-2">
                    <button type="button" onclick="document.getElementById('modal-pull-system-source').classList.add('hidden')" class="min-h-[44px] px-4 rounded-xl bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold">Batal</button>
                    <button type="submit" class="min-h-[44px] px-5 rounded-xl bg-[#0284c7] hover:bg-[#0369a1] text-white font-semibold">Tarik Data &amp; Buat Proyek</button>
                </div>
            </form>
        </div>
    </div>

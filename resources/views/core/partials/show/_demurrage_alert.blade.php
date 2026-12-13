    <!-- Alert Demurrage & Free Time Warning -->
    @if($shipment->is_demurrage_warning)
    <div class="p-4 rounded-2xl bg-rose-500/8 dark:bg-rose-950/30 border border-rose-500/20 dark:border-rose-800/50 text-rose-800 dark:text-rose-200 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3 mb-6">
        <div class="flex items-start sm:items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-rose-500/15 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                <i data-lucide="alert-triangle" class="w-4 h-4"></i>
            </div>
            <div>
                <strong class="font-semibold block text-slate-900 dark:text-white">Peringatan Free Time Demurrage Pelabuhan</strong>
                <span class="text-rose-700 dark:text-rose-300 tabular-nums">Sisa free time pelabuhan tinggal <strong class="font-semibold">{{ $shipment->days_left_free_time }} hari</strong> (Jatuh tempo: {{ $shipment->free_time_expired_at?->format('d/m/Y') }}). Segera selesaikan penebusan DO dan pengeluaran barang.</span>
            </div>
        </div>
        <span class="inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full bg-rose-500/15 text-rose-700 dark:text-rose-300 font-semibold text-[11px] shrink-0 self-start sm:self-center">
            <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
            <span>Perlu Perhatian</span>
        </span>
    </div>
    @endif

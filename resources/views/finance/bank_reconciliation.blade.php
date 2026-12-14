@extends('layouts.app')

@section('title', 'Bank Reconciliation (BCA & Mandiri)')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Rekonsiliasi Bank"
        subtitle="Impor mutasi rekening koran BCA / Mandiri (CSV/XLSX) dan cocokkan terhadap transaksi GENIE ERP."
        :breadcrumbs="[
            ['label' => 'Finance & Treasury', 'url' => route('finance.index')],
            ['label' => 'Cash & Bank', 'url' => route('finance.cash-bank.index')],
            ['label' => 'Rekonsiliasi Bank'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.cash-bank.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Cash &amp; Bank</span>
            </a>
        </x-slot>
    </x-module-header>

    @php
        $reconBatchCount = $batches->count();
        $reconMatched = (int) $batches->sum('matched_count');
        $reconUnmatched = (int) $batches->sum('unmatched_count');
        $reconTotalLines = (int) $batches->sum('total_lines');
        $reconMatchPct = $reconTotalLines > 0 ? round(($reconMatched / $reconTotalLines) * 100, 1) : 0;
    @endphp
    <section aria-label="Ringkasan Rekonsiliasi Bank"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] text-xs">
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Total Batch Mutasi</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-slate-900 dark:text-white">{{ number_format($reconBatchCount) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Rekening koran terunggah</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Baris Cocok (Matched)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-emerald-600 dark:text-emerald-400">{{ number_format($reconMatched) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Tingkat kecocokan {{ $reconMatchPct }}%</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Belum Cocok (Unmatched)</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums {{ $reconUnmatched > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-slate-900 dark:text-white' }}">{{ number_format($reconUnmatched) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Perlu verifikasi manual</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Mutasi Sistem Unreconciled</div>
                <div class="mt-1 text-xl sm:text-2xl font-semibold font-mono tabular-nums text-[#0284c7] dark:text-[#38bdf8]">{{ number_format($unreconciledSystemTrx->count()) }}</div>
                <div class="mt-0.5 text-[11px] text-slate-500 dark:text-slate-400">Siap dicocokkan ke rekening koran</div>
            </div>
        </div>
    </section>

    <!-- Form Import Rekening Koran -->
    @canany(['finance.cash_bank.manage', 'finance.manage', 'finance.pay'])
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">Impor Rekening Koran (CSV / XLSX)</h2>
        <form action="{{ route('finance.cash-bank.recon.import') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end text-xs">
            @csrf
            <div>
                <label for="recon_bank_code" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Bank *</label>
                <select id="recon_bank_code" name="bank_code" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    <option value="BCA">Bank BCA</option>
                    <option value="MANDIRI">Bank Mandiri</option>
                </select>
            </div>
            <div>
                <label for="recon_account_id" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Rekening Sistem</label>
                <select id="recon_account_id" name="account_id" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
                    <option value="">-- Otomatis Deteksi Bank --</option>
                    @foreach($accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->bank }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label for="recon_date_from" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Dari Tanggal *</label>
                <input id="recon_date_from" type="date" name="date_from" value="{{ now()->startOfMonth()->toDateString() }}" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
            </div>
            <div>
                <label for="recon_date_to" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Sampai Tanggal *</label>
                <input id="recon_date_to" type="date" name="date_to" value="{{ now()->toDateString() }}" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white">
            </div>
            <div>
                <label for="recon_statement_file" class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">File Mutasi (CSV/XLSX) *</label>
                <input id="recon_statement_file" type="file" name="statement_file" accept=".csv,.txt,.xlsx,.xls" required class="w-full text-[11px] text-slate-600 dark:text-slate-300">
            </div>
            <div>
                <button type="submit" class="btn-apple-filled w-full h-10 justify-center cursor-pointer">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                    <span>Upload &amp; Auto-Match</span>
                </button>
            </div>
        </form>
    </div>
    @endcanany

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Batch List -->
        <div class="lg:col-span-4 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="px-4 py-3.5 border-b border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-xs font-bold text-slate-600 dark:text-slate-300">Riwayat Batch Rekonsiliasi</h3>
            </div>
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                @forelse($batches as $b)
                    <a href="{{ route('finance.cash-bank.recon.index', ['batch_id' => $b->id]) }}"
                       class="block p-4 text-xs transition-colors {{ $activeBatch && $activeBatch->id === $b->id ? 'bg-sky-50/80 dark:bg-sky-950/30 border-l-2 border-[#0284c7]' : 'hover:bg-black/[0.015] dark:hover:bg-white/[0.02]' }}">
                        <div class="flex items-center justify-between font-bold text-slate-900 dark:text-white">
                            <span>{{ $b->bank_code }} &bull; {{ $b->filename }}</span>
                            <span class="font-mono text-[11px] tabular-nums">{{ $b->matched_count }}/{{ $b->total_lines }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1 tabular-nums">Periode: {{ $b->date_from->format('d/m/Y') }} - {{ $b->date_to->format('d/m/Y') }}</div>
                        <div class="text-[11px] mt-1 font-mono tabular-nums text-emerald-600 dark:text-emerald-400">Matched: {{ $b->matched_count }} &bull; Unmatched: {{ $b->unmatched_count }}</div>
                    </a>
                @empty
                    <div class="text-xs text-slate-500 dark:text-slate-400 py-8 text-center">Belum ada mutasi rekening koran diunggah.</div>
                @endforelse
            </div>
        </div>

        <!-- Active Batch Lines -->
        <div class="lg:col-span-8 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            @if($activeBatch)
                <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Hasil Rekonsiliasi: {{ $activeBatch->bank_code }} ({{ $activeBatch->date_from->format('d/m/Y') }} – {{ $activeBatch->date_to->format('d/m/Y') }})</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 font-mono tabular-nums">Kredit: Rp {{ number_format((float) $activeBatch->total_credit_idr, 0, ',', '.') }} &bull; Debit: Rp {{ number_format((float) $activeBatch->total_debit_idr, 0, ',', '.') }}</p>
                    </div>
                    @canany(['finance.export', 'finance.view', 'finance.manage'])
                    <a href="{{ route('finance.cash-bank.recon.export', $activeBatch->id) }}" class="btn-apple-gray !h-8 text-xs">Download CSV Laporan</a>
                    @endcanany
                </div>
                <div class="table-responsive">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-semibold text-slate-500 dark:text-slate-300 border-b border-black/[0.06] dark:border-white/[0.08]">
                            <tr>
                                <th class="p-3">Tgl</th>
                                <th class="p-3">Keterangan Bank</th>
                                <th class="p-3 text-right">Mutasi</th>
                                <th class="p-3">Status Match</th>
                                <th class="p-3">Pencocokan Sistem</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                            @foreach($activeBatch->lines as $line)
                                <tr class="hover:bg-black/[0.015] dark:hover:bg-white/[0.02]">
                                    <td class="p-3 font-mono whitespace-nowrap tabular-nums text-slate-700 dark:text-slate-300">{{ $line->trx_date->format('d/m/Y') }}</td>
                                    <td class="p-3 text-slate-800 dark:text-slate-200">{{ $line->description }}</td>
                                    <td class="p-3 text-right font-mono font-bold tabular-nums {{ $line->direction === 'CR' ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                                        {{ $line->direction === 'CR' ? '+' : '-' }}Rp {{ number_format((float) $line->amount_idr, 0, ',', '.') }}
                                    </td>
                                    <td class="p-3">
                                        <span class="px-2 py-0.5 rounded-full text-[11px] font-bold {{ str_contains($line->match_status, 'MATCHED') ? 'bg-emerald-100 dark:bg-emerald-950/50 text-emerald-700 dark:text-emerald-300' : 'bg-amber-100 dark:bg-amber-950/50 text-amber-700 dark:text-amber-300' }}">
                                            {{ $line->match_status }}
                                        </span>
                                    </td>
                                    <td class="p-3">
                                        @if($line->matched_trx_id)
                                            <div class="text-[11px] text-slate-600 dark:text-slate-300">{{ $line->matched_ref_label }}</div>
                                            @canany(['finance.cash_bank.manage', 'finance.manage', 'finance.pay'])
                                            <form action="{{ route('finance.cash-bank.recon.unmatch', $line->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="text-[11px] text-rose-600 dark:text-rose-400 hover:underline cursor-pointer">Unmatch</button>
                                            </form>
                                            @endcanany
                                        @else
                                            @canany(['finance.cash_bank.manage', 'finance.manage', 'finance.pay'])
                                            <form action="{{ route('finance.cash-bank.recon.match', $line->id) }}" method="POST" class="flex items-center gap-1">
                                                @csrf
                                                <select name="trx_id" aria-label="Pilih mutasi sistem untuk dicocokkan" required class="text-[11px] px-2 py-1 rounded border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white max-w-[180px]">
                                                    <option value="">-- Pilih Mutasi Sistem --</option>
                                                    @foreach($unreconciledSystemTrx as $ut)
                                                        <option value="{{ $ut->id }}">{{ $ut->trx_date?->format('d/m') }} | Rp {{ number_format((float) $ut->amount, 0, ',', '.') }} | {{ \Illuminate\Support\Str::limit($ut->description, 25) }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="px-2 py-1 rounded bg-[#0284c7] text-white text-[11px] font-bold cursor-pointer">Match</button>
                                            </form>
                                            @endcanany
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-10 text-center text-xs text-slate-500 dark:text-slate-400">Pilih batch rekonsiliasi atau unggah file mutasi BCA/Mandiri di atas.</div>
            @endif
        </div>
    </div>
</div>
@endsection

@extends('layouts.app')

@section('title', 'Rekonsiliasi Rekening BCA & Mandiri')

@section('content')
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Rekonsiliasi Rekening Koran BCA &amp; Mandiri"
        subtitle="Upload mutasi rekening koran format CSV atau XLSX pada range tanggal tertentu dan cocokkan otomatis/manual terhadap transaksi GENIE ERP."
        :breadcrumbs="[
            ['label' => 'Finance', 'url' => route('finance.index')],
            ['label' => 'Kas & Bank', 'url' => route('finance.cash-bank.index')],
            ['label' => 'Rekonsiliasi Bank'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('finance.cash-bank.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Kas &amp; Bank</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Form Import Rekening Koran -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] p-5 border border-black/[0.06] dark:border-white/10 shadow-xs">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3">1. Import Rekening Koran (CSV / XLSX)</h2>
        <form action="{{ route('finance.cash-bank.recon.import') }}" method="POST" enctype="multipart/form-data" class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-6 gap-3 items-end text-xs">
            @csrf
            <div>
                <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Bank *</label>
                <select name="bank_code" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="BCA">Bank BCA</option>
                    <option value="MANDIRI">Bank Mandiri</option>
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Rekening Sistem</label>
                <select name="account_id" class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="">-- Otomatis Deteksi Bank --</option>
                    @foreach($accounts as $acc)
                        <option value="{{ $acc->id }}">{{ $acc->name }} ({{ $acc->bank }})</option>
                    @endforeach
                </select>
            </div>
            <div>
                <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Dari Tanggal *</label>
                <input type="date" name="date_from" value="{{ now()->startOfMonth()->toDateString() }}" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">Sampai Tanggal *</label>
                <input type="date" name="date_to" value="{{ now()->toDateString() }}" required class="w-full h-10 px-3 rounded-xl border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold text-slate-600 dark:text-slate-300 mb-1">File Mutasi (CSV/XLSX) *</label>
                <input type="file" name="statement_file" accept=".csv,.txt,.xlsx,.xls" required class="w-full text-[11px]">
            </div>
            <div>
                <button type="submit" class="btn-apple-filled w-full h-10 justify-center cursor-pointer">
                    <i data-lucide="upload-cloud" class="w-4 h-4"></i>
                    <span>Upload &amp; Auto-Match</span>
                </button>
            </div>
        </form>
    </div>

    <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">
        <!-- Batch List -->
        <div class="lg:col-span-4 rounded-2xl bg-white dark:bg-[#1C1C1E] p-4 border border-black/[0.06] dark:border-white/10 space-y-3">
            <h3 class="text-xs font-bold uppercase tracking-wider text-slate-400">Riwayat Batch Rekonsiliasi</h3>
            <div class="space-y-2">
                @forelse($batches as $b)
                    <a href="{{ route('finance.cash-bank.recon.index', ['batch_id' => $b->id]) }}"
                       class="block p-3 rounded-xl border text-xs transition-all {{ $activeBatch && $activeBatch->id === $b->id ? 'border-[#0284c7] bg-sky-50/70 dark:bg-sky-950/30' : 'border-black/[0.06] dark:border-white/10 hover:bg-black/[0.02]' }}">
                        <div class="flex items-center justify-between font-bold">
                            <span>{{ $b->bank_code }} • {{ $b->filename }}</span>
                            <span class="font-mono text-[10px]">{{ $b->matched_count }}/{{ $b->total_lines }}</span>
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Periode: {{ $b->date_from->format('d/m/Y') }} - {{ $b->date_to->format('d/m/Y') }}</div>
                        <div class="text-[10px] mt-1 font-mono text-emerald-600">Matched: {{ $b->matched_count }} • Unmatched: {{ $b->unmatched_count }}</div>
                    </a>
                @empty
                    <div class="text-xs text-slate-400 py-6 text-center">Belum ada mutasi rekening koran diunggah.</div>
                @endforelse
            </div>
        </div>

        <!-- Active Batch Lines -->
        <div class="lg:col-span-8 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/10 overflow-hidden">
            @if($activeBatch)
                <div class="p-4 border-b border-black/[0.06] dark:border-white/10 flex flex-wrap items-center justify-between gap-2">
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Hasil Rekonsiliasi: {{ $activeBatch->bank_code }} ({{ $activeBatch->date_from->format('d/m/Y') }} – {{ $activeBatch->date_to->format('d/m/Y') }})</h3>
                        <p class="text-[11px] text-slate-500">Kredit: Rp {{ number_format((float) $activeBatch->total_credit_idr, 0, ',', '.') }} • Debit: Rp {{ number_format((float) $activeBatch->total_debit_idr, 0, ',', '.') }}</p>
                    </div>
                    <a href="{{ route('finance.cash-bank.recon.export', $activeBatch->id) }}" class="btn-apple-gray !h-8 text-xs">Download CSV Laporan</a>
                </div>
                <div class="overflow-x-auto">
                    <table class="w-full text-left text-xs">
                        <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-[10px] font-bold uppercase text-slate-500">
                            <tr>
                                <th class="p-3">Tgl</th>
                                <th class="p-3">Keterangan Bank</th>
                                <th class="p-3 text-right">Mutasi</th>
                                <th class="p-3">Status Match</th>
                                <th class="p-3">Pencocokan Sistem</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.05]">
                            @foreach($activeBatch->lines as $line)
                                <tr>
                                    <td class="p-3 font-mono whitespace-nowrap">{{ $line->trx_date->format('d/m/Y') }}</td>
                                    <td class="p-3">{{ $line->description }}</td>
                                    <td class="p-3 text-right font-mono font-bold tabular-nums {{ $line->direction === 'CR' ? 'text-emerald-600' : 'text-rose-600' }}">
                                        {{ $line->direction === 'CR' ? '+' : '-' }}Rp {{ number_format((float) $line->amount_idr, 0, ',', '.') }}
                                    </td>
                                    <td class="p-3">
                                        <span class="px-2 py-0.5 rounded-full text-[10px] font-bold {{ str_contains($line->match_status, 'MATCHED') ? 'bg-emerald-100 text-emerald-700' : 'bg-amber-100 text-amber-700' }}">
                                            {{ $line->match_status }}
                                        </span>
                                    </td>
                                    <td class="p-3">
                                        @if($line->matched_trx_id)
                                            <div class="text-[11px] text-slate-600 dark:text-slate-300">{{ $line->matched_ref_label }}</div>
                                            <form action="{{ route('finance.cash-bank.recon.unmatch', $line->id) }}" method="POST" class="inline">
                                                @csrf
                                                <button type="submit" class="text-[10px] text-rose-600 hover:underline cursor-pointer">Unmatch</button>
                                            </form>
                                        @else
                                            <form action="{{ route('finance.cash-bank.recon.match', $line->id) }}" method="POST" class="flex items-center gap-1">
                                                @csrf
                                                <select name="trx_id" required class="text-[10px] px-2 py-1 rounded border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] max-w-[180px]">
                                                    <option value="">-- Pilih Mutasi Sistem --</option>
                                                    @foreach($unreconciledSystemTrx as $ut)
                                                        <option value="{{ $ut->id }}">{{ $ut->trx_date?->format('d/m') }} | Rp {{ number_format((float) $ut->amount, 0, ',', '.') }} | {{ \Illuminate\Support\Str::limit($ut->description, 25) }}</option>
                                                    @endforeach
                                                </select>
                                                <button type="submit" class="px-2 py-1 rounded bg-[#0284c7] text-white text-[10px] font-bold cursor-pointer">Match</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @else
                <div class="p-10 text-center text-xs text-slate-400">Pilih batch rekonsiliasi atau unggah file mutasi BCA/Mandiri di atas.</div>
            @endif
        </div>
    </div>
</div>
@endsection

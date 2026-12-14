@extends('layouts.app')

@section('title', 'Impor Arsip Dokumen Massal & Ekstraksi OCR')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Unggah Arsip Massal & OCR"
        subtitle="Unggah arsip dokumen massal (PDF/ZIP) untuk pemindaian OCR dan migrasi tahap proyek historis."
        badge="Batch OCR"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Dokumen & Pabean', 'url' => route('core.document.index')],
            ['label' => 'Unggah Arsip Massal'],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Shipment Orders</span>
            </a>
        </x-slot>
    </x-module-header>

    <!-- Unified Seamless Metric Strip -->
    <section aria-label="Ringkasan batch dokumen"
             class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Batch Unggahan</div>
                <div class="text-[24px] font-semibold tabular-nums text-black dark:text-white mt-1">{{ number_format($stats['total_batches']) }}</div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">Sesi pemrosesan batch</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Total Berkas Dipindai</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['total_files_processed'] ?? 0) > 0 ? 'text-[#0284c7] dark:text-[#0A84FF]' : 'text-black dark:text-white' }}">{{ number_format($stats['total_files_processed']) }}</div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">Invoice, B/L, PL, PIB</div>
            </div>
            <div class="p-4 sm:p-5">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Menunggu Review Staf</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['pending_review_docs'] ?? 0) > 0 ? 'text-amber-600 dark:text-amber-400' : 'text-black dark:text-white' }}">{{ number_format($stats['pending_review_docs']) }}</div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">Antrean verifikasi form</div>
            </div>
            <div class="p-4 sm:p-5 border-l border-black/[0.06] dark:border-white/[0.08] lg:border-l-0">
                <div class="text-[12px] font-medium text-black/55 dark:text-white/55">Telah Diterapkan</div>
                <div class="text-[24px] font-semibold tabular-nums mt-1 {{ ($stats['applied_docs'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-black dark:text-white' }}">{{ number_format($stats['applied_docs']) }}</div>
                <div class="text-[11px] text-black/50 dark:text-white/50 mt-0.5">Tersambung ke proyek aktif</div>
            </div>
        </div>
    </section>

    <!-- Area Unggah Massal -->
    @canany(['document.create', 'document.edit'])
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6">
        <h2 class="text-[15px] font-semibold text-black dark:text-white mb-1">Unggah Dokumen Massal Baru</h2>
        <p class="text-[12px] text-black/55 dark:text-white/55 mb-4">
            Pilih beberapa dokumen (PDF, gambar, Excel) atau seret arsip ZIP kepabeanan ke area di bawah ini.
        </p>

        <form action="{{ route('core.import.store') }}" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf

            <div class="grid grid-cols-1 md:grid-cols-3 gap-4">
                <div>
                    <label for="batch_type" class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Tipe Kepabeanan <span class="text-rose-500">*</span></label>
                    <select id="batch_type" name="type" required class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                        <option value="" {{ old('type') ? '' : 'selected' }}>-- Wajib Pilih: Impor atau Ekspor --</option>
                        <option value="IMPORT" {{ old('type') === 'IMPORT' ? 'selected' : '' }}>IMPOR (BC 2.0 / PIB)</option>
                        <option value="EXPORT" {{ old('type') === 'EXPORT' ? 'selected' : '' }}>EKSPOR (BC 3.0 / PEB)</option>
                    </select>
                    @error('type')
                        <p class="mt-1 text-[11px] text-rose-500">{{ $message }}</p>
                    @enderror
                </div>

                <div>
                    <label for="batch_client_id" class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Pilih Klien Importir/Eksportir (Opsional)</label>
                    <select id="batch_client_id" name="client_id" class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                        <option value="">-- Pilih Klien --</option>
                        @foreach($clients as $c)
                            <option value="{{ $c->id }}" {{ old('client_id') == $c->id ? 'selected' : '' }}>{{ $c->name }} (NPWP: {{ $c->npwp }})</option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label for="batch_notes" class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Catatan Batch / Keterangan Arsip</label>
                    <input id="batch_notes" type="text" name="notes" value="{{ old('notes') }}" placeholder="Contoh: Arsip Pengapalan Q3 2026" class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                </div>
            </div>

            <!-- Drop Zone -->
            <div class="border-2 border-dashed border-black/15 dark:border-white/15 hover:border-[#0284c7] rounded-2xl p-6 sm:p-8 text-center transition-colors bg-black/[0.015] dark:bg-white/[0.02] flex flex-col items-center justify-center cursor-pointer"
                 onclick="document.getElementById('batchFileInput').click()">
                <i data-lucide="upload-cloud" class="w-10 h-10 text-[#0284c7] dark:text-[#0A84FF] mb-2.5"></i>
                <p class="text-[13px] font-semibold text-black dark:text-white">Klik untuk memilih berkas atau seret berkas ke sini</p>
                <p class="text-[12px] text-black/50 dark:text-white/50 mt-1">Mendukung multi-berkas PDF, gambar, scan, atau arsip ZIP (Maks. 50 MB per berkas)</p>
                <input type="file" id="batchFileInput" name="files[]" multiple required class="hidden" onchange="document.getElementById('selectedFilesCount').innerText = this.files.length + ' berkas terpilih siap diunggah.'">
                <span id="selectedFilesCount" class="text-[12px] font-medium text-[#0284c7] dark:text-[#0A84FF] mt-2"></span>
            </div>

            <div class="flex justify-end">
                <button type="submit" class="btn-apple-filled !h-9 px-5 text-xs">
                    <i data-lucide="check" class="w-4 h-4 shrink-0"></i>
                    <span>Mulai Ekstraksi Batch</span>
                </button>
            </div>
        </form>
    </div>
    @endcanany

    <!-- Riwayat Batch Unggahan -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <h2 class="text-[15px] font-semibold text-black dark:text-white">Daftar Batch Import Dokumen</h2>
            <span class="text-[12px] text-black/50 dark:text-white/50 hidden sm:inline">Diurutkan berdasarkan terbaru</span>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-[13px]">
                <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-5 py-3">Nomor Batch</th>
                        <th class="px-5 py-3">Tipe</th>
                        <th class="px-5 py-3">Waktu Unggah</th>
                        <th class="px-5 py-3">Klien Target</th>
                        <th class="px-5 py-3 text-center">Jumlah Berkas</th>
                        <th class="px-5 py-3 text-center">Status</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($batches as $b)
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <td class="px-5 py-3.5 font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] whitespace-nowrap">
                            <a href="{{ route('core.import.show', $b->id) }}" class="hover:underline">{{ $b->batch_no }}</a>
                        </td>
                        <td class="px-5 py-3.5 whitespace-nowrap">
                            @if($b->type === 'EXPORT')
                                <span class="text-[12px] font-mono font-semibold text-indigo-600 dark:text-indigo-400">EKSPOR · BC 3.0</span>
                            @elseif($b->type === 'IMPORT')
                                <span class="text-[12px] font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF]">IMPOR · BC 2.0</span>
                            @else
                                <span class="text-[12px] text-black/45 dark:text-white/45">-</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-black/75 dark:text-white/75 tabular-nums whitespace-nowrap">
                            {{ $b->created_at->format('d M Y H:i') }}
                            <span class="block text-[11px] text-black/50 dark:text-white/50">oleh {{ $b->uploader?->name ?? 'System' }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-black/85 dark:text-white/85">
                            {{ $b->client?->name ?? 'Deteksi Campuran' }}
                        </td>
                        <td class="px-5 py-3.5 text-center tabular-nums">
                            <span class="font-semibold text-black dark:text-white">{{ $b->processed_files }}</span> / {{ $b->total_files }}
                            <span class="block text-[11px] text-emerald-600 dark:text-emerald-400 font-medium">{{ $b->success_count }} Sukses</span>
                        </td>
                        <td class="px-5 py-3.5 text-center">
                            @if($b->status === 'COMPLETED')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Selesai
                                </span>
                            @elseif($b->status === 'DRAFT')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/12 text-amber-700 dark:text-amber-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    Draft
                                </span>
                            @elseif($b->status === 'PROCESSING')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-sky-500/12 text-sky-700 dark:text-sky-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-sky-500"></span>
                                    Memproses
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-500/12 text-rose-700 dark:text-rose-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-rose-500"></span>
                                    {{ $b->status }}
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <a href="{{ route('core.import.show', $b->id) }}" class="btn-apple-tinted !min-h-[32px] !h-8 !px-3 !text-xs">
                                    <span>Buka Batch</span>
                                    <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                                </a>
                                @if(auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))
                                    <x-action-menu :width="190" title="Opsi Batch">
                                        <form action="{{ route('core.import.destroy', $b->id) }}" method="POST"
                                              onsubmit="return confirmSweetAlert(event, 'Hapus draft batch {{ $b->batch_no }} beserta seluruh aset berkas fisiknya?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" role="menuitem" class="action-menu-item-danger" title="Hapus Draft Batch &amp; Aset Berkas">
                                                <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Hapus Draft</span>
                                            </button>
                                        </form>
                                    </x-action-menu>
                                @endif
                            </div>
                        </td>
                    </tr>
                    @empty
                    <tr>
                        <td colspan="7" class="px-6 py-12 text-center text-black/50 dark:text-white/50">
                            Belum ada batch import yang diunggah. Unggah berkas dokumen pertama Anda di atas.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($batches->hasPages())
        <div class="px-5 py-4 border-t border-black/[0.06] dark:border-white/[0.08]">
            {{ $batches->links() }}
        </div>
        @endif
    </div>

    <!-- Antrean Persetujuan Lompat Tahap -->
    @if(isset($pendingJumpRequests) && $pendingJumpRequests->isNotEmpty())
    <div id="jump-requests" class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">Persetujuan Lompat Tahap</h2>
                <p class="text-[12px] text-black/55 dark:text-white/55 mt-0.5">Permintaan entry stage historis yang memerlukan persetujuan pimpinan.</p>
            </div>
            <span class="px-2.5 py-1 rounded-full text-[11px] font-semibold bg-amber-500/12 text-amber-700 dark:text-amber-300 shrink-0 tabular-nums">
                {{ $pendingJumpRequests->count() }} Menunggu Approval
            </span>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-[13px]">
                <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-5 py-3">Proyek</th>
                        <th class="px-5 py-3">Dari &rarr; Tujuan</th>
                        <th class="px-5 py-3">Perlakuan Keuangan</th>
                        <th class="px-5 py-3">Pemohon &amp; Alasan</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @foreach($pendingJumpRequests as $jr)
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02]">
                        <td class="px-5 py-3.5 font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] whitespace-nowrap">
                            {{ $jr->shipment?->project_no ?? $jr->shipment_id }}
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="text-black/60 dark:text-white/60">{{ $jr->from_stage }}</span>
                            &rarr;
                            <span class="font-semibold text-black dark:text-white">{{ $jr->to_stage }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-xs font-mono text-black/75 dark:text-white/75">
                            {{ $jr->financial_treatment }}
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="block font-medium text-black dark:text-white">{{ $jr->requester?->name ?? 'Staf' }}</span>
                            <span class="block text-[11px] text-black/55 dark:text-white/55">{{ $jr->reason }}</span>
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            @if(auth()->user()?->isSuperAdmin() || auth()->user()?->hasPermission('document.approve'))
                                <div class="inline-flex items-center gap-1.5">
                                    <form action="{{ route('core.import.jump-requests.approve', $jr->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="min-h-[32px] h-8 px-3 rounded-lg text-xs font-semibold bg-emerald-600 hover:bg-emerald-700 text-white transition-colors cursor-pointer">
                                            Setujui
                                        </button>
                                    </form>
                                    <form action="{{ route('core.import.jump-requests.reject', $jr->id) }}" method="POST" class="inline">
                                        @csrf
                                        <button type="submit" class="min-h-[32px] h-8 px-3 rounded-lg text-xs font-semibold bg-rose-500/12 hover:bg-rose-500/20 text-rose-700 dark:text-rose-300 transition-colors cursor-pointer">
                                            Tolak
                                        </button>
                                    </form>
                                </div>
                            @else
                                <span class="text-[11px] text-black/50 dark:text-white/50 italic">Menunggu Supervisor Dokumen / Pimpinan</span>
                            @endif
                        </td>
                    </tr>
                    @endforeach
                </tbody>
            </table>
        </div>
    </div>
    @endif

</div>
@endsection

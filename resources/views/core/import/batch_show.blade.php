@extends('layouts.app')

@section('title', 'Detail Batch ' . $batch->batch_no)

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    @php
        $batchBadge = $documents->count() . ' Dokumen Logis' . ($batch->type === 'EXPORT' ? ' · EKSPOR (BC 3.0)' : ($batch->type === 'IMPORT' ? ' · IMPOR (BC 2.0)' : ''));
    @endphp
    <x-module-header
        :title="'Batch: ' . $batch->batch_no"
        :subtitle="'Diunggah oleh ' . ($batch->uploader?->name ?? 'System') . ' pada ' . $batch->created_at->format('d M Y H:i') . ' · Status: ' . $batch->status"
        :badge="$batchBadge"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Unggah Arsip Massal', 'url' => route('core.import.index')],
            ['label' => $batch->batch_no],
        ]"
    >
        <x-slot name="actions">
            <a href="{{ route('core.import.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Daftar Batch</span>
            </a>

            @if(auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))
                <x-action-menu label="Lainnya" size="md" :width="210" title="Opsi Batch">
                    <form action="{{ route('core.import.destroy', $batch->id) }}" method="POST"
                          onsubmit="return confirmSweetAlert(event, 'Hapus draft batch {{ $batch->batch_no }} beserta seluruh aset berkas fisiknya?');">
                        @csrf
                        @method('DELETE')
                        <button type="submit" role="menuitem" class="action-menu-item-danger">
                            <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                            <span>Hapus Draft Batch</span>
                        </button>
                    </form>
                </x-action-menu>
            @endif
        </x-slot>
    </x-module-header>

    <!-- Daftar Dokumen Logis Hasil Ekstraksi -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="px-5 py-4 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between">
            <div>
                <h2 class="text-[15px] font-semibold text-black dark:text-white">Dokumen Hasil Ekstraksi &amp; Antrean Review</h2>
                <p class="text-[12px] text-black/55 dark:text-white/55 mt-0.5">Tinjau field form terisi otomatis dan bandingkan dengan dokumen PDF sumber.</p>
            </div>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left text-[13px]">
                <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 text-[11px] font-semibold border-b border-black/[0.06] dark:border-white/[0.08]">
                    <tr>
                        <th class="px-5 py-3">Nama Berkas Sumber</th>
                        <th class="px-5 py-3">Tipe Terdeteksi</th>
                        <th class="px-5 py-3">Kunci Kargo (B/L / Invoice)</th>
                        <th class="px-5 py-3 text-center">Status Review</th>
                        <th class="px-5 py-3 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($documents as $doc)
                    @php
                        $blField = $doc->fields->where('field_key', 'nomor_bl_awb')->first();
                        $invField = $doc->fields->where('field_key', 'nomor_invoice')->first();
                    @endphp
                    <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                        <td class="px-5 py-3.5">
                            <span class="font-medium text-black dark:text-white block">{{ $doc->file?->original_name }}</span>
                            <span class="text-[11px] text-black/50 dark:text-white/50 tabular-nums">{{ $doc->file?->file_size_kb }} KB &middot; SHA: {{ substr($doc->file?->file_hash ?? '', 0, 8) }}...</span>
                        </td>
                        <td class="px-5 py-3.5">
                            <span class="font-mono font-semibold text-[12px] text-[#0284c7] dark:text-[#0A84FF]">
                                {{ $doc->document_type }}
                            </span>
                            <span class="block text-[11px] text-emerald-600 dark:text-emerald-400 font-medium tabular-nums mt-0.5">
                                Akurasi: {{ number_format($doc->file?->type_confidence ?? 95, 1) }}%
                            </span>
                        </td>
                        <td class="px-5 py-3.5 font-mono text-[12px]">
                            @if($blField)
                                <span class="block text-black dark:text-white font-semibold">B/L: {{ $blField->effective_value }}</span>
                            @endif
                            @if($invField)
                                <span class="block text-black/65 dark:text-white/65">INV: {{ $invField->effective_value }}</span>
                            @endif
                            @if(!$blField && !$invField)
                                <span class="text-black/40 dark:text-white/40 italic">Belum terpetakan</span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-center">
                            @if($doc->review_status === 'APPROVED')
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-500/12 text-emerald-700 dark:text-emerald-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-emerald-500"></span>
                                    Disetujui
                                </span>
                            @else
                                <span class="inline-flex items-center gap-1.5 px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-amber-500/12 text-amber-700 dark:text-amber-300">
                                    <span class="w-1.5 h-1.5 rounded-full bg-amber-500"></span>
                                    Perlu Review
                                </span>
                            @endif
                        </td>
                        <td class="px-5 py-3.5 text-right whitespace-nowrap">
                            <div class="inline-flex items-center gap-1.5">
                                <a href="{{ route('core.import.review', $doc->id) }}" class="btn-apple-filled !min-h-[32px] !h-8 !px-3 !text-xs">
                                    <span>Review Layar Terbagi</span>
                                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                </a>
                                @if(auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete']))
                                    <x-action-menu :width="190" title="Opsi Dokumen">
                                        <form action="{{ route('core.import.doc.destroy', $doc->id) }}" method="POST"
                                              onsubmit="return confirmSweetAlert(event, 'Hapus draft dokumen ini beserta file aset fisiknya?');">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" role="menuitem" class="action-menu-item-danger" title="Hapus Draft Dokumen &amp; File Aset">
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
                        <td colspan="5" class="px-6 py-12 text-center text-black/50 dark:text-white/50">
                            Tidak ada dokumen yang ditemukan dalam batch ini.
                        </td>
                    </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

</div>
@endsection

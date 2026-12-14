@extends('layouts.app')

@section('title', 'Kamus HS Code Klien')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="{ openAddModal: false }">
    <x-module-header
        title="Kamus HS Code Klien"
        subtitle="Referensi pos tarif HS Code per importir dan eksportir untuk mempercepat penyusunan draft PIB/PEB."
        :breadcrumbs="[
            ['label' => 'Master Data', 'url' => route('core.tracking.index')],
            ['label' => 'Kamus HS Code Klien'],
        ]"
    >
        <x-slot name="actions">
            @can('document.edit')
            <button type="button" @click="openAddModal = true" class="btn-apple-filled !h-9 !px-4 !text-xs">
                <i data-lucide="plus-circle" class="w-4 h-4 shrink-0"></i>
                <span>Tambah Referensi Klien</span>
            </button>
            @endcan
        </x-slot>
    </x-module-header>

    <!-- Filter Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 sm:p-5 border border-black/[0.06] dark:border-white/[0.08]">
        <form method="GET" action="{{ route('core.client-hs-codes.index') }}" class="grid grid-cols-1 sm:grid-cols-3 gap-3 items-end">
            <div>
                <label for="hs_filter_client" class="block text-[11px] font-semibold text-black/65 dark:text-white/65 mb-1">Pilih Klien</label>
                <select id="hs_filter_client" name="client_id" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30 focus:outline-none">
                    <option value="">-- Semua Klien --</option>
                    @foreach($clients as $c)
                        <option value="{{ $c->id }}" {{ request('client_id') == $c->id ? 'selected' : '' }}>
                            {{ $c->nama_perusahaan }}
                        </option>
                    @endforeach
                </select>
            </div>

            <div>
                <label for="hs_filter_search" class="block text-[11px] font-semibold text-black/65 dark:text-white/65 mb-1">Cari Uraian / Nomor HS</label>
                <div class="relative">
                    <input id="hs_filter_search" type="text" name="search" value="{{ request('search') }}" placeholder="Ketik kata kunci atau HS Code..." class="w-full min-h-[44px] sm:min-h-[38px] pl-9 pr-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30 focus:outline-none">
                    <i data-lucide="search" class="w-3.5 h-3.5 text-black/40 dark:text-white/40 absolute left-3 top-1/2 -translate-y-1/2"></i>
                </div>
            </div>

            <div class="flex items-center gap-2">
                <button type="submit" class="btn-apple-filled flex-1 !h-9 text-xs">
                    <i data-lucide="filter" class="w-3.5 h-3.5"></i>
                    <span>Terapkan Filter</span>
                </button>
                <a href="{{ route('core.client-hs-codes.index') }}" class="btn-apple-gray !h-9 !px-3 text-xs" aria-label="Reset filter" title="Reset filter">
                    <i data-lucide="rotate-ccw" class="w-3.5 h-3.5"></i>
                </a>
            </div>
        </form>
    </div>

    <!-- Tabel Daftar Kamus HS Code Klien -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5 border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-3">
            <div>
                <h2 class="text-sm font-semibold text-black dark:text-white">Database Referensi Tarif Klien</h2>
                <p class="text-xs text-black/55 dark:text-white/55">Pos tarif, perizinan lartas, dan spesifikasi barang klien</p>
            </div>
            <span class="text-xs font-mono tabular-nums text-black/55 dark:text-white/55 shrink-0">
                {{ $records->total() }} Referensi
            </span>
        </div>

        <div class="table-responsive overflow-x-auto">
            <table class="w-full text-left border-collapse text-xs">
                <thead>
                    <tr class="border-b border-black/[0.06] dark:border-white/[0.08] bg-black/[0.02] dark:bg-white/[0.03] text-[11px] font-semibold text-black/55 dark:text-white/55">
                        <th class="py-3 px-4">Klien / Perusahaan</th>
                        <th class="py-3 px-4">HS Code &amp; Uraian Klien</th>
                        <th class="py-3 px-4">Spesifikasi Teknis</th>
                        <th class="py-3 px-4 text-right">Tarif (BM / PPN / PPh)</th>
                        <th class="py-3 px-4">Regulasi &amp; Lartas</th>
                        <th class="py-3 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06] text-black/80 dark:text-white/80">
                    @forelse($records as $rec)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4">
                                <span class="font-semibold text-black dark:text-white">{{ $rec->client->nama_perusahaan ?? '-' }}</span>
                                <div class="text-[11px] text-black/50 dark:text-white/50">Asal: {{ $rec->negara_asal_default ?? 'CN' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] text-xs">
                                    {{ $rec->hsCode->code ?? '-' }}
                                </div>
                                <div class="font-medium text-black/85 dark:text-white/85 mt-0.5 max-w-xs truncate" title="{{ $rec->uraian_barang_client }}">
                                    {{ $rec->uraian_barang_client }}
                                </div>
                            </td>
                            <td class="py-3 px-4 text-black/55 dark:text-white/55 max-w-xs truncate" title="{{ $rec->spesifikasi_teknis ?? '-' }}">
                                {{ $rec->spesifikasi_teknis ?? '-' }}
                            </td>
                            <td class="py-3 px-4 text-right font-mono tabular-nums text-[11px] whitespace-nowrap">
                                BM {{ $rec->tarif_bm_persen }}% &middot; PPN {{ $rec->tarif_ppn_persen }}% &middot; PPh {{ $rec->tarif_pph_persen }}%
                            </td>
                            <td class="py-3 px-4">
                                @if($rec->catatan_lartas)
                                    <span class="inline-flex items-center gap-1.5 text-[11px] font-medium text-rose-700 dark:text-rose-300 bg-rose-500/12 px-2.5 py-0.5 rounded-full">
                                        <i data-lucide="alert-triangle" class="w-3 h-3 shrink-0" aria-hidden="true"></i>
                                        <span>{{ Str::limit($rec->catatan_lartas, 40) }}</span>
                                    </span>
                                @else
                                    <span class="text-[11px] text-black/50 dark:text-white/50">Bebas Lartas</span>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-right">
                                @can('document.edit')
                                <form action="{{ route('core.client-hs-codes.destroy', $rec->id) }}" method="POST" data-confirm="Apakah Anda yakin ingin menghapus referensi HS Code ini?" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="min-w-[36px] min-h-[36px] inline-flex items-center justify-center rounded-lg text-black/45 dark:text-white/45 hover:text-rose-600 dark:hover:text-rose-400 hover:bg-rose-500/10 transition-colors cursor-pointer" aria-label="Hapus Referensi" title="Hapus Referensi">
                                        <i data-lucide="trash-2" class="w-4 h-4"></i>
                                    </button>
                                </form>
                                @endcan
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-10 text-center text-black/50 dark:text-white/50">
                                <i data-lucide="book-open" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <div>Belum ada kamus HS Code tersimpan untuk klien ini.</div>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>

        @if($records->hasPages())
            <div class="p-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                {{ $records->links() }}
            </div>
        @endif
    </div>

    <!-- Modal Tambah Referensi HS Code Klien -->
    @can('document.edit')
    <div x-show="openAddModal" x-cloak @keydown.escape.window="openAddModal = false" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Tambah Preseden HS Code Klien">
        <div @click="openAddModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-lg bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[22px] border border-black/10 dark:border-white/10 shadow-2xl flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="flex items-center gap-2.5">
                    <span class="p-2 rounded-xl bg-[#0284c7]/10 text-[#0284c7] dark:text-[#0A84FF]">
                        <i data-lucide="book-plus" class="w-4 h-4"></i>
                    </span>
                    <h3 class="text-sm font-bold text-black dark:text-white">Tambah Preseden HS Code Klien</h3>
                </div>
                <button type="button" @click="openAddModal = false" aria-label="Tutup" class="min-w-[44px] min-h-[44px] sm:min-w-[36px] sm:min-h-[36px] rounded-xl text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white hover:bg-black/5 dark:hover:bg-white/10 flex items-center justify-center cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('core.client-hs-codes.store') }}" method="POST" class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">
                @csrf
                <div>
                    <label for="add_hs_client_id" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Pilih Klien / Importir <span class="text-rose-500">*</span></label>
                    <select id="add_hs_client_id" name="client_id" required class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                        <option value="">-- Pilih Perusahaan Klien --</option>
                        @foreach($clients as $c)
                            <option value="{{ $c->id }}">{{ $c->nama_perusahaan }}</option>
                        @endforeach
                    </select>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_hs_master_id" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Pilih dari Master HS Code</label>
                        <select id="add_hs_master_id" name="hs_code_id" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                            <option value="">-- Atau Ketik Manual di Kanan --</option>
                            @foreach($masterHsCodes as $mhs)
                                <option value="{{ $mhs->id }}">{{ $mhs->code }} - {{ Str::limit($mhs->description, 25) }}</option>
                            @endforeach
                        </select>
                    </div>

                    <div>
                        <label for="add_hs_manual" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Nomor HS Manual (Jika Baru)</label>
                        <input id="add_hs_manual" type="text" name="hs_code_manual" placeholder="Misal: 8471.30.20" class="w-full px-3 py-2 text-xs font-mono rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                </div>

                <div>
                    <label for="add_hs_uraian" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Uraian Barang Khusus Klien <span class="text-rose-500">*</span></label>
                    <textarea id="add_hs_uraian" name="uraian_barang_client" required rows="2" placeholder="Nama dagang atau deskripsi produk pada Invoice / Packing List klien..." class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="add_hs_spek" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Spesifikasi Teknis / Tipe</label>
                        <input id="add_hs_spek" type="text" name="spesifikasi_teknis" placeholder="Misal: Brand XYZ, Model 2026" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                    <div>
                        <label for="add_hs_negara" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Negara Asal Default (Kode ISO)</label>
                        <input id="add_hs_negara" type="text" name="negara_asal_default" value="CN" placeholder="Misal: CN, JP, US, SG" class="w-full px-3 py-2 text-xs font-mono uppercase rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="add_hs_bm" class="block text-[11px] font-semibold text-black/75 dark:text-white/75 mb-1">Tarif BM (%)</label>
                        <input id="add_hs_bm" type="number" step="any" name="tarif_bm_persen" value="0" class="w-full px-3 py-2 text-xs tabular-nums rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                    <div>
                        <label for="add_hs_ppn" class="block text-[11px] font-semibold text-black/75 dark:text-white/75 mb-1">Tarif PPN (%)</label>
                        <input id="add_hs_ppn" type="number" step="any" name="tarif_ppn_persen" value="11" class="w-full px-3 py-2 text-xs tabular-nums rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                    <div>
                        <label for="add_hs_pph" class="block text-[11px] font-semibold text-black/75 dark:text-white/75 mb-1">Tarif PPh (%)</label>
                        <input id="add_hs_pph" type="number" step="any" name="tarif_pph_persen" value="2.5" class="w-full px-3 py-2 text-xs tabular-nums rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                    </div>
                </div>

                <div>
                    <label for="add_hs_lartas" class="block text-xs font-semibold text-black/75 dark:text-white/75 mb-1">Catatan Lartas / Dokumen Perizinan</label>
                    <input id="add_hs_lartas" type="text" name="catatan_lartas" placeholder="Misal: LS Surveyor, Persetujuan Impor (PI), Karantina" class="w-full px-3 py-2 text-xs rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white focus:ring-2 focus:ring-[#0284c7]/30">
                </div>

                <div class="pt-3 flex items-center justify-end gap-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="openAddModal = false" class="btn-apple-gray !h-9 px-4 text-xs">
                        Batal
                    </button>
                    <button type="submit" class="btn-apple-filled !h-9 px-4 text-xs">
                        <i data-lucide="check" class="w-3.5 h-3.5"></i>
                        <span>Simpan ke Kamus</span>
                    </button>
                </div>
            </form>
        </div>
    </div>
    @endcan
</div>
@endsection
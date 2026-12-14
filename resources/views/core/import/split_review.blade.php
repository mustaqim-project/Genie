@extends('layouts.app')

@section('title', 'Review Layar Terbagi - ' . $document->file?->original_name)

@section('content')
<script>
window.splitScreenReview = function splitScreenReview() {
    return {
        showJumpModal: false,
        activeFieldId: null,
        activeBoundingBox: null,

        setActiveField(fieldId, box) {
            this.activeFieldId = fieldId;
            this.activeBoundingBox = box;
        },

        getBoxStyle() {
            if (!this.activeBoundingBox) return '';
            const b = this.activeBoundingBox;
            return `left: ${b.x}px; top: ${b.y}px; width: ${b.width}px; height: ${b.height}px;`;
        },

        async saveField(fieldId) {
            const inputEl = this.$refs['field_' + fieldId];
            if (!inputEl) return;

            const val = inputEl.value;

            try {
                const res = await fetch(`/core/import/fields/${fieldId}/update`, {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({ corrected_value: val })
                });

                const data = await res.json();
                if (data.status === 'success') {
                    if (window.SwalToast) {
                        window.SwalToast.fire({ icon: 'success', title: 'Koreksi berhasil disimpan!' });
                    }
                }
            } catch (err) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan',
                    text: 'Gagal menyimpan koreksi field.',
                    confirmButtonColor: '#0284c7'
                });
            }
        }
    };
};

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('splitScreenReview', window.splitScreenReview);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('splitScreenReview', window.splitScreenReview);
}
</script>

<div x-data="splitScreenReview()" class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        :title="$document->file?->original_name ?? 'Review Layar Terbagi'"
        :subtitle="'Batch: ' . ($document->batch?->batch_no ?? '-')"
        :badge="$document->document_type"
        badge-tone="sky"
        :breadcrumbs="[
            ['label' => 'Unggah Arsip Massal', 'url' => route('core.import.index')],
            ['label' => $document->batch?->batch_no ?? 'Batch', 'url' => route('core.import.show', $document->batch_id)],
            ['label' => 'Review Layar Terbagi'],
        ]"
    >
        <x-slot name="actions">
            @canany(['document.create', 'document.edit'])
            @if($document->shipment_id)
            <button type="button" @click="showJumpModal = true" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="bar-chart-2" class="w-3.5 h-3.5 text-[#FF9500] shrink-0"></i>
                <span>Mulai dari Tahap Operasional</span>
            </button>
            @endif

            <form action="{{ route('core.import.apply', $document->id) }}" method="POST">
                @csrf
                <button type="submit" class="btn-apple-filled !h-9 !px-4 !text-xs">
                    <i data-lucide="check" class="w-3.5 h-3.5 shrink-0"></i>
                    <span>Terapkan ke Proyek</span>
                </button>
            </form>
            @endcanany
        </x-slot>
    </x-module-header>

    <!-- Split-Screen Grid Layout (50% Kiri : 50% Kanan) -->
    <div class="grid grid-cols-1 lg:grid-cols-12 gap-4 items-start">

        <!-- PANEL KIRI: Form Ekstraksi Otomatis (6 Kolom) -->
        <div class="lg:col-span-6 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-4 lg:max-h-[82vh] overflow-y-auto custom-scrollbar">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div>
                    <h2 class="text-[14px] font-semibold text-black dark:text-white">Formulir Hasil Ekstraksi Otomatis</h2>
                    <p class="text-[11px] text-black/55 dark:text-white/55">Klik field untuk melihat posisi koordinat teks pada PDF sumber.</p>
                </div>
                <div class="flex flex-wrap items-center gap-2 text-[11px]">
                    <span class="inline-flex items-center gap-1 text-emerald-700 dark:text-emerald-400 font-medium">&ge;90% Tinggi</span>
                    <span class="text-black/25 dark:text-white/25">&middot;</span>
                    <span class="inline-flex items-center gap-1 text-amber-700 dark:text-amber-400 font-medium">70-89% Sedang</span>
                    <span class="text-black/25 dark:text-white/25">&middot;</span>
                    <span class="inline-flex items-center gap-1 text-[#0284c7] dark:text-[#0A84FF] font-medium">Diedit</span>
                </div>
            </div>

            <!-- Daftar Field Form Terdeteksi -->
            <div class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                @forelse($document->fields as $field)
                @php
                    $score = (float) $field->confidence_score;
                    $badgeClass = $field->status === 'EDITED'
                        ? 'text-[#0284c7] dark:text-[#0A84FF]'
                        : ($score >= 90
                            ? 'text-emerald-700 dark:text-emerald-400'
                            : ($score >= 70
                                ? 'text-amber-700 dark:text-amber-400'
                                : 'text-rose-700 dark:text-rose-400'));
                @endphp
                <div class="py-3 first:pt-0 last:pb-0 transition-colors"
                     @click="setActiveField('{{ $field->id }}', {{ json_encode($field->bounding_box) }})">
                    <div class="flex items-center justify-between mb-1.5">
                        <label for="split_field_{{ $field->id }}" class="text-[12px] font-semibold text-black/80 dark:text-white/85">
                            {{ $field->field_label }}
                        </label>
                        <span class="text-[11px] font-mono tabular-nums font-semibold {{ $badgeClass }}">
                            {{ $field->status === 'EDITED' ? 'Koreksi Staf' : number_format($score, 1) . '%' }}
                        </span>
                    </div>

                    <div class="flex items-center gap-2">
                        <input id="split_field_{{ $field->id }}"
                               type="text"
                               x-ref="field_{{ $field->id }}"
                               value="{{ $field->effective_value }}"
                               @focus="setActiveField('{{ $field->id }}', {{ json_encode($field->bounding_box) }})"
                               class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] font-mono text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                        
                        @canany(['document.create', 'document.edit'])
                        <button type="button"
                                @click="saveField('{{ $field->id }}')"
                                class="btn-apple-gray !min-h-[38px] !h-9 !px-3 !text-xs shrink-0">
                            Simpan
                        </button>
                        @endcanany
                    </div>

                    @if($field->status === 'EDITED')
                    <span class="block text-[11px] text-black/50 dark:text-white/50 mt-1">
                        Nilai Asli Ekstraksi: <span class="line-through">{{ $field->original_value }}</span>
                    </span>
                    @endif
                </div>
                @empty
                <div class="py-8 text-center text-black/50 dark:text-white/50 text-[13px]">
                    Tidak ada field terdeteksi. Silakan periksa berkas sumber.
                </div>
                @endforelse
            </div>

            <!-- Validasi Silang Dokumen -->
            @if($document->validations->isNotEmpty())
            <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <h3 class="text-[12px] font-semibold text-black/75 dark:text-white/75 mb-2">Hasil Evaluasi Validasi Silang</h3>
                <div class="space-y-1.5">
                    @foreach($document->validations as $v)
                    <div class="flex items-center gap-2 text-[12px] {{ $v->is_passed ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }}">
                        <i data-lucide="{{ $v->is_passed ? 'check-circle-2' : 'alert-circle' }}" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                        <span>[{{ $v->rule_code }}] {{ $v->message }}</span>
                    </div>
                    @endforeach
                </div>
            </div>
            @endif
        </div>

        <!-- PANEL KANAN: Penampil PDF Sumber Interaktif (6 Kolom) -->
        <div class="lg:col-span-6 rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-5 space-y-3 h-[70vh] lg:h-[82vh] flex flex-col">
            <div class="flex items-center justify-between pb-2 border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="flex items-center gap-2">
                    <h2 class="text-[14px] font-semibold text-black dark:text-white">Penampil Berkas Dokumen Sumber</h2>
                    <span class="text-[11px] text-black/50 dark:text-white/50">Halaman 1</span>
                </div>
                <div class="flex items-center gap-2">
                    <a href="{{ route('core.import.doc.preview', $document->id) }}" target="_blank" class="inline-flex items-center gap-1 text-[12px] font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline" rel="noopener noreferrer">
                        <span>Buka di Tab Baru</span>
                        <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                    </a>
                </div>
            </div>

            <!-- PDF Viewer Frame dengan Highlight Indicator -->
            <div class="relative flex-1 rounded-xl overflow-hidden border border-black/10 dark:border-white/10 bg-[#525659]">
                <iframe src="{{ route('core.import.doc.preview', $document->id) }}#toolbar=0" title="Pratinjau Dokumen Sumber" class="w-full h-full border-0"></iframe>

                <!-- Active Bounding Box Highlight Overlay Indicator -->
                <div x-show="activeBoundingBox"
                     class="absolute pointer-events-none border-2 border-[#0284c7] bg-[#0284c7]/20 rounded transition-colors duration-300"
                     :style="getBoxStyle()">
                </div>
            </div>
        </div>

    </div>

    @if($document->shipment_id && (auth()->user()?->isSuperAdmin() || auth()->user()?->hasAnyPermission(['document.create', 'document.edit'])))
    <!-- WIZARD "MULAI DARI TAHAP" (ENTRY STAGE WIZARD) -->
    <div x-show="showJumpModal" x-cloak @keydown.escape.window="showJumpModal = false" class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-label="Alur Khusus dan Mulai Tahap">
        <div @click="showJumpModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-md bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/15 rounded-t-[28px] sm:rounded-[22px] p-5 sm:p-6 pb-24 sm:pb-6 shadow-2xl space-y-4">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
                <div class="flex items-center gap-2.5">
                    <span class="w-7 h-7 rounded-full bg-amber-500/12 text-amber-600 dark:text-amber-400 flex items-center justify-center">
                        <i data-lucide="zap" class="w-4 h-4"></i>
                    </span>
                    <h3 class="text-[15px] font-bold text-black dark:text-white">Alur Khusus &amp; Mulai Tahap</h3>
                </div>
                <button type="button" @click="showJumpModal = false" aria-label="Tutup modal lompat tahap" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] flex items-center justify-center rounded-xl text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>

            <form action="{{ route('core.import.jump', $document->shipment_id) }}" method="POST" class="space-y-4">
                @csrf

                <div>
                    <label for="jump_target_stage" class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Pilih Tahap Mulai Aktif (Entry Stage)</label>
                    <select id="jump_target_stage" name="target_stage" required class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30">
                        @foreach($prerequisites as $p)
                            <option value="{{ $p->stage_code }}">
                                {{ $p->stage_name }} {{ $p->is_approval_required ? '(Wajib Approval ' . $p->approver_role . ')' : '' }}
                            </option>
                        @endforeach
                    </select>
                    <p class="text-[11px] text-black/50 dark:text-white/50 mt-1">Tahap sebelumnya ditandai sebagai <span class="font-semibold text-black dark:text-white">Data Bawaan (IMPORTED)</span> dan dikecualikan dari SLA.</p>
                </div>

                <div>
                    <label class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Perlakuan Keuangan Data Historis</label>
                    <div class="space-y-2">
                        <label class="flex items-start gap-2.5 p-2.5 rounded-xl border border-black/10 dark:border-white/10 cursor-pointer hover:bg-black/[0.02] dark:hover:bg-white/[0.02]">
                            <input type="radio" name="financial_treatment" value="OPENING_BALANCE" checked class="mt-0.5 text-[#0284c7]">
                            <div>
                                <span class="text-[13px] font-semibold block text-black dark:text-white">Saldo Awal (Tanpa Jurnal Baru)</span>
                                <span class="text-[11px] text-black/55 dark:text-white/55">Dipakai jika transaksi lama sudah dibukukan di sistem sebelumnya. Mencegah jurnal ganda.</span>
                            </div>
                        </label>

                        <label class="flex items-start gap-2.5 p-2.5 rounded-xl border border-black/10 dark:border-white/10 cursor-pointer hover:bg-black/[0.02] dark:hover:bg-white/[0.02]">
                            <input type="radio" name="financial_treatment" value="HISTORICAL_POSTING" class="mt-0.5 text-[#0284c7]">
                            <div>
                                <span class="text-[13px] font-semibold block text-black dark:text-white">Posting Historis (Buat Jurnal Otomatis)</span>
                                <span class="text-[11px] text-black/55 dark:text-white/55">Menerbitkan jurnal umum bertanggal lampau jika periode pembukuan masih terbuka.</span>
                            </div>
                        </label>
                    </div>
                </div>

                <div>
                    <label for="jump_reason" class="block text-[12px] font-semibold text-black/75 dark:text-white/75 mb-1">Justifikasi / Alasan Lompat Tahap</label>
                    <textarea id="jump_reason" name="reason" rows="2" required placeholder="Contoh: Pengapalan lama telah selesai pabean di luar sistem, kini masuk proses DO pelayaran..." class="w-full rounded-xl bg-black/[0.02] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 px-3 py-2 text-[13px] text-black dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]/30"></textarea>
                </div>

                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="showJumpModal = false" class="btn-apple-gray !h-9 px-4 text-xs">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9 px-4 text-xs">Mulai dari Tahap Ini</button>
                </div>
            </form>
        </div>
    </div>
    @endif

</div>
@endsection

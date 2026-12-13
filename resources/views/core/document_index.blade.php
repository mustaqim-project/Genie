@extends('layouts.app')

@section('title', 'Shipment Orders & Customs Clearance (BC 2.0 & BC 3.0)')

@section('content')
<script>
    window.aiModalOpen = false;
    window.productText = '';
    window.direction = 'import';
    window.aiModel = 'cx/gpt-6-astra';
    window.loading = false;
    window.errorMsg = null;
    window.result = null;

    window.aiHsMatcher = function aiHsMatcher() {
        return {
            aiModalOpen: false,
            productText: '',
            direction: 'import',
            aiModel: 'cx/gpt-6-astra',
            loading: false,
            errorMsg: null,
            result: null,

            async detect() {
                if (!this.productText.trim()) return;
                this.loading = true;
                this.errorMsg = null;
                this.result = null;

                try {
                    const res = await fetch('{{ route('ai.classify-hs') }}', {
                        method: 'POST',
                        headers: {
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': '{{ csrf_token() }}',
                            'Accept': 'application/json'
                        },
                        body: JSON.stringify({
                            text: this.productText,
                            direction: this.direction,
                            model: this.aiModel
                        })
                    });

                    const data = await res.json();
                    if (!res.ok) {
                        throw new Error(data.message || 'Gagal memproses klasifikasi AI.');
                    }
                    this.result = data;
                    this.$nextTick(() => {
                        if (window.lucide) window.lucide.createIcons();
                    });
                } catch (err) {
                    this.errorMsg = err.message || 'Terjadi kesalahan jaringan atau server OpenAI.';
                } finally {
                    this.loading = false;
                }
            }
        };
    };

    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('aiHsMatcher', window.aiHsMatcher);
    }
    document.addEventListener('alpine:init', () => {
        if (window.Alpine && typeof window.Alpine.data === 'function') {
            window.Alpine.data('aiHsMatcher', window.aiHsMatcher);
        }
    });
</script>

<div x-data="aiHsMatcher()" class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">
    @include('core.partials.index._header')
    @include('core.partials.index._kpi_cards')
    @include('core.partials.index._filter_bar')
    @include('core.partials.index._ledger_table')
    @include('core.partials.index._modal_ai_hs_matcher')
    @include('core.partials.index._lazy_modals_script')

    {{-- Modal Input Data Legal Customer Baru (Step 1 Tim Dok Drafter) --}}
    @can('document.create')
    <div x-data="{ quickClientOpen: false }"
         x-on:open-quick-client-modal.window="quickClientOpen = true"
         @keydown.escape.window="quickClientOpen = false"
         x-show="quickClientOpen"
         x-cloak
         role="dialog"
         aria-modal="true"
         aria-label="Input Data Legal Customer Baru"
         class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="quickClientOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-lg rounded-t-[28px] sm:rounded-[22px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-4">
                <div>
                    <h3 class="text-[16px] font-bold text-black dark:text-white">Input Data Legal Customer Baru (KYC)</h3>
                    <p class="text-[11px] text-black/55 dark:text-white/55 mt-0.5">Registrasi cepat klien baru beserta NIB, NPWP, KTP Penanggung Jawab, &amp; Surat Kuasa.</p>
                </div>
                <button type="button" @click="quickClientOpen = false" aria-label="Tutup modal KYC customer" class="min-w-[44px] min-h-[44px] sm:min-w-[32px] sm:min-h-[32px] inline-flex items-center justify-center rounded-xl text-black/45 hover:text-black dark:text-white/45 dark:hover:text-white cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
            <form action="{{ route('core.document.quick-client') }}" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="qc_name" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Nama Perusahaan / Importir *</label>
                        <input id="qc_name" type="text" name="name" required placeholder="PT Contoh Sejahtera" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="qc_client_type" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Tipe Kepabeanan *</label>
                        <select id="qc_client_type" name="client_type" required class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                            <option value="IMPORTIR_UMUM">Importir Umum (BC 2.0)</option>
                            <option value="IMPORTIR_PRODUSEN">Importir Produsen (BC 2.0)</option>
                            <option value="EKSPORTIR">Eksportir (BC 3.0)</option>
                            <option value="IMPORTIR_EKSPORTIR">Importir &amp; Eksportir (BC 2.0 &amp; 3.0)</option>
                            <option value="PPJK_PARTNER">PPJK Partner</option>
                        </select>
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="qc_npwp" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">NPWP Perusahaan (15/16 digit)</label>
                        <input id="qc_npwp" type="text" name="npwp" placeholder="01.234.567.8-901.000" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                    </div>
                    <div>
                        <label for="qc_nib" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">NIB (Nomor Induk Berusaha)</label>
                        <input id="qc_nib" type="text" name="nib" placeholder="1234567890123" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label for="qc_email" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Email Resmi Customer</label>
                        <input id="qc_email" type="email" name="email" placeholder="import@customer.co.id" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white font-mono text-xs">
                    </div>
                    <div>
                        <label for="qc_phone" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">No. Telepon / WA</label>
                        <input id="qc_phone" type="text" name="phone" placeholder="0812..." class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="qc_pic" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Nama PIC / Direktur</label>
                        <input id="qc_pic" type="text" name="pic_name" placeholder="Budi Santoso" class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                    </div>
                </div>
                <div>
                    <label for="qc_address" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Alamat Kantor / NPWP</label>
                    <input id="qc_address" type="text" name="address" placeholder="Jl. ..." class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <div>
                        <label for="qc_nib_file" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Scan NIB (PDF/JPG/PNG)</label>
                        <input id="qc_nib_file" type="file" name="nib_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label for="qc_npwp_file" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Scan NPWP (PDF/JPG/PNG)</label>
                        <input id="qc_npwp_file" type="file" name="npwp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label for="qc_ktp_file" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Scan KTP Penanggung Jawab</label>
                        <input id="qc_ktp_file" type="file" name="ktp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-black/70 dark:text-white/70">
                    </div>
                    <div>
                        <label for="qc_sk_file" class="block font-semibold mb-1 text-[12px] text-black/80 dark:text-white/85">Surat Kuasa PPJK + Berlaku s/d</label>
                        <input id="qc_sk_file" type="file" name="surat_kuasa_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs text-black/70 dark:text-white/70 mb-1.5">
                        <input id="qc_sk_exp" type="date" name="surat_kuasa_expired_at" aria-label="Masa berlaku surat kuasa" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-black/[0.02] dark:bg-[#2C2C2E] text-black dark:text-white text-xs">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" @click="quickClientOpen = false" class="btn-apple-gray !h-9">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9">Simpan Customer &amp; Berkas KYC</button>
                </div>
            </form>
        </div>
    </div>
    @endcan
</div>
@endsection

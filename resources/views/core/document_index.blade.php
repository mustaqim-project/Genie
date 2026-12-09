@extends('layouts.app')

@section('title', 'Tim Document & Dokumen Pabean (BC 2.0 & BC 3.0) - CEISA 4.0')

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
         x-show="quickClientOpen"
         x-cloak
         class="fixed inset-0 z-[210] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="quickClientOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
                <div>
                    <h3 class="text-[16px] font-bold text-black dark:text-white">Input Data Legal Customer Baru (KYC Step 1)</h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Registrasi cepat klien baru + unggah NIB, NPWP, KTP Penanggung Jawab, &amp; Surat Kuasa langsung dari Tim Dok.</p>
                </div>
                <button type="button" @click="quickClientOpen = false" class="p-1 rounded-lg cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
            </div>
            <form action="{{ route('core.document.quick-client') }}" method="POST" enctype="multipart/form-data" class="space-y-3.5">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Nama Perusahaan / Importir *</label>
                        <input type="text" name="name" required placeholder="PT Contoh Sejahtera" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Tipe Kepabeanan *</label>
                        <select name="client_type" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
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
                        <label class="block font-semibold mb-1 text-[12px]">NPWP Perusahaan (15/16 digit)</label>
                        <input type="text" name="npwp" placeholder="01.234.567.8-901.000" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">NIB (Nomor Induk Berusaha)</label>
                        <input type="text" name="nib" placeholder="1234567890123" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Email Resmi Customer</label>
                        <input type="email" name="email" placeholder="import@customer.co.id" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] font-mono text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">No. Telepon / WA</label>
                        <input type="text" name="phone" placeholder="0812..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Nama PIC / Direktur</label>
                        <input type="text" name="pic_name" placeholder="Budi Santoso" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    </div>
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Alamat Kantor / NPWP</label>
                    <input type="text" name="address" placeholder="Jl. ..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3 pt-2 border-t border-black/5 dark:border-white/5">
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Scan NIB (PDF/JPG/PNG)</label>
                        <input type="file" name="nib_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Scan NPWP (PDF/JPG/PNG)</label>
                        <input type="file" name="npwp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Scan KTP Penanggung Jawab</label>
                        <input type="file" name="ktp_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs">
                    </div>
                    <div>
                        <label class="block font-semibold mb-1 text-[12px]">Surat Kuasa PPJK + Berlaku s/d</label>
                        <input type="file" name="surat_kuasa_file" accept=".pdf,.jpg,.jpeg,.png" class="w-full text-xs mb-1.5">
                        <input type="date" name="surat_kuasa_expired_at" class="w-full px-2.5 py-1.5 rounded-lg border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs">
                    </div>
                </div>
                <div class="flex justify-end gap-2 pt-3 border-t border-black/5 dark:border-white/5">
                    <button type="button" @click="quickClientOpen = false" class="btn-apple-gray !h-9">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9">Simpan Customer &amp; Berkas KYC</button>
                </div>
            </form>
        </div>
    </div>
    @endcan
</div>
@endsection

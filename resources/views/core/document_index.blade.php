@extends('layouts.app')

@section('title', 'Tim Document & Dokumen Pabean (BC 2.0 & BC 3.0) — CEISA 4.0')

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

<div x-data="aiHsMatcher()" class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">
    @include('core.partials.index._header')
    @include('core.partials.index._kpi_cards')
    @include('core.partials.index._filter_bar')
    @include('core.partials.index._ledger_table')
    @include('core.partials.index._modal_ai_hs_matcher')
    @include('core.partials.index._lazy_modals_script')
</div>
@endsection

@extends('layouts.app')

@section('title', 'Form Pengajuan BC 3.0 (PEB)')

@section('content')
@push('styles')
<script>
function bc30FormManager() {
    const DRAFT_KEY = 'bc30_create_draft_v1';
    return {
        formMode: '{{ $selectedShipment ? "auto" : "auto" }}',
        selectedModel: 'cx/gpt-6-astra',
        scanning: false,
        scanned: false,
        fileNames: { bl: '', invoice: '', pl: '', other: '' },
        init() {
            this.$nextTick(() => {
                this.initAutoSaveDraft();
                if (typeof calculateFob === 'function') calculateFob();
                if (typeof validateCreateWeights === 'function') validateCreateWeights();
            });
        },
        updateFileName(type, event) {
            const files = event.target.files;
            if (files && files[0]) {
                this.fileNames[type] = files[0].name;
            }
        },
        async scanAndExtractFiles() {
            const blInput = document.getElementById('bc30-bl-file');
            const invInput = document.getElementById('bc30-inv-file');
            const plInput = document.getElementById('bc30-pl-file');

            if (!blInput?.files?.length && !invInput?.files?.length && !plInput?.files?.length) {
                Swal.fire({
                    icon: 'warning',
                    title: 'Pilih Berkas Dokumen',
                    text: 'Silakan pilih minimal 1 berkas dokumen (B/L, Commercial Invoice, atau Packing List) untuk dipindai.',
                    confirmButtonColor: '#0284c7'
                });
                return;
            }

            this.scanning = true;

            const formData = new FormData();
            if (blInput?.files?.[0]) formData.append('bl_file', blInput.files[0]);
            if (invInput?.files?.[0]) formData.append('invoice_file', invInput.files[0]);
            if (plInput?.files?.[0]) formData.append('packing_list_file', plInput.files[0]);
            formData.append('ai_model', this.selectedModel || 'cx/gpt-6-astra');

            try {
                const response = await fetch('{{ route('core.document.parse-documents') }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}' },
                    body: formData
                });
                const res = await response.json();
                if (res.status === 'success' && res.data) {
                    this.applyExtractedData(res.data);
                    this.scanned = true;
                    if (window.SwalToast) {
                        window.SwalToast.fire({ icon: 'success', title: 'Data dokumen ekspor berhasil dipindai & diekstrak!' });
                    }
                    setTimeout(() => {
                        document.getElementById('bc30Form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
                    }, 250);
                } else {
                    Swal.fire({
                        icon: 'error',
                        title: 'Gagal Memindai',
                        text: res.message || 'Gagal memindai dokumen.',
                        confirmButtonColor: '#0284c7'
                    });
                }
            } catch (err) {
                console.error(err);
                Swal.fire({
                    icon: 'error',
                    title: 'Kesalahan Jaringan',
                    text: 'Terjadi kesalahan koneksi saat memindai dokumen.',
                    confirmButtonColor: '#0284c7'
                });
            } finally {
                this.scanning = false;
            }
        },
        applyExtractedData(d) {
            if (d.vessel_name) {
                const el = document.querySelector('[name="nama_sarana_pengangkut"]');
                if (el) el.value = d.vessel_name;
            }
            if (d.voyage_number || d.nomor_voyage) {
                const el = document.querySelector('[name="nomor_voyage"]');
                if (el) el.value = d.voyage_number || d.nomor_voyage;
            }
            if (d.bl_number) {
                const el = document.querySelector('[name="bl_no"]');
                if (el) el.value = d.bl_number;
            }
            if (d.invoice_number) {
                const el = document.querySelector('[name="invoice_no"]');
                if (el) el.value = d.invoice_number;
            }
            if (d.invoice_date) {
                const el = document.querySelector('[name="invoice_date"]');
                if (el) el.value = d.invoice_date;
            }
            if (d.port_of_loading) {
                const el = document.querySelector('[name="pelabuhan_muat"]');
                if (el) el.value = d.port_of_loading;
            }
            if (d.port_of_discharge) {
                const el = document.querySelector('[name="pelabuhan_bongkar"]');
                if (el) el.value = d.port_of_discharge;
            }
            if (d.buyer_name) {
                const el = document.querySelector('[name="buyer_nama"]');
                if (el) el.value = d.buyer_name;
            }
            if (d.buyer_country || d.buyer_negara) {
                const el = document.querySelector('[name="buyer_negara"]');
                if (el) el.value = String(d.buyer_country || d.buyer_negara).toUpperCase().slice(0, 2);
            }
            if (d.buyer_address || d.buyer_alamat) {
                const el = document.querySelector('[name="buyer_alamat"]');
                if (el) el.value = d.buyer_address || d.buyer_alamat;
            }
            if (d.currency) {
                const el = document.querySelector('[name="kode_valuta"]');
                if (el) el.value = d.currency;
            }
            if (d.ndbm_kurs) {
                const el = document.getElementById('ndbm_kurs');
                if (el) el.value = parseFloat(d.ndbm_kurs).toFixed(2);
            }
            if (d.total_fob) {
                const el = document.getElementById('fob');
                if (el) el.value = parseFloat(d.total_fob).toFixed(2);
            }
            if (d.freight !== undefined && d.freight !== null) {
                const el = document.querySelector('[name="freight"]');
                if (el) el.value = parseFloat(d.freight).toFixed(2);
            }
            if (d.asuransi !== undefined && d.asuransi !== null) {
                const el = document.querySelector('[name="asuransi"]');
                if (el) el.value = parseFloat(d.asuransi).toFixed(2);
            }
            if (d.total_bruto) {
                const el = document.getElementById('create_bruto_bc30');
                if (el) el.value = parseFloat(d.total_bruto).toFixed(2);
            }
            if (d.total_netto) {
                const el = document.getElementById('create_netto_bc30');
                if (el) el.value = parseFloat(d.total_netto).toFixed(2);
            }

            // Populate seluruh HS code & item barang ekspor hasil ekstraksi AI
            if (d.items && d.items.length > 0) {
                const container = document.getElementById('barang_container_bc30');
                if (container) {
                    container.innerHTML = '';
                    d.items.forEach((item, idx) => {
                        const cleanHs = (item.kode_hs || item.hs_code || '').replace(/[^0-9]/g, '');
                        const desc = item.uraian_barang || item.description || item.uraian || 'KOMODITAS EKSPOR';
                        const qty = item.jumlah_kemasan || item.qty || 1;
                        const kemasan = item.jenis_kemasan || item.kemasan || 'PK';
                        const fob = parseFloat(item.nilai_fob || item.fob || item.cif_price || 0).toFixed(2);
                        const bk = parseFloat(item.tarif_bk_persen ?? item.tarif_bk ?? 0.0).toFixed(1);

                        const rowHtml = `
                            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4 transition-all hover:border-[#0284c7]/40 barang-row-bc30">
                                <div class="flex items-center justify-between mb-2">
                                    <div class="flex items-center gap-2">
                                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300 font-mono">Barang #${idx + 1}</span>
                                        <span class="px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/60 text-[#0284c7] text-[9px] font-bold font-mono">AI MATCHED (PEB)</span>
                                    </div>
                                    <button type="button" onclick="removeBarangRowBc30(this)" class="text-[10px] text-rose-600 dark:text-rose-400 font-bold hover:underline cursor-pointer">Hapus</button>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block font-semibold text-slate-700 dark:text-slate-300">HS Code Ekspor *</label>
                                            <button type="button" onclick="quickAiHsLookupBc30(this, ${idx})" class="inline-flex items-center gap-1 text-[10px] text-[#0284c7] font-bold hover:underline cursor-pointer"><i data-lucide="sparkles" class="w-3 h-3"></i><span>Cek AI</span></button>
                                        </div>
                                        <input type="text" name="barang[${idx}][hs_code]"
                                               value="${cleanHs}"
                                               oninput="validateHsInputBc30(this, ${idx})"
                                               onchange="lookupHsRow(this, ${idx})"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono font-bold" required>
                                        <div id="hs_badge_${idx}" class="mt-1 p-1.5 rounded-lg text-[10px] ${item.has_lartas ? 'bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300' : 'bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300'}">
                                            ${item.has_lartas ? '⚠️ <strong>Lartas Ekspor:</strong> ' + (item.lartas_info || 'Wajib Izin Ekspor') : '✓ Bebas Lartas Ekspor'}
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Ekspor *</label>
                                        <input type="text" name="barang[${idx}][uraian]"
                                               value="${desc}"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek &amp; Spesifikasi</label>
                                        <input type="text" name="barang[${idx}][merk]" value="${item.merk || 'TANPA MEREK'}" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Kemasan *</label>
                                        <input type="number" name="barang[${idx}][jumlah]"
                                               value="${qty}"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan *</label>
                                        <input type="text" name="barang[${idx}][kemasan]"
                                               value="${kemasan}"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono uppercase" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas *</label>
                                        <input type="number" step="0.01" name="barang[${idx}][fob]"
                                               value="${fob}"
                                               oninput="calculateFob()"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-fob-input" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Bea Keluar (BK) %</label>
                                        <input type="number" step="0.1" name="barang[${idx}][tarif_bk]"
                                               value="${bk}"
                                               oninput="calculateFob()"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-bk-input">
                                    </div>
                                </div>
                            </div>
                        `;
                        container.insertAdjacentHTML('beforeend', rowHtml);
                    });
                    const badgeCount = document.getElementById('barang_count_badge_bc30');
                    if (badgeCount) badgeCount.textContent = `${d.items.length} Barang`;
                }
            }

            if (typeof calculateFob === 'function') calculateFob();
            if (typeof validateCreateWeights === 'function') validateCreateWeights();
            if (window.lucide) this.$nextTick(() => window.lucide.createIcons());
        },
        initAutoSaveDraft() {
            const form = document.getElementById('bc30Form');
            if (!form) return;

            const savedRaw = localStorage.getItem(DRAFT_KEY);
            if (savedRaw && typeof Swal !== 'undefined') {
                try {
                    const savedObj = JSON.parse(savedRaw);
                    const payload = savedObj?.fields || savedObj;
                    const ageMs = savedObj?.saved_at ? (Date.now() - savedObj.saved_at) : 0;
                    if (payload && Object.keys(payload).length > 0 && ageMs < 86400000) {
                        Swal.fire({
                            title: 'Pulihkan Data Draft PEB?',
                            text: 'Ditemukan draf pengajuan BC 3.0 tersimpan otomatis sebelumnya di peramban ini. Ingin memulihkan data?',
                            icon: 'question',
                            showCancelButton: true,
                            confirmButtonColor: '#0284c7',
                            cancelButtonColor: '#8E8E93',
                            confirmButtonText: 'Ya, Pulihkan',
                            cancelButtonText: 'Buang Draft'
                        }).then((result) => {
                            if (result.isConfirmed) {
                                Object.keys(payload).forEach(k => {
                                    const el = form.elements[k];
                                    if (el && el.type !== 'file' && el.type !== 'hidden') {
                                        el.value = payload[k];
                                    }
                                });
                                if (typeof calculateFob === 'function') calculateFob();
                                if (typeof validateCreateWeights === 'function') validateCreateWeights();
                                if (window.SwalToast) {
                                    window.SwalToast.fire({ icon: 'success', title: 'Data draf BC 3.0 berhasil dipulihkan' });
                                }
                            } else if (result.dismiss === Swal.DismissReason.cancel) {
                                localStorage.removeItem(DRAFT_KEY);
                            }
                        });
                    }
                } catch (e) {}
            }

            const persistDraft = () => {
                window.isFormDirty = true;
                const fields = {};
                Array.from(form.elements).forEach(el => {
                    if (el.name && el.type !== 'file' && el.type !== 'password' && el.name !== '_token') {
                        fields[el.name] = el.value;
                    }
                });
                localStorage.setItem(DRAFT_KEY, JSON.stringify({ saved_at: Date.now(), fields }));
            };

            form.addEventListener('input', persistDraft);
            form.addEventListener('change', persistDraft);

            form.addEventListener('submit', (e) => {
                if (typeof validateCreateWeights === 'function' && !validateCreateWeights()) {
                    e.preventDefault();
                    Swal?.fire({
                        icon: 'error',
                        title: 'Validasi Berat Gagal',
                        text: 'Berat Netto (KG) tidak boleh melebihi Berat Bruto (KG). Periksa kembali Seksi 4.',
                        confirmButtonColor: '#0284c7'
                    });
                    return;
                }
                window.isSubmitting = true;
                localStorage.removeItem(DRAFT_KEY);
            });

            window.addEventListener('beforeunload', (e) => {
                if (window.isFormDirty && !window.isSubmitting) {
                    e.preventDefault();
                    e.returnValue = 'Terdapat perubahan formulir pabean BC 3.0 yang belum disimpan.';
                }
            });
        }
    };
}
window.bc30FormManager = bc30FormManager;

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc30FormManager', bc30FormManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('bc30FormManager', bc30FormManager);
}
</script>
@endpush

<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12" x-data="bc30FormManager">
    <!-- Breadcrumb -->
    <x-breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Tim Document', 'url' => route('core.document.index')],
        ['label' => 'BC 3.0 (Ekspor)', 'url' => route('bc30.index')],
        ['label' => 'Form Pengajuan Baru']
    ]" />

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold font-apple-display text-slate-900 dark:text-white tracking-tight">Formulir Pabean BC 3.0 (PEB)</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pemberitahuan Ekspor Barang (Host-to-Host CEISA 4.0 DJBC)</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <!-- Tombol Buka Modal Ekstraksi Cerdas (Sama seperti Tim Document) -->
            <button type="button"
               onclick="document.getElementById('modal-create-bc30-page').classList.remove('hidden')"
               class="h-9 px-3 rounded-xl border border-sky-200 dark:border-sky-800 bg-sky-50 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors shadow-2xs cursor-pointer"
               title="Buka Modal Ekstraksi Bundle Cerdas (Sama seperti Tim Document)">
                <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Unggah Cerdas</span>
            </button>

            <!-- Tautan Terpadu ke Cockpit Tracking Dokumen (11 Pos Operasional) -->
            <a href="{{ route('core.tracking.index', ['mode' => 'tracking_dok']) }}"
               target="_blank"
               class="h-9 px-3 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors shadow-2xs"
               title="Buka Cockpit Tracking Dokumen (11 Pos Operasional)">
                <i data-lucide="compass" class="w-3.5 h-3.5 shrink-0 text-[#0284c7]"></i>
                <span>Tracking 11 Pos</span>
            </a>

            <span class="h-9 px-3 rounded-xl bg-slate-100 dark:bg-white/10 border border-slate-200 dark:border-white/10 text-xs font-mono tabular-nums text-slate-700 dark:text-slate-300 inline-flex items-center whitespace-nowrap">
                Aju: {{ $defaultNomorAju }}
            </span>
        </div>
    </div>

    <!-- Skema Alur Waterfall Pabean & Tracking Dokumen Terpadu (Sinergi Create-Edit-Detail) -->
    @include('bc20.components.waterfall_stepper', [
        'activeStage' => 1,
        'bc20' => null,
        'bc30' => null,
        'shipment' => $selectedShipment ?? null,
    ])

    <!-- Mode Switcher Tabs (Apple Segmented Pill - Dual Workflow: Otomatis & Manual) -->
    <div class="inline-flex w-full p-1 rounded-[12px] bg-black/[0.04] dark:bg-white/[0.06] border border-black/5 dark:border-white/10 mb-6 font-semibold text-[13px]">
        <button type="button" 
                @click="formMode = 'auto'" 
                :class="formMode === 'auto' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-black dark:hover:text-white'"
                class="flex-1 py-2 px-4 rounded-[10px] transition-all flex items-center justify-center space-x-2 cursor-pointer">
            <i data-lucide="sparkles" class="w-4 h-4 text-[#0284c7]"></i>
            <span>Unggah Berkas & Ekstraksi Otomatis</span>
            <span class="px-2 py-0.5 bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold text-[10px] rounded-full">Praktis</span>
        </button>
        <button type="button" 
                @click="formMode = 'manual'" 
                :class="formMode === 'manual' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-xs font-bold' : 'text-slate-600 dark:text-slate-400 hover:text-black dark:hover:text-white'"
                class="flex-1 py-2 px-4 rounded-[10px] transition-all flex items-center justify-center space-x-2 cursor-pointer">
            <i data-lucide="file-edit" class="w-4 h-4"></i>
            <span>Form Input Manual Lengkap</span>
        </button>
    </div>

    <!-- PANEL 1: WORKFLOW OTOMATIS (Ekstraksi Berkas & Proyek Shipment Ekspor) -->
    <div x-show="formMode === 'auto'" class="space-y-4 mb-6">
        
        <!-- Opsi A: Integrasi Proyek Shipment Ekspor (Sky-Blue Standard BC 2.0) -->
        <div class="bg-gradient-to-r from-sky-50 to-indigo-50 dark:from-sky-950/30 dark:to-indigo-950/30 rounded-2xl p-4 border border-sky-200/80 dark:border-sky-800/60 shadow-xs text-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center space-x-3">
                    <i data-lucide="zap" class="w-6 h-6 text-[#0284c7] flex-shrink-0"></i>
                    <div>
                        <strong class="font-bold text-slate-900 dark:text-white">Import Otomatis dari Proyek Shipment Ekspor</strong>
                        <p class="text-[11px] text-slate-600 dark:text-slate-300">Pilih proyek pengapalan ekspor aktif untuk mengisi data sarana pengangkut, valuasi FOB, dan pos tarif HS Code otomatis.</p>
                    </div>
                </div>
                <div class="w-full sm:w-72">
                    <select onchange="if(this.value) window.location.href='{{ route('bc30.create') }}?shipment_id=' + this.value; else window.location.href='{{ route('bc30.create') }}';"
                            class="w-full px-3 py-2 rounded-xl border border-sky-300 dark:border-sky-700 bg-white dark:bg-[#2C2C2E] font-semibold text-slate-800 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        <option value="">-- Pilih Proyek Ekspor --</option>
                        @foreach($shipments as $s)
                            <option value="{{ $s->id }}" {{ $selectedShipment?->id === $s->id ? 'selected' : '' }}>
                                {{ $s->shipment_number }} - BL: {{ $s->bl_number }} ({{ $s->client->name }})
                            </option>
                        @endforeach
                    </select>
                </div>
            </div>
            @if($selectedShipment)
                <div class="mt-2.5 pt-2.5 border-t border-sky-200/60 dark:border-sky-800/40 flex items-center justify-between text-[11px] text-sky-900 dark:text-sky-300 font-medium">
                    <span>&check; Menggunakan data proyek: <strong>{{ $selectedShipment->shipment_number }}</strong> (Eksportir: {{ $selectedShipment->client->name }})</span>
                    <a href="{{ route('bc30.create') }}" class="text-rose-600 dark:text-rose-400 hover:underline">Reset Pilihan</a>
                </div>
            @endif
        </div>

        <!-- Opsi B: Unggah Berkas & Ekstraksi Otomatis AI (Persis Desain Modal Buka Proyek) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-slate-200/80 dark:border-white/10 shadow-xs space-y-4">
            <div>
                <div class="flex items-center justify-between">
                    <h3 class="text-[14px] font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="file-up" class="w-4 h-4 text-[#0284c7]"></i>
                        <span>Unggah Berkas Ekspor untuk Ekstraksi Otomatis</span>
                    </h3>
                    <span class="text-[11px] text-slate-400">PDF, Excel, JPG — Maks. 15MB</span>
                </div>
                <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5">Unggah berkas kargo ekspor (Booking/BL, Invoice, Packing List). Sistem mengekstrak informasi dan mengisi seluruh formulir pabean PEB di bawah secara otomatis.</p>
            </div>

            <!-- 3 Dropzone Upload Dokumen Utama -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <!-- 1. Bill of Lading / Booking Sheet -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#0284c7]/30 hover:border-[#0284c7] bg-[#0284c7]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="ship" class="w-4 h-4 text-[#0284c7]"></i>
                                <span>Booking Pelayaran / BL</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#0284c7]/15 text-[#0284c7] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: No. Booking/BL, Kapal, Pelabuhan Muat/Tujuan.</p>
                    </div>
                    <div>
                        <input type="file" id="bc30-bl-file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('bl', $event)">
                        <button type="button" onclick="document.getElementById('bc30-bl-file').click()" 
                                class="w-full py-1.5 px-2.5 rounded-[8px] border border-[#0284c7]/30 bg-white dark:bg-[#2C2C2E] text-[#0284c7] font-semibold text-[11px] truncate flex items-center justify-center space-x-1.5 cursor-pointer">
                            <span x-text="fileNames.bl ? '✓ ' + fileNames.bl : '📂 Pilih File Booking/BL'">📂 Pilih File Booking/BL</span>
                        </button>
                    </div>
                </div>

                <!-- 2. Commercial Invoice Ekspor -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#5856D6]/30 hover:border-[#5856D6] bg-[#5856D6]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="receipt" class="w-4 h-4 text-[#5856D6]"></i>
                                <span>Commercial Invoice Ekspor</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#5856D6]/15 text-[#5856D6] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: Nilai FOB, Valuta, Pembeli (Buyer), Termin.</p>
                    </div>
                    <div>
                        <input type="file" id="bc30-inv-file" accept=".pdf,.xlsx,.xls,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('invoice', $event)">
                        <button type="button" onclick="document.getElementById('bc30-inv-file').click()" 
                                class="w-full py-1.5 px-2.5 rounded-[8px] border border-[#5856D6]/30 bg-white dark:bg-[#2C2C2E] text-[#5856D6] font-semibold text-[11px] truncate flex items-center justify-center space-x-1.5 cursor-pointer">
                            <span x-text="fileNames.invoice ? '✓ ' + fileNames.invoice : '📂 Pilih Invoice Ekspor'">📂 Pilih Invoice Ekspor</span>
                        </button>
                    </div>
                </div>

                <!-- 3. Packing List (P/L) Ekspor -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#34C759]/30 hover:border-[#34C759] bg-[#34C759]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="package" class="w-4 h-4 text-[#34C759]"></i>
                                <span>Packing List (P/L) Ekspor</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: Rincian barang, kemasan, bobot bruto/netto, HS Code.</p>
                    </div>
                    <div>
                        <input type="file" id="bc30-pl-file" accept=".pdf,.xlsx,.xls,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('pl', $event)">
                        <button type="button" onclick="document.getElementById('bc30-pl-file').click()" 
                                class="w-full py-1.5 px-2.5 rounded-[8px] border border-[#34C759]/30 bg-white dark:bg-[#2C2C2E] text-[#248A3D] dark:text-[#30D158] font-semibold text-[11px] truncate flex items-center justify-center space-x-1.5 cursor-pointer">
                            <span x-text="fileNames.pl ? '✓ ' + fileNames.pl : '📂 Pilih Packing List'">📂 Pilih Packing List</span>
                        </button>
                    </div>
                </div>
            </div>

            <!-- Dokumen Pendukung Khusus (Accordion Opsional) -->
            <div x-data="{ openDocs: false }" class="border-t border-black/5 dark:border-white/5 pt-3 text-xs">
                <button type="button" @click="openDocs = !openDocs" class="text-[12px] font-semibold text-[#0284c7] hover:underline flex items-center space-x-1 cursor-pointer">
                    <i data-lucide="chevron-right" class="w-3.5 h-3.5 transition-transform" :class="openDocs ? 'rotate-90' : ''"></i>
                    <span>Dokumen Pendukung Khusus Ekspor (COO, Lartas Ekspor, Izin Kemendag) - Opsional</span>
                </button>
                <div x-show="openDocs" x-collapse class="mt-3 p-3 rounded-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/5 dark:border-white/10 space-y-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px]">Unggah Berkas Pendukung Tambahan (PDF/JPG/PNG)</label>
                    <input type="file" id="bc30-other-file" multiple class="w-full text-xs text-slate-500 file:mr-3 file:py-1 file:px-2.5 file:rounded-[6px] file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
                </div>
            </div>

            <!-- Action Bar: Tombol Scan & Ekstraksi -->
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 pt-3 border-t border-black/5 dark:border-white/5 bg-slate-50/50 dark:bg-white/[0.02] -mx-5 -mb-5 p-4 rounded-b-2xl">
                <div class="flex items-center space-x-2.5 text-xs">
                    <div class="w-8 h-8 rounded-[8px] bg-[#0284c7]/12 text-[#0284c7] flex items-center justify-center shrink-0">
                        <i data-lucide="cpu" class="w-4 h-4"></i>
                    </div>
                    <div>
                        <span class="font-bold text-slate-900 dark:text-white block leading-tight">AI Document Parser & BTKI Classifier</span>
                        <span class="text-[11px] text-slate-400">Membaca teks dari berkas ekspor, mendeteksi kargo, dan mengklasifikasikan pos tarif kepabeanan.</span>
                    </div>
                </div>

                <div class="flex flex-col sm:flex-row sm:items-center gap-2">
                    <div class="flex items-center gap-1.5">
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Model AI:</span>
                        <select x-model="selectedModel" class="px-2.5 py-1.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#1C1C1E] dark:text-white font-mono text-[11px] font-semibold focus:outline-none focus:ring-1 focus:ring-[#0284c7]">
                            <optgroup label="OpenAI Codex Astra (Rekomendasi)">
                                <option value="cx/gpt-6-astra" selected>cx/gpt-6-astra (Rekomendasi)</option>
                                <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh</option>
                            </optgroup>
                            <optgroup label="OpenAI Codex Terra & Sol">
                                <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs)</option>
                                <option value="cx/gpt-5.6-sol">cx/gpt-5.6-sol</option>
                                <option value="cx/gpt-5.6-sol-xhigh">cx/gpt-5.6-sol-xhigh</option>
                                <option value="cx/gpt-5.6-luna">cx/gpt-5.6-luna</option>
                            </optgroup>
                            <optgroup label="OpenAI Codex 5.x">
                                <option value="cx/gpt-5.5">cx/gpt-5.5</option>
                                <option value="cx/gpt-5.5-xhigh">cx/gpt-5.5-xhigh</option>
                                <option value="cx/gpt-5.4">cx/gpt-5.4</option>
                            </optgroup>
                            <optgroup label="Google Antigravity Gemini">
                                <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                                <option value="ag/gemini-3.8-flash-medium">ag/gemini-3.8-flash-medium</option>
                                <option value="ag/gemini-3.8-flash-low">ag/gemini-3.8-flash-low</option>
                                <option value="ag/gemini-3.7-flash-high">ag/gemini-3.7-flash-high</option>
                            </optgroup>
                        </select>
                    </div>

                    <button type="button" 
                            @click="scanAndExtractFiles()" 
                            :disabled="scanning" 
                            class="h-9 px-4 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white text-xs font-semibold inline-flex items-center justify-center gap-2 whitespace-nowrap transition-all shadow-xs active:scale-[0.98] disabled:opacity-50 cursor-pointer shrink-0">
                        <template x-if="scanning">
                            <span class="inline-flex items-center gap-2">
                                <svg class="animate-spin h-4 w-4 shrink-0 text-white" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg>
                                <span>Memindai Berkas...</span>
                            </span>
                        </template>
                        <template x-if="!scanning">
                            <span class="inline-flex items-center gap-2">
                                <i data-lucide="sparkles" class="w-4 h-4 shrink-0"></i>
                                <span>Pindai &amp; Ekstrak Otomatis</span>
                            </span>
                        </template>
                    </button>
                </div>
            </div>

            <!-- Banner Notifikasi Berhasil Ekstrak -->
            <div x-show="scanned" x-cloak class="p-3.5 rounded-[12px] bg-[#34C759]/12 border border-[#34C759]/25 text-[#248A3D] dark:text-[#30D158] text-xs flex items-center justify-between">
                <div class="flex items-center gap-2.5">
                    <i data-lucide="check-circle" class="w-4 h-4 text-[#34C759] shrink-0"></i>
                    <span><strong>Berkas kargo berhasil diekstrak!</strong> Seluruh seksi formulir pabean PEB di bawah telah terisi otomatis. Anda dapat meninjau, mengoreksi, atau menambahkan item secara manual sebelum submit ke CEISA 4.0.</span>
                </div>
                <button type="button" @click="scanned = false" class="text-slate-400 hover:text-slate-600 ml-2">&times;</button>
            </div>

        </div>
    </div>

    <!-- PANEL 2: NOTIFIKASI JIKA DALAM MODE MANUAL -->
    <div x-show="formMode === 'manual'" class="p-3.5 rounded-xl bg-slate-100 dark:bg-white/[0.04] border border-black/5 dark:border-white/10 text-xs text-slate-600 dark:text-slate-300 flex flex-wrap items-center justify-between gap-2.5 mb-6">
        <div class="flex items-center gap-2.5">
            <i data-lucide="info" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
            <span><strong>Mode Input Manual Aktif</strong> — Anda dapat mengisi atau merevisi seluruh seksi formulir kepabeanan BC 3.0 (PEB) di bawah secara mandiri.</span>
        </div>
        <span class="text-[11px] font-medium text-slate-500 dark:text-slate-400"><span class="text-rose-500 font-bold">*</span> Wajib diisi sesuai skema CEISA 4.0</span>
    </div>

    <form action="{{ route('bc30.store') }}" method="POST" id="bc30Form" class="space-y-6">
        @csrf
        @if($selectedShipment)
            <input type="hidden" name="shipment_id" value="{{ $selectedShipment->id }}">
        @endif

        @if($errors->any())
            <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/40 border border-rose-200 dark:border-rose-900/60 text-rose-800 dark:text-rose-200 text-xs space-y-1.5 shadow-xs">
                <div class="flex items-center gap-2 font-bold">
                    <i data-lucide="alert-circle" class="w-4 h-4 text-rose-600 shrink-0"></i>
                    <span>Mohon perbaiki kesalahan input sebelum menyimpan dokumen BC 3.0:</span>
                </div>
                <ul class="list-disc pl-6 space-y-0.5 text-[11px]">
                    @foreach($errors->all() as $err)
                        <li>{{ $err }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <!-- 1. Header & Kantor Pabean -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">1</span>
                <span>Kantor Pabean Muat & Kategori Ekspor</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kantor Pabean Pemuatan Ekspor <span class="text-rose-500">*</span></label>
                    <select name="kode_kantor" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        @foreach($kantorList as $code => $name)
                            <option value="{{ $code }}" {{ old('kode_kantor', '040300') === (string) $code ? 'selected' : '' }}>{{ $code }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Ekspor</label>
                    <input type="text" value="1 - Ekspor Umum / Biasa" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400" readonly>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Cara Perdagangan</label>
                    <input type="text" value="1 - Biasa (Tanpa Imbal Dagang)" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400" readonly>
                </div>
            </div>
        </div>

        <!-- 2. Data Entitas Stakeholder -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">2</span>
                <span>Entitas Kepabeanan Ekspor</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
                <!-- Eksportir (Lokal) -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10">
                    <span class="inline-block px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] font-bold text-[10px] mb-2">EKSPORTIR (KODE 2)</span>
                    <div class="space-y-2">
                        <div>
                            <label class="block text-slate-500 dark:text-slate-400 font-medium">Nama Perusahaan Eksportir</label>
                            <input type="text" value="{{ $selectedShipment?->client?->name ?? config('ceisa.company.name') }}" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] font-semibold text-slate-800 dark:text-white" readonly>
                        </div>
                        <div class="grid grid-cols-2 gap-2">
                            <div>
                                <label class="block text-slate-500 dark:text-slate-400 font-medium">NPWP 15/16 Digit</label>
                                <input type="text" value="{{ $selectedShipment?->client?->npwp ?? config('ceisa.company.npwp') }}" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] font-mono tabular-nums text-slate-700 dark:text-slate-300" readonly>
                            </div>
                            <div>
                                <label class="block text-slate-500 dark:text-slate-400 font-medium">NIB</label>
                                <input type="text" value="{{ $selectedShipment?->client?->nib ?? config('ceisa.company.nib') }}" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#1C1C1E] font-mono tabular-nums text-slate-700 dark:text-slate-300" readonly>
                            </div>
                        </div>
                    </div>
                </div>

                <!-- Pembeli Luar Negeri -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10">
                    <span class="inline-block px-2 py-0.5 rounded bg-slate-200 dark:bg-white/10 text-slate-800 dark:text-slate-200 font-bold text-[10px] mb-2">PEMBELI LUAR NEGERI (KODE 6 / 8)</span>
                    <div class="space-y-2">
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2">
                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Nama Pembeli (Buyer) <span class="text-rose-500">*</span></label>
                                <input type="text" name="buyer_nama"
                                       value="{{ old('buyer_nama', '') }}"
                                       placeholder="Contoh: SINGAPORE TRADING PTE LTD"
                                       class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                            </div>
                            <div>
                                <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Negara Tujuan Ekspor <span class="text-rose-500">*</span></label>
                                <select name="buyer_negara" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                                    <option value="SG" {{ old('buyer_negara', 'SG') === 'SG' ? 'selected' : '' }}>SG - Singapura</option>
                                    <option value="US" {{ old('buyer_negara') === 'US' ? 'selected' : '' }}>US - Amerika Serikat</option>
                                    <option value="JP" {{ old('buyer_negara') === 'JP' ? 'selected' : '' }}>JP - Jepang</option>
                                    <option value="CN" {{ old('buyer_negara') === 'CN' ? 'selected' : '' }}>CN - Tiongkok</option>
                                    <option value="MY" {{ old('buyer_negara') === 'MY' ? 'selected' : '' }}>MY - Malaysia</option>
                                    <option value="DE" {{ old('buyer_negara') === 'DE' ? 'selected' : '' }}>DE - Jerman</option>
                                    <option value="NL" {{ old('buyer_negara') === 'NL' ? 'selected' : '' }}>NL - Belanda</option>
                                    <option value="AU" {{ old('buyer_negara') === 'AU' ? 'selected' : '' }}>AU - Australia</option>
                                </select>
                            </div>
                        </div>
                        <div>
                            <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Alamat Pembeli Luar Negeri</label>
                            <input type="text" name="buyer_alamat"
                                   value="{{ old('buyer_alamat', '') }}"
                                   placeholder="Alamat lengkap penerima / buyer di negara tujuan (opsional)"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Transportasi & Dokumen Pelengkap -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">3</span>
                <span>Pengangkutan Ekspor & Dokumen</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-5 gap-4 text-xs mb-4">
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Kapal / Sarana Pengangkut Ekspor <span class="text-rose-500">*</span></label>
                    <input type="text" name="nama_sarana_pengangkut"
                           value="{{ old('nama_sarana_pengangkut', $selectedShipment ? trim(($selectedShipment->vessel_name ?? $selectedShipment->nama_kapal ?? '')) : '') }}"
                           placeholder="Contoh: MV CMA CGM SINGAPORE"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. Voyage / Flight</label>
                    <input type="text" name="nomor_voyage"
                           value="{{ old('nomor_voyage', $selectedShipment?->voyage_no ?? '') }}"
                           placeholder="Contoh: V.045N"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono uppercase">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Muat <span class="text-rose-500">*</span></label>
                    <input type="text" name="pelabuhan_muat"
                           value="{{ old('pelabuhan_muat', $selectedShipment->pelabuhan_muat ?? 'IDTPP') }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono uppercase" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Tujuan Bongkar <span class="text-rose-500">*</span></label>
                    <input type="text" name="pelabuhan_bongkar"
                           value="{{ old('pelabuhan_bongkar', $selectedShipment->pelabuhan_bongkar ?? '') }}"
                           placeholder="Contoh: SGSIN"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono uppercase" required>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Ekspor Invoice <span class="text-rose-500">*</span></label>
                    <input type="text" name="invoice_no"
                           value="{{ old('invoice_no', $selectedShipment ? ('EXP-INV/' . ($selectedShipment->nomor_bl_awb ?? date('Ymd'))) : '') }}"
                           placeholder="Contoh: INV-EXP-2026-001"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Invoice Ekspor <span class="text-rose-500">*</span></label>
                    <input type="date" name="invoice_date" value="{{ old('invoice_date', date('Y-m-d')) }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Booking Pelayaran / BL</label>
                    <input type="text" name="bl_no"
                           value="{{ old('bl_no', $selectedShipment->nomor_bl_awb ?? '') }}"
                           placeholder="Contoh: BKG-EGLV-918230"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono">
                </div>
            </div>
        </div>

        <!-- 3B. Kesiapan Barang (PKB / Stuffing) & Bank Devisa (DHE) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">3B</span>
                <span>Kesiapan Barang Ekspor & Bank Devisa DHE (Mandatory CEISA 4.0)</span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs mb-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama PIC Barang <span class="text-rose-500">*</span></label>
                    <input type="text" name="pic_pembuat" value="{{ old('pic_pembuat', auth()->user()?->name ?? '') }}"
                           placeholder="Nama PIC stuffing"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-bold" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. HP / Telepon PIC <span class="text-rose-500">*</span></label>
                    <input type="text" name="telepon_pembuat" value="{{ old('telepon_pembuat', '') }}"
                           placeholder="0812xxxxxxxx"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Lokasi Siap Periksa / Stuffing <span class="text-rose-500">*</span></label>
                    <input type="text" name="lokasi_siap_periksa" value="{{ old('lokasi_siap_periksa', $selectedShipment->tps_location ?? '') }}"
                           placeholder="Contoh: JICT CY / GUDANG CIKARANG"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Kesiapan Periksa <span class="text-rose-500">*</span></label>
                    <input type="date" name="tanggal_periksa" value="{{ old('tanggal_periksa', date('Y-m-d')) }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Bank DHE <span class="text-rose-500">*</span></label>
                    <select name="bank_kode" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                        <option value="BMRI" {{ old('bank_kode', 'BMRI') === 'BMRI' ? 'selected' : '' }}>BMRI - Bank Mandiri</option>
                        <option value="BBCA" {{ old('bank_kode') === 'BBCA' ? 'selected' : '' }}>BBCA - Bank Central Asia</option>
                        <option value="BBNI" {{ old('bank_kode') === 'BBNI' ? 'selected' : '' }}>BBNI - Bank Negara Indonesia</option>
                        <option value="BBRI" {{ old('bank_kode') === 'BBRI' ? 'selected' : '' }}>BBRI - Bank Rakyat Indonesia</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Bank Devisa Hasil Ekspor (DHE) <span class="text-rose-500">*</span></label>
                    <input type="text" name="bank_nama" value="{{ old('bank_nama', 'PT BANK MANDIRI (PERSERO) TBK') }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-bold" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Cara Penyerahan Barang (Incoterms)</label>
                    <input type="text" value="FOB - Free On Board" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400 font-mono" readonly>
                </div>
            </div>
        </div>

        <!-- 4. Valuasi Ekspor & Kurs KMK -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-2 mb-4 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm">
                    <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">4</span>
                    <span>Valuasi Ekspor (FOB) &amp; Kurs NDPBM</span>
                </div>
                <div class="flex items-center space-x-2 text-[11px] text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-[#2C2C2E] px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10">
                    <span id="kmkDot" class="w-2 h-2 rounded-full {{ ($activeKurs['is_fallback'] ?? false) ? 'bg-amber-500' : 'bg-emerald-500' }}"></span>
                    <span>KMK: <strong id="kmkBadge" class="text-slate-800 dark:text-white">{{ $activeKurs['nomor_kmk'] ?? 'KMK-NDPBM' }}</strong></span>
                    <span id="kmkFallbackBadge" class="{{ ($activeKurs['is_fallback'] ?? false) ? '' : 'hidden' }} px-1.5 py-0.5 rounded bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300 font-bold text-[10px]">Fallback</span>
                    <span class="text-slate-400 dark:text-white/20">|</span>
                    <span id="kmkPeriode" class="text-slate-500 dark:text-slate-400 font-mono">{{ $activeKurs['tanggal_mulai'] ?? '' }} s/d {{ $activeKurs['tanggal_selesai'] ?? '' }}</span>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs mb-4">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Valuta Ekspor <span class="text-rose-500">*</span></label>
                    <select name="kode_valuta" id="kode_valuta" onchange="fetchKurs(this.value)" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold focus:ring-2 focus:ring-[#0284c7]">
                        <option value="USD" {{ ($selectedShipment->kode_valuta ?? $selectedShipment->currency ?? 'USD') === 'USD' ? 'selected' : '' }}>USD (US Dollar)</option>
                        <option value="SGD" {{ ($selectedShipment->kode_valuta ?? $selectedShipment->currency ?? '') === 'SGD' ? 'selected' : '' }}>SGD (Singapore Dollar)</option>
                        <option value="EUR" {{ ($selectedShipment->kode_valuta ?? $selectedShipment->currency ?? '') === 'EUR' ? 'selected' : '' }}>EUR (Euro)</option>
                        <option value="JPY" {{ ($selectedShipment->kode_valuta ?? $selectedShipment->currency ?? '') === 'JPY' ? 'selected' : '' }}>JPY (Japanese Yen)</option>
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-semibold text-slate-700 dark:text-slate-300">Kurs KMK Rp <span class="text-rose-500">*</span></label>
                        <button type="button" onclick="fetchKurs(document.getElementById('kode_valuta').value)" class="text-[10px] text-[#0284c7] hover:underline font-bold cursor-pointer">Refresh Kurs</button>
                    </div>
                    <input type="number" step="0.01" name="ndbm_kurs" id="ndbm_kurs"
                           value="{{ old('ndbm_kurs', $activeKurs['nilai_kurs'] ?? 15850.00) }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-emerald-700 dark:text-emerald-400 tabular-nums" required oninput="calculateFob()">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Total Nilai FOB <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" name="fob" id="fob"
                           value="{{ old('fob', $selectedShipment->total_nilai_valuta ?? $selectedShipment->total_cif ?? '') }}"
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-[#0284c7] tabular-nums" required oninput="calculateFob()">
                </div>
                <div class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800/60">
                    <span class="block text-[10px] font-bold text-[#0284c7] uppercase">Valuasi Ekspor IDR</span>
                    <span id="fobIdrDisplay" class="font-mono font-black text-sm text-sky-900 dark:text-sky-200 tabular-nums">Rp {{ number_format((float)($selectedShipment->total_nilai_valuta ?? 0) * (float)($activeKurs['nilai_kurs'] ?? 15850), 0, ',', '.') }}</span>
                    <div id="estBkIdrDisplay" class="text-[10px] text-slate-600 dark:text-slate-300 font-medium tabular-nums mt-0.5">Est. Bea Keluar: Rp 0</div>
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Freight (Opsional)</label>
                    <input type="number" step="0.01" name="freight" value="{{ old('freight', 0) }}" placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Asuransi (Opsional)</label>
                    <input type="number" step="0.01" name="asuransi" value="{{ old('asuransi', 0) }}" placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Bruto Ekspor (KG) <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" name="bruto" id="create_bruto_bc30"
                           value="{{ old('bruto', $selectedShipment->total_bruto ?? '') }}"
                           oninput="validateCreateWeights()"
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto Ekspor (KG) <span class="text-rose-500">*</span></label>
                    <input type="number" step="0.01" name="netto" id="create_netto_bc30"
                           value="{{ old('netto', $selectedShipment->total_netto ?? '') }}"
                           oninput="validateCreateWeights()"
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required>
                    <div id="create_weight_warn" class="hidden text-[10px] font-bold text-rose-600 dark:text-rose-400 mt-1">⚠ Netto melebihi Bruto!</div>
                </div>
            </div>

            <!-- Live FOB Reconciliation Bar -->
            <div class="mt-3 pt-3 border-t border-slate-100 dark:border-white/10 flex flex-wrap items-center justify-between gap-2 text-[11px]">
                <span class="text-slate-500 dark:text-slate-400">Rekonsiliasi FOB Header vs Total FOB Rincian Barang:</span>
                <div class="flex items-center gap-2 font-mono">
                    <span class="text-slate-700 dark:text-slate-300">Sum Barang: <strong id="sumBarangFobDisplay">0.00</strong></span>
                    <span id="fobReconcileBadge" class="px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">Menunggu Input</span>
                </div>
            </div>
        </div>

        <!-- 5. Rincian Barang Ekspor & Bea Keluar (BK) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center justify-between mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm">
                    <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">5</span>
                    <span>Komoditas Barang Ekspor &amp; Tarif Bea Keluar (BK)</span>
                </div>
                <div class="flex items-center gap-2">
                    <span id="barang_count_badge_bc30" class="text-[11px] text-slate-400 font-mono">
                        {{ is_countable($itemList) ? count($itemList) : 0 }} Barang
                    </span>
                    <button type="button" onclick="addManualBarangRowBc30()"
                            class="h-8 px-3 rounded-xl bg-[#0284c7]/10 hover:bg-[#0284c7]/20 text-[#0284c7] text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Barang</span>
                    </button>
                </div>
            </div>

            <div id="barang_container_bc30">
            @foreach($itemList ?? [] as $idx => $item)
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4 transition-all hover:border-[#0284c7]/40 barang-row-bc30">
                    <div class="flex items-center justify-between mb-2">
                        <div class="flex items-center gap-2">
                            <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300 font-mono">Barang #{{ $idx + 1 }}</span>
                            <span class="px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/60 text-[#0284c7] text-[9px] font-bold font-mono">PEB EKSPOR</span>
                        </div>
                        <button type="button" onclick="removeBarangRowBc30(this)" class="text-[10px] text-rose-600 dark:text-rose-400 font-bold hover:underline cursor-pointer">Hapus</button>
                    </div>
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                        <div>
                            <div class="flex items-center justify-between mb-1">
                                <label class="block font-semibold text-slate-700 dark:text-slate-300">HS Code Ekspor <span class="text-rose-500">*</span></label>
                                <button type="button" onclick="quickAiHsLookupBc30(this, {{ $idx }})" class="inline-flex items-center gap-1 text-[10px] text-[#0284c7] font-bold hover:underline cursor-pointer"><i data-lucide="sparkles" class="w-3 h-3"></i><span>Cek AI</span></button>
                            </div>
                            <input type="text" name="barang[{{ $idx }}][hs_code]"
                                   value="{{ old("barang.$idx.hs_code", str_replace('.', '', $item->kode_hs ?? '')) }}"
                                   placeholder="8-digit HS Code"
                                   oninput="validateHsInputBc30(this, {{ $idx }})"
                                   onchange="lookupHsRow(this, {{ $idx }})"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono font-bold" required>
                            <div id="hs_badge_{{ $idx }}" class="hidden mt-1 p-1.5 rounded-lg text-[10px]"></div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Ekspor <span class="text-rose-500">*</span></label>
                            <input type="text" name="barang[{{ $idx }}][uraian]"
                                   value="{{ old("barang.$idx.uraian", $item->uraian_barang ?? '') }}"
                                   placeholder="Uraian barang ekspor sesuai invoice"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek &amp; Spesifikasi</label>
                            <input type="text" name="barang[{{ $idx }}][merk]" value="{{ old("barang.$idx.merk", $item->merk ?? '') }}" placeholder="-" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah <span class="text-rose-500">*</span></label>
                            <input type="number" name="barang[{{ $idx }}][jumlah]"
                                   value="{{ old("barang.$idx.jumlah", $item->jumlah_kemasan ?? '') }}"
                                   placeholder="0"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan <span class="text-rose-500">*</span></label>
                            <input type="text" name="barang[{{ $idx }}][kemasan]"
                                   value="{{ old("barang.$idx.kemasan", $item->jenis_kemasan ?? 'PK') }}"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono uppercase" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas <span class="text-rose-500">*</span></label>
                            <input type="number" step="0.01" name="barang[{{ $idx }}][fob]"
                                   value="{{ old("barang.$idx.fob", $item->nilai_fob ?? '') }}"
                                   placeholder="0.00"
                                   oninput="calculateFob()"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-fob-input" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Bea Keluar (BK) %</label>
                            <input type="number" step="0.1" name="barang[{{ $idx }}][tarif_bk]"
                                   value="{{ old("barang.$idx.tarif_bk", $item->tarif_bk ?? 0.0) }}"
                                   oninput="calculateFob()"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-bk-input">
                        </div>
                    </div>
                </div>
            @endforeach
            </div>
        </div>

        <!-- 6. Kontainer Ekspor -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">6</span>
                <span>Petikemas Ekspor (Opsional untuk LCL / Udara)</span>
            </div>
            @php $initKontainer = old('nomor_kontainer', $selectedShipment->nomor_kontainer ?? ''); @endphp
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Kontainer Ekspor</label>
                    <input type="text" name="nomor_kontainer" id="nomor_kontainer_bc30"
                           value="{{ $initKontainer }}"
                           oninput="updateTipeMuatBc30(this.value)"
                           placeholder="Kosongkan jika LCL / Udara (ISO 4 huruf + 7 angka)"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold uppercase">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Ukuran Petikemas</label>
                    <select name="ukuran_kontainer" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono">
                        <option value="40" selected>40 Feet Standard / HC</option>
                        <option value="20">20 Feet Standard</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tipe Muat</label>
                    <input type="text" id="tipe_muat_bc30"
                           value="{{ trim((string) $initKontainer) !== '' ? 'FCL - Full Container Load' : 'LCL / Curah / Udara (Tanpa Petikemas)' }}"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400 font-mono" readonly>
                </div>
            </div>
        </div>

        <!-- Tombol Submit & Action Bar -->
        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
            <a href="{{ route('bc30.index') }}"
               class="btn-apple-gray h-11 sm:h-10 w-full sm:w-auto px-5 inline-flex items-center justify-center gap-2 whitespace-nowrap">
                <i data-lucide="arrow-left" class="w-4 h-4 shrink-0"></i>
                <span>Batal</span>
            </a>
            <button type="submit"
                    class="btn-apple-filled h-11 sm:h-10 w-full sm:w-auto px-6 inline-flex items-center justify-center gap-2 whitespace-nowrap cursor-pointer">
                <span>Simpan &amp; Lanjut Wizard</span>
                <i data-lucide="arrow-right" class="w-4 h-4 shrink-0"></i>
            </button>
        </div>
    </form>
</div>

<script>
    async function fetchKurs(valuta) {
        if (!valuta) return;
        const kursInput = document.getElementById('ndbm_kurs');
        const badge = document.getElementById('kmkBadge');
        const periode = document.getElementById('kmkPeriode');
        const fallbackBadge = document.getElementById('kmkFallbackBadge');
        const kmkDot = document.getElementById('kmkDot');

        kursInput.classList.add('opacity-50');
        try {
            const res = await fetch(`/ceisa/kurs/${valuta}`);
            const data = await res.json();
            if (data && data.nilai_kurs) {
                kursInput.value = parseFloat(data.nilai_kurs).toFixed(2);
                if (badge) badge.innerText = data.nomor_kmk || 'KMK-NDPBM';
                if (periode) periode.innerText = (data.tanggal_mulai || '') + ' s/d ' + (data.tanggal_selesai || '');
                if (fallbackBadge) fallbackBadge.classList.toggle('hidden', !data.is_fallback);
                if (kmkDot) {
                    kmkDot.classList.toggle('bg-amber-500', !!data.is_fallback);
                    kmkDot.classList.toggle('bg-emerald-500', !data.is_fallback);
                }
                calculateFob();
            }
        } catch (e) {
            console.error('Gagal fetch kurs CEISA:', e);
        } finally {
            kursInput.classList.remove('opacity-50');
        }
    }

    function calculateFob() {
        const kurs = parseFloat(document.getElementById('ndbm_kurs')?.value) || 0;
        const fob = parseFloat(document.getElementById('fob')?.value) || 0;
        const fobIdr = fob * kurs;
        const fobEl = document.getElementById('fobIdrDisplay');
        if (fobEl) fobEl.innerText = 'Rp ' + Math.round(fobIdr).toLocaleString('id-ID');

        let sumBarangFob = 0;
        let estBkIdr = 0;
        document.querySelectorAll('#barang_container_bc30 .barang-row-bc30').forEach(row => {
            const rowFob = parseFloat(row.querySelector('.barang-fob-input')?.value) || 0;
            const rowBk = parseFloat(row.querySelector('.barang-bk-input')?.value) || 0;
            sumBarangFob += rowFob;
            estBkIdr += rowFob * kurs * (rowBk / 100);
        });

        const bkEl = document.getElementById('estBkIdrDisplay');
        if (bkEl) bkEl.innerText = 'Est. Bea Keluar: Rp ' + Math.round(estBkIdr).toLocaleString('id-ID');

        const sumEl = document.getElementById('sumBarangFobDisplay');
        if (sumEl) sumEl.innerText = sumBarangFob.toFixed(2);

        const recBadge = document.getElementById('fobReconcileBadge');
        if (recBadge) {
            if (fob <= 0 && sumBarangFob <= 0) {
                recBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300';
                recBadge.innerText = 'Menunggu Input';
            } else if (Math.abs(fob - sumBarangFob) < 0.05) {
                recBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-emerald-100 dark:bg-emerald-950/60 text-emerald-700 dark:text-emerald-300';
                recBadge.innerText = '✓ Cocok (Balanced)';
            } else {
                const diff = (fob - sumBarangFob).toFixed(2);
                recBadge.className = 'px-2 py-0.5 rounded-full text-[10px] font-bold bg-amber-100 dark:bg-amber-950/60 text-amber-700 dark:text-amber-300';
                recBadge.innerText = `Selisih ${diff}`;
            }
        }
    }

    function validateCreateWeights() {
        const bruto = parseFloat(document.getElementById('create_bruto_bc30')?.value) || 0;
        const netto = parseFloat(document.getElementById('create_netto_bc30')?.value) || 0;
        const warn = document.getElementById('create_weight_warn');
        const invalid = bruto > 0 && netto > bruto;
        if (warn) warn.classList.toggle('hidden', !invalid);
        return !invalid;
    }

    function validateHsInputBc30(input, idx) {
        const clean = (input.value || '').replace(/[^0-9]/g, '');
        const badge = document.getElementById(`hs_badge_${idx}`);
        if (!badge) return;
        if (clean.length > 0 && clean.length !== 8) {
            badge.classList.remove('hidden');
            badge.className = 'mt-1 p-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-700 dark:text-amber-300 text-[10px] font-medium';
            badge.innerText = `Masukkan 8 digit kode HS BTKI (${clean.length}/8 digit)`;
        } else if (clean.length === 0) {
            badge.classList.add('hidden');
        }
    }

    function updateTipeMuatBc30(val) {
        const el = document.getElementById('tipe_muat_bc30');
        if (!el) return;
        el.value = String(val || '').trim() !== ''
            ? 'FCL - Full Container Load'
            : 'LCL / Curah / Udara (Tanpa Petikemas)';
    }

    function removeBarangRowBc30(btn) {
        const container = document.getElementById('barang_container_bc30');
        if (!container) return;
        if (container.querySelectorAll('.barang-row-bc30').length <= 1) {
            Swal?.fire({
                icon: 'info',
                title: 'Minimal 1 Barang',
                text: 'Dokumen PEB BC 3.0 wajib memiliki minimal 1 pos barang ekspor.',
                confirmButtonColor: '#0284c7'
            });
            return;
        }
        btn.closest('.barang-row-bc30')?.remove();
        const badge = document.getElementById('barang_count_badge_bc30');
        if (badge) badge.textContent = container.querySelectorAll('.barang-row-bc30').length + ' Barang';
        calculateFob();
    }

    async function lookupHsRow(input, idx) {
        const val = input.value.replace(/[^0-9]/g, '');
        if (!val || val.length < 4) return;
        const badge = document.getElementById(`hs_badge_${idx}`);
        try {
            const res = await fetch(`/ceisa/tarif-hs/${val}`);
            const data = await res.json();
            if (data && data.success) {
                const uraianInput = document.querySelector(`input[name="barang[${idx}][uraian]"]`);
                const bkInput = document.querySelector(`input[name="barang[${idx}][tarif_bk]"]`);

                if (uraianInput && (!uraianInput.value || uraianInput.value === 'KOMODITAS EKSPOR')) {
                    uraianInput.value = data.desc || '';
                }
                if (bkInput && data.bk !== undefined) {
                    bkInput.value = data.bk;
                    calculateFob();
                }

                if (badge) {
                    badge.classList.remove('hidden');
                    if (data.has_lartas) {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-[10px] font-medium';
                        badge.innerHTML = `⚠️ <strong>Lartas Ekspor:</strong> ${data.lartas}`;
                    } else {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-[10px] font-medium';
                        badge.innerHTML = `✓ Bebas Lartas Ekspor`;
                    }
                }
            }
        } catch (e) {
            console.error('Error lookup HS row:', e);
        }
    }

    async function quickAiHsLookupBc30(btn, idx) {
        const uraianInput = document.querySelector(`input[name="barang[${idx}][uraian]"]`);
        const hsInput = document.querySelector(`input[name="barang[${idx}][hs_code]"]`);
        const badge = document.getElementById(`hs_badge_${idx}`);
        const modelSelect = document.querySelector('select[x-model="selectedModel"]');
        const selectedModel = modelSelect ? modelSelect.value : 'cx/gpt-6-astra';

        const text = uraianInput?.value?.trim();
        if (!text) {
            Swal.fire({
                icon: 'warning',
                title: 'Uraian Barang Ekspor Kosong',
                text: 'Silakan isi uraian barang ekspor terlebih dahulu untuk klasifikasi AI.',
                confirmButtonColor: '#0284c7'
            });
            uraianInput?.focus();
            return;
        }

        const originalText = btn.innerHTML;
        btn.disabled = true;
        btn.innerHTML = `<span class="inline-flex items-center gap-1"><svg class="animate-spin h-3 w-3 text-[#0284c7]" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8V0C5.373 0 0 5.373 0 12h4zm2 5.291A7.962 7.962 0 014 12H0c0 3.042 1.135 5.824 3 7.938l3-2.647z"></path></svg> AI Menganalisa...</span>`;

        try {
            const res = await fetch('{{ route('ai.classify-hs') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}'
                },
                body: JSON.stringify({
                    text: text,
                    direction: 'export',
                    model: selectedModel
                })
            });
            const data = await res.json();
            if (data.status === 'success' && data.data) {
                const item = data.data;
                const cleanHs = (item.hs_code || '').replace(/[^0-9]/g, '');
                if (hsInput && cleanHs) {
                    hsInput.value = cleanHs;
                }
                const bkInput = document.querySelector(`input[name="barang[${idx}][tarif_bk]"]`);
                if (bkInput && item.rates?.bk !== undefined) {
                    bkInput.value = item.rates.bk;
                    calculateFob();
                }

                if (badge) {
                    badge.classList.remove('hidden');
                    if (item.has_lartas) {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-[10px] font-medium';
                        badge.innerHTML = `⚠️ <strong>Lartas Ekspor (${item.lartas_category || 'Wajib Izin'}):</strong> ${item.lartas_info || 'Perlu Rekomendasi/Eksportir Terdaftar'}`;
                    } else {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-[10px] font-medium';
                        badge.innerHTML = `✓ Bebas Lartas Ekspor`;
                    }
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Klasifikasi AI Ekspor Gagal',
                    text: data.message || 'Gagal mengklasifikasikan barang ekspor via AI.',
                    confirmButtonColor: '#0284c7'
                });
            }
        } catch (err) {
            console.error('Error quick AI HS export lookup:', err);
            Swal.fire({
                icon: 'error',
                title: 'Kesalahan Jaringan',
                text: 'Terjadi kesalahan koneksi saat klasifikasi AI.',
                confirmButtonColor: '#0284c7'
            });
        } finally {
            btn.disabled = false;
            btn.innerHTML = originalText;
        }
    }

    function addManualBarangRowBc30() {
        const container = document.getElementById('barang_container_bc30');
        if (!container) return;
        const idx = container.querySelectorAll('.barang-row-bc30').length;
        const rowHtml = `
            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4 transition-all hover:border-[#0284c7]/40 barang-row-bc30">
                <div class="flex items-center justify-between mb-2">
                    <div class="flex items-center gap-2">
                        <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300 font-mono">Barang #${idx + 1}</span>
                        <span class="px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/60 text-[#0284c7] text-[9px] font-bold font-mono">PEB EKSPOR</span>
                    </div>
                    <button type="button" onclick="removeBarangRowBc30(this)" class="text-[10px] text-rose-600 dark:text-rose-400 font-bold hover:underline cursor-pointer">Hapus</button>
                </div>
                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <label class="block font-semibold text-slate-700 dark:text-slate-300">HS Code Ekspor *</label>
                            <button type="button" onclick="quickAiHsLookupBc30(this, ${idx})" class="inline-flex items-center gap-1 text-[10px] text-[#0284c7] font-bold hover:underline cursor-pointer"><i data-lucide="sparkles" class="w-3 h-3"></i><span>Cek AI</span></button>
                        </div>
                        <input type="text" name="barang[${idx}][hs_code]" oninput="validateHsInputBc30(this, ${idx})" onchange="lookupHsRow(this, ${idx})" placeholder="8-digit HS Code" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono font-bold" required>
                        <div id="hs_badge_${idx}" class="hidden mt-1 p-1.5 rounded-lg text-[10px]"></div>
                    </div>
                    <div class="sm:col-span-2">
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas Ekspor *</label>
                        <input type="text" name="barang[${idx}][uraian]" placeholder="Uraian barang ekspor" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek</label>
                        <input type="text" name="barang[${idx}][merk]" placeholder="-" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                    </div>
                </div>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah *</label>
                        <input type="number" name="barang[${idx}][jumlah]" value="1" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan *</label>
                        <input type="text" name="barang[${idx}][kemasan]" value="PK" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono uppercase" required>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas *</label>
                        <input type="number" step="0.01" name="barang[${idx}][fob]" placeholder="0.00" oninput="calculateFob()" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-fob-input" required>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif BK %</label>
                        <input type="number" step="0.1" name="barang[${idx}][tarif_bk]" value="0" oninput="calculateFob()" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums barang-bk-input">
                    </div>
                </div>
            </div>`;
        container.insertAdjacentHTML('beforeend', rowHtml);
        const badge = document.getElementById('barang_count_badge_bc30');
        if (badge) badge.textContent = container.querySelectorAll('.barang-row-bc30').length + ' Barang';
        if (window.lucide) window.lucide.createIcons();
    }

    document.addEventListener('DOMContentLoaded', () => {
        calculateFob();
        validateCreateWeights();
    });
</script>

<!-- Modal Form Buat Pengajuan BC 3.0 (PEB) Cerdas (Sama seperti Tim Document) -->
@include('core.components.smart_document_create_modal', [
    'modalId' => 'modal-create-bc30-page',
    'pfx' => 'bc30_pg_',
    'defaultType' => 'EXPORT',
    'lockType' => true,
    'defaultAfterAction' => 'fill_bc_form',
    'title' => 'Buat Pengajuan Ekspor BC 3.0 (PEB)',
    'subtitle' => 'Unggah berkas kargo (Booking Confirmation, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PEB BC 3.0 secara otomatis.',
    'clients' => $clients,
    'vendors' => $vendors
])
@endsection

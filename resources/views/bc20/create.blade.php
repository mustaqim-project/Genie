@extends('layouts.app')

@section('title', 'Form Pengajuan BC 2.0 (PIB)')

@section('content')
@push('styles')
<script>
function bc20FormManager() {
    return {
        formMode: '{{ $selectedShipment ? "auto" : "auto" }}',
        selectedModel: 'cx/gpt-6-astra',
        scanning: false,
        scanned: false,
        fileNames: { bl: '', invoice: '', pl: '', other: '' },
        updateFileName(type, event) {
            const files = event.target.files;
            if (files && files[0]) {
                this.fileNames[type] = files[0].name;
            }
        },
        async scanAndExtractFiles() {
            const blInput = document.getElementById('bc20-bl-file');
            const invInput = document.getElementById('bc20-inv-file');
            const plInput = document.getElementById('bc20-pl-file');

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
                        window.SwalToast.fire({ icon: 'success', title: 'Data dokumen berhasil dipindai & diekstrak!' });
                    }
                    setTimeout(() => {
                        document.getElementById('bc20Form')?.scrollIntoView({ behavior: 'smooth', block: 'start' });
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
                if (el) el.value = d.vessel_name + (d.voyage_number ? ' VOY. ' + d.voyage_number : '');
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
            if (d.supplier_name) {
                const el = document.querySelector('[name="supplier_nama"]');
                if (el) el.value = d.supplier_name;
            }
            if (d.supplier_country) {
                const el = document.querySelector('[name="supplier_negara"]');
                if (el) el.value = d.supplier_country;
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
            if (d.freight) {
                const el = document.getElementById('freight');
                if (el) el.value = parseFloat(d.freight).toFixed(2);
            }
            if (d.asuransi) {
                const el = document.getElementById('asuransi');
                if (el) el.value = parseFloat(d.asuransi).toFixed(2);
            }
            if (d.total_bruto) {
                const el = document.querySelector('[name="bruto"]');
                if (el) el.value = parseFloat(d.total_bruto).toFixed(2);
            }
            if (d.total_netto) {
                const el = document.querySelector('[name="netto"]');
                if (el) el.value = parseFloat(d.total_netto).toFixed(2);
            }

            // Populate seluruh HS code & item barang hasil ekstraksi AI
            if (d.items && d.items.length > 0) {
                const container = document.getElementById('barang_container_bc20');
                if (container) {
                    container.innerHTML = '';
                    d.items.forEach((item, idx) => {
                        const cleanHs = (item.kode_hs || item.hs_code || '').replace(/[^0-9]/g, '');
                        const desc = item.uraian_barang || item.description || item.uraian || 'KOMODITAS IMPOR';
                        const qty = item.jumlah_kemasan || item.qty || 1;
                        const kemasan = item.jenis_kemasan || item.kemasan || 'CTN';
                        const fob = parseFloat(item.nilai_fob || item.fob || item.cif_price || 0).toFixed(2);
                        const bm = parseFloat(item.tarif_bm_persen ?? item.tarif_bm ?? 5.0).toFixed(1);
                        const ppn = parseFloat(item.tarif_ppn_persen ?? item.tarif_ppn ?? 11.0).toFixed(1);
                        const pph = parseFloat(item.tarif_pph_persen ?? item.tarif_pph ?? 2.5).toFixed(1);

                        const rowHtml = `
                            <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4 transition-all hover:border-[#0284c7]/40">
                                <div class="flex items-center justify-between mb-2">
                                    <span class="text-[11px] font-bold text-slate-700 dark:text-slate-300 font-mono">Barang #${idx + 1}</span>
                                    <span class="px-2 py-0.5 rounded bg-sky-100 text-sky-800 text-[9px] font-bold font-mono">AI MATCHED</span>
                                </div>
                                <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                                    <div>
                                        <div class="flex items-center justify-between mb-1">
                                            <label class="block font-semibold text-slate-700 dark:text-slate-300">HS Code (BTKI) *</label>
                                            <button type="button" onclick="quickAiHsLookupBc20(this, ${idx})" class="inline-flex items-center gap-1 text-[10px] text-[#0284c7] font-bold hover:underline cursor-pointer"><i data-lucide="sparkles" class="w-3 h-3"></i><span>Cek AI</span></button>
                                        </div>
                                        <input type="text" name="barang[${idx}][hs_code]" 
                                               value="${cleanHs}" 
                                               onchange="lookupHsRow(this, ${idx})"
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono font-bold" required>
                                        <div id="hs_badge_${idx}" class="mt-1 p-1.5 rounded-lg text-[10px] ${item.has_lartas ? 'bg-amber-50 border border-amber-200 text-amber-800' : 'bg-emerald-50 border border-emerald-200 text-emerald-800'}">
                                            ${item.has_lartas ? '⚠️ <strong>Lartas:</strong> ' + (item.lartas_info || 'Wajib Izin') : '✓ Bebas Lartas (Non-Lartas)'}
                                        </div>
                                    </div>
                                    <div class="sm:col-span-2">
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas *</label>
                                        <input type="text" name="barang[${idx}][uraian]" 
                                               value="${desc}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek & Tipe</label>
                                        <input type="text" name="barang[${idx}][merk]" value="${item.merk || 'STANDARD'}" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                                    </div>
                                </div>

                                <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-xs">
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah</label>
                                        <input type="number" name="barang[${idx}][jumlah]" 
                                               value="${qty}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kemasan</label>
                                        <input type="text" name="barang[${idx}][kemasan]" 
                                               value="${kemasan}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas *</label>
                                        <input type="number" step="0.01" name="barang[${idx}][fob]" 
                                               value="${fob}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">BM (%) *</label>
                                        <input type="number" step="0.1" name="barang[${idx}][tarif_bm]" 
                                               value="${bm}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPN (%) *</label>
                                        <input type="number" step="0.1" name="barang[${idx}][tarif_ppn]" 
                                               value="${ppn}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                    <div>
                                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPh 22 (%) *</label>
                                        <input type="number" step="0.1" name="barang[${idx}][tarif_pph]" 
                                               value="${pph}" 
                                               class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                                    </div>
                                </div>
                            </div>
                        `;
                        container.insertAdjacentHTML('beforeend', rowHtml);
                    });
                    const badgeCount = document.getElementById('barang_count_badge_bc20');
                    if (badgeCount) badgeCount.textContent = `${d.items.length} Barang`;
                }
            }

            if (typeof calculateCif === 'function') {
                calculateCif();
            }
        },

        initAutoSaveDraft() {
            const ajuId = '{{ $defaultNomorAju }}';
            const form = document.querySelector('form');
            if (!form) return;

            const saved = localStorage.getItem('bc20_draft_' + ajuId);
            if (saved) {
                try {
                    const parsed = JSON.parse(saved);
                    Swal.fire({
                        title: 'Pulihkan Data Draft?',
                        text: 'Ditemukan draf pengajuan tersimpan otomatis sebelumnya di peramban ini. Ingin memulihkan data?',
                        icon: 'question',
                        showCancelButton: true,
                        confirmButtonColor: '#0284c7',
                        cancelButtonColor: '#8E8E93',
                        confirmButtonText: 'Ya, Pulihkan',
                        cancelButtonText: 'Abaikan'
                    }).then((result) => {
                        if (result.isConfirmed) {
                            Object.keys(parsed).forEach(k => {
                                const el = form.elements[k];
                                if (el && el.type !== 'file' && el.type !== 'hidden') {
                                    el.value = parsed[k];
                                }
                            });
                            if (window.SwalToast) {
                                window.SwalToast.fire({ icon: 'success', title: 'Data draf berhasil dipulihkan' });
                            }
                        }
                    });
                } catch (e) {}
            }

            form.addEventListener('input', () => {
                window.isFormDirty = true;
                const data = {};
                Array.from(form.elements).forEach(el => {
                    if (el.name && el.type !== 'file' && el.type !== 'password') {
                        data[el.name] = el.value;
                    }
                });
                localStorage.setItem('bc20_draft_' + ajuId, JSON.stringify(data));
            });

            form.addEventListener('submit', () => {
                window.isSubmitting = true;
                localStorage.removeItem('bc20_draft_' + ajuId);
            });

            window.addEventListener('beforeunload', (e) => {
                if (window.isFormDirty && !window.isSubmitting) {
                    e.preventDefault();
                    e.returnValue = 'Terdapat perubahan formulir pabean yang belum disimpan.';
                }
            });
        }
    };
}
window.bc20FormManager = bc20FormManager;

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc20FormManager', bc20FormManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('bc20FormManager', bc20FormManager);
}
</script>
@endpush

<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12" x-data="bc20FormManager">
    <!-- Breadcrumb -->
    <x-breadcrumb :items="[
        ['label' => 'Dashboard', 'url' => route('dashboard')],
        ['label' => 'Tim Document', 'url' => route('core.document.index')],
        ['label' => 'BC 2.0 (Impor)', 'url' => route('bc20.index')],
        ['label' => 'Form Pengajuan Baru']
    ]" />

    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-4 mb-6">
        <div>
            <h1 class="text-2xl font-bold font-apple-display text-slate-900 dark:text-white tracking-tight">Formulir Pabean BC 2.0 (PIB)</h1>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-0.5">Pemberitahuan Impor Barang untuk Dipakai (Host-to-Host CEISA 4.0 DJBC)</p>
        </div>
        <div class="flex flex-wrap items-center gap-2">
            <!-- Tombol Buka Modal Ekstraksi Cerdas (Sama seperti Tim Document) -->
            <button type="button"
                    onclick="document.getElementById('modal-create-bc20-page').classList.remove('hidden')"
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

    <!-- PANEL 1: WORKFLOW OTOMATIS (Ekstraksi Berkas & Proyek Shipment) -->
    <div x-show="formMode === 'auto'" class="space-y-4 mb-6">
        
        <!-- Opsi A: Integrasi Proyek Shipment -->
        <div class="bg-gradient-to-r from-sky-50 to-indigo-50 dark:from-sky-950/30 dark:to-indigo-950/30 rounded-2xl p-4 border border-sky-200/80 dark:border-sky-800/60 shadow-xs text-xs">
            <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                <div class="flex items-center space-x-3">
                    <i data-lucide="zap" class="w-6 h-6 text-[#0284c7] flex-shrink-0"></i>
                    <div>
                        <strong class="font-bold text-slate-900 dark:text-white">Import Otomatis dari Proyek Shipment</strong>
                        <p class="text-[11px] text-slate-600 dark:text-slate-300">Pilih proyek pengapalan aktif untuk mengisi seluruh data sarana pengangkut, valuasi CIF, dan pos tarif HS Code otomatis.</p>
                    </div>
                </div>
                <div class="w-full sm:w-72">
                    <select onchange="if(this.value) window.location.href='{{ route('bc20.create') }}?shipment_id=' + this.value; else window.location.href='{{ route('bc20.create') }}';" 
                            class="w-full px-3 py-2 rounded-xl border border-sky-300 dark:border-sky-700 bg-white dark:bg-[#2C2C2E] font-semibold text-slate-800 dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        <option value="">-- Pilih Proyek Shipment --</option>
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
                    <span>&check; Menggunakan data proyek: <strong>{{ $selectedShipment->shipment_number }}</strong> (Klien: {{ $selectedShipment->client->name }})</span>
                    <a href="{{ route('bc20.create') }}" class="text-rose-600 dark:text-rose-400 hover:underline">Reset Pilihan</a>
                </div>
            @endif
        </div>

        <!-- Opsi B: Unggah Berkas & Ekstraksi Otomatis AI (Persis Desain Modal Buka Proyek) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-slate-200/80 dark:border-white/10 shadow-xs space-y-4">
            <div>
                <div class="flex items-center justify-between">
                    <h3 class="text-[14px] font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="file-up" class="w-4 h-4 text-[#0284c7]"></i>
                        <span>Unggah Berkas Kargo untuk Ekstraksi Otomatis</span>
                    </h3>
                    <span class="text-[11px] text-slate-400">PDF, Excel, JPG — Maks. 15MB</span>
                </div>
                <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5">Unggah berkas kargo (B/L, Invoice, Packing List). Sistem mengekstrak informasi dan mengisi seluruh formulir pabean di bawah secara otomatis.</p>
            </div>

            <!-- 3 Dropzone Upload Dokumen Utama -->
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-3 text-xs">
                <!-- 1. Bill of Lading (B/L) -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#0284c7]/30 hover:border-[#0284c7] bg-[#0284c7]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="ship" class="w-4 h-4 text-[#0284c7]"></i>
                                <span>Bill of Lading (B/L)</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#0284c7]/15 text-[#0284c7] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: No. BL, Kapal, Pelayaran, Kontainer, Bobot.</p>
                    </div>
                    <div>
                        <input type="file" id="bc20-bl-file" accept=".pdf,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('bl', $event)">
                        <button type="button" onclick="document.getElementById('bc20-bl-file').click()" 
                                class="w-full py-1.5 px-2.5 rounded-[8px] border border-[#0284c7]/30 bg-white dark:bg-[#2C2C2E] text-[#0284c7] font-semibold text-[11px] truncate flex items-center justify-center space-x-1.5 cursor-pointer">
                            <span x-text="fileNames.bl ? '✓ ' + fileNames.bl : '📂 Pilih File B/L'">📂 Pilih File B/L</span>
                        </button>
                    </div>
                </div>

                <!-- 2. Commercial Invoice (C/I) -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#5856D6]/30 hover:border-[#5856D6] bg-[#5856D6]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="receipt" class="w-4 h-4 text-[#5856D6]"></i>
                                <span>Commercial Invoice</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#5856D6]/15 text-[#5856D6] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: Nilai FOB/CIF, Valuta, Pemasok, Termin.</p>
                    </div>
                    <div>
                        <input type="file" id="bc20-inv-file" accept=".pdf,.xlsx,.xls,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('invoice', $event)">
                        <button type="button" onclick="document.getElementById('bc20-inv-file').click()" 
                                class="w-full py-1.5 px-2.5 rounded-[8px] border border-[#5856D6]/30 bg-white dark:bg-[#2C2C2E] text-[#5856D6] font-semibold text-[11px] truncate flex items-center justify-center space-x-1.5 cursor-pointer">
                            <span x-text="fileNames.invoice ? '✓ ' + fileNames.invoice : '📂 Pilih Commercial Invoice'">📂 Pilih Commercial Invoice</span>
                        </button>
                    </div>
                </div>

                <!-- 3. Packing List (P/L) -->
                <div class="p-3.5 rounded-[14px] border-2 border-dashed border-[#34C759]/30 hover:border-[#34C759] bg-[#34C759]/5 transition-colors flex flex-col justify-between">
                    <div>
                        <div class="flex items-center justify-between mb-1">
                            <span class="font-bold text-slate-900 dark:text-white flex items-center space-x-1.5">
                                <i data-lucide="package" class="w-4 h-4 text-[#34C759]"></i>
                                <span>Packing List (P/L)</span>
                            </span>
                            <span class="text-[9px] px-1.5 py-0.5 rounded-[4px] bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158] font-bold">Wajib</span>
                        </div>
                        <p class="text-[11px] text-slate-500 mb-2">Diekstrak: Rincian barang, kemasan, klasifikasi HS Code BTKI.</p>
                    </div>
                    <div>
                        <input type="file" id="bc20-pl-file" accept=".pdf,.xlsx,.xls,.png,.jpg,.jpeg,.doc,.docx" class="hidden" @change="updateFileName('pl', $event)">
                        <button type="button" onclick="document.getElementById('bc20-pl-file').click()" 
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
                    <span>Dokumen Pendukung Khusus & Perizinan Lartas (COO Form E, Polis Asuransi, Izin K/L) - Opsional</span>
                </button>
                <div x-show="openDocs" x-collapse class="mt-3 p-3 rounded-[12px] bg-slate-50 dark:bg-[#2C2C2E] border border-black/5 dark:border-white/10 space-y-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 text-[11px]">Unggah Berkas Pendukung Tambahan (PDF/JPG/PNG)</label>
                    <input type="file" id="bc20-other-file" multiple class="w-full text-xs text-slate-500 file:mr-3 file:py-1 file:px-2.5 file:rounded-[6px] file:border-0 file:text-[11px] file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7]">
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
                        <span class="text-[11px] text-slate-400">Membaca teks dari berkas, mendeteksi kargo, dan mengklasifikasikan pos tarif kepabeanan.</span>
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
                    <span><strong>Berkas kargo berhasil diekstrak!</strong> Seluruh seksi formulir pabean di bawah telah terisi otomatis. Anda dapat meninjau, mengoreksi, atau menambahkan item secara manual sebelum submit ke CEISA 4.0.</span>
                </div>
                <button type="button" @click="scanned = false" class="text-slate-400 hover:text-slate-600 ml-2">&times;</button>
            </div>

        </div>
    </div>

    <!-- PANEL 2: NOTIFIKASI JIKA DALAM MODE MANUAL -->
    <div x-show="formMode === 'manual'" class="p-3.5 rounded-xl bg-slate-100 dark:bg-white/[0.04] border border-black/5 dark:border-white/10 text-xs text-slate-600 dark:text-slate-300 flex items-center gap-2.5 mb-6">
        <i data-lucide="info" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
        <span><strong>Mode Input Manual Aktif</strong> — Anda dapat mengisi atau merevisi seluruh 10 seksi formulir kepabeanan BC 2.0 di bawah secara mandiri.</span>
    </div>

    <form action="{{ route('bc20.store') }}" method="POST" id="bc20Form" class="space-y-6">
        @csrf
        @if($selectedShipment)
            <input type="hidden" name="shipment_id" value="{{ $selectedShipment->id }}">
        @endif

        <!-- 1. Header & Kantor Pabean -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">1</span>
                <span>Kantor Pabean & Jenis Transaksi</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kantor Pabean Bongkar / Tujuan</label>
                    <select name="kode_kantor" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]">
                        @foreach($kantorList as $code => $name)
                            <option value="{{ $code }}" {{ $code === '040300' ? 'selected' : '' }}>{{ $code }} - {{ $name }}</option>
                        @endforeach
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Impor</label>
                    <input type="text" value="1 - Untuk Dipakai" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400" readonly>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Cara Pembayaran</label>
                    <input type="text" value="1 - Biasa / Tunai (Billing MPN G3)" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400" readonly>
                </div>
            </div>
        </div>

        <!-- 2. Data Entitas Stakeholder -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">2</span>
                <span>Entitas Kepabeanan</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-6 text-xs">
                <!-- Importir (Lokal) -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10">
                    <span class="inline-block px-2 py-0.5 rounded bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] font-bold text-[10px] mb-2">IMPORTIR (KODE 1)</span>
                    <div class="space-y-2">
                        <div>
                            <label class="block text-slate-500 dark:text-slate-400 font-medium">Nama Perusahaan Importir</label>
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

                <!-- Supplier Luar Negeri -->
                <div class="p-4 rounded-xl bg-slate-50/70 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10">
                    <span class="inline-block px-2 py-0.5 rounded bg-slate-200 dark:bg-white/10 text-slate-800 dark:text-slate-200 font-bold text-[10px] mb-2">SUPPLIER / PENGIRIM (KODE 9)</span>
                    <div class="space-y-2">
                        <div>
                            <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Nama Supplier Luar Negeri *</label>
                            <input type="text" name="supplier_nama" 
                                   value="{{ old('supplier_nama', $selectedShipment?->ceisaDocument?->nama_mitra_luar_negeri ?? '') }}" 
                                   placeholder="Nama supplier / pengirim luar negeri"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                        </div>
                        <div>
                            <label class="block text-slate-600 dark:text-slate-300 font-semibold mb-1">Negara Asal Supplier *</label>
                            <select name="supplier_negara" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                                <option value="CN" selected>CN - Tiongkok (China)</option>
                                <option value="SG">SG - Singapura</option>
                                <option value="JP">JP - Jepang</option>
                                <option value="KR">KR - Korea Selatan</option>
                                <option value="US">US - Amerika Serikat</option>
                                <option value="DE">DE - Jerman</option>
                            </select>
                        </div>
                    </div>
                </div>
            </div>
        </div>

        <!-- 3. Transportasi & Dokumen Pelengkap -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">3</span>
                <span>Pengangkutan & Dokumen Pelengkap</span>
            </div>
            @php
                $defaultVessel = $selectedShipment
                    ? trim(($selectedShipment->vessel_name ?? '') . (!empty($selectedShipment->voyage_number) ? ' VOY. ' . $selectedShipment->voyage_number : ''))
                    : '';
            @endphp
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-4 text-xs mb-4">
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Sarana Pengangkut (Vessel / Kapal) *</label>
                    <input type="text" name="nama_sarana_pengangkut" 
                           value="{{ old('nama_sarana_pengangkut', $defaultVessel) }}" 
                           placeholder="Nama kapal / pesawat & no. voyage"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white focus:ring-2 focus:ring-[#0284c7]" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Muat *</label>
                    <input type="text" name="pelabuhan_muat" 
                           value="{{ old('pelabuhan_muat', $selectedShipment?->port_of_loading ?? '') }}" 
                           placeholder="Kode UN/LOCODE (cth: CNSHA)"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pelabuhan Bongkar *</label>
                    <input type="text" name="pelabuhan_bongkar" 
                           value="{{ old('pelabuhan_bongkar', $selectedShipment?->port_of_discharge ?? '') }}" 
                           placeholder="Kode pelabuhan (cth: IDTPP)"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono" required>
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Invoice Komersial *</label>
                    <input type="text" name="invoice_no" 
                           value="{{ old('invoice_no', $selectedShipment?->bl_number ? ('INV/' . $selectedShipment->bl_number) : '') }}" 
                           placeholder="Nomor Commercial Invoice"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Invoice *</label>
                    <input type="date" name="invoice_date" 
                           value="{{ old('invoice_date', $selectedShipment?->eta ? $selectedShipment->eta->format('Y-m-d') : date('Y-m-d')) }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Bill of Lading (B/L) *</label>
                    <input type="text" name="bl_no" 
                           value="{{ old('bl_no', $selectedShipment?->bl_number ?? '') }}" 
                           placeholder="Nomor Bill of Lading / AWB"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono" required>
                </div>
            </div>
        </div>

        <!-- 3B. Manifes Kedatangan BC 1.1 & Tempat Penimbunan Sementara (TPS) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">3B</span>
                <span>Manifes Kedatangan BC 1.1 & TPS Pabean (Mandatory CEISA 4.0)</span>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs mb-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor BC 1.1 *</label>
                    <input type="text" name="nomor_bc11" value="{{ old('nomor_bc11', $selectedShipment?->nomor_bc11 ?? '') }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-indigo-700 dark:text-indigo-400" placeholder="6 digit no BC 1.1 (cth: 004567)" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal BC 1.1 *</label>
                    <input type="date" name="tanggal_bc11" value="{{ old('tanggal_bc11', date('Y-m-d')) }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Pos BC 1.1 *</label>
                    <input type="text" name="pos_bc11" value="{{ old('pos_bc11', $selectedShipment?->pos_bc11 ?? '') }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-slate-900 dark:text-white" placeholder="Pos (4 digit, cth: 0012)" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Subpos BC 1.1</label>
                    <input type="text" name="subpos_bc11" value="{{ old('subpos_bc11', $selectedShipment?->subpos_bc11 ?? '') }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-900 dark:text-white" placeholder="Subpos (4 digit, cth: 0000)">
                </div>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode TPS (Tempat Penimbunan) *</label>
                    <input type="text" name="kode_tps" value="{{ old('kode_tps', $selectedShipment?->kode_tps ?? '') }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-slate-900 dark:text-white" placeholder="Contoh: KOJA / JICT / TPS01" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Perkiraan Tanggal Tiba (ETA) *</label>
                    <input type="date" name="tanggal_tiba" value="{{ old('tanggal_tiba', $selectedShipment?->eta ? $selectedShipment->eta->format('Y-m-d') : date('Y-m-d')) }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Tutup PU</label>
                    <input type="text" value="11 - Pos Ditutup Total" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400 font-mono" readonly>
                </div>
            </div>
        </div>

        <!-- 4. Valuasi & Kurs KMK (NDBM) -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center justify-between pb-2 mb-4 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm">
                    <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">4</span>
                    <span>Valuasi Pabean & Kurs NDBM (KMK)</span>
                </div>
                <div class="flex items-center space-x-2 text-[11px] text-slate-600 dark:text-slate-300 bg-slate-50 dark:bg-[#2C2C2E] px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10">
                    <span class="w-2 h-2 rounded-full bg-emerald-500"></span>
                    <span>KMK: <strong id="kmkBadge" class="text-slate-800 dark:text-white">{{ $activeKurs['nomor_kmk'] ?? 'KMK-NDPBM' }}</strong></span>
                    <span class="text-slate-400 dark:text-white/20">|</span>
                    <span id="kmkPeriode" class="text-slate-500 dark:text-slate-400 font-mono">{{ $activeKurs['tanggal_mulai'] ?? '' }} s/d {{ $activeKurs['tanggal_selesai'] ?? '' }}</span>
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs mb-4">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Valuta Asing</label>
                    <select name="kode_valuta" id="kode_valuta" onchange="fetchKurs(this.value)" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold focus:ring-2 focus:ring-[#0284c7]">
                        <option value="USD" {{ ($selectedShipment->currency ?? 'USD') === 'USD' ? 'selected' : '' }}>USD (US Dollar)</option>
                        <option value="EUR" {{ ($selectedShipment->currency ?? '') === 'EUR' ? 'selected' : '' }}>EUR (Euro)</option>
                        <option value="CNY" {{ ($selectedShipment->currency ?? '') === 'CNY' ? 'selected' : '' }}>CNY (Chinese Yuan)</option>
                        <option value="JPY" {{ ($selectedShipment->currency ?? '') === 'JPY' ? 'selected' : '' }}>JPY (Japanese Yen)</option>
                        <option value="SGD" {{ ($selectedShipment->currency ?? '') === 'SGD' ? 'selected' : '' }}>SGD (Singapore Dollar)</option>
                        <option value="AUD" {{ ($selectedShipment->currency ?? '') === 'AUD' ? 'selected' : '' }}>AUD (Australian Dollar)</option>
                    </select>
                </div>
                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-semibold text-slate-700 dark:text-slate-300">Kurs KMK (NDPBM) Rp *</label>
                        <button type="button" onclick="fetchKurs(document.getElementById('kode_valuta').value)" class="text-[10px] text-[#0284c7] hover:underline font-bold">Refresh Kurs</button>
                    </div>
                    <input type="number" step="0.01" name="ndbm_kurs" id="ndbm_kurs" 
                           value="{{ old('ndbm_kurs', $activeKurs['nilai_kurs'] ?? ($selectedShipment?->ndbm_kurs ?? '')) }}" 
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-emerald-700 dark:text-emerald-400 tabular-nums" required oninput="calculateCif()">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai FOB *</label>
                    <input type="number" step="0.01" name="fob" id="fob" 
                           value="{{ old('fob', $selectedShipment?->total_cif ?? '') }}" 
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono font-bold text-[#0284c7] tabular-nums" required oninput="calculateCif()">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Freight *</label>
                    <input type="number" step="0.01" name="freight" id="freight" value="{{ old('freight', '') }}" placeholder="0.00" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required oninput="calculateCif()">
                </div>
            </div>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs pt-3 border-t border-slate-100 dark:border-white/10">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Asuransi *</label>
                    <input type="number" step="0.01" name="asuransi" id="asuransi" value="{{ old('asuransi', '') }}" placeholder="0.00" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required oninput="calculateCif()">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Bruto (KG) *</label>
                    <input type="number" step="0.01" name="bruto" id="create_bruto"
                           value="{{ old('bruto', $selectedShipment?->total_bruto ?? '') }}" 
                           oninput="validateCreateWeights()"
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto (KG) *</label>
                    <input type="number" step="0.01" name="netto" id="create_netto"
                           value="{{ old('netto', $selectedShipment?->total_netto ?? '') }}" 
                           oninput="validateCreateWeights()"
                           placeholder="0.00"
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] font-mono text-slate-800 dark:text-white tabular-nums" required>
                    <div id="create_weight_warn" class="hidden text-[10px] font-bold text-rose-600 mt-1">⚠ Netto melebihi Bruto!</div>
                </div>
                <div class="p-3 rounded-xl bg-sky-50 dark:bg-sky-950/40 border border-sky-200 dark:border-sky-800/60">
                    <span class="block text-[10px] font-bold text-[#0284c7] uppercase">Total CIF Pabean</span>
                    <span id="cifDisplay" class="font-mono font-black text-sm text-sky-900 dark:text-sky-200 tabular-nums">{{ $selectedShipment?->currency ?? 'USD' }} {{ number_format((float) ($selectedShipment?->total_nilai_valuta ?? 0), 2, ',', '.') }}</span>
                    <div id="cifIdrDisplay" class="text-[10px] text-sky-700 dark:text-sky-400 font-medium tabular-nums">Rp {{ number_format((float) ($selectedShipment?->total_nilai_idr ?? 0), 0, ',', '.') }}</div>
                </div>
            </div>
        </div>

        <!-- 5. Rincian Barang & Perhitungan Tarif -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center justify-between text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <div class="flex items-center space-x-2">
                    <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">5</span>
                    <span>Rincian Barang & Pos Tarif BTKI (BM, PPN 11%, PPh 22)</span>
                </div>
                <div class="flex items-center gap-2">
                    <span class="text-[11px] text-slate-400 font-mono" id="barang_count_badge_bc20">1 Barang</span>
                    <button type="button" onclick="addCreateBarangRow()"
                            class="h-8 px-3 rounded-xl bg-[#0284c7]/10 hover:bg-[#0284c7]/20 text-[#0284c7] text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                        <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0"></i>
                        <span>Tambah Barang</span>
                    </button>
                </div>
            </div>

            <div id="barang_container_bc20">

            @php
                $prefillHs = preg_replace('/[^0-9]/', '', (string) request('hs_code', ''));
                $prefillUraian = trim((string) request('uraian', ''));
                $itemList = $selectedShipment && $selectedShipment->items->isNotEmpty() ? $selectedShipment->items : [
                    (object)[
                        'kode_hs' => $prefillHs,
                        'uraian_barang' => $prefillUraian,
                        'jumlah_kemasan' => '',
                        'jenis_kemasan' => '',
                        'nilai_fob' => '',
                        'tarif_bm_persen' => '',
                        'tarif_ppn_persen' => 11.0,
                        'tarif_pph_persen' => '',
                    ]
                ];
            @endphp

            @foreach($itemList as $idx => $item)
                <div class="p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4">
                    <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">HS Code (BTKI) *</label>
                            <input type="text" name="barang[{{ $idx }}][hs_code]" 
                                   value="{{ old("barang.$idx.hs_code", str_replace('.', '', $item->kode_hs ?? '')) }}" 
                                   placeholder="8 digit HS Code (cth: 84522900)"
                                   onchange="lookupHsRow(this, {{ $idx }})"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono" required>
                            <div id="hs_badge_{{ $idx }}" class="hidden mt-1 p-1.5 rounded-lg text-[10px]"></div>
                        </div>
                        <div class="sm:col-span-2">
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas *</label>
                            <input type="text" name="barang[{{ $idx }}][uraian]" 
                                   value="{{ old("barang.$idx.uraian", $item->uraian_barang ?? '') }}" 
                                   placeholder="Uraian komoditas sesuai Commercial Invoice"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek & Tipe</label>
                            <input type="text" name="barang[{{ $idx }}][merk]" value="{{ old("barang.$idx.merk", '') }}" placeholder="Merek & tipe (opsional)" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                        </div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-xs">
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah</label>
                            <input type="number" name="barang[{{ $idx }}][jumlah]" 
                                   value="{{ old("barang.$idx.jumlah", $item->jumlah_kemasan ?? '') }}" 
                                   placeholder="0"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kemasan</label>
                            <input type="text" name="barang[{{ $idx }}][kemasan]" 
                                   value="{{ old("barang.$idx.kemasan", $item->jenis_kemasan ?? '') }}" 
                                   placeholder="CTN / PK / PLT"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas *</label>
                            <input type="number" step="0.01" name="barang[{{ $idx }}][fob]" 
                                   value="{{ old("barang.$idx.fob", $item->nilai_fob ?? '') }}" 
                                   placeholder="0.00"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">BM (%) *</label>
                            <input type="number" step="0.1" name="barang[{{ $idx }}][tarif_bm]" 
                                   value="{{ old("barang.$idx.tarif_bm", $item->tarif_bm_persen ?? '') }}" 
                                   placeholder="0.0"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPN (%) *</label>
                            <input type="number" step="0.1" name="barang[{{ $idx }}][tarif_ppn]" 
                                   value="{{ old("barang.$idx.tarif_ppn", $item->tarif_ppn_persen ?? 11.0) }}" 
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                        <div>
                            <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPh 22 (%) *</label>
                            <input type="number" step="0.1" name="barang[{{ $idx }}][tarif_pph]" 
                                   value="{{ old("barang.$idx.tarif_pph", $item->tarif_pph_persen ?? '') }}" 
                                   placeholder="2.5"
                                   class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                        </div>
                    </div>
                </div>
            @endforeach
            </div>
        </div>

        <!-- 6. Kontainer & Segel -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-slate-200/80 dark:border-white/10 shadow-xs">
            <div class="flex items-center space-x-2 text-slate-800 dark:text-white font-bold text-sm mb-4 pb-2 border-b border-slate-100 dark:border-white/10">
                <span class="w-6 h-6 rounded-lg bg-sky-100 dark:bg-sky-950/50 text-[#0284c7] flex items-center justify-center text-xs font-bold">6</span>
                <span>Petikemas (Kontainer) & Segel Pengaman</span>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-3 gap-4 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Kontainer *</label>
                    <input type="text" name="nomor_kontainer" 
                           value="{{ old('nomor_kontainer', $selectedShipment?->nomor_kontainer ?? '') }}" 
                           class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono font-bold" placeholder="Nomor kontainer (cth: CSQU3054383)" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Ukuran & Tipe *</label>
                    <select name="ukuran_kontainer" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 dark:bg-[#2C2C2E] dark:text-white font-mono">
                        <option value="40" selected>40 Feet (High Cube / Standard)</option>
                        <option value="20">20 Feet Standard</option>
                        <option value="45">45 Feet High Cube</option>
                    </select>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kontainer</label>
                    <input type="text" value="FCL - Full Container Load" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-slate-50 dark:bg-white/5 text-slate-500 dark:text-slate-400" readonly>
                </div>
            </div>
        </div>

        <!-- Tombol Submit & Action Bar -->
        <div class="flex flex-col-reverse sm:flex-row sm:items-center sm:justify-between gap-3 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
            <a href="{{ route('bc20.index') }}"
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

        kursInput.classList.add('opacity-50');
        try {
            const res = await fetch(`/ceisa/kurs/${valuta}`);
            const data = await res.json();
            if (data && data.nilai_kurs) {
                kursInput.value = parseFloat(data.nilai_kurs).toFixed(2);
                if (badge) badge.innerText = data.nomor_kmk || 'KMK-NDPBM';
                if (periode) periode.innerText = (data.tanggal_mulai || '') + ' s/d ' + (data.tanggal_selesai || '');
                calculateCif();
            }
        } catch (e) {
            console.error('Gagal fetch kurs CEISA:', e);
        } finally {
            kursInput.classList.remove('opacity-50');
        }
    }

    function calculateCif() {
        const kurs = parseFloat(document.getElementById('ndbm_kurs').value) || 0;
        const fob = parseFloat(document.getElementById('fob').value) || 0;
        const freight = parseFloat(document.getElementById('freight').value) || 0;
        const asuransi = parseFloat(document.getElementById('asuransi').value) || 0;

        const cif = fob + freight + asuransi;
        const cifIdr = cif * kurs;

        const valuta = document.getElementById('kode_valuta')?.value || 'USD';
        document.getElementById('cifDisplay').innerText = valuta + ' ' + cif.toLocaleString('id-ID', { minimumFractionDigits: 2 });
        document.getElementById('cifIdrDisplay').innerText = 'Rp ' + Math.round(cifIdr).toLocaleString('id-ID');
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
                const bmInput = document.querySelector(`input[name="barang[${idx}][tarif_bm]"]`);
                const ppnInput = document.querySelector(`input[name="barang[${idx}][tarif_ppn]"]`);
                const pphInput = document.querySelector(`input[name="barang[${idx}][tarif_pph]"]`);

                if (uraianInput && (!uraianInput.value || uraianInput.value === 'MESIN INDUSTRI')) {
                    uraianInput.value = data.desc || '';
                }
                if (bmInput && data.bm !== undefined) bmInput.value = data.bm;
                if (ppnInput && data.ppn !== undefined) ppnInput.value = data.ppn;
                if (pphInput && data.pph !== undefined) pphInput.value = data.pph;

                if (badge) {
                    badge.classList.remove('hidden');
                    if (data.has_lartas) {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-[10px] font-medium';
                        badge.innerHTML = `⚠️ <strong>Lartas:</strong> ${data.lartas}`;
                    } else {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-[10px] font-medium';
                        badge.innerHTML = `✓ Bebas Lartas (Non-Lartas)`;
                    }
                }
            }
        } catch (e) {
            console.error('Error lookup HS row:', e);
        }
    }

    async function quickAiHsLookupBc20(btn, idx) {
        const uraianInput = document.querySelector(`input[name="barang[${idx}][uraian]"]`);
        const hsInput = document.querySelector(`input[name="barang[${idx}][hs_code]"]`);
        const badge = document.getElementById(`hs_badge_${idx}`);
        const modelSelect = document.querySelector('select[x-model="selectedModel"]');
        const selectedModel = modelSelect ? modelSelect.value : 'cx/gpt-6-astra';

        const text = uraianInput?.value?.trim();
        if (!text) {
            Swal.fire({
                icon: 'warning',
                title: 'Uraian Barang Kosong',
                text: 'Silakan isi uraian barang terlebih dahulu untuk klasifikasi AI.',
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
                    direction: 'import',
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
                const bmInput = document.querySelector(`input[name="barang[${idx}][tarif_bm]"]`);
                const ppnInput = document.querySelector(`input[name="barang[${idx}][tarif_ppn]"]`);
                const pphInput = document.querySelector(`input[name="barang[${idx}][tarif_pph]"]`);

                if (bmInput && item.rates?.bm !== undefined) bmInput.value = item.rates.bm;
                if (ppnInput && item.rates?.ppn !== undefined) ppnInput.value = item.rates.ppn;
                if (pphInput && item.rates?.pph !== undefined) pphInput.value = item.rates.pph;

                if (badge) {
                    badge.classList.remove('hidden');
                    if (item.has_lartas) {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-amber-50 dark:bg-amber-950/40 border border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-300 text-[10px] font-medium';
                        badge.innerHTML = `⚠️ <strong>Lartas (${item.lartas_category || 'Wajib Izin'}):</strong> ${item.lartas_info || 'Perlu Rekomendasi/LS'}`;
                    } else {
                        badge.className = 'mt-1 p-1.5 rounded-lg bg-emerald-50 dark:bg-emerald-950/40 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-300 text-[10px] font-medium';
                        badge.innerHTML = `✓ Bebas Lartas (Non-Lartas)`;
                    }
                }
            } else {
                Swal.fire({
                    icon: 'error',
                    title: 'Klasifikasi AI Gagal',
                    text: data.message || 'Gagal mengklasifikasikan barang via AI.',
                    confirmButtonColor: '#0284c7'
                });
            }
        } catch (err) {
            console.error('Error quick AI HS lookup:', err);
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

    function validateCreateWeights() {
        const bruto = parseFloat(document.getElementById('create_bruto')?.value || 0);
        const netto = parseFloat(document.getElementById('create_netto')?.value || 0);
        const warn = document.getElementById('create_weight_warn');
        if (warn) {
            if (bruto > 0 && netto > bruto) {
                warn.classList.remove('hidden');
            } else {
                warn.classList.add('hidden');
            }
        }
    }

    function addCreateBarangRow() {
        const container = document.getElementById('barang_container_bc20');
        if (!container) return;
        const idx = container.children.length;
        const div = document.createElement('div');
        div.className = 'p-4 rounded-xl bg-slate-50 dark:bg-[#2C2C2E]/60 border border-slate-200 dark:border-white/10 mb-4';
        div.innerHTML = `
            <div class="flex items-center justify-between mb-2 text-xs">
                <span class="font-bold text-slate-700 dark:text-slate-300 font-mono">Barang #${idx + 1}</span>
                <button type="button" onclick="this.closest('div.p-4').remove(); updateCreateBarangCount();" class="text-rose-600 hover:underline font-semibold cursor-pointer">Hapus</button>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-4 gap-3 text-xs mb-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">HS Code (BTKI) *</label>
                    <input type="text" name="barang[${idx}][hs_code]" placeholder="84713020" onchange="lookupHsRow(this, ${idx})" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono" required>
                    <div id="hs_badge_${idx}" class="hidden mt-1 p-1.5 rounded-lg text-[10px]"></div>
                </div>
                <div class="sm:col-span-2">
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Komoditas *</label>
                    <input type="text" name="barang[${idx}][uraian]" placeholder="Uraian komoditas" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek &amp; Tipe</label>
                    <input type="text" name="barang[${idx}][merk]" value="TANPA MEREK" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white">
                </div>
            </div>
            <div class="grid grid-cols-2 sm:grid-cols-6 gap-3 text-xs">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah</label>
                    <input type="number" name="barang[${idx}][jumlah]" value="1" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kemasan</label>
                    <input type="text" name="barang[${idx}][kemasan]" value="CT" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">FOB Valas *</label>
                    <input type="number" step="0.01" name="barang[${idx}][fob]" placeholder="0.00" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">BM (%) *</label>
                    <input type="number" step="0.1" name="barang[${idx}][tarif_bm]" value="0" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPN (%) *</label>
                    <input type="number" step="0.1" name="barang[${idx}][tarif_ppn]" value="11" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">PPh 22 (%) *</label>
                    <input type="number" step="0.1" name="barang[${idx}][tarif_pph]" value="2.5" class="w-full px-3 py-1.5 rounded-lg border border-slate-200 dark:border-white/15 dark:bg-[#1C1C1E] dark:text-white font-mono tabular-nums" required>
                </div>
            </div>
        `;
        container.appendChild(div);
        updateCreateBarangCount();
    }

    function updateCreateBarangCount() {
        const container = document.getElementById('barang_container_bc20');
        const badge = document.getElementById('barang_count_badge_bc20');
        if (container && badge) {
            badge.innerText = container.children.length + ' Barang';
        }
    }

    document.addEventListener('DOMContentLoaded', () => {
        if (typeof calculateCif === 'function') calculateCif();
        updateCreateBarangCount();
        const firstHs = document.querySelector('input[name="barang[0][hs_code]"]');
        if (firstHs && firstHs.value && firstHs.value.length >= 6) {
            lookupHsRow(firstHs, 0);
        }
        const manager = window.bc20FormManager ? window.bc20FormManager() : null;
        if (manager && manager.initAutoSaveDraft) manager.initAutoSaveDraft();
    });
</script>

<!-- Modal Form Buat Pengajuan BC 2.0 (PIB) Cerdas (Sama seperti Tim Document) -->
@include('core.components.smart_document_create_modal', [
    'modalId' => 'modal-create-bc20-page',
    'pfx' => 'bc20_pg_',
    'defaultType' => 'IMPORT',
    'lockType' => true,
    'defaultAfterAction' => 'fill_bc_form',
    'title' => 'Buat Pengajuan Impor BC 2.0 (PIB)',
    'subtitle' => 'Unggah berkas kargo (B/L, Commercial Invoice, Packing List). Sistem mengekstrak informasi dan membuat draft dokumen PIB BC 2.0 secara otomatis.',
    'clients' => $clients,
    'vendors' => $vendors
])
@endsection

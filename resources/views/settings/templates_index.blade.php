@extends('layouts.app')

@section('title', 'Document & Email Templates')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12"
     x-data="{
         showCreateModal: false,
         showEditModal: false,
         showPreviewModal: false,
         activeTemplate: { id: '', name: '', code: '', category: 'EMAIL', division: '', subject: '', body: '', terms_and_conditions: '', signee_name: '', emergency_phone: '', is_default: false, is_active: true },
         previewRendered: null,
         copyTag(tag) {
             navigator.clipboard.writeText(tag);
             if (window.toast) window.toast('Tag ' + tag + ' disalin!', 'success');
             else if (window.SwalToast) window.SwalToast.fire({ icon: 'success', title: 'Tag ' + tag + ' disalin ke clipboard!' });
         },
         openEdit(tpl) {
             const defaults = { id: '', name: '', code: '', category: 'EMAIL', division: '', subject: '', body: '', terms_and_conditions: '', signee_name: '', emergency_phone: '', is_default: false, is_active: true };
             this.activeTemplate = Object.assign(defaults, JSON.parse(JSON.stringify(tpl || {})));
             this.showEditModal = true;
         },
         openPreview(tplId) {
             fetch(`/settings/templates/${tplId}/preview`)
                 .then(res => res.json())
                 .then(data => {
                     this.activeTemplate = data.template;
                     this.previewRendered = data.rendered;
                     this.showPreviewModal = true;
                     if (window.lucide) setTimeout(() => window.lucide.createIcons(), 50);
                 });
         }
     }">

    <!-- 1. HEADER BAR (Unified Module Header) -->
    <x-module-header
        title="Template Dokumen &amp; Email"
        subtitle="Kelola template email 4 divisi, format 4 Surat Jalan resmi, klausul kontrak, dan syarat pembayaran secara terpusat."
        badge="Template Engine"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Pengaturan', 'url' => route('setting.index')],
            ['label' => 'Template Dokumen'],
        ]"
    >
        <x-slot name="actions">
            @canany(['setting.template.manage', 'setting.manage'])
            <a href="{{ route('setting.index', ['tab' => 'mom_config']) }}" class="btn-apple-gray min-h-[44px] sm:min-h-[38px]">
                <i data-lucide="settings" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Konfigurasi Pengirim Email</span>
            </a>
            <button type="button" @click="showCreateModal = true" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                <span>Tambah Template Baru</span>
            </button>
            @endcanany
        </x-slot>
    </x-module-header>

    @if(session('success'))
    <div class="p-4 rounded-2xl bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200/80 dark:border-emerald-900/50 text-emerald-800 dark:text-emerald-300 text-xs flex items-center gap-3">
        <i data-lucide="check-circle" class="w-4 h-4 shrink-0 text-emerald-600 dark:text-emerald-400" aria-hidden="true"></i>
        <span>{{ session('success') }}</span>
    </div>
    @endif

    @if(session('error'))
    <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-900/50 text-rose-800 dark:text-rose-300 text-xs flex items-center gap-3">
        <i data-lucide="alert-triangle" class="w-4 h-4 shrink-0 text-rose-600 dark:text-rose-400" aria-hidden="true"></i>
        <span>{{ session('error') }}</span>
    </div>
    @endif

    <!-- 2. UNIFIED SEAMLESS METRIC STRIP -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-2 lg:grid-cols-4 divide-y lg:divide-y-0 lg:divide-x divide-black/[0.06] dark:divide-white/[0.08] overflow-hidden">
        <div class="p-4 sm:p-5">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tracking-normal">Total Template</span>
            <div class="text-2xl font-bold font-mono tabular-nums text-slate-900 dark:text-white mt-1">{{ $kpis['total'] }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tersimpan di basis data</div>
        </div>
        <div class="p-4 sm:p-5">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tracking-normal">Email 4 Divisi</span>
            <div class="text-2xl font-bold font-mono tabular-nums {{ ($kpis['email'] ?? 0) > 0 ? 'text-sky-600 dark:text-sky-400' : 'text-slate-400 dark:text-slate-500' }} mt-1">{{ $kpis['email'] }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Marketing, Finance, Dok, Traffic</div>
        </div>
        <div class="p-4 sm:p-5">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tracking-normal">Surat Jalan</span>
            <div class="text-2xl font-bold font-mono tabular-nums {{ ($kpis['surat_jalan'] ?? 0) > 0 ? 'text-emerald-600 dark:text-emerald-400' : 'text-slate-400 dark:text-slate-500' }} mt-1">{{ $kpis['surat_jalan'] }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">FCL, LCL, Antar Pabrik, Empty</div>
        </div>
        <div class="p-4 sm:p-5">
            <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400 tracking-normal">Klausul Syarat &amp; Terms</span>
            <div class="text-2xl font-bold font-mono tabular-nums {{ ($kpis['klausul'] ?? 0) > 0 ? 'text-purple-600 dark:text-purple-400' : 'text-slate-400 dark:text-slate-500' }} mt-1">{{ $kpis['klausul'] }}</div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Klausul hukum penawaran &amp; faktur</div>
        </div>
    </div>

    <!-- 3. KOTAK INFORMASI: PANDUAN CARA EDIT TEMPLATE & DAFTAR TAG DINAMIS -->
    <details class="group rounded-2xl border border-indigo-200/80 dark:border-indigo-900/50 bg-indigo-50/50 dark:bg-indigo-950/20 p-4 text-xs transition-colors">
        <summary class="font-bold text-indigo-900 dark:text-indigo-300 cursor-pointer flex items-center justify-between select-none">
            <span class="flex items-center gap-2">
                <i data-lucide="info" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                <span>Panduan Cara Edit Template &amp; Daftar Tag Placeholder Otomatis (Klik untuk Buka)</span>
            </span>
            <span class="text-xs text-indigo-500 group-open:rotate-180 transition-transform">▼</span>
        </summary>
        <div class="pt-3 space-y-3 text-slate-700 dark:text-slate-300">
            <p>
                Anda dapat menyunting teks template, mengganti kalimat pengantar, atau memasukkan variabel dinamis. Sistem akan secara otomatis mengganti setiap tag kurung kurawal <code class="px-1.5 py-0.5 rounded bg-white dark:bg-white/10 font-mono text-indigo-600 dark:text-indigo-400">{tag}</code> dengan data aktual dari proyek/invoice terkait saat proses cetak atau kirim email.
            </p>
            <div>
                <strong class="block text-[11px] tracking-normal text-slate-500 dark:text-slate-400 mb-1.5">Klik tag di bawah untuk menyalin langsung:</strong>
                <div class="flex flex-wrap gap-1.5">
                    @foreach([
                        '{client_name}' => 'Nama Perusahaan Klien',
                        '{contact_person}' => 'Nama PIC / Kontak Klien',
                        '{quotation_no}' => 'Nomor Surat Penawaran',
                        '{invoice_no}' => 'Nomor Tagihan Invoice Klien',
                        '{nomor_aju}' => 'Nomor Pengajuan Pabean (Aju)',
                        '{project_no}' => 'Nomor Job / Project Operasional',
                        '{bl_number}' => 'Nomor B/L atau Air Waybill (AWB)',
                        '{vessel_name}' => 'Nama Kapal / Sarana Pengangkut',
                        '{voyage_no}' => 'Nomor Voyage / Penerbangan',
                        '{pol}' => 'Pelabuhan Muat (Port of Loading)',
                        '{pod}' => 'Pelabuhan Bongkar (Port of Discharge)',
                        '{origin_port}' => 'Pelabuhan Asal',
                        '{destination_port}' => 'Pelabuhan Tujuan',
                        '{eta_date}' => 'Estimasi Waktu Tiba (ETA)',
                        '{total_amount}' => 'Total Nominal Biaya / Tagihan',
                        '{due_date}' => 'Batas Tanggal Jatuh Tempo',
                        '{valid_until}' => 'Masa Berlaku Penawaran',
                        '{tps_location}' => 'Lokasi Terminal TPS / Dermaga',
                        '{container_no}' => 'Nomor Kontainer',
                        '{seal_no}' => 'Nomor Segel Pelayaran / BC',
                        '{truck_plate}' => 'Nomor Polisi Truk Armada',
                        '{driver_name}' => 'Nama Pengemudi / Sopir',
                        '{bank_info}' => 'Rincian Rekening Bank Resmi',
                        '{custom_notes}' => 'Catatan Tambahan Pengguna',
                    ] as $tag => $desc)
                        <button type="button" 
                                @click="copyTag('{{ $tag }}')" 
                                class="inline-flex items-center gap-1 px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] hover:border-indigo-400 text-[11px] font-mono text-slate-700 dark:text-slate-200 hover:text-indigo-600 dark:hover:text-indigo-400 transition-colors cursor-pointer"
                                title="{{ $desc }}">
                            <span>{{ $tag }}</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-sans">({{ $desc }})</span>
                        </button>
                    @endforeach
                </div>
            </div>
        </div>
    </details>

    <!-- 4. FILTER TABS & SEARCH -->
    <div class="rounded-2xl bg-white dark:bg-[#1C1C1E] border border-black/[0.06] dark:border-white/[0.08] p-4 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <!-- Category Filter Tabs -->
        <div class="flex flex-wrap items-center gap-1.5 text-xs font-semibold">
            <a href="{{ route('settings.templates.index', ['category' => 'all', 'division' => $division, 'search' => $search]) }}"
               class="min-h-[44px] sm:min-h-[34px] inline-flex items-center px-3 py-1.5 rounded-xl transition-colors {{ $category === 'all' ? 'bg-indigo-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                Semua Kategori ({{ $kpis['total'] }})
            </a>
            <a href="{{ route('settings.templates.index', ['category' => 'EMAIL', 'division' => $division, 'search' => $search]) }}"
               class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl transition-colors inline-flex items-center gap-1.5 {{ $category === 'EMAIL' ? 'bg-sky-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                <i data-lucide="mail" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>Email Divisi ({{ $kpis['email'] }})</span>
            </a>
            <a href="{{ route('settings.templates.index', ['category' => 'SURAT_JALAN', 'division' => $division, 'search' => $search]) }}"
               class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl transition-colors inline-flex items-center gap-1.5 {{ $category === 'SURAT_JALAN' ? 'bg-emerald-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                <i data-lucide="truck" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>Surat Jalan ({{ $kpis['surat_jalan'] }})</span>
            </a>
            <a href="{{ route('settings.templates.index', ['category' => 'TERMS_KLAUSUL', 'division' => $division, 'search' => $search]) }}"
               class="min-h-[44px] sm:min-h-[34px] px-3 py-1.5 rounded-xl transition-colors inline-flex items-center gap-1.5 {{ $category === 'TERMS_KLAUSUL' ? 'bg-purple-600 text-white' : 'bg-slate-100 dark:bg-white/[0.06] text-slate-600 dark:text-slate-300 hover:bg-slate-200 dark:hover:bg-white/10' }}">
                <i data-lucide="shield-check" class="w-3.5 h-3.5" aria-hidden="true"></i>
                <span>Klausul Kontrak ({{ $kpis['klausul'] }})</span>
            </a>
        </div>

        <!-- Search Bar -->
        <form action="{{ route('settings.templates.index') }}" method="GET" class="relative max-w-xs w-full">
            <input type="hidden" name="category" value="{{ $category }}">
            <input type="hidden" name="division" value="{{ $division }}">
            <i data-lucide="search" class="w-3.5 h-3.5 absolute left-3 top-1/2 -translate-y-1/2 text-slate-400" aria-hidden="true"></i>
            <input type="text" name="search" aria-label="Cari nama atau isi template" value="{{ $search }}" placeholder="Cari nama atau isi template..."
                   class="w-full min-h-[44px] sm:min-h-[36px] pl-9 pr-4 py-1.5 rounded-xl bg-slate-50 dark:bg-[#2C2C2E] border border-slate-200 dark:border-white/10 text-xs text-slate-900 dark:text-white focus:ring-2 focus:ring-indigo-500 focus:outline-none">
        </form>
    </div>

    <!-- 5. TEMPLATES TABLE & CRUD ACTIONS -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
        <div class="table-responsive">
            <table class="w-full text-left text-xs">
                <thead class="bg-slate-50 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] text-slate-600 dark:text-slate-300 font-semibold">
                    <tr>
                        <th class="py-3.5 px-4">Nama Template &amp; Kode</th>
                        <th class="py-3.5 px-4">Kategori &amp; Divisi</th>
                        <th class="py-3.5 px-4">Subjek / Klausul Ringkas</th>
                        <th class="py-3.5 px-4 text-center">Status</th>
                        <th class="py-3.5 px-4 text-right">Aksi</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                    @forelse($templates as $tpl)
                        <tr class="hover:bg-slate-50/60 dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3.5 px-4">
                                <div class="font-bold text-slate-900 dark:text-white flex flex-wrap items-center gap-2">
                                    <span>{{ $tpl->name }}</span>
                                    @if($tpl->is_default)
                                        <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-emerald-100 text-emerald-800 dark:bg-emerald-950/60 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-800/60">
                                            Default
                                        </span>
                                    @endif
                                    @if($tpl->is_system)
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-mono bg-slate-100 text-slate-600 dark:bg-white/10 dark:text-slate-300" title="Template Inti Sistem">
                                            System
                                        </span>
                                    @endif
                                </div>
                                <div class="font-mono text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">{{ $tpl->code }}</div>
                            </td>
                            <td class="py-3.5 px-4">
                                <div class="flex items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold font-mono
                                        {{ $tpl->category === 'EMAIL' ? 'bg-sky-50 text-sky-700 border border-sky-200 dark:bg-sky-950/40 dark:text-sky-300 dark:border-sky-800/50' : ($tpl->category === 'SURAT_JALAN' ? 'bg-emerald-50 text-emerald-700 border border-emerald-200 dark:bg-emerald-950/40 dark:text-emerald-300 dark:border-emerald-800/50' : 'bg-purple-50 text-purple-700 border border-purple-200 dark:bg-purple-950/40 dark:text-purple-300 dark:border-purple-800/50') }}">
                                        {{ $categories[$tpl->category] ?? $tpl->category }}
                                    </span>
                                </div>
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                                    Divisi: <strong class="text-slate-700 dark:text-slate-200">{{ $divisions[$tpl->division] ?? ($tpl->division ?: 'Semua') }}</strong>
                                </div>
                            </td>
                            <td class="py-3.5 px-4 max-w-md">
                                @if($tpl->subject)
                                    <div class="font-medium text-slate-800 dark:text-slate-200 truncate">{{ $tpl->subject }}</div>
                                @endif
                                <div class="text-[11px] text-slate-500 dark:text-slate-400 line-clamp-2 mt-0.5">
                                    {{ Str::limit($tpl->body ?: $tpl->terms_and_conditions, 120) }}
                                </div>
                            </td>
                            <td class="py-3.5 px-4 text-center">
                                <span class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-[11px] font-bold {{ $tpl->is_active ? 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300' : 'bg-rose-50 text-rose-700 dark:bg-rose-950/40 dark:text-rose-300' }}">
                                    <span class="w-1.5 h-1.5 rounded-full {{ $tpl->is_active ? 'bg-emerald-500' : 'bg-rose-500' }}"></span>
                                    <span>{{ $tpl->is_active ? 'Aktif' : 'Non-Aktif' }}</span>
                                </span>
                            </td>
                            <td class="py-3.5 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    <button type="button"
                                            @click="openPreview('{{ $tpl->id }}')"
                                            class="btn-apple-gray !py-1 !px-2.5 text-indigo-600 dark:text-indigo-400"
                                            title="Pratinjau Live Template">
                                        <i data-lucide="eye" class="w-3.5 h-3.5"></i>
                                        <span>Preview</span>
                                    </button>

                                    @canany(['setting.template.manage', 'setting.manage'])
                                    <button type="button"
                                            @click="openEdit({{ json_encode($tpl) }})"
                                            class="btn-apple-gray !py-1 !px-2.5 text-sky-600 dark:text-sky-400"
                                            title="Edit Teks & Klausul Template">
                                        <i data-lucide="edit-3" class="w-3.5 h-3.5"></i>
                                        <span>Edit</span>
                                    </button>

                                    <x-action-menu :width="210" title="Opsi Template">
                                        @if(!$tpl->is_default)
                                            <form action="{{ route('settings.templates.set-default', $tpl->id) }}" method="POST">
                                                @csrf
                                                <button type="submit" class="action-menu-item text-emerald-600 dark:text-emerald-400">
                                                    <i data-lucide="star" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Tetapkan Default</span>
                                                </button>
                                            </form>
                                        @endif

                                        <form action="{{ route('settings.templates.duplicate', $tpl->id) }}" method="POST">
                                            @csrf
                                            <button type="submit" class="action-menu-item">
                                                <i data-lucide="copy" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                                <span>Duplikasi Template</span>
                                            </button>
                                        </form>

                                        @if(!$tpl->is_system)
                                            <div class="action-menu-divider"></div>
                                            <form action="{{ route('settings.templates.destroy', $tpl->id) }}" method="POST"
                                                  data-confirm="Hapus template {{ addslashes($tpl->name) }} secara permanen?">
                                                @csrf
                                                @method('DELETE')
                                                <button type="submit" class="action-menu-item-danger">
                                                    <i data-lucide="trash-2" class="w-3.5 h-3.5 shrink-0"></i>
                                                    <span>Hapus Template</span>
                                                </button>
                                            </form>
                                        @endif
                                    </x-action-menu>
                                    @endcanany
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-slate-400">
                                <i data-lucide="file-question" class="w-8 h-8 mx-auto mb-2 opacity-40"></i>
                                <p class="font-semibold">Tidak ada template yang cocok dengan filter pencarian.</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/5">
            {{ $templates->links() }}
        </div>
    </div>

    <!-- 6. MODAL CREATE TEMPLATE BARU -->
    <div x-show="showCreateModal" @keydown.escape.window="showCreateModal = false" class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-label="Tambah Template Dokumen atau Email Baru" x-cloak>
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showCreateModal = false"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl w-full app-modal-dialog p-6 pb-24 sm:pb-6 text-xs space-y-4 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-indigo-500/15 text-indigo-600 dark:text-indigo-400 flex items-center justify-center font-bold">
                        <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Tambah Template Dokumen / Email Baru</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Buat format penawaran, surat jalan, atau email divisi kustom</p>
                    </div>
                </div>
                <button type="button" @click="showCreateModal = false" aria-label="Tutup Modal Tambah Template" class="btn-apple-gray !p-2 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>

            <form action="{{ route('settings.templates.store') }}" method="POST" class="space-y-4">
                @csrf
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_create_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Template <span class="text-rose-500">*</span></label>
                        <input id="tpl_create_name" type="text" name="name" required placeholder="Contoh: Email Penawaran Promo Ramadhan" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="tpl_create_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Unik (Opsional)</label>
                        <input id="tpl_create_code" type="text" name="code" placeholder="Auto-generate jika kosong" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_create_category" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Dokumen <span class="text-rose-500">*</span></label>
                        <select id="tpl_create_category" name="category" required class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                            @foreach($categories as $key => $lbl)
                                <option value="{{ $key }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tpl_create_division" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Divisi Penanggung Jawab</label>
                        <select id="tpl_create_division" name="division" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                            <option value="">-- Berlaku untuk Semua Divisi --</option>
                            @foreach($divisions as $key => $lbl)
                                <option value="{{ $key }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="tpl_create_subject" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Subjek / Judul Surat</label>
                    <input id="tpl_create_subject" type="text" name="subject" placeholder="Contoh: Penawaran Khusus - {client_name}" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>

                <div>
                    <label for="tpl_create_body" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Isi Teks Template / Body Surat (Mendukung Placeholder)</label>
                    <textarea id="tpl_create_body" name="body" rows="6" placeholder="Ketik susunan teks pesan di sini. Gunakan tag seperti {client_name}, {vessel_name}, {eta_date}..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs"></textarea>
                </div>

                <div>
                    <label for="tpl_create_terms" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Klausul Syarat &amp; Ketentuan Hukum (Untuk Surat Jalan / Faktur)</label>
                    <textarea id="tpl_create_terms" name="terms_and_conditions" rows="3" placeholder="Contoh: 1. Segel wajib utuh. 2. Penerima wajib membubuhkan stempel..." class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_create_signee" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Signee / PIC Pengesah</label>
                        <input id="tpl_create_signee" type="text" name="signee_name" placeholder="Misal: Bambang Wijaya (Manager Ops)" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="tpl_create_phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. Kontak Hotline Darurat</label>
                        <input id="tpl_create_phone" type="text" name="emergency_phone" placeholder="+62 811-..." class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                    </div>
                </div>

                <div class="flex items-center gap-2 pt-2">
                    <input type="checkbox" name="is_default" value="1" id="create_is_default" class="rounded text-indigo-600">
                    <label for="create_is_default" class="font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">Jadikan template default untuk kategori ini</label>
                </div>

                <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end gap-2">
                    <button type="button" @click="showCreateModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[36px] cursor-pointer">Simpan Template Baru</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 7. MODAL EDIT TEMPLATE -->
    <div x-show="showEditModal" @keydown.escape.window="showEditModal = false" class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-label="Edit Template Dokumen" x-cloak>
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showEditModal = false"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl w-full app-modal-dialog p-6 pb-24 sm:pb-6 text-xs space-y-4 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-sky-500/15 text-sky-600 dark:text-sky-400 flex items-center justify-center font-bold">
                        <i data-lucide="edit-3" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Edit Template: <span x-text="activeTemplate?.name"></span></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Perbarui kata-kata, susunan variabel dinamis, dan klausul syarat</p>
                    </div>
                </div>
                <button type="button" @click="showEditModal = false" aria-label="Tutup Modal Edit Template" class="btn-apple-gray !p-2 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>

            <form :action="'/settings/templates/' + activeTemplate?.id" method="POST" class="space-y-4">
                @csrf
                @method('PUT')
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_edit_name" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Template <span class="text-rose-500">*</span></label>
                        <input id="tpl_edit_name" type="text" name="name" x-model="activeTemplate.name" required class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="tpl_edit_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Unik</label>
                        <input id="tpl_edit_code" type="text" name="code" x-model="activeTemplate.code" required class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                    </div>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_edit_category" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kategori Dokumen</label>
                        <select id="tpl_edit_category" name="category" x-model="activeTemplate.category" required class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                            @foreach($categories as $key => $lbl)
                                <option value="{{ $key }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div>
                        <label for="tpl_edit_division" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Divisi Penanggung Jawab</label>
                        <select id="tpl_edit_division" name="division" x-model="activeTemplate.division" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                            <option value="">-- Berlaku untuk Semua Divisi --</option>
                            @foreach($divisions as $key => $lbl)
                                <option value="{{ $key }}">{{ $lbl }}</option>
                            @endforeach
                        </select>
                    </div>
                </div>

                <div>
                    <label for="tpl_edit_subject" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Subjek / Judul Surat</label>
                    <input id="tpl_edit_subject" type="text" name="subject" x-model="activeTemplate.subject" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                </div>

                <div>
                    <label for="tpl_edit_body" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Isi Teks Template / Body Surat (Mendukung Placeholder)</label>
                    <textarea id="tpl_edit_body" name="body" x-model="activeTemplate.body" rows="6" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs"></textarea>
                </div>

                <div>
                    <label for="tpl_edit_terms" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Klausul Syarat &amp; Ketentuan Hukum</label>
                    <textarea id="tpl_edit_terms" name="terms_and_conditions" x-model="activeTemplate.terms_and_conditions" rows="3" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs"></textarea>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="tpl_edit_signee" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nama Signee / PIC Pengesah</label>
                        <input id="tpl_edit_signee" type="text" name="signee_name" x-model="activeTemplate.signee_name" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs">
                    </div>
                    <div>
                        <label for="tpl_edit_phone" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">No. Kontak Hotline Darurat</label>
                        <input id="tpl_edit_phone" type="text" name="emergency_phone" x-model="activeTemplate.emergency_phone" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-slate-200 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-mono text-xs">
                    </div>
                </div>

                <div class="flex items-center gap-4 pt-2">
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="is_default" value="1" :checked="activeTemplate?.is_default" id="edit_is_default" class="rounded text-indigo-600">
                        <label for="edit_is_default" class="font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">Format Default</label>
                    </div>
                    <div class="flex items-center gap-2">
                        <input type="checkbox" name="is_active" value="1" :checked="activeTemplate?.is_active" id="edit_is_active" class="rounded text-indigo-600">
                        <label for="edit_is_active" class="font-semibold text-slate-700 dark:text-slate-300 cursor-pointer">Status Aktif</label>
                    </div>
                </div>

                <div class="pt-3 border-t border-black/5 dark:border-white/5 flex items-center justify-end gap-2">
                    <button type="button" @click="showEditModal = false" class="btn-apple-gray min-h-[44px] sm:min-h-[36px] cursor-pointer">Batal</button>
                    <button type="submit" class="btn-apple-filled min-h-[44px] sm:min-h-[36px] cursor-pointer">Simpan Perubahan</button>
                </div>
            </form>
        </div>
    </div>

    <!-- 8. MODAL PREVIEW LIVE DENGAN SAMPLE DATA -->
    <div x-show="showPreviewModal" @keydown.escape.window="showPreviewModal = false" class="fixed inset-0 z-[200] overflow-y-auto flex items-end sm:items-center justify-center p-0 sm:p-4" role="dialog" aria-modal="true" aria-label="Pratinjau Live Template" x-cloak>
        <div class="fixed inset-0 bg-black/60 dark:bg-black/75" @click="showPreviewModal = false"></div>
        <div class="relative z-10 bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl w-full app-modal-dialog p-6 pb-24 sm:pb-6 text-xs space-y-4 max-h-[92vh] overflow-y-auto">
            <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5">
                <div class="flex items-center gap-2">
                    <div class="w-8 h-8 rounded-xl bg-purple-500/15 text-purple-600 dark:text-purple-400 flex items-center justify-center font-bold">
                        <i data-lucide="eye" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-sm font-bold text-slate-900 dark:text-white">Live Render Preview: <span x-text="activeTemplate?.name"></span></h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Hasil penggantian tag placeholder dengan data sampel real-time</p>
                    </div>
                </div>
                <button type="button" @click="showPreviewModal = false" aria-label="Tutup Modal Preview" class="btn-apple-gray !p-2 rounded-full cursor-pointer"><i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i></button>
            </div>

            <div class="space-y-3">
                <div class="p-3 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10">
                    <span class="text-[11px] font-bold text-slate-500 dark:text-slate-400 tracking-normal block">Subjek Email / Judul Dokumen:</span>
                    <div class="text-xs font-bold text-slate-900 dark:text-white mt-1" x-text="previewRendered?.subject || '-'"></div>
                </div>

                <div class="p-4 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10 font-sans whitespace-pre-wrap text-slate-800 dark:text-slate-200 leading-relaxed text-xs" x-text="previewRendered?.body || 'Tidak ada body teks.'"></div>

                <template x-if="previewRendered?.terms_and_conditions">
                    <div class="p-3 rounded-xl bg-amber-50/60 dark:bg-amber-950/20 border border-amber-200 dark:border-amber-900/40 text-[11px] text-amber-950 dark:text-amber-300">
                        <strong class="block mb-1 font-bold">Klausul Syarat &amp; Ketentuan Sah:</strong>
                        <div class="whitespace-pre-wrap" x-text="previewRendered.terms_and_conditions"></div>
                    </div>
                </template>

                <div class="grid grid-cols-2 gap-2 text-[11px] p-3 rounded-xl bg-slate-50 dark:bg-white/5 border border-slate-200 dark:border-white/10">
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Penanggung Jawab (Signee):</span>
                        <strong class="text-slate-800 dark:text-white" x-text="previewRendered?.signee_name || '-'"></strong>
                    </div>
                    <div>
                        <span class="text-slate-500 dark:text-slate-400 block text-[11px]">Kontak Dispatch Darurat:</span>
                        <strong class="text-slate-800 dark:text-white font-mono" x-text="previewRendered?.emergency_phone || '-'"></strong>
                    </div>
                </div>
            </div>

            <div class="pt-3 border-t border-black/5 dark:border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-2.5">
                <template x-if="activeTemplate && ['EMAIL', 'REPLY', 'NOTIFICATION', 'APPROVAL'].includes(activeTemplate.category)">
                    <form :action="'/settings/templates/' + activeTemplate.id + '/test-send'" method="POST" class="flex flex-wrap items-center gap-2 flex-1">
                        @csrf
                        <input type="email" name="recipient_email" aria-label="Email tujuan uji coba" required placeholder="Test kirim ke email..."
                               class="input-apple !h-9 !py-1 !text-[11px] w-48">
                        <select name="account_code" aria-label="Akun email pengirim uji coba" class="input-apple !h-9 !py-1 !text-[11px] w-40">
                            @foreach(\App\Models\EmailAccount::where('is_active', true)->orderBy('code')->get() as $ea)
                                <option value="{{ $ea->code }}">{{ $ea->name }} ({{ $ea->code }})</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-apple-filled !h-9 !px-3 !text-[11px] cursor-pointer">
                            <i data-lucide="send" class="w-3 h-3" aria-hidden="true"></i> Test Kirim Email
                        </button>
                    </form>
                </template>
                <button type="button" @click="showPreviewModal = false" class="btn-apple-gray !h-9 !px-3 !text-[11px] self-end cursor-pointer">Tutup Preview</button>
            </div>
        </div>
    </div>

</div>
@endsection

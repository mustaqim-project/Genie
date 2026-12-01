@extends('layouts.app')

@section('title', 'Detail Dokumen BC 2.0 - ' . $bc20->nomor_aju)

@section('content')
@php
    $isBillingLocked = $isBillingLocked ?? $bc20->isBillingLocked();
    $isFromCeisaPull = $isFromCeisaPull ?? $bc20->isFromCeisaPull();
@endphp
<div class="max-w-[1360px] mx-auto px-4 sm:px-6 space-y-6 pt-4 pb-28 lg:pb-12">

    <!-- Alert Demurrage & Free Time Warning (Jika Ada Pada Proyek Pengapalan) -->
    @if(isset($shipment) && $shipment->is_demurrage_warning)
    <div class="p-4 rounded-2xl bg-rose-50 dark:bg-rose-950/30 border border-rose-200/80 dark:border-rose-900/50 text-rose-800 dark:text-rose-300 text-xs flex items-center justify-between gap-4">
        <div class="flex items-center gap-3">
            <div class="w-9 h-9 rounded-xl bg-rose-100 dark:bg-rose-900/40 text-rose-600 dark:text-rose-400 flex items-center justify-center shrink-0">
                <i data-lucide="alert-triangle" class="w-4 h-4"></i>
            </div>
            <div>
                <strong class="font-semibold block text-slate-900 dark:text-white">Peringatan Free Time Demurrage Pelabuhan</strong>
                <span class="text-rose-700 dark:text-rose-300">Sisa free time pelabuhan tinggal <strong class="font-semibold">{{ $shipment->days_left_free_time }} hari</strong> (Jatuh tempo: {{ $shipment->free_time_expired_at?->format('d/m/Y') }}). Segera selesaikan penebusan DO dan pengeluaran barang.</span>
            </div>
        </div>
        <span class="px-2.5 py-1 rounded-lg bg-rose-200/80 dark:bg-rose-900/60 font-semibold text-[10px] uppercase font-mono tracking-wider shrink-0">
            Perlu Perhatian
        </span>
    </div>
    @endif

    <!-- Banner Transparan Alur & Inspeksi Dokumen (Billing / SPPB Terbit) -->
    @if($isBillingLocked)
    <div class="p-4 sm:p-5 rounded-2xl bg-sky-50/80 dark:bg-sky-950/30 border border-sky-200/80 dark:border-sky-900/50 text-slate-800 dark:text-slate-200 text-xs flex flex-col md:flex-row md:items-center justify-between gap-4 shadow-xs">
        <div class="flex items-start sm:items-center gap-3">
            <div class="w-10 h-10 rounded-xl bg-sky-100 dark:bg-sky-900/50 text-[#0284c7] flex items-center justify-center shrink-0">
                <i data-lucide="shield-check" class="w-5 h-5"></i>
            </div>
            <div>
                <div class="flex items-center gap-2">
                    <strong class="font-bold text-sm text-slate-900 dark:text-white">Dokumen Terbit Resmi CEISA 4.0: {{ $bc20->status }}</strong>
                    <span class="px-2 py-0.5 rounded-full text-[10px] font-mono font-bold bg-[#0284c7]/10 text-[#0284c7]">
                        {{ $bc20->isFromCeisaPull() ? 'DATA TARIKAN CEISA' : 'INTEGRASI GENIE' }}
                    </span>
                </div>
                <p class="text-slate-600 dark:text-slate-300 text-[11px] mt-0.5">
                    {{ $bc20->isFromCeisaPull() 
                        ? 'Dokumen ini ditarik dari CEISA DJBC. Seluruh tahapan 1 - 9 dapat ditinjau. Anda dapat mengunggah berkas fisik pelengkap (B/L, Invoice, Packing List) sebagai syarat penebusan DO.' 
                        : 'Kode Billing / SPPB resmi telah terbit di DJBC. Seluruh proses sebelumnya dan data 9 tahapan pabean tetap dapat Anda buka dalam Mode Inspeksi transparan.' }}
                </p>
            </div>
        </div>
        <div class="flex items-center gap-2 shrink-0">
            <a href="{{ route('bc20.edit', $bc20->id) }}" 
               class="btn-apple-filled text-xs inline-flex items-center gap-1.5 px-3.5 py-2 rounded-xl shadow-xs">
                <i data-lucide="eye" class="w-4 h-4"></i>
                <span>Buka Wizard 9 Tahap (Inspeksi)</span>
            </a>
            <button type="button" 
                    onclick="document.getElementById('modal-upload-pelengkap-bc20')?.classList.remove('hidden')"
                    class="px-3.5 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 font-semibold inline-flex items-center gap-1.5 cursor-pointer text-xs shadow-2xs">
                <i data-lucide="upload" class="w-3.5 h-3.5 text-[#0284c7]"></i>
                <span>Unggah Berkas Fisik</span>
            </button>
        </div>
    </div>
    @endif

    <!-- 1. Breadcrumb & Header Toolbar Tunggal (Harmonis dengan Create & Edit) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <nav class="flex items-center gap-1.5 text-xs text-slate-500 dark:text-slate-400 font-medium mb-2" aria-label="Breadcrumb">
            <a href="{{ route('dashboard') }}" class="hover:text-[#0284c7] transition-colors flex items-center gap-1">
                <i data-lucide="home" class="w-3.5 h-3.5"></i>
                <span>Dashboard</span>
            </a>
            <i data-lucide="chevron-right" class="w-3 h-3 text-slate-300 dark:text-slate-600"></i>
            <a href="{{ route('bc20.index') }}" class="hover:text-[#0284c7] transition-colors">BC 2.0 (Impor)</a>
            <i data-lucide="chevron-right" class="w-3 h-3 text-slate-300 dark:text-slate-600"></i>
            <span class="text-slate-800 dark:text-white font-mono font-semibold">{{ $bc20->nomor_aju }}</span>
        </nav>

        @php
            $officialValid = (bool) ($officialSchemaValidation['valid'] ?? false);
            $officialSchemaVersion = $officialSchemaValidation['schema_version'] ?? \App\Services\Ceisa\CeisaPayloadSerializer::BC20_SCHEMA_VERSION;
            $officialErrors = $officialSchemaValidation['errors'] ?? [];
        @endphp

        <div class="flex flex-col lg:flex-row lg:items-center justify-between gap-5 pt-2">
            <div>
                <div class="flex flex-wrap items-center gap-2 mb-2">
                    <span class="px-2.5 py-0.5 rounded-lg text-xs font-semibold bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20">
                        BC 2.0 (PIB)
                    </span>
                    <span class="inline-flex items-center px-3 py-0.5 rounded-full text-xs font-semibold {{ $bc20->status_badge_class }}">
                        {{ $bc20->status }}
                    </span>
                    @if($bc20->jalur)
                        <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold font-mono {{ $bc20->jalur === 'HIJAU' ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80' : ($bc20->jalur === 'KUNING' ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80') }}">
                            Jalur {{ $bc20->jalur }}
                        </span>
                    @endif
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200/80 dark:border-white/10">
                        v{{ $bc20->version_number ?? 1 }}
                    </span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold {{ $officialValid ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80' : 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border border-amber-200/80' }}">
                        Schema {{ $officialSchemaVersion }}: {{ $officialValid ? 'VALID' : count($officialErrors) . ' Gap' }}
                    </span>
                    @if(isset($shipment))
                        <a href="{{ route('core.document.show', $shipment->id) }}" class="inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-mono font-semibold bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] border border-sky-200/80 hover:underline" title="Buka Workspace Proyek Pengapalan">
                            <i data-lucide="package" class="w-3 h-3"></i>
                            <span>Proyek: {{ $shipment->shipment_number ?? $shipment->project_no }}</span>
                        </a>
                    @endif
                </div>
                <h1 class="text-2xl font-bold font-mono text-slate-900 dark:text-white tracking-tight">{{ $bc20->nomor_aju }}</h1>
                <div class="flex flex-wrap items-center gap-x-3 gap-y-1 text-xs text-slate-500 dark:text-slate-400 mt-1">
                    <span>
                        Kantor Pabean: <strong class="text-slate-700 dark:text-slate-300">{{ $bc20->kode_kantor }}</strong> ({{ $bc20->nama_kantor }})
                    </span>
                    <span class="text-slate-300 dark:text-slate-600">/</span>
                    <span class="tabular-nums">Dibuat: {{ $bc20->created_at->format('d/m/Y H:i') }}</span>
                    @if($bc20->ceisa_header_id)
                        <span class="text-slate-300 dark:text-slate-600">/</span>
                        <span class="font-mono text-slate-700 dark:text-slate-300">Header ID: <strong>{{ $bc20->ceisa_header_id }}</strong></span>
                    @endif
                    @if($bc20->submitted_at)
                        <span class="text-slate-300 dark:text-slate-600">/</span>
                        <span class="tabular-nums">Dikirim: {{ $bc20->submitted_at->format('d/m/Y H:i') }}</span>
                    @endif
                </div>
            </div>

            <!-- Action Buttons Host-to-Host (Apple HIG Icon-Only Group) -->
            <div class="flex items-center gap-1.5 flex-wrap justify-end">
                <!-- Cetak Formulir PIB BC 2.0 (PDF) -->
                <a href="{{ route('pdf.pib', ['id' => $shipment?->id ?? $bc20->id, 'download' => 1]) }}"
                   class="w-9 h-9 rounded-xl border border-rose-200 dark:border-rose-900/60 bg-rose-50/70 dark:bg-rose-950/30 hover:bg-rose-100 text-rose-600 dark:text-rose-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                   title="Unduh Formulir PIB BC 2.0 (PDF)"
                   aria-label="Unduh PDF PIB">
                    <i data-lucide="file-down" class="w-4 h-4"></i>
                </a>

                <!-- Ekspor Payload JSON CEISA 4.0 -->
                <a href="{{ route('bc20.export-json', $bc20->id) }}"
                   class="w-9 h-9 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-100 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                   title="Unduh Payload JSON Resmi CEISA 4.0"
                   aria-label="Unduh JSON CEISA">
                    <i data-lucide="braces" class="w-4 h-4 text-indigo-600 dark:text-indigo-400"></i>
                </a>

                <!-- Duplikat / Clone Draft BC 2.0 -->
                @if(auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('document.create'))
                    <form action="{{ route('bc20.clone', $bc20->id) }}" method="POST" class="inline"
                          onsubmit="return confirmSweetAlert(event, 'Duplikat dokumen BC 2.0 ({{ $bc20->nomor_aju }}) menjadi DRAFT baru untuk pengapalan berulang?');">
                        @csrf
                        <button type="submit"
                                class="w-9 h-9 rounded-xl border border-teal-200 dark:border-teal-900/60 bg-teal-50/70 dark:bg-teal-950/30 hover:bg-teal-100 text-teal-700 dark:text-teal-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                                title="Clone / Duplikat Menjadi Draft Baru"
                                aria-label="Duplikat Draft">
                            <i data-lucide="copy" class="w-4 h-4"></i>
                        </button>
                    </form>
                @endif

                <!-- Tautan Terpadu ke Cockpit Tracking Dokumen (11 Pos Operasional) -->
                <a href="{{ route('core.tracking.index', ['mode' => 'tracking_dok', 'search' => $shipment?->project_no ?? $bc20->nomor_aju]) }}"
                   target="_blank"
                   class="w-9 h-9 rounded-xl border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                   title="Buka Cockpit Tracking Dokumen (11 Pos Operasional)"
                   aria-label="Tracking 11 Pos">
                    <i data-lucide="compass" class="w-4 h-4"></i>
                </a>

                @php
                    $isBillingLocked = $isBillingLocked ?? $bc20->isBillingLocked();
                    $canEditDraft = auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.edit', 'document.edit_after_ceisa']);
                    $canEditAfterCeisa = auth()->user()->isSuperAdmin() || auth()->user()->hasPermission('document.edit_after_ceisa');
                @endphp

                @if($isBillingLocked)
                    <!-- Tombol Buka Wizard 9 Tahap (Mode Inspeksi atau Penyesuaian Operasional) -->
                    <a href="{{ route('bc20.edit', $bc20->id) }}"
                       class="btn-apple-filled !w-9 !h-9 !p-0 inline-flex items-center justify-center rounded-xl shadow-xs cursor-pointer"
                       title="{{ $bc20->isFromCeisaPull() ? 'Lengkapi Data Operasional & Berkas (9 Tahap)' : 'Tinjau Tahapan Dokumen (Mode Inspeksi 9 Tahap)' }}"
                       aria-label="Tinjau Wizard 9 Tahap">
                        <i data-lucide="{{ $bc20->isFromCeisaPull() ? 'edit-3' : 'eye' }}" class="w-4 h-4"></i>
                    </a>

                    <!-- Indikator Terkunci & Read-Only saat Billing Terbit -->
                    <div class="w-9 h-9 rounded-xl bg-amber-500/10 border border-amber-500/30 text-amber-700 dark:text-amber-400 inline-flex items-center justify-center"
                         title="Kode Billing Kepabeanan telah diterbitkan oleh DJBC. Dokumen terkunci permanen untuk pengiriman pabean.">
                        <i data-lucide="lock" class="w-4 h-4 text-amber-600"></i>
                    </div>

                    @if($bc20->shipment)
                        <a href="{{ route('core.document.show', $bc20->shipment->id) }}" 
                           class="w-9 h-9 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-white/5 hover:bg-slate-100 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 inline-flex items-center justify-center transition-colors shadow-2xs"
                           title="Lihat Proses Sebelumnya (Pos 1 - 3)"
                           aria-label="Proses Sebelumnya">
                            <i data-lucide="folder" class="w-4 h-4 text-[#0284c7]"></i>
                        </a>
                    @endif
                @else
                    @if($bc20->status === 'DRAFT')
                        @if($canEditDraft)
                            <a href="{{ route('bc20.edit', $bc20->id) }}" 
                               class="btn-apple-filled !w-9 !h-9 !p-0 inline-flex items-center justify-center rounded-xl shadow-xs cursor-pointer"
                               title="Edit Tahapan PIB (9 Tahap &amp; Preview)"
                               aria-label="Edit PIB">
                                <i data-lucide="edit-3" class="w-4 h-4"></i>
                            </a>
                        @endif
                        @if($bc20->isDraftDeletable() && (auth()->user()->isSuperAdmin() || auth()->user()->hasAnyPermission(['document.create', 'document.edit', 'document.delete'])))
                            <form action="{{ route('bc20.destroy', $bc20->id) }}" method="POST" class="inline"
                                  onsubmit="return confirmSweetAlert(event, 'Hapus draft BC 2.0 ({{ $bc20->nomor_aju }}) beserta proyek draft & seluruh aset berkas dokumennya?');">
                                @csrf
                                @method('DELETE')
                                <button type="submit"
                                        class="w-9 h-9 rounded-xl border border-rose-300 dark:border-rose-900 bg-rose-50/80 dark:bg-rose-950/40 hover:bg-rose-100 dark:hover:bg-rose-900/60 text-rose-600 dark:text-rose-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                                        title="Hapus Draft &amp; Berkas"
                                        aria-label="Hapus Draft">
                                    <i data-lucide="trash-2" class="w-4 h-4"></i>
                                </button>
                            </form>
                        @endif
                    @else
                        @if($canEditAfterCeisa)
                            <a href="{{ route('bc20.edit', $bc20->id) }}" 
                               class="w-9 h-9 rounded-xl border border-amber-300 dark:border-amber-800 bg-amber-50/80 dark:bg-amber-950/40 hover:bg-amber-100 dark:hover:bg-amber-900/60 text-amber-700 dark:text-amber-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                               title="Revisi Data Pasca-CEISA"
                               aria-label="Revisi Pasca-CEISA">
                                <i data-lucide="edit-3" class="w-4 h-4 text-amber-600"></i>
                            </a>

                            <form action="{{ route('bc20.reopen-draft', $bc20->id) }}" method="POST" class="inline"
                                  onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin membuka kembali dokumen ini ke status DRAFT untuk revisi ulang dan penyesuaian skema CEISA?');">
                                @csrf
                                <button type="submit" 
                                        class="w-9 h-9 rounded-xl border border-indigo-300 dark:border-indigo-800 bg-indigo-50/80 dark:bg-indigo-950/40 hover:bg-indigo-100 dark:hover:bg-indigo-900/60 text-indigo-600 dark:text-indigo-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                                        title="Kembalikan status dokumen ke DRAFT"
                                        aria-label="Buka Kembali ke Draft">
                                    <i data-lucide="rotate-ccw" class="w-4 h-4 text-indigo-600"></i>
                                </button>
                            </form>
                        @endif
                    @endif
                @endif

                <!-- Validasi Skema -->
                <form action="{{ route('bc20.check-schema', $bc20->id) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            class="w-9 h-9 rounded-xl border border-purple-300 dark:border-purple-800 bg-purple-50/80 dark:bg-purple-950/40 hover:bg-purple-100 dark:hover:bg-purple-900/60 text-purple-700 dark:text-purple-400 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                            title="Validasi Skema Dokumen CEISA 4.0"
                            aria-label="Validasi Skema">
                        <i data-lucide="check-square" class="w-4 h-4 text-purple-600 dark:text-purple-400"></i>
                    </button>
                </form>

                <!-- Kirim ke CEISA 4.0 atau Kirim Ulang (Retry) -->
                @if(in_array(strtoupper((string) $bc20->status), ['SUBMISSION_PENDING_RETRY', 'REJECT'], true) && !$isBillingLocked)
                    <form action="{{ route('bc20.retry-submit', $bc20->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit"
                                class="h-9 px-3.5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white font-bold text-xs inline-flex items-center gap-1.5 shadow-xs cursor-pointer"
                                title="Kirim Ulang (Retry) Dokumen ke CEISA 4.0"
                                aria-label="Kirim Ulang ke CEISA">
                            <i data-lucide="rotate-cw" class="w-3.5 h-3.5"></i>
                            <span>Kirim Ulang (Retry)</span>
                        </button>
                    </form>
                @elseif($bc20->status === 'DRAFT' && !$isBillingLocked)
                    <form action="{{ route('bc20.submit', $bc20->id) }}" method="POST" class="inline">
                        @csrf
                        <button type="submit"
                                class="btn-apple-filled !w-9 !h-9 !p-0 inline-flex items-center justify-center rounded-xl shadow-xs cursor-pointer"
                                title="Kirim Dokumen ke CEISA 4.0"
                                aria-label="Kirim ke CEISA">
                            <i data-lucide="send" class="w-4 h-4"></i>
                        </button>
                    </form>
                @endif

                <!-- Cek Status -->
                <form action="{{ route('bc20.check-status', $bc20->id) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            class="w-9 h-9 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-100 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                            title="Cek Status Dokumen dari CEISA 4.0"
                            aria-label="Cek Status">
                        <i data-lucide="refresh-cw" class="w-4 h-4 text-slate-500"></i>
                    </button>
                </form>

                <!-- Tarik Respon -->
                <form action="{{ route('bc20.fetch-response', $bc20->id) }}" method="POST" class="inline">
                    @csrf
                    <button type="submit"
                            class="w-9 h-9 rounded-xl border border-sky-300 dark:border-sky-800 bg-sky-50/80 dark:bg-sky-950/40 hover:bg-sky-100 dark:hover:bg-sky-900/60 text-[#0284c7] inline-flex items-center justify-center transition-colors shadow-2xs cursor-pointer"
                            title="Tarik Respon Kepabeanan (SPPB / Billing)"
                            aria-label="Tarik Respon">
                        <i data-lucide="download" class="w-4 h-4 text-[#0284c7]"></i>
                    </button>
                </form>
            </div>
        </div>

        <!-- Diagnostic Banner saat SUBMISSION_PENDING_RETRY atau REJECT -->
        @if(!empty($errorDiagnosis) && in_array(strtoupper((string) $bc20->status), ['SUBMISSION_PENDING_RETRY', 'REJECT'], true))
            <div class="mt-4 p-4 rounded-2xl border text-xs space-y-2 {{ strtoupper((string) $bc20->status) === 'SUBMISSION_PENDING_RETRY' ? 'bg-orange-50/90 dark:bg-orange-950/30 border-orange-300 dark:border-orange-800/60 text-orange-900 dark:text-orange-200' : 'bg-rose-50/90 dark:bg-rose-950/30 border-rose-300 dark:border-rose-800/60 text-rose-900 dark:text-rose-200' }}">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="flex items-center gap-2 font-bold">
                        <i data-lucide="alert-octagon" class="w-4 h-4 shrink-0"></i>
                        <span>Diagnosis Integrasi CEISA ({{ $errorDiagnosis['category'] }}): {{ $errorDiagnosis['summary'] }}</span>
                    </div>
                    <span class="px-2 py-0.5 rounded font-mono text-[10px] font-bold bg-white/70 dark:bg-black/30">{{ $bc20->status }}</span>
                </div>
                <p class="text-[11px]"><strong>Rekomendasi Tindakan:</strong> {{ $errorDiagnosis['recommendation'] }}</p>
            </div>
        @endif

        <!-- Pre-Flight Compliance & Schema Readiness -->
        @php
            $compScore = (int) ($compliance['score'] ?? 100);
            $compErrors = $compliance['errors'] ?? [];
            $compWarnings = $compliance['warnings'] ?? [];
        @endphp
        <div class="mt-4 p-3.5 rounded-2xl border text-xs space-y-2 {{ empty($compErrors) ? 'bg-emerald-50/70 dark:bg-emerald-950/25 border-emerald-200/80 dark:border-emerald-800/40 text-emerald-900 dark:text-emerald-200' : 'bg-rose-50/80 dark:bg-rose-950/30 border-rose-200/80 dark:border-rose-900/50 text-rose-900 dark:text-rose-200' }}">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="{{ empty($compErrors) ? 'shield-check' : 'shield-alert' }}" class="w-4 h-4 shrink-0"></i>
                    <span>
                        <strong>Audit Kepatuhan CEISA 4.0 ({{ $compScore }}%):</strong>
                        @if($bc20->is_schema_valid)
                            Pre-Check Skema Valid — {{ $bc20->schema_validation_message }}
                        @elseif($bc20->schema_validation_message)
                            {{ $bc20->schema_validation_message }}
                        @else
                            {{ empty($compErrors) ? 'Struktur dasar dokumen siap diajukan.' : count($compErrors) . ' temuan wajib perlu dilengkapi sebelum pengiriman.' }}
                        @endif
                    </span>
                </div>
                <div class="flex flex-wrap items-center gap-1.5 shrink-0 font-mono text-[10px] font-bold">
                    @if(!empty($compWarnings))
                        <span class="px-2 py-0.5 rounded-full bg-amber-100 text-amber-800 dark:bg-amber-900/40 dark:text-amber-300">
                            {{ count($compWarnings) }} Peringatan
                        </span>
                    @endif
                    <span class="px-2 py-0.5 rounded {{ empty($compErrors) ? 'bg-emerald-100 dark:bg-emerald-900/40 text-emerald-800 dark:text-emerald-300' : 'bg-rose-100 dark:bg-rose-900/40 text-rose-800 dark:text-rose-300' }}">
                        {{ empty($compErrors) ? ($bc20->is_schema_valid ? 'READY TO SUBMIT' : 'COMPLIANT LOCAL') : count($compErrors) . ' BLOCKER' }}
                    </span>
                    <span class="px-2 py-0.5 rounded {{ $officialValid ? 'bg-sky-100 dark:bg-sky-900/50 text-sky-800 dark:text-sky-300' : 'bg-amber-100 dark:bg-amber-900/50 text-amber-800 dark:text-amber-300' }}">
                        {{ $officialValid ? 'OFFICIAL ' . $officialSchemaVersion . ' VALID' : count($officialErrors) . ' SCHEMA GAP (' . $officialSchemaVersion . ')' }}
                    </span>
                </div>
            </div>
            @if(!empty($compErrors) || !empty($compWarnings))
                <div class="pt-2 border-t border-black/[0.06] dark:border-white/[0.08] grid grid-cols-1 md:grid-cols-2 gap-1.5 text-[11px]">
                    @foreach($compErrors as $err)
                        <div class="text-rose-700 dark:text-rose-300 font-medium">&bull; [Tahap {{ $err['stage'] }}] {{ $err['message'] }}</div>
                    @endforeach
                    @foreach($compWarnings as $warn)
                        <div class="text-amber-700 dark:text-amber-300">&bull; [Tahap {{ $warn['stage'] }}] {{ $warn['message'] }}</div>
                    @endforeach
                </div>
            @endif
        </div>

        @if(isset($shipment))
        <div class="mt-6 pt-5 border-t border-black/[0.06] dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex items-center gap-2">
                <span class="px-2.5 py-1 rounded-lg bg-[#0284c7]/10 text-[#0284c7] text-xs font-bold font-mono">
                    {{ $shipment->shipment_number ?? $shipment->project_no }}
                </span>
                <span class="text-xs text-slate-600 dark:text-slate-300">
                    Pelacakan Alur 11 Pos: <strong class="text-slate-900 dark:text-white">Tahap {{ $shipment->stage_index + 1 }} dari 11 Pos ({{ $shipment->stage_pipeline_current['title'] ?? 'Alur Berjalan' }})</strong>
                </span>
            </div>
            <a href="{{ route('core.document.show', $shipment->id) }}" 
               class="btn-apple-filled text-xs inline-flex items-center gap-1.5 px-3.5 py-2">
                <span>Buka Workspace 9 Berkas & DO</span>
                <i data-lucide="arrow-right" class="w-3.5 h-3.5"></i>
            </a>
        </div>
        @endif
    </div>

    <!-- Skema Alur Waterfall Pabean & Tracking Dokumen Terpadu (Sinergi Create-Edit-Detail) -->
    @php
        $waterfallStage = 4;
        if ($bc20->is_schema_valid && $bc20->status === 'DRAFT') {
            $waterfallStage = 5;
        } elseif ($bc20->kode_billing || in_array($bc20->status, ['SUBMITTED', 'REJECT', 'SIAP_KIRIM'], true)) {
            $waterfallStage = 6;
        } elseif (in_array($bc20->status, ['SPPB', 'SPJM', 'GATE_OUT', 'SELESAI'], true)) {
            $waterfallStage = 7;
        }
    @endphp
    @include('bc20.components.waterfall_stepper', [
        'activeStage' => $waterfallStage,
        'bc20' => $bc20,
        'shipment' => $shipment ?? null,
    ])

    <!-- Billing & SPPB Cards if available -->
    <div class="grid grid-cols-1 md:grid-cols-2 gap-5">
        @if($bc20->kode_billing)
            <div class="bg-gradient-to-br from-amber-500 to-amber-600 rounded-2xl p-6 text-white shadow-lg shadow-amber-500/20">
                <div class="flex items-center justify-between mb-4">
                    <span class="px-2.5 py-0.5 rounded-full bg-white/20 text-white font-bold text-xs uppercase">
                        Kode Billing MPN G3
                    </span>
                    <span class="text-xs font-medium text-amber-100 tabular-nums">Batas: {{ $bc20->tgl_jatuh_tempo_billing?->format('d/m/Y H:i') ?? '3 Hari' }}</span>
                </div>
                <div class="font-mono text-3xl font-black tracking-wider mb-2 tabular-nums">
                    {{ $bc20->kode_billing }}
                </div>
                <div class="text-sm font-medium text-amber-100 mb-4">
                    Total Tagihan: <strong class="text-white text-lg tabular-nums">Rp {{ number_format($bc20->total_billing ?? 0, 0, ',', '.') }}</strong>
                </div>
                <p class="text-xs text-amber-100/80">
                    Dapat dibayarkan melalui Teller, ATM, Internet Banking, atau Livin/BCA/BNI/Mandiri via menu Penerimaan Negara / MPN G3.
                </p>
            </div>
        @endif

        @if($bc20->nomor_sppb_npe)
            <div class="bg-gradient-to-br from-emerald-600 to-emerald-700 rounded-2xl p-6 text-white shadow-lg shadow-emerald-600/20">
                <div class="flex items-center justify-between mb-4">
                    <span class="px-2.5 py-0.5 rounded-full bg-white/20 text-white font-bold text-xs uppercase">
                        Respon Resmi: SPPB TERBIT
                    </span>
                    <span class="text-xs font-medium text-emerald-100 tabular-nums">{{ $bc20->tanggal_sppb_npe?->format('d/m/Y H:i') }}</span>
                </div>
                <div class="font-mono text-2xl font-black tracking-wider mb-2">
                    {{ $bc20->nomor_sppb_npe }}
                </div>
                <p class="text-xs text-emerald-100 mb-4">
                    Surat Persetujuan Pengeluaran Barang sah digunakan sebagai dokumen legalitas pengeluaran kargo dari Tempat Penimbunan Sementara (TPS) Pelabuhan.
                </p>
                <div class="inline-flex items-center gap-1.5 text-xs font-bold text-white bg-white/10 px-3 py-1.5 rounded-lg">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>Status Pabean: Selesai / Siap Gate Out</span>
                </div>
            </div>
        @endif
    </div>

    <!-- Document Breakdown Details -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs space-y-6">
        <div>
            <h2 class="text-base font-bold text-slate-900 dark:text-white mb-4">Ringkasan Nilai Pabean &amp; Estimasi Pungutan Negara</h2>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3 text-xs mb-4">
                <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Valuasi CIF ({{ $bc20->kode_valuta }})</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-white text-sm tabular-nums">{{ $bc20->kode_valuta }} {{ number_format($bc20->total_nilai, 2) }}</span>
                </div>
                <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Kurs KMK (NDBM)</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-white text-sm tabular-nums">Rp {{ number_format($bc20->ndbm_kurs, 2) }}</span>
                </div>
                <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Nilai Pabean (IDR)</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-white text-sm tabular-nums">Rp {{ number_format($bc20->total_nilai_idr, 0, ',', '.') }}</span>
                </div>
                <div class="p-3.5 rounded-xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Total Bruto / Netto</span>
                    <span class="font-mono font-bold text-slate-800 dark:text-white text-sm tabular-nums">{{ number_format($bc20->total_bruto, 2) }} / {{ number_format($bc20->total_netto, 2) }} KG</span>
                </div>
            </div>

            @php
                $pungutanMatrix = $bc20->raw_payload['pungutan'] ?? null;
                $headerInfo = $bc20->raw_payload['header'] ?? [];
                $entitasByKode = collect($bc20->raw_payload['entitas'] ?? [])->keyBy('kodeEntitas');
                $eImpShow = $entitasByKode->get('1', []);
                $ePengirimShow = $entitasByKode->get('9', []);
                $ePpjkShow = $entitasByKode->get('4', []);
                $kemasanShow = $bc20->raw_payload['kemasan'] ?? [];
                $kontainerShow = $bc20->raw_payload['kontainer'] ?? [];
            @endphp

            @if(is_array($pungutanMatrix) && isset($pungutanMatrix['TOTAL']))
                <div class="overflow-x-auto border border-black/[0.06] dark:border-white/[0.08] rounded-2xl mb-4">
                    <table class="w-full text-xs text-right">
                        <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                            <tr>
                                <th class="py-2.5 px-3.5 text-left">Jenis Pungutan</th>
                                <th class="py-2.5 px-3.5">Dibayar</th>
                                <th class="py-2.5 px-3.5">DTP</th>
                                <th class="py-2.5 px-3.5">Ditunda</th>
                                <th class="py-2.5 px-3.5">Tidak Dipungut</th>
                                <th class="py-2.5 px-3.5">Dibebaskan</th>
                                <th class="py-2.5 px-3.5">Sudah Dilunasi</th>
                            </tr>
                        </thead>
                        <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04] font-mono tabular-nums">
                            @foreach(['BM', 'PPN', 'PPH', 'TOTAL'] as $pKey)
                                @php $rowP = $pungutanMatrix[$pKey] ?? []; @endphp
                                <tr class="{{ $pKey === 'TOTAL' ? 'bg-sky-50/60 dark:bg-sky-950/20 font-bold' : '' }}">
                                    <td class="py-2.5 px-3.5 text-left font-sans font-bold text-slate-800 dark:text-white">{{ $pKey === 'PPH' ? 'PPh Pasal 22' : ($pKey === 'BM' ? 'Bea Masuk (BM)' : $pKey) }}</td>
                                    <td class="py-2.5 px-3.5 text-[#0284c7] font-bold">Rp {{ number_format((float) ($rowP['dibayar'] ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">Rp {{ number_format((float) ($rowP['ditanggung_pemerintah'] ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">Rp {{ number_format((float) ($rowP['ditunda'] ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">Rp {{ number_format((float) ($rowP['tidak_dipungut'] ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">Rp {{ number_format((float) ($rowP['dibebaskan'] ?? 0), 0, ',', '.') }}</td>
                                    <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">Rp {{ number_format((float) ($rowP['sudah_dilunasi'] ?? 0), 0, ',', '.') }}</td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            @endif

            <!-- Entitas & Kemasan / Peti Kemas Ringkas -->
            <div class="grid grid-cols-1 md:grid-cols-3 gap-3 text-xs">
                <div class="p-3.5 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] space-y-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Importir &amp; PPJK</span>
                    <div class="font-bold text-slate-900 dark:text-white truncate">{{ $eImpShow['namaEntitas'] ?? $bc20->nama_perusahaan_lokal }}</div>
                    <div class="font-mono text-[11px] text-slate-500">NPWP: {{ $eImpShow['nomorIdentitas'] ?? $bc20->npwp_perusahaan_lokal }}</div>
                    @if(!empty($ePpjkShow['namaEntitas']))
                        <div class="text-[10px] text-slate-400 truncate">PPJK: {{ $ePpjkShow['namaEntitas'] }}</div>
                    @endif
                </div>
                <div class="p-3.5 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] space-y-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Pengirim / Supplier LN</span>
                    <div class="font-bold text-slate-900 dark:text-white truncate">{{ $ePengirimShow['namaEntitas'] ?? $bc20->nama_mitra_luar_negeri }}</div>
                    <div class="font-mono text-[11px] text-slate-500">Negara Asal: {{ $ePengirimShow['kodeNegara'] ?? $bc20->negara_mitra_luar_negeri }}</div>
                </div>
                <div class="p-3.5 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] space-y-1">
                    <span class="text-[10px] font-bold uppercase tracking-wider text-slate-400">Kemasan &amp; Peti Kemas</span>
                    <div class="font-mono font-bold text-slate-900 dark:text-white">
                        {{ number_format((int) (collect($kemasanShow)->sum('jumlahKemasan') ?: $bc20->total_kemasan)) }} Kemasan &bull; {{ count($kontainerShow) ?: $bc20->total_kontainer }} Kontainer
                    </div>
                    @if(!empty($kontainerShow))
                        <div class="text-[10px] font-mono text-[#0284c7] truncate">
                            {{ collect($kontainerShow)->pluck('nomorKontainer')->filter()->implode(', ') ?: '-' }}
                        </div>
                    @endif
                </div>
            </div>
        </div>

        <!-- Manifes BC 1.1 & TPS -->
        <div class="p-4 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06]">
            <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">Manifes Kedatangan BC 1.1 & Tempat Penimbunan (TPS)</h3>
            <div class="grid grid-cols-2 sm:grid-cols-4 gap-4 text-xs">
                <div>
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Nomor / Tanggal BC 1.1</span>
                    <span class="font-mono font-bold text-[#0284c7]">{{ $bc20->nomor_bc11 ?? '-' }} ({{ $bc20->tanggal_bc11?->format('d/m/Y') ?? '-' }})</span>
                </div>
                <div>
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Pos / Subpos BC 1.1</span>
                    <span class="font-mono font-semibold text-slate-800 dark:text-white">Pos {{ $bc20->pos_bc11 ?? '-' }} / Subpos {{ $bc20->subpos_bc11 ?? '0000' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Kode TPS</span>
                    <span class="font-mono font-semibold text-slate-800 dark:text-white">{{ $bc20->kode_tps ?? '-' }}</span>
                </div>
                <div>
                    <span class="text-slate-400 dark:text-slate-500 block font-medium">Perkiraan Tiba (ETA)</span>
                    <span class="font-mono font-semibold text-slate-800 dark:text-white">{{ $bc20->tanggal_tiba?->format('d/m/Y') ?? '-' }}</span>
                </div>
            </div>
        </div>

        <!-- Rincian Barang Table -->
        @php
            $dokumenRef = [
                '380' => 'Invoice (Commercial Invoice)',
                '705' => 'Bill of Lading (B/L)',
                '740' => 'Air Waybill (AWB)',
                '217' => 'Packing List',
                '861' => 'Laporan Surveyor (LS Kemendag)',
                '860' => 'Persetujuan Impor (PI Kemendag)',
                '810' => 'Sertifikat Standar / SNI Wajib',
                '853' => 'Sertifikat Standar SDPPI / POSTEL',
                '852' => 'Surat Keterangan Impor (SKI BPOM)',
                '831' => 'Sertifikat Karantina / Fitosanitari (Barantin)',
                '880' => 'Dokumen V-Legal (KLHK)',
                '872' => 'Eksportir Terdaftar (ET) Sawit / CPO',
                '911' => 'Surat Rekomendasi Teknis Kementerian',
            ];
            $barangList = $bc20->raw_payload['barang'] ?? [];
            $dokumenList = $bc20->raw_payload['dokumen'] ?? [];
        @endphp
        <div>
            <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2">Rincian Barang yang Diberitahukan</h3>
            <div class="overflow-x-auto border border-black/[0.06] dark:border-white/[0.08] rounded-2xl">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                        <tr>
                            <th class="py-3 px-3.5">No</th>
                            <th class="py-3 px-3.5">HS Code (BTKI)</th>
                            <th class="py-3 px-3.5">Uraian & Merk</th>
                            <th class="py-3 px-3.5">Jumlah Satuan</th>
                            <th class="py-3 px-3.5">CIF ({{ $bc20->kode_valuta }})</th>
                            <th class="py-3 px-3.5">Nilai Pabean (IDR)</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                        @forelse($barangList as $index => $item)
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-3.5 font-mono text-slate-400">{{ $index + 1 }}</td>
                                <td class="py-3 px-3.5 font-mono font-bold text-[#0284c7]">{{ $item['posTarif'] ?? '-' }}</td>
                                <td class="py-3 px-3.5">
                                    <div class="font-semibold text-slate-800 dark:text-white">{{ $item['uraian'] ?? '-' }}</div>
                                    <div class="text-[10px] text-slate-400 dark:text-slate-500">Merk: {{ $item['merk'] ?? '-' }} | Tipe: {{ $item['tipe'] ?? '-' }}</div>
                                    @if(!empty($item['barangDokumen']))
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach($item['barangDokumen'] as $bd)
                                                @php
                                                    $matchedDoc = collect($dokumenList)->firstWhere('seriDokumen', $bd['seriDokumen'] ?? null);
                                                    $docCode = $matchedDoc['kodeDokumen'] ?? '';
                                                    $docName = $dokumenRef[$docCode] ?? ($matchedDoc['namaDokumen'] ?? 'Izin Pabean');
                                                    $docNo = $matchedDoc['nomorDokumen'] ?? '-';
                                                @endphp
                                                <span class="inline-flex items-center gap-1 px-2 py-0.5 rounded text-[9px] font-semibold bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20">
                                                    <span>📑 Seri #{{ $bd['seriDokumen'] }} [{{ $docCode }}]</span>
                                                    <span class="font-mono">{{ $docNo }}</span>
                                                </span>
                                            @endforeach
                                        </div>
                                    @endif
                                </td>
                                <td class="py-3 px-3.5 font-mono tabular-nums text-slate-700 dark:text-slate-300">{{ $item['jumlahSatuan'] ?? 0 }} {{ $item['kodeSatuanBarang'] ?? '' }}</td>
                                <td class="py-3 px-3.5 font-mono tabular-nums text-slate-700 dark:text-slate-300">{{ $bc20->kode_valuta }} {{ number_format($item['cif'] ?? 0, 2) }}</td>
                                <td class="py-3 px-3.5 font-mono font-bold text-slate-900 dark:text-white tabular-nums">Rp {{ number_format($item['cifRupiah'] ?? 0, 0, ',', '.') }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="6" class="py-6 text-center text-slate-400 dark:text-slate-500">Data barang tidak tersedia di payload.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Lampiran Dokumen Pelengkap & Izin Lartas Section -->
        <div>
            <h3 class="text-xs font-bold text-slate-700 dark:text-slate-300 uppercase tracking-wider mb-2 flex items-center justify-between">
                <span class="flex items-center gap-2">
                    <i data-lucide="files" class="w-4 h-4 text-[#0284c7]"></i>
                    <span>Lampiran Dokumen Pelengkap Pabean & Perizinan Lartas (CEISA 4.0)</span>
                </span>
                <span class="text-slate-400 dark:text-slate-500 font-mono text-[10px]">{{ count($dokumenList) }} Dokumen Terlampir</span>
            </h3>
            <div class="overflow-x-auto border border-black/[0.06] dark:border-white/[0.08] rounded-2xl">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                        <tr>
                            <th class="py-3 px-3.5 text-center">Seri</th>
                            <th class="py-3 px-3.5">Kode Dok.</th>
                            <th class="py-3 px-3.5">Nama / Jenis Dokumen</th>
                            <th class="py-3 px-3.5">Nomor Dokumen</th>
                            <th class="py-3 px-3.5">Tanggal Dokumen</th>
                            <th class="py-3 px-3.5">Kategori</th>
                            <th class="py-3 px-3.5">Terkait Barang</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                        @forelse($dokumenList as $doc)
                            @php
                                $kode = $doc['kodeDokumen'] ?? '-';
                                $isLartas = !in_array($kode, ['380', '705', '740', '217']);
                                $nama = $dokumenRef[$kode] ?? ($doc['namaDokumen'] ?? 'Dokumen Pelengkap Pabean');
                                $linkedItems = collect($barangList)->filter(function($b) use ($doc) {
                                    return collect($b['barangDokumen'] ?? [])->contains('seriDokumen', $doc['seriDokumen']);
                                });
                            @endphp
                            <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                <td class="py-3 px-3.5 text-center font-mono font-bold text-slate-700 dark:text-slate-300">#{{ $doc['seriDokumen'] ?? '-' }}</td>
                                <td class="py-3 px-3.5 font-mono">
                                    <span class="px-2 py-0.5 rounded font-mono font-bold text-[10px] {{ $isLartas ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80' : 'bg-black/5 dark:bg-white/10 text-slate-700 dark:text-slate-300' }}">
                                        {{ $kode }}
                                    </span>
                                </td>
                                <td class="py-3 px-3.5 font-semibold text-slate-800 dark:text-white">{{ $nama }}</td>
                                <td class="py-3 px-3.5 font-mono font-semibold text-slate-900 dark:text-white">{{ $doc['nomorDokumen'] ?? '-' }}</td>
                                <td class="py-3 px-3.5 font-mono text-slate-600 dark:text-slate-300 tabular-nums">{{ $doc['tanggalDokumen'] ?? '-' }}</td>
                                <td class="py-3 px-3.5">
                                    <span class="px-2.5 py-0.5 rounded-full text-[9px] font-semibold {{ $isLartas ? 'bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80' : 'bg-black/5 dark:bg-white/10 text-slate-600 dark:text-slate-400' }}">
                                        {{ $isLartas ? 'Perizinan Lartas' : 'Dokumen Utama' }}
                                    </span>
                                </td>
                                <td class="py-3 px-3.5 text-[10px] text-slate-500 dark:text-slate-400">
                                    @if($linkedItems->isNotEmpty())
                                        @foreach($linkedItems as $li)
                                            <div class="truncate max-w-[180px] font-medium text-slate-700 dark:text-slate-300">
                                                Pos {{ $li['posTarif'] ?? '-' }}: {{ $li['uraian'] ?? '-' }}
                                            </div>
                                        @endforeach
                                    @else
                                        <span class="text-slate-400 dark:text-slate-500 italic">Header Seluruh Kargo</span>
                                    @endif
                                </td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="7" class="py-6 text-center text-slate-400 dark:text-slate-500">Tidak ada data dokumen pelengkap di payload.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Enhanced JSON Inspector (CEISA 4.0 v.0.5.7.23 vs Internal vs Gateway Response) -->
        @php
            $serializedJsonText = json_encode($serializedCeisaPayload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
            $rawJsonText = json_encode($bc20->raw_payload ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
            $responseJsonText = json_encode($bc20->last_response ?? [], JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES) ?: '{}';
        @endphp
        <details class="group bg-black/[0.02] dark:bg-white/[0.03] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.06]" x-data="{ jsonTab: 'official', copiedJson: false }">
            <summary class="cursor-pointer text-xs font-bold text-slate-700 dark:text-slate-300 flex items-center justify-between gap-2">
                <div class="flex items-center gap-2">
                    <i data-lucide="braces" class="w-4 h-4 text-[#0284c7]"></i>
                    <span>Inspeksi Payload Resmi CEISA 4.0 ({{ $officialSchemaVersion }}) &amp; Respon DJBC</span>
                </div>
                <i data-lucide="chevron-down" class="w-4 h-4 text-[#0284c7] group-open:rotate-180 transition-transform"></i>
            </summary>
            <div class="mt-4 space-y-3">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <div class="inline-flex p-1 rounded-xl bg-black/[0.04] dark:bg-white/[0.06] text-[11px] font-semibold">
                        <button type="button" @click="jsonTab = 'official'" :class="jsonTab === 'official' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500 dark:text-slate-400'" class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                            Payload Resmi CEISA {{ $officialSchemaVersion }}
                        </button>
                        <button type="button" @click="jsonTab = 'internal'" :class="jsonTab === 'internal' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500 dark:text-slate-400'" class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                            Payload Internal GENIE
                        </button>
                        <button type="button" @click="jsonTab = 'response'" :class="jsonTab === 'response' ? 'bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white shadow-2xs' : 'text-slate-500 dark:text-slate-400'" class="px-3 py-1 rounded-lg transition-all cursor-pointer">
                            Respon Gateway DJBC
                        </button>
                    </div>
                    <div class="flex items-center gap-2 text-[10px] font-mono">
                        @if($bc20->payload_sha256)
                            <span class="px-2 py-1 rounded-lg bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300" title="SHA-256 Checksum: {{ $bc20->payload_sha256 }}">
                                SHA-256: {{ substr($bc20->payload_sha256, 0, 12) }}...
                            </span>
                        @endif
                        <button type="button"
                                @click="const txt = $refs[jsonTab === 'official' ? 'jsonOfficial' : (jsonTab === 'internal' ? 'jsonInternal' : 'jsonResponse')]?.textContent || ''; navigator.clipboard?.writeText(txt); copiedJson = true; setTimeout(() => copiedJson = false, 2000);"
                                class="px-2.5 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 text-slate-700 dark:text-slate-200 font-semibold inline-flex items-center gap-1 cursor-pointer">
                            <i data-lucide="copy" class="w-3 h-3 text-[#0284c7]"></i>
                            <span x-text="copiedJson ? 'Tersalin' : 'Salin JSON'"></span>
                        </button>
                    </div>
                </div>

                @if(!$officialValid && !empty($officialErrors))
                    <div class="p-2.5 rounded-xl bg-amber-50 dark:bg-amber-950/40 border border-amber-200/80 dark:border-amber-800/50 text-[11px] text-amber-800 dark:text-amber-300">
                        <strong>Catatan Validasi Skema {{ $officialSchemaVersion }}:</strong>
                        @foreach(array_slice($officialErrors, 0, 3) as $oErr)
                            <span class="block font-mono">&bull; {{ is_array($oErr) ? ($oErr['message'] ?? json_encode($oErr)) : $oErr }}</span>
                        @endforeach
                    </div>
                @endif

                <pre x-show="jsonTab === 'official'" x-ref="jsonOfficial" class="p-3.5 rounded-xl bg-slate-950 text-emerald-400 text-[11px] font-mono overflow-x-auto max-h-96">{{ $serializedJsonText }}</pre>
                <pre x-show="jsonTab === 'internal'" x-ref="jsonInternal" class="p-3.5 rounded-xl bg-slate-950 text-indigo-300 text-[11px] font-mono overflow-x-auto max-h-96">{{ $rawJsonText }}</pre>
                <pre x-show="jsonTab === 'response'" x-ref="jsonResponse" class="p-3.5 rounded-xl bg-slate-950 text-sky-300 text-[11px] font-mono overflow-x-auto max-h-96">{{ $responseJsonText }}</pre>
            </div>
        </details>
    </div>

    <!-- Riwayat Versi & Revisi Dokumen (Audit Versioning CEISA 4.0) -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <div class="flex flex-wrap items-center justify-between gap-2 mb-3">
            <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="history" class="w-4 h-4 text-[#0284c7]"></i>
                <span>Riwayat Versi &amp; Jejak Revisi Dokumen PIB</span>
            </h2>
            <span class="px-2.5 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">
                Versi Aktif: v{{ $bc20->version_number ?? 1 }} ({{ $bc20->versions->count() }} Catatan)
            </span>
        </div>
        <div class="overflow-x-auto border border-black/[0.06] dark:border-white/[0.08] rounded-2xl">
            <table class="w-full text-left text-xs">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                    <tr>
                        <th class="py-2.5 px-3.5">Versi</th>
                        <th class="py-2.5 px-3.5">Aksi</th>
                        <th class="py-2.5 px-3.5">Perubahan Status</th>
                        <th class="py-2.5 px-3.5">Alasan / Catatan</th>
                        <th class="py-2.5 px-3.5">Checksum SHA-256</th>
                        <th class="py-2.5 px-3.5">Waktu</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                    @forelse($bc20->versions as $ver)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-2.5 px-3.5 font-mono font-bold text-[#0284c7]">v{{ $ver->version_number }}</td>
                            <td class="py-2.5 px-3.5 font-mono text-[11px]">
                                <span class="px-2 py-0.5 rounded bg-sky-50 dark:bg-sky-950/40 text-[#0284c7] font-semibold">{{ $ver->action_type }}</span>
                            </td>
                            <td class="py-2.5 px-3.5 font-mono text-[11px] text-slate-700 dark:text-slate-300">
                                {{ $ver->status_before ?: '-' }} &rarr; <strong>{{ $ver->status_after ?: '-' }}</strong>
                            </td>
                            <td class="py-2.5 px-3.5 text-slate-600 dark:text-slate-300">{{ $ver->reason ?: 'Pembaruan data PIB' }}</td>
                            <td class="py-2.5 px-3.5 font-mono text-[10px] text-slate-500">{{ $ver->payload_sha256 ? substr($ver->payload_sha256, 0, 14) . '...' : '-' }}</td>
                            <td class="py-2.5 px-3.5 text-slate-500 dark:text-slate-400 tabular-nums">{{ $ver->created_at?->format('d/m/Y H:i') ?? '-' }}</td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-5 text-center text-slate-400 dark:text-slate-500">Belum ada riwayat revisi pasca-submit pada versi v{{ $bc20->version_number ?? 1 }}.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>

    <!-- Audit Logs & Troubleshooting API CEISA -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-6 border border-black/[0.06] dark:border-white/[0.08] shadow-xs">
        <h2 class="text-sm font-bold text-slate-900 dark:text-white mb-3 flex items-center gap-2">
            <i data-lucide="scroll-text" class="w-4 h-4 text-[#0284c7]"></i>
            <span>Audit Log Interaksi API CEISA untuk Dokumen Ini</span>
        </h2>
        <div class="overflow-x-auto border border-black/[0.06] dark:border-white/[0.08] rounded-2xl">
            <table class="w-full text-left text-xs">
                <thead class="bg-black/[0.02] dark:bg-white/[0.02] text-slate-500 dark:text-slate-400 font-semibold uppercase text-[10px] tracking-wider border-b border-black/[0.06] dark:border-white/[0.06]">
                    <tr>
                        <th class="py-3 px-3.5">Waktu</th>
                        <th class="py-3 px-3.5">Method & Endpoint</th>
                        <th class="py-3 px-3.5">Status Code</th>
                        <th class="py-3 px-3.5">Durasi</th>
                        <th class="py-3 px-3.5">Status</th>
                        <th class="py-3 px-3.5">Detail Respon &amp; Saran Perbaikan</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                    @forelse($bc20->logs as $log)
                        @php
                            $logDiag = \App\Services\Ceisa\CeisaDocumentService::diagnoseApiError($log->status_code, $log->response_body, $bc20->status);
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-3.5 text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="py-3 px-3.5 font-mono">
                                <span class="font-bold text-[#0284c7]">{{ $log->method }}</span> {{ $log->endpoint }}
                                @if($log->correlation_id)
                                    <div class="text-[10px] text-slate-400 mt-0.5">CID: {{ $log->correlation_id }}</div>
                                @endif
                            </td>
                            <td class="py-3 px-3.5 font-mono font-bold {{ $log->status_code === 200 ? 'text-emerald-600 dark:text-emerald-400' : 'text-rose-600 dark:text-rose-400' }} tabular-nums">
                                {{ $log->status_code }}
                            </td>
                            <td class="py-3 px-3.5 font-mono text-slate-500 dark:text-slate-400 tabular-nums">{{ $log->duration_ms }} ms</td>
                            <td class="py-3 px-3.5">
                                <span class="px-2 py-0.5 rounded-full text-[10px] font-semibold {{ $log->is_success ? 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80' : 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80' }}">
                                    {{ $log->is_success ? 'BERHASIL' : 'GAGAL' }}
                                </span>
                            </td>
                            <td class="py-3 px-3.5 text-[11px] max-w-md">
                                <div class="font-medium text-slate-700 dark:text-slate-200">{{ $logDiag['summary'] }}</div>
                                @if(!$log->is_success)
                                    <div class="text-[10px] text-rose-600 dark:text-rose-400 mt-0.5">{{ $logDiag['recommendation'] }}</div>
                                @endif
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="6" class="py-6 text-center text-slate-400 dark:text-slate-500">Belum ada panggilan API tercatat untuk nomor aju ini.</td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
    </div>
</div>

<!-- Modal Upload Berkas Fisik Pelengkap (Arsip & Syarat DO) -->
<div id="modal-upload-pelengkap-bc20" class="fixed inset-0 z-50 flex items-center justify-center p-4 bg-black/50 backdrop-blur-xs hidden">
    <div class="bg-white dark:bg-[#1C1C1E] rounded-3xl max-w-lg w-full p-6 border border-black/10 dark:border-white/10 shadow-2xl space-y-4">
        <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center gap-2.5">
                <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center">
                    <i data-lucide="upload-cloud" class="w-5 h-5"></i>
                </div>
                <div>
                    <h3 class="font-bold text-sm text-slate-900 dark:text-white">Unggah Berkas Fisik Pelengkap</h3>
                    <p class="text-[11px] text-slate-500">Arsip digital kepabeanan &amp; kelengkapan tebus Delivery Order (DO)</p>
                </div>
            </div>
            <button type="button" 
                    onclick="document.getElementById('modal-upload-pelengkap-bc20')?.classList.add('hidden')"
                    class="p-1 rounded-lg text-slate-400 hover:text-slate-700 dark:hover:text-white cursor-pointer">
                <i data-lucide="x" class="w-5 h-5"></i>
            </button>
        </div>

        <form id="form-upload-pelengkap-bc20" action="{{ route('bc20.upload-document', $bc20->id) }}" method="POST" enctype="multipart/form-data" class="space-y-3.5 text-xs">
            @csrf
            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Dokumen <span class="text-rose-500">*</span></label>
                <select name="kode_dokumen" required class="w-full px-3 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                    <option value="380">380 - Commercial Invoice</option>
                    <option value="217">217 - Packing List</option>
                    <option value="705">705 - Bill of Lading (B/L) / Sea Waybill</option>
                    <option value="861">861 - Certificate of Origin (e-COO / Form E/D/AK)</option>
                    <option value="430">430 - Polis Asuransi Kargo</option>
                    <option value="999">999 - Dokumen Pelengkap / Perijinan Lainnya</option>
                </select>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nomor Dokumen</label>
                    <input type="text" name="nomor_dokumen" placeholder="Contoh: INV-2026-001" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                </div>
                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tanggal Dokumen</label>
                    <input type="date" name="tanggal_dokumen" value="{{ date('Y-m-d') }}" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                </div>
            </div>

            <div>
                <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pilih Berkas (PDF / Gambar) <span class="text-rose-500">*</span></label>
                <input type="file" name="file" required accept=".pdf,.png,.jpg,.jpeg,.webp" class="w-full text-xs text-slate-500 file:mr-3 file:py-2 file:px-4 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-[#0284c7]/10 file:text-[#0284c7] hover:file:bg-[#0284c7]/20 cursor-pointer">
                <span class="text-[10px] text-slate-400 mt-1 block">Format didukung: PDF, PNG, JPG, JPEG (Maks. 10 MB). Berkas akan terintegrasi langsung ke panel preview split-screen.</span>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" 
                        onclick="document.getElementById('modal-upload-pelengkap-bc20')?.classList.add('hidden')"
                        class="px-4 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-100 dark:bg-white/5 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-semibold cursor-pointer">
                    Batal
                </button>
                <button type="submit" 
                        class="px-4 py-2 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white font-semibold inline-flex items-center gap-1.5 shadow-xs cursor-pointer">
                    <i data-lucide="check" class="w-4 h-4"></i>
                    <span>Simpan &amp; Unggah</span>
                </button>
            </div>
        </form>
    </div>
</div>

<script>
document.getElementById('form-upload-pelengkap-bc20')?.addEventListener('submit', async function(e) {
    e.preventDefault();
    const form = this;
    const submitBtn = form.querySelector('button[type="submit"]');
    const origBtnHtml = submitBtn.innerHTML;
    submitBtn.disabled = true;
    submitBtn.innerHTML = '<div class="w-4 h-4 border-2 border-white border-t-transparent rounded-full animate-spin"></div><span>Mengunggah...</span>';

    const formData = new FormData(form);
    try {
        const res = await fetch(form.action, {
            method: 'POST',
            headers: {
                'X-Requested-With': 'XMLHttpRequest',
                'Accept': 'application/json'
            },
            body: formData
        });
        const data = await res.json();
        if (res.ok && data.success) {
            Swal.fire({
                icon: 'success',
                title: 'Berhasil',
                text: data.message || 'Berkas fisik berhasil diunggah dan tersimpan.',
                confirmButtonColor: '#0284c7'
            }).then(() => {
                window.location.reload();
            });
        } else {
            throw new Error(data.message || 'Gagal mengunggah berkas.');
        }
    } catch (err) {
        Swal.fire({
            icon: 'error',
            title: 'Gagal Unggah',
            text: err.message || 'Terjadi kesalahan saat mengunggah berkas.',
            confirmButtonColor: '#0284c7'
        });
    } finally {
        submitBtn.disabled = false;
        submitBtn.innerHTML = origBtnHtml;
    }
});
</script>
@endsection

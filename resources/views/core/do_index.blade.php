@extends('layouts.app')

@section('title', 'Tim DO — Tracing & Delivery Order Pelayaran')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    <x-module-header
        title="Manajemen Delivery Order & Pelayaran"
        subtitle="Email DO editable + CC Finance, edit ETA, upload fleksibel + bundel 1 PDF, Surat Tugas DO & SPJM, serta pengajuan pembayaran (Finance vs Client)."
        badge="Penebusan DO, ETA & Pembayaran"
        badge-tone="amber"
        :breadcrumbs="[
            ['label' => 'Core Bisnis'],
            ['label' => 'Tim DO'],
        ]"
    >
        <x-slot name="actions">
            <x-contextual-email-trigger account-code="do" linked-module="do" linkable-type="App\Models\Shipment" label="Email Center DO" />
            <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                <i data-lucide="arrow-left" class="w-3.5 h-3.5 shrink-0"></i>
                <span>Kembali ke Dokumen</span>
            </a>
        </x-slot>
    </x-module-header>

    <div class="p-4 rounded-[14px] bg-[#FF9500]/12 border border-[#FF9500]/20 text-[13px] text-[#B25E00] dark:text-[#FF9F0A] flex items-start space-x-3 shadow-2xs backdrop-blur-md">
        <i data-lucide="alert-triangle" class="w-5 h-5 text-[#FF9500] shrink-0 mt-0.5"></i>
        <div>
            <strong class="font-bold">Monitoring Free Time &amp; SPJM:</strong> Kontainer wajib ditebus sebelum masa free time habis. Jika proyek berstatus <strong>SPJM / Jalur Merah</strong>, terbitkan Surat Tugas SPJM wajib untuk tim lapangan.
        </div>
    </div>

    <div class="rounded-[16px] bg-white dark:bg-[#1C1C1E] border border-black/5 dark:border-white/10 shadow-sm overflow-hidden flex flex-col">
        <div class="p-4 sm:p-5 border-b border-black/5 dark:border-white/5 flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="font-semibold text-[13px] text-black dark:text-white flex items-center space-x-2">
                <span>Antrian Shipment Tim DO</span>
                <span class="px-2 py-0.5 rounded-full text-[11px] bg-black/[0.05] dark:bg-white/[0.08] text-black/70 dark:text-white/70 font-mono">{{ $shipments->total() }} Data</span>
            </div>
            <form method="GET" action="{{ route('core.do.index') }}" class="flex flex-wrap items-center gap-2 text-[12px]">
                <select name="jenis" onchange="this.form.submit()" class="px-3 py-1.5 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[12px]">
                    <option value="">-- Semua Jenis (PIB &amp; PEB) --</option>
                    <option value="IMPORT" {{ request('jenis') === 'IMPORT' ? 'selected' : '' }}>PIB Impor (BC 2.0)</option>
                    <option value="EXPORT" {{ request('jenis') === 'EXPORT' ? 'selected' : '' }}>PEB Ekspor (BC 3.0)</option>
                </select>
                <select name="vendor_id" onchange="this.form.submit()" class="px-3 py-1.5 rounded-[10px] bg-black/[0.03] dark:bg-white/[0.06] border border-black/10 dark:border-white/10 text-black dark:text-white text-[12px]">
                    <option value="">-- Semua Maskapai Pelayaran --</option>
                    @foreach($vendors as $v)
                        <option value="{{ $v->id }}" {{ request('vendor_id') == $v->id ? 'selected' : '' }}>{{ $v->name }}</option>
                    @endforeach
                </select>
            </form>
        </div>

        <div class="table-responsive overflow-x-auto flex-1">
            <table class="w-full text-left text-[13px]">
                <thead class="text-[11px] font-semibold text-black/50 dark:text-white/50 tracking-normal bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/5 dark:border-white/10">
                    <tr>
                        <th class="py-3 px-4">No. Proyek &amp; B/L</th>
                        <th class="py-3 px-4">Pelayaran &amp; ETA</th>
                        <th class="py-3 px-4">Status DO &amp; SPJM</th>
                        <th class="py-3 px-4">Dokumen &amp; Pembayaran</th>
                        <th class="py-3 px-4 text-right">Aksi Operasional</th>
                    </tr>
                </thead>
                <tbody class="divide-y divide-black/5 dark:divide-white/5">
                    @forelse($shipments as $shp)
                        @php
                            $defaultRecipient = $shp->do_email_recipient ?? $shp->shippingVendor?->pic_email ?? $shp->shippingVendor?->email ?? '';
                            $etaInputVal = $shp->eta_date ? $shp->eta_date->format('Y-m-d\TH:i') : now()->addDays(2)->format('Y-m-d\TH:i');
                            $isSpjm = (bool) $shp->spjm_received || strtoupper((string) $shp->customs_channel) === 'MERAH';
                        @endphp
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="py-3 px-4 font-mono">
                                <div class="flex flex-wrap items-center gap-1.5">
                                    <a href="{{ route('core.document.show', $shp->id) }}" class="font-bold text-[#0284c7] hover:underline">{{ $shp->project_no }}</a>
                                    @if($shp->jenis_layanan === 'EKSPORT_BC30')
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-indigo-50 text-indigo-700 dark:bg-indigo-950/50 dark:text-indigo-300 border border-indigo-200/70 dark:border-indigo-800/50">BC 3.0 PEB</span>
                                    @else
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-semibold bg-sky-50 text-[#0284c7] dark:bg-sky-950/50 dark:text-sky-300 border border-sky-200/70 dark:border-sky-800/50">BC 2.0 PIB</span>
                                    @endif
                                </div>
                                <div class="text-[11px] text-black/55 dark:text-white/55 font-sans mt-0.5">BL: {{ $shp->nomor_bl_awb ?? '-' }}</div>
                                <div class="text-[11px] text-black/45 dark:text-white/45 font-sans">{{ $shp->client?->nama_perusahaan ?? $shp->client?->name ?? '-' }}</div>
                            </td>
                            <td class="py-3 px-4">
                                <div class="font-semibold text-black dark:text-white">{{ $shp->shippingVendor?->name ?? ($shp->nama_kapal ?? 'Pelayaran') }}</div>
                                <div class="text-[11px] text-black/50 dark:text-white/50 font-mono">{{ $defaultRecipient ?: 'Email belum diset' }}</div>
                                <div class="text-[11px] mt-1 flex items-center gap-1.5">
                                    <span class="font-mono text-slate-700 dark:text-slate-300">ETA: {{ $shp->eta_date?->format('d/m/Y H:i') ?? 'TBA' }}</span>
                                    <button type="button"
                                            onclick="openEtaModal('{{ $shp->id }}', '{{ $etaInputVal }}')"
                                            class="text-[11px] font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline cursor-pointer">Edit ETA</button>
                                </div>
                            </td>
                            <td class="py-3 px-4 space-y-1">
                                @if($shp->status_do === 'DO_RELEASED' || $shp->do_is_released)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-[#34C759]/15 text-[#248A3D] dark:text-[#30D158]">
                                        &check; DO RELEASED
                                    </span>
                                    <div class="text-[11px] text-black/45 dark:text-white/45 font-mono">No: {{ $shp->nomor_do ?? $shp->do_number }}</div>
                                @elseif($shp->status_tahap === 'DO_PROCESSING' || $shp->do_email_sent_at)
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-[#FF9500]/15 text-[#B25E00] dark:text-[#FF9F0A]">
                                        DO PROCESSING
                                    </span>
                                @else
                                    <span class="inline-flex items-center px-2.5 py-0.5 rounded-full text-[11px] font-semibold font-mono bg-black/[0.06] dark:bg-white/[0.08] text-black/70 dark:text-white/70">
                                        ANTRIAN DO
                                    </span>
                                @endif
                                @if($isSpjm)
                                    <div>
                                        <span class="inline-flex items-center px-2 py-0.5 rounded text-[11px] font-bold bg-rose-100 text-rose-700 dark:bg-rose-900/40 dark:text-rose-300">
                                            WAJIB SPJM
                                        </span>
                                    </div>
                                @endif
                            </td>
                            <td class="py-3 px-4 text-xs space-y-1">
                                <div class="text-slate-700 dark:text-slate-300 font-mono">
                                    {{ $shp->doDocuments->count() }} Berkas DO
                                    @if($shp->doDocuments->count() > 0)
                                        • <a href="{{ route('core.do.download-all-pdf', $shp->id) }}" class="text-[#0284c7] font-bold hover:underline">Download All (1 PDF)</a>
                                    @endif
                                </div>
                                @foreach($shp->doPaymentRequests->take(2) as $dpr)
                                    <div class="text-[11px] font-mono px-2 py-0.5 rounded bg-slate-100 dark:bg-white/10 inline-block">
                                        {{ $dpr->request_no }} ({{ $dpr->payment_option === 'CLIENT_PAY' ? 'Client' : 'Finance' }}): <strong>{{ $dpr->status }}</strong>
                                    </div>
                                @endforeach
                            </td>
                            <td class="py-3 px-4 text-right whitespace-nowrap">
                                <div class="inline-flex items-center justify-end gap-1.5">
                                    @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                        <button type="button"
                                                onclick="openReleaseModal('{{ $shp->id }}', '{{ $shp->project_no }}')"
                                                class="btn-apple-filled !h-8 !px-3 !text-[11px] cursor-pointer">
                                            <i data-lucide="check-circle" class="w-3.5 h-3.5"></i>
                                            <span>Rilis DO</span>
                                        </button>
                                    @else
                                        <button type="button"
                                                onclick="openDoEmailModal('{{ $shp->id }}', '{{ addslashes($defaultRecipient) }}', '{{ addslashes($shp->nomor_bl_awb ?? '') }}', '{{ $etaInputVal }}')"
                                                class="btn-apple-tinted !h-8 !px-2.5 !text-[11px] cursor-pointer">
                                            <i data-lucide="mail" class="w-3.5 h-3.5"></i>
                                            <span>Email DO</span>
                                        </button>
                                    @endif

                                    <x-action-menu :width="225" title="Opsi Dokumen DO">
                                        @if(!$shp->do_is_released && $shp->status_do !== 'DO_RELEASED')
                                            <button type="button"
                                                    onclick="openDoEmailModal('{{ $shp->id }}', '{{ addslashes($defaultRecipient) }}', '{{ addslashes($shp->nomor_bl_awb ?? '') }}', '{{ $etaInputVal }}')"
                                                    @click="open = false"
                                                    class="action-menu-item text-sky-600 dark:text-sky-400">
                                                <i data-lucide="mail" class="w-3.5 h-3.5 shrink-0"></i>
                                                <span>Email Request DO</span>
                                            </button>
                                        @endif
                                        <button type="button"
                                                onclick="openDoDocsModal('{{ $shp->id }}', '{{ addslashes($shp->project_no) }}')"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="upload" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Upload DO</span>
                                        </button>
                                        <button type="button"
                                                onclick="openDoPaymentModal('{{ $shp->id }}', '{{ addslashes($shp->shippingVendor?->name ?? '') }}')"
                                                @click="open = false"
                                                class="action-menu-item">
                                            <i data-lucide="wallet" class="w-3.5 h-3.5 text-emerald-500 shrink-0"></i>
                                            <span>Bayar DO</span>
                                        </button>

                                        <div class="action-menu-divider"></div>

                                        <a href="{{ route('pdf.do-request', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-text" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Surat DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-do', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item">
                                            <i data-lucide="file-check" class="w-3.5 h-3.5 text-slate-400 shrink-0"></i>
                                            <span>Surat Tugas DO</span>
                                        </a>
                                        <a href="{{ route('pdf.surat-tugas-spjm', $shp->id) }}" target="_blank" rel="noopener noreferrer"
                                           class="action-menu-item {{ $isSpjm ? '!text-rose-600 dark:!text-rose-400 font-semibold' : '' }}">
                                            <i data-lucide="shield-alert" class="w-3.5 h-3.5 shrink-0"></i>
                                            <span>Surat Tugas SPJM</span>
                                        </a>
                                    </x-action-menu>
                                </div>
                            </td>
                        </tr>
                    @empty
                        <tr>
                            <td colspan="5" class="py-12 text-center text-black/40 dark:text-white/40 text-[13px]">
                                <i data-lucide="clipboard-check" class="w-8 h-8 mx-auto mb-2 opacity-50"></i>
                                <p class="font-medium">Belum Ada Antrian Shipment Tim DO</p>
                            </td>
                        </tr>
                    @endforelse
                </tbody>
            </table>
        </div>
        <div class="p-4 border-t border-black/5 dark:border-white/5">{{ $shipments->links() }}</div>
    </div>
</div>

<!-- Modal 1: Release DO -->
<div id="modal-release-do" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Konfirmasi Rilis Delivery Order (DO)</h3>
            <button type="button" onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-release-do" action="" method="POST" enctype="multipart/form-data" class="space-y-4">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Nomor DO Resmi *</label>
                <input type="text" name="do_number" required placeholder="DO-MAE-2026-001" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Masa Berlaku DO *</label>
                <input type="date" name="do_expired_at" required value="{{ now()->addDays(7)->format('Y-m-d') }}" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Unggah Berkas DO Asli</label>
                <input type="file" name="do_file" class="w-full text-[12px]">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-release-do').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan &amp; Rilis DO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 2: Email DO Editable + CC Finance + ETA -->
<div id="modal-do-email" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Kirim Email Permintaan DO Pelayaran</h3>
            <button type="button" onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-email" action="" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Email Penerima (Editable)</label>
                <input type="email" id="do_email_recipient" name="recipient_email" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <label class="flex items-center gap-2 text-xs cursor-pointer">
                <input type="checkbox" name="cc_finance" value="1" checked class="rounded text-[#0284c7]">
                <span>Auto CC Finance ({{ $financeEmail ?? 'Akun Email Finance' }})</span>
            </label>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">No. B/L (Auto-fill / Edit)</label>
                    <input type="text" id="do_email_bl" name="bl_number" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Edit ETA Kapal</label>
                    <input type="datetime-local" id="do_email_eta" name="eta_date" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Catatan Tambahan</label>
                <textarea name="notes" rows="2" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]"></textarea>
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-email').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Kirim Email DO</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 3: Edit ETA -->
<div id="modal-do-eta" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Update ETA Kedatangan (Tim DO)</h3>
            <button type="button" onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-eta" action="" method="POST" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Tanggal &amp; Jam ETA *</label>
                <input type="datetime-local" id="do_only_eta" name="eta_date" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Catatan Perubahan</label>
                <input type="text" name="notes" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-eta').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Simpan ETA</button>
            </div>
        </form>
    </div>
</div>

<!-- Modal 4: Upload Fleksibel Dokumen DO -->
<div id="modal-do-docs" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-2xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Upload Berkas DO Fleksibel (<span id="do_docs_proj"></span>)</h3>
            <button type="button" onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-docs" action="" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Judul / Nama Dokumen Bebas *</label>
                <input type="text" name="title" required placeholder="Contoh: Invoice Pelayaran / Surat Pengantar / EIR" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">File Berkas *</label>
                <input type="file" name="file" required class="w-full text-xs">
            </div>
            <div class="flex justify-between items-center pt-2">
                <a id="do_docs_download_all" href="#" class="text-xs font-bold text-[#0284c7] hover:underline">Download All DO (1 PDF)</a>
                <div class="flex gap-2">
                    <button type="button" onclick="document.getElementById('modal-do-docs').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                    <button type="submit" class="btn-apple-filled !h-9">Unggah</button>
                </div>
            </div>
        </form>
    </div>
</div>

<!-- Modal 5: Pengajuan Pembayaran DO (Opsi 1 Finance vs Opsi 2 Client) -->
<div id="modal-do-payment" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
    <div onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="fixed inset-0 bg-black/60 dark:bg-black/75 backdrop-blur-md"></div>
    <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] overflow-y-auto rounded-t-[28px] sm:rounded-[24px] bg-white dark:bg-[#1C1C1E] border border-black/10 dark:border-white/10 shadow-2xl p-5 sm:p-6 pb-24 sm:pb-6 text-[13px]">
        <div class="flex items-center justify-between pb-3 border-b border-black/5 dark:border-white/5 mb-4">
            <h3 class="text-[16px] font-bold text-black dark:text-white">Pengajuan Pembayaran DO</h3>
            <button type="button" onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="p-1 rounded-[8px] cursor-pointer"><i data-lucide="x" class="w-5 h-5"></i></button>
        </div>
        <form id="form-do-payment" action="" method="POST" enctype="multipart/form-data" class="space-y-3.5">
            @csrf
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Skema Pembayaran DO *</label>
                <select name="payment_option" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                    <option value="FINANCE_PAY">Opsi 1 — Diajukan &amp; Dibayar oleh Finance (Approval Finance)</option>
                    <option value="CLIENT_PAY">Opsi 2 — Dibayar Langsung oleh Client via Portal Link</option>
                </select>
            </div>
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Nominal Tagihan DO (Rp) *</label>
                    <input type="number" step="1" min="1" name="amount_idr" required class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
                <div>
                    <label class="block font-semibold mb-1 text-[12px]">Vendor / Pelayaran</label>
                    <input type="text" id="do_pay_vendor" name="vendor_name" class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
                </div>
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Info Rekening Transfer Pelayaran</label>
                <input type="text" name="bank_account_info" placeholder="Bank Mandiri / BCA No. Rek ..." class="w-full px-3 py-2 rounded-[10px] border border-black/10 dark:border-white/15 bg-white dark:bg-[#2C2C2E]">
            </div>
            <div>
                <label class="block font-semibold mb-1 text-[12px]">Lampiran Tagihan / Nota Pelayaran</label>
                <input type="file" name="invoice_file" class="w-full text-xs">
            </div>
            <div class="flex justify-end gap-2 pt-2">
                <button type="button" onclick="document.getElementById('modal-do-payment').classList.add('hidden')" class="btn-apple-gray !h-9">Batal</button>
                <button type="submit" class="btn-apple-filled !h-9">Kirim Pengajuan DO</button>
            </div>
        </form>
    </div>
</div>

<script>
function openReleaseModal(shipmentId, shipmentNumber) {
    const modal = document.getElementById('modal-release-do');
    document.getElementById('form-release-do').action = `/core/do/${shipmentId}/release-do`;
    modal.classList.remove('hidden');
}
function openDoEmailModal(shipmentId, recipient, blNumber, etaDate) {
    document.getElementById('form-do-email').action = `/core/do/${shipmentId}/send-email`;
    document.getElementById('do_email_recipient').value = recipient || '';
    document.getElementById('do_email_bl').value = blNumber || '';
    document.getElementById('do_email_eta').value = etaDate || '';
    document.getElementById('modal-do-email').classList.remove('hidden');
}
function openEtaModal(shipmentId, etaDate) {
    document.getElementById('form-do-eta').action = `/core/do/${shipmentId}/eta`;
    document.getElementById('do_only_eta').value = etaDate || '';
    document.getElementById('modal-do-eta').classList.remove('hidden');
}
function openDoDocsModal(shipmentId, projectNo) {
    document.getElementById('form-do-docs').action = `/core/do/${shipmentId}/documents`;
    document.getElementById('do_docs_proj').textContent = projectNo;
    document.getElementById('do_docs_download_all').href = `/core/do/${shipmentId}/download-all-pdf`;
    document.getElementById('modal-do-docs').classList.remove('hidden');
}
function openDoPaymentModal(shipmentId, vendorName) {
    document.getElementById('form-do-payment').action = `/core/do/${shipmentId}/payment-request`;
    document.getElementById('do_pay_vendor').value = vendorName || '';
    document.getElementById('modal-do-payment').classList.remove('hidden');
}
</script>
@endsection

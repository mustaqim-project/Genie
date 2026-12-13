@extends('layouts.app')

@section('title', 'AI Customs Assistant')

@section('content')
<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12">

    @php $aiIsReady = !empty($aiAvailability['available']); @endphp
    <x-module-header
        title="Asisten AI Kepabeanan"
        subtitle="Pemindaian Packing List, pencocokan pos tarif HS Code BTKI 2022, audit Lartas, serta penyusunan draft PIB &amp; PEB."
        :badge="$aiIsReady ? 'Gateway AI Siap' : 'Rule Engine Offline'"
        :badge-tone="$aiIsReady ? 'emerald' : 'amber'"
        :breadcrumbs="[
            ['label' => 'Pengaturan', 'url' => route('setting.index')],
            ['label' => 'Asisten AI Kepabeanan'],
        ]"
    >
        <x-slot name="actions">
            <button type="button" onclick="openAiConfigModal()" class="btn-apple-filled cursor-pointer">
                <i data-lucide="sliders-horizontal" class="w-4 h-4 shrink-0"></i>
                <span>Setting API Provider</span>
            </button>
            <x-action-menu label="Lainnya" size="md" :width="210" title="Navigasi AI &amp; MCP">
                <a href="{{ route('settings.mcp') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="cpu" class="w-4 h-4 text-[#0284c7] shrink-0"></i>
                    <span>MCP Hub Schema</span>
                </a>
                <a href="{{ route('core.document.index') }}" role="menuitem" class="action-menu-item">
                    <i data-lucide="folder-kanban" class="w-4 h-4 text-black/55 dark:text-white/55 shrink-0"></i>
                    <span>Proyek Pengapalan</span>
                </a>
            </x-action-menu>
        </x-slot>
    </x-module-header>

    <!-- Active AI Engine Banner & Model Selector Bar -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 sm:p-5 border border-black/[0.06] dark:border-white/[0.08] flex flex-col lg:flex-row lg:items-center justify-between gap-4">
        <div class="space-y-1 min-w-0 flex-1">
            <div class="flex items-center space-x-2 text-black/55 dark:text-white/55 text-[12px] font-medium">
                <i data-lucide="cpu" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0"></i>
                <span>Gateway Endpoint ({{ strtoupper($aiProvider ?? 'OpenAI') }})</span>
            </div>
            <div class="font-mono text-xs {{ $aiIsReady ? 'text-emerald-700 dark:text-emerald-400' : 'text-amber-700 dark:text-amber-400' }} font-semibold flex items-center gap-1.5 truncate">
                <span class="w-2 h-2 rounded-full {{ $aiIsReady ? 'bg-emerald-500' : 'bg-amber-500' }} shrink-0"></span>
                <span class="truncate">{{ $aiEndpoint ?? 'https://api.openai.com/v1' }}</span>
            </div>
            <p class="text-[12px] text-black/55 dark:text-white/55">Pencocokan pos tarif 8-digit BTKI 2022, ekstraksi dokumen, &amp; audit Lartas.</p>
        </div>

        <div class="flex flex-col sm:flex-row sm:items-center gap-2.5 shrink-0">
            <label for="global_ai_model" class="text-xs text-black/60 dark:text-white/60 font-medium shrink-0">Model AI Aktif:</label>
            <select id="global_ai_model" onchange="syncSelectedModel(this.value)" class="w-full sm:w-auto max-w-full sm:max-w-xs min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl bg-black/[0.03] dark:bg-[#2C2C2E] border border-black/10 dark:border-white/15 text-black dark:text-white font-mono text-xs font-semibold focus:outline-none focus:ring-2 focus:ring-[#0284c7] truncate">
                <optgroup label="OpenAI Codex Astra (Rekomendasi Utama)">
                    <option value="cx/gpt-6-astra" {{ ($defaultModel ?? '') === 'cx/gpt-6-astra' ? 'selected' : '' }}>cx/gpt-6-astra (Balanced & Cepat) [REKOMENDASI]</option>
                    <option value="cx/gpt-6-astra-xhigh" {{ ($defaultModel ?? '') === 'cx/gpt-6-astra-xhigh' ? 'selected' : '' }}>cx/gpt-6-astra-xhigh (Ultra High Precision)</option>
                </optgroup>
                <optgroup label="OpenAI Codex Sol (Permesinan & Manufaktur)">
                    <option value="cx/gpt-5.6-sol" {{ ($defaultModel ?? '') === 'cx/gpt-5.6-sol' ? 'selected' : '' }}>cx/gpt-5.6-sol (Stabil Industri)</option>
                    <option value="cx/gpt-5.6-sol-xhigh" {{ ($defaultModel ?? '') === 'cx/gpt-5.6-sol-xhigh' ? 'selected' : '' }}>cx/gpt-5.6-sol-xhigh (High Reasoning)</option>
                </optgroup>
                <optgroup label="OpenAI Codex Terra & Luna (Customs & Logistics)">
                    <option value="cx/gpt-5.6-terra" {{ ($defaultModel ?? '') === 'cx/gpt-5.6-terra' ? 'selected' : '' }}>cx/gpt-5.6-terra (Customs Specialized)</option>
                    <option value="cx/gpt-5.6-luna" {{ ($defaultModel ?? '') === 'cx/gpt-5.6-luna' ? 'selected' : '' }}>cx/gpt-5.6-luna (Ringan & Cepat)</option>
                </optgroup>
                <optgroup label="OpenAI Codex 5.x">
                    <option value="cx/gpt-5.5" {{ ($defaultModel ?? '') === 'cx/gpt-5.5' ? 'selected' : '' }}>cx/gpt-5.5</option>
                    <option value="cx/gpt-5.5-xhigh" {{ ($defaultModel ?? '') === 'cx/gpt-5.5-xhigh' ? 'selected' : '' }}>cx/gpt-5.5-xhigh</option>
                    <option value="cx/gpt-5.4" {{ ($defaultModel ?? '') === 'cx/gpt-5.4' ? 'selected' : '' }}>cx/gpt-5.4</option>
                </optgroup>
                <optgroup label="Google Antigravity Gemini Series">
                    <option value="ag/gemini-3.8-flash-high" {{ ($defaultModel ?? '') === 'ag/gemini-3.8-flash-high' ? 'selected' : '' }}>ag/gemini-3.8-flash-high (Multimodal High)</option>
                    <option value="ag/gemini-3.8-flash-medium" {{ ($defaultModel ?? '') === 'ag/gemini-3.8-flash-medium' ? 'selected' : '' }}>ag/gemini-3.8-flash-medium</option>
                    <option value="ag/gemini-3.8-flash-low" {{ ($defaultModel ?? '') === 'ag/gemini-3.8-flash-low' ? 'selected' : '' }}>ag/gemini-3.8-flash-low (Ultra Fast)</option>
                    <option value="ag/gemini-3.7-flash-high" {{ ($defaultModel ?? '') === 'ag/gemini-3.7-flash-high' ? 'selected' : '' }}>ag/gemini-3.7-flash-high</option>
                </optgroup>
            </select>
        </div>
    </div>

    <!-- Top Grid: Daily Briefing & Human-in-the-Loop Approval Queue -->
    <div class="grid grid-cols-1 lg:grid-cols-3 gap-5">
        <!-- AI Briefing Proaktif -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 lg:col-span-1 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between">
            <div>
                <div class="flex items-center space-x-2 text-[#0284c7] dark:text-[#0A84FF] text-[12px] font-medium mb-1.5">
                    <i data-lucide="sparkles" class="w-4 h-4 shrink-0"></i>
                    <span>Ringkasan Kapabilitas</span>
                </div>
                <h2 class="text-[15px] font-semibold text-slate-900 dark:text-white mb-3">Analisis Kepabeanan &amp; Risiko</h2>
                <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] text-xs text-slate-600 dark:text-slate-300">
                    <div class="py-2.5 first:pt-0">
                        <strong class="text-slate-900 dark:text-white block font-semibold mb-0.5">Integrasi OpenAI &amp; BTKI 2022</strong>
                        AI memindai dokumen Packing List, mengekstrak uraian, kemasan, bobot, FOB, serta mencocokkan pos tarif 8-digit.
                    </div>
                    <div class="py-2.5">
                        <strong class="text-slate-900 dark:text-white block font-semibold mb-0.5">Audit Perizinan Lartas</strong>
                        Mendeteksi dokumen izin wajib (LS Kemendag, SNI Wajib, SDPPI, V-Legal Kayu, Karantina, BPOM).
                    </div>
                    <div class="py-2.5 last:pb-0">
                        <strong class="text-slate-900 dark:text-white block font-semibold mb-0.5">Kontrol Operasional (HITL)</strong>
                        Hasil pencocokan AI dapat ditinjau sebelum diaplikasikan ke formulir draft PIB (BC 2.0) atau PEB (BC 3.0).
                    </div>
                </div>
            </div>
            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>Engine: OpenAI BTKI 2022</span>
                <span class="font-mono text-[#0284c7] dark:text-[#0A84FF]" id="current_model_pill">{{ $defaultModel ?? 'cx/gpt-6-astra' }}</span>
            </div>
        </div>

        <!-- Antrian Usulan Aksi & Approval Manusia -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] lg:col-span-2 flex flex-col justify-between">
            <div>
                <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.08] mb-2">
                    <div>
                        <h2 class="font-semibold text-[15px] text-slate-900 dark:text-white">Antrian Usulan Tindakan AI</h2>
                        <p class="text-[12px] text-slate-500 dark:text-slate-400 mt-0.5">Keputusan final pabean &amp; submit CEISA 4.0 tetap memerlukan konfirmasi staf operasional.</p>
                    </div>
                    <span class="px-2.5 py-0.5 rounded-full text-xs font-semibold tabular-nums {{ ($pendingApprovals ?? 0) > 0 ? 'bg-amber-500/15 text-amber-700 dark:text-amber-300' : 'bg-black/[0.05] dark:bg-white/[0.08] text-slate-600 dark:text-slate-300' }}">
                        {{ $pendingApprovals }} Menunggu
                    </span>
                </div>

                <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08]">
                    <div class="py-3.5 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                <span class="font-semibold text-slate-900 dark:text-white">Pencocokan Packing List dengan Pos Tarif HS Code &amp; PIB BC 2.0</span>
                                <span class="text-[11px] font-mono text-sky-700 dark:text-sky-400">MATCH_PACKING_LIST</span>
                            </div>
                            <p class="text-slate-600 dark:text-slate-300 text-[12px]">Mengekstrak tabel barang, memetakan ke pos tarif 8-digit, dan memvalidasi bobot serta kemasan 3-Way Matching.</p>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">Status: <strong class="font-mono text-emerald-700 dark:text-emerald-400">SIAP</strong></div>
                        </div>
                        <div class="flex items-center shrink-0">
                            <a href="{{ route('core.document.index') }}" class="btn-apple-gray !h-9 !px-3.5 text-xs">
                                Review Proyek
                            </a>
                        </div>
                    </div>

                    <div class="py-3.5 text-xs flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                        <div class="min-w-0">
                            <div class="flex flex-wrap items-center gap-2 mb-1">
                                <span class="font-semibold text-slate-900 dark:text-white">Deteksi Dokumen Tambahan Lartas (Karantina / LS / SNI)</span>
                                <span class="text-[11px] font-mono text-amber-700 dark:text-amber-400">LARTAS_AUDIT</span>
                            </div>
                            <p class="text-slate-600 dark:text-slate-300 text-[12px]">Memeriksa kepatuhan izin instansi terkait sebelum deklarasi dikirimkan ke CEISA 4.0 DJBC.</p>
                        </div>
                        <div class="flex items-center shrink-0">
                            <span class="px-2.5 py-1 rounded-full bg-emerald-500/12 text-emerald-700 dark:text-emerald-300 font-semibold text-[11px]">
                                Real-Time Sync
                            </span>
                        </div>
                    </div>
                </div>
            </div>

            <div class="mt-4 pt-3 border-t border-black/[0.06] dark:border-white/[0.08] text-[11px] text-slate-500 dark:text-slate-400 flex items-center justify-between">
                <span>Kontrol Operasional: Aktif</span>
                <span>Audit Trail Logging: Aktif</span>
            </div>
        </div>
    </div>

    <!-- MAIN SECTION: AI Agent & MCP Server Interactive Workbench -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 text-xs">
        <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 border-b border-black/[0.06] dark:border-white/[0.08] pb-4 mb-5">
            <div>
                <h2 class="text-[15px] font-semibold text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="scan-search" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0" aria-hidden="true"></i>
                    <span>Workbench Packing List &amp; HS Code Matcher</span>
                </h2>
                <p class="text-slate-500 dark:text-slate-400 text-xs mt-0.5">Unggah berkas packing list atau tempel teks komoditas untuk mencocokkan pos tarif BTKI 2022, audit Lartas, dan draf PIB/PEB.</p>
            </div>

            <!-- Tab Buttons -->
            <div class="flex flex-wrap items-center gap-1 p-1 bg-black/[0.04] dark:bg-white/[0.06] rounded-xl">
                <button type="button" onclick="switchWorkbenchTab('scanner')" id="tab-btn-scanner" class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-lg font-semibold text-xs bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white transition-colors cursor-pointer inline-flex items-center gap-1.5">
                    <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>Packing List &amp; HS Matcher</span>
                </button>
                <button type="button" onclick="switchWorkbenchTab('lookup')" id="tab-btn-lookup" class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-lg font-semibold text-xs text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-colors cursor-pointer inline-flex items-center gap-1.5">
                    <i data-lucide="search" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>HS Code &amp; Lartas Lookup</span>
                </button>
                <button type="button" onclick="switchWorkbenchTab('mcp-docs')" id="tab-btn-mcp-docs" class="min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-lg font-semibold text-xs text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-colors cursor-pointer inline-flex items-center gap-1.5">
                    <i data-lucide="sliders-horizontal" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>OpenAI &amp; MCP Config</span>
                </button>
            </div>
        </div>

        <!-- TAB 1: Packing List Scanner -->
        <div id="tab-content-scanner" class="space-y-6">
            <div class="grid grid-cols-1 lg:grid-cols-12 gap-6">

                <!-- Left Column: Input Form -->
                <div class="lg:col-span-5 divide-y divide-black/[0.06] dark:divide-white/[0.08] space-y-4">
                    <!-- 1. Pilihan Model & Arah Pengapalan -->
                    <div class="pb-4 space-y-3">
                        <div class="flex items-center justify-between">
                            <span class="font-semibold text-slate-800 dark:text-white text-xs">1. Pengaturan AI &amp; Alur Pabean</span>
                            <span class="text-[11px] text-[#0284c7] dark:text-[#0A84FF] font-semibold font-mono" id="model_badge_display">{{ $defaultModel ?? 'cx/gpt-6-astra' }}</span>
                        </div>
                        <div class="grid grid-cols-1 sm:grid-cols-2 gap-2.5">
                            <div>
                                <label for="workbench_direction" class="block text-[11px] text-slate-500 dark:text-slate-400 font-medium mb-1">Arah Pengapalan:</label>
                                <select id="workbench_direction" class="w-full min-h-[40px] px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-semibold text-xs">
                                    <option value="IMPORT_BC20" selected>Impor &rarr; PIB (BC 2.0)</option>
                                    <option value="EKSPORT_BC30">Ekspor &rarr; PEB (BC 3.0)</option>
                                </select>
                            </div>
                            <div>
                                <label for="workbench_model_select" class="block text-[11px] text-slate-500 dark:text-slate-400 font-medium mb-1">Pilih Model AI:</label>
                                <select id="workbench_model_select" onchange="syncSelectedModel(this.value)" class="w-full min-h-[40px] px-2.5 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-semibold text-xs">
                                    <option value="cx/gpt-6-astra" selected>cx/gpt-6-astra (Rekomendasi)</option>
                                    <option value="cx/gpt-6-astra-xhigh">cx/gpt-6-astra-xhigh</option>
                                    <option value="cx/gpt-5.6-terra">cx/gpt-5.6-terra (Customs)</option>
                                    <option value="cx/gpt-5.6-sol">cx/gpt-5.6-sol</option>
                                    <option value="cx/gpt-5.6-sol-xhigh">cx/gpt-5.6-sol-xhigh</option>
                                    <option value="cx/gpt-5.6-luna">cx/gpt-5.6-luna</option>
                                    <option value="ag/gemini-3.8-flash-high">ag/gemini-3.8-flash-high</option>
                                    <option value="ag/gemini-3.8-flash-medium">ag/gemini-3.8-flash-medium</option>
                                    <option value="ag/gemini-3.8-flash-low">ag/gemini-3.8-flash-low</option>
                                </select>
                            </div>
                        </div>
                    </div>

                    <!-- 2. Target Shipment Opsional -->
                    <div class="pb-4 space-y-2">
                        <div class="font-semibold text-slate-800 dark:text-white text-xs flex items-center justify-between">
                            <label for="workbench_shipment_id">2. Target Proyek Shipment (Opsional)</label>
                            <span class="text-[11px] text-slate-400 dark:text-slate-500">Sinkronisasi otomatis</span>
                        </div>
                        <select id="workbench_shipment_id" class="w-full min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white font-semibold text-xs">
                            <option value="">-- Mode Simulasi Mandiri (Tanpa Simpan) --</option>
                            @foreach($activeShipments as $s)
                                <option value="{{ $s->id }}">{{ $s->shipment_number ?? $s->project_no }} - {{ $s->client->name ?? 'Klien' }} ({{ $s->jenis_layanan ?? $s->type }})</option>
                            @endforeach
                        </select>
                    </div>

                    <!-- 3. Berkas Upload -->
                    <div class="pb-4 space-y-2">
                        <div class="font-semibold text-slate-800 dark:text-white text-xs flex items-center justify-between">
                            <label for="workbench_file_input">3. Unggah Berkas Dokumen Packing List</label>
                            <span class="text-[11px] text-slate-400 dark:text-slate-500">PDF, Excel, CSV, Gambar, TXT</span>
                        </div>
                        <input type="file" id="workbench_file_input" accept=".pdf,.xlsx,.xls,.csv,.txt,.jpg,.jpeg,.png"
                               class="w-full text-xs text-slate-600 dark:text-slate-300 file:mr-3 file:py-2 file:px-3 file:rounded-xl file:border-0 file:text-xs file:font-semibold file:bg-slate-900 dark:file:bg-white file:text-white dark:file:text-slate-900 hover:file:opacity-90 cursor-pointer">
                    </div>

                    <!-- 4. Teks Mentah / Paste -->
                    <div class="pb-2 space-y-2">
                        <div class="flex items-center justify-between">
                            <label for="workbench_raw_text" class="font-semibold text-slate-800 dark:text-white text-xs">4. Atau Tempel Teks Dokumen / Packing List:</label>
                            <div class="flex items-center gap-2">
                                <button type="button" onclick="loadSampleImport()" class="text-[11px] text-[#0284c7] dark:text-[#0A84FF] hover:underline font-semibold cursor-pointer">
                                    Contoh Impor
                                </button>
                                <span class="text-slate-300 dark:text-slate-600">|</span>
                                <button type="button" onclick="loadSampleExport()" class="text-[11px] text-emerald-600 dark:text-emerald-400 hover:underline font-semibold cursor-pointer">
                                    Contoh Ekspor
                                </button>
                            </div>
                        </div>
                        <textarea id="workbench_raw_text" rows="6" placeholder="Tempelkan baris packing list, invoice, atau uraian komoditas di sini"
                                  class="w-full px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 font-mono text-[12px] bg-slate-50 dark:bg-[#2C2C2E] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]"></textarea>
                    </div>

                    <!-- Tombol Eksekusi -->
                    <div class="pt-4 border-t-0 flex">
                        <button type="button" onclick="executeWorkbenchScan()" id="btn-run-scan"
                                class="btn-apple-filled w-full sm:w-auto !h-11 !px-6 text-xs">
                            <i data-lucide="sparkles" class="w-4 h-4 shrink-0"></i>
                            <span>Jalankan Pencocokan HS Code AI</span>
                        </button>
                    </div>
                </div>

                <!-- Right Column: Visual Result Inspector -->
                <div class="lg:col-span-7 flex flex-col justify-between">
                    <div id="workbench_result_container" class="space-y-4">
                        <!-- Placeholder State -->
                        <div id="workbench_empty_state" class="p-10 text-center border border-dashed border-black/15 dark:border-white/15 rounded-2xl text-slate-500 dark:text-slate-400 space-y-3 bg-black/[0.015] dark:bg-white/[0.02]">
                            <div class="w-12 h-12 mx-auto rounded-2xl bg-black/[0.04] dark:bg-white/10 text-slate-500 dark:text-slate-300 flex items-center justify-center">
                                <i data-lucide="package" class="w-6 h-6" aria-hidden="true"></i>
                            </div>
                            <div class="font-semibold text-slate-800 dark:text-slate-200 text-sm">Hasil Pencocokan AI Packing List &amp; HS Code Akan Tampil di Sini</div>
                            <p class="text-[12px] text-slate-500 dark:text-slate-400 max-w-md mx-auto">
                                Unggah berkas dokumen packing list atau klik <button type="button" class="font-semibold text-[#0284c7] dark:text-[#0A84FF] hover:underline cursor-pointer" onclick="loadSampleImport()">Contoh Impor</button> di sebelah kiri, lalu klik <span class="font-semibold text-slate-800 dark:text-slate-200">Jalankan Pencocokan HS Code AI</span>.
                            </p>
                        </div>

                        <!-- Result Card (Initially Hidden) -->
                        <div id="workbench_result_card" class="hidden space-y-4">

                            <!-- Header Result & Recommendation -->
                            <div class="p-4 rounded-2xl border border-black/[0.08] dark:border-white/[0.1] flex flex-col sm:flex-row sm:items-center justify-between gap-3" id="result_banner_box">
                                <div class="flex items-center space-x-3">
                                    <span class="px-2.5 py-1.5 rounded-xl bg-white dark:bg-black/30 border border-black/10 dark:border-white/10 font-mono text-xs font-semibold tracking-tight text-slate-800 dark:text-white shrink-0" id="result_icon">PIB</span>
                                    <div>
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="font-semibold text-slate-900 dark:text-white text-sm" id="result_decl_title">
                                                Rekomendasi Dokumen: PIB (BC 2.0 IMPOR)
                                            </span>
                                            <span class="px-2 py-0.5 rounded text-[11px] font-bold font-mono" id="result_badge_direction">
                                                IMPORT_BC20
                                            </span>
                                        </div>
                                        <p class="text-slate-600 dark:text-slate-300 text-[11px] mt-0.5" id="result_desc">
                                            Sistem mendeteksi arah pengapalan &amp; pos tarif komoditas secara otomatis.
                                        </p>
                                    </div>
                                </div>
                                <div id="result_apply_action" class="shrink-0 flex items-center gap-2"></div>
                            </div>

                            <!-- Unified Metric Strip -->
                            <div class="rounded-2xl bg-slate-50/70 dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08]">
                                <div class="p-3 text-center">
                                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Total Barang</div>
                                    <div class="font-mono font-semibold tabular-nums text-slate-900 dark:text-white text-sm mt-0.5" id="metric_total_items">0 Item</div>
                                </div>
                                <div class="p-3 text-center">
                                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Total Kemasan</div>
                                    <div class="font-mono font-semibold tabular-nums text-slate-900 dark:text-white text-sm mt-0.5" id="metric_total_pkg">0 Pkg</div>
                                </div>
                                <div class="p-3 text-center">
                                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Bruto / Netto</div>
                                    <div class="font-mono font-semibold tabular-nums text-slate-900 dark:text-white text-xs mt-1" id="metric_weights">0 / 0 Kg</div>
                                </div>
                                <div class="p-3 text-center">
                                    <div class="text-[11px] font-medium text-slate-500 dark:text-slate-400">Total Nilai FOB</div>
                                    <div class="font-mono font-semibold tabular-nums text-slate-900 dark:text-white text-sm mt-0.5" id="metric_total_fob">USD 0.00</div>
                                </div>
                            </div>

                            <!-- Lartas Alert if any -->
                            <div id="result_lartas_alert" class="p-3.5 rounded-2xl bg-amber-50 dark:bg-amber-950/30 border border-amber-300 dark:border-amber-700/60 text-amber-900 dark:text-amber-200 text-xs hidden flex items-start space-x-2.5">
                                <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 dark:text-amber-400 shrink-0 mt-0.5" aria-hidden="true"></i>
                                <div>
                                    <strong class="font-bold">Perhatian Kepatuhan Dokumen Tambahan (Lartas):</strong>
                                    <div id="result_lartas_text" class="text-[11px] mt-0.5">Ditemukan barang yang wajib menyertakan perizinan resmi Bea Cukai.</div>
                                </div>
                            </div>

                            <!-- Table of Detected Goods -->
                            <div class="border border-black/[0.06] dark:border-white/[0.08] rounded-2xl overflow-hidden">
                                <div class="bg-black/[0.02] dark:bg-white/[0.03] px-4 py-2.5 font-semibold text-slate-800 dark:text-white text-xs flex justify-between items-center border-b border-black/[0.06] dark:border-white/[0.08]">
                                    <div class="flex items-center space-x-2">
                                        <span>Rincian Barang &amp; HS Code BTKI 2022</span>
                                        <span class="font-mono text-[#0284c7] dark:text-[#0A84FF] text-[11px]" id="result_model_tag">OpenAI cx/gpt-6-astra</span>
                                    </div>
                                    <span class="font-mono tabular-nums text-slate-500 dark:text-slate-400 text-[11px]" id="result_items_count">0 Items</span>
                                </div>
                                <div class="table-responsive overflow-x-auto max-h-80 overflow-y-auto">
                                    <table class="w-full text-left text-xs">
                                        <thead class="bg-black/[0.02] dark:bg-white/[0.03] text-black/55 dark:text-white/55 font-semibold border-b border-black/[0.06] dark:border-white/[0.08] text-[11px]">
                                            <tr>
                                                <th class="py-2.5 px-3">No</th>
                                                <th class="py-2.5 px-3">Pos Tarif (HS)</th>
                                                <th class="py-2.5 px-3">Uraian Komoditas</th>
                                                <th class="py-2.5 px-3 text-right">Kemasan</th>
                                                <th class="py-2.5 px-3 text-right">Bruto (Kg)</th>
                                                <th class="py-2.5 px-3 text-right">Nilai FOB</th>
                                                <th class="py-2.5 px-3 text-center">Tarif Pabean</th>
                                                <th class="py-2.5 px-3 text-center">Lartas</th>
                                            </tr>
                                        </thead>
                                        <tbody id="result_items_tbody" class="divide-y divide-black/[0.05] dark:divide-white/[0.06]">
                                        </tbody>
                                    </table>
                                </div>
                            </div>

                            <!-- Direct Create Declaration Action Bar -->
                            <div class="p-3 bg-black/[0.02] dark:bg-white/[0.03] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
                                <div class="text-[11px] text-slate-600 dark:text-slate-300">
                                    <span>Gunakan hasil pencocokan AI ini untuk langsung mengisi formulir pabean:</span>
                                </div>
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('bc20.create') }}" id="btn_apply_bc20" class="btn-apple-filled !h-9 !px-3.5 !text-xs">
                                        <i data-lucide="file-text" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                                        <span>Buka Formulir PIB (BC 2.0)</span>
                                    </a>
                                    <a href="{{ route('bc30.create') }}" id="btn_apply_bc30" class="btn-apple-gray !h-9 !px-3.5 !text-xs">
                                        <i data-lucide="file-text" class="w-3.5 h-3.5 text-amber-600 shrink-0" aria-hidden="true"></i>
                                        <span>Buka Formulir PEB (BC 3.0)</span>
                                    </a>
                                </div>
                            </div>

                            <!-- Raw JSON Toggle -->
                            <div class="pt-1">
                                <details class="group bg-slate-900 dark:bg-black/60 text-white rounded-2xl overflow-hidden border border-black/10 dark:border-white/10">
                                    <summary class="px-4 py-2.5 text-xs font-mono font-semibold cursor-pointer hover:bg-slate-800 flex items-center justify-between">
                                        <span class="text-sky-300">Respon Mentah AI &amp; Data JSON Terstruktur</span>
                                        <span class="text-[11px] text-slate-400 group-open:rotate-180 transition-transform">&#9660;</span>
                                    </summary>
                                    <pre id="result_raw_json" class="p-4 text-[11px] font-mono text-emerald-300 overflow-x-auto bg-black/40 max-h-56"></pre>
                                </details>
                            </div>

                        </div>
                    </div>
                </div>

            </div>
        </div>

        <!-- TAB 2: HS Code & Lartas Lookup -->
        <div id="tab-content-lookup" class="hidden space-y-6">
            <div class="max-w-3xl bg-black/[0.02] dark:bg-white/[0.03] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-4">
                <div>
                    <label for="lookup_query_input" class="block font-semibold text-slate-800 dark:text-white mb-1">Cari Pos Tarif HS Code 8-Digit atau Ketikkan Uraian Komoditas:</label>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mb-2.5">Masukkan nama barang, spesifikasi teknis, atau kode HS untuk mencocokkan pos tarif BTKI 2022 beserta tarif BM, PPN, PPh, BK dan izin Lartas.</p>
                    <div class="flex flex-col sm:flex-row gap-2">
                        <input type="text" id="lookup_query_input" placeholder="Misal: Sepatu Olahraga Sneakers, Kopi Arabika, 8504.40.90, Mesin Jahit Industri"
                               class="w-full min-h-[44px] sm:min-h-[40px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/15 font-mono text-xs bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white focus:outline-none focus:ring-2 focus:ring-[#0284c7]">
                        <button type="button" onclick="executeHsLookup()" id="btn-lookup-hs" class="btn-apple-filled !h-11 sm:!h-10 !px-5 !text-xs shrink-0">
                            <i data-lucide="search" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                            <span>Cari via AI</span>
                        </button>
                    </div>
                </div>

                <div id="lookup_result_box" class="hidden bg-white dark:bg-[#1C1C1E] p-5 rounded-2xl border border-black/[0.06] dark:border-white/[0.08] space-y-3.5">
                    <div class="flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] pb-2.5">
                        <div class="flex items-center space-x-2">
                            <span class="font-mono font-semibold text-[#0284c7] dark:text-[#0A84FF] text-base" id="lookup_res_code">8504.40.90</span>
                            <span class="px-2 py-0.5 rounded text-[11px] font-bold font-mono bg-sky-500/12 text-sky-700 dark:text-sky-300" id="lookup_res_clean">85044090</span>
                        </div>
                        <span id="lookup_res_lartas_badge" class="px-2.5 py-0.5 rounded-full text-[11px] font-bold">LARTAS</span>
                    </div>

                    <div>
                        <strong class="block text-slate-900 dark:text-white font-semibold text-sm" id="lookup_res_desc">Deskripsi</strong>
                        <div class="text-[11px] text-slate-600 dark:text-slate-300 mt-1.5 font-mono bg-black/[0.025] dark:bg-white/[0.04] p-2.5 rounded-xl border border-black/[0.06] dark:border-white/[0.06]" id="lookup_res_legal">Dasar Hukum</div>
                    </div>

                    <div class="grid grid-cols-2 sm:grid-cols-4 divide-y sm:divide-y-0 sm:divide-x divide-black/[0.06] dark:divide-white/[0.08] bg-black/[0.02] dark:bg-white/[0.03] rounded-xl text-center font-mono text-xs border border-black/[0.06] dark:border-white/[0.08]">
                        <div class="p-2.5">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium font-sans">Bea Masuk (BM)</span>
                            <strong class="text-slate-900 dark:text-white tabular-nums" id="lookup_res_bm">5%</strong>
                        </div>
                        <div class="p-2.5">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium font-sans">PPN</span>
                            <strong class="text-slate-900 dark:text-white tabular-nums" id="lookup_res_ppn">11%</strong>
                        </div>
                        <div class="p-2.5">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium font-sans">PPh 22</span>
                            <strong class="text-slate-900 dark:text-white tabular-nums" id="lookup_res_pph">2.5%</strong>
                        </div>
                        <div class="p-2.5">
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 block font-medium font-sans">Bea Keluar (BK)</span>
                            <strong class="text-slate-900 dark:text-white tabular-nums" id="lookup_res_bk">0%</strong>
                        </div>
                    </div>

                    <div id="lookup_res_docs_container" class="space-y-1.5 pt-1">
                        <span class="text-[11px] font-semibold text-slate-500 dark:text-slate-400">Ketentuan Perizinan / Dokumen Lartas Wajib:</span>
                        <div id="lookup_res_docs_list" class="space-y-1.5 text-[11px]"></div>
                    </div>
                </div>
            </div>
        </div>

        <!-- TAB 3: MCP & OpenAI Config -->
        <div id="tab-content-mcp-docs" class="hidden space-y-6">
            <div class="grid grid-cols-1 md:grid-cols-2 gap-6 text-xs">
                <div class="p-5 rounded-2xl bg-slate-900 text-white space-y-3.5 border border-black/10 dark:border-white/10">
                    <div class="font-semibold text-sm text-sky-300 flex items-center gap-2">
                        <i data-lucide="bot" class="w-4 h-4 text-sky-300 shrink-0" aria-hidden="true"></i>
                        <span>Konfigurasi OpenAI Gateway &amp; Model</span>
                    </div>
                    <p class="text-[11px] text-slate-300">Gateway OpenAI-compatible ini mendukung 13 varian model untuk ekstraksi dan klasifikasi kepabeanan:</p>
                    <div class="p-3 rounded-xl bg-black/50 font-mono text-[11px] space-y-1.5 text-slate-200 border border-white/10">
                        <div><strong class="text-sky-300">Endpoint:</strong> <span class="text-emerald-300">{{ $aiEndpoint ?: config('ai.endpoint', 'https://api.openai.com/v1') }}</span></div>
                        <div><strong class="text-sky-300">Auth:</strong> {{ !empty($aiApiKeyMasked) ? 'Bearer ' . $aiApiKeyMasked . ' (Active)' : 'Belum dikonfigurasi' }}</div>
                        <div><strong class="text-sky-300">Default Model:</strong> {{ $defaultModel ?? config('ai.default_model', 'cx/gpt-6-astra') }}</div>
                    </div>
                    <div class="pt-2">
                        <span class="text-[11px] font-semibold text-slate-400">Daftar Model Tersedia:</span>
                        <div class="grid grid-cols-2 gap-1.5 mt-2 font-mono text-[11px]">
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-6-astra-xhigh</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-6-astra</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-5.6-sol-xhigh</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-5.6-sol</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-5.6-terra</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-sky-300">cx/gpt-5.6-luna</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-amber-300">cx/gpt-5.5-xhigh</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-amber-300">cx/gpt-5.5</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-amber-300">cx/gpt-5.4</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-emerald-300">ag/gemini-3.8-flash-high</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-emerald-300">ag/gemini-3.8-flash-med</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-emerald-300">ag/gemini-3.8-flash-low</div>
                            <div class="p-1.5 rounded bg-white/5 border border-white/5 text-emerald-300">ag/gemini-3.7-flash-high</div>
                        </div>
                    </div>
                </div>

                <div class="p-5 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.08] space-y-3">
                    <div class="font-semibold text-sm text-slate-800 dark:text-white flex items-center gap-2">
                        <i data-lucide="globe" class="w-4 h-4 text-[#0284c7] dark:text-[#0A84FF] shrink-0" aria-hidden="true"></i>
                        <span>Endpoint Internal Web &amp; API</span>
                    </div>
                    <div class="divide-y divide-black/[0.06] dark:divide-white/[0.08] font-mono text-[11px]">
                        <div class="py-2.5 first:pt-0">
                            <span class="font-bold text-emerald-700 dark:text-emerald-400">POST</span> <span class="text-slate-800 dark:text-slate-200">/ai/match-packing-list</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5">Mencocokkan file/teks Packing List dengan pos tarif BTKI 2022 via OpenAI Engine.</div>
                        </div>
                        <div class="py-2.5">
                            <span class="font-bold text-emerald-700 dark:text-emerald-400">POST</span> <span class="text-slate-800 dark:text-slate-200">/ai/classify-hs</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5">Klasifikasi komoditas tunggal ke pos tarif 8-digit.</div>
                        </div>
                        <div class="py-2.5">
                            <span class="font-bold text-sky-700 dark:text-sky-400">POST</span> <span class="text-slate-800 dark:text-slate-200">/core/document/parse-documents</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5">Ekstraksi berkas pabean di form pembuatan PIB BC 2.0 &amp; PEB BC 3.0.</div>
                        </div>
                        <div class="py-2.5 last:pb-0">
                            <span class="font-bold text-slate-700 dark:text-slate-300">POST</span> <span class="text-slate-800 dark:text-slate-200">/api/mcp/parse-packing-list</span>
                            <div class="text-[11px] text-slate-500 dark:text-slate-400 font-sans mt-0.5">Endpoint MCP Protocol resmi untuk integrasi eksternal.</div>
                        </div>
                    </div>
                </div>
            </div>
        </div>

    </div>

</div>

<script>
    function syncSelectedModel(model) {
        document.getElementById('global_ai_model').value = model;
        const sel = document.getElementById('workbench_model_select');
        if (sel) sel.value = model;
        const pill = document.getElementById('current_model_pill');
        if (pill) pill.textContent = model;
        const badge = document.getElementById('model_badge_display');
        if (badge) badge.textContent = model;
    }

    function switchWorkbenchTab(tab) {
        const tabs = ['scanner', 'lookup', 'mcp-docs'];
        tabs.forEach(t => {
            const btn = document.getElementById(`tab-btn-${t}`);
            const content = document.getElementById(`tab-content-${t}`);
            if (t === tab) {
                btn.className = 'min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-lg font-semibold text-xs bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white transition-colors cursor-pointer inline-flex items-center gap-1.5';
                content.classList.remove('hidden');
            } else {
                btn.className = 'min-h-[44px] sm:min-h-[34px] px-3.5 py-1.5 rounded-lg font-semibold text-xs text-slate-600 dark:text-slate-300 hover:text-slate-900 dark:hover:text-white transition-colors cursor-pointer inline-flex items-center gap-1.5';
                content.classList.add('hidden');
            }
        });
    }

    function loadSampleImport() {
        document.getElementById('workbench_direction').value = 'IMPORT_BC20';
        document.getElementById('workbench_raw_text').value = `PACKING LIST & COMMERCIAL INVOICE
INVOICE NO: INV/2026/SH-JKT/0912
DATE: 2026-10-15
SHIPPER: SHANGHAI TEXTILE & MACHINERY CO., LTD
CONSIGNEE: PT AGUNG MAJU MANDIRI, JAKARTA, INDONESIA
PORT OF LOADING: SHANGHAI, CHINA (CNSHA)
PORT OF DISCHARGE: TANJUNG PRIOK, JAKARTA (IDTPP)

ITEMS:
1. HIGH SPEED INDUSTRIAL SEWING MACHINE MODEL DDL-8700 | 20 CTN | GW: 1,400 KGS | NW: 1,200 KGS | TOTAL FOB USD 8,000.00
2. SEWING MACHINE SPARE PARTS: NEEDLES, BOBBINS, ROTARY HOOKS | 5 BOX | GW: 150 KGS | NW: 130 KGS | TOTAL FOB USD 1,500.00
3. 100% COMBED COTTON WOVEN FABRIC DYED WIDTH 58 INCH | 40 ROLLS | GW: 2,200 KGS | NW: 2,100 KGS | TOTAL FOB USD 14,000.00
4. SOLAR INVERTER GRID TIE 5KW WITH MPPT CONTROLLER | 10 CTN | GW: 250 KGS | NW: 220 KGS | TOTAL FOB USD 4,500.00`;
    }

    function loadSampleExport() {
        document.getElementById('workbench_direction').value = 'EKSPORT_BC30';
        document.getElementById('workbench_raw_text').value = `EXPORT PACKING LIST & COMMERCIAL INVOICE
INVOICE NO: EXP/2026/JKT-ROT/0451
EXPORTER: PT AGUNG AGRO NUSANTARA (JAKARTA, INDONESIA)
BUYER: ROTTERDAM COMMODITIES B.V. (NETHERLANDS)
PORT OF LOADING: TANJUNG PERAK, SURABAYA (IDSUB)
PORT OF DISCHARGE: ROTTERDAM (NLRTM)

ITEMS:
1. INDONESIAN ARABICA SPECIALTY GREEN COFFEE BEANS GRADE 1 | 300 JUTE BAGS | GW: 18,300 KGS | NW: 18,000 KGS | FOB USD 54,000.00
2. ORGANIC PALM SUGAR GRANULATED PREMIUM | 100 CTN | GW: 2,500 KGS | NW: 2,400 KGS | FOB USD 7,200.00
3. NATURAL TEAK WOOD INDOOR FURNITURE DINING TABLE SET | 25 CRATES | GW: 3,200 KGS | NW: 2,900 KGS | FOB USD 18,500.00`;
    }

    async function executeWorkbenchScan() {
        const rawText = document.getElementById('workbench_raw_text').value;
        const fileInput = document.getElementById('workbench_file_input');
        const shipmentId = document.getElementById('workbench_shipment_id').value;
        const direction = document.getElementById('workbench_direction').value;
        const model = document.getElementById('global_ai_model').value;
        const btn = document.getElementById('btn-run-scan');

        if (!rawText && fileInput.files.length === 0) {
            Swal.fire({
                icon: 'warning',
                title: 'Perhatian',
                text: 'Silakan pilih berkas dokumen Packing List atau tempelkan teks baris barang terlebih dahulu.',
                confirmButtonColor: '#0284c7'
            });
            return;
        }

        const originalBtnText = btn.innerHTML;
        btn.innerHTML = `<span class="inline-flex items-center gap-2"><svg class="animate-spin h-4 w-4 text-sky-400" fill="none" viewBox="0 0 24 24"><circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle><path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v8H4z"></path></svg> Memindai & Mencocokkan via OpenAI (${model})...</span>`;
        btn.disabled = true;

        const formData = new FormData();
        if (fileInput.files.length > 0) {
            formData.append('file', fileInput.files[0]);
        }
        if (rawText) {
            formData.append('raw_text', rawText);
        }
        formData.append('direction', direction);
        formData.append('model', model);
        if (shipmentId) {
            formData.append('shipment_id', shipmentId);
        }

        try {
            const res = await fetch('{{ route('ai.match-packing-list') }}', {
                method: 'POST',
                headers: {
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: formData,
            });

            const data = await res.json();

            if (!res.ok || data.success === false) {
                throw new Error(data.error || data.message || 'Gagal memproses dokumen.');
            }

            document.getElementById('workbench_empty_state').classList.add('hidden');
            document.getElementById('workbench_result_card').classList.remove('hidden');

            // Render Banner Recommendation
            const banner = document.getElementById('result_banner_box');
            const icon = document.getElementById('result_icon');
            const title = document.getElementById('result_decl_title');
            const badge = document.getElementById('result_badge_direction');
            const desc = document.getElementById('result_desc');

            const isExport = (data.recommendation === 'PEB' || data.direction === 'EKSPORT_BC30' || data.detected_type === 'EXPORT');
            
            if (isExport) {
                banner.className = 'p-4 rounded-2xl border bg-amber-50/80 dark:bg-amber-950/20 border-amber-300 dark:border-amber-700/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3';
                icon.textContent = 'PEB';
                title.textContent = 'Rekomendasi Dokumen: Pemberitahuan Ekspor Barang (PEB BC 3.0)';
                badge.className = 'px-2 py-0.5 rounded text-[11px] font-bold font-mono bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-700/60';
                badge.textContent = 'EKSPORT_BC30';
                desc.textContent = data.analysis_summary || 'Terdeteksi pengapalan Ekspor dari pelabuhan muat Indonesia.';
            } else {
                banner.className = 'p-4 rounded-2xl border bg-sky-50/80 dark:bg-sky-950/20 border-sky-300 dark:border-sky-700/60 flex flex-col sm:flex-row sm:items-center justify-between gap-3';
                icon.textContent = 'PIB';
                title.textContent = 'Rekomendasi Dokumen: Pemberitahuan Impor Barang (PIB BC 2.0)';
                badge.className = 'px-2 py-0.5 rounded text-[11px] font-bold font-mono bg-sky-100 dark:bg-sky-950/60 text-sky-800 dark:text-sky-300 border border-sky-300 dark:border-sky-700/60';
                badge.textContent = 'IMPORT_BC20';
                desc.textContent = data.analysis_summary || 'Terdeteksi pengapalan Impor dengan tujuan pelabuhan bongkar Indonesia.';
            }

            // Sync or Open Shipment Action
            const actionContainer = document.getElementById('result_apply_action');
            if (shipmentId) {
                actionContainer.innerHTML = `<a href="/core/document/${shipmentId}" class="px-3.5 py-1.5 rounded-xl bg-slate-900 hover:bg-slate-800 text-white font-bold text-xs transition-colors shrink-0 shadow-xs">
                    Buka Proyek Shipment &rarr;
                </a>`;
            } else {
                const targetUrl = direction === 'export' ? '{{ route('bc30.create') }}' : '{{ route('bc20.create') }}';
                const label = direction === 'export' ? 'Buat Draft PEB (BC 3.0)' : 'Buat Draft PIB (BC 2.0)';
                actionContainer.innerHTML = `
                    <a href="${targetUrl}" class="btn-apple-filled !h-9 !px-3.5 !text-xs shrink-0">
                        <svg class="w-3.5 h-3.5 shrink-0" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" d="M12 3l1.912 5.813a2 2 0 001.275 1.275L21 12l-5.813 1.912a2 2 0 00-1.275 1.275L12 21l-1.912-5.813a2 2 0 00-1.275-1.275L3 12l5.813-1.912a2 2 0 001.275-1.275L12 3z"/></svg>
                        <span>${label} &rarr;</span>
                    </a>
                `;
            }

            // Summary Metrics
            const totals = data.totals || {};
            const items = data.items || [];
            document.getElementById('metric_total_items').textContent = `${items.length} Item`;
            document.getElementById('metric_total_pkg').textContent = `${totals.total_kemasan || 0} Pkg`;
            document.getElementById('metric_weights').textContent = `${Number(totals.total_bruto || 0).toLocaleString('id-ID')} / ${Number(totals.total_netto || 0).toLocaleString('id-ID')} Kg`;
            document.getElementById('metric_total_fob').textContent = `${totals.currency || 'USD'} ${Number(totals.total_fob || 0).toLocaleString('id-ID', {minimumFractionDigits: 2, maximumFractionDigits: 2})}`;

            // Model Tag in Table Header
            document.getElementById('result_model_tag').textContent = `AI: ${data.model_used || model}`;
            document.getElementById('result_items_count').textContent = `${items.length} Barang`;

            // Lartas Alert
            const esc = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
            const lartasAlert = document.getElementById('result_lartas_alert');
            const lartasText = document.getElementById('result_lartas_text');
            const reqDocs = data.required_customs_documents || [];
            if (data.has_lartas || reqDocs.length > 0) {
                lartasAlert.classList.remove('hidden');
                lartasText.innerHTML = `Terdeteksi <strong>${Number(reqDocs.length)} dokumen perizinan / Lartas</strong> yang wajib dipenuhi sebelum submit ke CEISA 4.0: ` + 
                    reqDocs.map(d => `<span class="font-mono font-bold">[${esc(d.kode_dokumen)}] ${esc(d.nama_dokumen)}</span> (${esc(d.instansi)})`).join(', ');
            } else {
                lartasAlert.classList.add('hidden');
            }

            // Populate Table
            const tbody = document.getElementById('result_items_tbody');
            tbody.innerHTML = '';

            items.forEach((it, i) => {
                const tr = document.createElement('tr');
                tr.className = 'hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors';
                const hasLartas = !!it.has_lartas;
                const safeHs = esc(it.kode_hs || '');
                tr.innerHTML = `
                    <td class="py-2.5 px-3 font-mono text-slate-500 dark:text-slate-400 font-semibold">${esc(it.nomor_urut || (i + 1))}</td>
                    <td class="py-2.5 px-3">
                        <div class="flex items-center space-x-1.5">
                            <span class="font-mono font-bold text-[#0284c7] dark:text-[#0A84FF] text-xs">${safeHs}</span>
                            <button type="button" data-copy-hs="${safeHs}" title="Salin Pos Tarif" aria-label="Salin Pos Tarif" class="btn-copy-hs text-slate-400 hover:text-slate-700 dark:hover:text-slate-200 cursor-pointer p-1">
                                <svg class="w-3.5 h-3.5" fill="none" stroke="currentColor" stroke-width="2" viewBox="0 0 24 24" aria-hidden="true"><rect width="14" height="14" x="8" y="8" rx="2" ry="2"/><path d="M4 16c-1.1 0-2-.9-2-2V4c0-1.1.9-2 2-2h10c1.1 0 2 .9 2 2"/></svg>
                            </button>
                        </div>
                        <div class="text-[11px] text-slate-400 font-mono">Conf: ${(Number(it.hs_confidence_score || 0) * 100).toFixed(0)}%</div>
                    </td>
                    <td class="py-2.5 px-3 max-w-xs">
                        <div class="font-semibold text-slate-900 dark:text-white leading-tight">${esc(it.uraian_barang)}</div>
                        <div class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 line-clamp-2">${esc(it.hs_legal_basis || it.hs_reasoning || '-')}</div>
                    </td>
                    <td class="py-2.5 px-3 text-right font-mono tabular-nums font-semibold text-slate-800 dark:text-slate-200">${esc(it.jumlah_kemasan)} ${esc(it.jenis_kemasan)}</td>
                    <td class="py-2.5 px-3 text-right font-mono tabular-nums text-slate-700 dark:text-slate-300">${Number(it.berat_bruto || 0).toLocaleString('id-ID')}</td>
                    <td class="py-2.5 px-3 text-right font-mono tabular-nums font-semibold text-slate-900 dark:text-white">${esc(it.kode_valuta || 'USD')} ${Number(it.nilai_fob || 0).toLocaleString('id-ID', {minimumFractionDigits: 2})}</td>
                    <td class="py-2.5 px-3 text-center font-mono tabular-nums text-[11px]">
                        <span class="text-slate-700 dark:text-slate-300">BM: <strong>${Number(it.tarif_bm_persen || 0)}%</strong></span> |
                        <span class="text-slate-700 dark:text-slate-300">PPN: <strong>${Number(it.tarif_ppn_persen || 0)}%</strong></span>
                        ${Number(it.tarif_bk_persen || 0) > 0 ? `<div class="text-amber-700 dark:text-amber-400 font-bold">BK: ${Number(it.tarif_bk_persen)}%</div>` : ''}
                    </td>
                    <td class="py-2.5 px-3 text-center">
                        <span class="px-2 py-0.5 rounded text-[11px] font-bold ${hasLartas ? 'bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300' : 'bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300'}">
                            ${hasLartas ? 'LARTAS' : 'BEBAS'}
                        </span>
                    </td>
                `;
                tbody.appendChild(tr);
            });
            tbody.querySelectorAll('.btn-copy-hs').forEach((btn) => {
                btn.addEventListener('click', () => {
                    navigator.clipboard.writeText(btn.dataset.copyHs || '');
                    window.SwalToast?.fire({ icon: 'success', title: 'Kode HS disalin!' });
                });
            });

            // Raw JSON Output
            document.getElementById('result_raw_json').textContent = JSON.stringify(data, null, 2);

        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Memproses Dokumen',
                text: 'Gagal memproses dokumen via OpenAI: ' + e.message,
                confirmButtonColor: '#0284c7'
            });
        } finally {
            btn.innerHTML = originalBtnText;
            btn.disabled = false;
        }
    }

    async function executeHsLookup() {
        const query = document.getElementById('lookup_query_input').value;
        const model = document.getElementById('global_ai_model').value;
        const btn = document.getElementById('btn-lookup-hs');
        if (!query) return;

        const originalBtnText = btn.innerHTML;
        btn.innerHTML = '<span>⏳ Mencari...</span>';
        btn.disabled = true;

        try {
            const res = await fetch('{{ route('ai.classify-hs') }}', {
                method: 'POST',
                headers: {
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': '{{ csrf_token() }}',
                    'Accept': 'application/json'
                },
                body: JSON.stringify({ query: query, model: model }),
            });
            const resp = await res.json();
            if (resp && resp.success) {
                const d = resp.data;
                document.getElementById('lookup_result_box').classList.remove('hidden');
                document.getElementById('lookup_res_code').textContent = d.code;
                document.getElementById('lookup_res_clean').textContent = d.clean_code || d.code.replace(/[^0-9]/g, '');
                document.getElementById('lookup_res_desc').textContent = d.desc;
                document.getElementById('lookup_res_legal').textContent = d.legal + (d.reasoning ? ' - ' + d.reasoning : '');
                document.getElementById('lookup_res_bm').textContent = `${d.bm}%`;
                document.getElementById('lookup_res_ppn').textContent = `${d.ppn}%`;
                document.getElementById('lookup_res_pph').textContent = `${d.pph}%`;
                document.getElementById('lookup_res_bk').textContent = `${d.bk ?? 0}%`;

                const badge = document.getElementById('lookup_res_lartas_badge');
                if (d.has_lartas) {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-amber-100 dark:bg-amber-950/60 text-amber-800 dark:text-amber-300 border border-amber-300 dark:border-amber-700/60';
                    badge.textContent = 'LARTAS (Wajib Izin)';
                } else {
                    badge.className = 'px-2.5 py-0.5 rounded-full text-[11px] font-bold bg-emerald-100 dark:bg-emerald-950/60 text-emerald-800 dark:text-emerald-300 border border-emerald-300 dark:border-emerald-700/60';
                    badge.textContent = 'NON-LARTAS (Bebas Izin)';
                }

                const escDoc = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
                const docsList = document.getElementById('lookup_res_docs_list');
                docsList.innerHTML = '';
                if (d.required_documents && d.required_documents.length > 0) {
                    d.required_documents.forEach(doc => {
                        const div = document.createElement('div');
                        div.className = 'p-2.5 rounded-xl bg-black/[0.025] dark:bg-white/[0.04] border border-black/[0.06] dark:border-white/[0.08] flex justify-between items-center text-slate-800 dark:text-slate-200';
                        div.innerHTML = `
                            <span><strong>[${escDoc(doc.kode_dokumen)}]</strong> ${escDoc(doc.nama_dokumen)}</span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 font-sans">${escDoc(doc.instansi)}</span>
                        `;
                        docsList.appendChild(div);
                    });
                } else {
                    docsList.innerHTML = '<span class="italic text-slate-400">Tidak ada dokumen izin tambahan yang dipersyaratkan.</span>';
                }
            }
        } catch (e) {
            Swal.fire({
                icon: 'error',
                title: 'Gagal Pencarian Pos Tarif',
                text: 'Gagal mencari pos tarif: ' + e.message,
                confirmButtonColor: '#0284c7'
            });
        } finally {
            btn.innerHTML = originalBtnText;
            btn.disabled = false;
        }
    }
</script>

    <!-- Modal Konfigurasi AI Provider & API Gateway -->
    <div id="ai_config_modal" class="hidden fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6" role="dialog" aria-modal="true" aria-labelledby="ai-config-modal-title">
        <div onclick="closeAiConfigModal()" class="fixed inset-0 bg-black/55"></div>
        <div class="relative z-10 app-modal-dialog app-modal-dialog-xl bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl flex flex-col overflow-hidden">
            <!-- Mobile Sheet Drag Handle -->
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <!-- Modal Header -->
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="flex items-center gap-3 min-w-0">
                    <div class="w-10 h-10 rounded-2xl bg-indigo-500/10 text-indigo-600 dark:text-indigo-400 flex items-center justify-center shrink-0">
                        <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10.325 4.317c.426-1.756 2.924-1.756 3.35 0a1.724 1.724 0 002.573 1.066c1.543-.94 3.31.826 2.37 2.37a1.724 1.724 0 001.065 2.572c1.756.426 1.756 2.924 0 3.35a1.724 1.724 0 00-1.066 2.573c.94 1.543-.826 3.31-2.37 2.37a1.724 1.724 0 00-2.572 1.065c-.426 1.756-2.924 1.756-3.35 0a1.724 1.724 0 00-2.573-1.066c-1.543.94-3.31-.826-2.37-2.37a1.724 1.724 0 00-1.065-2.572c-1.756-.426-1.756-2.924 0-3.35a1.724 1.724 0 001.066-2.573c-.94-1.543.826-3.31 2.37-2.37.996.608 2.296.07 2.572-1.065z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/></svg>
                    </div>
                    <div class="min-w-0">
                        <h3 id="ai-config-modal-title" class="font-bold text-base text-slate-900 dark:text-white truncate">Pengaturan API Gateway &amp; Provider AI</h3>
                        <p class="text-xs text-slate-500 dark:text-slate-400 truncate">Sesuaikan endpoint, model, dan API key untuk OpenAI, Gemini, OpenRouter, atau 9Router</p>
                    </div>
                </div>
                <button type="button" onclick="closeAiConfigModal()" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 transition-colors flex items-center justify-center shrink-0 cursor-pointer">
                    <svg class="w-5 h-5" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                </button>
            </div>

            <!-- Scrollable Modal Body -->
            <div class="p-5 sm:p-6 space-y-5 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <!-- Provider Presets Selector -->
            <div>
                <label class="block text-xs font-bold text-slate-700 dark:text-slate-300 mb-2">Pilih Provider Preset:</label>
                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                    <button type="button" onclick="selectAiPreset('openai')" id="preset_btn_openai" class="p-3 rounded-2xl border text-left transition-colors cursor-pointer hover:border-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20">
                        <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-emerald-500"></span> OpenAI Official
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">api.openai.com</div>
                    </button>
                    <button type="button" onclick="selectAiPreset('gemini')" id="preset_btn_gemini" class="p-3 rounded-2xl border text-left transition-colors cursor-pointer hover:border-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20">
                        <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-blue-500"></span> Google Gemini
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">googleapis.com/v1beta</div>
                    </button>
                    <button type="button" onclick="selectAiPreset('openrouter')" id="preset_btn_openrouter" class="p-3 rounded-2xl border text-left transition-colors cursor-pointer hover:border-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20">
                        <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-purple-500"></span> OpenRouter
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">openrouter.ai/api/v1</div>
                    </button>
                    <button type="button" onclick="selectAiPreset('9router')" id="preset_btn_9router" class="p-3 rounded-2xl border text-left transition-colors cursor-pointer hover:border-indigo-500 hover:bg-indigo-50/50 dark:hover:bg-indigo-950/20">
                        <div class="font-bold text-xs text-slate-900 dark:text-white flex items-center gap-1.5">
                            <span class="w-2 h-2 rounded-full bg-amber-500"></span> 9Router / Tunnel
                        </div>
                        <div class="text-[11px] text-slate-500 mt-1">Custom Tunnel/Proxy</div>
                    </button>
                </div>
            </div>

            <!-- Form Detail Fields -->
            <form id="ai_config_form" onsubmit="saveAiConfig(event)" class="space-y-3.5 text-xs">
                <input type="hidden" id="cfg_provider" value="{{ $aiProvider ?? '9router' }}">

                <div>
                    <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Base Endpoint URL (OpenAI-compatible) <span class="text-rose-500">*</span></label>
                    <input type="url" id="cfg_endpoint" value="{{ $aiEndpoint ?: config('ai.endpoint', 'https://api.openai.com/v1') }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs focus:ring-2 focus:ring-indigo-500">
                    <p class="text-[11px] text-slate-400 mt-1">Format: <code>https://host/v1</code> (tanpa slash di akhir, sistem otomatis memanggil <code>/chat/completions</code>)</p>
                </div>

                <div>
                    <div class="flex items-center justify-between mb-1">
                        <label class="font-semibold text-slate-700 dark:text-slate-300">API Secret Key <span class="text-rose-500">*</span></label>
                        <span class="text-[11px] text-slate-400">Tersimpan aman & terenkripsi</span>
                    </div>
                    <div class="relative">
                        <input type="password" id="cfg_api_key" placeholder="Masukkan API Key (kosongkan jika tidak ingin mengubah)" class="w-full pl-3.5 pr-10 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-xs">
                        <button type="button" onclick="toggleApiKeyVisibility()" class="absolute right-2.5 top-1/2 -translate-y-1/2 text-slate-400 hover:text-slate-600">
                            <svg id="eye_icon" class="w-4 h-4" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M15 12a3 3 0 11-6 0 3 3 0 016 0z"/><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M2.458 12C3.732 7.943 7.523 5 12 5c4.478 0 8.268 2.943 9.542 7-1.274 4.057-5.064 7-9.542 7-4.477 0-8.268-2.943-9.542-7z"/></svg>
                        </button>
                    </div>
                    <p class="text-[11px] text-slate-400 mt-1">Key aktif saat ini: <code class="font-mono text-indigo-600 dark:text-indigo-400">{{ $aiApiKeyMasked ?? 'sk-****' }}</code></p>
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Default Model AI <span class="text-rose-500">*</span></label>
                        <input type="text" id="cfg_default_model" value="{{ $defaultModel ?? 'cx/gpt-6-astra' }}" required class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-xs font-bold">
                        <p class="text-[11px] text-slate-400 mt-1">Contoh: <code>gpt-4o</code>, <code>gemini-1.5-flash</code>, <code>openai/gpt-4o</code>, <code>cx/gpt-6-astra</code></p>
                    </div>
                    <div>
                        <label class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Timeout Koneksi (Detik)</label>
                        <input type="number" step="any" id="cfg_timeout" value="60" min="5" max="300" class="w-full px-3.5 py-2.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono text-xs">
                        <p class="text-[11px] text-slate-400 mt-1">Disarankan: 60 - 120 detik untuk dokumen PDF besar.</p>
                    </div>
                </div>

                <!-- Test Connection Status Box -->
                <div id="test_conn_result" class="hidden p-3 rounded-2xl text-xs space-y-1"></div>

                <!-- Modal Actions -->
                <div class="flex flex-wrap items-center justify-between gap-2 pt-4 border-t border-black/[0.06] dark:border-white/[0.08]">
                    <button type="button" onclick="testAiConnection()" id="btn_test_conn" class="btn-apple-gray !h-10 !px-4 !text-xs">
                        <svg class="w-4 h-4 text-indigo-600 dark:text-indigo-400 shrink-0" fill="none" stroke="currentColor" viewBox="0 0 24 24" aria-hidden="true"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg>
                        <span>Tes Koneksi API</span>
                    </button>
                    <div class="flex items-center gap-2">
                        <button type="button" onclick="closeAiConfigModal()" class="btn-apple-gray !h-10 !px-4 !text-xs">
                            Batal
                        </button>
                        <button type="submit" id="btn_save_cfg" class="btn-apple-filled !h-10 !px-5 !text-xs">
                            <span>Simpan Pengaturan</span>
                        </button>
                    </div>
                </div>
            </form>
            </div>
        </div>
    </div>

    <script>
        const AI_PRESETS = {
            openai: {
                endpoint: 'https://api.openai.com/v1',
                model: 'gpt-4o',
                placeholderKey: 'sk-proj-...'
            },
            gemini: {
                endpoint: 'https://generativelanguage.googleapis.com/v1beta/openai',
                model: 'gemini-1.5-flash',
                placeholderKey: 'AIzaSy...'
            },
            openrouter: {
                endpoint: 'https://openrouter.ai/api/v1',
                model: 'openai/gpt-4o',
                placeholderKey: 'sk-or-v1-...'
            },
            '9router': {
                endpoint: 'https://api.9router.com/v1',
                model: 'cx/gpt-6-astra',
                placeholderKey: 'sk-...'
            }
        };

        function openAiConfigModal() {
            document.getElementById('ai_config_modal').classList.remove('hidden');
            const prov = document.getElementById('cfg_provider').value;
            highlightPresetButton(prov);
        }

        function closeAiConfigModal() {
            document.getElementById('ai_config_modal').classList.add('hidden');
        }
        document.addEventListener('keydown', function(e) {
            if (e.key === 'Escape') {
                const m = document.getElementById('ai_config_modal');
                if (m && !m.classList.contains('hidden')) closeAiConfigModal();
            }
        });

        function selectAiPreset(prov) {
            document.getElementById('cfg_provider').value = prov;
            highlightPresetButton(prov);
            if (AI_PRESETS[prov]) {
                document.getElementById('cfg_endpoint').value = AI_PRESETS[prov].endpoint;
                document.getElementById('cfg_default_model').value = AI_PRESETS[prov].model;
                document.getElementById('cfg_api_key').placeholder = `Format: ${AI_PRESETS[prov].placeholderKey}`;
            }
        }

        function highlightPresetButton(prov) {
            ['openai', 'gemini', 'openrouter', '9router'].forEach(p => {
                const btn = document.getElementById(`preset_btn_${p}`);
                if (!btn) return;
                if (p === prov) {
                    btn.className = 'p-3 rounded-2xl border-2 border-indigo-600 bg-indigo-50/80 dark:bg-indigo-950/40 text-left shadow-sm';
                } else {
                    btn.className = 'p-3 rounded-2xl border border-slate-200 dark:border-white/10 text-left hover:border-slate-300 dark:hover:border-white/20';
                }
            });
        }

        function toggleApiKeyVisibility() {
            const input = document.getElementById('cfg_api_key');
            input.type = input.type === 'password' ? 'text' : 'password';
        }

        async function testAiConnection() {
            const endpoint = document.getElementById('cfg_endpoint').value;
            const apiKey = document.getElementById('cfg_api_key').value;
            const model = document.getElementById('cfg_default_model').value;
            const btn = document.getElementById('btn_test_conn');
            const resBox = document.getElementById('test_conn_result');

            btn.disabled = true;
            btn.innerHTML = '<span>⏳ Menguji koneksi...</span>';
            resBox.className = 'p-3 rounded-2xl text-xs bg-slate-100 border border-slate-200 text-slate-700';
            resBox.innerHTML = 'Menghubungi endpoint AI gateway...';
            resBox.classList.remove('hidden');

            try {
                const res = await fetch('{{ route("ai.test-connection") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ endpoint, api_key: apiKey, model })
                });
                const data = await res.json();

                const escAi = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
                if (res.ok && data.success) {
                    resBox.className = 'p-3 rounded-2xl text-xs bg-emerald-50 dark:bg-emerald-950/30 border border-emerald-200 dark:border-emerald-800 text-emerald-800 dark:text-emerald-200';
                    resBox.innerHTML = `<strong>&check; Koneksi Berhasil!</strong> Model: <code>${escAi(data.model_used)}</code> merespons (HTTP ${Number(data.http_code || 0)}). Respon: <em>"${escAi(data.response_sample)}"</em>`;
                } else {
                    resBox.className = 'p-3 rounded-2xl text-xs bg-rose-50 dark:bg-rose-950/30 border border-rose-200 dark:border-rose-800 text-rose-800 dark:text-rose-200';
                    resBox.innerHTML = `<strong>&times; Gagal Terhubung:</strong> ${escAi(data.error || 'Endpoint tidak merespons.')}`;
                }
            } catch (err) {
                const escErr = window.escapeHtml || ((v) => String(v ?? '').replace(/[&<>"']/g, m => ({'&':'&amp;','<':'&lt;','>':'&gt;','"':'&quot;',"'":'&#039;'}[m])));
                resBox.className = 'p-3 rounded-2xl text-xs bg-rose-50 border border-rose-200 text-rose-800';
                resBox.innerHTML = `<strong>&times; Network Error:</strong> ${escErr(err.message)}`;
            } finally {
                btn.disabled = false;
                btn.innerHTML = `<svg class="w-4 h-4 text-indigo-600" fill="none" stroke="currentColor" viewBox="0 0 24 24"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M13 10V3L4 14h7v7l9-11h-7z"/></svg> <span>Tes Koneksi API</span>`;
            }
        }

        async function saveAiConfig(e) {
            e.preventDefault();
            const provider = document.getElementById('cfg_provider').value;
            const endpoint = document.getElementById('cfg_endpoint').value;
            const apiKey = document.getElementById('cfg_api_key').value;
            const defaultModel = document.getElementById('cfg_default_model').value;
            const timeout = document.getElementById('cfg_timeout').value;
            const btn = document.getElementById('btn_save_cfg');

            btn.disabled = true;
            btn.innerHTML = '<span>Menyimpan...</span>';

            try {
                const res = await fetch('{{ route("ai.settings.update") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        provider,
                        endpoint,
                        api_key: apiKey,
                        default_model: defaultModel,
                        timeout
                    })
                });
                const data = await res.json();

                if (res.ok && data.success) {
                    Swal.fire({
                        icon: 'success',
                        title: 'Pengaturan Tersimpan!',
                        text: data.message,
                        timer: 1800,
                        showConfirmButton: false
                    }).then(() => {
                        window.location.reload();
                    });
                } else {
                    throw new Error(data.message || 'Gagal menyimpan pengaturan.');
                }
            } catch (err) {
                Swal.fire({
                    icon: 'error',
                    title: 'Gagal Menyimpan',
                    text: err.message,
                    confirmButtonColor: '#0284c7'
                });
            } finally {
                btn.disabled = false;
                btn.innerHTML = '<span>Simpan Pengaturan</span>';
            }
        }
    </script>
@endsection


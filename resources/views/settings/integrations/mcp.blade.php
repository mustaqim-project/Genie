@extends('layouts.app')

@section('title', 'MCP Integration Hub')

@section('content')
<script>
window.mcpIntegrationApp = function mcpIntegrationApp() {
    return {
        activeTab: @json(session('plain_token') ? 'tokens' : 'tester'),
        activeProvider: 'claude',
        showTokenModal: false,
        customToken: @json(session('plain_token') ?? ''),
        toolCategory: 'ALL',
        toolSearch: '',
        
        testQuery: 'HYDRAULIC BREAKER DYB800 STRAIGHT TYPE',
        testDirection: 'IMPORT_BC20',
        testLoading: false,
        testResult: null,
        
        batchText: {{ \Illuminate\Support\Js::from($samplePackingList) }},
        samplePackingListDefault: {{ \Illuminate\Support\Js::from($samplePackingList) }},
        streamableEndpointUrl: {{ \Illuminate\Support\Js::from($streamableEndpoint ?? url('/api/mcp')) }},
        connectEndpointBase: {{ \Illuminate\Support\Js::from($connectEndpointBase ?? url('/api/mcp/connect')) }},
        sseEndpointUrl: {{ \Illuminate\Support\Js::from($sseEndpoint) }},
        executeEndpointUrl: {{ \Illuminate\Support\Js::from($executeEndpoint) }},
        projectBasePath: '/path/to/genie-erp',
        batchLoading: false,
        batchResult: null,
        
        copyToast: false,
        copyMsg: '',

        loadSamplePackingList() {
            this.batchText = this.samplePackingListDefault;
        },

        connectUrl() {
            return this.connectEndpointBase + '/' + this.getToken();
        },

        mcpClientConfigJson() {
            return JSON.stringify({
                mcpServers: {
                    'genie-customs': {
                        url: this.streamableEndpointUrl,
                        headers: {
                            Authorization: 'Bearer ' + this.getToken()
                        }
                    }
                }
            }, null, 2);
        },

        stdioConfigJson() {
            return JSON.stringify({
                mcpServers: {
                    'genie-customs-stdio': {
                        command: 'php',
                        args: [
                            this.projectBasePath + '/artisan',
                            'mcp:serve',
                            '--token=' + this.getToken()
                        ],
                        cwd: this.projectBasePath
                    }
                }
            }, null, 2);
        },

        pibPebExampleSnippet() {
            return JSON.stringify({
                jsonrpc: '2.0',
                id: 101,
                method: 'tools/call',
                params: {
                    name: 'customs_manage_bc20',
                    arguments: {
                        action: 'create',
                        use_ai: 'auto',
                        raw_text: 'INVOICE NO: INV-2026-001\nPOL: CNYTN | POD: IDTPP\n1. HYDRAULIC BREAKER DYB800 4 SET HS 84306900 NW 8000 KGS FOB USD 32000',
                        data: {
                            kode_kantor: '040300',
                            kode_valuta: 'USD'
                        }
                    }
                }
            }, null, 2);
        },

        pythonSnippet() {
            return [
                'import requests',
                '',
                `GENIE_TOKEN = '${this.getToken()}'`,
                `EXECUTE_URL = '${this.executeEndpointUrl}'`,
                '',
                '# 1. Panggil MCP Tool: Cek Pos Tarif HS Code & Dokumen Lartas',
                'response = requests.post(',
                '    EXECUTE_URL,',
                '    headers={',
                "        'Authorization': f'Bearer {GENIE_TOKEN}',",
                "        'Content-Type': 'application/json'",
                '    },',
                '    json={',
                "        'jsonrpc': '2.0',",
                "        'id': 1,",
                "        'method': 'tools/call',",
                "        'params': {",
                "            'name': 'check_hs_code',",
                "            'arguments': {",
                "                'query': 'HYDRAULIC BREAKER DYB800 STRAIGHT TYPE',",
                "                'direction': 'IMPORT_BC20'",
                '            }',
                '        }',
                '    }',
                ')',
                '',
                'result = response.json()',
                "print('Hasil Deteksi Pos Tarif:', result['result']['structured_data'])",
            ].join('\n');
        },

        curlSnippet() {
            const payload = JSON.stringify({
                jsonrpc: '2.0',
                id: 1,
                method: 'tools/call',
                params: {
                    name: 'check_hs_code',
                    arguments: { query: 'HYDRAULIC BREAKER DYB800' }
                }
            }, null, 2).split('\n').map((l, idx) => idx === 0 ? l : '  ' + l).join('\n');
            return [
                `curl -X POST '${this.executeEndpointUrl}' \\`,
                `  -H 'Authorization: Bearer ${this.getToken()}' \\`,
                `  -H 'Content-Type: application/json' \\`,
                `  -d '${payload}'`,
            ].join('\n');
        },

        selectedScopes: ['customs:read'],
        scopePresets: {
            admin: ['*'],
            ops: ['customs:read', 'customs:create', 'customs:write', 'shipment:read', 'shipment:create', 'shipment:update', 'do:read', 'do:manage', 'traffic:read', 'traffic:update'],
            finance: ['finance:read', 'finance:create', 'finance:approve', 'accounting:read', 'tax:read'],
            readonly: ['customs:read', 'shipment:read', 'do:read', 'traffic:read', 'finance:read', 'accounting:read', 'tax:read', 'crm:read', 'hrm:read', 'approval:read']
        },

        setScopePreset(preset) {
            if (preset === 'admin') {
                this.selectedScopes = ['*'];
            } else if (this.scopePresets[preset]) {
                this.selectedScopes = [...this.scopePresets[preset]];
            }
        },

        toggleScope(scope) {
            if (scope === '*') {
                if (this.selectedScopes.includes('*')) {
                    this.selectedScopes = [];
                } else {
                    this.selectedScopes = ['*'];
                }
                return;
            }
            this.selectedScopes = this.selectedScopes.filter(s => s !== '*');
            if (this.selectedScopes.includes(scope)) {
                this.selectedScopes = this.selectedScopes.filter(s => s !== scope);
            } else {
                this.selectedScopes.push(scope);
            }
        },

        isScopeChecked(scope) {
            return this.selectedScopes.includes('*') || this.selectedScopes.includes(scope);
        },

        getToken() {
            if (this.customToken && this.customToken.trim().length > 0) {
                return this.customToken.trim();
            }
            return 'genie_mcp_YOUR_TOKEN';
        },

        copyToClipboard(text, msg = 'Tersalin ke clipboard!') {
            navigator.clipboard.writeText(text).then(() => {
                this.copyMsg = msg;
                this.copyToast = true;
                setTimeout(() => { this.copyToast = false; }, 2200);
            });
        },

        async runCheckHs() {
            if (!this.testQuery.trim()) return;
            if (!this.customToken || !this.customToken.trim()) {
                this.testResult = { error: 'Token Akses MCP belum diisi. Buat token di tab "Kunci Akses AI" lalu tempel di tab "Panduan Koneksi AI Client".' };
                return;
            }
            this.testLoading = true;
            this.testResult = null;
            try {
                const headers = {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + this.customToken.trim()
                };

                const res = await fetch('{{ route('api.mcp.execute') }}', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        jsonrpc: '2.0',
                        id: Date.now(),
                        method: 'tools/call',
                        params: {
                            name: 'check_hs_code',
                            arguments: {
                                query: this.testQuery,
                                direction: this.testDirection
                            }
                        }
                    })
                });
                const data = await res.json();
                this.testResult = data.result?.structured_data || (data.error ? { error: data.error.message || data.error } : data);
            } catch (e) {
                this.testResult = { error: 'Gagal terhubung ke MCP Server: ' + e.message };
            } finally {
                this.testLoading = false;
                if (window.lucide) { lucide.createIcons(); }
            }
        },

        async runBatchPackingList() {
            if (!this.batchText.trim()) return;
            if (!this.customToken || !this.customToken.trim()) {
                this.batchResult = { error: 'Token Akses MCP belum diisi. Buat token di tab "Kunci Akses AI" lalu tempel di tab "Panduan Koneksi AI Client".' };
                return;
            }
            this.batchLoading = true;
            this.batchResult = null;
            try {
                const headers = {
                    'Content-Type': 'application/json',
                    'Authorization': 'Bearer ' + this.customToken.trim()
                };

                const res = await fetch('{{ route('api.mcp.execute') }}', {
                    method: 'POST',
                    headers: headers,
                    body: JSON.stringify({
                        jsonrpc: '2.0',
                        id: Date.now(),
                        method: 'tools/call',
                        params: {
                            name: 'parse_packing_list',
                            arguments: {
                                raw_text: this.batchText,
                                direction: 'IMPORT_BC20',
                                use_ai: 'auto'
                            }
                        }
                    })
                });
                const data = await res.json();
                this.batchResult = data.result?.structured_data || (data.error ? { error: data.error.message || data.error } : data);
            } catch (e) {
                this.batchResult = { error: 'Gagal memproses parsing packing list: ' + e.message };
            } finally {
                this.batchLoading = false;
                if (window.lucide) { lucide.createIcons(); }
            }
        }
    };
};

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('mcpIntegrationApp', window.mcpIntegrationApp);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('mcpIntegrationApp', window.mcpIntegrationApp);
}
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-28 lg:pb-12" x-data="mcpIntegrationApp()">

    <!-- Toast Notifikasi Copy -->
    <div x-show="copyToast" 
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 translate-y-2"
         x-transition:enter-end="opacity-100 translate-y-0"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100"
         x-transition:leave-end="opacity-0"
         class="fixed bottom-6 right-6 z-50 px-4 py-2.5 rounded-2xl bg-slate-900 dark:bg-white text-white dark:text-slate-900 text-xs font-semibold shadow-2xl border border-white/10 dark:border-black/10 flex items-center gap-2">
        <i data-lucide="check" class="w-4 h-4 text-emerald-400 dark:text-emerald-600" aria-hidden="true"></i>
        <span x-text="copyMsg"></span>
    </div>

    <!-- Banner Kunci Baru Dibuat (One-Time Token Flash Alert) -->
    @if(session('plain_token'))
    <div class="p-5 rounded-2xl bg-amber-500/10 border border-amber-500/30 text-amber-950 dark:text-amber-200 flex flex-col md:flex-row md:items-center justify-between gap-4">
        <div>
            <div class="flex items-center gap-2">
                <i data-lucide="alert-triangle" class="w-4 h-4 text-amber-600 dark:text-amber-400" aria-hidden="true"></i>
                <h3 class="text-sm font-bold text-amber-900 dark:text-amber-200">Token Akses MCP Baru Berhasil Dibuat: "{{ session('token_name') }}"</h3>
            </div>
            <p class="text-xs text-amber-800 dark:text-amber-300 mt-1 max-w-2xl">
                Simpan token ini sekarang. Demi keamanan sistem pabean, token ini <strong>hanya ditampilkan satu kali</strong> dan tidak dapat diakses lagi setelah Anda menutup halaman ini.
            </p>
            <div class="mt-3 flex items-center gap-2">
                <code class="px-3.5 py-1.5 rounded-xl bg-white dark:bg-[#1C1C1E] font-mono text-xs font-bold text-amber-900 dark:text-amber-300 select-all border border-amber-500/20">
                    {{ session('plain_token') }}
                </code>
            </div>
        </div>
        <button type="button" 
                @click="copyToClipboard('{{ session('plain_token') }}', 'Token MCP berhasil disalin ke clipboard!')"
                class="btn-apple-filled min-h-[44px] sm:min-h-[38px] text-xs px-4 py-2.5 inline-flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="copy" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span>Salin Kunci Token</span>
        </button>
    </div>
    @endif

    <!-- Header & Status Server Bar -->
    <x-module-header
        title="MCP Integration Hub"
        subtitle="Pusat integrasi Model Context Protocol (MCP) via HTTP/SSE dan STDIO Lokal untuk otomasi PIB (BC 2.0), PEB (BC 3.0), BTKI 2022, dan gateway CEISA 4.0."
        badge="v3.1.0 · Online"
        badge-tone="emerald"
        :breadcrumbs="[
            ['label' => 'Pengaturan', 'url' => route('setting.index')],
            ['label' => 'MCP Integration Hub'],
        ]"
    >
        <x-slot name="actions">
            @can('setting.manage')
                <button type="button" @click="activeTab = 'tokens'; showTokenModal = true" class="btn-apple-filled min-h-[44px] sm:min-h-[38px] cursor-pointer">
                    <i data-lucide="plus" class="w-4 h-4 shrink-0" aria-hidden="true"></i>
                    <span>Buat Token Baru</span>
                </button>
            @endcan
        </x-slot>
    </x-module-header>

    <!-- Live Server Status Strip -->
    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-3.5 border border-black/[0.06] dark:border-white/[0.08] flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5">
            <div class="flex items-center gap-2">
                <span class="w-2.5 h-2.5 rounded-full bg-emerald-500"></span>
                <span class="font-bold text-xs text-slate-800 dark:text-white">MCP Online</span>
            </div>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">Spec: 2025-06-18 / 2025-03-26 / 2024-11-05</span>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <span class="text-[11px] font-mono text-[#0284c7] font-bold tabular-nums">{{ $activeTokensCount }} Token Aktif</span>
            <span class="text-slate-300 dark:text-slate-700">|</span>
            <span class="text-[11px] font-mono text-emerald-600 dark:text-emerald-400 font-bold tabular-nums">{{ count($tools) }} Tools Aktif</span>
        </div>
    </div>

    <!-- Navigation Tabs (Apple Segmented Style) -->
    <div class="bg-black/[0.04] dark:bg-white/[0.04] p-1.5 rounded-2xl flex items-center gap-1.5 overflow-x-auto text-xs font-semibold">
        <button type="button" 
                @click="activeTab = 'tester'" 
                :class="activeTab === 'tester' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-xl transition-colors flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="zap" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span>Uji Cepat Deteksi HS &amp; Packing List</span>
            <span class="px-1.5 py-0.5 rounded-full text-[11px] bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-400 font-bold">Live</span>
        </button>

        <button type="button" 
                @click="activeTab = 'tokens'" 
                :class="activeTab === 'tokens' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-xl transition-colors flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="key" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span>Kunci Akses AI (MCP Tokens)</span>
            <span class="px-1.5 py-0.5 rounded-full text-[11px] bg-[#0284c7]/10 text-[#0284c7] font-bold tabular-nums">{{ $activeTokensCount }}</span>
        </button>

        <button type="button" 
                @click="activeTab = 'guide'" 
                :class="activeTab === 'guide' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-xl transition-colors flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="plug-2" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span>Panduan Koneksi AI Client</span>
        </button>

        <button type="button" 
                @click="activeTab = 'tools'" 
                :class="activeTab === 'tools' ? 'bg-white dark:bg-[#1C1C1E] text-[#0284c7]' : 'text-slate-600 dark:text-slate-400 hover:text-slate-900 dark:hover:text-white'"
                class="min-h-[44px] sm:min-h-[36px] px-4 py-2 rounded-xl transition-colors flex items-center gap-2 shrink-0 cursor-pointer">
            <i data-lucide="wrench" class="w-3.5 h-3.5" aria-hidden="true"></i>
            <span>Katalog Tool &amp; Schema MCP</span>
        </button>
    </div>

    <!-- TAB 1: LIVE TESTER DETEKSI HS & PACKING LIST -->
    <div x-show="activeTab === 'tester'" class="space-y-6">

        <!-- Bearer Token Bar for Authenticated MCP Testing -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center gap-3">
            <div class="flex-1">
                <label for="mcp_tester_token" class="block text-[11px] font-bold text-slate-700 dark:text-slate-300 mb-1">
                    Token Autentikasi MCP (Wajib untuk Endpoint <code>/api/mcp/execute</code>):
                </label>
                <input id="mcp_tester_token"
                       type="password"
                       x-model="customToken"
                       placeholder="Tempel token genie_mcp_live_... Anda di sini"
                       class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>
            @can('setting.manage')
                <button type="button"
                        @click="activeTab = 'tokens'; showTokenModal = true"
                        class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-4 py-2 text-xs shrink-0 cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                    <span>Buat Token Baru</span>
                </button>
            @endcan
        </div>
        
        <!-- Sub-Card 1: Cek HS Code Tunggal -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06] mb-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="w-6 h-6 rounded-lg bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center text-xs font-bold">1</span>
                        <span>Uji Deteksi Pos Tarif HS Code & Lartas (check_hs_code)</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Ketik nama komoditas dalam bahasa Inggris atau Indonesia untuk melihat pencocokan pos tarif 8-digit BTKI, tarif BM/PPN/PPh, dan izin Lartas.</p>
                </div>
                <span class="text-xs font-mono text-slate-400 dark:text-slate-500">Tool: check_hs_code</span>
            </div>

            <!-- Quick Chips -->
            <div class="mb-3">
                <span class="text-[11px] font-semibold text-slate-600 dark:text-slate-400 mr-2">Contoh Cepat dari Dokumen:</span>
                <div class="inline-flex flex-wrap gap-1.5 mt-1">
                    @foreach([
                        'HYDRAULIC BREAKER DYB800 STRAIGHT TYPE',
                        'HYDRAULIC BREAKER SPAREPART : CHISEL SB40 PLUS TYPE',
                        'HYDRAULIC BREAKER SPAREPART : SIDE BOLT SB40',
                        'SBS WATERPROOFING MEMBRANE PE 10M*1M*3MM',
                        'PNEUMATIC PICK G10',
                        'PNEUMATIC PICK SPAREPART : CHISEL TYPE PLUS TPB60',
                        'HAND PALLET (NYLON CASTER) 3T 1200*685',
                        'HAND PALLET SPAREPART : OIL CYLINDER 2T',
                        'BENDING MACHINE GW-50',
                        'PARANET 75% BLACK 100M*3M',
                        'WEBBING SLING BELT YELLOW 3T*10M'
                    ] as $sampleChip)
                        <button type="button" 
                                @click="testQuery = '{{ $sampleChip }}'; runCheckHs()" 
                                class="px-2.5 py-1 rounded-lg bg-black/[0.04] dark:bg-white/[0.06] hover:bg-black/[0.08] dark:hover:bg-white/[0.1] text-slate-700 dark:text-slate-300 text-[11px] font-medium transition-colors cursor-pointer">
                            {{ $sampleChip }}
                        </button>
                    @endforeach
                </div>
            </div>

            <!-- Input & Action -->
            <div class="flex flex-col sm:flex-row gap-2.5">
                <div class="flex-1">
                    <input type="text" 
                           x-model="testQuery" 
                           @keydown.enter="runCheckHs()"
                           aria-label="Masukkan nama komoditas atau nomor HS Code"
                           placeholder="Masukkan nama komoditas atau nomor HS Code..." 
                           class="w-full min-h-[44px] sm:min-h-[38px] px-4 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>
                <div class="w-full sm:w-48">
                    <select x-model="testDirection" aria-label="Pilih arah dokumen pabean" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:ring-2 focus:ring-[#0284c7]">
                        <option value="IMPORT_BC20">Impor (PIB BC 2.0)</option>
                        <option value="EKSPORT_BC30">Ekspor (PEB BC 3.0)</option>
                    </select>
                </div>
                <button type="button" 
                        @click="runCheckHs()" 
                        :disabled="testLoading"
                        class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 py-2 text-xs flex items-center justify-center gap-1.5 shrink-0 cursor-pointer disabled:opacity-50">
                    <span x-show="!testLoading">Uji Tool via MCP</span>
                    <i data-lucide="arrow-right" class="w-3.5 h-3.5" x-show="!testLoading" aria-hidden="true"></i>
                    <span x-show="testLoading">Memproses...</span>
                </button>
            </div>

            <!-- Result Box -->
            <div x-show="testResult" class="mt-4">
                <template x-if="testResult && testResult.data">
                    <div class="grid grid-cols-1 md:grid-cols-4 divide-y md:divide-y-0 md:divide-x divide-black/[0.06] dark:divide-white/[0.08] bg-slate-50/70 dark:bg-white/[0.03] rounded-xl border border-black/[0.06] dark:border-white/[0.08] text-xs overflow-hidden">
                        <div class="p-3.5">
                            <span class="text-slate-500 dark:text-slate-400 block font-medium">Pos Tarif (BTKI 2022)</span>
                            <span class="text-base font-mono font-bold text-[#0284c7] dark:text-[#38bdf8]" x-text="testResult.data.code"></span>
                            <div class="mt-1">
                                <span class="px-2 py-0.5 rounded text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80 dark:border-emerald-800/50" 
                                      x-text="Math.round((testResult.data.confidence_score || 1.0) * 100) + '% Akurasi'"></span>
                            </div>
                        </div>
                        <div class="p-3.5 md:col-span-2">
                            <span class="text-slate-500 dark:text-slate-400 block font-medium">Uraian Resmi Kepabeanan</span>
                            <span class="font-semibold text-slate-900 dark:text-white block text-xs" x-text="testResult.data.desc"></span>
                            <span class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5 block" x-text="testResult.data.legal"></span>
                        </div>
                        <div class="p-3.5">
                            <span class="text-slate-500 dark:text-slate-400 block font-medium">Tarif Pajak Impor</span>
                            <div class="font-mono font-semibold text-slate-900 dark:text-white mt-0.5 tabular-nums">
                                BM: <span x-text="testResult.data.bm + '%'"></span> | 
                                PPN: <span x-text="testResult.data.ppn + '%'"></span> | 
                                PPh: <span x-text="testResult.data.pph + '%'"></span>
                            </div>
                            <div class="mt-1">
                                <span :class="testResult.data.has_lartas ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-400 border-amber-200 dark:border-amber-800/50' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border-emerald-200 dark:border-emerald-800/50'"
                                      class="px-2 py-0.5 rounded text-[11px] font-semibold border"
                                      x-text="testResult.data.has_lartas ? 'LARTAS AKTIF (' + testResult.data.lartas_note + ')' : 'BEBAS LARTAS'">
                                </span>
                            </div>
                        </div>
                    </div>
                </template>
                <template x-if="testResult && testResult.error">
                    <div class="p-3.5 bg-rose-50 dark:bg-rose-950/40 text-rose-800 dark:text-rose-300 border border-rose-200/80 dark:border-rose-800/50 rounded-xl text-xs font-semibold" x-text="testResult.error"></div>
                </template>
            </div>
        </div>

        <!-- Sub-Card 2: Batch Parsing Packing List -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08]">
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06] mb-4">
                <div>
                    <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <span class="w-6 h-6 rounded-lg bg-emerald-500/10 text-emerald-600 flex items-center justify-center text-xs font-bold">2</span>
                        <span>Auto-Match Packing List Massal (parse_packing_list)</span>
                    </h2>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Tempel teks mentah Packing List dari supplier luar negeri, AI Agent akan mengekstrak item, kemasan, bobot, dan mencocokkan pos tarif HS code otomatis.</p>
                </div>
                <span class="text-xs font-mono text-slate-500 dark:text-slate-400">Tool: parse_packing_list</span>
            </div>

            <div class="space-y-3">
                <textarea x-model="batchText" 
                          rows="7" 
                          aria-label="Teks mentah Packing List"
                          placeholder="Tempel isi Packing List di sini..." 
                          class="w-full p-4 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none"></textarea>

                <div class="flex flex-wrap items-center justify-between gap-2">
                    <button type="button" 
                            @click="loadSamplePackingList()" 
                            class="text-xs text-[#0284c7] hover:underline font-semibold cursor-pointer">
                        &larr; Muat Ulang Contoh 17 Item Samarinda
                    </button>
                    <button type="button" 
                            @click="runBatchPackingList()" 
                            :disabled="batchLoading"
                            class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-5 py-2 text-xs flex items-center gap-2 cursor-pointer disabled:opacity-50">
                        <span x-show="!batchLoading">Jalankan Ekstraksi &amp; Pencocokan HS Massal</span>
                        <i data-lucide="sparkles" class="w-3.5 h-3.5" x-show="!batchLoading" aria-hidden="true"></i>
                        <span x-show="batchLoading">Menganalisis Dokumen...</span>
                    </button>
                </div>
            </div>

            <!-- Batch Result Table -->
            <div x-show="batchResult" class="mt-4 pt-4 border-t border-black/[0.06] dark:border-white/[0.06] space-y-3">
                <template x-if="batchResult && batchResult.items">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="text-xs font-bold text-slate-800 dark:text-white">
                                Ditemukan <span class="text-[#0284c7]" x-text="batchResult.items.length"></span> Item Komoditas:
                            </span>
                            <span class="text-[11px] font-mono text-slate-500 dark:text-slate-400">
                                Total Gross: <strong class="tabular-nums" x-text="batchResult.total_gross_weight"></strong> KGS
                            </span>
                        </div>
                        <div class="table-responsive border border-black/[0.06] dark:border-white/[0.08] rounded-2xl max-h-96">
                            <table class="w-full text-left text-xs">
                                <thead class="bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.06] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal">
                                    <tr>
                                        <th class="p-3">No</th>
                                        <th class="p-3">Deskripsi Barang</th>
                                        <th class="p-3">Qty / Sat</th>
                                        <th class="p-3">Berat</th>
                                        <th class="p-3">HS Code Rekomendasi</th>
                                        <th class="p-3">BM</th>
                                        <th class="p-3">Lartas</th>
                                    </tr>
                                </thead>
                                <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04] font-mono text-[11px]">
                                    <template x-for="(item, idx) in batchResult.items" :key="idx">
                                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                                            <td class="p-3 text-slate-400 dark:text-slate-500" x-text="idx + 1"></td>
                                            <td class="p-3 font-semibold font-sans text-slate-800 dark:text-white" x-text="item.description"></td>
                                            <td class="p-3 text-slate-600 dark:text-slate-300 tabular-nums" x-text="(item.quantity || '-') + ' ' + (item.unit || '')"></td>
                                            <td class="p-3 text-slate-600 dark:text-slate-300 tabular-nums" x-text="(item.gross_weight || '-') + ' KGS'"></td>
                                            <td class="p-3">
                                                <span class="font-bold text-[#0284c7] bg-[#0284c7]/10 px-2 py-0.5 rounded border border-[#0284c7]/20" x-text="item.suggested_hs_code"></span>
                                            </td>
                                            <td class="p-3 text-slate-700 dark:text-slate-300 tabular-nums" x-text="(item.tariff_rates?.bm ?? 0) + '%'"></td>
                                            <td class="p-3">
                                                <span :class="item.lartas?.required ? 'text-amber-700 bg-amber-50 dark:bg-amber-950/40 border-amber-200' : 'text-emerald-700 bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200'"
                                                      class="px-2 py-0.5 rounded text-[11px] font-semibold border font-sans"
                                                      x-text="item.lartas?.required ? 'LARTAS' : 'BEBAS'"></span>
                                            </td>
                                        </tr>
                                    </template>
                                </tbody>
                            </table>
                        </div>
                    </div>
                </template>
            </div>
        </div>

    </div>

    <!-- TAB 2: KUNCI AKSES AI (MCP TOKENS MANAGEMENT) -->
    <div x-show="activeTab === 'tokens'" class="space-y-6">
        
        <!-- Header & Action Button -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] flex flex-col sm:flex-row sm:items-center justify-between gap-4">
            <div>
                <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                    <i data-lucide="key" class="w-4 h-4 text-[#0284c7]" aria-hidden="true"></i>
                    <span>Daftar Kunci Akses MCP (API Bearer Tokens)</span>
                </h2>
                <p class="text-xs text-slate-500 dark:text-slate-400 mt-1 max-w-xl">
                    Kunci token digunakan oleh Klien AI (Claude Desktop, Cursor, Antigravity, skrip otomatisasi) untuk autentikasi saat memanggil tool kepabeanan GENIE secara aman.
                </p>
            </div>
            @can('setting.manage')
                <button type="button" 
                        @click="showTokenModal = true" 
                        class="btn-apple-filled min-h-[44px] sm:min-h-[38px] px-4 py-2 text-xs inline-flex items-center gap-2 shrink-0 cursor-pointer">
                    <i data-lucide="plus" class="w-4 h-4" aria-hidden="true"></i>
                    <span>Buat Token MCP Baru</span>
                </button>
            @endcan
        </div>

        <!-- Tabel Daftar Token Aktif & Terdaftar -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] overflow-hidden">
            <div class="p-4 border-b border-black/[0.06] dark:border-white/[0.06] bg-black/[0.02] dark:bg-white/[0.02] flex items-center justify-between">
                <span class="text-xs font-bold text-slate-800 dark:text-white tabular-nums">Token Terdaftar ({{ count($tokens) }})</span>
                <span class="text-[11px] text-slate-500 dark:text-slate-400">Format: <code class="font-mono text-[#0284c7]">genie_mcp_live_...</code></span>
            </div>

            <div class="table-responsive">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.06] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal">
                        <tr>
                            <th class="p-3.5">Nama Token & Klien</th>
                            <th class="p-3.5">Token Masked / Hash</th>
                            <th class="p-3.5">Izin (Scopes)</th>
                            <th class="p-3.5">Status</th>
                            <th class="p-3.5">Terakhir Digunakan</th>
                            <th class="p-3.5">Dibuat Pada</th>
                            <th class="p-3.5 text-right">Aksi</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04]">
                        @forelse($tokens as $t)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="p-3.5">
                                <div class="font-bold text-slate-900 dark:text-white">{{ $t->name }}</div>
                                <div class="mt-1 flex flex-wrap items-center gap-1.5">
                                    <span class="px-2 py-0.5 rounded text-[11px] font-mono uppercase font-bold
                                        @if($t->provider_hint === 'claude') bg-amber-50 text-amber-700 dark:bg-amber-950/40 dark:text-amber-300 border border-amber-200/80
                                        @elseif($t->provider_hint === 'cursor') bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20
                                        @elseif($t->provider_hint === 'antigravity') bg-purple-50 text-purple-700 dark:bg-purple-950/40 dark:text-purple-300 border border-purple-200/80
                                        @else bg-slate-100 dark:bg-white/10 text-slate-700 dark:text-slate-300 border border-slate-200 dark:border-white/10 @endif">
                                        {{ $t->provider_hint }}
                                    </span>
                                    @if($t->user)
                                        <span class="px-2 py-0.5 rounded text-[11px] font-medium bg-sky-50 dark:bg-sky-950/40 text-sky-700 dark:text-sky-300 border border-sky-200/80 dark:border-sky-800/60">
                                            {{ $t->user->name }}
                                            @if($t->user->roles->isNotEmpty())
                                                ({{ $t->user->roles->pluck('code')->implode(', ') }})
                                            @endif
                                        </span>
                                    @endif
                                </div>
                            </td>
                            <td class="p-3.5 font-mono text-[11px] text-slate-600 dark:text-slate-400">
                                <span>genie_mcp_••••••{{ substr($t->token_hash, -8) }}</span>
                            </td>
                            <td class="p-3.5">
                                <div class="flex flex-wrap gap-1">
                                    @foreach($t->scope_roles ?? ['*'] as $scope)
                                        <span class="px-2 py-0.5 bg-black/5 dark:bg-white/10 text-slate-700 dark:text-slate-300 rounded text-[11px] font-mono">
                                            {{ $scope }}
                                        </span>
                                    @endforeach
                                </div>
                            </td>
                            <td class="p-3.5">
                                @if($t->isValid())
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80">
                                        Aktif
                                    </span>
                                @elseif($t->isRevoked())
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80">
                                        Dicabut
                                    </span>
                                @else
                                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold bg-slate-200 dark:bg-white/10 text-slate-700 dark:text-slate-400">
                                        Kedaluwarsa
                                    </span>
                                @endif
                            </td>
                            <td class="p-3.5 text-slate-600 dark:text-slate-400 text-[11px]">
                                {{ $t->last_used_at ? $t->last_used_at->diffForHumans() : 'Belum pernah' }}
                            </td>
                            <td class="p-3.5 text-slate-500 dark:text-slate-400 text-[11px] tabular-nums">
                                {{ $t->created_at->format('d M Y, H:i') }}
                            </td>
                            <td class="p-3.5 text-right">
                                @if($t->isValid())
                                @can('setting.manage')
                                <form action="{{ route('settings.mcp.tokens.revoke', $t->id) }}" method="POST" onsubmit="return confirmSweetAlert(event, 'Apakah Anda yakin ingin mencabut kunci token ini? Klien AI yang menggunakannya tidak akan dapat mengakses MCP server lagi.', { isDanger: true, confirmText: 'Ya, Cabut Akses' });" class="inline">
                                    @csrf
                                    @method('DELETE')
                                    <button type="submit" class="btn-apple-danger text-[11px] px-2.5 py-1">
                                        Cabut Akses
                                    </button>
                                </form>
                                @endcan
                                @else
                                <span class="text-slate-400 dark:text-slate-500 text-[11px] italic">Nonaktif</span>
                                @endif
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="7" class="p-8 text-center text-slate-400 dark:text-slate-500">
                                Belum ada token MCP yang dibuat. Klik tombol <strong>"Buat Token MCP Baru"</strong> di atas untuk membuat kunci pertama Anda.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

        <!-- Audit Trail Log Pemanggilan Tool MCP -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.06] dark:border-white/[0.08] p-5 sm:p-6 space-y-4">
            <div class="flex flex-wrap items-center justify-between gap-2 pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
                <div>
                    <h3 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                        <i data-lucide="scroll-text" class="w-4 h-4 text-purple-600" aria-hidden="true"></i>
                        <span>Audit Log Pemanggilan Tool MCP (15 Aktivitas Terakhir)</span>
                    </h3>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-0.5">Catatan forensik setiap kali klien AI eksternal mengeksekusi tool kepabeanan GENIE.</p>
                </div>
                <span class="text-xs font-mono text-slate-500 dark:text-slate-400">Total Bulan Ini: <strong class="text-slate-800 dark:text-white tabular-nums">{{ $totalCallsThisMonth }}</strong> panggilan</span>
            </div>

            <div class="table-responsive">
                <table class="w-full text-left text-xs">
                    <thead class="bg-black/[0.02] dark:bg-white/[0.02] border-b border-black/[0.06] dark:border-white/[0.06] text-slate-500 dark:text-slate-400 font-semibold text-[11px] tracking-normal">
                        <tr>
                            <th class="p-3">Waktu</th>
                            <th class="p-3">Tool MCP</th>
                            <th class="p-3">Klien / Provider</th>
                            <th class="p-3">Status</th>
                            <th class="p-3">Argumen</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-black/[0.04] dark:divide-white/[0.04] font-mono text-[11px]">
                        @forelse($logs as $log)
                        <tr class="hover:bg-black/[0.02] dark:hover:bg-white/[0.02] transition-colors">
                            <td class="p-3 text-slate-500 dark:text-slate-400 whitespace-nowrap tabular-nums">{{ $log->created_at->format('d/m/Y H:i:s') }}</td>
                            <td class="p-3 font-bold text-[#0284c7]">{{ $log->tool }}</td>
                            <td class="p-3">
                                <span class="px-2 py-0.5 rounded text-[11px] bg-black/5 dark:bg-white/10 text-slate-700 dark:text-slate-300">
                                    {{ $log->provider ?? 'unknown' }}
                                </span>
                            </td>
                            <td class="p-3">
                                @if($log->result_status === 'SUCCESS')
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-400 border border-emerald-200/80">SUCCESS</span>
                                @else
                                    <span class="px-2 py-0.5 rounded-full text-[11px] font-bold bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-400 border border-rose-200/80">{{ $log->result_status ?? 'FAIL' }}</span>
                                @endif
                            </td>
                            <td class="p-3 text-slate-600 dark:text-slate-400 truncate max-w-xs font-sans text-[11px]">
                                {{ json_encode($log->args) }}
                            </td>
                        </tr>
                        @empty
                        <tr>
                            <td colspan="5" class="p-6 text-center text-slate-400 dark:text-slate-500 font-sans">
                                Belum ada log pemanggilan tool.
                            </td>
                        </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
        </div>

    </div>

    <!-- TAB 3: PANDUAN KONEKSI KLIEN AI -->
    <div x-show="activeTab === 'guide'" class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 sm:p-6 border border-black/[0.06] dark:border-white/[0.08] space-y-6">
        <div>
            <h2 class="text-sm font-bold text-slate-900 dark:text-white flex items-center gap-2">
                <i data-lucide="plug-2" class="w-4 h-4 text-[#0284c7]" aria-hidden="true"></i>
                <span>Cara Menghubungkan Klien AI ke GENIE MCP Server</span>
            </h2>
            <p class="text-xs text-slate-500 dark:text-slate-400 mt-1">Pilih platform AI yang Anda gunakan di bawah untuk melihat konfigurasi siap salin.</p>
        </div>

        <!-- Token Selector / Custom Token Input -->
        <div class="p-4 rounded-2xl bg-black/[0.02] dark:bg-white/[0.03] border border-black/[0.06] dark:border-white/[0.06] flex flex-col sm:flex-row sm:items-center justify-between gap-3">
            <div class="flex-1">
                <label for="mcp_guide_token" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                    Token Akses yang Digunakan dalam Cuplikan Kode:
                </label>
                <input id="mcp_guide_token"
                       type="text" 
                       x-model="customToken" 
                       placeholder="genie_mcp_live_... (atau buat baru di tab Kunci Akses)" 
                       class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#1C1C1E] text-slate-900 dark:text-white font-mono text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>
            @can('setting.manage')
            <div class="shrink-0 flex items-end">
                <button type="button" 
                        @click="activeTab = 'tokens'; showTokenModal = true" 
                        class="btn-apple-filled text-xs px-3.5 py-2 inline-flex items-center gap-1.5 shrink-0 cursor-pointer">
                    <i data-lucide="plus" class="w-3.5 h-3.5"></i>
                    <span>Buat Kunci Baru</span>
                </button>
            </div>
            @endcan
        </div>

        <!-- Client Selector Tabs -->
        <div class="flex border-b border-black/[0.06] dark:border-white/[0.06] gap-2 overflow-x-auto">
            <button type="button" 
                    @click="activeProvider = 'chatgpt'" 
                    :class="activeProvider === 'chatgpt' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer flex items-center gap-1.5">
                <span>ChatGPT / Remote Connector</span>
                <span class="px-1.5 py-0.5 rounded text-[11px] bg-[#0284c7]/15 text-[#0284c7] font-bold">Streamable HTTP</span>
            </button>
            <button type="button" 
                    @click="activeProvider = 'claude'" 
                    :class="activeProvider === 'claude' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer">
                Claude Desktop
            </button>
            <button type="button" 
                    @click="activeProvider = 'cursor'" 
                    :class="activeProvider === 'cursor' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer">
                Cursor IDE
            </button>
            <button type="button" 
                    @click="activeProvider = 'antigravity'" 
                    :class="activeProvider === 'antigravity' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer">
                Google Antigravity AI
            </button>
            <button type="button" 
                    @click="activeProvider = 'python'" 
                    :class="activeProvider === 'python' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer">
                Python Script
            </button>
            <button type="button" 
                    @click="activeProvider = 'curl'" 
                    :class="activeProvider === 'curl' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer">
                cURL CLI
            </button>
            <button type="button" 
                    @click="activeProvider = 'stdio'" 
                    :class="activeProvider === 'stdio' ? 'border-[#0284c7] text-[#0284c7] font-bold' : 'border-transparent text-slate-400 hover:text-slate-700 dark:hover:text-slate-200'"
                    class="px-3 py-2 text-xs border-b-2 font-medium cursor-pointer flex items-center gap-1.5">
                <span>STDIO Local (CLI)</span>
                <span class="px-1.5 py-0.5 rounded text-[11px] bg-emerald-500/15 text-emerald-600 dark:text-emerald-400 font-bold">Baru</span>
            </button>
        </div>

        <!-- ChatGPT / Custom Remote Connector Guide -->
        <div x-show="activeProvider === 'chatgpt'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400 space-y-1.5">
                <p>Untuk <strong>ChatGPT Custom Connector</strong> atau remote MCP client (Streamable HTTP <code>2025-03-26</code> / <code>2025-06-18</code>) yang tidak mendukung custom HTTP header manual:</p>
                <ol class="list-decimal list-inside space-y-1">
                    <li>Jika sebelumnya konektor gagal dengan <code>status 405</code> atau error sign-in, <strong>hapus konektor lama terlebih dahulu</strong> lalu tambahkan ulang.</li>
                    <li>Masukkan <strong>MCP Server URL</strong> di bawah ini dengan format <code class="font-mono">{{ $connectEndpointBase ?? url('/api/mcp/connect') }}/&lt;token&gt;</code> (jangan pakai <code>?token=</code> di production karena parameter query token diblokir demi keamanan log proxy).</li>
                    <li>Pada pilihan <strong>Authentication</strong>, pilih <strong>No authentication</strong> karena token akses RBAC GENIE sudah terikat aman pada URL konektor di bawah.</li>
                </ol>
            </div>
            <div class="p-3.5 bg-black/[0.02] dark:bg-white/[0.04] rounded-2xl border border-black/[0.06] dark:border-white/[0.06] font-mono text-xs text-slate-800 dark:text-white flex items-center justify-between gap-3">
                <span class="break-all" x-text="connectUrl()"></span>
                <button type="button" 
                        @click="copyToClipboard(connectUrl(), 'URL ChatGPT Remote Connector disalin!')" 
                        class="text-[#0284c7] hover:underline font-bold cursor-pointer shrink-0">
                    Salin URL
                </button>
            </div>
            <div class="text-[11px] text-slate-500 dark:text-slate-400">
                Untuk klien yang mendukung header HTTP kustom, gunakan endpoint standar <code class="font-mono text-slate-700 dark:text-slate-300" x-text="streamableEndpointUrl"></code> dengan header <code class="font-mono text-slate-700 dark:text-slate-300">Authorization: Bearer &lt;token&gt;</code>.
            </div>
        </div>

        <!-- Claude Desktop Guide -->
        <div x-show="activeProvider === 'claude'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400">
                Tambahkan konfigurasi berikut ke file <code>claude_desktop_config.json</code> Anda (lokasi: <code>%APPDATA%\Claude\claude_desktop_config.json</code> di Windows):
            </div>
            <div class="relative">
                <pre class="bg-slate-950 text-sky-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                     x-text="mcpClientConfigJson()"></pre>
                <button type="button"
                        @click="copyToClipboard(mcpClientConfigJson(), 'Konfigurasi Claude Desktop disalin!')"
                        class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="copy" class="w-3 h-3"></i>
                    <span>Salin JSON</span>
                </button>
            </div>
        </div>

        <!-- Cursor IDE Guide -->
        <div x-show="activeProvider === 'cursor'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400">
                Buka <strong>Cursor Settings &rarr; Features &rarr; MCP Servers</strong>, lalu tambahkan server baru bertipe <strong>SSE</strong>:
            </div>
            <div class="relative">
                <pre class="bg-slate-950 text-emerald-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                     x-text="mcpClientConfigJson()"></pre>
                <button type="button"
                        @click="copyToClipboard(mcpClientConfigJson(), 'Konfigurasi Cursor disalin!')"
                        class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="copy" class="w-3 h-3"></i>
                    <span>Salin JSON</span>
                </button>
            </div>
        </div>

        <!-- Antigravity AI Guide -->
        <div x-show="activeProvider === 'antigravity'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400">
                Server MCP GENIE mendukung Model Context Protocol Streamable HTTP (<code>2025-06-18</code> / <code>2025-03-26</code> / <code>2024-11-05</code>). Gunakan URL konektor bertoken di bawah ini (aman di production tanpa <code>?token=</code>) atau endpoint standar <code class="font-mono" x-text="streamableEndpointUrl"></code> dengan header <code>Authorization: Bearer</code>:
            </div>
            <div class="p-3.5 bg-black/[0.02] dark:bg-white/[0.04] rounded-2xl border border-black/[0.06] dark:border-white/[0.06] font-mono text-xs text-slate-800 dark:text-white flex items-center justify-between gap-3">
                <span class="break-all" x-text="connectUrl()"></span>
                <button type="button" 
                        @click="copyToClipboard(connectUrl(), 'URL Connector MCP disalin!')" 
                        class="text-[#0284c7] hover:underline font-bold cursor-pointer shrink-0">
                    Salin URL
                </button>
            </div>
        </div>

        <!-- Python Script Guide -->
        <div x-show="activeProvider === 'python'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400">
                Contoh memanggil tool MCP via Python Requests dengan Bearer Token:
            </div>
            <div class="relative">
                <pre class="bg-slate-950 text-indigo-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                     x-text="pythonSnippet()"></pre>
                <button type="button"
                        @click="copyToClipboard(pythonSnippet(), 'Kode Python disalin!')"
                        class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="copy" class="w-3 h-3"></i>
                    <span>Salin Kode</span>
                </button>
            </div>
        </div>

        <!-- cURL Guide -->
        <div x-show="activeProvider === 'curl'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400">
                Contoh request cURL CLI:
            </div>
            <div class="relative">
                <pre class="bg-slate-950 text-amber-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                     x-text="curlSnippet()"></pre>
                <button type="button"
                        @click="copyToClipboard(curlSnippet(), 'cURL command disalin!')"
                        class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="copy" class="w-3 h-3"></i>
                    <span>Salin cURL</span>
                </button>
            </div>
        </div>

        <!-- STDIO Local CLI Guide -->
        <div x-show="activeProvider === 'stdio'" class="space-y-4">
            <div class="text-xs text-slate-600 dark:text-slate-400 space-y-1">
                <p>Hubungkan Claude Desktop, Cursor, Antigravity, atau agent lokal langsung lewat <strong>STDIO Transport</strong> tanpa membuka port HTTP publik:</p>
                <p class="font-mono text-[11px] text-slate-700 dark:text-slate-300">php artisan mcp:serve --token=<span x-text="getToken()"></span></p>
            </div>
            <div class="relative">
                <pre class="bg-slate-950 text-emerald-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                     x-text="stdioConfigJson()"></pre>
                <button type="button"
                        @click="copyToClipboard(stdioConfigJson(), 'Konfigurasi MCP STDIO disalin!')"
                        class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                    <i data-lucide="copy" class="w-3 h-3"></i>
                    <span>Salin STDIO JSON</span>
                </button>
            </div>
            <div class="space-y-2">
                <div class="text-xs font-semibold text-slate-700 dark:text-slate-300">
                    Contoh JSON-RPC Kelola PIB / PEB &amp; Pencocokan HS Produk (<code>customs_manage_bc20</code> / <code>customs_manage_bc30</code> / <code>customs_match_product_hs</code>):
                </div>
                <div class="relative">
                    <pre class="bg-slate-950 text-sky-300 p-4 rounded-2xl text-xs font-mono overflow-x-auto"
                         x-text="pibPebExampleSnippet()"></pre>
                    <button type="button"
                            @click="copyToClipboard(pibPebExampleSnippet(), 'Contoh PIB/PEB MCP disalin!')"
                            class="absolute top-3 right-3 px-3 py-1.5 rounded-lg bg-slate-800 hover:bg-slate-700 text-white text-[11px] font-semibold transition-colors cursor-pointer flex items-center gap-1.5">
                        <i data-lucide="copy" class="w-3 h-3"></i>
                        <span>Salin JSON-RPC</span>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- TAB 4: KATALOG TOOL MCP -->
    <div x-show="activeTab === 'tools'" class="space-y-4">
        <!-- Filter Bar & Search -->
        <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-4 border border-black/[0.06] dark:border-white/[0.08] flex flex-col md:flex-row md:items-center justify-between gap-3">
            <div class="flex items-center gap-1.5 overflow-x-auto pb-1 md:pb-0">
                <button type="button" 
                        @click="toolCategory = 'ALL'" 
                        :class="toolCategory === 'ALL' ? 'btn-apple-filled' : 'btn-apple-gray'"
                        class="px-3 py-1.5 rounded-xl text-xs font-medium transition-colors shrink-0 cursor-pointer">
                    Semua ({{ count($tools) }})
                </button>
                @php
                    $categories = collect($tools)->pluck('category')->filter()->unique()->values();
                @endphp
                @foreach($categories as $cat)
                <button type="button" 
                        @click="toolCategory = '{{ $cat }}'" 
                        :class="toolCategory === '{{ $cat }}' ? 'btn-apple-filled' : 'btn-apple-gray'"
                        class="px-3 py-1.5 rounded-xl text-xs font-medium transition-colors shrink-0 cursor-pointer">
                    {{ $cat }}
                </button>
                @endforeach
            </div>
            <div class="w-full md:w-64">
                <input type="text" 
                       x-model="toolSearch" 
                       aria-label="Cari tool MCP"
                       placeholder="Cari tool MCP..." 
                       class="w-full min-h-[44px] sm:min-h-[36px] px-3.5 py-1.5 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
            </div>
        </div>

        <!-- Tool Cards Grid -->
        <div class="grid grid-cols-1 md:grid-cols-2 gap-4">
            @foreach($tools as $tool)
                @php
                    $cat = $tool['category'] ?? 'General';
                    $name = $tool['name'];
                @endphp
                <div x-show="(toolCategory === 'ALL' || toolCategory === '{{ $cat }}') && ('{{ strtolower($name) }}'.includes(toolSearch.toLowerCase()) || '{{ strtolower($tool['description']) }}'.includes(toolSearch.toLowerCase()))"
                     class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-5 border border-black/[0.06] dark:border-white/[0.08] flex flex-col justify-between hover:border-[#0284c7]/40 transition-colors">
                    <div>
                        <div class="flex items-center justify-between mb-2">
                            <span class="font-mono font-bold text-[#0284c7] text-sm bg-[#0284c7]/10 px-2.5 py-0.5 rounded-lg border border-[#0284c7]/20">
                                {{ $tool['name'] }}
                            </span>
                            <span class="text-[11px] px-2 py-0.5 rounded-md font-semibold bg-black/5 dark:bg-white/10 text-slate-600 dark:text-slate-400">
                                {{ $cat }}
                            </span>
                        </div>
                        <p class="text-xs text-slate-600 dark:text-slate-400 leading-relaxed mb-3">
                            {{ $tool['description'] }}
                        </p>
                    </div>
                    <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between">
                        @php
                            $schemaProps = (array) ($tool['inputSchema']['properties'] ?? []);
                        @endphp
                        <div class="flex flex-wrap gap-1 font-mono text-[11px]">
                            @if(!empty($schemaProps))
                                @foreach($schemaProps as $propName => $prop)
                                    <span class="px-2 py-0.5 bg-black/5 dark:bg-white/10 rounded text-slate-700 dark:text-slate-300">
                                        {{ $propName }} ({{ $prop['type'] ?? 'any' }})
                                    </span>
                                @endforeach
                            @else
                                <span class="text-slate-400 dark:text-slate-500 italic text-[11px] font-sans">Tanpa parameter wajib</span>
                            @endif
                        </div>
                        <button type="button" 
                                @click="copyToClipboard('{{ $tool['name'] }}', 'Nama tool disalin!')" 
                                class="text-[11px] text-[#0284c7] hover:underline font-semibold shrink-0 cursor-pointer">
                            Salin Nama
                        </button>
                    </div>
                </div>
            @endforeach
        </div>
    </div>

    <!-- MODAL POPUP: BUAT KUNCI AKSES MCP BARU (Apple HIG Dialog) -->
    <div x-show="showTokenModal" 
         @keydown.escape.window="showTokenModal = false"
         role="dialog"
         aria-modal="true"
         aria-label="Buat Token Akses MCP Baru"
         x-cloak
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6"
         x-transition:enter="transition ease-out duration-200"
         x-transition:enter-start="opacity-0 scale-95"
         x-transition:enter-end="opacity-100 scale-100"
         x-transition:leave="transition ease-in duration-150"
         x-transition:leave-start="opacity-100 scale-100"
         x-transition:leave-end="opacity-0 scale-95">
        <div @click="showTokenModal = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        
        <div class="relative z-10 w-full app-modal-dialog max-h-[92vh] overflow-y-auto bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] p-6 pb-24 sm:p-7 sm:pb-7 shadow-2xl border border-black/10 dark:border-white/10 space-y-5">
            
            <div class="flex items-center justify-between pb-3 border-b border-black/[0.06] dark:border-white/[0.06]">
                <div class="flex items-center gap-2.5">
                    <div class="w-9 h-9 rounded-xl bg-[#0284c7]/10 text-[#0284c7] flex items-center justify-center text-base font-bold">
                        <i data-lucide="key" class="w-4 h-4" aria-hidden="true"></i>
                    </div>
                    <div>
                        <h3 class="text-base font-bold text-slate-900 dark:text-white">Buat Token Akses MCP Baru</h3>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400">Konfigurasikan peran, izin CRUD, dan otoritas persetujuan (Approval) untuk AI Agent Anda.</p>
                    </div>
                </div>
                <button type="button" @click="showTokenModal = false" aria-label="Tutup Modal Buat Token" class="btn-apple-plain p-2 rounded-lg text-slate-400 hover:text-slate-600 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4" aria-hidden="true"></i>
                </button>
            </div>

            @can('setting.manage')
            <form action="{{ route('settings.mcp.tokens.store') }}" method="POST" class="space-y-4">
                @csrf

                <!-- Nama Token -->
                <div>
                    <label for="mcp_token_name" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                        Nama Token / Identitas Klien <span class="text-rose-500">*</span>
                    </label>
                    <input id="mcp_token_name"
                           type="text" 
                           name="name" 
                           required 
                           placeholder="Contoh: Claude Desktop - Impor Samarinda, Cursor IDE Tim AI, Production Agent"
                           class="w-full min-h-[44px] sm:min-h-[38px] px-3.5 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-black/[0.02] dark:bg-white/[0.04] text-slate-900 dark:text-white text-xs focus:ring-2 focus:ring-[#0284c7] focus:outline-none">
                </div>

                <!-- Provider & Expiry Grid -->
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-3">
                    <div>
                        <label for="mcp_provider_hint" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Aplikasi / Provider Hint
                        </label>
                        <select id="mcp_provider_hint" name="provider_hint" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:ring-2 focus:ring-[#0284c7]">
                            <option value="all">Universal (Semua Klien)</option>
                            <option value="claude">Claude Desktop</option>
                            <option value="cursor">Cursor IDE</option>
                            <option value="antigravity">Google Antigravity AI</option>
                            <option value="openai">OpenAI / ChatGPT</option>
                            <option value="gemini">Google Gemini</option>
                            <option value="python">Python / Automasi Script</option>
                            <option value="custom">Custom Client</option>
                        </select>
                    </div>

                    <div>
                        <label for="mcp_expires_in" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Masa Berlaku Token
                        </label>
                        <select id="mcp_expires_in" name="expires_in" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:ring-2 focus:ring-[#0284c7]">
                            <option value="never">Permanen (Tidak Pernah Kedaluwarsa)</option>
                            <option value="30_days">30 Hari</option>
                            <option value="90_days">90 Hari</option>
                            <option value="1_year">1 Tahun</option>
                        </select>
                    </div>
                </div>

                @if(auth()->user()?->isSuperAdmin() && isset($assignableUsers) && $assignableUsers->isNotEmpty())
                    <div>
                        <label for="mcp_target_user_id" class="block text-xs font-semibold text-slate-700 dark:text-slate-300 mb-1">
                            Ikat Token ke Akun / Role RBAC Pengguna (Opsional)
                        </label>
                        <select id="mcp_target_user_id" name="target_user_id" class="w-full min-h-[44px] sm:min-h-[38px] px-3 py-2 rounded-xl border border-black/10 dark:border-white/10 bg-white dark:bg-[#2C2C2E] text-slate-900 dark:text-white text-xs font-semibold focus:ring-2 focus:ring-[#0284c7]">
                            <option value="">Akun Saya Sendiri ({{ auth()->user()->name }} - SuperAdmin / Owner)</option>
                            @foreach($assignableUsers as $u)
                                @if($u->id !== auth()->id())
                                    <option value="{{ $u->id }}">
                                        {{ $u->name }}@if($u->roles->isNotEmpty()) — Role: {{ $u->roles->pluck('code')->implode(', ') }}@endif
                                    </option>
                                @endif
                            @endforeach
                        </select>
                        <p class="text-[11px] text-slate-500 dark:text-slate-400 mt-1">
                            Jika diikat ke akun staf/role tertentu, token otomatis mewarisi batasan izin RBAC role tersebut sekaligus scope di bawah.
                        </p>
                    </div>
                @endif

                <!-- Hak Akses & Matriks Izin Granular (RBAC Selector) -->
                <div>
                    <div class="flex items-center justify-between mb-1.5">
                        <span id="mcp_scope_matrix_label" class="block text-xs font-bold text-slate-800 dark:text-white">
                            Matriks Hak Akses & Otoritas MCP (Granular RBAC)
                        </span>
                        <span class="text-[11px] text-slate-500 dark:text-slate-400 font-mono" x-text="selectedScopes.includes('*') ? 'Semua Hak Akses (Administrator)' : selectedScopes.length + ' Izin Dipilih'"></span>
                    </div>

                    <!-- Preset Akses Cepat -->
                    <div class="flex flex-wrap gap-1.5 mb-2.5">
                        <button type="button" 
                                @click="setScopePreset('admin')"
                                :class="selectedScopes.includes('*') ? 'btn-apple-filled' : 'btn-apple-gray'"
                                class="px-2.5 py-1 text-[11px] font-semibold cursor-pointer">
                            Full Admin (*)
                        </button>
                        <button type="button" 
                                @click="setScopePreset('ops')"
                                :class="!selectedScopes.includes('*') && selectedScopes.includes('customs:create') && !selectedScopes.includes('finance:approve') ? 'btn-apple-filled' : 'btn-apple-gray'"
                                class="px-2.5 py-1 text-[11px] font-semibold cursor-pointer">
                            Operasional & Kepabeanan
                        </button>
                        <button type="button" 
                                @click="setScopePreset('finance')"
                                :class="!selectedScopes.includes('*') && selectedScopes.includes('finance:approve') ? 'btn-apple-filled' : 'btn-apple-gray'"
                                class="px-2.5 py-1 text-[11px] font-semibold cursor-pointer">
                            Keuangan & Approval
                        </button>
                        <button type="button" 
                                @click="setScopePreset('readonly')"
                                :class="!selectedScopes.includes('*') && selectedScopes.includes('approval:read') && !selectedScopes.includes('customs:create') ? 'btn-apple-filled' : 'btn-apple-gray'"
                                class="px-2.5 py-1 text-[11px] font-semibold cursor-pointer">
                            Auditor (Read-Only)
                        </button>
                    </div>

                    <!-- Daftar Checkbox Granular -->
                    <div role="group" aria-labelledby="mcp_scope_matrix_label" class="p-4 bg-black/[0.02] dark:bg-white/[0.03] rounded-2xl border border-black/[0.06] dark:border-white/[0.06] space-y-3.5 max-h-64 overflow-y-auto">
                        <!-- Akses Penuh Wildcard -->
                        <div class="pb-2.5 border-b border-black/[0.06] dark:border-white/[0.06]">
                            <label class="flex items-center gap-2.5 text-xs font-bold text-slate-900 dark:text-white cursor-pointer">
                                <input type="checkbox" 
                                       name="scope_roles[]" 
                                       value="*" 
                                       :checked="selectedScopes.includes('*')"
                                       @change="toggleScope('*')"
                                       class="rounded text-[#0284c7] focus:ring-[#0284c7] w-4 h-4">
                                <span class="flex-1">
                                    <span class="text-[#0284c7] font-bold">* (Akses Penuh Seluruh 27 Tools ERP, CRUD & Approvals)</span>
                                    <span class="block text-[11px] font-normal text-slate-500 dark:text-slate-400">Mencakup eksekusi instruksi apa pun yang didukung oleh server GENIE.</span>
                                </span>
                            </label>
                        </div>

                        <!-- 1. Persetujuan & Tata Kelola (Governance) -->
                        <div class="space-y-1.5">
                            <span class="text-[11px] font-bold tracking-normal text-purple-700 dark:text-purple-400 flex items-center gap-1.5">
                                <i data-lucide="scale" class="w-3.5 h-3.5 shrink-0"></i>
                                <span>Persetujuan & Tata Kelola Sistem (Governance)</span>
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="governance:approve" 
                                           :checked="isScopeChecked('governance:approve')" @change="toggleScope('governance:approve')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-purple-700 dark:text-purple-400">governance:approve</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Otoritas Menyetujui/Menolak Aksi (Customs, Bills, Advances, Proposals)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="governance:delete" 
                                           :checked="isScopeChecked('governance:delete')" @change="toggleScope('governance:delete')"
                                           class="rounded text-rose-600 focus:ring-rose-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-rose-600 dark:text-rose-400">governance:delete</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Otoritas Void / Menghapus Rekaman Data (Shipment, Invoice, Bill)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors sm:col-span-2">
                                    <input type="checkbox" name="scope_roles[]" value="approval:read" 
                                           :checked="isScopeChecked('approval:read')" @change="toggleScope('approval:read')"
                                           class="rounded text-[#0284c7] focus:ring-[#0284c7] mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-slate-800 dark:text-white">approval:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Melihat daftar antrean yang menunggu persetujuan tim</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 2. Kepabeanan & CEISA 4.0 -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-[#0284c7] flex items-center gap-1">
                                Kepabeanan & CEISA 4.0 (Customs)
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:read" 
                                           :checked="isScopeChecked('customs:read')" @change="toggleScope('customs:read')"
                                           class="rounded text-[#0284c7] focus:ring-[#0284c7] mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>customs:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Cek Pos Tarif BTKI, Kurs Pajak & Status CEISA</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:create" 
                                           :checked="isScopeChecked('customs:create')" @change="toggleScope('customs:create')"
                                           class="rounded text-[#0284c7] focus:ring-[#0284c7] mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>customs:create</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Parse Packing List &amp; Buat/Ubah Draft PIB (BC 2.0) &amp; PEB (BC 3.0)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:write" 
                                           :checked="isScopeChecked('customs:write')" @change="toggleScope('customs:write')"
                                           class="rounded text-[#0284c7] focus:ring-[#0284c7] mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>customs:write</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Edit/Update PIB &amp; PEB, Item Barang (Seri), &amp; Terapkan HS Code</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:submit" 
                                           :checked="isScopeChecked('customs:submit')" @change="toggleScope('customs:submit')"
                                           class="rounded text-indigo-600 focus:ring-indigo-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-indigo-700 dark:text-indigo-400">customs:submit</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Dinonaktifkan di MCP — kirim ke CEISA wajib dilakukan manual melalui Web GENIE</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:delete"
                                           :checked="isScopeChecked('customs:delete')" @change="toggleScope('customs:delete')"
                                           class="rounded text-rose-600 focus:ring-rose-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-rose-600 dark:text-rose-400">customs:delete</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Hapus Draft PIB/PEB yang Belum Billing</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="customs:approve" 
                                           :checked="isScopeChecked('customs:approve')" @change="toggleScope('customs:approve')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-purple-700 dark:text-purple-400">customs:approve</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Approval Final Deklarasi Pabean Siap Submit</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 3. Operasional Pengapalan (P01) -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-emerald-600 dark:text-emerald-400 flex items-center gap-1">
                                Operasional Pengapalan & Ekspedisi
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="shipment:read" 
                                           :checked="isScopeChecked('shipment:read')" @change="toggleScope('shipment:read')"
                                           class="rounded text-emerald-600 focus:ring-emerald-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>shipment:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Proyek Pengapalan, B/L & Kontainer</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="shipment:create" 
                                           :checked="isScopeChecked('shipment:create')" @change="toggleScope('shipment:create')"
                                           class="rounded text-emerald-600 focus:ring-emerald-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>shipment:create</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Buat Proyek Shipment & Booking Kargo Baru</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="shipment:update" 
                                           :checked="isScopeChecked('shipment:update')" @change="toggleScope('shipment:update')"
                                           class="rounded text-emerald-600 focus:ring-emerald-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>shipment:update</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Update Status Milestone & Timeline</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="shipment:delete" 
                                           :checked="isScopeChecked('shipment:delete')" @change="toggleScope('shipment:delete')"
                                           class="rounded text-rose-600 focus:ring-rose-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-rose-600 dark:text-rose-400">shipment:delete</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Hapus / Batalkan Proyek Pengapalan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 4. DO & Traffic Pelabuhan -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-amber-600 dark:text-amber-400 flex items-center gap-1">
                                Delivery Order (DO) & Armada Truk
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="do:read"
                                           :checked="isScopeChecked('do:read')" @change="toggleScope('do:read')"
                                           class="rounded text-amber-600 focus:ring-amber-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>do:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Cek Status &amp; Masa Berlaku DO (Read-Only)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="do:manage" 
                                           :checked="isScopeChecked('do:manage')" @change="toggleScope('do:manage')"
                                           class="rounded text-amber-600 focus:ring-amber-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>do:manage</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Kelola Release DO, Free-Time & SP2 Pelayaran</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="traffic:read" 
                                           :checked="isScopeChecked('traffic:read')" @change="toggleScope('traffic:read')"
                                           class="rounded text-amber-600 focus:ring-amber-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>traffic:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Monitoring Kontainer di Lapangan & Gate Out</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors sm:col-span-2">
                                    <input type="checkbox" name="scope_roles[]" value="traffic:update" 
                                           :checked="isScopeChecked('traffic:update')" @change="toggleScope('traffic:update')"
                                           class="rounded text-amber-600 focus:ring-amber-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>traffic:update</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Penugasan Armada Truk & Sopir Lapangan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 5. Keuangan, Billing & Pajak -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-purple-600 dark:text-purple-400 flex items-center gap-1">
                                Keuangan, Billing & Perpajakan
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="finance:read" 
                                           :checked="isScopeChecked('finance:read')" @change="toggleScope('finance:read')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>finance:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Rekap Keuangan & Mutasi Rekening Bank</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="finance:create" 
                                           :checked="isScopeChecked('finance:create')" @change="toggleScope('finance:create')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>finance:create</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Buat Invoice Klien &amp; Tagihan Vendor AP</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="finance:pay"
                                           :checked="isScopeChecked('finance:pay')" @change="toggleScope('finance:pay')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>finance:pay</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Catat Pelunasan Invoice &amp; Pembayaran Vendor Bill</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="finance:approve" 
                                           :checked="isScopeChecked('finance:approve')" @change="toggleScope('finance:approve')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-purple-700 dark:text-purple-400">finance:approve</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Persetujuan Tagihan Vendor & Biaya Operasional</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="finance:delete" 
                                           :checked="isScopeChecked('finance:delete')" @change="toggleScope('finance:delete')"
                                           class="rounded text-rose-600 focus:ring-rose-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-rose-600 dark:text-rose-400">finance:delete</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Void / Hapus Invoice Klien & Tagihan Vendor</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="accounting:read" 
                                           :checked="isScopeChecked('accounting:read')" @change="toggleScope('accounting:read')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>accounting:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Laporan Laba Rugi (P&L) & Margin Pekerjaan</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="tax:read" 
                                           :checked="isScopeChecked('tax:read')" @change="toggleScope('tax:read')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>tax:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Rekap Faktur Pajak PPN 1.1% & PPh 23</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 6. CRM & HRM -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-teal-600 dark:text-teal-400 flex items-center gap-1">
                                CRM, Notifikasi WhatsApp & Kepegawaian (HRM)
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="crm:read" 
                                           :checked="isScopeChecked('crm:read')" @change="toggleScope('crm:read')"
                                           class="rounded text-teal-600 focus:ring-teal-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>crm:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Database Klien & Kontak PIC</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="crm:communicate" 
                                           :checked="isScopeChecked('crm:communicate')" @change="toggleScope('crm:communicate')"
                                           class="rounded text-teal-600 focus:ring-teal-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>crm:communicate</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Kirim Notifikasi WhatsApp Status Kargo</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="crm:sales" 
                                           :checked="isScopeChecked('crm:sales')" @change="toggleScope('crm:sales')"
                                           class="rounded text-teal-600 focus:ring-teal-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>crm:sales</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Sales Tracking GPS &amp; Target Kinerja Sales</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="hrm:read" 
                                           :checked="isScopeChecked('hrm:read')" @change="toggleScope('hrm:read')"
                                           class="rounded text-teal-600 focus:ring-teal-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>hrm:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Presensi GPS Lapangan &amp; Analitik SDM (Tanpa Payroll)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="hrm:payroll"
                                           :checked="isScopeChecked('hrm:payroll')" @change="toggleScope('hrm:payroll')"
                                           class="rounded text-teal-600 focus:ring-teal-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>hrm:payroll</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Rekap Payroll &amp; Gaji Karyawan</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="hrm:approve" 
                                           :checked="isScopeChecked('hrm:approve')" @change="toggleScope('hrm:approve')"
                                           class="rounded text-purple-600 focus:ring-purple-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong class="text-purple-700 dark:text-purple-400">hrm:approve</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Approval Cuti &amp; Kasbon Karyawan</span>
                                    </span>
                                </label>
                            </div>
                        </div>

                        <!-- 7. Master Data, Project, Kalender, Aset & Pengaturan -->
                        <div class="space-y-1.5 pt-2 border-t border-black/[0.06] dark:border-white/[0.06]">
                            <span class="text-[11px] font-bold tracking-normal text-slate-600 dark:text-slate-300 flex items-center gap-1">
                                Master Data, Project, Kalender, Aset &amp; Pengaturan
                            </span>
                            <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 text-xs">
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="master:read"
                                           :checked="isScopeChecked('master:read')" @change="toggleScope('master:read')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>master:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Baca Master Data (Klien, Vendor, COA, Bank, Tarif)</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="master:write"
                                           :checked="isScopeChecked('master:write')" @change="toggleScope('master:write')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>master:write</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Buat/Ubah/Hapus Master Data Dinamis</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="project:read"
                                           :checked="isScopeChecked('project:read')" @change="toggleScope('project:read')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>project:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Proyek Internal &amp; To-Do List</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="project:write"
                                           :checked="isScopeChecked('project:write')" @change="toggleScope('project:write')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>project:write</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Kelola Proyek &amp; Status Tugas To-Do</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="calendar:read"
                                           :checked="isScopeChecked('calendar:read')" @change="toggleScope('calendar:read')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>calendar:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Agenda &amp; Kalender Operasional</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="asset:read"
                                           :checked="isScopeChecked('asset:read')" @change="toggleScope('asset:read')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>asset:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Lihat Daftar &amp; Ringkasan Aset Perusahaan</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="settings:read"
                                           :checked="isScopeChecked('settings:read')" @change="toggleScope('settings:read')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>settings:read</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Baca Parameter Pengaturan &amp; Status AI</span>
                                    </span>
                                </label>
                                <label class="flex items-start gap-2 cursor-pointer p-1.5 rounded-lg hover:bg-black/[0.02] dark:hover:bg-white/[0.04] transition-colors">
                                    <input type="checkbox" name="scope_roles[]" value="settings:write"
                                           :checked="isScopeChecked('settings:write')" @change="toggleScope('settings:write')"
                                           class="rounded text-slate-600 focus:ring-slate-500 mt-0.5">
                                    <span class="text-[11px] text-slate-700 dark:text-slate-300">
                                        <strong>settings:write</strong>
                                        <span class="block text-[11px] text-slate-500 dark:text-slate-400">Ubah Parameter Konfigurasi Sistem (Allowlist)</span>
                                    </span>
                                </label>
                            </div>
                        </div>
                    </div>
                    <p x-show="selectedScopes.length === 0" x-cloak class="text-[11px] text-rose-600 dark:text-rose-400 font-medium mt-1.5">
                        Pilih minimal 1 izin hak akses agar token dapat dibuat.
                    </p>
                </div>

                <!-- Footer Buttons -->
                <div class="pt-3 border-t border-black/[0.06] dark:border-white/[0.06] flex items-center justify-end gap-2">
                    <button type="button" 
                            @click="showTokenModal = false" 
                            class="btn-apple-gray px-4 py-2 text-xs">
                        Batal
                    </button>
                    <button type="submit"
                            :disabled="selectedScopes.length === 0"
                            class="btn-apple-filled px-5 py-2 text-xs disabled:opacity-50" 
                            class="btn-apple-filled px-5 py-2.5 text-xs">
                        Generate Token Akses &rarr;
                    </button>
                </div>
            </form>
            @endcan
        </div>
    </div>

</div>
@endsection

@extends('layouts.app')

@section('title', 'Wizard Edit BC 2.0 (PIB) - ' . $bc20->nomor_aju)

@section('content')
@php
    $initialKmkInfo = $activeKurs ? [
        'nomor_kmk' => $activeKurs['nomor_kmk'] ?? 'KMK-NDPBM',
        'periode' => trim(($activeKurs['tanggal_mulai'] ?? '') . ' s/d ' . ($activeKurs['tanggal_selesai'] ?? ''), ' /sd'),
    ] : [
        'nomor_kmk' => 'KMK-NDPBM',
        'periode' => '',
    ];
    $initialComplianceData = $initialCompliance ?? [
        'valid' => true,
        'score' => 100,
        'errors' => [],
        'warnings' => [],
        'reconciliation' => [],
    ];
    $wizardAiOptions = $aiOptions ?? [
        'configured' => false,
        'default_model' => config('ai.default_model', 'ag/gemini-3.8-flash-high'),
        'models' => [],
    ];
@endphp
@push('styles')
<script src="{{ asset('vendor/pdfjs/pdf.min.js') }}"></script>
<script>
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}";
    }
</script>
<script src="{{ asset('js/wizard-pdf-highlighter.js') }}"></script>
@endpush
<script>
window.bc20WizardManager = function bc20WizardManager() {
    const initialWizard = @json($wizardState);
    const initialFiles = @json($previewFiles);
    const docLabels = @json($refOptions['kode_dokumen']);
    const docGroups = @json($refOptions['kode_dokumen_groups'] ?? \App\Models\CeisaReference::groupedDokumenCatalog());
    const docPlacementMap = @json($refOptions['kode_dokumen_placement'] ?? []);
    const satuanCiplHints = @json($refOptions['satuan_cipl_hints'] ?? \App\Models\CeisaReference::satuanCiplHintMap());
    const initialCompliance = @json($initialComplianceData);
    const initialKmkInfo = @json($initialKmkInfo);
    const aiOptions = @json($wizardAiOptions);

    // Non-reactive raw PDF.js instances (bypasses Alpine's ES Proxy wrapping to avoid private member #d errors)
    let rawPdfDoc = null;
    let currentRenderTask = null;
    let lastPdfPage = null;
    let lastPdfViewport = null;
    let pdfWaitAttempts = 0;

    return {
        activeStep: 1,
        editorMode: 'wizard',
        isReadOnly: {{ $isReadOnly ? 'true' : 'false' }},
        canSubmitCeisa: {{ $canSubmitCeisa ? 'true' : 'false' }},
        isBillingLocked: {{ $isBillingLocked ? 'true' : 'false' }},
        isFromCeisaPull: {{ $isFromCeisaPull ? 'true' : 'false' }},
        steps: [
            { id: 1, label: 'Header' },
            { id: 2, label: 'Entitas' },
            { id: 3, label: 'Dokumen' },
            { id: 4, label: 'Pengangkut' },
            { id: 5, label: 'Kemasan & Peti Kemas' },
            { id: 6, label: 'Transaksi' },
            { id: 7, label: 'Barang' },
            { id: 8, label: 'Pungutan' },
            { id: 9, label: 'Pernyataan' },
        ],
        w: initialWizard,
        lartasRequirementsMap: @json($lartasRequirementsMap ?? []),
        compliance: initialCompliance,
        kmkInfo: initialKmkInfo,
        previewFiles: initialFiles,
        showPreview: initialFiles.length > 0,
        activePreviewIndex: 0,
        previewZoom: 100,
        saving: false,
        resyncing: false,
        stepScopeMap: {
            1: 'header',
            2: 'entitas',
            3: 'dokumen',
            4: 'pengangkut',
            5: 'kemasan',
            6: 'transaksi',
            7: 'barang',
        },
        syncScopeLabels: {
            all: 'Semua Tab (Header - Barang)',
            header: 'Tab 1: Header & Skema',
            entitas: 'Tab 2: Entitas',
            dokumen: 'Tab 3: Dokumen',
            pengangkut: 'Tab 4: Pengangkut',
            kemasan: 'Tab 5: Kemasan & Peti Kemas',
            transaksi: 'Tab 6: Transaksi & Nilai',
            barang: 'Tab 7: Barang & HS Code',
        },
        carrierDetecting: false,
        carrierRadar: null,
        aiConfigured: Boolean(aiOptions.configured),
        useAiExtraction: Boolean(aiOptions.configured) && (localStorage.getItem('genie_wizard_use_ai') === '1'),
        aiModel: aiOptions.default_model || 'ag/gemini-3.8-flash-high',
        aiModels: Array.isArray(aiOptions.models) ? aiOptions.models : [],
        syncingRates: false,
        kursLoading: false,
        complianceChecking: false,
        bundleUploading: false,
        singleDocUploadingIndex: null,
        modalSaving: false,
        csvImportModalOpen: false,
        csvImportText: '',
        saveToast: { type: 'success', message: '' },

        // PDF.js Canvas Viewer State
        pdfDoc: null,
        pdfPageNum: 1,
        pdfTotalPages: 0,
        pdfRendering: false,
        pdfPagePending: null,
        pdfScale: 1.15,
        pdfRotate: 0,
        pdfMode: 'canvas', // 'canvas' (PDF.js) or 'native' (browser embed)
        pdfError: null,
        pdfLoading: false,
        pdfHighlightEnabled: true,
        pdfHighlightCount: 0,
        pdfHighlightLabels: [],
        pdfHasTextLayer: true,
        pdfAutoDocSwitch: true,

        getRawPdfDoc() {
            if (rawPdfDoc) return rawPdfDoc;
            if (window.__currentPdfDoc) return window.__currentPdfDoc;
            return null;
        },

        // Referensi dinamis (otomatis bertambah saat PDF/input membawa nilai baru)
        refOptions: @js($refOptions ?? []),
        extraOptions(category, baseKeys) {
            const map = this.refOptions?.[category] || {};
            if (Array.isArray(map)) {
                return map.filter(v => !baseKeys.includes(v)).map(v => [v, v]);
            }
            return Object.entries(map).filter(([k]) => !baseKeys.includes(k));
        },
        mergeRefUpdates(updates) {
            if (!updates || typeof updates !== 'object') return;
            const next = { ...(this.refOptions || {}) };
            for (const [cat, map] of Object.entries(updates)) {
                if (!map) continue;
                if (Array.isArray(map)) {
                    const prevArr = Array.isArray(next[cat]) ? next[cat] : [];
                    next[cat] = Array.from(new Set([...prevArr, ...map]));
                } else if (typeof map === 'object') {
                    next[cat] = { ...(next[cat] || {}), ...map };
                }
            }
            this.refOptions = next;
        },

        // Dokumen modal state
        docModalOpen: false,
        editingDocIndex: null,
        docTypeSearch: '',
        docForm: { kodeDokumen: '380', namaDokumen: '', nomorDokumen: '', tanggalDokumen: '', shipmentDocumentId: '', ecooStatus: '-', linkedSeri: '', _lartasContext: null, _lartasTargetSeris: [] },
        docQuickPicks: [
            { code: '380', short: 'Invoice' },
            { code: '217', short: 'Packing List' },
            { code: '705', short: 'B/L' },
            { code: '800', short: 'COA' },
            { code: '707', short: 'Manifest' },
            { code: '801', short: 'Spesifikasi' },
            { code: '803', short: 'MSDS' },
            { code: '860', short: 'e-COO / e-Form E' },
            { code: '861', short: 'COO Manual' },
            { code: '958', short: 'Laporan Surveyor (INSW)' },
            { code: '999', short: 'Lainnya' },
        ],
        get filteredDocGroups() {
            const q = (this.docTypeSearch || '').trim().toLowerCase();
            const groups = [];
            const knownCodes = new Set();

            for (const [groupName, items] of Object.entries(docGroups || {})) {
                const entries = [];
                for (const [code, label] of Object.entries(items || {})) {
                    knownCodes.add(String(code));
                    if (!q || String(code).toLowerCase().includes(q) || String(label).toLowerCase().includes(q) || groupName.toLowerCase().includes(q)) {
                        entries.push({ code: String(code), label: String(label) });
                    }
                }
                if (entries.length > 0) {
                    groups.push({ group: groupName, items: entries });
                }
            }

            const extraEntries = [];
            for (const [code, rawLabel] of Object.entries(docLabels || {})) {
                const k = String(code);
                if (knownCodes.has(k) || k === '20' || k === '30') continue;
                const cleanLabel = String(rawLabel).replace(new RegExp('^' + k + '\\s*-\\s*', 'i'), '');
                if (!q || k.toLowerCase().includes(q) || cleanLabel.toLowerCase().includes(q)) {
                    extraEntries.push({ code: k, label: cleanLabel });
                }
            }
            if (extraEntries.length > 0) {
                groups.push({ group: 'Referensi Tambahan', items: extraEntries });
            }

            return groups;
        },
        get totalDocCatalogCount() {
            let count = 0;
            for (const items of Object.values(docGroups || {})) {
                count += Object.keys(items || {}).length;
            }
            return count;
        },

        // Barang search & modal state
        barangSearch: '',
        barangModalOpen: false,
        editingBarangIndex: null,
        barangForm: {},
        pungutan: initialWizard.pungutan || { PPH: {}, PPN: {}, BM: {}, TOTAL: {} },

        // HS Code Recommendation & BTKI Live Search State
        recommendModalOpen: false,
        activeRecommendIndex: null,
        recommendSearchQuery: '',
        recommendLoading: false,
        recommendCandidates: [],
        autoRecommendLoading: false,

        btkiSearchInput: '',
        btkiSearchResults: [],
        btkiSearchLoading: false,
        btkiSearchOpen: false,

        modalHsOpen: false,
        modalHsResults: [],
        modalHsLoading: false,

        inlineHsIndex: null,
        inlineHsQuery: '',
        inlineHsResults: [],
        inlineHsLoading: false,
        inlineHsStyle: '',

        init() {
            this.ensureAtLeastOneBarang();
            this.recalculatePungutan(false);
            if (window.GeniePdfHighlight && this.previewFiles.length > 0) {
                const targetIdx = window.GeniePdfHighlight.pickPreviewIndexForStep(this.previewFiles, this.activeStep, this.activePreviewIndex, 'bc20');
                if (targetIdx !== -1) {
                    this.activePreviewIndex = targetIdx;
                }
            }
            this.$nextTick(() => {
                this.triggerPdfLoad();
            });
        },

        get activePreviewFile() {
            return this.previewFiles[this.activePreviewIndex] || null;
        },

        togglePreview() {
            this.showPreview = !this.showPreview;
            if (this.showPreview) {
                this.$nextTick(() => this.triggerPdfLoad());
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        toggleEditorMode(mode = null) {
            this.editorMode = mode || (this.editorMode === 'pdf' ? 'wizard' : 'pdf');
            if (this.editorMode === 'pdf') {
                this.ensureAtLeastOneBarang();
                this.recalculatePungutan(false);
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        addQuickDokumenRow() {
            if (!Array.isArray(this.w.dokumen)) this.w.dokumen = [];
            this.w.dokumen.push({
                seriDokumen: this.w.dokumen.length + 1,
                kodeDokumen: '380',
                namaDokumen: '',
                nomorDokumen: '',
                tanggalDokumen: new Date().toISOString().slice(0, 10),
                shipmentDocumentId: '',
                ecooStatus: '-',
                linkedSeri: ''
            });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        // Keterangan Kolom 33 PIB Presets (Multi-Skema FTA, Fasilitas & Lartas)
        kolom33Presets: [
            { key: 'AUTO', label: 'Auto-Deteksi (Dok & Negara)' },
            { key: 'ACFTA', label: 'ACFTA - Form E (China)' },
            { key: 'ATIGA', label: 'ATIGA - Form D (ASEAN)' },
            { key: 'AKFTA', label: 'AKFTA - Form AK (Korea)' },
            { key: 'IJEPA', label: 'IJEPA - SKA (Jepang)' },
            { key: 'AJCEP', label: 'AJCEP - Form AJ (ASEAN-JP)' },
            { key: 'AANZFTA', label: 'AANZFTA - Form AANZ (AU/NZ)' },
            { key: 'AIFTA', label: 'AIFTA - Form AI (India)' },
            { key: 'RCEP', label: 'RCEP - SKA RCEP' },
            { key: 'IACEPA', label: 'IA-CEPA (Indonesia-Australia)' },
            { key: 'IKCEPA', label: 'IK-CEPA (Indonesia-Korea)' },
            { key: 'IECEPA', label: 'IE-CEPA (Indonesia-EFTA)' },
            { key: 'IUAECEPA', label: 'IUAE-CEPA (Indonesia-UAE)' },
            { key: 'IPPTA', label: 'IP-PTA (Indonesia-Pakistan)' },
            { key: 'ICCEPA', label: 'IC-CEPA (Indonesia-Chile)' },
            { key: 'D8PTA', label: 'D-8 PTA (Negara D-8)' },
            { key: 'SKA_UMUM', label: 'COO / SKA Umum (861/860)' },
            { key: 'BMDTP', label: 'BMDTP (Ditanggung Pemerintah)' },
            { key: 'KITE', label: 'KITE Pembebasan (913)' },
            { key: 'MASTERLIST', label: 'Masterlist BKPM (912)' },
            { key: 'TPB_KB', label: 'Kawasan Berikat / KEK / TPB (914)' },
            { key: 'SKB_PAJAK', label: 'SKB PPN / PPh (915)' },
            { key: 'PKSI', label: 'Penetapan Klasifikasi / PKSI (916)' },
            { key: 'SK_911', label: 'SK Pembebasan / Keringanan (911)' },
            { key: 'IMPOR_SEMENTARA', label: 'Impor Sementara / ATA Carnet' },
            { key: 'RE_IMPOR', label: 'Re-Impor Barang Kembali' },
            { key: 'LARTAS', label: 'Wajib Pemenuhan Lartas' },
            { key: 'NONE', label: 'Tanpa Fasilitas (-)' },
            { key: 'CUSTOM', label: 'Custom / Edit Manual' },
        ],
        lartasDocCodes: ['810', '814', '831', '852', '853', '854', '856', '857', '858', '862', '872', '880', '882', '885', '888', '943', '944', '951', '952'],
        skaDocCodes: ['860', '861', '863', '864', '865'],
        facilityDocCodes: ['911', '912', '913', '914', '915', '916'],

        addQuickBarangRow() {
            if (!Array.isArray(this.w.barang)) this.w.barang = [];
            const newItem = {
                seri: this.w.barang.length + 1,
                group: 1,
                hs_code: '',
                pernyataan_lartas: 'NON',
                uraian: '',
                merk: 'TANPA MEREK',
                tipe: 'TANPA TIPE',
                spesifikasi: '-',
                negara_asal: this.w.entitas?.supplier_negara || '',
                jumlah: 1,
                satuan: 'PCE',
                satuan_cipl: '',
                jumlah_kemasan: 1,
                kemasan: 'CT',
                netto: 0,
                bruto: 0,
                fob: 0,
                tarif_bm: 0,
                tarif_ppn: 11,
                tarif_pph: 2.5,
                kode_fasilitas_bm: '1',
                kode_fasilitas_ppn: '1',
                kode_fasilitas_pph: '1',
                barang_dokumen: [],
                keterangan_fasilitas: '-',
                hs_info: ''
            };
            newItem.keterangan_fasilitas = this.buildDefaultKolom33(newItem);
            this.w.barang.push(newItem);
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        normalizeDokumenForKolom33() {
            const docs = Array.isArray(this.w?.dokumen) ? this.w.dokumen : [];
            return docs.map((d, idx) => ({
                seriDokumen: Number(d?.seriDokumen || (idx + 1)),
                kodeDokumen: String(d?.kodeDokumen || '').trim(),
                nomorDokumen: String(d?.nomorDokumen || '').trim(),
                tanggalDokumen: String(d?.tanggalDokumen || '').trim(),
                namaDokumen: String(d?.namaDokumen || d?.uraian || '').trim(),
            }));
        },

        findDocForKolom33(linkedDocs = [], codes = ['861', '860'], allowHeaderFallback = true) {
            const docs = this.normalizeDokumenForKolom33();
            const linkedSeris = (Array.isArray(linkedDocs) ? linkedDocs : [])
                .map(d => Number(d?.seriDokumen ?? d))
                .filter(n => n > 0);
            if (linkedSeris.length > 0) {
                const linkedMatch = docs.find(d => codes.includes(d.kodeDokumen) && linkedSeris.includes(d.seriDokumen));
                if (linkedMatch) return linkedMatch;
            }
            if (!allowHeaderFallback) return null;
            for (const code of codes) {
                const headerMatch = docs.find(d => d.kodeDokumen === code);
                if (headerMatch) return headerMatch;
            }
            return null;
        },

        getFormEDocument(linkedDocs = []) {
            return this.findDocForKolom33(linkedDocs, ['861', '860', '864', '865', '863'], true);
        },

        detectKolom33Scheme(doc = null, originCountry = '', item = {}) {
            if (doc) {
                const kode = String(doc.kodeDokumen || '').trim();
                if (kode === '911') return 'SK_911';
                if (kode === '912') return 'MASTERLIST';
                if (kode === '913') return 'KITE';
                if (kode === '914') return 'TPB_KB';
                if (kode === '915') return 'SKB_PAJAK';
                if (kode === '916') return 'PKSI';
                if (kode === '863') return 'SKA_UMUM';
                if (this.lartasDocCodes.includes(kode)) return 'LARTAS';

                const hint = `${doc.nomorDokumen || ''} ${doc.namaDokumen || ''}`.toUpperCase();
                if (hint.includes('IA-CEPA') || hint.includes('IACEPA')) return 'IACEPA';
                if (hint.includes('IK-CEPA') || hint.includes('IKCEPA')) return 'IKCEPA';
                if (hint.includes('IE-CEPA') || hint.includes('IECEPA') || hint.includes('EFTA')) return 'IECEPA';
                if (hint.includes('IUAE-CEPA') || hint.includes('IUAECEPA')) return 'IUAECEPA';
                if (hint.includes('IP-PTA') || hint.includes('IPPTA')) return 'IPPTA';
                if (hint.includes('IC-CEPA') || hint.includes('ICCEPA')) return 'ICCEPA';
                if (hint.includes('D-8') || hint.includes('D8 PTA') || hint.includes('D8PTA')) return 'D8PTA';
                if (hint.includes('BMDTP')) return 'BMDTP';
                if (hint.includes('FORM D') || hint.includes('ATIGA')) return 'ATIGA';
                if (hint.includes('FORM E') || hint.includes('ACFTA') || /\bE[A-Z0-9-]*\d{5,}/.test(hint)) return 'ACFTA';
                if (hint.includes('FORM AK') || hint.includes('AKFTA') || /\bAK\d{4,}/.test(hint)) return 'AKFTA';
                if (hint.includes('IJEPA') || hint.includes('JIEPA') || hint.includes('IJ-EPA')) return 'IJEPA';
                if (hint.includes('AJCEP') || hint.includes('FORM AJ')) return 'AJCEP';
                if (hint.includes('AANZ') || hint.includes('AANZFTA')) return 'AANZFTA';
                if (hint.includes('AIFTA') || hint.includes('FORM AI')) return 'AIFTA';
                if (hint.includes('RCEP')) return 'RCEP';
                if (hint.includes('KITE')) return 'KITE';
            }

            const origin = String(originCountry || item?.negara_asal || this.w?.entitas?.supplier_negara || '').trim().toUpperCase();
            if (['CN', 'CHN'].includes(origin)) return 'ACFTA';
            if (['SG', 'SGP', 'MY', 'MYS', 'TH', 'THA', 'VN', 'VNM', 'PH', 'PHL', 'BN', 'BRN', 'LA', 'LAO', 'KH', 'KHM', 'MM', 'MMR', 'ID', 'IDN'].includes(origin)) return 'ATIGA';
            if (['KR', 'KOR'].includes(origin)) return 'AKFTA';
            if (['JP', 'JPN'].includes(origin)) return 'IJEPA';
            if (['AU', 'AUS', 'NZ', 'NZL'].includes(origin)) return 'AANZFTA';
            if (['IN', 'IND'].includes(origin)) return 'AIFTA';
            if (['CH', 'CHE', 'NO', 'NOR', 'IS', 'ISL', 'LI', 'LIE'].includes(origin)) return 'IECEPA';
            if (['AE', 'ARE'].includes(origin)) return 'IUAECEPA';
            if (['PK', 'PAK'].includes(origin)) return 'IPPTA';
            if (['CL', 'CHL'].includes(origin)) return 'ICCEPA';

            const hsBasis = String(item?.hs_info || item?.hs_legal_basis || '').toLowerCase();
            if (hsBasis.includes('ia-cepa') || hsBasis.includes('iacepa')) return 'IACEPA';
            if (hsBasis.includes('ik-cepa') || hsBasis.includes('ikcepa')) return 'IKCEPA';
            if (hsBasis.includes('ie-cepa') || hsBasis.includes('iecepa') || hsBasis.includes('efta')) return 'IECEPA';
            if (hsBasis.includes('iuae-cepa') || hsBasis.includes('iuaecepa')) return 'IUAECEPA';
            if (hsBasis.includes('ip-pta') || hsBasis.includes('ippta')) return 'IPPTA';
            if (hsBasis.includes('ic-cepa') || hsBasis.includes('iccepa')) return 'ICCEPA';
            if (hsBasis.includes('d-8') || hsBasis.includes('d8pta')) return 'D8PTA';
            if (hsBasis.includes('bmdtp')) return 'BMDTP';
            if (hsBasis.includes('atiga') || hsBasis.includes('form d')) return 'ATIGA';
            if (hsBasis.includes('akfta') || hsBasis.includes('form ak')) return 'AKFTA';
            if (hsBasis.includes('ijepa')) return 'IJEPA';
            if (hsBasis.includes('ajcep')) return 'AJCEP';
            if (hsBasis.includes('aanz')) return 'AANZFTA';
            if (hsBasis.includes('aifta')) return 'AIFTA';
            if (hsBasis.includes('rcep')) return 'RCEP';
            if (hsBasis.includes('kite')) return 'KITE';
            if (hsBasis.includes('acfta') || hsBasis.includes('form e')) return 'ACFTA';

            return doc ? 'SKA_UMUM' : 'ACFTA';
        },

        formatKolom33ByScheme(scheme, doc = null) {
            const seri = doc ? Number(doc.seriDokumen || 0) : 0;
            const no = doc ? String(doc.nomorDokumen || '').trim() : '';
            const kode = doc ? String(doc.kodeDokumen || '').trim() : '';
            const hasValidNo = no !== '' && no !== '-';
            let docRef = '';
            if (seri > 0) {
                docRef = hasValidNo ? `NO. ${no} (${seri})` : `(${seri})`;
            } else if (hasValidNo) {
                docRef = `NO. ${no}`;
            }

            switch (String(scheme || '').toUpperCase()) {
                case 'ACFTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA) - FORM E ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA)';
                case 'ATIGA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA) - FORM D ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA) - FORM D';
                case 'AKFTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA) - FORM AK ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA) - FORM AK';
                case 'IJEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA)';
                case 'AJCEP':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN-JAPAN (AJCEP) - FORM AJ ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN-JAPAN (AJCEP)';
                case 'AANZFTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN-AUSTRALIA-NZ (AANZFTA) - FORM AANZ ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN-AUSTRALIA-NZ (AANZFTA)';
                case 'AIFTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI ASEAN-INDIA (AIFTA) - FORM AI ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI ASEAN-INDIA (AIFTA)';
                case 'RCEP':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI RCEP - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI RCEP';
                case 'IACEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-AUSTRALIA (IA-CEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-AUSTRALIA (IA-CEPA)';
                case 'IKCEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-KOREA (IK-CEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-KOREA (IK-CEPA)';
                case 'IECEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-EFTA (IE-CEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-EFTA (IE-CEPA)';
                case 'IUAECEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-UAE (IUAE-CEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-UAE (IUAE-CEPA)';
                case 'IPPTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-PAKISTAN (IP-PTA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-PAKISTAN (IP-PTA)';
                case 'ICCEPA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI INDONESIA-CHILE (IC-CEPA) - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI INDONESIA-CHILE (IC-CEPA)';
                case 'D8PTA':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI D-8 PTA - SKA ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI D-8 PTA';
                case 'BMDTP':
                    return docRef
                        ? `- BEA MASUK DITANGGUNG PEMERINTAH (BMDTP) ${docRef}`
                        : '- BEA MASUK DITANGGUNG PEMERINTAH (BMDTP)';
                case 'IMPOR_SEMENTARA':
                    return docRef
                        ? `- FASILITAS IMPOR SEMENTARA / ATA CARNET ${docRef}`
                        : '- FASILITAS IMPOR SEMENTARA / ATA CARNET';
                case 'RE_IMPOR':
                    return docRef
                        ? `- FASILITAS RE-IMPOR BARANG EKSPOR KEMBALI ${docRef}`
                        : '- FASILITAS RE-IMPOR BARANG EKSPOR KEMBALI';
                case 'MASTERLIST':
                    return docRef
                        ? `- FASILITAS MASTERLIST BKPM / INVESTASI ${docRef}`
                        : '- FASILITAS MASTERLIST BKPM / INVESTASI (912)';
                case 'TPB_KB':
                    return docRef
                        ? `- FASILITAS KAWASAN BERIKAT / KEK / TPB ${docRef}`
                        : '- FASILITAS KAWASAN BERIKAT / KEK / TPB (914)';
                case 'SKB_PAJAK':
                    return docRef
                        ? `- BEBAS PPN / PPH PASAL 22 (SKB DJP) ${docRef}`
                        : '- BEBAS PPN / PPH PASAL 22 (915)';
                case 'PKSI':
                    return docRef
                        ? `- KEPUTUSAN PENETAPAN KLASIFIKASI / TARIF (PKSI) ${docRef}`
                        : '- KEPUTUSAN PENETAPAN KLASIFIKASI / TARIF (916)';
                case 'SKA_UMUM':
                    return docRef
                        ? `- PREFERENSI TARIF IMPORTASI (COO / SKA) ${docRef}`
                        : '- PREFERENSI TARIF IMPORTASI (COO / SKA)';
                case 'KITE':
                    return docRef
                        ? `- FASILITAS KITE PEMBEBASAN ${docRef}`
                        : '- FASILITAS KITE PEMBEBASAN';
                case 'SK_911':
                    return docRef
                        ? `- FASILITAS PEMBEBASAN / KERINGANAN BM - SK ${docRef}`
                        : '- FASILITAS PEMBEBASAN / KERINGANAN BEA MASUK (911)';
                case 'LARTAS':
                    if (doc && seri > 0) {
                        return hasValidNo
                            ? `- WAJIB PEMENUHAN LARTAS - DOK ${kode} NO. ${no} (${seri})`
                            : `- WAJIB PEMENUHAN LARTAS (${seri})`;
                    }
                    return '- WAJIB PEMENUHAN LARTAS';
                case 'NONE':
                    return '-';
                default:
                    return '-';
            }
        },

        buildDefaultKolom33(item = {}, schemeOverride = null) {
            const linkedDocs = item?.barang_dokumen || [];
            const origin = String(item?.negara_asal || this.w?.entitas?.supplier_negara || '').trim().toUpperCase();

            if (schemeOverride && schemeOverride !== 'AUTO') {
                const upper = String(schemeOverride).toUpperCase();
                if (upper === 'NONE') return '-';
                if (upper === 'SK_911') return this.formatKolom33ByScheme('SK_911', this.findDocForKolom33(linkedDocs, ['911'], true));
                if (upper === 'MASTERLIST') return this.formatKolom33ByScheme('MASTERLIST', this.findDocForKolom33(linkedDocs, ['912'], true));
                if (upper === 'KITE') return this.formatKolom33ByScheme('KITE', this.findDocForKolom33(linkedDocs, ['913', '911', '861', '860'], true));
                if (upper === 'TPB_KB') return this.formatKolom33ByScheme('TPB_KB', this.findDocForKolom33(linkedDocs, ['914'], true));
                if (upper === 'SKB_PAJAK') return this.formatKolom33ByScheme('SKB_PAJAK', this.findDocForKolom33(linkedDocs, ['915'], true));
                if (upper === 'PKSI') return this.formatKolom33ByScheme('PKSI', this.findDocForKolom33(linkedDocs, ['916'], true));
                if (upper === 'LARTAS') return this.formatKolom33ByScheme('LARTAS', this.findDocForKolom33(linkedDocs, this.lartasDocCodes, true));
                if (['BMDTP', 'IMPOR_SEMENTARA', 'RE_IMPOR'].includes(upper)) {
                    return this.formatKolom33ByScheme(upper, this.findDocForKolom33(linkedDocs, ['911', '913', '861', '860'], true));
                }
                const skaDoc = this.findDocForKolom33(linkedDocs, this.skaDocCodes, true);
                return this.formatKolom33ByScheme(upper, skaDoc);
            }

            // Auto-deteksi prioritas 1: kumpulkan baris Fasilitas & No. Urut + Persyaratan Lartas & No. Urut
            const docs = this.normalizeDokumenForKolom33();
            const linkedSeris = (Array.isArray(linkedDocs) ? linkedDocs : [])
                .map(d => Number(d?.seriDokumen ?? d))
                .filter(n => n > 0);

            let facilityLine = '';
            if (linkedSeris.length > 0) {
                const linkedSka = this.findDocForKolom33(linkedDocs, this.skaDocCodes, false);
                if (linkedSka) {
                    facilityLine = this.formatKolom33ByScheme(this.detectKolom33Scheme(linkedSka, origin, item), linkedSka);
                } else {
                    const linkedFac = this.findDocForKolom33(linkedDocs, this.facilityDocCodes, false);
                    if (linkedFac) {
                        facilityLine = this.formatKolom33ByScheme(this.detectKolom33Scheme(linkedFac, origin, item), linkedFac);
                    }
                }
            } else {
                const headerSka = this.findDocForKolom33(linkedDocs, this.skaDocCodes, true);
                if (headerSka) {
                    facilityLine = this.formatKolom33ByScheme(this.detectKolom33Scheme(headerSka, origin, item), headerSka);
                } else {
                    const headerFac = this.findDocForKolom33([], this.facilityDocCodes, true);
                    if (headerFac) {
                        facilityLine = this.formatKolom33ByScheme(this.detectKolom33Scheme(headerFac, origin, item), headerFac);
                    }
                }
            }
            if (!facilityLine && ['2', '4'].includes(String(item?.kode_fasilitas_bm || '1'))) {
                facilityLine = this.formatKolom33ByScheme(this.detectKolom33Scheme(null, origin, item), null);
            }

            const requirementLines = [];
            if (linkedSeris.length > 0) {
                docs.filter(d => this.lartasDocCodes.includes(d.kodeDokumen) && linkedSeris.includes(d.seriDokumen))
                    .forEach((d) => requirementLines.push(this.formatKolom33ByScheme('LARTAS', d)));
            }
            if (requirementLines.length === 0 && String(item?.pernyataan_lartas || 'NON').toUpperCase() === 'LARTAS') {
                const headerLartasDocs = docs.filter(d => this.lartasDocCodes.includes(d.kodeDokumen));
                if (headerLartasDocs.length > 0) {
                    headerLartasDocs.forEach((d) => requirementLines.push(this.formatKolom33ByScheme('LARTAS', d)));
                } else {
                    requirementLines.push(this.formatKolom33ByScheme('LARTAS', null));
                }
            }

            const combined = Array.from(new Set(
                [facilityLine, ...requirementLines].map(v => String(v || '').trim()).filter(v => v !== '' && v !== '-')
            ));
            return combined.length > 0 ? combined.join('\n') : '-';
        },

        getKolom33Preset(item = {}) {
            const val = String(item?.keterangan_fasilitas || '').trim();
            if (val === '' || val === '-') return 'NONE';
            const lines = val.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
            const firstUpper = (lines[0] || '').toUpperCase();
            if (lines.length > 1) {
                const allKnownAuto = lines.every(l => {
                    const u = l.toUpperCase();
                    return u.startsWith('- PREFERENSI TARIF IMPORTASI')
                        || u.startsWith('- FASILITAS KITE PEMBEBASAN')
                        || u.startsWith('- FASILITAS PEMBEBASAN / KERINGANAN')
                        || u.startsWith('- WAJIB PEMENUHAN LARTAS');
                });
                if (!allKnownAuto) return 'CUSTOM';
            }
            const upper = firstUpper;
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA)')) return 'ACFTA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA)')) return 'ATIGA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA)')) return 'AKFTA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA)')) return 'IJEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN-JAPAN (AJCEP)')) return 'AJCEP';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN-AUSTRALIA-NZ (AANZFTA)')) return 'AANZFTA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI ASEAN-INDIA (AIFTA)')) return 'AIFTA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI RCEP')) return 'RCEP';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-AUSTRALIA')) return 'IACEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-KOREA')) return 'IKCEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-EFTA')) return 'IECEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-UAE')) return 'IUAECEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-PAKISTAN')) return 'IPPTA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI INDONESIA-CHILE')) return 'ICCEPA';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI D-8 PTA')) return 'D8PTA';
            if (upper.startsWith('- BEA MASUK DITANGGUNG PEMERINTAH')) return 'BMDTP';
            if (upper.startsWith('- FASILITAS IMPOR SEMENTARA')) return 'IMPOR_SEMENTARA';
            if (upper.startsWith('- FASILITAS RE-IMPOR')) return 'RE_IMPOR';
            if (upper.startsWith('- FASILITAS MASTERLIST')) return 'MASTERLIST';
            if (upper.startsWith('- FASILITAS KAWASAN BERIKAT')) return 'TPB_KB';
            if (upper.startsWith('- BEBAS PPN / PPH')) return 'SKB_PAJAK';
            if (upper.startsWith('- KEPUTUSAN PENETAPAN KLASIFIKASI')) return 'PKSI';
            if (upper.startsWith('- PREFERENSI TARIF IMPORTASI (COO / SKA)')) return 'SKA_UMUM';
            if (upper.startsWith('- FASILITAS KITE PEMBEBASAN')) return 'KITE';
            if (upper.startsWith('- FASILITAS PEMBEBASAN / KERINGANAN')) return 'SK_911';
            if (upper.startsWith('- WAJIB PEMENUHAN LARTAS')) return 'LARTAS';
            return 'CUSTOM';
        },

        isAutoKolom33Editable(item) {
            const cur = String(item?.keterangan_fasilitas || '').trim();
            return cur === '' || cur === '-' || this.getKolom33Preset(item) !== 'CUSTOM';
        },

        refreshAutoKolom33(item, force = false) {
            if (!item) return;
            if (force || this.isAutoKolom33Editable(item)) {
                item.keterangan_fasilitas = this.buildDefaultKolom33(item, 'AUTO');
            }
        },

        onBmFacilityChange(item) {
            if (!item) return;
            this.refreshAutoKolom33(item);
        },

        applyKolom33Preset(targetItem, presetKey) {
            if (!targetItem || presetKey === 'CUSTOM') return;
            targetItem.keterangan_fasilitas = this.buildDefaultKolom33(targetItem, presetKey);
        },

        syncKolom33FromFormE(forceOverwrite = false) {
            const formE = this.getFormEDocument();
            const sk911 = this.findDocForKolom33([], ['911'], true);
            const lartasDoc = this.findDocForKolom33([], this.lartasDocCodes, true);
            let updated = 0;
            (this.w.barang || []).forEach((item) => {
                const cur = String(item.keterangan_fasilitas || '').trim();
                const isDefaultOrKnown = cur === '' || cur === '-' || this.getKolom33Preset(item) !== 'CUSTOM';
                if (forceOverwrite || isDefaultOrKnown) {
                    item.keterangan_fasilitas = this.buildDefaultKolom33(item, 'AUTO');
                    updated++;
                }
            });
            if (this.barangModalOpen && this.barangForm) {
                const curModal = String(this.barangForm.keterangan_fasilitas || '').trim();
                if (forceOverwrite || curModal === '' || curModal === '-' || this.getKolom33Preset(this.barangForm) !== 'CUSTOM') {
                    this.barangForm.keterangan_fasilitas = this.buildDefaultKolom33(this.barangForm, 'AUTO');
                }
            }
            if (forceOverwrite) {
                if (formE) {
                    const labelNo = formE.nomorDokumen && formE.nomorDokumen !== '-' ? `No. ${formE.nomorDokumen} ` : '';
                    this.showToast(`Kolom 33 untuk ${updated} barang dideteksi otomatis (dokumen ${formE.kodeDokumen} ${labelNo}Seri #${formE.seriDokumen} & negara asal).`);
                } else if (sk911 || lartasDoc) {
                    this.showToast(`Kolom 33 untuk ${updated} barang dideteksi otomatis dari dokumen SK/Lartas & negara asal.`);
                } else {
                    this.showToast(`Auto-deteksi Kolom 33 dijalankan untuk ${updated} barang.`);
                }
            }
        },

        setPreviewIndex(idx) {
            if (idx >= 0 && idx < this.previewFiles.length) {
                this.activePreviewIndex = idx;
                this.showPreview = true;
                this.$nextTick(() => {
                    this.triggerPdfLoad();
                    if (window.lucide) window.lucide.createIcons();
                });
            }
        },

        prevPreviewDoc() {
            if (this.previewFiles.length <= 1) return;
            this.activePreviewIndex = (this.activePreviewIndex - 1 + this.previewFiles.length) % this.previewFiles.length;
            this.$nextTick(() => {
                this.triggerPdfLoad();
                if (window.lucide) window.lucide.createIcons();
            });
        },

        nextPreviewDoc() {
            if (this.previewFiles.length <= 1) return;
            this.activePreviewIndex = (this.activePreviewIndex + 1) % this.previewFiles.length;
            this.$nextTick(() => {
                this.triggerPdfLoad();
                if (window.lucide) window.lucide.createIcons();
            });
        },

        previewByDocId(docId) {
            const idx = this.previewFiles.findIndex(f => f.id === docId);
            if (idx !== -1) {
                this.activePreviewIndex = idx;
                this.showPreview = true;
                this.$nextTick(() => {
                    this.triggerPdfLoad();
                    if (window.lucide) window.lucide.createIcons();
                });
            }
        },

        triggerPdfLoad() {
            const f = this.activePreviewFile;
            if (f && !f.is_image && f.is_previewable && this.pdfMode === 'canvas') {
                this.loadPdf(f.preview_url);
            }
        },

        loadPdf(url) {
            if (!url) return;
            this.pdfLoading = true;
            this.pdfError = null;
            this.pdfDoc = null;
            this.pdfPageNum = 1;
            this.pdfTotalPages = 0;
            this.pdfHighlightCount = 0;
            this.pdfHighlightLabels = [];
            this.pdfHasTextLayer = true;
            lastPdfPage = null;
            lastPdfViewport = null;

            if (currentRenderTask) {
                try { currentRenderTask.cancel(); } catch (e) {}
                currentRenderTask = null;
            }
            rawPdfDoc = null;

            if (typeof window.pdfjsLib === 'undefined') {
                if (pdfWaitAttempts < 25) {
                    pdfWaitAttempts++;
                    setTimeout(() => this.loadPdf(url), 120);
                    return;
                }
                console.warn('PDF.js library belum siap, beralih ke mode native embed.');
                this.pdfMode = 'native';
                this.pdfLoading = false;
                return;
            }
            pdfWaitAttempts = 0;
            if (!window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
                window.pdfjsLib.GlobalWorkerOptions.workerSrc = "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}";
            }

            const loadingTask = window.pdfjsLib.getDocument({
                url: url,
                withCredentials: true
            });

            loadingTask.promise.then(pdf => {
                rawPdfDoc = pdf; // Keep raw instance outside Alpine Proxy!
                window.__currentPdfDoc = pdf;
                this.pdfDoc = true;
                this.pdfTotalPages = pdf.numPages;
                this.pdfLoading = false;
                this.$nextTick(() => {
                    this.renderPdfPage(this.pdfPageNum);
                });
            }).catch(err => {
                console.warn('PDF.js gagal me-render berkas, beralih ke browser embed:', err);
                this.pdfError = 'Preview Canvas mengalami kendala. Beralih ke browser embed.';
                this.pdfMode = 'native';
                this.pdfLoading = false;
            });
        },

        renderPdfPage(num) {
            const doc = this.getRawPdfDoc();
            if (!doc) {
                this.pdfRendering = false;
                return;
            }

            const canvas = document.getElementById('pdfCanvasViewer');
            if (!canvas) {
                setTimeout(() => this.renderPdfPage(num), 100);
                return;
            }

            if (currentRenderTask) {
                try { currentRenderTask.cancel(); } catch (e) {}
                currentRenderTask = null;
            }

            this.pdfRendering = true;
            doc.getPage(num).then(page => {
                const targetCanvas = document.getElementById('pdfCanvasViewer');
                if (!targetCanvas) {
                    this.pdfRendering = false;
                    return;
                }
                const wrapper = targetCanvas.parentElement;
                const scroller = wrapper ? wrapper.parentElement : null;
                const availWidth = scroller && scroller.clientWidth > 120 ? (scroller.clientWidth - 28) : 560;
                const unscaledViewport = page.getViewport({ scale: 1.0, rotation: this.pdfRotate });
                const baseScale = availWidth / Math.max(1, unscaledViewport.width);
                const finalScale = Math.max(0.4, baseScale * this.pdfScale);

                const viewport = page.getViewport({ scale: finalScale, rotation: this.pdfRotate });
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const ctx = targetCanvas.getContext('2d');
                targetCanvas.width = Math.floor(viewport.width * dpr);
                targetCanvas.height = Math.floor(viewport.height * dpr);
                targetCanvas.style.width = viewport.width.toFixed(1) + 'px';
                targetCanvas.style.height = viewport.height.toFixed(1) + 'px';

                const renderContext = {
                    canvasContext: ctx,
                    viewport: viewport,
                    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined
                };
                currentRenderTask = page.render(renderContext);
                currentRenderTask.promise.then(() => {
                    this.pdfRendering = false;
                    currentRenderTask = null;
                    lastPdfPage = page;
                    lastPdfViewport = viewport;
                    this.refreshPdfHighlights();
                    if (this.pdfPagePending !== null) {
                        this.renderPdfPage(this.pdfPagePending);
                        this.pdfPagePending = null;
                    }
                }).catch(e => {
                    this.pdfRendering = false;
                    currentRenderTask = null;
                    if (e && e.name !== 'RenderingCancelledException') {
                        console.warn('PDF render error:', e);
                    }
                });
            }).catch(e => {
                this.pdfRendering = false;
                currentRenderTask = null;
                console.warn('PDF getPage error, switching to native embed:', e);
                this.pdfMode = 'native';
            });
        },

        async refreshPdfHighlights() {
            const overlayEl = document.getElementById('pdfHighlightLayer');
            if (!overlayEl || !lastPdfPage || !lastPdfViewport || !window.GeniePdfHighlight) {
                return;
            }
            const docSlot = window.GeniePdfHighlight.normalizeDocSlot(this.activePreviewFile);
            const terms = window.GeniePdfHighlight.collectTermsForStep(this.w, this.activeStep, docSlot, 'bc20');
            try {
                const res = await window.GeniePdfHighlight.renderHighlights(
                    lastPdfPage,
                    lastPdfViewport,
                    overlayEl,
                    terms,
                    this.pdfHighlightEnabled
                );
                this.pdfHighlightCount = res.count || 0;
                this.pdfHighlightLabels = res.matchedLabels || [];
                this.pdfHasTextLayer = res.hasTextLayer !== false;
            } catch (e) {
                console.warn('Highlight render warning:', e);
            }
        },

        togglePdfHighlight() {
            this.pdfHighlightEnabled = !this.pdfHighlightEnabled;
            this.refreshPdfHighlights();
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        queueRenderPage(num) {
            if (this.pdfRendering) {
                this.pdfPagePending = num;
            } else {
                this.renderPdfPage(num);
            }
        },

        prevPdfPage() {
            if (this.pdfPageNum <= 1) return;
            this.pdfPageNum--;
            this.queueRenderPage(this.pdfPageNum);
        },

        nextPdfPage() {
            if (!this.getRawPdfDoc() || this.pdfPageNum >= this.pdfTotalPages) return;
            this.pdfPageNum++;
            this.queueRenderPage(this.pdfPageNum);
        },

        zoomPdf(delta) {
            this.pdfScale = Math.max(0.6, Math.min(2.5, this.pdfScale + delta));
            this.queueRenderPage(this.pdfPageNum);
        },

        rotatePdf() {
            this.pdfRotate = (this.pdfRotate + 90) % 360;
            this.queueRenderPage(this.pdfPageNum);
        },

        togglePdfMode() {
            this.pdfMode = (this.pdfMode === 'canvas') ? 'native' : 'canvas';
            if (this.pdfMode === 'canvas') {
                this.$nextTick(() => {
                    this.triggerPdfLoad();
                });
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        toggleAiExtraction() {
            if (!this.aiConfigured && !this.useAiExtraction) {
                this.showToast('Endpoint atau API Key AI belum dikonfigurasi di Pengaturan Sistem > AI Engine.', 'error');
                return;
            }
            this.useAiExtraction = !this.useAiExtraction;
            try { localStorage.setItem('genie_wizard_use_ai', this.useAiExtraction ? '1' : '0'); } catch (_) {}
            this.showToast(
                this.useAiExtraction
                    ? 'Mode AI / Vision OCR diaktifkan untuk membaca scan gambar & layout invoice kompleks.'
                    : 'Kembali ke Mode Rule Engine cepat (tanpa AI).'
            );
        },

        async resyncFromDocuments(requestedScope = 'all') {
            if (this.resyncing) return;
            const initialScope = this.syncScopeLabels[requestedScope] ? requestedScope : 'all';
            const scopeOptionsHtml = Object.entries(this.syncScopeLabels)
                .map(([val, lbl]) => `<option value="${val}" ${val === initialScope ? 'selected' : ''}>${lbl}</option>`)
                .join('');
            const confirmResult = await Swal.fire({
                title: initialScope === 'all' ? 'Sinkronisasi Ulang Berkas' : `Sinkronkan ${this.syncScopeLabels[initialScope]}`,
                html: `
                    <p class="text-sm text-slate-600 mb-3">Baca ulang berkas fisik PDF/gambar tersimpan. Pilih cakupan tab agar editan manual di tab lain tetap aman.</p>
                    <div class="text-left mb-3">
                        <label for="swalBc20SyncScope" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Cakupan Sinkronisasi</label>
                        <select id="swalBc20SyncScope" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 text-xs font-semibold">
                            ${scopeOptionsHtml}
                        </select>
                    </div>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border ${this.aiConfigured ? 'border-indigo-200 bg-indigo-50/60 cursor-pointer' : 'border-slate-200 bg-slate-50 opacity-70 cursor-not-allowed'} text-left text-xs">
                        <input type="checkbox" id="swalBc20UseAi" class="mt-0.5 rounded text-indigo-600" ${this.useAiExtraction ? 'checked' : ''} ${this.aiConfigured ? '' : 'disabled'}>
                        <span>
                            <strong class="block text-slate-800">Aktifkan Ekstraksi AI / Vision OCR</strong>
                            <span class="text-slate-500">${this.aiConfigured ? 'Direkomendasikan untuk PDF scan gambar (JPG/PNG) & layout invoice bervariasi.' : 'Belum aktif: API Key / Endpoint AI belum dikonfigurasi di Pengaturan.'}</span>
                        </span>
                    </label>
                `,
                icon: 'question',
                showCancelButton: true,
                confirmButtonColor: '#0284c7',
                cancelButtonColor: '#8E8E93',
                confirmButtonText: 'Ya, Sinkronkan',
                cancelButtonText: 'Batal',
                preConfirm: () => {
                    const cb = document.getElementById('swalBc20UseAi');
                    const sel = document.getElementById('swalBc20SyncScope');
                    return {
                        useAi: Boolean(cb && cb.checked && !cb.disabled),
                        scope: (sel && sel.value) ? sel.value : initialScope,
                    };
                }
            });
            if (!confirmResult.isConfirmed) {
                return;
            }
            const selectedScope = confirmResult.value?.scope || initialScope;
            if (confirmResult.value) {
                this.useAiExtraction = confirmResult.value.useAi;
                try { localStorage.setItem('genie_wizard_use_ai', this.useAiExtraction ? '1' : '0'); } catch (_) {}
            }

            this.resyncing = true;
            try {
                const res = await fetch('{{ route("bc20.resync-extraction", $bc20->id) }}', {
                    method: 'POST',
                    headers: {
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json',
                        'Content-Type': 'application/json'
                    },
                    body: JSON.stringify({
                        use_ai: this.useAiExtraction,
                        ai_model: this.aiModel,
                        scope: selectedScope
                    })
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Gagal membaca berkas dokumen.');
                }

                const s = data.sync_data;
                if (!s) throw new Error('Data ekstraksi kosong.');

                this.applyExtractedSyncData(s, data.scope || selectedScope);
                this.showToast(data.message);
                if (window.lucide) window.lucide.createIcons();
            } catch (err) {
                this.showToast(err.message || 'Gagal membaca berkas dokumen.', 'error');
            } finally {
                this.resyncing = false;
            }
        },

        applyExtractedSyncData(s, scope = 'all') {
            if (!s) return;
            const activeScope = String(s.sync_scope || scope || 'all').toLowerCase();
            const allow = (tab) => activeScope === 'all' || activeScope === tab;

            if (s.ref_updates) {
                this.mergeRefUpdates(s.ref_updates);
            }

            // 0. Sinkron Header Kantor, Pelabuhan & Skema PIB (Auto-Deteksi OCR)
            if (allow('header') && s.header) {
                if (s.header.kode_kantor && !this.w.header.kode_kantor) this.w.header.kode_kantor = s.header.kode_kantor;
                if (s.header.pelabuhan_bongkar) this.w.header.pelabuhan_bongkar = s.header.pelabuhan_bongkar;
                if (s.header.kode_jenis_prosedur) this.w.header.kode_jenis_prosedur = String(s.header.kode_jenis_prosedur);
                if (s.header.kode_jenis_impor) this.w.header.kode_jenis_impor = String(s.header.kode_jenis_impor);
                if (s.header.kode_cara_bayar) this.w.header.kode_cara_bayar = String(s.header.kode_cara_bayar);
                if (s.header.kode_tutup_pu) {
                    this.w.header.kode_tutup_pu = String(s.header.kode_tutup_pu);
                    this.w.pengangkut.kode_tutup_pu = String(s.header.kode_tutup_pu);
                }
                if (s.header.kode_jenis_nilai) {
                    this.w.header.kode_jenis_nilai = String(s.header.kode_jenis_nilai);
                    this.w.transaksi.kode_jenis_nilai = String(s.header.kode_jenis_nilai);
                }
                if (s.header.flag_vd) this.w.header.flag_vd = String(s.header.flag_vd);
                if (s.header.detected_schema_label) this.w.header.detected_schema_label = s.header.detected_schema_label;
                if (Array.isArray(s.header.detected_schema_badges)) this.w.header.detected_schema_badges = s.header.detected_schema_badges;
            }

            // 1. Sinkron Entitas
            if (allow('entitas') && s.entitas) {
                if (s.entitas.supplier_nama) this.w.entitas.supplier_nama = s.entitas.supplier_nama;
                if (s.entitas.supplier_negara) this.w.entitas.supplier_negara = s.entitas.supplier_negara;
                if (s.entitas.supplier_alamat) this.w.entitas.supplier_alamat = s.entitas.supplier_alamat;
                if (s.entitas.seller_nama) this.w.entitas.seller_nama = s.entitas.seller_nama;
                if (s.entitas.seller_negara) this.w.entitas.seller_negara = s.entitas.seller_negara;
                if (s.entitas.seller_alamat) this.w.entitas.seller_alamat = s.entitas.seller_alamat;
                if (s.entitas.importir_nama && !this.w.entitas.importir_nama) {
                    this.w.entitas.importir_nama = s.entitas.importir_nama;
                }
                if (s.entitas.importir_npwp && !this.w.entitas.importir_npwp) {
                    this.w.entitas.importir_npwp = s.entitas.importir_npwp;
                }
                if (s.entitas.importir_alamat && !this.w.entitas.importir_alamat) {
                    this.w.entitas.importir_alamat = s.entitas.importir_alamat;
                }
                if (s.entitas.importir_nib && !this.w.entitas.importir_nib) {
                    this.w.entitas.importir_nib = s.entitas.importir_nib;
                }
                if (s.entitas.importir_api && !this.w.entitas.importir_api) {
                    this.w.entitas.importir_api = s.entitas.importir_api;
                }
            }

            // 2. Sinkron Pengangkut, Manifes BC 1.1 & TPS
            if (allow('pengangkut') && s.pengangkut) {
                if (s.pengangkut.cara_angkut) this.w.pengangkut.cara_angkut = s.pengangkut.cara_angkut;
                if (s.pengangkut.nama_sarana_pengangkut) this.w.pengangkut.nama_sarana_pengangkut = s.pengangkut.nama_sarana_pengangkut;
                if (s.pengangkut.nomor_voyage) this.w.pengangkut.nomor_voyage = s.pengangkut.nomor_voyage;
                if (s.pengangkut.bendera_kapal) this.w.pengangkut.bendera_kapal = s.pengangkut.bendera_kapal;
                if (s.pengangkut.pelabuhan_muat) this.w.pengangkut.pelabuhan_muat = s.pengangkut.pelabuhan_muat;
                if (s.pengangkut.pelabuhan_bongkar) this.w.pengangkut.pelabuhan_bongkar = s.pengangkut.pelabuhan_bongkar;
                if (s.pengangkut.tanggal_tiba) this.w.pengangkut.tanggal_tiba = s.pengangkut.tanggal_tiba;
                if (s.pengangkut.nomor_bc11) this.w.pengangkut.nomor_bc11 = s.pengangkut.nomor_bc11;
                if (s.pengangkut.tanggal_bc11) this.w.pengangkut.tanggal_bc11 = s.pengangkut.tanggal_bc11;
                if (s.pengangkut.pos_bc11) this.w.pengangkut.pos_bc11 = s.pengangkut.pos_bc11;
                if (s.pengangkut.subpos_bc11) this.w.pengangkut.subpos_bc11 = s.pengangkut.subpos_bc11;
                if (s.pengangkut.kode_tps) this.w.pengangkut.kode_tps = s.pengangkut.kode_tps;
            }

            // 3. Sinkron Transaksi & Nilai (mendukung key CEISA & kompatibilitas)
            if (allow('transaksi') && s.transaksi) {
                const cifVal = Number(s.transaksi.cif ?? s.transaksi.harga_barang ?? 0);
                const fobVal = Number(s.transaksi.fob ?? s.transaksi.harga_barang ?? 0);
                const frVal = Number(s.transaksi.freight ?? 0);
                const insVal = Number(s.transaksi.asuransi ?? 0);
                const brVal = Number(s.transaksi.bruto ?? s.transaksi.berat_bruto ?? 0);
                const netVal = Number(s.transaksi.netto ?? s.transaksi.berat_bersih ?? 0);

                if (s.transaksi.kode_valuta) this.w.transaksi.kode_valuta = s.transaksi.kode_valuta;
                if (Number(s.transaksi.ndbm_kurs || 0) > 0) this.w.transaksi.ndbm_kurs = Number(s.transaksi.ndbm_kurs);
                if (s.transaksi.kode_incoterm) this.w.transaksi.kode_incoterm = s.transaksi.kode_incoterm;
                if (s.transaksi.kode_asuransi) this.w.transaksi.kode_asuransi = s.transaksi.kode_asuransi;
                if (fobVal > 0) this.w.transaksi.fob = fobVal;
                else if (cifVal > 0) this.w.transaksi.fob = cifVal;
                if (frVal > 0) this.w.transaksi.freight = frVal;
                if (insVal > 0) this.w.transaksi.asuransi = insVal;
                if (brVal > 0) this.w.transaksi.bruto = brVal;
                if (netVal > 0) this.w.transaksi.netto = netVal;
            }

            // 4. Sinkron Nomor Dokumen (Invoice, Packing List, BL/AWB, COO) & 72 Dokumen Pelengkap Tambahan
            if (allow('dokumen') && Array.isArray(s.dokumen_tambahan) && Array.isArray(this.w.dokumen)) {
                s.dokumen_tambahan.forEach((ed) => {
                    const edKode = String(ed.kode_dokumen || '').trim();
                    const edNomor = String(ed.nomor_dokumen || '').trim();
                    if (!edKode || !edNomor) return;
                    const exists = this.w.dokumen.some(d => String(d.kodeDokumen || '') === edKode && (
                        !d.nomorDokumen || d.nomorDokumen === '-' || String(d.nomorDokumen).toUpperCase() === edNomor.toUpperCase() || ['380','217','704','705','740','741'].includes(edKode)
                    ));
                    if (!exists) {
                        this.w.dokumen.push({
                            seriDokumen: this.w.dokumen.length + 1,
                            kodeDokumen: edKode,
                            namaDokumen: ed.nama_dokumen || '',
                            nomorDokumen: edNomor,
                            tanggalDokumen: ed.tanggal_dokumen || new Date().toISOString().slice(0, 10),
                            shipmentDocumentId: '',
                            ecooStatus: this.skaDocCodes.includes(edKode) ? 'Valid / Linked' : '-',
                            linkedSeri: '',
                        });
                    }
                });
                this.renumberDocs();
            }
            if (allow('dokumen') && s.dokumen_nomor && Array.isArray(this.w.dokumen)) {
                if (s.dokumen_nomor.invoice || s.dokumen_nomor.tgl_invoice) {
                    const invDoc = this.w.dokumen.find(d => d.kodeDokumen === '380');
                    if (invDoc) {
                        if (s.dokumen_nomor.invoice) invDoc.nomorDokumen = s.dokumen_nomor.invoice;
                        if (s.dokumen_nomor.tgl_invoice) invDoc.tanggalDokumen = s.dokumen_nomor.tgl_invoice;
                    }
                }
                if (s.dokumen_nomor.packing_list || s.dokumen_nomor.tgl_packing_list) {
                    const plDoc = this.w.dokumen.find(d => d.kodeDokumen === '217');
                    if (plDoc) {
                        if (s.dokumen_nomor.packing_list) plDoc.nomorDokumen = s.dokumen_nomor.packing_list;
                        if (s.dokumen_nomor.tgl_packing_list) plDoc.tanggalDokumen = s.dokumen_nomor.tgl_packing_list;
                    }
                }
                if (s.dokumen_nomor.bl || s.dokumen_nomor.tgl_bl) {
                    const blDoc = this.w.dokumen.find(d => ['704', '705', '740', '741'].includes(d.kodeDokumen));
                    if (blDoc) {
                        if (s.dokumen_nomor.bl) blDoc.nomorDokumen = s.dokumen_nomor.bl;
                        if (s.dokumen_nomor.tgl_bl) blDoc.tanggalDokumen = s.dokumen_nomor.tgl_bl;
                    }
                }
                if (s.dokumen_nomor.coo || s.dokumen_nomor.tgl_coo) {
                    const cooDoc = this.w.dokumen.find(d => ['860', '861', '863', '864', '865'].includes(String(d.kodeDokumen)));
                    if (cooDoc) {
                        if (s.dokumen_nomor.coo) cooDoc.nomorDokumen = s.dokumen_nomor.coo;
                        if (s.dokumen_nomor.tgl_coo) cooDoc.tanggalDokumen = s.dokumen_nomor.tgl_coo;
                        if (s.dokumen_nomor.coo_kode_fasilitas && !cooDoc.kodeFasilitas) cooDoc.kodeFasilitas = s.dokumen_nomor.coo_kode_fasilitas;
                    }
                }
            }

            // 5. Sinkron Kontainer dari dokumen B/L (prioritaskan detail ukuran & tipe aktual)
            if (allow('kemasan') && s.kontainer && (s.kontainer.nomor_kontainer || (Array.isArray(s.kontainer.details) && s.kontainer.details.length > 0))) {
                const details = Array.isArray(s.kontainer.details) && s.kontainer.details.length > 0
                    ? s.kontainer.details
                    : s.kontainer.nomor_kontainer.split(/[\s,;\n]+/).filter(Boolean).map((num, idx) => ({
                        seri: idx + 1, nomor: num, ukuran: '40', jenis: 'F', tipe: '8'
                    }));
                if (details.length > 0) {
                    this.w.kontainer = details.map((c, idx) => ({
                        seriKontainer: idx + 1,
                        nomorKontainer: c.nomor,
                        kodeUkuranKontainer: String(c.ukuran || '40'),
                        kodeJenisKontainer: c.jenis === 'L' ? '7' : '8',
                        kodeTipeKontainer: ['2', '3', '4', '5'].includes(String(c.tipe || '1')) ? String(c.tipe) : '1',
                    }));
                }
            }

            // 6. Sinkron Kemasan dari dokumen B/L
            if (allow('kemasan') && s.kemasan && s.kemasan.total_kemasan > 0) {
                if (!Array.isArray(this.w.kemasan) || this.w.kemasan.length === 0) {
                    this.w.kemasan = [{
                        seriKemasan: 1,
                        kodeJenisKemasan: s.kemasan.jenis_kemasan || 'PK',
                        jumlahKemasan: s.kemasan.total_kemasan,
                        merkKemasan: s.kemasan.merk_kemasan || 'N/M',
                    }];
                } else {
                    this.w.kemasan[0].jumlahKemasan = s.kemasan.total_kemasan;
                    if (s.kemasan.jenis_kemasan) {
                        this.w.kemasan[0].kodeJenisKemasan = s.kemasan.jenis_kemasan;
                    }
                    if (s.kemasan.merk_kemasan) {
                        this.w.kemasan[0].merkKemasan = s.kemasan.merk_kemasan;
                    }
                }
            }

            // 7. Sinkron Barang dari dokumen Invoice sesuai urutan baris asli Invoice (anti-duplikasi & jangan timpa saat upload non-barang)
            const shouldApplyItems = allow('barang') && (s.replace_items !== false || !Array.isArray(this.w.barang) || this.w.barang.length === 0);
            if (shouldApplyItems && Array.isArray(s.items) && s.items.length > 0) {
                const orderedItems = [...s.items].sort((a, b) => Number(a.nomor_urut ?? 0) - Number(b.nomor_urut ?? 0));
                const seenKeys = new Set();
                const uniqueItems = [];
                for (const it of orderedItems) {
                    const descNorm = String(it.uraian_barang || '').toUpperCase().replace(/[^A-Z0-9\s]/g, ' ').replace(/\s+/g, ' ').trim();
                    const fobNorm = Number(it.nilai_fob ?? it.nilai_barang ?? 0).toFixed(2);
                    const qtyNorm = Number(it.jumlah_satuan ?? it.jumlah_kemasan ?? 0).toFixed(2);
                    const dedupKey = descNorm ? `${descNorm}|${fobNorm}|${qtyNorm}` : '';
                    if (dedupKey && seenKeys.has(dedupKey)) continue;
                    if (dedupKey) seenKeys.add(dedupKey);
                    uniqueItems.push(it);
                }
                this.w.barang = uniqueItems.map((it, idx) => {
                    const rawHs = String(it.kode_hs ?? it.pos_tarif ?? '').replace(/\./g, '');
                    return {
                        seri: idx + 1,
                        group: 1,
                        hs_code: rawHs,
                        pernyataan_lartas: it.has_lartas ? 'LARTAS' : 'NON',
                        uraian: it.uraian_barang || '',
                        merk: it.merk || 'TANPA MEREK',
                        tipe: it.tipe || 'TANPA TIPE',
                        spesifikasi: it.spesifikasi || '-',
                        negara_asal: it.negara_asal || s.entitas?.supplier_negara || '',
                        jumlah: Number(it.jumlah_satuan ?? it.jumlah_kemasan ?? 1),
                        satuan: it.satuan_barang || it.kode_satuan || 'PCE',
                        satuan_cipl: it.satuan_cipl || '',
                        jumlah_kemasan: Number(it.jumlah_kemasan ?? 1),
                        kemasan: it.jenis_kemasan || s.kemasan?.jenis_kemasan || 'PK',
                        netto: Number(it.berat_netto ?? 0),
                        bruto: Number(it.berat_bruto ?? 0),
                        fob: Number(it.nilai_fob ?? it.nilai_barang ?? 0),
                        tarif_bm: Number(it.tarif_bm_persen ?? it.tarif_bm ?? 0),
                        tarif_ppn: Number(it.tarif_ppn_persen ?? it.tarif_ppn ?? 11),
                        tarif_pph: Number(it.tarif_pph_persen ?? it.tarif_pph ?? 2.5),
                        kode_fasilitas_bm: '1',
                        kode_fasilitas_ppn: '1',
                        kode_fasilitas_pph: '1',
                        barang_dokumen: [],
                        keterangan_fasilitas: it.keterangan_fasilitas || this.buildDefaultKolom33({ pernyataan_lartas: it.has_lartas ? 'LARTAS' : 'NON', kode_fasilitas_bm: '1', barang_dokumen: [] }),
                        hs_info: it.hs_legal_basis || it.pos_tarif_desc || ''
                    };
                });
            }
            if (allow('barang') || allow('dokumen')) {
                this.syncIntegratedDocPlacementToItems(s.item_spec_notes || '');
                this.syncKolom33FromFormE(false);
            }

            if (allow('barang') || allow('transaksi')) {
                this.recalculatePungutan(false);
            }
            if (this.showPreview && this.pdfMode === 'canvas') {
                this.$nextTick(() => this.refreshPdfHighlights());
            }
        },

        previewDocumentRow(doc) {
            if (doc.shipmentDocumentId) {
                this.previewByDocId(doc.shipmentDocumentId);
            } else {
                this.showToast('Berkas fisik belum ditautkan ke baris dokumen ini. Gunakan Unggah PDF untuk melampirkan.', 'error');
            }
        },

        selectDocForPreview(doc) {
            if (doc.shipmentDocumentId) {
                this.previewByDocId(doc.shipmentDocumentId);
            }
        },

        isDocActiveInPreview(doc) {
            return this.showPreview && this.activePreviewFile && doc.shipmentDocumentId && doc.shipmentDocumentId === this.activePreviewFile.id;
        },

        getPreviewFileExt(docId) {
            const pf = this.previewFiles.find(f => f.id === docId);
            return pf ? pf.ext : 'FILE';
        },

        getDocTypeLabel(kode) {
            const k = String(kode || '').trim();
            const raw = docLabels[k];
            if (!raw) return 'Dokumen Pelengkap (' + k + ')';
            return String(raw).replace(new RegExp('^' + k + '\\s*-\\s*', 'i'), '');
        },

        getDocPlacement(kode) {
            const k = String(kode || '').trim();
            return docPlacementMap[k] || docPlacementMap['999'] || {
                pib_section: 'Kolom 19 (Dokumen) + Lembar Lanjutan Dokumen',
                peb_section: 'Bagian C (Dokumen) + Lembar Lanjutan Dokumen',
                auto_link_barang: false,
                badge_color: 'slate',
            };
        },

        syncIntegratedDocPlacementToItems(specNotes = '') {
            if (!Array.isArray(this.w.dokumen) || !Array.isArray(this.w.barang)) return;
            const autoLinkSeris = [];
            let hasLartasDoc = false;
            let facilityKode = null;
            this.w.dokumen.forEach((d, idx) => {
                const k = String(d?.kodeDokumen || '').trim();
                const s = Number(d?.seriDokumen || (idx + 1));
                const p = this.getDocPlacement(k);
                if (p.auto_link_barang && s > 0) autoLinkSeris.push(s);
                if (this.lartasDocCodes.includes(k)) hasLartasDoc = true;
                if (!facilityKode && this.facilityDocCodes.includes(k)) facilityKode = k;
            });

            this.w.barang.forEach((item) => {
                if (!Array.isArray(item.barang_dokumen)) item.barang_dokumen = [];
                const existing = new Set(item.barang_dokumen.map(bd => Number(bd?.seriDokumen ?? bd)));
                autoLinkSeris.forEach((s) => {
                    if (!existing.has(s)) {
                        item.barang_dokumen.push({ seriDokumen: s });
                        existing.add(s);
                    }
                });
                if (hasLartasDoc) item.pernyataan_lartas = 'LARTAS';
                if (specNotes && (!item.spesifikasi || String(item.spesifikasi).trim() === '-')) {
                    item.spesifikasi = String(specNotes).slice(0, 120);
                }
                if (facilityKode) {
                    if (['911', '912', '913'].includes(facilityKode) && String(item.kode_fasilitas_bm || '1') === '1') {
                        item.kode_fasilitas_bm = '6';
                    } else if (facilityKode === '914') {
                        if (String(item.kode_fasilitas_bm || '1') === '1') item.kode_fasilitas_bm = '5';
                        if (String(item.kode_fasilitas_ppn || '1') === '1') item.kode_fasilitas_ppn = '5';
                        if (String(item.kode_fasilitas_pph || '1') === '1') item.kode_fasilitas_pph = '5';
                    } else if (facilityKode === '915') {
                        if (String(item.kode_fasilitas_ppn || '1') === '1') item.kode_fasilitas_ppn = '6';
                        if (String(item.kode_fasilitas_pph || '1') === '1') item.kode_fasilitas_pph = '6';
                    }
                }
            });
        },

        goToStep(stepId) {
            this.activeStep = stepId;
            if (stepId === 8) {
                this.recalculatePungutan(false);
            }
            if (this.pdfAutoDocSwitch && window.GeniePdfHighlight && this.previewFiles.length > 0) {
                const targetIdx = window.GeniePdfHighlight.pickPreviewIndexForStep(this.previewFiles, stepId, this.activePreviewIndex, 'bc20');
                if (targetIdx !== -1 && targetIdx !== this.activePreviewIndex) {
                    this.activePreviewIndex = targetIdx;
                    if (this.showPreview) {
                        this.$nextTick(() => this.triggerPdfLoad());
                    }
                } else if (this.showPreview && this.pdfMode === 'canvas') {
                    this.$nextTick(() => this.refreshPdfHighlights());
                }
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        nextStep() {
            if (this.activeStep < 9) this.goToStep(this.activeStep + 1);
        },

        prevStep() {
            if (this.activeStep > 1) this.goToStep(this.activeStep - 1);
        },

        isStepComplete(id) {
            switch (id) {
                case 1: return !!(this.w.header.kode_kantor && this.w.header.pelabuhan_bongkar);
                case 2: return !!(this.w.entitas.importir_nama && this.w.entitas.importir_npwp && this.w.entitas.supplier_nama && this.w.entitas.supplier_negara);
                case 3: return this.w.dokumen.length > 0 && this.w.dokumen.some(d => d.kodeDokumen === '380');
                case 4: return !!(this.w.pengangkut.nama_sarana_pengangkut && this.w.pengangkut.pelabuhan_muat && this.w.pengangkut.pelabuhan_bongkar);
                case 5: return this.w.kemasan.length > 0 && this.w.kemasan.every(k => Number(k.jumlahKemasan) > 0);
                case 6: return Number(this.w.transaksi.ndbm_kurs) > 0 && Number(this.w.transaksi.fob) > 0 && Number(this.w.transaksi.bruto) > 0 && Number(this.w.transaksi.netto) > 0 && Number(this.w.transaksi.bruto) >= Number(this.w.transaksi.netto);
                case 7: return this.w.barang.length > 0 && this.w.barang.every(b => (b.hs_code || '').replace(/\D/g, '').length === 8);
                case 8: return true;
                case 9: return !!(this.w.pernyataan.nama_ttd);
                default: return false;
            }
        },

        copyImportirTo(target) {
            if (target === 'pemilik') {
                this.w.entitas.pemilik_jenis_identitas = this.w.entitas.importir_jenis_identitas;
                this.w.entitas.pemilik_npwp = this.w.entitas.importir_npwp;
                this.w.entitas.pemilik_nama = this.w.entitas.importir_nama;
                this.w.entitas.pemilik_alamat = this.w.entitas.importir_alamat;
            } else if (target === 'pemusatan') {
                this.w.entitas.pemusatan_jenis_identitas = this.w.entitas.importir_jenis_identitas;
                this.w.entitas.pemusatan_npwp = this.w.entitas.importir_npwp;
                this.w.entitas.pemusatan_nama = this.w.entitas.importir_nama;
                this.w.entitas.pemusatan_alamat = this.w.entitas.importir_alamat;
            }
            this.showToast('Data Importir berhasil disalin.');
        },

        copyPengirimToPenjual() {
            this.w.entitas.seller_nama = this.w.entitas.supplier_nama;
            this.w.entitas.seller_negara = this.w.entitas.supplier_negara;
            this.w.entitas.seller_alamat = this.w.entitas.supplier_alamat;
            this.showToast('Data Pengirim disalin ke Penjual.');
        },

        // Stage 3: Dokumen helpers & Deteksi Otomatis
        getRequiredLartasDocs() {
            const reqMap = new Map();
            const barang = Array.isArray(this.w?.barang) ? this.w.barang : [];
            const dokumen = Array.isArray(this.w?.dokumen) ? this.w.dokumen : [];
            const existingCodes = new Set(dokumen.map(d => String(d.kodeDokumen || '').trim()));

            barang.forEach((item, idx) => {
                const cleanHs = String(item.hs_code || item.pos_tarif || item.posTarif || '').replace(/\D/g, '');
                const meta = this.lartasRequirementsMap?.[cleanHs] || null;
                const flagStr = String(item.pernyataan_lartas || item.pernyataanLartas || '').toUpperCase();
                const isLartas = flagStr === 'LARTAS' || flagStr === 'Y' || !!item.has_lartas || !!(meta && meta.has_lartas);
                if (!isLartas) return;

                const seri = Number(item.seriBarang || (idx + 1));
                let reqDocs = Array.isArray(meta?.required_documents) ? meta.required_documents : [];
                const importDocs = reqDocs.filter(rd => !String(rd.scope || '').toLowerCase().includes('ekspor'));
                if (importDocs.length > 0) reqDocs = importDocs;

                if (reqDocs.length === 0) {
                    reqDocs = [{
                        kode_dokumen: '959',
                        nama_dokumen: 'Persetujuan Impor (PI) / Laporan Surveyor (LS) Lartas',
                        instansi: 'Kementerian / Lembaga Teknis (INSW)',
                        is_mandatory: true,
                    }];
                }

                reqDocs.forEach((rd) => {
                    const kode = String(rd.kode_dokumen || '959').trim();
                    const nama = String(rd.nama_dokumen || 'Dokumen Perizinan Lartas').trim();
                    const key = kode + '|' + nama.toLowerCase();
                    if (!reqMap.has(key)) {
                        reqMap.set(key, {
                            key,
                            kode_dokumen: kode,
                            nama_dokumen: nama,
                            instansi: String(rd.instansi || 'Instansi Teknis / K/L'),
                            hsCodes: [],
                            seriList: [],
                            isFulfilled: existingCodes.has(kode),
                        });
                    }
                    const entry = reqMap.get(key);
                    if (cleanHs && !entry.hsCodes.includes(cleanHs)) entry.hsCodes.push(cleanHs);
                    if (!entry.seriList.includes(seri)) entry.seriList.push(seri);
                });
            });

            return Array.from(reqMap.values());
        },

        openLartasUploadModal(reqDoc) {
            if (this.isReadOnly) return;
            this.activeStep = 3;
            this.openNewDocModal();
            this.docForm.kodeDokumen = String(reqDoc?.kode_dokumen || '959');
            this.docForm.namaDokumen = String(reqDoc?.nama_dokumen || '');
            this.docForm._lartasContext = reqDoc || null;
            this.docForm._lartasTargetSeris = Array.isArray(reqDoc?.seriList) ? [...reqDoc.seriList] : [];
            this.docTypeSearch = '';
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        openNewDocModal() {
            this.editingDocIndex = null;
            this.docTypeSearch = '';
            this.docForm = {
                kodeDokumen: '380',
                namaDokumen: '',
                nomorDokumen: '',
                tanggalDokumen: new Date().toISOString().slice(0, 10),
                shipmentDocumentId: '',
                ecooStatus: '-',
                linkedSeri: '',
                _lartasContext: null,
                _lartasTargetSeris: [],
            };
            if (this.$refs.docModalFileInput) {
                this.$refs.docModalFileInput.value = '';
            }
            this.docModalOpen = true;
        },

        openEditDocModal(idx) {
            this.editingDocIndex = idx;
            this.docTypeSearch = '';
            this.docForm = Object.assign({ namaDokumen: '' }, this.w.dokumen[idx]);
            if (this.$refs.docModalFileInput) {
                this.$refs.docModalFileInput.value = '';
            }
            this.docModalOpen = true;
        },

        setDocDateToday() {
            this.docForm.tanggalDokumen = new Date().toISOString().slice(0, 10);
        },

        setDocDateYesterday() {
            const d = new Date();
            d.setDate(d.getDate() - 1);
            this.docForm.tanggalDokumen = d.toISOString().slice(0, 10);
        },

        setDocDateSevenDaysAgo() {
            const d = new Date();
            d.setDate(d.getDate() - 7);
            this.docForm.tanggalDokumen = d.toISOString().slice(0, 10);
        },

        async saveDocModal(keepOpen = false) {
            const fileInput = this.$refs.docModalFileInput;
            const file = fileInput && fileInput.files && fileInput.files[0];
            if (!this.docForm.nomorDokumen || !this.docForm.nomorDokumen.trim()) {
                if (!file) {
                    this.showToast('Nomor dokumen wajib diisi (atau unggah berkas PDF izin).', 'error');
                    return;
                }
                this.docForm.nomorDokumen = 'PENDING-' + String(this.docForm.kodeDokumen || 'DOC');
            }
            let syncedUploadData = null;

            if (file) {
                this.modalSaving = true;
                try {
                    const fd = new FormData();
                    fd.append('file', file);
                    fd.append('kode_dokumen', this.docForm.kodeDokumen);
                    fd.append('nama_dokumen', (this.docForm.namaDokumen || '').trim());
                    fd.append('nomor_dokumen', this.docForm.nomorDokumen.trim());
                    fd.append('tanggal_dokumen', this.docForm.tanggalDokumen);
                    fd.append('purpose', 'dokumen');
                    fd.append('use_ai', this.useAiExtraction ? '1' : '0');
                    fd.append('ai_model', this.aiModel || '');

                    const res = await fetch('{{ route("bc20.upload-document", $bc20->id) }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body: fd
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mengunggah lampiran berkas.');

                    if (data.preview_file) {
                        this.previewFiles.unshift(data.preview_file);
                        this.activePreviewIndex = 0;
                        this.showPreview = true;
                        this.docForm.shipmentDocumentId = data.preview_file.id;
                    }
                    if (data.sync_data) {
                        syncedUploadData = data.sync_data;
                    }
                } catch (err) {
                    this.showToast(err.message || 'Gagal mengunggah berkas lampiran.', 'error');
                    this.modalSaving = false;
                    return;
                } finally {
                    this.modalSaving = false;
                    if (fileInput) fileInput.value = '';
                }
            }

            const targetSeris = Array.isArray(this.docForm._lartasTargetSeris) ? [...this.docForm._lartasTargetSeris] : [];
            const cleanDocForm = { ...this.docForm };
            delete cleanDocForm._lartasContext;
            delete cleanDocForm._lartasTargetSeris;

            let savedSeri = null;
            if (this.editingDocIndex === null) {
                savedSeri = this.w.dokumen.length + 1;
                this.w.dokumen.push(Object.assign({ seriDokumen: savedSeri }, cleanDocForm));
            } else {
                savedSeri = this.editingDocIndex + 1;
                this.w.dokumen[this.editingDocIndex] = Object.assign({}, cleanDocForm, { seriDokumen: savedSeri });
            }
            this.renumberDocs();
            const savedDocEntry = this.w.dokumen.find(d => String(d.kodeDokumen) === String(cleanDocForm.kodeDokumen) && String(d.nomorDokumen) === String(cleanDocForm.nomorDokumen)) || this.w.dokumen[this.w.dokumen.length - 1];
            if (savedDocEntry && targetSeris.length > 0 && Array.isArray(this.w.barang)) {
                const sNum = Number(savedDocEntry.seriDokumen);
                this.w.barang.forEach((b, bIdx) => {
                    const bSeri = Number(b.seriBarang || (bIdx + 1));
                    if (!targetSeris.includes(bSeri)) return;
                    if (!Array.isArray(b.barang_dokumen)) b.barang_dokumen = [];
                    if (!b.barang_dokumen.some(bd => Number(bd?.seriDokumen ?? bd) === sNum)) {
                        b.barang_dokumen.push({ seriDokumen: sNum });
                    }
                    this.refreshAutoKolom33(b);
                });
            }
            if (['860', '861', '863', '864', '865'].includes(String(this.docForm?.kodeDokumen || ''))) {
                this.syncKolom33FromFormE(false);
            }
            if (syncedUploadData) {
                this.applyExtractedSyncData(syncedUploadData);
            }

            if (keepOpen) {
                this.showToast('Dokumen berhasil ditambahkan. Silakan isi dokumen berikutnya.');
                this.docForm.namaDokumen = '';
                this.docForm.nomorDokumen = '';
                this.docForm.shipmentDocumentId = '';
                if (fileInput) fileInput.value = '';
            } else {
                this.docModalOpen = false;
                this.showToast('Dokumen berhasil disimpan.');
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        duplicateDocRow(idx) {
            const copy = Object.assign({}, this.w.dokumen[idx]);
            this.w.dokumen.splice(idx + 1, 0, copy);
            this.renumberDocs();
        },

        removeDocRow(idx) {
            this.w.dokumen.splice(idx, 1);
            this.renumberDocs();
        },

        renumberDocs() {
            this.w.dokumen.forEach((d, i) => d.seriDokumen = i + 1);
        },

        sortDocumentsAuto() {
            const order = {
                '380': 1, '325': 2, '315': 3, '331': 4, '217': 5, '804': 6,
                '704': 7, '741': 7, '705': 8, '706': 8, '740': 8,
                '707': 9, '714': 9, '785': 9, '750': 10, '640': 10, '760': 10,
                '860': 11, '861': 11, '864': 11, '865': 11, '863': 11,
                '430': 12, '465': 13, '454': 13, '111': 14,
                '800': 15, '801': 15, '802': 15, '803': 15, '805': 15, '806': 15, '807': 15, '808': 15, '809': 15, '815': 15,
                '810': 16, '814': 16, '820': 16, '852': 16, '853': 16, '854': 16, '856': 16, '857': 16, '858': 16, '862': 16, '831': 16, '872': 16, '880': 16, '882': 16, '885': 16, '888': 16, '943': 16, '944': 16, '951': 16, '952': 16, '956': 16, '958': 16, '959': 16,
                '911': 17, '912': 17, '913': 17, '914': 17, '915': 17, '916': 17,
                '920': 18, '921': 18, '922': 18, '923': 18
            };
            this.w.dokumen.sort((a, b) => (order[a.kodeDokumen] || 99) - (order[b.kodeDokumen] || 99));
            this.renumberDocs();
            this.showToast('Urutan seri dokumen disusun otomatis sesuai standar PIB.');
        },

        validateEcooDocs() {
            let found = false;
            this.w.dokumen.forEach(d => {
                if (this.skaDocCodes.includes(String(d.kodeDokumen || ''))) {
                    d.ecooStatus = 'Valid / Terhubung';
                    found = true;
                }
            });
            this.showToast(found ? 'Dokumen SKA / e-COO (860/861/864/865) tervalidasi aktif.' : 'Belum ada dokumen SKA / COO pada daftar.', found ? 'success' : 'error');
        },

        // Unggah Bundle Berkas (Multi-File / ZIP) dengan Auto-Matching Cerdas
        async handleWizardBundleUpload(event) {
            const files = event.target.files;
            if (!files || files.length === 0) return;

            const fd = new FormData();
            for (let i = 0; i < files.length; i++) {
                fd.append('bundle_files[]', files[i]);
            }
            fd.append('current_dokumen', JSON.stringify(this.w.dokumen));
            fd.append('use_ai', this.useAiExtraction ? '1' : '0');
            fd.append('ai_model', this.aiModel || '');

            this.bundleUploading = true;
            try {
                const res = await fetch('{{ route("bc20.upload-wizard-bundle", $bc20->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memproses bundle dokumen.');

                if (data.preview_files) {
                    this.previewFiles = data.preview_files;
                    if (this.previewFiles.length > 0) {
                        this.activePreviewIndex = 0;
                        this.showPreview = true;
                    }
                }
                if (data.dokumen) {
                    this.w.dokumen = data.dokumen;
                }
                if (data.sync_data) {
                    this.applyExtractedSyncData(data.sync_data);
                }

                this.showToast(data.ai_warning ? `${data.message} (${data.ai_warning})` : (data.message || 'Bundle dokumen berhasil diproses.'));
            } catch (err) {
                this.showToast(err.message || 'Gagal memproses bundle berkas.', 'error');
            } finally {
                this.bundleUploading = false;
                event.target.value = '';
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        // Re-upload / Ganti Berkas PDF Khusus Baris Dokumen Tertentu
        async handleSingleDocReupload(idx, event) {
            const file = event.target.files[0];
            if (!file) return;

            const targetDoc = this.w.dokumen[idx];
            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', 'dokumen');
            fd.append('kode_dokumen', targetDoc ? targetDoc.kodeDokumen : '380');
            fd.append('nomor_dokumen', targetDoc ? targetDoc.nomorDokumen : '');
            fd.append('tanggal_dokumen', targetDoc ? targetDoc.tanggalDokumen : '');
            fd.append('doc_index', idx);
            fd.append('use_ai', this.useAiExtraction ? '1' : '0');
            fd.append('ai_model', this.aiModel || '');

            this.singleDocUploadingIndex = idx;
            try {
                const res = await fetch('{{ route("bc20.upload-document", $bc20->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mengunggah berkas.');

                if (data.preview_file) {
                    const existingIdx = this.previewFiles.findIndex(f => f.id === data.preview_file.id);
                    if (existingIdx !== -1) {
                        this.previewFiles[existingIdx] = data.preview_file;
                        this.activePreviewIndex = existingIdx;
                    } else {
                        this.previewFiles.unshift(data.preview_file);
                        this.activePreviewIndex = 0;
                    }
                    this.showPreview = true;
                }

                if (this.w.dokumen[idx]) {
                    this.w.dokumen[idx].shipmentDocumentId = data.preview_file ? data.preview_file.id : (data.doc_entry ? data.doc_entry.shipmentDocumentId : null);
                    if (data.doc_entry && data.doc_entry.ecooStatus) {
                        this.w.dokumen[idx].ecooStatus = data.doc_entry.ecooStatus;
                    }
                }
                if (data.sync_data) {
                    this.applyExtractedSyncData(data.sync_data);
                }

                this.showToast(data.sync_data
                    ? 'Berkas seri #' + (idx + 1) + ' diperbarui & data PIB disinkronkan.'
                    : 'Berkas fisik untuk seri #' + (idx + 1) + ' berhasil diperbarui.');
            } catch (err) {
                this.showToast(err.message || 'Gagal mengunggah berkas revisi.', 'error');
            } finally {
                this.singleDocUploadingIndex = null;
                event.target.value = '';
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        async handleWizardDocUpload(event, purpose = 'dokumen') {
            const file = event.target.files[0];
            if (!file) return;

            const fd = new FormData();
            fd.append('file', file);
            fd.append('purpose', purpose);
            fd.append('kode_dokumen', purpose === 'noa' ? '750' : (purpose === 'freight' ? '430' : 'auto'));
            fd.append('use_ai', this.useAiExtraction ? '1' : '0');
            fd.append('ai_model', this.aiModel || '');

            try {
                const res = await fetch('{{ route("bc20.upload-document", $bc20->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal unggah dokumen.');

                if (data.preview_file) {
                    this.previewFiles.unshift(data.preview_file);
                    this.activePreviewIndex = 0;
                    this.showPreview = true;
                }

                if (purpose === 'noa') {
                    this.w.pengangkut.noa_document_id = data.preview_file.id;
                } else if (purpose === 'freight') {
                    this.w.transaksi.freight_document_id = data.preview_file.id;
                } else if (data.doc_entry) {
                    data.doc_entry.seriDokumen = this.w.dokumen.length + 1;
                    this.w.dokumen.push(data.doc_entry);
                }

                if (purpose === 'dokumen' && data.sync_data) {
                    this.applyExtractedSyncData(data.sync_data);
                }

                this.showToast(data.sync_data ? 'Berkas diunggah, diekstrak, & form disinkronkan.' : 'Berkas berhasil diunggah & tampil di preview.');
            } catch (err) {
                this.showToast(err.message || 'Gagal unggah berkas.', 'error');
            } finally {
                event.target.value = '';
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        // Stage 4: Pengangkut
        smartSyncBc11() {
            if (
                !this.w.pengangkut.nomor_bc11 ||
                !this.w.pengangkut.pos_bc11 ||
                !this.w.pengangkut.nama_sarana_pengangkut ||
                !this.w.pengangkut.nomor_voyage ||
                !Array.isArray(this.w.kontainer) ||
                this.w.kontainer.length === 0
            ) {
                this.resyncFromDocuments();
                return;
            }
            this.showToast('Data manifest BC 1.1, pengangkut & peti kemas sudah terisi.');
        },

        async detectCarrierLive() {
            const namaKapal = (this.w.pengangkut.nama_sarana_pengangkut || '').trim();
            const voyageNo = (this.w.pengangkut.nomor_voyage || '').trim();
            if (!namaKapal && !voyageNo) {
                this.showToast('Isi Nama Sarana Pengangkut atau Nomor Voy/Flight terlebih dahulu.', 'error');
                return;
            }
            if (this.carrierDetecting) return;
            this.carrierDetecting = true;

            try {
                const res = await fetch('{{ route("bc20.detect-carrier") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'Accept': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}'
                    },
                    body: JSON.stringify({
                        cara_angkut: this.w.pengangkut.cara_angkut || '1',
                        nama_sarana_pengangkut: namaKapal,
                        nomor_voyage: voyageNo,
                        pelabuhan_muat: this.w.pengangkut.pelabuhan_muat || '',
                        pelabuhan_bongkar: this.w.pengangkut.pelabuhan_bongkar || 'IDTPP',
                        shipment_id: @json($bc20->shipment?->id)
                    })
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Gagal mendeteksi data pengangkut.');
                }

                if (data.ref_updates) {
                    this.mergeRefUpdates(data.ref_updates);
                }

                const updatedFields = [];
                if (data.flag) {
                    this.w.pengangkut.bendera_kapal = data.flag;
                    updatedFields.push('Bendera ' + data.flag + (data.flag_name ? ' (' + data.flag_name + ')' : ''));
                }
                const apiDateYmd = data.arrival_date_ymd || data.actual_arrival_date_ymd || data.eta_date_ymd || '';
                if (apiDateYmd) {
                    this.applyCarrierEta(apiDateYmd, null, true);
                    updatedFields.push((data.data?.is_arrived ? 'ATA ' : 'ETA ') + apiDateYmd);
                }

                this.carrierRadar = data.data || null;
                const modeNote = (data.data && data.data.is_estimated) ? 'Estimasi Rute' : 'Live Open API';
                this.showToast(
                    updatedFields.length > 0
                        ? `Terdeteksi (${modeNote}): ${updatedFields.join(' • ')}`
                        : `Posisi terpantau (${modeNote}), namun bendera belum tersedia di AIS.`
                );
            } catch (err) {
                this.showToast(err.message || 'Gagal menghubungi Open API pengangkut.', 'error');
            } finally {
                this.carrierDetecting = false;
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        applyCarrierEta(dateYmd, label = 'API Live', silent = false) {
            const clean = String(dateYmd || '').trim().slice(0, 10);
            if (!/^\d{4}-\d{2}-\d{2}$/.test(clean)) {
                if (!silent) {
                    this.showToast('Format tanggal ETA/ATA dari API tidak valid.', 'error');
                }
                return;
            }
            this.w.pengangkut.tanggal_tiba = clean;
            this.$nextTick(() => {
                if (this.$refs.tanggalTibaInput) {
                    this.$refs.tanggalTibaInput.value = clean;
                    this.$refs.tanggalTibaInput.dispatchEvent(new Event('input', { bubbles: true }));
                }
            });
            if (!silent) {
                this.showToast('Perkiraan Tanggal Tiba diubah ke ' + this.formatYmdToId(clean) + (label ? ' (' + label + ')' : '') + '.');
            }
        },

        formatYmdToId(ymd) {
            const m = String(ymd || '').match(/^(\d{4})-(\d{2})-(\d{2})$/);
            return m ? `${m[3]}/${m[2]}/${m[1]}` : (ymd || '-');
        },

        // Stage 5: Kemasan & Kontainer
        addKemasan() {
            this.w.kemasan.push({ seriKemasan: this.w.kemasan.length + 1, kodeJenisKemasan: 'CT', jumlahKemasan: 1, merkKemasan: '-' });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        duplicateKemasan(idx) {
            this.w.kemasan.splice(idx + 1, 0, Object.assign({}, this.w.kemasan[idx]));
        },
        removeKemasan(idx) {
            if (this.w.kemasan.length > 1) this.w.kemasan.splice(idx, 1);
        },

        addKontainer() {
            this.w.kontainer.push({ seriKontainer: this.w.kontainer.length + 1, nomorKontainer: '', kodeUkuranKontainer: '40', kodeJenisKontainer: '8', kodeTipeKontainer: '1' });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        duplicateKontainer(idx) {
            this.w.kontainer.splice(idx + 1, 0, Object.assign({}, this.w.kontainer[idx]));
        },
        removeKontainer(idx) {
            this.w.kontainer.splice(idx, 1);
            this.w.kontainer.forEach((c, i) => c.seriKontainer = i + 1);
        },
        isValidContainerNumber(num) {
            const clean = (num || '').toString().trim().toUpperCase();
            return clean === '' || /^[A-Z]{4}[0-9]{7}$/.test(clean);
        },

        // Stage 6: Transaksi
        computedCifValuta() {
            const fob = parseFloat(this.w.transaksi.fob || 0);
            const freight = parseFloat(this.w.transaksi.freight || 0);
            const asuransi = parseFloat(this.w.transaksi.asuransi || 0);
            const add = parseFloat(this.w.transaksi.biaya_tambahan || 0);
            const sub = parseFloat(this.w.transaksi.biaya_pengurang || 0);
            return Math.max(0, fob + freight + asuransi + add - sub);
        },
        computedCifRupiah() {
            return Math.round(this.computedCifValuta() * parseFloat(this.w.transaksi.ndbm_kurs || 0));
        },
        async fetchActiveKurs(notify = true, forceRefresh = false) {
            this.kursLoading = true;
            try {
                const suffix = forceRefresh ? '?refresh=1' : '';
                const res = await fetch('/ceisa/kurs/' + encodeURIComponent(this.w.transaksi.kode_valuta || 'USD') + suffix);
                if (res.ok) {
                    const data = await res.json();
                    if (data.nilai_kurs) {
                        this.w.transaksi.ndbm_kurs = parseFloat(data.nilai_kurs);
                        this.kmkInfo = {
                            nomor_kmk: data.nomor_kmk || 'KMK-NDPBM',
                            periode: (data.tanggal_mulai && data.tanggal_selesai) ? (data.tanggal_mulai + ' s/d ' + data.tanggal_selesai) : ''
                        };
                        this.recalculatePungutan(false);
                        if (notify) {
                            this.showToast('Kurs ' + (this.w.transaksi.kode_valuta || 'USD') + ' diperbarui: Rp ' + this.formatDecimal(this.w.transaksi.ndbm_kurs));
                        }
                    }
                }
            } catch (e) {
                if (notify) this.showToast('Gagal mengambil kurs KMK aktif.', 'error');
            } finally {
                this.kursLoading = false;
            }
        },
        applyHeaderFobFromBarang() {
            const sum = this.totalBarangFob();
            if (sum > 0) {
                this.w.transaksi.fob = sum;
                this.recalculatePungutan(false);
                this.showToast('Harga Barang Header disamakan dengan total barang (' + this.formatDecimal(sum) + ').');
            }
        },
        applyDefaultInsuranceHalfPercent() {
            const fob = parseFloat(this.w.transaksi.fob || 0);
            if (fob <= 0) return;
            this.w.transaksi.asuransi = Math.round(fob * 0.005 * 100) / 100;
            this.recalculatePungutan(false);
            this.showToast('Estimasi asuransi 0,5% diterapkan: ' + this.formatDecimal(this.w.transaksi.asuransi));
        },
        totalBarangFob() {
            return Math.round(this.w.barang.reduce((acc, b) => acc + parseFloat(b.fob || 0), 0) * 100) / 100;
        },
        totalBarangNetto() {
            return Math.round(this.w.barang.reduce((acc, b) => acc + parseFloat(b.netto || 0), 0) * 100) / 100;
        },
        totalBarangKemasan() {
            return Math.round(this.w.barang.reduce((acc, b) => acc + parseFloat(b.jumlah_kemasan || 0), 0));
        },
        totalHeaderKemasan() {
            return Math.round(this.w.kemasan.reduce((acc, k) => acc + parseFloat(k.jumlahKemasan || 0), 0));
        },
        prorateNettoToBarang() {
            const headerNetto = parseFloat(this.w.transaksi.netto || 0);
            if (headerNetto <= 0 || this.w.barang.length === 0) return;
            const totalFob = this.totalBarangFob();
            let allocated = 0;
            this.w.barang.forEach((b, idx) => {
                if (idx === this.w.barang.length - 1) {
                    b.netto = Math.max(0, Math.round((headerNetto - allocated) * 100) / 100);
                } else {
                    const share = totalFob > 0 ? (parseFloat(b.fob || 0) / totalFob) : (1 / this.w.barang.length);
                    const piece = Math.round(headerNetto * share * 100) / 100;
                    b.netto = piece;
                    allocated += piece;
                }
            });
            this.showToast('Berat bersih barang diproporsikan menjadi total ' + this.formatDecimal(headerNetto) + ' KG.');
        },

        // Stage 7: Barang
        ensureAtLeastOneBarang() {
            if (!Array.isArray(this.w.barang) || this.w.barang.length === 0) {
                this.w.barang = [{
                    seri: 1, group: 1, hs_code: '', pernyataan_lartas: 'NON',
                    uraian: '', merk: 'TANPA MEREK', tipe: 'TANPA TIPE', spesifikasi: '-',
                    negara_asal: this.w.entitas?.supplier_negara || '', jumlah: 1, satuan: 'PCE', jumlah_kemasan: 1, kemasan: 'CT',
                    netto: parseFloat(this.w.transaksi.netto || 1), bruto: parseFloat(this.w.transaksi.bruto || 1),
                    fob: parseFloat(this.w.transaksi.fob || 100),
                    tarif_bm: 0, tarif_ppn: 11, tarif_pph: 2.5,
                    kode_fasilitas_bm: '1', kode_fasilitas_ppn: '1', kode_fasilitas_pph: '1',
                    keterangan_fasilitas: this.buildDefaultKolom33({ pernyataan_lartas: 'NON', kode_fasilitas_bm: '1', barang_dokumen: [] }),
                    hs_info: ''
                }];
            }
        },
        filteredBarang() {
            const q = (this.barangSearch || '').trim().toLowerCase();
            return this.w.barang
                .map((it, origIdx) => Object.assign({}, it, { _origIdx: origIdx, _uid: origIdx + '_' + (it.hs_code || '') }))
                .filter(it => !q || (it.uraian || '').toLowerCase().includes(q) || (it.hs_code || '').toLowerCase().includes(q));
        },
        openNewBarangModal() {
            this.editingBarangIndex = null;
            this.barangForm = {
                seri: this.w.barang.length + 1, group: 1, hs_code: '', pernyataan_lartas: 'NON',
                uraian: '', merk: 'TANPA MEREK', tipe: 'TANPA TIPE', spesifikasi: '-', negara_asal: this.w.entitas?.supplier_negara || '',
                jumlah: 1, satuan: 'PCE', satuan_cipl: '', jumlah_kemasan: 1, kemasan: 'CT', netto: 100, bruto: 110, fob: 1000,
                tarif_bm: 0, tarif_ppn: 11, tarif_pph: 2.5,
                kode_fasilitas_bm: '1', kode_fasilitas_ppn: '1', kode_fasilitas_pph: '1',
                barang_dokumen: [],
                keterangan_fasilitas: this.buildDefaultKolom33({ pernyataan_lartas: 'NON', kode_fasilitas_bm: '1', barang_dokumen: [] }),
                hs_info: ''
            };
            this.barangModalOpen = true;
        },
        getCiplUnitHint(itemOrCode) {
            if (!itemOrCode) return '';
            if (typeof itemOrCode === 'string') {
                const code = itemOrCode.toUpperCase().trim();
                return satuanCiplHints[code] || '';
            }
            const code = String(itemOrCode.satuan || '').toUpperCase().trim();
            const raw = String(itemOrCode.satuan_cipl || '').toUpperCase().trim();
            if (raw && raw !== code) return raw;
            return satuanCiplHints[code] || '';
        },
        openEditBarangModal(origIdx) {
            this.editingBarangIndex = origIdx;
            this.barangForm = JSON.parse(JSON.stringify(this.w.barang[origIdx]));
            if (!Array.isArray(this.barangForm.barang_dokumen)) {
                this.barangForm.barang_dokumen = [];
            }
            this.barangModalOpen = true;
        },
        toggleBarangDocLink(seriDokumen) {
            if (!Array.isArray(this.barangForm.barang_dokumen)) {
                this.barangForm.barang_dokumen = [];
            }
            const seriNum = Number(seriDokumen);
            const idx = this.barangForm.barang_dokumen.findIndex(d => Number(d.seriDokumen) === seriNum);
            if (idx !== -1) {
                this.barangForm.barang_dokumen.splice(idx, 1);
            } else {
                const doc = this.w.dokumen.find(d => Number(d.seriDokumen) === seriNum) || {};
                this.barangForm.barang_dokumen.push({
                    seriDokumen: seriNum,
                    kodeDokumen: doc.kodeDokumen || '',
                    nomorDokumen: doc.nomorDokumen || '',
                    tanggalDokumen: doc.tanggalDokumen || ''
                });
                if (this.lartasDocCodes.includes(String(doc.kodeDokumen || '').trim())) {
                    this.barangForm.pernyataan_lartas = 'LARTAS';
                }
            }
            this.refreshAutoKolom33(this.barangForm);
        },
        isBarangDocLinked(seriDokumen) {
            if (!Array.isArray(this.barangForm?.barang_dokumen)) return false;
            return this.barangForm.barang_dokumen.some(d => Number(d.seriDokumen) === Number(seriDokumen));
        },
        saveBarangModal() {
            if (this.editingBarangIndex === null) {
                this.w.barang.push(JSON.parse(JSON.stringify(this.barangForm)));
            } else {
                this.w.barang[this.editingBarangIndex] = JSON.parse(JSON.stringify(this.barangForm));
            }
            this.w.barang.forEach((b, i) => b.seri = i + 1);
            this.barangModalOpen = false;
            this.recalcFobFromBarang();
            this.recalculatePungutan(false);
            if (this.showPreview && this.pdfMode === 'canvas') {
                this.$nextTick(() => this.refreshPdfHighlights());
            }
        },
        duplicateBarang(origIdx) {
            const copy = JSON.parse(JSON.stringify(this.w.barang[origIdx]));
            this.w.barang.splice(origIdx + 1, 0, copy);
            this.w.barang.forEach((b, i) => b.seri = i + 1);
            this.recalcFobFromBarang();
            this.recalculatePungutan(false);
            if (this.showPreview && this.pdfMode === 'canvas') {
                this.$nextTick(() => this.refreshPdfHighlights());
            }
        },
        removeBarang(origIdx) {
            if (this.w.barang.length > 1) {
                this.w.barang.splice(origIdx, 1);
                this.w.barang.forEach((b, i) => b.seri = i + 1);
                this.recalcFobFromBarang();
                this.recalculatePungutan(false);
            }
        },
        recalcFobFromBarang() {
            const sum = this.w.barang.reduce((acc, b) => acc + parseFloat(b.fob || 0), 0);
            if (sum > 0) this.w.transaksi.fob = Math.round(sum * 100) / 100;
        },
        async lookupHsForModal() {
            const hs = (this.barangForm.hs_code || '').replace(/\D/g, '');
            if (hs.length < 6) {
                this.showToast('Masukkan minimal 6-8 digit angka HS Code terlebih dahulu.', 'warning');
                return;
            }
            try {
                const res = await fetch('/ceisa/tarif-hs/' + hs);
                if (res.ok) {
                    const data = await res.json();
                    const d = (data && data.data) ? data.data : data;
                    if (data && data.success !== false && d) {
                        if (d.bm !== undefined) this.barangForm.tarif_bm = parseFloat(d.bm);
                        if (d.ppn !== undefined) this.barangForm.tarif_ppn = parseFloat(d.ppn);
                        if (d.pph !== undefined) this.barangForm.tarif_pph = parseFloat(d.pph);
                        this.barangForm.pernyataan_lartas = (d.has_lartas || d.is_lartas) ? 'LARTAS' : 'NON';
                        this.barangForm.hs_info = 'BTKI: BM ' + (d.bm ?? 0) + '%, PPN ' + (d.ppn ?? 11) + '%, PPh ' + (d.pph ?? 2.5) + '% - ' + (d.lartas || 'Non-Lartas');
                        this.lartasRequirementsMap[hs] = {
                            code: d.code || hs,
                            has_lartas: !!(d.has_lartas || d.is_lartas),
                            lartas: d.lartas || '',
                            required_documents: Array.isArray(d.required_documents) ? d.required_documents : [],
                        };
                        this.refreshAutoKolom33(this.barangForm);
                        this.showToast('Tarif BTKI ' + (d.code || hs) + ' dimuat.');
                    } else {
                        this.showToast('Pos tarif tidak ditemukan di database BTKI.', 'warning');
                    }
                }
            } catch (e) {
                this.showToast('Gagal memeriksa pos tarif BTKI.', 'error');
            }
        },
        async searchModalHs(forceBrowse = false) {
            const rawQ = String(this.barangForm.hs_code || '').trim();
            const q = rawQ.length >= 2 ? rawQ : (forceBrowse ? String(this.barangForm.uraian || '').trim() : '');
            if (!forceBrowse && q.length < 2) {
                this.modalHsResults = [];
                this.modalHsOpen = false;
                return;
            }
            this.modalHsLoading = true;
            this.modalHsOpen = true;
            try {
                const url = '{{ route("ceisa.hs-search") }}?q=' + encodeURIComponent(q) + (forceBrowse ? '&browse=1' : '');
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    this.modalHsResults = data.data || [];
                }
            } catch (e) {
                this.modalHsResults = [];
            } finally {
                this.modalHsLoading = false;
            }
        },
        selectModalHsItem(item) {
            const code = String(item.clean_code || item.code || '').replace(/\D/g, '');
            this.barangForm.hs_code = code || String(item.code || '');
            if (item.duty_bm !== undefined) this.barangForm.tarif_bm = parseFloat(item.duty_bm || 0);
            if (item.duty_ppn !== undefined) this.barangForm.tarif_ppn = parseFloat(item.duty_ppn || 11);
            if (item.duty_pph !== undefined) this.barangForm.tarif_pph = parseFloat(item.duty_pph || 2.5);
            this.barangForm.pernyataan_lartas = item.has_lartas ? 'LARTAS' : 'NON';
            this.barangForm.hs_info = 'BTKI ' + this.barangForm.hs_code + ': ' + (item.description || '').slice(0, 70);
            this.refreshAutoKolom33(this.barangForm);
            this.modalHsOpen = false;
            if (item.has_lartas) {
                this.lookupHsForModal();
            }
            this.showToast('HS Code ' + this.barangForm.hs_code + ' dipilih.');
        },
        openInlineHsEditor(origIdx, event) {
            const target = this.w.barang[origIdx];
            if (!target) return;
            const rect = event?.currentTarget?.getBoundingClientRect ? event.currentTarget.getBoundingClientRect() : { top: 180, bottom: 210, left: 120 };
            const top = Math.max(12, Math.min(rect.bottom + 6, window.innerHeight - 340));
            const left = Math.max(12, Math.min(rect.left, window.innerWidth - 356));
            this.inlineHsStyle = 'top:' + top + 'px;left:' + left + 'px;';
            this.inlineHsIndex = origIdx;
            this.inlineHsQuery = String(target.hs_code || '').trim();
            this.fetchInlineHsList(true);
        },
        closeInlineHsEditor() {
            this.inlineHsIndex = null;
            this.inlineHsResults = [];
        },
        async fetchInlineHsList(forceBrowse = false) {
            const target = this.w.barang[this.inlineHsIndex] || {};
            const typed = String(this.inlineHsQuery || '').trim();
            const q = typed.length >= 2 ? typed : (forceBrowse ? String(target.uraian || '').trim() : '');
            if (!forceBrowse && q.length < 2) {
                this.inlineHsResults = [];
                return;
            }
            this.inlineHsLoading = true;
            try {
                const url = '{{ route("ceisa.hs-search") }}?q=' + encodeURIComponent(q) + (forceBrowse ? '&browse=1' : '');
                const res = await fetch(url);
                if (res.ok) {
                    const data = await res.json();
                    this.inlineHsResults = data.data || [];
                }
            } catch (e) {
                this.inlineHsResults = [];
            } finally {
                this.inlineHsLoading = false;
            }
        },
        selectInlineHsItem(item) {
            const idx = this.inlineHsIndex;
            if (idx === null || !this.w.barang[idx]) return;
            const code = String(item.clean_code || item.code || '').replace(/\D/g, '') || String(item.code || '');
            this.w.barang[idx].hs_code = code;
            if (item.duty_bm !== undefined) this.w.barang[idx].tarif_bm = parseFloat(item.duty_bm || 0);
            if (item.duty_ppn !== undefined) this.w.barang[idx].tarif_ppn = parseFloat(item.duty_ppn || 11);
            if (item.duty_pph !== undefined) this.w.barang[idx].tarif_pph = parseFloat(item.duty_pph || 2.5);
            this.w.barang[idx].pernyataan_lartas = item.has_lartas ? 'LARTAS' : 'NON';
            this.w.barang[idx].hs_info = item.description || '';
            this.refreshAutoKolom33(this.w.barang[idx]);
            this.recalculatePungutan(false);
            this.closeInlineHsEditor();
            this.showToast('HS Code Seri #' + (idx + 1) + ' diperbarui ke ' + code + '.');
        },
        async commitInlineHsManual() {
            const idx = this.inlineHsIndex;
            if (idx === null || !this.w.barang[idx]) return;
            const clean = String(this.inlineHsQuery || '').replace(/\D/g, '');
            if (clean.length < 6) {
                this.showToast('Masukkan minimal 6-8 digit angka HS Code atau pilih dari list.', 'warning');
                return;
            }
            this.w.barang[idx].hs_code = clean;
            try {
                const res = await fetch('/ceisa/tarif-hs/' + clean);
                if (res.ok) {
                    const data = await res.json();
                    const d = (data && data.data) ? data.data : data;
                    if (data && data.success !== false && d) {
                        if (d.bm !== undefined) this.w.barang[idx].tarif_bm = parseFloat(d.bm);
                        if (d.ppn !== undefined) this.w.barang[idx].tarif_ppn = parseFloat(d.ppn);
                        if (d.pph !== undefined) this.w.barang[idx].tarif_pph = parseFloat(d.pph);
                        this.w.barang[idx].pernyataan_lartas = (d.has_lartas || d.is_lartas) ? 'LARTAS' : 'NON';
                        if (d.desc) this.w.barang[idx].hs_info = d.desc;
                        this.refreshAutoKolom33(this.w.barang[idx]);
                    }
                }
            } catch (e) {}
            this.recalculatePungutan(false);
            this.closeInlineHsEditor();
            this.showToast('HS Code Seri #' + (idx + 1) + ' diset ke ' + clean + '.');
        },
        async syncAllHsRates() {
            this.syncingRates = true;
            let synced = 0;
            try {
                for (let i = 0; i < this.w.barang.length; i++) {
                    const hs = (this.w.barang[i].hs_code || '').replace(/\D/g, '');
                    if (hs.length >= 6) {
                        try {
                            const res = await fetch('/ceisa/tarif-hs/' + hs);
                            if (res.ok) {
                                const data = await res.json();
                                const d = (data && data.data) ? data.data : data;
                                if (data && data.success !== false && d) {
                                    if (d.bm !== undefined) this.w.barang[i].tarif_bm = parseFloat(d.bm);
                                    if (d.ppn !== undefined) this.w.barang[i].tarif_ppn = parseFloat(d.ppn);
                                    if (d.pph !== undefined) this.w.barang[i].tarif_pph = parseFloat(d.pph);
                                    this.w.barang[i].pernyataan_lartas = (d.has_lartas || d.is_lartas) ? 'LARTAS' : 'NON';
                                    if (d.desc) this.w.barang[i].hs_info = d.desc;
                                    this.refreshAutoKolom33(this.w.barang[i]);
                                    synced++;
                                }
                            }
                        } catch (e) {}
                    }
                }
                this.recalculatePungutan(false);
                this.showToast('Tarif BTKI untuk ' + synced + ' dari ' + this.w.barang.length + ' barang berhasil disinkronkan.');
            } finally {
                this.syncingRates = false;
            }
        },
        async importBarangCsv() {
            const raw = (this.csvImportText || '').trim();
            if (!raw) {
                this.showToast('Tempel minimal 1 baris data barang terlebih dahulu.', 'warning');
                return;
            }
            const lines = raw.split(/\r?\n/).map(l => l.trim()).filter(Boolean);
            const imported = [];
            for (const line of lines) {
                // Skip header line if detected
                if (/^(hs|pos_?tarif)/i.test(line)) continue;
                const sep = line.includes('\t') ? '\t' : (line.includes(';') ? ';' : ',');
                const cols = line.split(sep).map(c => c.trim());
                if (cols.length < 2) continue;
                const hsClean = (cols[0] || '').replace(/\D/g, '').padEnd(8, '0').slice(0, 8);
                const uraian = (cols[1] || 'KOMODITAS IMPOR').toUpperCase();
                const jumlah = parseFloat(cols[2] || '1') || 1;
                const satuan = (cols[3] || 'PCE').toUpperCase();
                const netto = parseFloat(cols[4] || '10') || 10;
                const fob = parseFloat(cols[5] || '100') || 100;
                imported.push({
                    seri: this.w.barang.length + imported.length + 1,
                    group: 1,
                    hs_code: hsClean,
                    pernyataan_lartas: 'NON',
                    uraian: uraian,
                    merk: cols[6] || 'TANPA MEREK',
                    tipe: cols[7] || 'TANPA TIPE',
                    spesifikasi: '-',
                    negara_asal: this.w.entitas?.supplier_negara || '',
                    jumlah: jumlah,
                    satuan: satuan,
                    jumlah_kemasan: Math.max(1, Math.round(jumlah)),
                    kemasan: 'CT',
                    netto: netto,
                    bruto: Math.round(netto * 1.05 * 100) / 100,
                    fob: fob,
                    tarif_bm: 0,
                    tarif_ppn: 11,
                    tarif_pph: 2.5,
                    kode_fasilitas_bm: '1',
                    kode_fasilitas_ppn: '1',
                    kode_fasilitas_pph: '1',
                    barang_dokumen: [],
                    keterangan_fasilitas: this.buildDefaultKolom33({ pernyataan_lartas: 'NON', kode_fasilitas_bm: '1', barang_dokumen: [] }),
                    hs_info: ''
                });
            }
            if (imported.length === 0) {
                this.showToast('Format baris tidak valid. Gunakan: HS_CODE;URAIAN;JUMLAH;SATUAN;NETTO;FOB', 'error');
                return;
            }
            if (this.w.barang.length === 1 && (!this.w.barang[0].uraian || this.w.barang[0].uraian === 'BARANG IMPOR')) {
                this.w.barang = imported;
            } else {
                this.w.barang.push(...imported);
            }
            this.w.barang.forEach((b, i) => b.seri = i + 1);
            this.csvImportModalOpen = false;
            this.csvImportText = '';
            this.recalcFobFromBarang();
            await this.syncAllHsRates();
        },

        // HS Code Recommendation & BTKI Live Search Methods
        openHsRecommendationModal(origIdx) {
            this.activeRecommendIndex = origIdx;
            const item = this.w.barang[origIdx];
            this.recommendSearchQuery = (item.uraian || item.hs_code || '').trim();
            this.recommendCandidates = [];
            this.recommendModalOpen = true;
            this.fetchHsRecommendations();
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        async fetchHsRecommendations() {
            if (!this.recommendSearchQuery) return;
            this.recommendLoading = true;
            try {
                const res = await fetch('{{ route("ceisa.hs-recommend") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        keyword: this.recommendSearchQuery,
                        direction: 'IMPORT',
                        limit: 5
                    })
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.success && data.candidates) {
                        this.recommendCandidates = data.candidates;
                    }
                }
            } catch (e) {
                console.error(e);
            } finally {
                this.recommendLoading = false;
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },
        applyHsRecommendation(candidate) {
            if (this.activeRecommendIndex !== null && this.w.barang[this.activeRecommendIndex]) {
                const item = this.w.barang[this.activeRecommendIndex];
                item.hs_code = candidate.hs_code;
                item.tarif_bm = parseFloat(candidate.bm ?? 0);
                item.tarif_ppn = parseFloat(candidate.ppn ?? 11);
                item.tarif_pph = parseFloat(candidate.pph ?? 2.5);
                item.pernyataan_lartas = candidate.is_lartas ? 'LARTAS' : 'NON';
                item.hs_info = candidate.description || candidate.legal;
                this.recalculatePungutan(false);
                this.recommendModalOpen = false;
                this.showToast('Pos tarif ' + candidate.hs_code + ' (' + candidate.confidence_percent + '%) berhasil diterapkan ke barang Seri #' + item.seri + '.');
            }
        },
        applyHsRecommendationToModal(candidate) {
            this.barangForm.hs_code = candidate.hs_code;
            this.barangForm.tarif_bm = parseFloat(candidate.bm ?? 0);
            this.barangForm.tarif_ppn = parseFloat(candidate.ppn ?? 11);
            this.barangForm.tarif_pph = parseFloat(candidate.pph ?? 2.5);
            this.barangForm.pernyataan_lartas = candidate.is_lartas ? 'LARTAS' : 'NON';
            this.barangForm.hs_info = candidate.description || candidate.legal;
            this.recommendModalOpen = false;
            this.showToast('Pos tarif ' + candidate.hs_code + ' disalin ke form barang.');
        },
        async autoRecommendAllHs() {
            if (!this.w.barang || this.w.barang.length === 0) return;
            this.autoRecommendLoading = true;
            try {
                const res = await fetch('{{ route("ceisa.hs-recommend") }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({
                        items: this.w.barang,
                        direction: 'IMPORT'
                    })
                });
                if (res.ok) {
                    const data = await res.json();
                    if (data.success && data.data) {
                        let updatedCount = 0;
                        data.data.forEach((resItem, idx) => {
                            if (this.w.barang[idx] && resItem.top_candidate) {
                                const top = resItem.top_candidate;
                                this.w.barang[idx].hs_code = top.hs_code;
                                this.w.barang[idx].tarif_bm = parseFloat(top.bm ?? 0);
                                this.w.barang[idx].tarif_ppn = parseFloat(top.ppn ?? 11);
                                this.w.barang[idx].tarif_pph = parseFloat(top.pph ?? 2.5);
                                this.w.barang[idx].pernyataan_lartas = top.is_lartas ? 'LARTAS' : 'NON';
                                this.w.barang[idx].hs_info = top.description;
                                updatedCount++;
                            }
                        });
                        this.recalculatePungutan(false);
                        this.showToast(updatedCount + ' item barang berhasil disinkronkan dengan rekomendasi HS Code BTKI 2022.');
                    }
                }
            } catch (e) {
                this.showToast('Gagal memproses rekomendasi otomatis: ' + e.message, 'error');
            } finally {
                this.autoRecommendLoading = false;
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },
        async onBtkiSearchInput() {
            const q = (this.btkiSearchInput || '').trim();
            if (q.length < 2) {
                this.btkiSearchResults = [];
                this.btkiSearchOpen = false;
                return;
            }
            this.btkiSearchLoading = true;
            try {
                const res = await fetch('{{ route("ceisa.hs-search") }}?q=' + encodeURIComponent(q));
                if (res.ok) {
                    const data = await res.json();
                    if (data.success) {
                        this.btkiSearchResults = data.data || [];
                        this.btkiSearchOpen = this.btkiSearchResults.length > 0;
                    }
                }
            } catch (e) {
                console.error(e);
            } finally {
                this.btkiSearchLoading = false;
            }
        },
        selectBtkiSearchItem(item) {
            this.btkiSearchOpen = false;
            this.btkiSearchInput = item.code + ' - ' + item.description;
            this.barangForm = {
                seri: this.w.barang.length + 1,
                group: 1,
                hs_code: item.code,
                uraian: item.description.substring(0, 80).toUpperCase(),
                merk: 'TANPA MEREK',
                tipe: 'TANPA TIPE',
                spesifikasi: '-',
                negara_asal: this.w.entitas?.supplier_negara || '',
                jumlah: 1,
                satuan: item.satuan || 'PCE',
                satuan_cipl: '',
                jumlah_kemasan: 1,
                kemasan: 'CT',
                netto: 100,
                bruto: 110,
                fob: 1000,
                tarif_bm: parseFloat(item.duty_bm || 0),
                tarif_ppn: parseFloat(item.duty_ppn || 11),
                tarif_pph: parseFloat(item.duty_pph || 2.5),
                kode_fasilitas_bm: '1',
                kode_fasilitas_ppn: '1',
                kode_fasilitas_pph: '1',
                pernyataan_lartas: item.has_lartas ? 'LARTAS' : 'NON',
                hs_info: item.description
            };
            this.editingBarangIndex = null;
            this.barangModalOpen = true;
        },

        // Stage 8: Pungutan
        recalculatePungutan(notify = false) {
            const makeBucket = () => ({ dibayar: 0, ditanggung_pemerintah: 0, ditunda: 0, tidak_dipungut: 0, dibebaskan: 0, sudah_dilunasi: 0 });
            const matrix = { PPH: makeBucket(), PPN: makeBucket(), BM: makeBucket(), TOTAL: makeBucket() };
            const fasMap = { '1': 'dibayar', '2': 'ditanggung_pemerintah', '4': 'ditunda', '5': 'tidak_dipungut', '6': 'dibebaskan', '7': 'sudah_dilunasi' };
            const kurs = parseFloat(this.w.transaksi.ndbm_kurs || 0);
            const totalItemFob = this.w.barang.reduce((a, b) => a + parseFloat(b.fob || 0), 0);
            const totalCifValuta = this.computedCifValuta();
            const ratio = totalItemFob > 0 ? (totalCifValuta / totalItemFob) : 1;

            this.w.barang.forEach(item => {
                const cifIdr = Math.round(Number(item.fob ?? 0) * ratio * kurs);
                const bmRate = Number(item.tarif_bm ?? 0);
                const ppnRate = Number(item.tarif_ppn ?? 11);
                const pphRate = Number(item.tarif_pph ?? 2.5);
                const bmAmt = Math.round((bmRate / 100) * cifIdr);
                const ppnAmt = Math.round((ppnRate / 100) * (cifIdr + bmAmt));
                const pphAmt = Math.round((pphRate / 100) * (cifIdr + bmAmt));

                const bBm = fasMap[item.kode_fasilitas_bm || '1'] || 'dibayar';
                const bPpn = fasMap[item.kode_fasilitas_ppn || '1'] || 'dibayar';
                const bPph = fasMap[item.kode_fasilitas_pph || '1'] || 'dibayar';

                matrix.BM[bBm] += bmAmt;
                matrix.PPN[bPpn] += ppnAmt;
                matrix.PPH[bPph] += pphAmt;
                matrix.TOTAL[bBm] += bmAmt;
                matrix.TOTAL[bPpn] += ppnAmt;
                matrix.TOTAL[bPph] += pphAmt;
            });

            this.pungutan = matrix;
            if (notify) this.showToast('Pungutan BM, PPN, dan PPh berhasil digenerate ulang.');
        },

        totalPungutanFasilitas() {
            const t = this.pungutan?.TOTAL || {};
            return Number(t.ditanggung_pemerintah || 0) + Number(t.ditunda || 0) + Number(t.tidak_dipungut || 0) + Number(t.dibebaskan || 0) + Number(t.sudah_dilunasi || 0);
        },

        // Stage 9: Pernyataan & Audit Kepatuhan Server
        syncPernyataan() {
            if (!this.w.pernyataan.nama_ttd) this.w.pernyataan.nama_ttd = 'JOHANA MEGAWATI';
            this.w.pernyataan.tanggal_ttd = new Date().toISOString().slice(0, 10);
            if (!this.w.pernyataan.kota_ttd) this.w.pernyataan.kota_ttd = 'JAKARTA';
            if (!this.w.pernyataan.jabatan_ttd) this.w.pernyataan.jabatan_ttd = 'KUASA PENGUSAHA / PPJK';
            this.showToast('Informasi penandatanganan disinkronkan.');
        },

        async runComplianceCheck() {
            this.complianceChecking = true;
            try {
                const res = await fetch('{{ route("bc20.compliance-check", $bc20->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ wizard_payload: this.w })
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menjalankan audit kepatuhan.');
                if (data.compliance) this.compliance = data.compliance;
                if (data.pungutan) this.pungutan = data.pungutan;
                this.showToast('Audit CEISA selesai - Kesiapan: ' + (this.compliance.score ?? 0) + '%');
            } catch (err) {
                this.showToast(err.message || 'Gagal menjalankan audit.', 'error');
            } finally {
                this.complianceChecking = false;
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        // Saving
        async saveDraftAjax() {
            if (this.isReadOnly) {
                this.showToast('Dokumen dalam Mode Inspeksi (Read-Only). Perubahan tidak dapat disimpan ke CEISA.', 'warning');
                return;
            }
            this.saving = true;
            try {
                const res = await fetch('{{ route("bc20.update", $bc20->id) }}', {
                    method: 'PUT',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ wizard_payload: this.w })
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal menyimpan draft.');
                if (data.pungutan) this.pungutan = data.pungutan;
                if (data.compliance) this.compliance = data.compliance;
                this.showToast('Draft 9 tahap tersimpan (Kesiapan ' + (this.compliance?.score ?? 100) + '%).');
            } catch (err) {
                this.showToast(err.message || 'Gagal menyimpan draft.', 'error');
            } finally {
                this.saving = false;
            }
        },

        prepareFormSubmit(event) {
            if (this.isReadOnly) {
                event.preventDefault();
                window.location.href = '{{ route("bc20.show", $bc20->id) }}';
                return;
            }
            this.$refs.wizardPayloadInput.value = JSON.stringify(this.w);
        },

        showToast(msg, type = 'success') {
            this.saveToast = { type, message: msg };
            if (window.SwalToast) {
                window.SwalToast.fire({
                    icon: type === 'error' ? 'error' : (type === 'warning' ? 'warning' : 'success'),
                    title: msg
                });
            }
            setTimeout(() => {
                if (this.saveToast.message === msg) this.saveToast.message = '';
            }, 3500);
        },

        formatInt(num) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num || 0);
        },

        formatDecimal(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 2 }).format(num || 0);
        },

        formatQty(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 }).format(num || 0);
        }
    };
};

// Daftarkan komponen ke Alpine.js baik sebelum maupun sesudah event alpine:init
document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc20WizardManager', window.bc20WizardManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('bc20WizardManager', window.bc20WizardManager);
}
</script>

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-36 lg:pb-28" x-data="bc20WizardManager()">
    <!-- Top Compact Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-[#1C1C1E] rounded-2xl px-5 py-3.5 border border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('bc20.show', $bc20->id) }}" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 transition-colors" title="Kembali ke Ringkasan BC 2.0">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20">BC 2.0 (PIB IMPOR)</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $bc20->status_badge_class }}">{{ $bc20->status }}</span>
                    @if($shipment)
                        <a href="{{ route('core.document.show', $shipment->id) }}" class="text-[11px] font-mono font-bold text-[#0284c7] hover:underline">
                            {{ $shipment->project_no }}
                        </a>
                    @endif
                </div>
                <h1 class="text-base sm:text-lg font-bold font-mono text-slate-900 dark:text-white tracking-tight mt-0.5">
                    {{ $bc20->nomor_aju }}
                </h1>
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-1.5">
            <!-- Toast / Save Status -->
            <template x-if="saveToast.message">
                <div :class="saveToast.type === 'error' ? 'bg-rose-50 dark:bg-rose-950/40 text-rose-700 dark:text-rose-300 border-rose-200 dark:border-rose-800' : (saveToast.type === 'warning' ? 'bg-amber-50 dark:bg-amber-950/40 text-amber-700 dark:text-amber-300 border-amber-200 dark:border-amber-800' : 'bg-emerald-50 dark:bg-emerald-950/40 text-emerald-700 dark:text-emerald-300 border-emerald-200 dark:border-emerald-800')"
                     class="px-2.5 py-1.5 rounded-xl border text-xs font-semibold flex items-center gap-1.5">
                    <span x-text="saveToast.message"></span>
                </div>
            </template>

            <!-- Readiness Audit Pill -->
            <button type="button" @click="goToStep(9); runComplianceCheck()"
                    :class="(compliance?.errors?.length || 0) === 0 ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300'"
                    class="px-2.5 h-9 rounded-xl border text-[11px] font-bold font-mono tabular-nums inline-flex items-center gap-1.5 cursor-pointer hover:opacity-90 transition-opacity"
                    title="Lihat &amp; jalankan Audit Kepatuhan CEISA 4.0 di Tahap 9">
                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                <span x-text="(compliance?.score ?? 100) + '% Siap'"></span>
            </button>

            <!-- Share ke Client (Portal Pelacakan Klien) -->
            @include('core.components.portal_share_button', ['shipment' => $shipment, 'size' => 'md'])

            <!-- Toggle Preview PDF PIB (Edit Langsung Formulir) -->
            <button type="button" @click="toggleEditorMode()"
                    :class="editorMode === 'pdf' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-slate-200 dark:border-white/15 hover:bg-slate-50 dark:hover:bg-white/10'"
                    class="h-9 px-3 rounded-xl border text-[11px] font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    title="Lihat &amp; Edit langsung di tampilan formulir PDF BC 2.0 (PIB)">
                <i data-lucide="file-pen-line" class="w-3.5 h-3.5"></i>
                <span x-text="editorMode === 'pdf' ? 'Mode Wizard' : 'Preview PDF PIB'"></span>
            </button>

            <!-- Simpan Draft (Primary CTA saat editable) -->
            <button type="button" @click="saveDraftAjax()" :disabled="saving || isReadOnly"
                    x-show="!isReadOnly"
                    class="h-9 px-3 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white text-[11px] font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-50"
                    title="Simpan Draft"
                    aria-label="Simpan Draft">
                <template x-if="!saving">
                    <i data-lucide="save" class="w-3.5 h-3.5"></i>
                </template>
                <template x-if="saving">
                    <i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i>
                </template>
                <span x-text="saving ? 'Menyimpan...' : 'Simpan Draft'"></span>
            </button>

            <!-- Menu Utilitas Sekunder -->
            <x-action-menu label="Lainnya" size="md" align="right" :width="240" title="Menu Utilitas Editor">
                <a href="{{ route('core.tracking.index', ['mode' => 'tracking_dok', 'search' => $shipment?->project_no ?? $bc20->nomor_aju]) }}"
                   target="_blank" rel="noopener noreferrer"
                   role="menuitem"
                   class="action-menu-item">
                    <i data-lucide="compass" class="w-3.5 h-3.5 text-[#0284c7] shrink-0" aria-hidden="true"></i>
                    <span>Tracking 11 Pos Operasional</span>
                </a>
                <button type="button" @click="togglePreview()" role="menuitem"
                        class="action-menu-item !justify-between">
                    <span class="inline-flex items-center gap-2">
                        <i data-lucide="panel-left" class="w-3.5 h-3.5 text-slate-500 shrink-0" aria-hidden="true"></i>
                        <span x-text="showPreview ? 'Tutup Panel Preview Berkas' : 'Buka Panel Preview Berkas'"></span>
                    </span>
                    <span class="font-mono text-[11px] text-slate-400 tabular-nums" x-text="previewFiles.length"></span>
                </button>
                <template x-if="!isReadOnly">
                    <div>
                        <div class="action-menu-divider"></div>
                        <button type="button" @click="toggleAiExtraction()" role="menuitem"
                                class="action-menu-item !justify-between">
                            <span class="inline-flex items-center gap-2">
                                <i data-lucide="scan-eye" class="w-3.5 h-3.5 text-purple-600 dark:text-purple-400 shrink-0" aria-hidden="true"></i>
                                <span x-text="useAiExtraction ? 'AI Vision: ON' : 'AI Vision: OFF'"></span>
                            </span>
                        </button>
                        <button type="button" @click="resyncFromDocuments()" :disabled="resyncing" role="menuitem"
                                class="action-menu-item !text-indigo-700 dark:!text-indigo-300 disabled:opacity-50">
                            <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                            <span x-text="resyncing ? 'Menyinkronkan...' : 'Sinkron Ulang dari Berkas'"></span>
                        </button>
                    </div>
                </template>
            </x-action-menu>
        </div>
    </div>

    <!-- Skema Alur Waterfall Pabean & Tracking Dokumen Terpadu (Sinergi Create-Edit-Detail) -->
    @include('bc20.components.waterfall_stepper', [
        'activeStage' => 4,
        'bc20' => $bc20,
        'shipment' => $shipment,
    ])

    <!-- Mode Notice Banners -->
    @if($isReadOnly)
        <div class="p-4 rounded-2xl bg-amber-50/90 dark:bg-amber-950/40 border border-amber-300/80 dark:border-amber-800/60 text-amber-950 dark:text-amber-200 text-xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="lock" class="w-5 h-5 text-amber-600 shrink-0"></i>
                <div>
                    <strong class="font-bold text-sm">Mode Inspeksi &amp; Arsip Dokumen Pabean (Read-Only)</strong>
                    <p class="text-[11px] text-amber-800 dark:text-amber-300 mt-0.5">Dokumen telah berstatus Billing / Respon Resmi di CEISA DJBC (Kode Billing: <span class="font-mono font-bold">{{ $bc20->kode_billing ?? '-' }}</span>). Seluruh 9 tahapan pabean dan berkas dokumen dapat ditinjau secara transparan. Pengubahan data pabean dinonaktifkan, namun Anda tetap dapat mengunggah berkas fisik pelengkap.</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-amber-200/80 dark:bg-amber-900/60 font-bold font-mono text-[11px] shrink-0">Terkunci Fiskal</span>
        </div>
    @elseif($isBillingLocked && $isFromCeisaPull)
        <div class="p-4 rounded-2xl bg-sky-50/90 dark:bg-sky-950/40 border border-sky-300/80 dark:border-sky-800/60 text-sky-950 dark:text-sky-200 text-xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="info" class="w-5 h-5 text-[#0284c7] shrink-0"></i>
                <div>
                    <strong class="font-bold text-sm">Data Hasil Tarikan CEISA 4.0 - Mode Penyesuaian Operasional &amp; DO</strong>
                    <p class="text-[11px] text-sky-800 dark:text-sky-300 mt-0.5">Dokumen ini ditarik langsung dari CEISA DJBC. Anda dapat melengkapi rincian kontainer, kemasan, dokumen pelengkap, dan mengunggah berkas fisik untuk kebutuhan internal &amp; pengurusan Delivery Order (DO) di GENIE. Pengiriman ulang ke CEISA dinonaktifkan karena respon resmi telah terbit.</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-sky-200/80 dark:bg-sky-900/60 font-bold font-mono text-[11px] shrink-0">Data Tarikan CEISA</span>
        </div>
    @elseif(!$isDraft)
        <div class="p-3.5 rounded-2xl bg-amber-50/90 dark:bg-amber-950/40 border border-amber-300/80 dark:border-amber-800/60 text-amber-950 dark:text-amber-200 text-xs flex items-center gap-3">
            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 shrink-0"></i>
            <span><strong>Mode Revisi Pasca-Kirim CEISA:</strong> Perubahan akan tercatat di Audit Trail dan mereset validasi skema untuk pengecekan ulang.</span>
        </div>
    @endif

    {{-- Tarik Data Paralel CEISA 4.0 via Nomor Aju (Di Luar Form Utama Wizard) --}}
    @include('bc20.components.ceisa_parallel_pull_control', [
        'doc' => $bc20,
        'shipment' => $shipment ?? null,
        'docLabel' => 'BC 2.0 (PIB)',
        'pullRoute' => route('bc20.pull-ceisa', $bc20->id),
    ])

    <!-- Main Split-Screen Workspace -->
    <form action="{{ route('bc20.update', $bc20->id) }}" method="POST" id="bc20WizardForm" @submit="prepareFormSubmit($event)">
        @csrf
        @method('PUT')
        <input type="hidden" name="wizard_payload" x-ref="wizardPayloadInput">

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- LEFT PANE: LIVE DOCUMENT PREVIEW (PDF / IMAGE) -->
            <div x-show="showPreview" x-cloak class="lg:col-span-5 min-w-0 lg:sticky lg:top-4">
                <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl border border-black/[0.08] dark:border-white/[0.1] overflow-hidden flex flex-col h-[720px]">
                    <!-- Preview Header Bar -->
                    <div class="px-4 py-2.5 bg-slate-50 dark:bg-white/[0.03] border-b border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
                        <div class="flex items-center gap-2 min-w-0">
                            <i data-lucide="file-text" class="w-4 h-4 text-rose-500 shrink-0"></i>
                            <span class="font-mono font-bold text-xs text-slate-800 dark:text-white truncate"
                                  x-text="activePreviewFile ? activePreviewFile.nama_file : 'Belum ada berkas terunggah'"></span>
                        </div>
                        <template x-if="activePreviewFile">
                            <div class="flex items-center gap-1 shrink-0">
                                <template x-if="!activePreviewFile.is_image && activePreviewFile.is_previewable">
                                    <button type="button" @click="togglePdfMode()"
                                            :title="pdfMode === 'canvas' ? 'Beralih ke Viewer Browser (Embed)' : 'Beralih ke Viewer Canvas (PDF.js)'"
                                            class="px-2 py-1 rounded-lg border text-[11px] font-semibold flex items-center gap-1 cursor-pointer"
                                            :class="pdfMode === 'canvas' ? 'bg-[#0284c7]/10 text-[#0284c7] border-[#0284c7]/30' : 'bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300 border-slate-200 dark:border-white/15'">
                                        <i data-lucide="layers" class="w-3 h-3"></i>
                                        <span x-text="pdfMode === 'canvas' ? 'Canvas' : 'Embed'"></span>
                                    </button>
                                </template>
                                <a :href="activePreviewFile.download_url" target="_blank" title="Unduh berkas"
                                   class="p-1.5 rounded-lg hover:bg-slate-200/70 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300" rel="noopener noreferrer">
                                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                </a>
                                <a :href="activePreviewFile.preview_url" target="_blank" title="Buka di tab baru"
                                   class="p-1.5 rounded-lg hover:bg-slate-200/70 dark:hover:bg-white/10 text-slate-600 dark:text-slate-300" rel="noopener noreferrer">
                                    <i data-lucide="external-link" class="w-3.5 h-3.5"></i>
                                </a>
                            </div>
                        </template>
                    </div>

                    <!-- Preview Navigation & Zoom Controls -->
                    <div class="px-3 py-2 bg-white dark:bg-[#1C1C1E] border-b border-black/[0.06] dark:border-white/[0.06] flex items-center justify-between gap-1.5 text-xs flex-wrap">
                        <!-- Doc Pager -->
                        <div class="flex items-center gap-1">
                            <button type="button" @click="prevPreviewDoc()" :disabled="previewFiles.length <= 1"
                                    aria-label="Dokumen Preview Sebelumnya"
                                    class="p-1 rounded-lg border border-slate-200 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10 disabled:opacity-40 cursor-pointer">
                                <i data-lucide="chevron-left" class="w-3.5 h-3.5"></i>
                            </button>
                            <span class="font-mono font-semibold text-slate-700 dark:text-slate-200 px-1 text-[11px] tabular-nums"
                                  x-text="previewFiles.length > 0 ? ((activePreviewIndex + 1) + '/' + previewFiles.length) : '0/0'"></span>
                            <button type="button" @click="nextPreviewDoc()" :disabled="previewFiles.length <= 1"
                                    aria-label="Dokumen Preview Berikutnya"
                                    class="p-1 rounded-lg border border-slate-200 dark:border-white/15 hover:bg-slate-100 dark:hover:bg-white/10 disabled:opacity-40 cursor-pointer">
                                <i data-lucide="chevron-right" class="w-3.5 h-3.5"></i>
                            </button>
                        </div>

                        <!-- Doc Selector Dropdown -->
                        <div class="flex items-center gap-1 flex-1 min-w-[120px] max-w-[200px]">
                            <select x-show="previewFiles.length > 0" @change="setPreviewIndex(parseInt($event.target.value, 10))" :value="activePreviewIndex"
                                    aria-label="Pilih Berkas Preview"
                                    class="w-full px-2 py-1 rounded-lg border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] text-[11px] font-medium truncate">
                                <template x-for="(pf, pIdx) in previewFiles" :key="pf.id">
                                    <option :value="pIdx" x-text="(pIdx + 1) + '. ' + pf.nama_file"></option>
                                </template>
                            </select>
                        </div>

                        <!-- Image Zoom Controls -->
                        <template x-if="activePreviewFile && activePreviewFile.is_image">
                            <div class="flex items-center gap-1">
                                <button type="button" @click="previewZoom = Math.max(50, previewZoom - 15)" aria-label="Perkecil Gambar" class="px-1.5 py-0.5 rounded border border-slate-200 dark:border-white/15 text-[11px] cursor-pointer hover:bg-slate-100 dark:hover:bg-white/10">-</button>
                                <span class="font-mono text-[11px] w-9 text-center tabular-nums" x-text="previewZoom + '%'"></span>
                                <button type="button" @click="previewZoom = Math.min(200, previewZoom + 15)" aria-label="Perbesar Gambar" class="px-1.5 py-0.5 rounded border border-slate-200 dark:border-white/15 text-[11px] cursor-pointer hover:bg-slate-100 dark:hover:bg-white/10">+</button>
                            </div>
                        </template>

                        <!-- PDF Multi-Page & Zoom Controls (Canvas Mode) -->
                        <template x-if="activePreviewFile && !activePreviewFile.is_image && activePreviewFile.is_previewable && pdfMode === 'canvas'">
                            <div class="flex items-center gap-1">
                                <!-- PDF Page Nav -->
                                <button type="button" @click="prevPdfPage()" :disabled="pdfPageNum <= 1 || pdfLoading"
                                        aria-label="Halaman PDF Sebelumnya"
                                        class="p-0.5 px-1 rounded border border-slate-200 dark:border-white/15 text-[11px] hover:bg-slate-100 dark:hover:bg-white/10 disabled:opacity-40 cursor-pointer">
                                    &lsaquo;
                                </button>
                                <span class="font-mono text-[11px] text-slate-700 dark:text-slate-200 px-0.5 whitespace-nowrap tabular-nums"
                                      x-text="'Hal ' + pdfPageNum + '/' + (pdfTotalPages || 1)"></span>
                                <button type="button" @click="nextPdfPage()" :disabled="pdfPageNum >= pdfTotalPages || pdfLoading"
                                        aria-label="Halaman PDF Berikutnya"
                                        class="p-0.5 px-1 rounded border border-slate-200 dark:border-white/15 text-[11px] hover:bg-slate-100 dark:hover:bg-white/10 disabled:opacity-40 cursor-pointer">
                                    &rsaquo;
                                </button>

                                <!-- PDF Zoom -->
                                <button type="button" @click="zoomPdf(-0.2)" :disabled="pdfLoading" aria-label="Perkecil PDF"
                                        class="p-0.5 px-1.5 rounded border border-slate-200 dark:border-white/15 text-[11px] hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">-</button>
                                <span class="font-mono text-[11px] w-9 text-center tabular-nums" x-text="Math.round(pdfScale * 100) + '%'"></span>
                                <button type="button" @click="zoomPdf(0.2)" :disabled="pdfLoading" aria-label="Perbesar PDF"
                                        class="p-0.5 px-1.5 rounded border border-slate-200 dark:border-white/15 text-[11px] hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">+</button>
                                <button type="button" @click="rotatePdf()" :disabled="pdfLoading" title="Putar 90 derajat" aria-label="Putar PDF 90 Derajat"
                                        class="p-1 rounded border border-slate-200 dark:border-white/15 text-[11px] hover:bg-slate-100 dark:hover:bg-white/10 cursor-pointer">
                                    <i data-lucide="rotate-cw" class="w-3 h-3"></i>
                                </button>
                                <button type="button" @click="togglePdfHighlight()"
                                        :title="pdfHighlightEnabled ? 'Matikan sorotan stabilo kuning' : 'Aktifkan sorotan stabilo kuning'"
                                        :class="pdfHighlightEnabled ? 'bg-yellow-200/90 text-yellow-950 border-yellow-400 dark:bg-yellow-400/25 dark:text-yellow-200 dark:border-yellow-500/50' : 'bg-slate-50 text-slate-500 border-slate-200 dark:bg-white/5 dark:text-slate-400 dark:border-white/15'"
                                        class="px-1.5 py-0.5 rounded border text-[11px] font-bold inline-flex items-center gap-1 cursor-pointer transition-colors">
                                    <span class="w-2 h-2 rounded-full" :class="pdfHighlightEnabled ? 'bg-yellow-500' : 'bg-slate-400'"></span>
                                    <span x-text="'Stabilo' + (pdfHighlightEnabled && pdfHighlightCount > 0 ? ' (' + pdfHighlightCount + ')' : '')"></span>
                                </button>
                            </div>
                        </template>
                    </div>

                    <!-- Highlight Status Strip (Canvas Mode) -->
                    <template x-if="activePreviewFile && !activePreviewFile.is_image && activePreviewFile.is_previewable && pdfMode === 'canvas'">
                        <div class="px-3 py-1.5 bg-yellow-50/80 dark:bg-yellow-950/20 border-b border-yellow-200/70 dark:border-yellow-700/30 flex items-center justify-between gap-2 text-[11px]">
                            <div class="flex items-center gap-1.5 min-w-0 text-yellow-900 dark:text-yellow-200 truncate">
                                <span class="w-2 h-2 rounded-xs bg-yellow-400 border border-yellow-600/50 shrink-0"></span>
                                <template x-if="!pdfHasTextLayer">
                                    <span class="truncate">PDF scan gambar (tanpa layer teks) - preview canvas aktif.</span>
                                </template>
                                <template x-if="pdfHasTextLayer && pdfHighlightEnabled && pdfHighlightCount > 0">
                                    <span class="truncate font-medium" x-text="'Sorotan Tab #' + activeStep + ': ' + pdfHighlightLabels.slice(0, 5).join(', ') + (pdfHighlightLabels.length > 5 ? ' +' + (pdfHighlightLabels.length - 5) + ' lagi' : '')"></span>
                                </template>
                                <template x-if="pdfHasTextLayer && pdfHighlightEnabled && pdfHighlightCount === 0">
                                    <span class="truncate text-slate-500 dark:text-slate-400">Belum ada nilai tab ini yang cocok di halaman aktif.</span>
                                </template>
                                <template x-if="pdfHasTextLayer && !pdfHighlightEnabled">
                                    <span class="truncate text-slate-500 dark:text-slate-400">Sorotan stabilo dinonaktifkan sementara.</span>
                                </template>
                            </div>
                            <span class="font-mono font-semibold text-yellow-800 dark:text-yellow-300 shrink-0"
                                  x-text="(steps.find(s => s.id === activeStep)?.label || '')"></span>
                        </div>
                    </template>

                    <!-- Preview Canvas Area -->
                    <div class="flex-1 bg-slate-100 dark:bg-[#111113] overflow-auto relative flex flex-col items-center justify-start min-h-[580px]">
                        <template x-if="!activePreviewFile">
                            <div class="text-center p-6 space-y-3 my-auto">
                                <div class="w-12 h-12 rounded-2xl bg-slate-200/70 dark:bg-white/10 text-slate-400 mx-auto flex items-center justify-center">
                                    <i data-lucide="file-search" class="w-6 h-6"></i>
                                </div>
                                <div class="text-xs font-semibold text-slate-600 dark:text-slate-300">Belum ada file PDF / Gambar yang diunggah</div>
                                <p class="text-[11px] text-slate-400 max-w-xs mx-auto">Unggah Invoice, Packing List, B/L, atau e-COO pada tab Dokumen untuk langsung melihat preview di sini.</p>
                            </div>
                        </template>

                        <!-- Image Viewer -->
                        <template x-if="activePreviewFile && activePreviewFile.is_image">
                            <div class="w-full h-full overflow-auto p-3 flex items-start justify-center">
                                <img :src="activePreviewFile.preview_url" :alt="activePreviewFile.nama_file"
                                     :style="'width: ' + previewZoom + '%; max-width: none;'"
                                     class="rounded-lg shadow-md transition-colors">
                            </div>
                        </template>

                        <!-- PDF Viewer: Canvas Mode (PDF.js) -->
                        <template x-if="activePreviewFile && !activePreviewFile.is_image && activePreviewFile.is_previewable && pdfMode === 'canvas'">
                            <div class="w-full h-full flex flex-col overflow-hidden relative">
                                <!-- Loading overlay -->
                                <div x-show="pdfLoading" class="absolute inset-0 bg-white/85 dark:bg-[#1C1C1E]/85 flex flex-col items-center justify-center gap-2.5 z-20">
                                    <div class="w-6 h-6 border-2 border-[#0284c7] border-t-transparent rounded-full animate-spin"></div>
                                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Memuat halaman PDF...</span>
                                </div>

                                <!-- Error Alert if canvas failed -->
                                <div x-show="pdfError" class="p-3 bg-amber-50 dark:bg-amber-950/40 border-b border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs flex items-center justify-between gap-2">
                                    <span x-text="pdfError"></span>
                                    <button type="button" @click="pdfMode = 'native'" class="font-bold underline cursor-pointer">Beralih ke Embed</button>
                                </div>

                                <!-- Scrollable Canvas Container -->
                                <div class="flex-1 overflow-auto p-3 flex flex-col items-center justify-start bg-slate-200/50 dark:bg-black/40">
                                    <div class="relative inline-block rounded-lg bg-white dark:bg-[#1C1C1E] my-auto shrink-0 border border-black/10 dark:border-white/10">
                                        <canvas id="pdfCanvasViewer" class="block rounded-lg"></canvas>
                                        <div id="pdfHighlightLayer" class="pointer-events-none absolute inset-0 overflow-hidden rounded-lg"></div>
                                    </div>
                                </div>
                            </div>
                        </template>

                        <!-- PDF Viewer: Native Browser Embed Mode (Object / Iframe Fallback) -->
                        <template x-if="activePreviewFile && !activePreviewFile.is_image && activePreviewFile.is_previewable && pdfMode === 'native'">
                            <div class="w-full h-full flex flex-col">
                                <object :data="activePreviewFile.preview_url + '#toolbar=1'" type="application/pdf" class="w-full flex-1 border-0 bg-white dark:bg-[#1C1C1E]">
                                    <iframe :src="activePreviewFile.preview_url" class="w-full h-full border-0 bg-white dark:bg-[#1C1C1E]">
                                        <div class="p-6 text-center space-y-2">
                                            <p class="text-xs text-slate-600">Browser Anda tidak mendukung preview langsung.</p>
                                            <a :href="activePreviewFile.download_url" class="btn-apple-filled text-xs px-3 py-1.5 inline-flex items-center gap-1">
                                                <span>Unduh Berkas</span>
                                            </a>
                                        </div>
                                    </iframe>
                                </object>
                                <div class="px-3 py-1.5 bg-slate-50 dark:bg-white/[0.04] border-t border-black/[0.06] flex items-center justify-between text-[11px] text-slate-500">
                                    <span>Viewer Browser Embed</span>
                                    <button type="button" @click="togglePdfMode()" class="text-[#0284c7] hover:underline font-semibold cursor-pointer">
                                        Beralih ke Canvas PDF.js
                                    </button>
                                </div>
                            </div>
                        </template>

                        <!-- Unsupported File Format -->
                        <template x-if="activePreviewFile && !activePreviewFile.is_previewable">
                            <div class="text-center p-6 space-y-3 my-auto">
                                <p class="text-xs font-semibold text-slate-700 dark:text-slate-200" x-text="'Format ' + activePreviewFile.ext + ' tidak didukung untuk preview langsung.'"></p>
                                <a :href="activePreviewFile.download_url" class="btn-apple-filled text-xs px-4 py-2 inline-flex items-center gap-1.5">
                                    <i data-lucide="download" class="w-3.5 h-3.5"></i>
                                    <span>Unduh Berkas</span>
                                </a>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- RIGHT PANE: 9-STAGE PIB WIZARD / EDITABLE PDF PREVIEW -->
            <div :class="showPreview ? 'lg:col-span-7 min-w-0' : 'lg:col-span-12 min-w-0'" class="space-y-4">
                <div x-show="editorMode === 'pdf'" x-cloak>
                    @include('bc20.wizard._pdf_editable_preview')
                </div>

                <div x-show="editorMode === 'wizard'" class="space-y-4">
                    <!-- 9-Stage Horizontal Stepper -->
                    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-2 border border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
                        <div class="overflow-x-auto flex-1 min-w-0">
                            <div class="flex items-center gap-1 min-w-max">
                                <template x-for="st in steps" :key="st.id">
                                    <button type="button" @click="goToStep(st.id)"
                                            :class="activeStep === st.id
                                                ? 'bg-[#0284c7]/10 border-[#0284c7]/40 text-[#0284c7] font-bold'
                                                : 'border-transparent text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.04] font-medium'"
                                            class="px-3 py-2 rounded-xl border text-xs flex items-center gap-2 transition-colors whitespace-nowrap cursor-pointer">
                                        <span :class="activeStep === st.id
                                                ? 'bg-[#0284c7] text-white border-[#0284c7]'
                                                : (isStepComplete(st.id) ? 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-500 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-white/10 border-slate-300 dark:border-white/20 text-slate-500 dark:text-slate-400')"
                                              class="w-5 h-5 rounded-full border text-[11px] font-bold flex items-center justify-center shrink-0">
                                            <span x-show="isStepComplete(st.id) && activeStep !== st.id">&check;</span>
                                            <span x-show="!isStepComplete(st.id) || activeStep === st.id" x-text="st.id"></span>
                                        </span>
                                        <span x-text="st.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <template x-if="!isReadOnly && stepScopeMap[activeStep]">
                            <button type="button"
                                    @click="resyncFromDocuments(stepScopeMap[activeStep])"
                                    :disabled="resyncing"
                                    title="Sinkronkan ulang hanya tab aktif ini dari berkas tersimpan tanpa mengubah tab lain"
                                    class="shrink-0 px-3 py-2 rounded-xl border border-indigo-200 dark:border-indigo-800/70 bg-indigo-50/80 dark:bg-indigo-950/40 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[11px] font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer disabled:opacity-50">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5 shrink-0" :class="resyncing ? 'animate-spin' : ''"></i>
                                <span x-text="resyncing ? 'Menyinkronkan...' : 'Sinkron Tab Ini'"></span>
                            </button>
                        </template>
                    </div>

                    <!-- Stage Contents -->
                    <div x-show="activeStep === 1" x-cloak>@include('bc20.wizard._stage_header')</div>
                    <div x-show="activeStep === 2" x-cloak>@include('bc20.wizard._stage_entitas')</div>
                    <div x-show="activeStep === 3" x-cloak>@include('bc20.wizard._stage_dokumen')</div>
                    <div x-show="activeStep === 4" x-cloak>@include('bc20.wizard._stage_pengangkut')</div>
                    <div x-show="activeStep === 5" x-cloak>@include('bc20.wizard._stage_kemasan')</div>
                    <div x-show="activeStep === 6" x-cloak>@include('bc20.wizard._stage_transaksi')</div>
                    <div x-show="activeStep === 7" x-cloak>@include('bc20.wizard._stage_barang')</div>
                    <div x-show="activeStep === 8" x-cloak>@include('bc20.wizard._stage_pungutan')</div>
                    <div x-show="activeStep === 9" x-cloak>@include('bc20.wizard._stage_pernyataan')</div>
                </div>
            </div>
        </div>

        <!-- Sticky Bottom Wizard Navigation Bar -->
        <div class="app-fixed-bar fixed bottom-0 inset-x-0 z-30 bg-white dark:bg-[#1C1C1E] border-t border-black/[0.08] dark:border-white/[0.1] py-3 transition-[padding] duration-250 ease-out">
            <div class="w-full px-4 sm:px-6 lg:px-8 flex flex-wrap items-center justify-between gap-3 text-xs">
                <!-- Left: Stage Status & Quick Info -->
                <div class="flex items-center gap-3">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-bold font-mono text-[11px]"
                              x-text="'Tahap ' + activeStep + ' / 9'"></span>
                        <span class="font-bold text-slate-800 dark:text-white" x-text="steps.find(s => s.id === activeStep)?.label"></span>
                    </div>

                    <!-- Jump Dots (Desktop) -->
                    <div class="hidden xl:flex items-center gap-1.5 ml-2">
                        <template x-for="st in steps" :key="st.id">
                            <button type="button" @click="goToStep(st.id)"
                                    :class="st.id === activeStep ? 'w-6 bg-[#0284c7]' : (isStepComplete(st.id) ? 'w-2 bg-emerald-500' : 'w-2 bg-slate-300 dark:bg-white/20')"
                                    :title="'Tahap ' + st.id + ': ' + st.label"
                                    class="h-2 rounded-full transition-colors cursor-pointer"></button>
                        </template>
                    </div>

                    <!-- Inline Save Toast -->
                    <template x-if="saveToast.message">
                        <span :class="saveToast.type === 'error' ? 'text-rose-600 dark:text-rose-400' : 'text-emerald-600 dark:text-emerald-400'"
                              class="text-[11px] font-semibold flex items-center gap-1 ml-2">
                            <i data-lucide="check" class="w-3.5 h-3.5"></i>
                            <span x-text="saveToast.message"></span>
                        </span>
                    </template>
                </div>

                <!-- Right: Action & Navigation Buttons -->
                <div class="flex flex-wrap items-center gap-2">
                    <!-- Toggle Preview PDF -->
                    <button type="button" @click="togglePreview()"
                            :class="showPreview ? 'bg-[#0284c7]/10 text-[#0284c7] border-[#0284c7]/30' : 'border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200'"
                            class="h-9 px-3.5 rounded-xl border text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer">
                        <i data-lucide="panel-left" class="w-3.5 h-3.5 shrink-0"></i>
                        <span x-text="showPreview ? 'Tutup PDF' : 'Buka PDF (' + previewFiles.length + ')'"></span>
                    </button>

                    <!-- Simpan Draft Ajax Langsung di Bottom Bar (Disembunyikan jika Mode Inspeksi) -->
                    <template x-if="!isReadOnly">
                        <button type="button" @click="saveDraftAjax()" :disabled="saving"
                                class="h-9 px-3.5 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] hover:bg-slate-50 dark:hover:bg-white/10 text-slate-700 dark:text-slate-200 text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                            <template x-if="!saving">
                                <i data-lucide="save" class="w-3.5 h-3.5 shrink-0 text-[#0284c7]"></i>
                            </template>
                            <template x-if="saving">
                                <div class="w-3.5 h-3.5 border-2 border-[#0284c7] border-t-transparent rounded-full animate-spin shrink-0"></div>
                            </template>
                            <span x-text="saving ? 'Menyimpan...' : 'Simpan Draft'"></span>
                        </button>
                    </template>

                    <!-- Tombol Sebelumnya -->
                    <button type="button" @click="prevStep()" :disabled="activeStep <= 1"
                            class="h-9 px-4 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs font-semibold text-slate-700 dark:text-slate-200 disabled:opacity-40 inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i data-lucide="chevron-left" class="w-4 h-4 shrink-0"></i>
                        <span>Sebelumnya</span>
                    </button>

                    <!-- Tombol Selanjutnya / Selesai -->
                    <template x-if="activeStep < 9">
                        <button type="button" @click="nextStep()"
                                class="h-9 px-5 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                            <span>Selanjutnya</span>
                            <i data-lucide="chevron-right" class="w-4 h-4 shrink-0"></i>
                        </button>
                    </template>
                    <template x-if="activeStep === 9 && !isReadOnly">
                        <button type="submit"
                                class="h-9 px-5 rounded-xl bg-emerald-600 hover:bg-emerald-700 text-white text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                            <i data-lucide="check-circle" class="w-4 h-4 shrink-0"></i>
                            <span>Simpan &amp; Selesai</span>
                        </button>
                    </template>
                    <template x-if="activeStep === 9 && isReadOnly">
                        <a href="{{ route('bc20.show', $bc20->id) }}"
                           class="h-9 px-5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                            <i data-lucide="arrow-left" class="w-4 h-4 shrink-0"></i>
                            <span>Selesai Meninjau (Kembali)</span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </form>
</div>

@include('core.components.portal_share_modal')

@push('scripts')
<!-- PDF.js worker fallback jika script head belum terpasang -->
<script>
    if (window.pdfjsLib && !window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
        pdfjsLib.GlobalWorkerOptions.workerSrc = "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}";
    }
</script>
@endpush
@endsection

@extends('layouts.app')

@section('title', 'Wizard Edit Dokumen BC 3.0 (PEB) - ' . $bc30->nomor_aju)

@section('content')
@push('styles')
@php
    $docLabels = $refOptions['kode_dokumen'] ?? [];
    $docGroups = $refOptions['kode_dokumen_groups'] ?? \App\Models\CeisaReference::groupedDokumenCatalog();
    $docPlacementMap = $refOptions['kode_dokumen_placement'] ?? [];
    $complianceData = $initialCompliance ?? ['valid' => true, 'score' => 100, 'errors' => [], 'warnings' => []];
    $wizardAiOptions = $aiOptions ?? [
        'configured' => false,
        'default_model' => config('ai.default_model', 'ag/gemini-3.8-flash-high'),
        'models' => [],
    ];
    $jsonFlags = JSON_HEX_TAG | JSON_HEX_APOS | JSON_HEX_AMP | JSON_HEX_QUOT | JSON_INVALID_UTF8_SUBSTITUTE;
    $initialWizardJson = json_encode($wizardState ?? [], $jsonFlags) ?: '{}';
    $initialFilesJson = json_encode($previewFiles ?? [], $jsonFlags) ?: '[]';
    $docLabelsJson = json_encode($docLabels, $jsonFlags) ?: '{}';
    $docGroupsJson = json_encode($docGroups, $jsonFlags) ?: '{}';
    $docPlacementMapJson = json_encode($docPlacementMap, $jsonFlags) ?: '{}';
    $satuanCiplHintsJson = json_encode($refOptions['satuan_cipl_hints'] ?? \App\Models\CeisaReference::satuanCiplHintMap(), $jsonFlags) ?: '{}';
    $initialComplianceJson = json_encode($complianceData, $jsonFlags) ?: '{"valid":true,"score":100,"errors":[],"warnings":[]}';
    $lartasRequirementsJson = json_encode($lartasRequirementsMap ?? [], $jsonFlags) ?: '{}';
    $aiOptionsJson = json_encode($wizardAiOptions, $jsonFlags) ?: '{"configured":false,"default_model":"ag/gemini-3.8-flash-high","models":[]}';
@endphp
<script src="{{ asset('vendor/pdfjs/pdf.min.js') }}"></script>
<script>
    if (window.pdfjsLib) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}";
    }
</script>
<script src="{{ asset('js/wizard-pdf-highlighter.js') }}"></script>
<script>
function bc30WizardManager() {
    const initialWizard = {!! $initialWizardJson !!};
    const initialFiles = {!! $initialFilesJson !!};
    const docLabels = {!! $docLabelsJson !!};
    const docGroups = {!! $docGroupsJson !!};
    const docPlacementMap = {!! $docPlacementMapJson !!};
    const satuanCiplHints = {!! $satuanCiplHintsJson !!};
    const initialCompliance = {!! $initialComplianceJson !!};
    const initialLartasMap = {!! $lartasRequirementsJson !!};
    const aiOptions = {!! $aiOptionsJson !!};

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
            { id: 5, label: 'Kemasan & PKB' },
            { id: 6, label: 'Transaksi & DHE' },
            { id: 7, label: 'Barang' },
            { id: 8, label: 'Pungutan' },
            { id: 9, label: 'Pernyataan' },
        ],
        w: initialWizard,
        lartasRequirementsMap: initialLartasMap,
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
            transaksi: 'Tab 6: Transaksi & DHE',
            barang: 'Tab 7: Barang Ekspor',
        },
        carrierDetecting: false,
        carrierRadar: null,
        aiConfigured: Boolean(aiOptions.configured),
        useAiExtraction: Boolean(aiOptions.configured) && (localStorage.getItem('genie_wizard_use_ai') === '1'),
        aiModel: aiOptions.default_model || 'ag/gemini-3.8-flash-high',
        aiModels: Array.isArray(aiOptions.models) ? aiOptions.models : [],
        kursLoading: false,
        syncingRates: false,
        complianceChecking: false,
        compliance: initialCompliance,
        saveToast: { type: 'success', message: '' },

        // PDF.js Canvas Viewer State
        pdfDoc: null,
        pdfPageNum: 1,
        pdfTotalPages: 0,
        pdfRendering: false,
        pdfPagePending: null,
        pdfScale: 1.15,
        pdfRotate: 0,
        pdfMode: 'canvas',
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
        bundleUploading: false,
        singleDocUploadingIndex: null,
        modalSaving: false,
        docForm: { kodeDokumen: '380', namaDokumen: '', nomorDokumen: '', tanggalDokumen: '', shipmentDocumentId: '', _lartasContext: null, _lartasTargetSeris: [] },
        docQuickPicks: [
            { code: '380', short: 'Invoice' },
            { code: '217', short: 'Packing List' },
            { code: '705', short: 'B/L' },
            { code: '800', short: 'COA' },
            { code: '707', short: 'Manifest' },
            { code: '801', short: 'Spesifikasi' },
            { code: '803', short: 'MSDS' },
            { code: '860', short: 'e-COO / e-SKA' },
            { code: '861', short: 'COO Manual' },
            { code: '854', short: 'V-Legal' },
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
        csvImportModalOpen: false,
        csvImportText: '',

        // BTKI Database Search State
        btkiSearchInput: '',
        btkiSearchOpen: false,
        btkiSearchLoading: false,
        btkiSearchResults: [],

        modalHsOpen: false,
        modalHsResults: [],
        modalHsLoading: false,

        inlineHsIndex: null,
        inlineHsQuery: '',
        inlineHsResults: [],
        inlineHsLoading: false,
        inlineHsStyle: '',

        init() {
            if (!Array.isArray(this.w.kemasan?.rows) || this.w.kemasan.rows.length === 0) {
                this.w.kemasan.rows = [{ seri: 1, jumlah: this.w.kemasan?.jumlah_kemasan || 1, jenis: this.w.kemasan?.kode_kemasan || 'PK', merk: '-' }];
            }
            if (!Array.isArray(this.w.kemasan?.kontainer_rows)) {
                this.w.kemasan.kontainer_rows = [];
            }
            if (!this.w.kesiapan) {
                this.w.kesiapan = { kode_jenis_gudang: '2', pic_pembuat: '', telepon_pembuat: '', lokasi_siap_periksa: '', alamat_kesiapan: '', tanggal_periksa: new Date().toISOString().slice(0, 10) };
            }

            const hashMatch = (window.location.hash || '').match(/^#step-(\d+)$/);
            if (hashMatch) {
                const target = parseInt(hashMatch[1], 10);
                if (target >= 1 && target <= 9) {
                    this.activeStep = target;
                }
            }

            this.syncIntegratedDocPlacementToItems('');
            this.recalculatePungutan();
            if (this.previewFiles && this.previewFiles.length > 0) {
                if (window.GeniePdfHighlight) {
                    const targetIdx = window.GeniePdfHighlight.pickPreviewIndexForStep(this.previewFiles, this.activeStep, this.activePreviewIndex, 'bc30');
                    if (targetIdx !== -1) {
                        this.activePreviewIndex = targetIdx;
                    }
                }
                this.$nextTick(() => this.loadActivePreviewFile());
            }

            this.$watch('activePreviewIndex', () => this.loadActivePreviewFile());
            this.$watch('showPreview', (val) => {
                if (val && !this.getRawPdfDoc() && this.activePreviewFile?.is_pdf) {
                    this.$nextTick(() => this.loadActivePreviewFile());
                }
            });
        },

        get activePreviewFile() {
            return this.previewFiles[this.activePreviewIndex] || null;
        },

        togglePreview() {
            this.showPreview = !this.showPreview;
        },

        toggleEditorMode(mode = null) {
            this.editorMode = mode || (this.editorMode === 'pdf' ? 'wizard' : 'pdf');
            if (this.editorMode === 'pdf') {
                if (!Array.isArray(this.w.barang) || this.w.barang.length === 0) {
                    this.addQuickBarangRow();
                }
                this.recalculatePungutan();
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
                shipmentDocumentId: ''
            });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        addQuickBarangRow() {
            if (!Array.isArray(this.w.barang)) this.w.barang = [];
            this.w.barang.push({
                seri: this.w.barang.length + 1,
                hs_code: '',
                uraian: '',
                merk: '-',
                tipe: '-',
                ukuran: '-',
                jumlah: 1,
                satuan: 'KGM',
                satuan_cipl: '',
                jumlah_kemasan: 1,
                kemasan: 'PK',
                netto: 0,
                fob: 0,
                tarif_bk: 0,
                nilai_dana_sawit: 0,
                daerah_asal: '3171',
                pernyataan_lartas: 'T',
                has_lartas: false,
                barang_dokumen: []
            });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        nextPreviewDoc() {
            if (this.previewFiles.length === 0) return;
            this.activePreviewIndex = (this.activePreviewIndex + 1) % this.previewFiles.length;
        },

        prevPreviewDoc() {
            if (this.previewFiles.length === 0) return;
            this.activePreviewIndex = (this.activePreviewIndex - 1 + this.previewFiles.length) % this.previewFiles.length;
        },

        setPreviewIndex(idx) {
            if (!this.previewFiles || this.previewFiles.length === 0) return;
            const parsed = Number(idx);
            if (!Number.isNaN(parsed) && parsed >= 0 && parsed < this.previewFiles.length) {
                this.activePreviewIndex = parsed;
            }
        },

        togglePdfMode() {
            this.pdfMode = (this.pdfMode === 'canvas') ? 'native' : 'canvas';
            if (this.pdfMode === 'canvas') {
                this.$nextTick(() => {
                    this.loadActivePreviewFile();
                });
            }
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
            this.pdfScale = Math.max(0.5, Math.min(2.5, Math.round((this.pdfScale + delta) * 100) / 100));
            this.queueRenderPage(this.pdfPageNum);
        },

        rotatePdf() {
            this.pdfRotate = (this.pdfRotate + 90) % 360;
            this.queueRenderPage(this.pdfPageNum);
        },

        selectDocForPreview(doc) {
            if (!this.previewFiles || this.previewFiles.length === 0) return;
            if (doc.shipmentDocumentId) {
                const foundIdx = this.previewFiles.findIndex(f => f.id === doc.shipmentDocumentId);
                if (foundIdx !== -1) {
                    this.activePreviewIndex = foundIdx;
                    this.showPreview = true;
                    return;
                }
            }
            this.showPreview = true;
        },

        isDocActiveInPreview(doc) {
            if (!this.activePreviewFile) return false;
            return doc.shipmentDocumentId === this.activePreviewFile.id;
        },

        loadActivePreviewFile() {
            const file = this.activePreviewFile;
            if (!file) return;

            this.pdfError = null;
            this.pdfPageNum = 1;
            this.pdfTotalPages = 0;
            this.pdfRotate = 0;
            this.previewZoom = 100;

            const isPdfFile = Boolean(file.is_pdf || (!file.is_image && file.is_previewable));
            if (isPdfFile && this.pdfMode === 'canvas') {
                this.initPdfJsCanvas(file.preview_url);
            }
        },

        async initPdfJsCanvas(url) {
            const canvas = document.getElementById('bc30PdfCanvas');
            if (!canvas) {
                setTimeout(() => this.initPdfJsCanvas(url), 120);
                return;
            }
            if (typeof window.pdfjsLib === 'undefined') {
                if (pdfWaitAttempts < 25) {
                    pdfWaitAttempts++;
                    setTimeout(() => this.initPdfJsCanvas(url), 120);
                    return;
                }
                this.pdfMode = 'native';
                return;
            }
            pdfWaitAttempts = 0;

            window.pdfjsLib.GlobalWorkerOptions.workerSrc = '{{ asset("vendor/pdfjs/pdf.worker.min.js") }}';
            this.pdfLoading = true;
            this.pdfError = null;
            this.pdfHighlightCount = 0;
            this.pdfHighlightLabels = [];
            this.pdfHasTextLayer = true;
            lastPdfPage = null;
            lastPdfViewport = null;

            if (currentRenderTask) {
                try { currentRenderTask.cancel(); } catch (e) {}
                currentRenderTask = null;
            }

            try {
                const loadingTask = window.pdfjsLib.getDocument({
                    url: url,
                    withCredentials: true,
                });
                rawPdfDoc = await loadingTask.promise;
                window.__currentPdfDoc = rawPdfDoc;
                this.pdfDoc = true;
                this.pdfTotalPages = rawPdfDoc.numPages;
                this.pdfPageNum = 1;
                this.pdfLoading = false;
                this.$nextTick(() => this.renderPdfPage(1));
            } catch (err) {
                if (err?.name === 'RenderingCancelledException') return;
                this.pdfLoading = false;
                this.pdfError = 'Preview Canvas mengalami kendala: ' + (err.message || 'Beralih ke browser embed.');
                this.pdfMode = 'native';
            }
        },

        async renderPdfPage(num) {
            const pdf = this.getRawPdfDoc();
            if (!pdf) return;
            const canvas = document.getElementById('bc30PdfCanvas');
            if (!canvas) {
                setTimeout(() => this.renderPdfPage(num), 100);
                return;
            }

            if (currentRenderTask) {
                try { currentRenderTask.cancel(); } catch (e) {}
                currentRenderTask = null;
            }

            this.pdfRendering = true;
            try {
                const page = await pdf.getPage(num);
                const wrapper = canvas.parentElement;
                const scroller = wrapper ? wrapper.parentElement : null;
                const availWidth = scroller && scroller.clientWidth > 120 ? Math.max(320, scroller.clientWidth - 28) : 560;
                const unscaledViewport = page.getViewport({ scale: 1.0, rotation: this.pdfRotate });
                const baseScale = availWidth / Math.max(1, unscaledViewport.width);
                const finalScale = Math.max(0.4, baseScale * this.pdfScale);

                const viewport = page.getViewport({ scale: finalScale, rotation: this.pdfRotate });
                const dpr = Math.min(window.devicePixelRatio || 1, 2);
                const ctx = canvas.getContext('2d');
                canvas.width = Math.floor(viewport.width * dpr);
                canvas.height = Math.floor(viewport.height * dpr);
                canvas.style.width = viewport.width.toFixed(1) + 'px';
                canvas.style.height = viewport.height.toFixed(1) + 'px';
                currentRenderTask = page.render({
                    canvasContext: ctx,
                    viewport: viewport,
                    transform: dpr !== 1 ? [dpr, 0, 0, dpr, 0, 0] : undefined,
                });
                await currentRenderTask.promise;
                currentRenderTask = null;
                this.pdfRendering = false;
                lastPdfPage = page;
                lastPdfViewport = viewport;
                this.refreshPdfHighlights();
                if (this.pdfPagePending !== null) {
                    const p = this.pdfPagePending;
                    this.pdfPagePending = null;
                    this.renderPdfPage(p);
                }
            } catch (err) {
                if (err?.name === 'RenderingCancelledException') return;
                this.pdfRendering = false;
            }
        },

        async refreshPdfHighlights() {
            const overlayEl = document.getElementById('bc30PdfHighlightLayer');
            if (!overlayEl || !lastPdfPage || !lastPdfViewport || !window.GeniePdfHighlight) {
                return;
            }
            const docSlot = window.GeniePdfHighlight.normalizeDocSlot(this.activePreviewFile);
            const terms = window.GeniePdfHighlight.collectTermsForStep(this.w, this.activeStep, docSlot, 'bc30');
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
                console.warn('BC30 highlight warning:', e);
            }
        },

        togglePdfHighlight() {
            this.pdfHighlightEnabled = !this.pdfHighlightEnabled;
            this.refreshPdfHighlights();
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        goToStep(step) {
            this.setStep(step);
        },

        setStep(step) {
            if (step >= 1 && step <= 9) {
                this.activeStep = step;
                if (step === 8) this.recalculatePungutan();
                if (step === 9) this.runComplianceCheck(false);
                if (this.pdfAutoDocSwitch && window.GeniePdfHighlight && this.previewFiles.length > 0) {
                    const targetIdx = window.GeniePdfHighlight.pickPreviewIndexForStep(this.previewFiles, step, this.activePreviewIndex, 'bc30');
                    if (targetIdx !== -1 && targetIdx !== this.activePreviewIndex) {
                        this.activePreviewIndex = targetIdx;
                    } else if (this.showPreview && this.pdfMode === 'canvas') {
                        this.$nextTick(() => this.refreshPdfHighlights());
                    }
                }
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        nextStep() {
            if (this.activeStep < 9) this.setStep(this.activeStep + 1);
        },

        prevStep() {
            if (this.activeStep > 1) this.setStep(this.activeStep - 1);
        },

        isStepComplete(id) {
            switch (id) {
                case 1: return !!(this.w.header?.kode_kantor && this.w.header?.pelabuhan_muat && this.w.header?.pelabuhan_bongkar);
                case 2: return !!(this.w.entitas?.eksportir_nama && this.w.entitas?.eksportir_npwp && this.w.entitas?.buyer_nama && this.w.entitas?.buyer_negara);
                case 3: return Array.isArray(this.w.dokumen) && this.w.dokumen.some(d => String(d.kodeDokumen) === '380' && d.nomorDokumen);
                case 4: return !!(this.w.pengangkut?.nama_sarana_pengangkut);
                case 5: return this.totalHeaderKemasan() > 0 && Number(this.w.kemasan?.bruto || 0) >= Number(this.w.kemasan?.netto || 0);
                case 6: return Number(this.w.transaksi?.ndbm_kurs) > 0 && Number(this.w.transaksi?.fob) > 0 && !!(this.w.transaksi?.bank_kode);
                case 7: return Array.isArray(this.w.barang) && this.w.barang.length > 0 && this.w.barang.every(b => String(b.hs_code || '').replace(/\D/g, '').length === 8);
                case 8: return true;
                case 9: return !!(this.w.pernyataan?.nama_ttd);
                default: return false;
            }
        },

        // Stage 5 Helpers
        totalHeaderKemasan() {
            return (this.w.kemasan?.rows || []).reduce((acc, r) => acc + (parseInt(r.jumlah, 10) || 0), 0);
        },
        addKemasanRow() {
            this.w.kemasan.rows.push({ seri: this.w.kemasan.rows.length + 1, jumlah: 1, jenis: 'PK', merk: '-' });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        removeKemasanRow(idx) {
            if (this.w.kemasan.rows.length > 1) {
                this.w.kemasan.rows.splice(idx, 1);
                this.w.kemasan.rows.forEach((r, i) => r.seri = i + 1);
            }
        },
        addKontainerRow() {
            this.w.kemasan.kontainer_rows.push({ seri: this.w.kemasan.kontainer_rows.length + 1, nomor: '', ukuran: '40', jenis: '8', tipe: '1' });
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        removeKontainerRow(idx) {
            this.w.kemasan.kontainer_rows.splice(idx, 1);
            this.w.kemasan.kontainer_rows.forEach((c, i) => c.seri = i + 1);
        },
        isValidContainerNumber(num) {
            const clean = String(num || '').trim().toUpperCase();
            return clean === '' || /^[A-Z]{4}[0-9]{7}$/.test(clean);
        },
        countContainersBySize(size) {
            return (this.w.kemasan?.kontainer_rows || []).filter(c => {
                if (!String(c.nomor || '').trim()) return false;
                return size === '20' ? c.ukuran === '20' : c.ukuran !== '20';
            }).length;
        },

        // Stage 6 & 8 Kalkulasi & Kurs
        async fetchActiveKurs(notify = true) {
            this.kursLoading = true;
            try {
                const suffix = notify ? '?refresh=1' : '';
                const res = await fetch('/ceisa/kurs/' + encodeURIComponent(this.w.transaksi.kode_valuta || 'USD') + suffix);
                if (res.ok) {
                    const data = await res.json();
                    if (data.nilai_kurs) {
                        this.w.transaksi.ndbm_kurs = parseFloat(data.nilai_kurs);
                        this.recalculatePungutan();
                        if (notify) this.showToast('Kurs KMK diperbarui: Rp ' + this.formatNumber(this.w.transaksi.ndbm_kurs));
                    }
                }
            } catch (e) {
                if (notify) this.showToast('Gagal mengambil kurs KMK CEISA.', 'error');
            } finally {
                this.kursLoading = false;
            }
        },

        computedFobRupiah() {
            const fob = parseFloat(this.w.transaksi.fob) || 0;
            const kurs = parseFloat(this.w.transaksi.ndbm_kurs) || 0;
            return Math.round(fob * kurs);
        },

        computedTotalBk() {
            let total = 0;
            const kurs = parseFloat(this.w.transaksi.ndbm_kurs) || 0;
            (this.w.barang || []).forEach(b => {
                const itemFobRupiah = (parseFloat(b.fob) || 0) * kurs;
                const tarifBk = parseFloat(b.tarif_bk) || 0;
                total += Math.round((tarifBk / 100) * itemFobRupiah);
            });
            return total;
        },

        computedTotalDanaSawit() {
            return Math.round((this.w.barang || []).reduce((acc, b) => acc + (parseFloat(b.nilai_dana_sawit) || 0), 0));
        },

        computedTotalPungutan() {
            return this.computedTotalBk() + this.computedTotalDanaSawit();
        },

        totalBarangFob() {
            return (this.w.barang || []).reduce((acc, b) => acc + (parseFloat(b.fob) || 0), 0);
        },

        totalBarangNetto() {
            return (this.w.barang || []).reduce((acc, b) => acc + (parseFloat(b.netto) || 0), 0);
        },

        applyHeaderFobFromBarang() {
            const sum = Math.round(this.totalBarangFob() * 100) / 100;
            if (sum > 0) {
                this.w.transaksi.fob = sum;
                this.recalculatePungutan();
                this.showToast('FOB Header disamakan dengan Total FOB Barang.');
            }
        },

        prorateNettoToBarang() {
            const targetNetto = parseFloat(this.w.kemasan.netto || 0);
            const totalFob = this.totalBarangFob();
            const count = (this.w.barang || []).length;
            if (targetNetto <= 0 || count === 0) return;

            this.w.barang.forEach((b) => {
                const ratio = totalFob > 0 ? (parseFloat(b.fob || 0) / totalFob) : (1 / count);
                b.netto = Math.round(targetNetto * ratio * 1000) / 1000;
            });
            this.showToast('Berat Netto barang diproporsikan dari Header Netto.');
        },

        recalculatePungutan() {
            const totalFob = this.totalBarangFob();
            if (totalFob > 0 && (!this.w.transaksi.fob || this.w.transaksi.fob === 0)) {
                this.w.transaksi.fob = Math.round(totalFob * 100) / 100;
            }
        },

        // Stage 7: Barang Filters & Modals
        filteredBarang() {
            const q = (this.barangSearch || '').trim().toLowerCase();
            return (this.w.barang || []).map((b, i) => ({ ...b, _origIdx: i, _uid: 'b_' + i + '_' + (b.seri || i) }))
                .filter(b => !q || String(b.uraian || '').toLowerCase().includes(q) || String(b.hs_code || '').toLowerCase().includes(q));
        },

        async onBtkiSearchInput() {
            const query = (this.btkiSearchInput || '').trim();
            if (query.length < 2) {
                this.btkiSearchResults = [];
                this.btkiSearchOpen = false;
                return;
            }
            this.btkiSearchLoading = true;
            this.btkiSearchOpen = true;
            try {
                const res = await fetch('{{ route("ceisa.hs-search") }}?q=' + encodeURIComponent(query));
                const data = await res.json();
                this.btkiSearchResults = data.data || [];
            } catch (err) {
                this.btkiSearchResults = [];
            } finally {
                this.btkiSearchLoading = false;
            }
        },

        selectBtkiSearchItem(item) {
            this.btkiSearchOpen = false;
            this.openNewBarangModal({
                hs_code: item.clean_code || item.code,
                uraian: item.description,
                tarif_bk: parseFloat(item.duty_bk ?? 0),
                pernyataan_lartas: item.has_lartas ? 'Y' : 'T',
                has_lartas: !!item.has_lartas,
                satuan: item.satuan || 'KGM',
            });
        },

        openNewBarangModal(prefill = {}) {
            this.editingBarangIndex = null;
            this.barangForm = {
                seri: this.w.barang.length + 1,
                hs_code: String(prefill.hs_code || '').replace(/\D/g, ''),
                uraian: prefill.uraian || '',
                merk: prefill.merk || '-',
                tipe: prefill.tipe || '-',
                jumlah: prefill.jumlah || 1,
                satuan: prefill.satuan || 'KGM',
                satuan_cipl: prefill.satuan_cipl || '',
                jumlah_kemasan: prefill.jumlah_kemasan || 1,
                kemasan: prefill.kemasan || 'PK',
                netto: prefill.netto || 0,
                fob: prefill.fob || 0,
                tarif_bk: parseFloat(prefill.tarif_bk ?? 0),
                nilai_dana_sawit: parseFloat(prefill.nilai_dana_sawit ?? 0),
                daerah_asal: prefill.daerah_asal || '3171',
                pernyataan_lartas: prefill.pernyataan_lartas || 'T',
                has_lartas: !!prefill.has_lartas,
                barang_dokumen: Array.isArray(prefill.barang_dokumen) ? [...prefill.barang_dokumen] : [],
                hs_info: '',
            };
            this.barangModalOpen = true;
        },

        editBarangModal(index) {
            this.editingBarangIndex = index;
            const src = JSON.parse(JSON.stringify(this.w.barang[index]));
            if (!Array.isArray(src.barang_dokumen)) src.barang_dokumen = [];
            this.barangForm = src;
            this.barangModalOpen = true;
        },

        async lookupHsForModal() {
            const clean = String(this.barangForm.hs_code || '').replace(/\D/g, '');
            if (clean.length < 4) return;
            try {
                const res = await fetch('/ceisa/tarif-hs/' + encodeURIComponent(clean));
                const data = await res.json();
                if (res.ok && data.success) {
                    this.barangForm.tarif_bk = parseFloat(data.tarif_bk ?? data.bk ?? this.barangForm.tarif_bk ?? 0);
                    this.barangForm.pernyataan_lartas = data.has_lartas ? 'Y' : 'T';
                    this.barangForm.has_lartas = !!data.has_lartas;
                    if (!this.barangForm.uraian && data.desc) this.barangForm.uraian = data.desc;
                    this.barangForm.hs_info = (data.has_lartas ? 'LARTAS: ' + (data.lartas || 'Wajib Izin') : 'Bebas Lartas') + ' | BK ' + this.barangForm.tarif_bk + '%';
                    this.lartasRequirementsMap[clean] = {
                        code: data.code || clean,
                        has_lartas: !!data.has_lartas,
                        lartas: data.lartas || '',
                        required_documents: Array.isArray(data.required_documents) ? data.required_documents : [],
                    };
                }
            } catch (e) {}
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
            this.barangForm.tarif_bk = parseFloat(item.duty_bk ?? 0);
            this.barangForm.pernyataan_lartas = item.has_lartas ? 'Y' : 'T';
            this.barangForm.has_lartas = !!item.has_lartas;
            this.barangForm.hs_info = (item.has_lartas ? 'LARTAS' : 'Bebas Lartas') + ' | BK ' + this.barangForm.tarif_bk + '%';
            this.modalHsOpen = false;
            if (item.has_lartas) {
                this.lookupHsForModal();
            }
            this.showToast('HS Code ' + this.barangForm.hs_code + ' dipilih.');
        },

        openInlineHsEditor(origIdx, event) {
            if (this.isReadOnly) return;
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
            this.w.barang[idx].tarif_bk = parseFloat(item.duty_bk ?? 0);
            this.w.barang[idx].pernyataan_lartas = item.has_lartas ? 'Y' : 'T';
            this.w.barang[idx].has_lartas = !!item.has_lartas;
            this.w.barang[idx].hs_info = item.description || '';
            this.recalculatePungutan();
            this.closeInlineHsEditor();
            this.showToast('HS Code Seri #' + (idx + 1) + ' diperbarui ke ' + code + '.');
        },

        async commitInlineHsManual() {
            const idx = this.inlineHsIndex;
            if (idx === null || !this.w.barang[idx]) return;
            const clean = String(this.inlineHsQuery || '').replace(/\D/g, '');
            if (clean.length < 4) {
                this.showToast('Masukkan minimal 4-8 digit angka HS Code atau pilih dari list.', 'warning');
                return;
            }
            this.w.barang[idx].hs_code = clean;
            try {
                const res = await fetch('/ceisa/tarif-hs/' + encodeURIComponent(clean));
                if (res.ok) {
                    const data = await res.json();
                    if (data.success) {
                        this.w.barang[idx].tarif_bk = parseFloat(data.tarif_bk ?? data.bk ?? this.w.barang[idx].tarif_bk ?? 0);
                        this.w.barang[idx].pernyataan_lartas = data.has_lartas ? 'Y' : 'T';
                        this.w.barang[idx].has_lartas = !!data.has_lartas;
                    }
                }
            } catch (e) {}
            this.recalculatePungutan();
            this.closeInlineHsEditor();
            this.showToast('HS Code Seri #' + (idx + 1) + ' diset ke ' + clean + '.');
        },

        async syncAllHsRates() {
            if (!this.w.barang || this.w.barang.length === 0) return;
            this.syncingRates = true;
            try {
                for (let b of this.w.barang) {
                    const clean = String(b.hs_code || '').replace(/\D/g, '');
                    if (clean.length >= 4) {
                        const res = await fetch('/ceisa/tarif-hs/' + encodeURIComponent(clean));
                        if (res.ok) {
                            const data = await res.json();
                            if (data.success) {
                                b.tarif_bk = parseFloat(data.tarif_bk ?? data.bk ?? b.tarif_bk ?? 0);
                                b.pernyataan_lartas = data.has_lartas ? 'Y' : 'T';
                                b.has_lartas = !!data.has_lartas;
                            }
                        }
                    }
                }
                this.recalculatePungutan();
                this.showToast('Tarif Bea Keluar & Lartas BTKI disinkronkan.');
            } catch (e) {
                this.showToast('Gagal sinkronisasi tarif BTKI.', 'error');
            } finally {
                this.syncingRates = false;
            }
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

        isBarangDocLinked(seriDok) {
            return Array.isArray(this.barangForm.barang_dokumen) && this.barangForm.barang_dokumen.includes(Number(seriDok));
        },

        getLinkedDocsForBarang(item) {
            const raw = Array.isArray(item?.barang_dokumen) ? item.barang_dokumen : [];
            const docs = Array.isArray(this.w?.dokumen) ? this.w.dokumen : [];
            const out = [];
            const seen = new Set();
            raw.forEach((bd) => {
                const seri = typeof bd === 'object' && bd !== null ? Number(bd.seriDokumen || 0) : Number(bd || 0);
                const docObj = seri > 0 ? docs.find((d) => Number(d.seriDokumen || 0) === seri) : null;
                const kode = String(docObj?.kodeDokumen ?? (typeof bd === 'object' && bd !== null ? (bd.kodeDokumen || '') : '')).trim();
                const nomor = String(docObj?.nomorDokumen ?? (typeof bd === 'object' && bd !== null ? (bd.nomorDokumen || '') : '')).trim();
                if (kode !== '' || nomor !== '') {
                    const key = kode + '|' + nomor;
                    if (!seen.has(key)) {
                        seen.add(key);
                        out.push({ seri, kode: kode || '-', nomor: nomor || 'Proses' });
                    }
                }
            });
            return out;
        },

        toggleBarangDocLink(seriDok) {
            if (!Array.isArray(this.barangForm.barang_dokumen)) this.barangForm.barang_dokumen = [];
            const num = Number(seriDok);
            const idx = this.barangForm.barang_dokumen.indexOf(num);
            if (idx === -1) this.barangForm.barang_dokumen.push(num);
            else this.barangForm.barang_dokumen.splice(idx, 1);
        },

        saveBarangModal() {
            this.barangForm.hs_code = String(this.barangForm.hs_code || '').replace(/\D/g, '');
            if (this.editingBarangIndex !== null) {
                this.w.barang[this.editingBarangIndex] = JSON.parse(JSON.stringify(this.barangForm));
            } else {
                this.w.barang.push(JSON.parse(JSON.stringify(this.barangForm)));
            }
            this.w.barang.forEach((b, i) => b.seri = i + 1);
            this.barangModalOpen = false;
            this.recalculatePungutan();
            this.showToast('Data komoditas ekspor berhasil disimpan.');
        },

        duplicateBarang(index) {
            const copy = JSON.parse(JSON.stringify(this.w.barang[index]));
            this.w.barang.splice(index + 1, 0, copy);
            this.w.barang.forEach((b, i) => b.seri = i + 1);
            this.recalculatePungutan();
            if (this.showPreview && this.pdfMode === 'canvas') {
                this.$nextTick(() => this.refreshPdfHighlights());
            }
        },

        removeBarang(index) {
            if (this.w.barang.length > 1) {
                this.w.barang.splice(index, 1);
                this.w.barang.forEach((b, i) => b.seri = i + 1);
                this.recalculatePungutan();
                this.showToast('Barang berhasil dihapus.');
            }
        },

        importCsvBarang() {
            const lines = (this.csvImportText || '').split(/\r?\n/).map(l => l.trim()).filter(Boolean);
            let added = 0;
            for (const line of lines) {
                const cols = line.includes('\t') ? line.split('\t') : line.split(';');
                if (cols.length < 2) continue;
                const hs = String(cols[0] || '').replace(/\D/g, '');
                if (!hs) continue;
                this.w.barang.push({
                    seri: this.w.barang.length + 1,
                    hs_code: hs,
                    uraian: String(cols[1] || '').trim(),
                    merk: '-',
                    tipe: '-',
                    jumlah: parseFloat(cols[2]) || 1,
                    satuan: String(cols[3] || 'KGM').trim().toUpperCase(),
                    jumlah_kemasan: 1,
                    kemasan: 'PK',
                    netto: parseFloat(cols[4]) || 0,
                    fob: parseFloat(cols[5]) || 0,
                    tarif_bk: parseFloat(cols[6]) || 0,
                    nilai_dana_sawit: 0,
                    daerah_asal: '3171',
                    pernyataan_lartas: 'T',
                    has_lartas: false,
                    barang_dokumen: [],
                });
                added++;
            }
            this.csvImportModalOpen = false;
            this.csvImportText = '';
            this.recalculatePungutan();
            this.showToast(added + ' baris barang ekspor berhasil diimpor.');
        },

        // Stage 3: Dokumen Modals & OCR Resync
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

                const seri = Number(item.seri || item.seriBarang || (idx + 1));
                let reqDocs = Array.isArray(meta?.required_documents) ? meta.required_documents : [];
                const exportDocs = reqDocs.filter(rd => !String(rd.scope || '').toLowerCase().includes('impor'));
                if (exportDocs.length > 0) reqDocs = exportDocs;

                if (reqDocs.length === 0) {
                    reqDocs = [{
                        kode_dokumen: '820',
                        nama_dokumen: 'Persetujuan Ekspor (PE) / LS Ekspor / V-Legal',
                        instansi: 'Kementerian / Lembaga Teknis (INSW)',
                        is_mandatory: true,
                    }];
                }

                reqDocs.forEach((rd) => {
                    const kode = String(rd.kode_dokumen || '820').trim();
                    const nama = String(rd.nama_dokumen || 'Dokumen Perizinan Lartas Ekspor').trim();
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
            this.docForm.kodeDokumen = String(reqDoc?.kode_dokumen || '820');
            this.docForm.namaDokumen = String(reqDoc?.nama_dokumen || '');
            this.docForm._lartasContext = reqDoc || null;
            this.docForm._lartasTargetSeris = Array.isArray(reqDoc?.seriList) ? [...reqDoc.seriList] : [];
            this.docTypeSearch = '';
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },
        openNewDocModal() {
            this.editingDocIndex = null;
            this.docTypeSearch = '';
            this.docForm = { kodeDokumen: '380', namaDokumen: '', nomorDokumen: '', tanggalDokumen: new Date().toISOString().slice(0, 10), shipmentDocumentId: '', _lartasContext: null, _lartasTargetSeris: [] };
            if (this.$refs.docModalFileInput) this.$refs.docModalFileInput.value = '';
            this.docModalOpen = true;
        },
        editDocModal(index) {
            this.editingDocIndex = index;
            this.docTypeSearch = '';
            this.docForm = Object.assign({ namaDokumen: '' }, JSON.parse(JSON.stringify(this.w.dokumen[index])));
            if (this.$refs.docModalFileInput) this.$refs.docModalFileInput.value = '';
            this.docModalOpen = true;
        },
        setDocDateToday() { this.docForm.tanggalDokumen = new Date().toISOString().slice(0, 10); },
        setDocDateYesterday() { const d = new Date(); d.setDate(d.getDate() - 1); this.docForm.tanggalDokumen = d.toISOString().slice(0, 10); },
        setDocDateSevenDaysAgo() { const d = new Date(); d.setDate(d.getDate() - 7); this.docForm.tanggalDokumen = d.toISOString().slice(0, 10); },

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
                    const res = await fetch('{{ route("bc30.upload-document", $bc30->id) }}', {
                        method: 'POST',
                        headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                        body: fd
                    });
                    const data = await res.json();
                    if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mengunggah berkas.');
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
                    this.showToast(err.message || 'Gagal mengunggah lampiran.', 'error');
                    this.modalSaving = false;
                    return;
                } finally {
                    this.modalSaving = false;
                    if (fileInput) fileInput.value = '';
                }
            }

            const targetSeris = Array.isArray(this.docForm._lartasTargetSeris) ? [...this.docForm._lartasTargetSeris] : [];
            const cleanDocForm = JSON.parse(JSON.stringify(this.docForm));
            delete cleanDocForm._lartasContext;
            delete cleanDocForm._lartasTargetSeris;

            if (this.editingDocIndex !== null) {
                this.w.dokumen[this.editingDocIndex] = cleanDocForm;
            } else {
                cleanDocForm.seriDokumen = this.w.dokumen.length + 1;
                this.w.dokumen.push(cleanDocForm);
            }
            const savedSeri = Number(cleanDocForm.seriDokumen || this.w.dokumen.length);
            if (targetSeris.length > 0 && Array.isArray(this.w.barang)) {
                this.w.barang.forEach((b, bIdx) => {
                    const bSeri = Number(b.seri || b.seriBarang || (bIdx + 1));
                    if (!targetSeris.includes(bSeri)) return;
                    if (!Array.isArray(b.barang_dokumen)) b.barang_dokumen = [];
                    if (!b.barang_dokumen.includes(savedSeri)) {
                        b.barang_dokumen.push(savedSeri);
                    }
                });
            }
            if (syncedUploadData) {
                this.applyExtractedSyncData(syncedUploadData);
            }

            if (keepOpen) {
                this.showToast('Dokumen ditambahkan.');
                this.docForm.namaDokumen = '';
                this.docForm.nomorDokumen = '';
                this.docForm.shipmentDocumentId = '';
            } else {
                this.docModalOpen = false;
                this.showToast('Dokumen disimpan.');
            }
            this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
        },

        removeDoc(index) {
            this.w.dokumen.splice(index, 1);
            this.w.dokumen.forEach((d, i) => d.seriDokumen = i + 1);
        },

        sortDocumentsAuto() {
            const priority = {
                '380': 1, '315': 2, '331': 2, '217': 3, '804': 4,
                '704': 5, '741': 5, '705': 6, '706': 6, '740': 6, '743': 7, '707': 8, '714': 8, '785': 8,
                '860': 9, '861': 9, '864': 9, '865': 9, '863': 9,
                '430': 10, '465': 11, '454': 11, '111': 12,
                '800': 13, '801': 13, '802': 13, '803': 13, '805': 13, '806': 13, '807': 13, '808': 13, '809': 13, '815': 13,
                '854': 14, '880': 14, '810': 14, '814': 14, '820': 14, '862': 14, '831': 14, '852': 14, '853': 14, '856': 14, '857': 14, '858': 14, '872': 14, '882': 14, '885': 14, '888': 14, '943': 14, '944': 14, '951': 14, '952': 14, '956': 14, '958': 14, '959': 14,
                '911': 15, '912': 15, '913': 15, '914': 15, '915': 15, '916': 15,
                '920': 16, '921': 16, '922': 16, '923': 16
            };
            this.w.dokumen.sort((a, b) => (priority[a.kodeDokumen] || 99) - (priority[b.kodeDokumen] || 99));
            this.w.dokumen.forEach((d, i) => d.seriDokumen = i + 1);
            this.showToast('Dokumen pelengkap diurutkan otomatis sesuai standar PEB.');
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

        async resyncExtraction(requestedScope = 'all') {
            if (this.resyncing) return;
            const initialScope = this.syncScopeLabels[requestedScope] ? requestedScope : 'all';
            const scopeOptionsHtml = Object.entries(this.syncScopeLabels)
                .map(([val, lbl]) => `<option value="${val}" ${val === initialScope ? 'selected' : ''}>${lbl}</option>`)
                .join('');
            const confirmResult = await Swal.fire({
                title: initialScope === 'all' ? 'Sinkronisasi Ulang Berkas Ekspor' : `Sinkronkan ${this.syncScopeLabels[initialScope]}`,
                html: `
                    <p class="text-sm text-slate-600 mb-3">Baca ulang berkas fisik PDF/gambar tersimpan. Pilih cakupan tab agar editan manual di tab lain tetap aman.</p>
                    <div class="text-left mb-3">
                        <label for="swalBc30SyncScope" class="block text-[11px] font-bold uppercase tracking-wider text-slate-500 mb-1">Cakupan Sinkronisasi</label>
                        <select id="swalBc30SyncScope" class="w-full px-3 py-2 rounded-xl border border-slate-300 bg-white text-slate-800 text-xs font-semibold">
                            ${scopeOptionsHtml}
                        </select>
                    </div>
                    <label class="flex items-start gap-2.5 p-3 rounded-xl border ${this.aiConfigured ? 'border-indigo-200 bg-indigo-50/60 cursor-pointer' : 'border-slate-200 bg-slate-50 opacity-70 cursor-not-allowed'} text-left text-xs">
                        <input type="checkbox" id="swalBc30UseAi" class="mt-0.5 rounded text-indigo-600" ${this.useAiExtraction ? 'checked' : ''} ${this.aiConfigured ? '' : 'disabled'}>
                        <span>
                            <strong class="block text-slate-800">Aktifkan Ekstraksi AI / Vision OCR</strong>
                            <span class="text-slate-500">${this.aiConfigured ? 'Direkomendasikan untuk PDF scan gambar & layout invoice ekspor bervariasi.' : 'Belum aktif: API Key / Endpoint AI belum dikonfigurasi di Pengaturan.'}</span>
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
                    const cb = document.getElementById('swalBc30UseAi');
                    const sel = document.getElementById('swalBc30SyncScope');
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
                const res = await fetch('{{ route("bc30.resync-extraction", $bc30->id) }}', {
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
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal sinkronisasi OCR.');

                const sd = data.sync_data || {};
                this.applyExtractedSyncData(sd, data.scope || selectedScope);
                this.showToast(data.message || 'Ekstraksi OCR berhasil disinkronkan.');
                if (window.lucide) window.lucide.createIcons();
            } catch (err) {
                this.showToast(err.message || 'Gagal membaca berkas dokumen.', 'error');
            } finally {
                this.resyncing = false;
            }
        },

        applyExtractedSyncData(sd, scope = 'all') {
            if (!sd) return;
            const activeScope = String(sd.sync_scope || scope || 'all').toLowerCase();
            const allow = (tab) => activeScope === 'all' || activeScope === tab;

            if (sd.ref_updates) {
                this.mergeRefUpdates(sd.ref_updates);
            }

            // 1. Header Kantor, Pelabuhan Ekspor/Bongkar & Skema PEB (Auto-Deteksi OCR)
            if (allow('header') && sd.header) {
                if (sd.header.kode_kantor && !this.w.header.kode_kantor) this.w.header.kode_kantor = sd.header.kode_kantor;
                if (sd.header.pelabuhan_muat) this.w.header.pelabuhan_muat = sd.header.pelabuhan_muat;
                if (sd.header.pelabuhan_ekspor) this.w.header.pelabuhan_ekspor = sd.header.pelabuhan_ekspor;
                if (sd.header.pelabuhan_bongkar) this.w.header.pelabuhan_bongkar = sd.header.pelabuhan_bongkar;
                if (sd.header.kode_cara_bayar) this.w.header.kode_cara_bayar = String(sd.header.kode_cara_bayar);
                if (sd.header.kode_jenis_ekspor) this.w.header.kode_jenis_ekspor = String(sd.header.kode_jenis_ekspor);
                if (sd.header.kode_kategori_ekspor) this.w.header.kode_kategori_ekspor = String(sd.header.kode_kategori_ekspor);
                if (sd.header.kode_cara_dagang) this.w.header.kode_cara_dagang = String(sd.header.kode_cara_dagang);
                if (sd.header.flag_curah) this.w.header.flag_curah = String(sd.header.flag_curah);
                if (sd.header.flag_migas) this.w.header.flag_migas = String(sd.header.flag_migas);
                if (sd.header.flag_barkir) this.w.header.flag_barkir = String(sd.header.flag_barkir);
                if (sd.header.detected_schema_label) this.w.header.detected_schema_label = sd.header.detected_schema_label;
                if (Array.isArray(sd.header.detected_schema_badges)) this.w.header.detected_schema_badges = sd.header.detected_schema_badges;
            }

            // 2. Entitas Eksportir & Buyer
            if (allow('entitas') && sd.entitas) {
                if (sd.entitas.buyer_nama) this.w.entitas.buyer_nama = sd.entitas.buyer_nama;
                if (sd.entitas.buyer_negara) this.w.entitas.buyer_negara = sd.entitas.buyer_negara;
                if (sd.entitas.buyer_alamat) this.w.entitas.buyer_alamat = sd.entitas.buyer_alamat;
                if (sd.entitas.eksportir_nama && !this.w.entitas.eksportir_nama) this.w.entitas.eksportir_nama = sd.entitas.eksportir_nama;
                if (sd.entitas.eksportir_npwp && !this.w.entitas.eksportir_npwp) this.w.entitas.eksportir_npwp = sd.entitas.eksportir_npwp;
                if (sd.entitas.eksportir_alamat && !this.w.entitas.eksportir_alamat) this.w.entitas.eksportir_alamat = sd.entitas.eksportir_alamat;
                if (sd.entitas.eksportir_nib && !this.w.entitas.eksportir_nib) this.w.entitas.eksportir_nib = sd.entitas.eksportir_nib;
            }

            // 3. Pengangkut, TPS & Tanggal Ekspor
            if (allow('pengangkut') && sd.pengangkut) {
                if (sd.pengangkut.cara_angkut) this.w.pengangkut.cara_angkut = sd.pengangkut.cara_angkut;
                if (sd.pengangkut.nama_sarana_pengangkut) this.w.pengangkut.nama_sarana_pengangkut = sd.pengangkut.nama_sarana_pengangkut;
                if (sd.pengangkut.voyage_no) this.w.pengangkut.voyage_no = sd.pengangkut.voyage_no;
                if (sd.pengangkut.bendera_sarana_pengangkut || sd.pengangkut.bendera_kapal) {
                    this.w.pengangkut.bendera_sarana_pengangkut = sd.pengangkut.bendera_sarana_pengangkut || sd.pengangkut.bendera_kapal;
                }
                if (sd.pengangkut.tanggal_ekspor) this.w.pengangkut.tanggal_ekspor = sd.pengangkut.tanggal_ekspor;
                if (sd.pengangkut.kode_tps) this.w.pengangkut.kode_tps = sd.pengangkut.kode_tps;
            }

            // 4. Dokumen Pelengkap & Auto-Deteksi 72 Jenis Dokumen Ekspor
            if (allow('dokumen') && Array.isArray(sd.dokumen_tambahan) && Array.isArray(this.w.dokumen)) {
                sd.dokumen_tambahan.forEach((ed) => {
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
                        });
                    }
                });
                this.w.dokumen.forEach((d, i) => d.seriDokumen = i + 1);
            }
            if (allow('dokumen') && sd.dokumen_nomor && Array.isArray(this.w.dokumen)) {
                if (sd.dokumen_nomor.invoice || sd.dokumen_nomor.tgl_invoice) {
                    const invDoc = this.w.dokumen.find(d => d.kodeDokumen === '380');
                    if (invDoc) {
                        if (sd.dokumen_nomor.invoice) invDoc.nomorDokumen = sd.dokumen_nomor.invoice;
                        if (sd.dokumen_nomor.tgl_invoice) invDoc.tanggalDokumen = sd.dokumen_nomor.tgl_invoice;
                    }
                }
                if (sd.dokumen_nomor.packing_list || sd.dokumen_nomor.tgl_packing_list) {
                    const plDoc = this.w.dokumen.find(d => d.kodeDokumen === '217');
                    if (plDoc) {
                        if (sd.dokumen_nomor.packing_list) plDoc.nomorDokumen = sd.dokumen_nomor.packing_list;
                        if (sd.dokumen_nomor.tgl_packing_list) plDoc.tanggalDokumen = sd.dokumen_nomor.tgl_packing_list;
                    }
                }
                if (sd.dokumen_nomor.bl || sd.dokumen_nomor.tgl_bl) {
                    const blDoc = this.w.dokumen.find(d => ['704', '705', '740', '741'].includes(d.kodeDokumen));
                    if (blDoc) {
                        if (sd.dokumen_nomor.bl) blDoc.nomorDokumen = sd.dokumen_nomor.bl;
                        if (sd.dokumen_nomor.tgl_bl) blDoc.tanggalDokumen = sd.dokumen_nomor.tgl_bl;
                    }
                }
                if (sd.dokumen_nomor.coo || sd.dokumen_nomor.tgl_coo) {
                    const cooDoc = this.w.dokumen.find(d => ['860', '861', '863', '864', '865'].includes(String(d.kodeDokumen)));
                    if (cooDoc) {
                        if (sd.dokumen_nomor.coo) cooDoc.nomorDokumen = sd.dokumen_nomor.coo;
                        if (sd.dokumen_nomor.tgl_coo) cooDoc.tanggalDokumen = sd.dokumen_nomor.tgl_coo;
                        if (sd.dokumen_nomor.coo_kode_fasilitas && !cooDoc.kodeFasilitas) cooDoc.kodeFasilitas = sd.dokumen_nomor.coo_kode_fasilitas;
                    }
                }
            }

            // 5. Transaksi, Bank Devisa DHE & Kurs
            if (allow('transaksi') && sd.transaksi) {
                if (sd.transaksi.kode_valuta) this.w.transaksi.kode_valuta = sd.transaksi.kode_valuta;
                if (Number(sd.transaksi.ndbm_kurs || 0) > 0) this.w.transaksi.ndbm_kurs = Number(sd.transaksi.ndbm_kurs);
                if (sd.transaksi.kode_incoterm) this.w.transaksi.kode_incoterm = sd.transaksi.kode_incoterm;
                if (Number(sd.transaksi.fob || 0) > 0) this.w.transaksi.fob = Number(sd.transaksi.fob);
                if (Number(sd.transaksi.freight || 0) > 0) this.w.transaksi.freight = Number(sd.transaksi.freight);
                if (Number(sd.transaksi.asuransi || 0) > 0) this.w.transaksi.asuransi = Number(sd.transaksi.asuransi);
                if (sd.transaksi.bank_kode) this.w.transaksi.bank_kode = sd.transaksi.bank_kode;
                if (sd.transaksi.bank_nama) this.w.transaksi.bank_nama = sd.transaksi.bank_nama;
                if (Number(sd.transaksi.bruto || 0) > 0) this.w.kemasan.bruto = Number(sd.transaksi.bruto);
                if (Number(sd.transaksi.netto || 0) > 0) this.w.kemasan.netto = Number(sd.transaksi.netto);
            }

            // 6. Kemasan & Kontainer
            if (allow('kemasan') && sd.kemasan) {
                if (Number(sd.kemasan.total_kemasan || 0) > 0) {
                    this.w.kemasan.jumlah_kemasan = Number(sd.kemasan.total_kemasan);
                    if (Array.isArray(this.w.kemasan.rows) && this.w.kemasan.rows.length > 0) {
                        this.w.kemasan.rows[0].jumlah = Number(sd.kemasan.total_kemasan);
                        if (sd.kemasan.jenis_kemasan) {
                            this.w.kemasan.rows[0].jenis = sd.kemasan.jenis_kemasan;
                            this.w.kemasan.kode_kemasan = sd.kemasan.jenis_kemasan;
                        }
                        if (sd.kemasan.merk_kemasan) {
                            this.w.kemasan.rows[0].merk = sd.kemasan.merk_kemasan;
                        }
                    }
                }
                if (sd.kemasan.nomor_kontainer || (Array.isArray(sd.kemasan.details) && sd.kemasan.details.length > 0)) {
                    const details = Array.isArray(sd.kemasan.details) && sd.kemasan.details.length > 0
                        ? sd.kemasan.details
                        : sd.kemasan.nomor_kontainer.split(/[\s,;\n]+/).filter(Boolean).map((num, idx) => ({
                            seri: idx + 1, nomor: num, ukuran: '40', jenis: 'F', tipe: '8'
                        }));
                    if (details.length > 0) {
                        this.w.kemasan.kontainer_rows = details.map((c, idx) => ({
                            seri: idx + 1,
                            nomor: c.nomor,
                            ukuran: String(c.ukuran || '40'),
                            jenis: String(c.jenis || 'F'),
                            tipe: String(c.tipe || '8'),
                        }));
                        this.w.kemasan.nomor_kontainer = details.map(c => c.nomor).join(', ');
                        this.w.kemasan.total_kontainer = details.length;
                    }
                }
            }

            // 7. Barang Ekspor (anti-duplikasi & jangan timpa saat upload dokumen non-barang)
            const shouldApplyItems = allow('barang') && (sd.replace_items !== false || !Array.isArray(this.w.barang) || this.w.barang.length === 0);
            if (shouldApplyItems && Array.isArray(sd.items) && sd.items.length > 0) {
                const orderedItems = [...sd.items].sort((a, b) => Number(a.nomor_urut ?? 0) - Number(b.nomor_urut ?? 0));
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
                        hs_code: rawHs,
                        uraian: it.uraian_barang || '',
                        merk: it.merk || 'TANPA MEREK',
                        tipe: it.tipe || 'TANPA TIPE',
                        ukuran: it.ukuran || '-',
                        spesifikasi: it.spesifikasi || '-',
                        jumlah: Number(it.jumlah_satuan ?? it.jumlah_kemasan ?? 1),
                        satuan: it.satuan_barang || it.kode_satuan || 'PCE',
                        satuan_cipl: it.satuan_cipl || '',
                        jumlah_kemasan: Number(it.jumlah_kemasan ?? 1),
                        kemasan: it.jenis_kemasan || sd.kemasan?.jenis_kemasan || 'PK',
                        netto: Number(it.berat_netto ?? 0),
                        fob: Number(it.nilai_fob ?? it.nilai_barang ?? 0),
                        tarif_bk: Number(it.tarif_bk_persen ?? 0),
                        nilai_dana_sawit: 0,
                        daerah_asal: it.negara_asal || 'ID',
                        pernyataan_lartas: it.has_lartas ? 'LARTAS' : 'NON',
                        has_lartas: Boolean(it.has_lartas),
                        barang_dokumen: [],
                    };
                });
            }

            if (allow('barang') || allow('dokumen')) {
                this.syncIntegratedDocPlacementToItems(sd.item_spec_notes || '');
            }
            if (allow('barang') || allow('transaksi')) {
                this.recalculatePungutan();
            }
            if (this.showPreview && this.pdfMode === 'canvas') {
                this.$nextTick(() => this.refreshPdfHighlights());
            }
        },

        async detectCarrierLive() {
            const namaKapal = (this.w.pengangkut.nama_sarana_pengangkut || '').trim();
            const voyageNo = (this.w.pengangkut.voyage_no || '').trim();
            if (!namaKapal && !voyageNo) {
                this.showToast('Isi Nama Sarana Pengangkut atau Nomor Voyage terlebih dahulu.', 'error');
                return;
            }
            if (this.carrierDetecting) return;
            this.carrierDetecting = true;

            try {
                const res = await fetch('{{ route("bc30.detect-carrier") }}', {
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
                        pelabuhan_muat: this.w.header?.pelabuhan_muat || 'IDTPP',
                        pelabuhan_bongkar: this.w.header?.pelabuhan_tujuan || '',
                        shipment_id: @json($bc30->shipment?->id)
                    })
                });
                const data = await res.json();
                if (!res.ok || !data.success) {
                    throw new Error(data.message || 'Gagal mendeteksi data pengangkut.');
                }

                if (data.ref_updates) {
                    this.mergeRefUpdates(data.ref_updates);
                }

                if (data.flag) {
                    this.w.pengangkut.bendera_sarana_pengangkut = data.flag;
                }

                this.carrierRadar = data.data || null;
                const modeNote = (data.data && data.data.is_estimated) ? 'Estimasi Rute' : 'Live Open API';
                this.showToast(
                    data.flag
                        ? `Terdeteksi (${modeNote}): Bendera ${data.flag}${data.flag_name ? ' (' + data.flag_name + ')' : ''}`
                        : `Posisi kapal diperiksa (${modeNote}), bendera belum tersedia.`
                );
            } catch (err) {
                this.showToast(err.message || 'Gagal menghubungi Open API pengangkut.', 'error');
            } finally {
                this.carrierDetecting = false;
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

        async handleWizardBundleUpload(event) {
            const files = event.target.files;
            if (!files || files.length === 0) return;
            const fd = new FormData();
            for (let i = 0; i < files.length; i++) fd.append('bundle_files[]', files[i]);
            fd.append('current_dokumen', JSON.stringify(this.w.dokumen));
            fd.append('use_ai', this.useAiExtraction ? '1' : '0');
            fd.append('ai_model', this.aiModel || '');

            this.bundleUploading = true;
            try {
                const res = await fetch('{{ route("bc30.upload-wizard-bundle", $bc30->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal memproses bundle.');
                if (data.preview_files) {
                    this.previewFiles = data.preview_files;
                    if (this.previewFiles.length > 0) {
                        this.activePreviewIndex = 0;
                        this.showPreview = true;
                    }
                }
                if (data.dokumen) this.w.dokumen = data.dokumen;
                if (data.sync_data) this.applyExtractedSyncData(data.sync_data);
                this.showToast(data.ai_warning ? `${data.message} (${data.ai_warning})` : (data.message || 'Bundle ekspor berhasil diproses.'));
            } catch (err) {
                this.showToast(err.message || 'Gagal memproses bundle berkas.', 'error');
            } finally {
                this.bundleUploading = false;
                event.target.value = '';
                this.$nextTick(() => { if (window.lucide) window.lucide.createIcons(); });
            }
        },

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
                const res = await fetch('{{ route("bc30.upload-document", $bc30->id) }}', {
                    method: 'POST',
                    headers: { 'X-CSRF-TOKEN': '{{ csrf_token() }}', 'Accept': 'application/json' },
                    body: fd
                });
                const data = await res.json();
                if (!res.ok || !data.success) throw new Error(data.message || 'Gagal mengunggah berkas.');
                if (data.preview_file) {
                    this.previewFiles.unshift(data.preview_file);
                    this.activePreviewIndex = 0;
                    this.showPreview = true;
                }
                if (this.w.dokumen[idx] && data.preview_file) {
                    this.w.dokumen[idx].shipmentDocumentId = data.preview_file.id;
                }
                if (data.sync_data) {
                    this.applyExtractedSyncData(data.sync_data);
                }
                this.showToast(data.sync_data
                    ? 'Berkas seri #' + (idx + 1) + ' diperbarui & data PEB disinkronkan.'
                    : 'Berkas seri #' + (idx + 1) + ' diperbarui.');
            } catch (err) {
                this.showToast(err.message || 'Gagal mengunggah revisi.', 'error');
            } finally {
                this.singleDocUploadingIndex = null;
                event.target.value = '';
            }
        },

        copyEksportirToPemilik() {
            this.w.entitas.pemilik_npwp = this.w.entitas.eksportir_npwp;
            this.w.entitas.pemilik_nama = this.w.entitas.eksportir_nama;
            this.w.entitas.pemilik_alamat = this.w.entitas.eksportir_alamat;
            this.showToast('Data Pemilik disamakan dengan Eksportir.');
        },

        syncPernyataan() {
            if (!this.w.pernyataan.nama_ttd) {
                this.w.pernyataan.nama_ttd = this.w.kesiapan?.pic_pembuat || 'JOHANA MEGAWATI';
            }
            this.w.pernyataan.tanggal_ttd = new Date().toISOString().slice(0, 10);
            if (!this.w.pernyataan.kota_ttd) this.w.pernyataan.kota_ttd = 'JAKARTA';
            if (!this.w.pernyataan.jabatan_ttd) this.w.pernyataan.jabatan_ttd = 'KUASA EKSPORTIR';
            this.showToast('Informasi penandatanganan disinkronkan.');
        },

        async runComplianceCheck(notify = true) {
            this.complianceChecking = true;
            try {
                const res = await fetch('{{ route("bc30.compliance-check", $bc30->id) }}', {
                    method: 'POST',
                    headers: {
                        'Content-Type': 'application/json',
                        'X-CSRF-TOKEN': '{{ csrf_token() }}',
                        'Accept': 'application/json'
                    },
                    body: JSON.stringify({ wizard_payload: this.w })
                });
                const data = await res.json();
                if (res.ok && data.success && data.compliance) {
                    this.compliance = data.compliance;
                    if (notify) {
                        this.showToast('Audit kepatuhan selesai: ' + data.compliance.score + '% siap.');
                    }
                }
            } catch (e) {
                if (notify) this.showToast('Gagal menjalankan audit kepatuhan.', 'error');
            } finally {
                this.complianceChecking = false;
            }
        },

        async saveDraftAjax() {
            if (this.isReadOnly) {
                this.showToast('Dokumen dalam Mode Inspeksi (Read-Only).', 'warning');
                return;
            }
            this.saving = true;
            try {
                const res = await fetch('{{ route("bc30.update", $bc30->id) }}', {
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
                if (data.compliance) this.compliance = data.compliance;
                this.showToast('Draft 9 tahap PEB tersimpan.');
            } catch (err) {
                this.showToast(err.message || 'Gagal menyimpan draft.', 'error');
            } finally {
                this.saving = false;
            }
        },

        prepareFormSubmit(event) {
            if (this.isReadOnly) {
                event.preventDefault();
                window.location.href = '{{ route("bc30.show", $bc30->id) }}';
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
            setTimeout(() => { if (this.saveToast.message === msg) this.saveToast.message = ''; }, 3500);
        },

        formatNumber(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 2, maximumFractionDigits: 2 }).format(num || 0);
        },
        formatQty(num) {
            return new Intl.NumberFormat('id-ID', { minimumFractionDigits: 0, maximumFractionDigits: 4 }).format(num || 0);
        },
        formatInt(num) {
            return new Intl.NumberFormat('id-ID', { maximumFractionDigits: 0 }).format(num || 0);
        },
        formatHsCode(hs) {
            const clean = String(hs || '').replace(/[^0-9]/g, '');
            if (clean.length === 8) return clean.substring(0, 4) + '.' + clean.substring(4, 6) + '.' + clean.substring(6, 8);
            return hs || '-';
        },
        getDocTypeLabel(code) {
            const k = String(code || '').trim();
            const raw = docLabels[k];
            if (!raw) return 'Dokumen Pelengkap (' + k + ')';
            return String(raw).replace(new RegExp('^' + k + '\\s*-\\s*', 'i'), '');
        },

        getDocPlacement(code) {
            const k = String(code || '').trim();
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
            this.w.dokumen.forEach((d, idx) => {
                const k = String(d?.kodeDokumen || '').trim();
                const s = Number(d?.seriDokumen || (idx + 1));
                const p = this.getDocPlacement(k);
                if (p.auto_link_barang && s > 0) autoLinkSeris.push(s);
                if (p.is_lartas) hasLartasDoc = true;
            });

            this.w.barang.forEach((item) => {
                if (!Array.isArray(item.barang_dokumen)) item.barang_dokumen = [];
                autoLinkSeris.forEach((s) => {
                    if (!item.barang_dokumen.includes(s)) {
                        item.barang_dokumen.push(s);
                    }
                });
                if (hasLartasDoc) {
                    item.pernyataan_lartas = 'Y';
                    item.has_lartas = true;
                }
                if (specNotes && (!item.spesifikasi || String(item.spesifikasi).trim() === '-')) {
                    item.spesifikasi = String(specNotes).slice(0, 120);
                }
            });
        }
    };
};

window.bc30WizardManager = bc30WizardManager;

document.addEventListener('alpine:init', () => {
    if (window.Alpine && typeof window.Alpine.data === 'function') {
        window.Alpine.data('bc30WizardManager', bc30WizardManager);
    }
});
if (window.Alpine && typeof window.Alpine.data === 'function') {
    window.Alpine.data('bc30WizardManager', bc30WizardManager);
}
</script>
@endpush

<div class="w-full px-4 sm:px-6 lg:px-8 space-y-6 pt-4 pb-36 lg:pb-28" x-data="bc30WizardManager()">
    <!-- Top Compact Header -->
    <div class="flex flex-col sm:flex-row sm:items-center justify-between gap-3 bg-white dark:bg-[#1C1C1E] rounded-2xl px-5 py-3.5 border border-black/[0.06] dark:border-white/[0.08]">
        <div class="flex flex-wrap items-center gap-3">
            <a href="{{ route('bc30.show', $bc30->id) }}" class="p-2 rounded-xl bg-slate-100 hover:bg-slate-200 dark:bg-white/10 dark:hover:bg-white/20 text-slate-700 dark:text-slate-200 transition-colors" title="Kembali ke Ringkasan BC 3.0">
                <i data-lucide="arrow-left" class="w-4 h-4"></i>
            </a>
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="px-2 py-0.5 rounded-md text-[11px] font-bold bg-[#0284c7]/10 text-[#0284c7] border border-[#0284c7]/20">BC 3.0 (PEB EKSPOR)</span>
                    <span class="px-2.5 py-0.5 rounded-full text-[11px] font-semibold {{ $bc30->status_badge_class }}">{{ $bc30->status }}</span>
                    <span class="px-2 py-0.5 rounded-full text-[11px] font-mono font-semibold bg-slate-100 dark:bg-white/10 text-slate-600 dark:text-slate-300">v{{ $bc30->version_number ?? 1 }}</span>
                    @if($shipment)
                        <a href="{{ route('core.document.show', $shipment->id) }}" class="text-[11px] font-mono font-bold text-[#0284c7] hover:underline">
                            {{ $shipment->project_no }}
                        </a>
                    @endif
                </div>
                <h1 class="text-base sm:text-lg font-bold font-mono text-slate-900 dark:text-white tracking-tight mt-0.5">
                    {{ $bc30->nomor_aju }}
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
            <button type="button" @click="goToStep(9); runComplianceCheck(true)"
                    :class="(compliance?.errors?.length || 0) === 0 ? 'bg-emerald-50 dark:bg-emerald-950/40 border-emerald-200 dark:border-emerald-800 text-emerald-700 dark:text-emerald-300' : 'bg-rose-50 dark:bg-rose-950/40 border-rose-200 dark:border-rose-800 text-rose-700 dark:text-rose-300'"
                    class="px-2.5 h-9 rounded-xl border text-[11px] font-bold font-mono tabular-nums inline-flex items-center gap-1.5 cursor-pointer hover:opacity-90 transition-opacity"
                    title="Lihat &amp; jalankan Audit Kepatuhan CEISA 4.0 di Tahap 9">
                <i data-lucide="shield-check" class="w-3.5 h-3.5"></i>
                <span x-text="(compliance?.score ?? 100) + '% Siap'"></span>
            </button>

            <!-- Share ke Client (Portal Pelacakan Klien) -->
            @include('core.components.portal_share_button', ['shipment' => $shipment, 'size' => 'md'])

            <!-- Toggle Preview PDF PEB (Edit Langsung Formulir) -->
            <button type="button" @click="toggleEditorMode()"
                    :class="editorMode === 'pdf' ? 'bg-emerald-600 text-white border-emerald-600' : 'bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200 border-slate-200 dark:border-white/15 hover:bg-slate-50 dark:hover:bg-white/10'"
                    class="h-9 px-3 rounded-xl border text-[11px] font-bold inline-flex items-center gap-1.5 cursor-pointer transition-colors"
                    title="Lihat &amp; Edit langsung di tampilan formulir PDF BC 3.0 (PEB)">
                <i data-lucide="file-pen-line" class="w-3.5 h-3.5"></i>
                <span x-text="editorMode === 'pdf' ? 'Mode Wizard' : 'Preview PDF PEB'"></span>
            </button>

            <!-- Simpan Draft (Primary CTA saat editable) -->
            <button type="button" @click="saveDraftAjax()" :disabled="saving || isReadOnly"
                    x-show="!isReadOnly"
                    class="h-9 px-3 rounded-xl bg-[#0284c7] hover:bg-[#0066D6] text-white text-[11px] font-semibold inline-flex items-center gap-1.5 transition-colors cursor-pointer disabled:opacity-50"
                    title="Simpan Draft"
                    aria-label="Simpan Draft">
                <template x-if="!saving"><i data-lucide="save" class="w-3.5 h-3.5"></i></template>
                <template x-if="saving"><i data-lucide="loader-2" class="w-3.5 h-3.5 animate-spin"></i></template>
                <span x-text="saving ? 'Menyimpan...' : 'Simpan Draft'"></span>
            </button>

            <!-- Menu Utilitas Sekunder -->
            <x-action-menu label="Lainnya" size="md" align="right" :width="240" title="Menu Utilitas Editor">
                <a href="{{ route('core.tracking.index', ['mode' => 'tracking_dok', 'search' => $shipment?->project_no ?? $bc30->nomor_aju]) }}"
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
                        <button type="button" @click="resyncExtraction()" :disabled="resyncing" role="menuitem"
                                class="action-menu-item !text-indigo-700 dark:!text-indigo-300 disabled:opacity-50">
                            <i data-lucide="sparkles" class="w-3.5 h-3.5 shrink-0" aria-hidden="true"></i>
                            <span x-text="resyncing ? 'Menyinkronkan...' : 'Sinkron Ulang dari Berkas'"></span>
                        </button>
                    </div>
                </template>
            </x-action-menu>
        </div>
    </div>

    <!-- Stepper Waterfall Pabean & Tracking Dokumen Terpadu -->
    @include('bc20.components.waterfall_stepper', [
        'activeStage' => 4,
        'bc20' => $bc30,
        'bc30' => $bc30,
        'shipment' => $shipment,
    ])

    @if($isReadOnly)
        <div class="p-4 rounded-2xl bg-amber-50/90 dark:bg-amber-950/40 border border-amber-300/80 dark:border-amber-800/60 text-amber-950 dark:text-amber-200 text-xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="lock" class="w-5 h-5 text-amber-600 shrink-0"></i>
                <div>
                    <strong class="font-bold text-sm">Mode Inspeksi &amp; Arsip Dokumen Pabean (Read-Only)</strong>
                    <p class="text-[11px] text-amber-800 dark:text-amber-300 mt-0.5">Dokumen telah berstatus Billing / Respon Resmi NPE di CEISA DJBC. Seluruh 9 tahapan PEB dan berkas dokumen dapat ditinjau transparan.</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-amber-200/80 dark:bg-amber-900/60 font-bold font-mono text-[11px] shrink-0">Terkunci Fiskal</span>
        </div>
    @elseif($isBillingLocked && $isFromCeisaPull)
        <div class="p-4 rounded-2xl bg-sky-50/90 dark:bg-sky-950/40 border border-sky-300/80 dark:border-sky-800/60 text-sky-950 dark:text-sky-200 text-xs flex items-center justify-between gap-3">
            <div class="flex items-center gap-3">
                <i data-lucide="info" class="w-5 h-5 text-[#0284c7] shrink-0"></i>
                <div>
                    <strong class="font-bold text-sm">Data Hasil Tarikan CEISA 4.0 - Mode Penyesuaian Operasional</strong>
                    <p class="text-[11px] text-sky-800 dark:text-sky-300 mt-0.5">Dokumen ditarik dari CEISA DJBC. Anda dapat melengkapi rincian kontainer, kemasan, dan berkas fisik di GENIE.</p>
                </div>
            </div>
            <span class="px-2.5 py-1 rounded-lg bg-sky-200/80 dark:bg-sky-900/60 font-bold font-mono text-[11px] shrink-0">Data Tarikan CEISA</span>
        </div>
    @elseif(!$isDraft)
        <div class="p-3.5 rounded-2xl bg-amber-50/90 dark:bg-amber-950/40 border border-amber-300/80 dark:border-amber-800/60 text-amber-950 dark:text-amber-200 text-xs flex items-center gap-3">
            <i data-lucide="shield-alert" class="w-4 h-4 text-amber-600 shrink-0"></i>
            <span><strong>Mode Revisi Pasca-Kirim CEISA (v{{ $bc30->version_number ?? 1 }}):</strong> Perubahan akan dicatat pada Riwayat Versi &amp; Audit Trail serta mereset validasi skema untuk pengecekan ulang.</span>
        </div>
    @endif

    {{-- Tarik Data Paralel CEISA 4.0 via Nomor Aju (Di Luar Form Utama Wizard) --}}
    @include('bc20.components.ceisa_parallel_pull_control', [
        'doc' => $bc30,
        'shipment' => $shipment ?? null,
        'docLabel' => 'BC 3.0 (PEB)',
        'pullRoute' => route('bc30.pull-ceisa', $bc30->id),
    ])

    <!-- Main Split-Screen Workspace -->
    <form action="{{ route('bc30.update', $bc30->id) }}" method="POST" id="bc30WizardForm" @submit="prepareFormSubmit($event)">
        @csrf
        @method('PUT')
        <input type="hidden" name="wizard_payload" x-ref="wizardPayloadInput">

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-5 items-start">
            <!-- LEFT PANE: LIVE DOCUMENT PREVIEW (Full Parity with BC 2.0 PDF.js Controls) -->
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

                    <!-- Preview Navigation, Selector & PDF.js Zoom/Rotate Controls -->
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

                        <!-- PDF Multi-Page & Zoom/Rotate Controls (Canvas Mode) -->
                        <template x-if="activePreviewFile && !activePreviewFile.is_image && activePreviewFile.is_previewable && pdfMode === 'canvas'">
                            <div class="flex items-center gap-1">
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
                                <p class="text-[11px] text-slate-400 max-w-xs mx-auto">Unggah Invoice, Packing List, B/L, atau Draft PEB pada tab Dokumen untuk langsung melihat preview.</p>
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
                                <div x-show="pdfLoading" class="absolute inset-0 bg-white/85 dark:bg-[#1C1C1E]/85 flex flex-col items-center justify-center gap-2.5 z-20">
                                    <div class="w-6 h-6 border-2 border-[#0284c7] border-t-transparent rounded-full animate-spin"></div>
                                    <span class="text-xs font-semibold text-slate-700 dark:text-slate-200">Memuat halaman PDF...</span>
                                </div>

                                <div x-show="pdfError" class="p-3 bg-amber-50 dark:bg-amber-950/40 border-b border-amber-200 dark:border-amber-800 text-amber-800 dark:text-amber-200 text-xs flex items-center justify-between gap-2">
                                    <span x-text="pdfError"></span>
                                    <button type="button" @click="pdfMode = 'native'" class="font-bold underline cursor-pointer">Beralih ke Embed</button>
                                </div>

                                <div class="flex-1 overflow-auto p-3 flex flex-col items-center justify-start bg-slate-200/50 dark:bg-black/40">
                                    <div class="relative inline-block rounded-lg bg-white dark:bg-[#1C1C1E] my-auto shrink-0 border border-black/10 dark:border-white/10">
                                        <canvas id="bc30PdfCanvas" class="block rounded-lg"></canvas>
                                        <div id="bc30PdfHighlightLayer" class="pointer-events-none absolute inset-0 overflow-hidden rounded-lg"></div>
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
                                <div class="px-3 py-1.5 bg-slate-50 dark:bg-white/[0.04] border-t border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between text-[11px] text-slate-500">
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
                                <p class="text-xs font-semibold text-slate-700 dark:text-slate-200" x-text="'Format ' + (activePreviewFile.ext || '') + ' tidak didukung untuk preview langsung.'"></p>
                                <a :href="activePreviewFile.download_url" class="btn-apple-filled text-xs px-4 py-2 inline-flex items-center gap-1.5 whitespace-nowrap">
                                    <i data-lucide="download" class="w-3.5 h-3.5 shrink-0"></i>
                                    <span>Unduh Berkas</span>
                                </a>
                            </div>
                        </template>
                    </div>
                </div>
            </div>

            <!-- RIGHT PANE: 9-STAGE WIZARD FORM / EDITABLE PDF PREVIEW -->
            <div :class="showPreview ? 'lg:col-span-7 min-w-0' : 'lg:col-span-12 min-w-0'" class="space-y-4">
                <div x-show="editorMode === 'pdf'" x-cloak>
                    @include('bc30.wizard._pdf_editable_preview')
                </div>

                <div x-show="editorMode === 'wizard'" class="space-y-4">
                    <!-- 9-Stage Horizontal Stepper (Parity with BC 2.0) -->
                    <div class="bg-white dark:bg-[#1C1C1E] rounded-2xl p-2 border border-black/[0.06] dark:border-white/[0.08] flex items-center justify-between gap-2">
                        <div class="overflow-x-auto flex-1 min-w-0">
                            <div class="flex items-center gap-1 min-w-max">
                                <template x-for="s in steps" :key="s.id">
                                    <button type="button" @click="setStep(s.id)"
                                            :class="activeStep === s.id
                                                ? 'bg-[#0284c7]/10 border-[#0284c7]/40 text-[#0284c7] font-bold'
                                                : 'border-transparent text-slate-600 dark:text-slate-300 hover:bg-slate-50 dark:hover:bg-white/[0.04] font-medium'"
                                            class="px-3 py-2 rounded-xl border text-xs flex items-center gap-2 transition-colors whitespace-nowrap cursor-pointer">
                                        <span :class="activeStep === s.id
                                                ? 'bg-[#0284c7] text-white border-[#0284c7]'
                                                : (isStepComplete(s.id) ? 'bg-emerald-50 dark:bg-emerald-950/50 border-emerald-500 text-emerald-600 dark:text-emerald-400' : 'bg-slate-100 dark:bg-white/10 border-slate-300 dark:border-white/20 text-slate-500')"
                                              class="w-5 h-5 rounded-full border text-[11px] font-bold flex items-center justify-center shrink-0">
                                            <span x-show="isStepComplete(s.id) && activeStep !== s.id">&check;</span>
                                            <span x-show="!isStepComplete(s.id) || activeStep === s.id" x-text="s.id"></span>
                                        </span>
                                        <span x-text="s.label"></span>
                                    </button>
                                </template>
                            </div>
                        </div>
                        <template x-if="!isReadOnly && stepScopeMap[activeStep]">
                            <button type="button"
                                    @click="resyncExtraction(stepScopeMap[activeStep])"
                                    :disabled="resyncing"
                                    title="Sinkronkan ulang hanya tab aktif ini dari berkas tersimpan tanpa mengubah tab lain"
                                    class="shrink-0 px-3 py-2 rounded-xl border border-indigo-200 dark:border-indigo-800/70 bg-indigo-50/80 dark:bg-indigo-950/40 hover:bg-indigo-100 dark:hover:bg-indigo-900/50 text-indigo-700 dark:text-indigo-300 text-[11px] font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer disabled:opacity-50">
                                <i data-lucide="refresh-cw" class="w-3.5 h-3.5 shrink-0" :class="resyncing ? 'animate-spin' : ''"></i>
                                <span x-text="resyncing ? 'Menyinkronkan...' : 'Sinkron Tab Ini'"></span>
                            </button>
                        </template>
                    </div>

                    <div x-show="activeStep === 1" x-cloak>@include('bc30.wizard._stage_header')</div>
                    <div x-show="activeStep === 2" x-cloak>@include('bc30.wizard._stage_entitas')</div>
                    <div x-show="activeStep === 3" x-cloak>@include('bc30.wizard._stage_dokumen')</div>
                    <div x-show="activeStep === 4" x-cloak>@include('bc30.wizard._stage_pengangkut')</div>
                    <div x-show="activeStep === 5" x-cloak>@include('bc30.wizard._stage_kemasan')</div>
                    <div x-show="activeStep === 6" x-cloak>@include('bc30.wizard._stage_transaksi')</div>
                    <div x-show="activeStep === 7" x-cloak>@include('bc30.wizard._stage_barang')</div>
                    <div x-show="activeStep === 8" x-cloak>@include('bc30.wizard._stage_pungutan')</div>
                    <div x-show="activeStep === 9" x-cloak>@include('bc30.wizard._stage_pernyataan')</div>
                </div>
            </div>
        </div>

        <!-- Sticky Bottom Wizard Navigation Bar (Full-Width Fixed Bar - Parity with BC 2.0) -->
        <div class="app-fixed-bar fixed bottom-0 inset-x-0 z-30 bg-white dark:bg-[#1C1C1E] border-t border-black/[0.08] dark:border-white/[0.1] py-3 transition-[padding] duration-250 ease-out">
            <div class="w-full px-4 sm:px-6 lg:px-8 flex flex-wrap items-center justify-between gap-3 text-xs">
                <!-- Left: Stage Status & Quick Jump Dots -->
                <div class="flex items-center gap-3">
                    <div class="flex items-center gap-2">
                        <span class="px-2.5 py-1 rounded-lg bg-[#0284c7] text-white font-bold font-mono text-[11px] whitespace-nowrap"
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
                            <i data-lucide="check" class="w-3.5 h-3.5 shrink-0"></i>
                            <span x-text="saveToast.message"></span>
                        </span>
                    </template>
                </div>

                <!-- Right: Action & Navigation Buttons (Exact BC 2.0 Order & Sizing) -->
                <div class="flex flex-wrap items-center gap-2">
                    <button type="button" @click="togglePreview()"
                            :class="showPreview ? 'bg-[#0284c7]/10 text-[#0284c7] border-[#0284c7]/30' : 'border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-slate-700 dark:text-slate-200'"
                            class="h-9 px-3.5 rounded-xl border text-xs font-semibold inline-flex items-center gap-1.5 whitespace-nowrap transition-colors cursor-pointer">
                        <i data-lucide="panel-left" class="w-3.5 h-3.5 shrink-0"></i>
                        <span x-text="showPreview ? 'Tutup PDF' : 'Buka PDF (' + previewFiles.length + ')'"></span>
                    </button>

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

                    <button type="button" @click="prevStep()" :disabled="activeStep <= 1"
                            class="h-9 px-4 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] text-xs font-semibold text-slate-700 dark:text-slate-200 disabled:opacity-40 inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer">
                        <i data-lucide="chevron-left" class="w-4 h-4 shrink-0"></i>
                        <span>Sebelumnya</span>
                    </button>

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
                        <a href="{{ route('bc30.show', $bc30->id) }}"
                           class="h-9 px-5 rounded-xl bg-slate-800 hover:bg-slate-900 text-white text-xs font-bold inline-flex items-center gap-1.5 whitespace-nowrap cursor-pointer transition-colors">
                            <i data-lucide="arrow-left" class="w-4 h-4 shrink-0"></i>
                            <span>Selesai Meninjau (Kembali)</span>
                        </a>
                    </template>
                </div>
            </div>
        </div>
    </form>

    <!-- Modal Form Barang Ekspor (Dilengkapi Lookup BTKI, Lartas, Dana Sawit, & Penautan Dokumen) -->
    <div x-show="barangModalOpen"
         x-cloak
         @keydown.escape.window="barangModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc30-barang-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="barangModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-4xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <h3 id="bc30-barang-modal-title" class="font-bold text-sm text-slate-900 dark:text-white" x-text="editingBarangIndex !== null ? 'Edit Komoditas Barang Ekspor' : 'Tambah Komoditas Barang Ekspor'"></h3>
                <button type="button" @click="barangModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-700 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-5 h-5"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">

            <div class="space-y-3 text-xs">
                <div class="grid grid-cols-1 sm:grid-cols-3 gap-3">
                    <div class="relative" @click.outside="modalHsOpen = false">
                        <label for="bc30_brg_hs_code" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Pos Tarif (HS 8-Digit) <span class="text-rose-500">*</span></label>
                        <div class="flex gap-1.5">
                            <input id="bc30_brg_hs_code" type="text" x-model="barangForm.hs_code"
                                   @input.debounce.200ms="searchModalHs(false)"
                                   @focus="if(!modalHsResults.length && (barangForm.hs_code || barangForm.uraian)) searchModalHs(true)"
                                   placeholder="8-digit HS Code / cari"
                                   class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                            <button type="button" @click="searchModalHs(true)" class="px-2.5 py-2 rounded-xl bg-sky-50 dark:bg-sky-950/50 hover:bg-sky-100 text-[#0284c7] font-bold cursor-pointer">List</button>
                            <button type="button" @click="lookupHsForModal()" class="px-2.5 py-2 rounded-xl bg-slate-100 dark:bg-white/10 hover:bg-slate-200 text-slate-700 dark:text-slate-200 font-bold cursor-pointer">Cek</button>
                        </div>
                        <div x-show="modalHsOpen" x-cloak
                             class="absolute left-0 right-0 sm:w-[420px] mt-1 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] shadow-xl max-h-60 overflow-y-auto z-[210] divide-y divide-slate-100 dark:divide-white/[0.06]">
                            <div class="px-3 py-1.5 bg-slate-50 dark:bg-white/[0.04] flex items-center justify-between text-[11px] text-slate-500">
                                <span x-text="modalHsLoading ? 'Mencari BTKI...' : ('Hasil BTKI (' + modalHsResults.length + ')')"></span>
                                <button type="button" @click="modalHsOpen = false" class="text-slate-400 hover:text-slate-700 dark:hover:text-white font-bold cursor-pointer">Tutup</button>
                            </div>
                            <template x-for="hsItem in modalHsResults" :key="hsItem.code">
                                <button type="button" @click="selectModalHsItem(hsItem)"
                                        class="w-full text-left px-3 py-2 hover:bg-sky-50 dark:hover:bg-sky-950/40 transition-colors cursor-pointer">
                                    <div class="flex items-center justify-between gap-2">
                                        <span class="font-mono font-bold text-xs text-[#0284c7]" x-text="hsItem.clean_code || hsItem.code"></span>
                                        <span class="px-1.5 py-0.5 rounded text-[11px] font-bold"
                                              :class="hsItem.has_lartas ? 'bg-amber-100 text-amber-800 dark:bg-amber-950/60 dark:text-amber-300' : 'bg-emerald-50 text-emerald-700 dark:bg-emerald-950/40 dark:text-emerald-300'"
                                              x-text="hsItem.has_lartas ? 'LARTAS' : 'NON'"></span>
                                    </div>
                                    <div class="text-[11px] text-slate-700 dark:text-slate-200 line-clamp-2 mt-0.5" x-text="hsItem.description"></div>
                                </button>
                            </template>
                        </div>
                        <div x-show="barangForm.hs_info" class="text-[11px] text-[#0284c7] mt-1 font-medium" x-text="barangForm.hs_info"></div>
                    </div>
                    <div>
                        <label for="bc30_brg_tarif_bk" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Tarif Bea Keluar (%)</label>
                        <input id="bc30_brg_tarif_bk" type="number" step="any" x-model.number="barangForm.tarif_bk" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="bc30_brg_dana_sawit" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Dana Sawit (IDR)</label>
                        <input id="bc30_brg_dana_sawit" type="number" step="any" x-model.number="barangForm.nilai_dana_sawit" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                </div>

                <div>
                    <label for="bc30_brg_uraian" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Uraian Barang Ekspor <span class="text-rose-500">*</span></label>
                    <input id="bc30_brg_uraian" type="text" x-model="barangForm.uraian" placeholder="Uraian komoditas barang ekspor" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-semibold">
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label for="bc30_brg_merk" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Merek</label>
                        <input id="bc30_brg_merk" type="text" x-model="barangForm.merk" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase">
                    </div>
                    <div>
                        <label for="bc30_brg_daerah_asal" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Daerah Asal</label>
                        <input id="bc30_brg_daerah_asal" type="text" x-model="barangForm.daerah_asal" placeholder="3171" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="bc30_brg_lartas" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Status Lartas Ekspor</label>
                        <select id="bc30_brg_lartas" x-model="barangForm.pernyataan_lartas" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white">
                            <option value="T">T - Bebas Lartas</option>
                            <option value="Y">Y - Wajib Lartas Ekspor</option>
                        </select>
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label for="bc30_brg_jumlah" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Satuan <span class="text-rose-500">*</span></label>
                        <input id="bc30_brg_jumlah" type="number" step="any" x-model.number="barangForm.jumlah" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="bc30_brg_satuan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Kode Satuan (CEISA 4.0)</label>
                        @php
                            $bc30SatuanLabels = $refOptions['satuan_labels'] ?? \App\Models\CeisaReference::satuanOptionsWithCipl();
                        @endphp
                        <select id="bc30_brg_satuan" x-model="barangForm.satuan" @change="barangForm.satuan_cipl = ''" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                            @foreach($bc30SatuanLabels as $satCode => $satLabel)
                                <option value="{{ $satCode }}">{{ $satLabel }}</option>
                            @endforeach
                            <template x-for="[code, label] in extraOptions('satuan_labels', @js(array_keys($bc30SatuanLabels ?? [])))" :key="'b30sat-' + code">
                                <option :value="code" x-text="label"></option>
                            </template>
                            <template x-if="barangForm.satuan && !(refOptions.satuan_labels || {})[barangForm.satuan]">
                                <option :value="barangForm.satuan" x-text="barangForm.satuan"></option>
                            </template>
                        </select>
                        <p x-show="getCiplUnitHint(barangForm)" class="text-[11px] text-slate-400 mt-1 font-mono"
                           x-text="'Padanan CIPL: ' + getCiplUnitHint(barangForm)"></p>
                    </div>
                    <div>
                        <label for="bc30_brg_netto" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Berat Netto (KG)</label>
                        <input id="bc30_brg_netto" type="number" step="any" x-model.number="barangForm.netto" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                </div>

                <div class="grid grid-cols-3 gap-3">
                    <div>
                        <label for="bc30_brg_jml_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jumlah Kemasan</label>
                        <input id="bc30_brg_jml_kemasan" type="number" step="any" x-model.number="barangForm.jumlah_kemasan" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono">
                    </div>
                    <div>
                        <label for="bc30_brg_kemasan" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Jenis Kemasan</label>
                        <input id="bc30_brg_kemasan" type="text" x-model="barangForm.kemasan" placeholder="PK, BG, CT" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white uppercase font-mono font-bold">
                    </div>
                    <div>
                        <label for="bc30_brg_fob" class="block font-semibold text-slate-700 dark:text-slate-300 mb-1">Nilai FOB Barang</label>
                        <input id="bc30_brg_fob" type="number" step="any" x-model.number="barangForm.fob" class="w-full px-3 py-2 rounded-xl border border-slate-200 dark:border-white/15 bg-white dark:bg-[#2C2C2E] dark:text-white font-mono font-bold">
                    </div>
                </div>

                <!-- Tautkan Dokumen Izin / Pelengkap -->
                <div x-show="w.dokumen && w.dokumen.length > 0" class="p-3 rounded-xl bg-slate-50 dark:bg-white/[0.04] border border-black/[0.05] dark:border-white/10 space-y-2">
                    <div class="flex items-center justify-between">
                        <span id="bc30_brg_dok_link_label" class="font-bold text-slate-700 dark:text-slate-200">Tautkan Dokumen Pelengkap / Izin Ekspor (Opsional)</span>
                        <span class="text-[11px] text-slate-400" x-text="(barangForm.barang_dokumen?.length || 0) + ' dokumen tertaut'"></span>
                    </div>
                    <div role="group" aria-labelledby="bc30_brg_dok_link_label" class="flex flex-wrap gap-1.5 max-h-24 overflow-y-auto">
                        <template x-for="dok in w.dokumen" :key="dok.seriDokumen">
                            <button type="button" @click="toggleBarangDocLink(dok.seriDokumen)"
                                    :class="isBarangDocLinked(dok.seriDokumen) ? 'bg-[#0284c7] text-white border-[#0284c7]' : 'bg-white dark:bg-[#1C1C1E] text-slate-700 dark:text-slate-300 border-slate-200 dark:border-white/15'"
                                    class="px-2.5 py-1 rounded-lg border text-[11px] font-mono font-semibold cursor-pointer">
                                <span x-text="'#' + dok.seriDokumen + ' [' + dok.kodeDokumen + '] ' + (dok.nomorDokumen || '-')"></span>
                            </button>
                        </template>
                    </div>
                </div>
            </div>

            <div class="flex items-center justify-end gap-2 pt-3 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="barangModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">
                    Batal
                </button>
                <button type="button" @click="saveBarangModal()" class="btn-apple-filled !h-10 !px-5 !text-xs">
                    Simpan Barang
                </button>
            </div>
            </div>
        </div>
    </div>

    <!-- Modal Paste Excel / CSV Multi-Barang Ekspor -->
    <div x-show="csvImportModalOpen"
         x-cloak
         @keydown.escape.window="csvImportModalOpen = false"
         role="dialog"
         aria-modal="true"
         aria-labelledby="bc30-csv-modal-title"
         class="fixed inset-0 z-[200] flex items-end sm:items-center justify-center p-0 sm:p-6">
        <div @click="csvImportModalOpen = false" class="fixed inset-0 bg-black/60 dark:bg-black/75"></div>
        <div class="relative z-10 w-full sm:max-w-[94vw] lg:max-w-3xl max-h-[96vh] sm:max-h-[90vh] bg-white dark:bg-[#1C1C1E] rounded-t-[28px] sm:rounded-[24px] border border-black/10 dark:border-white/10 shadow-2xl text-xs flex flex-col overflow-hidden">
            <div class="sm:hidden pt-3 pb-1 flex justify-center shrink-0">
                <span class="w-10 h-1.5 rounded-full bg-slate-300 dark:bg-white/20"></span>
            </div>
            <div class="px-5 sm:px-6 py-4 flex items-center justify-between border-b border-black/[0.06] dark:border-white/[0.08] shrink-0">
                <div class="min-w-0">
                    <h4 id="bc30-csv-modal-title" class="font-bold text-sm text-slate-900 dark:text-white truncate">Import Massal Barang Ekspor (Paste Excel / CSV)</h4>
                    <p class="text-[11px] text-slate-500 dark:text-slate-400 truncate">Tempel baris dari Excel (Tab) atau titik koma (;) dengan format: <code>HS_CODE;URAIAN;JUMLAH;SATUAN;NETTO;FOB;TARIF_BK</code></p>
                </div>
                <button type="button" @click="csvImportModalOpen = false" aria-label="Tutup" class="w-10 h-10 rounded-xl text-slate-400 hover:text-slate-800 dark:hover:text-white hover:bg-slate-100 dark:hover:bg-white/10 flex items-center justify-center shrink-0 cursor-pointer">
                    <i data-lucide="x" class="w-4 h-4"></i>
                </button>
            </div>
            <div class="p-5 sm:p-6 space-y-4 overflow-y-auto flex-1 pb-24 sm:pb-6">
            <textarea x-model="csvImportText" rows="7"
                      aria-label="Data CSV / Excel Multi-Barang Ekspor"
                      placeholder="09012110;KOPI ARABIKA SANGRAI;1000;KGM;1000;12500;0"
                      class="w-full p-3 rounded-xl border border-slate-200 dark:border-white/15 bg-slate-50 dark:bg-[#2C2C2E] dark:text-white font-mono text-xs"></textarea>
            <div class="flex justify-end gap-2 pt-2 border-t border-black/[0.06] dark:border-white/[0.08]">
                <button type="button" @click="csvImportModalOpen = false" class="btn-apple-gray !h-10 !px-4 !text-xs">Batal</button>
                <button type="button" @click="importCsvBarang()" class="btn-apple-filled !h-10 !px-5 !text-xs cursor-pointer">Impor ke Daftar Barang</button>
            </div>
            </div>
        </div>
    </div>
</div>

@include('core.components.portal_share_modal')

@push('scripts')
<script>
    if (window.pdfjsLib && !window.pdfjsLib.GlobalWorkerOptions.workerSrc) {
        window.pdfjsLib.GlobalWorkerOptions.workerSrc = "{{ asset('vendor/pdfjs/pdf.worker.min.js') }}";
    }
</script>
@endpush
@endsection

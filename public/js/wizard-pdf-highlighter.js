(function (global) {
    'use strict';

    const PORT_NAME_ALIASES = {
        CNCAN: ['NANSHA', 'GUANGZHOU', 'CAN'],
        CNNSH: ['NANSHA', 'GUANGZHOU'],
        CNYTN: ['YANTIAN', 'SHENZHEN'],
        CNSHA: ['SHANGHAI'],
        CNNGB: ['NINGBO'],
        CNTAO: ['QINGDAO'],
        CNXMN: ['XIAMEN'],
        CNTXG: ['TIANJIN', 'XINGANG'],
        CNDLC: ['DALIAN'],
        CNHKG: ['HONG KONG', 'HONGKONG'],
        HKHKG: ['HONG KONG', 'HONGKONG'],
        IDTPP: ['JAKARTA', 'TANJUNG PRIOK'],
        IDJKT: ['JAKARTA'],
        IDSUB: ['SURABAYA', 'TANJUNG PERAK'],
        IDSRG: ['SEMARANG', 'TANJUNG EMAS'],
        IDBLW: ['BELAWAN', 'MEDAN'],
        IDMAK: ['MAKASSAR'],
        IDBTH: ['BATAM', 'BATU AMPAR'],
        IDCGK: ['SOEKARNO', 'JAKARTA'],
        SGSIN: ['SINGAPORE'],
        MYPKG: ['PORT KLANG', 'KLANG'],
        JPTYO: ['TOKYO'],
        JPYOK: ['YOKOHAMA'],
        JPOSA: ['OSAKA'],
        KRPUS: ['BUSAN', 'PUSAN'],
        TWKHH: ['KAOHSIUNG'],
        TWKEL: ['KEELUNG'],
    };

    const CURRENCY_ALIASES = {
        CNY: ['CNY', 'RMB', '¥'],
        RMB: ['RMB', 'CNY', '¥'],
        USD: ['USD', 'US$'],
        EUR: ['EUR', '€'],
        JPY: ['JPY', '円', '¥'],
        GBP: ['GBP', '£'],
        SGD: ['SGD', 'S$'],
        KRW: ['KRW', '₩'],
        IDR: ['IDR', 'Rp'],
    };

    const MONTH_NAMES = [
        'JAN', 'FEB', 'MAR', 'APR', 'MAY', 'JUN',
        'JUL', 'AUG', 'SEP', 'OCT', 'NOV', 'DEC',
    ];

    const MONTH_FULL_NAMES = [
        'JANUARY', 'FEBRUARY', 'MARCH', 'APRIL', 'MAY', 'JUNE',
        'JULY', 'AUGUST', 'SEPTEMBER', 'OCTOBER', 'NOVEMBER', 'DECEMBER',
    ];

    const STEP_SLOT_PRIORITIES = {
        bc20: {
            1: ['BL_AWB', 'INVOICE', 'PACKING_LIST', 'COO_FORME'],
            2: ['INVOICE', 'BL_AWB', 'COO_FORME', 'PACKING_LIST'],
            3: ['COO_FORME', 'BL_AWB', 'INVOICE', 'PACKING_LIST'],
            4: ['BL_AWB', 'BOOKING_RECEIPT', 'COO_FORME', 'INVOICE'],
            5: ['BL_AWB', 'PACKING_LIST', 'INVOICE'],
            6: ['INVOICE', 'PACKING_LIST', 'BL_AWB'],
            7: ['INVOICE', 'PACKING_LIST', 'COO_FORME'],
            8: ['INVOICE', 'COO_FORME', 'BL_AWB'],
            9: ['BL_AWB', 'INVOICE', 'COO_FORME'],
        },
        bc30: {
            1: ['BL_AWB', 'INVOICE', 'PACKING_LIST', 'COO_FORME'],
            2: ['INVOICE', 'BL_AWB', 'COO_FORME', 'PACKING_LIST'],
            3: ['COO_FORME', 'BL_AWB', 'INVOICE', 'PACKING_LIST'],
            4: ['BL_AWB', 'BOOKING_RECEIPT', 'INVOICE'],
            5: ['BL_AWB', 'PACKING_LIST', 'INVOICE'],
            6: ['INVOICE', 'PACKING_LIST', 'BL_AWB'],
            7: ['INVOICE', 'PACKING_LIST', 'COO_FORME'],
            8: ['INVOICE', 'COO_FORME', 'BL_AWB'],
            9: ['BL_AWB', 'INVOICE', 'COO_FORME'],
        },
    };

    function normalizeDocSlot(file) {
        if (!file) return 'ETC';
        const raw = String(file.jenis_dokumen || '').toUpperCase().trim();
        if (raw === 'BL' || raw === 'BL_AWB' || raw === 'AWB') return 'BL_AWB';
        if (raw === 'INV' || raw === 'INVOICE') return 'INVOICE';
        if (raw === 'PL' || raw === 'PACKING_LIST') return 'PACKING_LIST';
        if (raw === 'COO' || raw === 'COO_FORME' || raw === 'SKA' || raw === 'FORME') return 'COO_FORME';
        if (raw === 'INS' || raw === 'INSURANCE') return 'INSURANCE';
        if (raw === 'BOOKING_RECEIPT') return 'BOOKING_RECEIPT';

        const fname = String(file.nama_file || '').toUpperCase();
        if (/(^|[\s_\-\/])(BL|B\/L|AWB|MAWB|HAWB)([\s_\-\.]|$)/.test(fname) || fname.includes('BILL OF LADING')) return 'BL_AWB';
        if (/(^|[\s_\-\/])(CI|INV|INVOICE)([\s_\-\.]|$)/.test(fname)) return 'INVOICE';
        if (/(^|[\s_\-\/])(PL|PKL|PACKING)([\s_\-\.]|$)/.test(fname)) return 'PACKING_LIST';
        if (/(^|[\s_\-\/])(FE|FD|FA|COO|SKA|FORM[\s_\-]?E)([\s_\-\.]|$)/.test(fname)) return 'COO_FORME';
        return raw || 'ETC';
    }

    function pickPreviewIndexForStep(previewFiles, stepId, currentIndex, mode) {
        if (!Array.isArray(previewFiles) || previewFiles.length === 0) return -1;
        const m = mode === 'bc30' ? 'bc30' : 'bc20';
        const prios = (STEP_SLOT_PRIORITIES[m] && STEP_SLOT_PRIORITIES[m][stepId]) || ['BL_AWB', 'INVOICE', 'PACKING_LIST', 'COO_FORME'];

        // Cari prioritas tertinggi yang tersedia di previewFiles
        let bestPrioRank = 999;
        let bestIdx = -1;
        previewFiles.forEach((pf, idx) => {
            const slot = normalizeDocSlot(pf);
            const rank = prios.indexOf(slot);
            if (rank !== -1 && rank < bestPrioRank) {
                bestPrioRank = rank;
                bestIdx = idx;
            }
        });

        // Jika dokumen saat ini sudah memiliki tipe yang sama dengan prioritas terbaik, pertahankan agar tidak flicker
        if (currentIndex >= 0 && currentIndex < previewFiles.length && bestPrioRank < 999) {
            const currentSlot = normalizeDocSlot(previewFiles[currentIndex]);
            if (currentSlot === prios[bestPrioRank]) {
                return currentIndex;
            }
        }

        // Khusus Tab 3 (Dokumen): bila currentIndex valid & berupa salah satu dokumen pelengkap utama, pertahankan pilihan user
        if (stepId === 3 && currentIndex >= 0 && currentIndex < previewFiles.length) {
            const curSlot = normalizeDocSlot(previewFiles[currentIndex]);
            if (prios.includes(curSlot)) {
                return currentIndex;
            }
        }

        return bestIdx !== -1 ? bestIdx : (currentIndex >= 0 && currentIndex < previewFiles.length ? currentIndex : 0);
    }

    function addUniqueTerm(list, label, patterns, primary) {
        const cleaned = [];
        (Array.isArray(patterns) ? patterns : [patterns]).forEach((p) => {
            const s = String(p || '').trim();
            if (s.length >= 2) {
                cleaned.push(s);
            }
        });
        if (cleaned.length === 0) return;
        const existing = list.find((t) => t.label === label);
        if (existing) {
            cleaned.forEach((c) => {
                if (!existing.patterns.includes(c)) existing.patterns.push(c);
            });
            if (primary) existing.primary = true;
            return;
        }
        list.push({
            label: label,
            patterns: Array.from(new Set(cleaned)),
            primary: Boolean(primary),
        });
    }

    function formatNumberWithCommas(intStr, sep) {
        return intStr.replace(/\B(?=(\d{3})+(?!\d))/g, sep);
    }

    function buildNumericVariants(numVal, options) {
        const opts = options || {};
        const n = Number(numVal);
        if (!Number.isFinite(n) || n <= 0) return [];

        const variants = new Set();
        const isWhole = Math.abs(n - Math.round(n)) < 1e-6;
        if (isWhole) {
            const intStr = String(Math.round(n));
            if (intStr.length >= (opts.allowShort ? 1 : 3)) {
                variants.add(intStr);
                if (intStr.length >= 4) {
                    variants.add(formatNumberWithCommas(intStr, ','));
                    variants.add(formatNumberWithCommas(intStr, '.'));
                    variants.add(formatNumberWithCommas(intStr, ',') + '.00');
                    variants.add(formatNumberWithCommas(intStr, ',') + '.000');
                    variants.add(formatNumberWithCommas(intStr, '.') + ',00');
                }
                variants.add(intStr + ',00');
                variants.add(intStr + '.00');
            }
        } else {
            const dec2 = n.toFixed(2);
            const [iPart2, dPart2] = dec2.split('.');
            variants.add(dec2);
            variants.add(iPart2 + ',' + dPart2);
            variants.add(formatNumberWithCommas(iPart2, ',') + '.' + dPart2);
            variants.add(formatNumberWithCommas(iPart2, '.') + ',' + dPart2);

            const trimmed3 = String(Number(n.toFixed(3)));
            if (trimmed3.includes('.')) {
                const [iPart3, dPart3] = trimmed3.split('.');
                variants.add(iPart3 + '.' + dPart3);
                variants.add(iPart3 + ',' + dPart3);
                // Dukungan format 3-desimal seperti "7,920" di Invoice/PL untuk 7.92
                if (dPart3.length === 2) {
                    variants.add(iPart3 + ',' + dPart3 + '0');
                    variants.add(iPart3 + '.' + dPart3 + '0');
                }
                if (iPart3.length >= 4) {
                    variants.add(formatNumberWithCommas(iPart3, ',') + '.' + dPart3);
                    variants.add(formatNumberWithCommas(iPart3, '.') + ',' + dPart3);
                }
            }
        }
        return Array.from(variants);
    }

    function buildDateVariants(isoDate) {
        const s = String(isoDate || '').trim();
        const m = s.match(/^(\d{4})-(\d{2})-(\d{2})$/);
        if (!m) return s ? [s] : [];
        const y = m[1];
        const mo = parseInt(m[2], 10);
        const da = parseInt(m[3], 10);
        if (mo < 1 || mo > 12 || da < 1 || da > 31) return [s];

        const monShort = MONTH_NAMES[mo - 1];
        const monFull = MONTH_FULL_NAMES[mo - 1];
        const dPad = m[3];
        const dNoPad = String(da);

        return [
            s,
            `${monShort}. ${dPad}, ${y}`,
            `${monShort} ${dPad}, ${y}`,
            `${monShort}.${dPad},${y}`,
            `${monShort}. ${dNoPad}, ${y}`,
            `${monShort} ${dNoPad}, ${y}`,
            `${monFull} ${dPad}, ${y}`,
            `${monFull} ${dNoPad}, ${y}`,
            `${dPad} ${monShort} ${y}`,
            `${dNoPad} ${monShort} ${y}`,
            `${dPad}/${m[2]}/${y}`,
            `${dPad}-${m[2]}-${y}`,
        ];
    }

    function buildNpwpVariants(npwp) {
        const digits = String(npwp || '').replace(/\D/g, '');
        if (!digits) return [];
        const out = [digits];
        if (digits.length === 16) {
            out.push(`${digits.slice(0, 4)} ${digits.slice(4, 8)} ${digits.slice(8, 12)} ${digits.slice(12, 16)}`);
        }
        if (digits.length === 15) {
            out.push(`${digits.slice(0, 2)}.${digits.slice(2, 5)}.${digits.slice(5, 8)}.${digits.slice(8, 9)}-${digits.slice(9, 12)}.${digits.slice(12, 15)}`);
        }
        return out;
    }

    function buildBlNumberVariants(blNum) {
        const s = String(blNum || '').trim().toUpperCase();
        if (!s) return [];
        const out = [s];
        const noScac = s.replace(/^[A-Z]{4}(?=\d{6,})/, '');
        if (noScac !== s && noScac.length >= 6) {
            out.push(noScac);
        }
        return out;
    }

    function buildPortPatterns(code) {
        const c = String(code || '').toUpperCase().trim();
        if (!c) return [];
        const list = [c];
        if (PORT_NAME_ALIASES[c]) {
            PORT_NAME_ALIASES[c].forEach((n) => list.push(n));
        }
        return list;
    }

    function firstSignificantLine(text) {
        const lines = String(text || '')
            .split(/\r?\n/)
            .map((l) => l.trim())
            .filter((l) => l.length >= 5);
        return lines[0] || '';
    }

    function collectTermsForStep(w, stepId, docSlot, mode) {
        const terms = [];
        if (!w || typeof w !== 'object') return terms;
        const isBc30 = mode === 'bc30';

        const header = w.header || {};
        const ent = w.entitas || {};
        const doks = Array.isArray(w.dokumen) ? w.dokumen : [];
        const angkut = w.pengangkut || {};
        const transaksi = w.transaksi || {};
        const barang = Array.isArray(w.barang) ? w.barang : [];

        const addCoreFallbackTerms = () => {
            doks.forEach((d) => {
                if (d && d.nomorDokumen) {
                    const pat = /^70[45]|^74[01]/.test(String(d.kodeDokumen))
                        ? buildBlNumberVariants(d.nomorDokumen)
                        : [d.nomorDokumen];
                    addUniqueTerm(terms, `No. Dokumen ${d.kodeDokumen}`, pat, false);
                }
            });
            const shipName = isBc30 ? ent.eksportir_nama : ent.supplier_nama;
            const consName = isBc30 ? ent.buyer_nama : ent.importir_nama;
            if (shipName) addUniqueTerm(terms, isBc30 ? 'Eksportir' : 'Shipper', [shipName], false);
            if (consName) addUniqueTerm(terms, isBc30 ? 'Buyer' : 'Importir', [consName], false);
            if (angkut.nama_sarana_pengangkut) addUniqueTerm(terms, 'Sarana Pengangkut', [angkut.nama_sarana_pengangkut], false);
            if (angkut.nomor_voyage) addUniqueTerm(terms, 'Voyage', [angkut.nomor_voyage], false);
            const valCif = isBc30 ? transaksi.fob : (transaksi.fob || transaksi.cif);
            if (Number(valCif) > 0) addUniqueTerm(terms, 'Nilai Barang', buildNumericVariants(valCif), false);
            if (Number(transaksi.bruto) > 0) addUniqueTerm(terms, 'Bruto', buildNumericVariants(transaksi.bruto), false);
        };

        // Tab 1: Header
        if (stepId === 1) {
            addUniqueTerm(terms, 'Pelabuhan Muat', buildPortPatterns(angkut.pelabuhan_muat || header.pelabuhan_muat), true);
            addUniqueTerm(terms, 'Pelabuhan Tujuan', buildPortPatterns(header.pelabuhan_bongkar || angkut.pelabuhan_bongkar), true);
            doks.forEach((d) => {
                if (d?.nomorDokumen) {
                    const pat = /^70[45]/.test(String(d.kodeDokumen)) ? buildBlNumberVariants(d.nomorDokumen) : [d.nomorDokumen];
                    addUniqueTerm(terms, `Dokumen ${d.kodeDokumen}`, pat, true);
                }
            });
        }

        // Tab 2: Entitas
        if (stepId === 2) {
            if (isBc30) {
                if (ent.eksportir_nama) addUniqueTerm(terms, 'Eksportir', [ent.eksportir_nama], true);
                if (ent.eksportir_npwp) addUniqueTerm(terms, 'NPWP Eksportir', buildNpwpVariants(ent.eksportir_npwp), true);
                if (ent.eksportir_alamat) addUniqueTerm(terms, 'Alamat Eksportir', [firstSignificantLine(ent.eksportir_alamat)], true);
                if (ent.buyer_nama) addUniqueTerm(terms, 'Buyer / Consignee', [ent.buyer_nama], true);
                if (ent.buyer_alamat) addUniqueTerm(terms, 'Alamat Buyer', [firstSignificantLine(ent.buyer_alamat)], true);
            } else {
                if (ent.importir_nama) addUniqueTerm(terms, 'Importir / Consignee', [ent.importir_nama], true);
                if (ent.importir_npwp) addUniqueTerm(terms, 'NPWP / Tax ID', buildNpwpVariants(ent.importir_npwp), true);
                if (ent.importir_alamat) addUniqueTerm(terms, 'Alamat Importir', [firstSignificantLine(ent.importir_alamat)], true);
                if (ent.supplier_nama) addUniqueTerm(terms, 'Supplier / Shipper', [ent.supplier_nama], true);
                if (ent.supplier_alamat) addUniqueTerm(terms, 'Alamat Supplier', [firstSignificantLine(ent.supplier_alamat)], true);
            }
        }

        // Tab 3: Dokumen
        if (stepId === 3) {
            doks.forEach((d) => {
                if (!d) return;
                if (d.nomorDokumen) {
                    const pats = /^70[45]|^74[01]/.test(String(d.kodeDokumen))
                        ? buildBlNumberVariants(d.nomorDokumen)
                        : [d.nomorDokumen];
                    addUniqueTerm(terms, `Nomor ${d.kodeDokumen}`, pats, true);
                }
                if (d.tanggalDokumen) {
                    addUniqueTerm(terms, `Tanggal ${d.kodeDokumen}`, buildDateVariants(d.tanggalDokumen), true);
                }
            });
        }

        // Tab 4: Pengangkut
        if (stepId === 4) {
            if (angkut.nama_sarana_pengangkut) addUniqueTerm(terms, 'Nama Kapal / Vessel', [angkut.nama_sarana_pengangkut], true);
            if (angkut.nomor_voyage) addUniqueTerm(terms, 'Voyage No.', [angkut.nomor_voyage], true);
            addUniqueTerm(terms, 'Pelabuhan Muat', buildPortPatterns(angkut.pelabuhan_muat || header.pelabuhan_muat), true);
            addUniqueTerm(terms, 'Pelabuhan Transit', buildPortPatterns(angkut.pelabuhan_transit), true);
            addUniqueTerm(terms, 'Pelabuhan Bongkar', buildPortPatterns(angkut.pelabuhan_bongkar || header.pelabuhan_bongkar), true);
            if (angkut.tanggal_tiba) addUniqueTerm(terms, 'Tanggal Tiba', buildDateVariants(angkut.tanggal_tiba), true);
            doks.filter((d) => /^70[45]|^74[01]/.test(String(d?.kodeDokumen || ''))).forEach((d) => {
                if (d.nomorDokumen) addUniqueTerm(terms, 'Nomor B/L', buildBlNumberVariants(d.nomorDokumen), true);
            });
        }

        // Tab 5: Kemasan & Peti Kemas
        if (stepId === 5) {
            const kontainerRows = Array.isArray(w.kontainer) ? w.kontainer : [];
            const kemasanRows = Array.isArray(w.kemasan) ? w.kemasan : [];
            kontainerRows.forEach((c, idx) => {
                if (c?.nomorKontainer) addUniqueTerm(terms, `Kontainer #${idx + 1}`, [c.nomorKontainer], true);
                if (c?.kodeUkuranKontainer) addUniqueTerm(terms, 'Ukuran Kontainer', [`${c.kodeUkuranKontainer}H`, `${c.kodeUkuranKontainer}HQ`, `1 X ${c.kodeUkuranKontainer}`, `1 × ${c.kodeUkuranKontainer}`], true);
            });
            if (w.kemasan && !Array.isArray(w.kemasan)) {
                if (w.kemasan.nomor_kontainer) {
                    String(w.kemasan.nomor_kontainer).split(/[\s,;]+/).filter(Boolean).forEach((cn) => {
                        addUniqueTerm(terms, 'Kontainer', [cn], true);
                    });
                }
                if (Number(w.kemasan.jumlah_kemasan) > 0) {
                    addUniqueTerm(terms, 'Total Kemasan', buildNumericVariants(w.kemasan.jumlah_kemasan, { allowShort: true }), true);
                }
            }
            kemasanRows.forEach((k) => {
                if (Number(k?.jumlahKemasan) > 0) {
                    addUniqueTerm(terms, 'Jumlah Kemasan', buildNumericVariants(k.jumlahKemasan, { allowShort: true }), true);
                }
                if (k?.merkKemasan && String(k.merkKemasan).length >= 2) {
                    addUniqueTerm(terms, 'Merk Kemasan', [k.merkKemasan], true);
                }
            });
            if (Number(transaksi.bruto) > 0) addUniqueTerm(terms, 'Gross Weight', buildNumericVariants(transaksi.bruto), true);
        }

        // Tab 6: Transaksi
        if (stepId === 6) {
            const valCode = String(transaksi.kode_valuta || '').toUpperCase();
            if (valCode) addUniqueTerm(terms, 'Valuta', CURRENCY_ALIASES[valCode] || [valCode], true);
            if (transaksi.kode_incoterm) addUniqueTerm(terms, 'Incoterm', [transaksi.kode_incoterm], true);
            const totalNilai = isBc30 ? transaksi.fob : (transaksi.fob || transaksi.cif);
            if (Number(totalNilai) > 0) addUniqueTerm(terms, 'Total Nilai Invoice', buildNumericVariants(totalNilai), true);
            if (Number(transaksi.freight) > 0) addUniqueTerm(terms, 'Freight', buildNumericVariants(transaksi.freight), true);
            if (Number(transaksi.asuransi) > 0) addUniqueTerm(terms, 'Asuransi', buildNumericVariants(transaksi.asuransi), true);
            if (Number(transaksi.bruto) > 0) addUniqueTerm(terms, 'Berat Kotor', buildNumericVariants(transaksi.bruto), true);
            if (Number(transaksi.netto) > 0) addUniqueTerm(terms, 'Berat Bersih', buildNumericVariants(transaksi.netto), true);
        }

        // Tab 7: Barang
        if (stepId === 7) {
            barang.forEach((item, idx) => {
                if (!item) return;
                if (item.uraian && String(item.uraian).trim().length >= 3) {
                    addUniqueTerm(terms, `Barang #${idx + 1}`, [item.uraian], true);
                }
                if (Number(item.fob) > 0) {
                    addUniqueTerm(terms, `Nilai #${idx + 1}`, buildNumericVariants(item.fob), true);
                }
                if (Number(item.jumlah) > 0) {
                    addUniqueTerm(terms, `Qty #${idx + 1}`, buildNumericVariants(item.jumlah, { allowShort: true }), true);
                }
                if (docSlot === 'PACKING_LIST' && Number(item.netto) > 0) {
                    addUniqueTerm(terms, `Netto #${idx + 1}`, buildNumericVariants(item.netto, { allowShort: true }), true);
                }
                if (docSlot === 'PACKING_LIST' && Number(item.jumlah_kemasan) > 0) {
                    addUniqueTerm(terms, `Kemasan #${idx + 1}`, buildNumericVariants(item.jumlah_kemasan, { allowShort: true }), true);
                }
                if (item.hs_code) {
                    const hsClean = String(item.hs_code).replace(/\D/g, '');
                    if (hsClean.length >= 6) {
                        const hsDots6 = `${hsClean.slice(0, 4)}.${hsClean.slice(4, 6)}`;
                        const hsDots8 = hsClean.length >= 8 ? `${hsDots6}.${hsClean.slice(6, 8)}` : hsDots6;
                        addUniqueTerm(terms, `HS #${idx + 1}`, [hsDots8, hsDots6, hsClean], false);
                    }
                }
            });
        }

        // Tab 8 & 9
        if (stepId === 8 || stepId === 9) {
            const totalNilai = isBc30 ? transaksi.fob : (transaksi.fob || transaksi.cif);
            if (Number(totalNilai) > 0) addUniqueTerm(terms, 'Total Nilai Pabean', buildNumericVariants(totalNilai), true);
            const valCode = String(transaksi.kode_valuta || '').toUpperCase();
            if (valCode) addUniqueTerm(terms, 'Valuta', CURRENCY_ALIASES[valCode] || [valCode], true);
            doks.forEach((d) => {
                if (d?.nomorDokumen) addUniqueTerm(terms, `Dokumen ${d.kodeDokumen}`, buildBlNumberVariants(d.nomorDokumen), true);
            });
        }

        addCoreFallbackTerms();
        return terms;
    }

    function normalizeSearchString(s) {
        return String(s || '')
            .replace(/\s+/g, ' ')
            .toUpperCase();
    }

    function isShortPureNumber(pat) {
        return /^\d{1,3}$/.test(pat);
    }

    function findAllMatchRanges(haystack, needle) {
        const ranges = [];
        const normNeedle = normalizeSearchString(needle).trim();
        if (normNeedle.length < 2) return ranges;

        const shortNum = isShortPureNumber(normNeedle);
        let pos = 0;
        while (pos < haystack.length) {
            const idx = haystack.indexOf(normNeedle, pos);
            if (idx === -1) break;

            const prevChar = idx > 0 ? haystack[idx - 1] : ' ';
            const nextChar = idx + normNeedle.length < haystack.length ? haystack[idx + normNeedle.length] : ' ';
            // Hindari false-positive untuk angka pendek (mis. "20" di dalam "2026" atau "160" di dalam "10160")
            const numericBoundaryOk = !shortNum || (!/[0-9.,]/.test(prevChar) && !/[0-9.,]/.test(nextChar));
            // Hindari angka besar terpotong di tengah digit lain
            const digitBoundaryOk = !/^\d/.test(normNeedle) || (!/\d/.test(prevChar) && !/\d/.test(nextChar));

            if (numericBoundaryOk && digitBoundaryOk) {
                ranges.push([idx, idx + normNeedle.length]);
            }
            pos = idx + normNeedle.length;
        }
        return ranges;
    }

    function computeLineRectangles(textContent, viewport) {
        const rawItems = (textContent && Array.isArray(textContent.items)) ? textContent.items : [];
        if (rawItems.length === 0) return { hasTextLayer: false, lines: [] };

        const mapped = [];
        for (const item of rawItems) {
            const rawStr = String(item.str || '');
            if (!rawStr.trim()) continue;

            const tx = global.pdfjsLib.Util.transform(viewport.transform, item.transform);
            // Font height in viewport CSS px
            const fontHeight = Math.max(8, Math.hypot(tx[2], tx[3]) || Math.abs(tx[0]) || 10);
            const itemWidth = Math.max(4, Number(item.width || 0) * viewport.scale);
            const left = tx[4];
            // tx[5] is baseline Y in viewport coordinates
            const top = tx[5] - fontHeight * 0.85;
            const height = fontHeight * 1.15;

            mapped.push({
                str: rawStr,
                left: left,
                top: top,
                width: itemWidth,
                height: height,
                baselineY: tx[5],
                fontHeight: fontHeight,
            });
        }

        // Urutkan berdasar Y (atas ke bawah) lalu X (kiri ke kanan)
        mapped.sort((a, b) => {
            if (Math.abs(a.baselineY - b.baselineY) <= 4) {
                return a.left - b.left;
            }
            return a.baselineY - b.baselineY;
        });

        // Kelompokkan ke baris visual agar frasa multi-run tetap bisa disorot dalam satu baris
        const lines = [];
        for (const seg of mapped) {
            const lastLine = lines[lines.length - 1];
            const tol = Math.max(4, seg.fontHeight * 0.45);
            if (lastLine && Math.abs(lastLine.baselineY - seg.baselineY) <= tol) {
                lastLine.segments.push(seg);
            } else {
                lines.push({ baselineY: seg.baselineY, segments: [seg] });
            }
        }

        lines.forEach((line) => {
            line.segments.sort((a, b) => a.left - b.left);
            let combined = '';
            const charEntries = [];
            line.segments.forEach((seg, segIdx) => {
                if (segIdx > 0) {
                    const prev = line.segments[segIdx - 1];
                    const gap = seg.left - (prev.left + prev.width);
                    if (gap > 2 && !combined.endsWith(' ') && !seg.str.startsWith(' ')) {
                        combined += ' ';
                        charEntries.push(null);
                    }
                }
                const normSeg = seg.str.replace(/\s+/g, ' ').toUpperCase();
                const segLen = Math.max(1, normSeg.length);
                for (let ci = 0; ci < normSeg.length; ci++) {
                    combined += normSeg[ci];
                    charEntries.push({
                        seg: seg,
                        charIdx: ci,
                        segLen: segLen,
                    });
                }
            });
            line.text = combined;
            line.charEntries = charEntries;
        });

        return { hasTextLayer: true, lines: lines };
    }

    function mergeHorizontalRects(rects) {
        if (rects.length <= 1) return rects;
        const sorted = [...rects].sort((a, b) => (Math.abs(a.top - b.top) <= 3 ? a.left - b.left : a.top - b.top));
        const merged = [];
        for (const r of sorted) {
            const last = merged[merged.length - 1];
            if (last
                && Math.abs(last.top - r.top) <= 3
                && Math.abs((last.top + last.height) - (r.top + r.height)) <= 4
                && r.left <= last.left + last.width + 4) {
                const right = Math.max(last.left + last.width, r.left + r.width);
                const bottom = Math.max(last.top + last.height, r.top + r.height);
                last.top = Math.min(last.top, r.top);
                last.left = Math.min(last.left, r.left);
                last.width = right - last.left;
                last.height = bottom - last.top;
                if (r.primary) last.primary = true;
            } else {
                merged.push(Object.assign({}, r));
            }
        }
        return merged;
    }

    async function renderHighlights(page, viewport, overlayEl, termSpecs, enabled) {
        if (!overlayEl) return { count: 0, matchedLabels: [], hasTextLayer: true };
        overlayEl.innerHTML = '';

        const textContent = await page.getTextContent();
        const lineData = computeLineRectangles(textContent, viewport);
        if (!lineData.hasTextLayer) {
            return { count: 0, matchedLabels: [], hasTextLayer: false };
        }
        if (!enabled || !Array.isArray(termSpecs) || termSpecs.length === 0) {
            return { count: 0, matchedLabels: [], hasTextLayer: true };
        }

        const matchedLabels = [];
        const rawBoxes = [];

        for (const spec of termSpecs) {
            let termMatched = false;
            for (const pat of spec.patterns) {
                for (const line of lineData.lines) {
                    const ranges = findAllMatchRanges(line.text, pat);
                    if (ranges.length === 0) continue;

                    for (const [startIdx, endIdx] of ranges) {
                        // Kelompokkan span per segment asli supaya tidak melompati kolom berjauhan di baris yang sama
                        const bySeg = new Map();
                        for (let i = startIdx; i < endIdx; i++) {
                            const ce = line.charEntries[i];
                            if (!ce) continue;
                            if (!bySeg.has(ce.seg)) {
                                bySeg.set(ce.seg, { seg: ce.seg, minC: ce.charIdx, maxC: ce.charIdx, len: ce.segLen });
                            } else {
                                const entry = bySeg.get(ce.seg);
                                entry.maxC = Math.max(entry.maxC, ce.charIdx);
                            }
                        }

                        bySeg.forEach((info) => {
                            const fracStart = info.minC / info.len;
                            const fracEnd = (info.maxC + 1) / info.len;
                            const rx = info.seg.left + info.seg.width * fracStart - 2;
                            const rw = Math.max(8, info.seg.width * (fracEnd - fracStart) + 4);
                            rawBoxes.push({
                                left: Math.max(0, rx),
                                top: Math.max(0, info.seg.top - 1),
                                width: rw,
                                height: info.seg.height + 2,
                                label: spec.label,
                                primary: spec.primary,
                            });
                            termMatched = true;
                        });
                    }
                }
            }
            if (termMatched && !matchedLabels.includes(spec.label)) {
                matchedLabels.push(spec.label);
            }
        }

        const merged = mergeHorizontalRects(rawBoxes);
        const frag = document.createDocumentFragment();
        merged.forEach((box) => {
            const mark = document.createElement('div');
            mark.className = 'genie-stabilo-mark';
            mark.title = box.label || 'Data terekstrak';
            mark.style.position = 'absolute';
            mark.style.left = box.left.toFixed(1) + 'px';
            mark.style.top = box.top.toFixed(1) + 'px';
            mark.style.width = box.width.toFixed(1) + 'px';
            mark.style.height = box.height.toFixed(1) + 'px';
            mark.style.borderRadius = '3px';
            mark.style.pointerEvents = 'none';
            mark.style.mixBlendMode = 'multiply';
            mark.style.background = box.primary
                ? 'linear-gradient(102deg, rgba(254, 240, 138, 0.38) 0%, rgba(253, 224, 71, 0.62) 15%, rgba(250, 204, 21, 0.56) 85%, rgba(254, 240, 138, 0.34) 100%)'
                : 'linear-gradient(102deg, rgba(254, 249, 195, 0.28) 0%, rgba(254, 240, 138, 0.44) 20%, rgba(253, 224, 71, 0.40) 80%, rgba(254, 249, 195, 0.25) 100%)';
            mark.style.borderBottom = box.primary
                ? '1.5px solid rgba(202, 138, 4, 0.65)'
                : '1px solid rgba(234, 179, 8, 0.45)';
            frag.appendChild(mark);
        });
        overlayEl.appendChild(frag);

        return {
            count: merged.length,
            matchedLabels: matchedLabels,
            hasTextLayer: true,
        };
    }

    global.GeniePdfHighlight = {
        normalizeDocSlot: normalizeDocSlot,
        pickPreviewIndexForStep: pickPreviewIndexForStep,
        collectTermsForStep: collectTermsForStep,
        renderHighlights: renderHighlights,
    };
})(window);

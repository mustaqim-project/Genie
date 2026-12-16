<?php

namespace App\Services\Ceisa;

use App\Models\CeisaDocument;
use App\Models\CeisaReference;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

class DocumentBC20Service
{
    /**
     * Generate Nomor Aju 26 digit secara atomic untuk BC 2.0
     * Pola: [4 digit kantor] [2 digit tipe doc: 20] [6 digit id perusahaan] [8 digit YYYYMMDD] [6 digit sequence]
     */
    public static function generateNomorAju(?string $kodeKantor = null): string
    {
        $kantor = $kodeKantor ?? config('ceisa.company.default_kode_kantor', '040300');
        $kantor4 = substr((string) $kantor, 0, 4);
        $jenisDoc = '20';
        $idPerusahaan = str_pad(substr((string) config('ceisa.company.id_perusahaan', '012345'), 0, 6), 6, '0', STR_PAD_RIGHT);
        $today = date('Ymd');
        $prefix = "{$kantor4}{$jenisDoc}{$idPerusahaan}{$today}";

        $nextFromDocs = static function () use ($prefix): int {
            $existingAju = CeisaDocument::withTrashed()
                ->where('nomor_aju', 'like', "{$prefix}%")
                ->pluck('nomor_aju')
                ->map(fn ($num) => (int) substr((string) $num, -6))
                ->toArray();

            return !empty($existingAju) ? max($existingAju) : 0;
        };

        try {
            if (Schema::hasTable('ceisa_aju_sequences')) {
                $seq = DB::transaction(function () use ($prefix, $nextFromDocs): int {
                    $row = DB::table('ceisa_aju_sequences')->where('prefix', $prefix)->lockForUpdate()->first();
                    $maxExisting = $nextFromDocs();

                    if (!$row) {
                        $next = $maxExisting + 1;
                        DB::table('ceisa_aju_sequences')->insert([
                            'prefix' => $prefix,
                            'last_seq' => $next,
                            'updated_at' => now(),
                        ]);

                        return $next;
                    }

                    $next = max((int) $row->last_seq, $maxExisting) + 1;
                    DB::table('ceisa_aju_sequences')->where('prefix', $prefix)->update([
                        'last_seq' => $next,
                        'updated_at' => now(),
                    ]);

                    return $next;
                });

                return $prefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
            }
        } catch (\Throwable $e) {
            // Fallback ke query standar jika berjalan di luar konteks database migrasi penuh
        }

        $seq = $nextFromDocs() + 1;
        return $prefix . str_pad((string) $seq, 6, '0', STR_PAD_LEFT);
    }

    /**
     * Susun Payload JSON standar resmi CEISA 4.0 untuk BC 2.0 (PIB v.0.5.7.23)
     * Struktur: Flat Root Object sesuai JSON Schema Draft-07 DJBC
     */
    public static function buildPayload(array $data): array
    {
        $nomorAju = $data['nomor_aju'] ?? self::generateNomorAju($data['kode_kantor'] ?? null);
        $kodeKantor = $data['kode_kantor'] ?? config('ceisa.company.default_kode_kantor', '040300');
        $kurs = (float) ($data['ndpbm'] ?? ($data['ndbm_kurs'] ?? 15850.00));
        if ($kurs <= 0) {
            $kurs = 15850.00;
        }
        $rawBarang = $data['barang'] ?? [];
        $fob = (float) ($data['fob'] ?? 0);
        if ($fob <= 0 && !empty($rawBarang) && is_array($rawBarang)) {
            $itemSumFob = 0.0;
            foreach ($rawBarang as $it) {
                $itemSumFob += (float) ($it['fob'] ?? ($it['nilai_fob'] ?? ($it['cif'] ?? 0)));
            }
            if ($itemSumFob > 0) {
                $fob = round($itemSumFob, 2);
            }
        }
        $freight = (float) ($data['freight'] ?? 0);
        $asuransi = (float) ($data['asuransi'] ?? 0);
        $biayaTambahan = (float) ($data['biaya_tambahan'] ?? 0);
        $biayaPengurang = (float) ($data['biaya_pengurang'] ?? 0);
        $cif = (float) ($data['cif'] ?? max(0, $fob + $freight + $asuransi + $biayaTambahan - $biayaPengurang));
        if ($cif <= 0 && ($fob + $freight + $asuransi + $biayaTambahan - $biayaPengurang) > 0) {
            $cif = max(0, $fob + $freight + $asuransi + $biayaTambahan - $biayaPengurang);
        }
        $cifRupiah = round($cif * $kurs);
        $kodeValuta = trim((string) ($data['kode_valuta'] ?? '')) !== '' ? strtoupper(trim((string) $data['kode_valuta'])) : 'USD';

        // Entitas Data
        $rawImpNpwp = trim((string) ($data['importir_npwp'] ?? '')) !== '' ? (string) $data['importir_npwp'] : (string) config('ceisa.company.npwp', '012345678012000');
        $importirNpwp = preg_replace('/[^0-9]/', '', $rawImpNpwp);
        $importirNama = trim((string) ($data['importir_nama'] ?? '')) !== ''
            ? trim((string) $data['importir_nama'])
            : (string) config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO');
        $importirAlamat = trim((string) ($data['importir_alamat'] ?? '')) !== ''
            ? trim((string) $data['importir_alamat'])
            : (string) config('ceisa.company.address', 'Jl. Pelabuhan Nusantara II No. 12, Tanjung Priok, Jakarta Utara');
        $importirNib = trim((string) ($data['importir_nib'] ?? '')) !== ''
            ? trim((string) $data['importir_nib'])
            : (string) config('ceisa.company.nib', '9120009876543');

        $supplierNama = array_key_exists('supplier_nama', $data)
            ? trim((string) $data['supplier_nama'])
            : 'OVERSEAS EXPORT CO., LTD.';
        $supplierAlamat = array_key_exists('supplier_alamat', $data) && trim((string) $data['supplier_alamat']) !== ''
            ? trim((string) $data['supplier_alamat'])
            : '88 Industrial Park, Harbor City';
        $supplierNegara = strtoupper(substr(trim((string) ($data['supplier_negara'] ?? 'CN')), 0, 2));

        // 1. Array Barang & Kalkulasi Pungutan BM/PDRI + Matriks Fasilitas
        $formattedBarang = [];
        $totalBeaMasuk = 0;
        $totalPpn = 0;
        $totalPph = 0;
        $emptyBuckets = [
            'dibayar' => 0.0,
            'ditanggung_pemerintah' => 0.0,
            'ditunda' => 0.0,
            'tidak_dipungut' => 0.0,
            'dibebaskan' => 0.0,
            'sudah_dilunasi' => 0.0,
        ];
        $pungutanMatrix = [
            'PPH' => $emptyBuckets,
            'PPN' => $emptyBuckets,
            'BM' => $emptyBuckets,
            'BM_KITE' => $emptyBuckets,
            'TOTAL' => $emptyBuckets,
        ];
        $fasilitasKeyMap = [
            '1' => 'dibayar',
            '2' => 'ditanggung_pemerintah',
            '4' => 'ditunda',
            '5' => 'tidak_dipungut',
            '6' => 'dibebaskan',
            '7' => 'sudah_dilunasi',
        ];

        // Hitung proporsi FOB barang agar CIF item selaras dengan Header CIF (FOB + Freight + Asuransi + Biaya Tambahan - Pengurang)
        $totalItemFob = 0.0;
        $hasExplicitItemCif = true;
        foreach ($rawBarang as $it) {
            if (!isset($it['cif'])) {
                $hasExplicitItemCif = false;
            }
            $totalItemFob += (float) ($it['fob'] ?? ($it['cif'] ?? 0));
        }
        $cifProrationRatio = (!$hasExplicitItemCif && $totalItemFob > 0 && $cif > 0)
            ? ($cif / $totalItemFob)
            : 1.0;

        foreach ($rawBarang as $index => $item) {
            $seri = $index + 1;
            $rawItemFob = (float) ($item['fob'] ?? ($item['cif'] ?? 0));
            if (isset($item['cif'])) {
                $itemCif = (float) $item['cif'];
            } elseif ($rawItemFob > 0) {
                $itemCif = round($rawItemFob * $cifProrationRatio, 2);
            } else {
                $itemCif = round($cif / max(1, count($rawBarang)), 2);
            }
            $itemCifRupiah = round($itemCif * $kurs);
            $itemJumlah = (float) ($item['jumlah'] ?? ($item['jumlah_satuan'] ?? ($item['jumlahSatuan'] ?? 1)));
            $rawNetto = $item['netto'] ?? ($item['berat_netto'] ?? null);
            $itemNetto = ($rawNetto !== null && $rawNetto !== '') ? (float) $rawNetto : 1.0;
            $rawBruto = $item['bruto'] ?? ($item['berat_bruto'] ?? null);
            $itemBruto = ($rawBruto !== null && $rawBruto !== '') ? (float) $rawBruto : $itemNetto;
            $itemVolume = (float) ($item['volume'] ?? 0);
            $satuan = $item['satuan'] ?? ($item['kode_satuan'] ?? ($item['kodeSatuanBarang'] ?? 'C62'));
            $jenisKemasan = $item['jenis_kemasan'] ?? ($item['kode_jenis_kemasan'] ?? ($item['kodeJenisKemasan'] ?? ($item['kemasan'] ?? ($data['kode_kemasan'] ?? 'CT'))));

            // Tarif Bea Masuk & PDRI
            $tarifBm = (float) ($item['tarif_bm'] ?? ($item['tarifBm'] ?? 0));
            $tarifPpn = (float) ($item['tarif_ppn'] ?? ($item['tarifPpn'] ?? 11));
            $tarifPph = (float) ($item['tarif_pph'] ?? ($item['tarifPph'] ?? 2.5));

            $fasBm = (string) ($item['kode_fasilitas_bm'] ?? ($item['kodeFasilitasBm'] ?? '1'));
            $fasPpn = (string) ($item['kode_fasilitas_ppn'] ?? ($item['kodeFasilitasPpn'] ?? '1'));
            $fasPph = (string) ($item['kode_fasilitas_pph'] ?? ($item['kodeFasilitasPph'] ?? '1'));

            $nilaiBm = round(($tarifBm / 100) * $itemCifRupiah);
            $nilaiPpn = round(($tarifPpn / 100) * ($itemCifRupiah + $nilaiBm));
            $nilaiPph = round(($tarifPph / 100) * ($itemCifRupiah + $nilaiBm));

            $bucketBm = $fasilitasKeyMap[$fasBm] ?? 'dibayar';
            $bucketPpn = $fasilitasKeyMap[$fasPpn] ?? 'dibayar';
            $bucketPph = $fasilitasKeyMap[$fasPph] ?? 'dibayar';

            $pungutanMatrix['BM'][$bucketBm] += $nilaiBm;
            $pungutanMatrix['PPN'][$bucketPpn] += $nilaiPpn;
            $pungutanMatrix['PPH'][$bucketPph] += $nilaiPph;
            $pungutanMatrix['TOTAL'][$bucketBm] += $nilaiBm;
            $pungutanMatrix['TOTAL'][$bucketPpn] += $nilaiPpn;
            $pungutanMatrix['TOTAL'][$bucketPph] += $nilaiPph;

            if ($fasBm === '1') {
                $totalBeaMasuk += $nilaiBm;
            }
            if ($fasPpn === '1') {
                $totalPpn += $nilaiPpn;
            }
            if ($fasPph === '1') {
                $totalPph += $nilaiPph;
            }

            $merk = trim((string) ($item['merk'] ?? ($item['merek'] ?? 'TANPA MEREK')));
            if ($merk === '' || strlen($merk) < 2) {
                $merk = 'TANPA MEREK';
            }

            $tipe = trim((string) ($item['tipe'] ?? 'TANPA TIPE'));
            if ($tipe === '' || strlen($tipe) < 2) {
                $tipe = 'TANPA TIPE';
            }

            $posTarif = preg_replace('/[^0-9]/', '', (string) ($item['hs_code'] ?? ($item['pos_tarif'] ?? ($item['posTarif'] ?? ($item['kode_hs'] ?? '')))));
            $isLartas = strtoupper((string) ($item['pernyataan_lartas'] ?? ($item['pernyataanLartas'] ?? 'NON')));
            $lartasFlag = in_array($isLartas, ['Y', 'YA', 'LARTAS', '1', 'TRUE'], true) ? 'Y' : 'T';

            $rawUraian = (string) ($item['uraian'] ?? ($item['uraian_barang'] ?? 'Barang Impor'));
            $sanitizedUraian = CustomsItemSanitizer::sanitizeUraianAndUnit($rawUraian, (string) $satuan);

            $barangDocs = array_values(array_map(
                static fn ($bd): array => is_array($bd) ? $bd : ['seriDokumen' => (int) $bd],
                (array) ($item['barangDokumen'] ?? ($item['barang_dokumen'] ?? []))
            ));
            $itemOrigin = strtoupper(trim((string) ($item['negara_asal'] ?? ($item['kodeNegaraAsal'] ?? $supplierNegara))));
            $rawKeterangan33 = trim((string) ($item['keterangan_fasilitas'] ?? ($item['keteranganFasilitas'] ?? '')));
            $formEDoc = self::findFormEDocument($data['dokumen'] ?? [], $barangDocs);
            if ($rawKeterangan33 === '') {
                $itemForCol33 = [
                    'kodeFasilitasBm' => $fasBm,
                    'pernyataanLartas' => $lartasFlag,
                    'barangDokumen' => $barangDocs,
                    'kodeNegaraAsal' => $itemOrigin,
                    'tarifBm' => $tarifBm,
                    'hs_legal_basis' => $item['hs_legal_basis'] ?? ($item['hs_info'] ?? ''),
                ];
                $rawKeterangan33 = self::resolveDefaultColumn33($itemForCol33, $data['dokumen'] ?? []);
            }

            // Jika Kolom 33 / fasilitas merujuk ke SKA/COO FTA (Form E/D/AK/IJEPA/RCEP) dan dokumen 861/860 tersedia, pastikan seri tertaut di barangDokumen
            $upperKet33 = strtoupper($rawKeterangan33);
            $hasKiteDoc = collect($data['dokumen'] ?? [])->contains(fn ($dd) => trim((string) ($dd['kodeDokumen'] ?? '')) === '913');
            if ($fasBm !== '1' && (str_contains($upperKet33, 'KITE') || $hasKiteDoc)) {
                $pungutanMatrix['BM_KITE'][$bucketBm] += $nilaiBm;
            }
            $mentionsFtaDoc = $fasBm === '4'
                || str_contains($upperKet33, 'FORM E')
                || str_contains($upperKet33, 'FORM D')
                || str_contains($upperKet33, 'FORM AK')
                || str_contains($upperKet33, 'ACFTA')
                || str_contains($upperKet33, 'ATIGA')
                || str_contains($upperKet33, 'AKFTA')
                || str_contains($upperKet33, 'IJEPA')
                || str_contains($upperKet33, 'AJCEP')
                || str_contains($upperKet33, 'AANZFTA')
                || str_contains($upperKet33, 'AIFTA')
                || str_contains($upperKet33, 'RCEP')
                || str_contains($upperKet33, 'CEPA')
                || str_contains($upperKet33, 'PTA')
                || str_contains($upperKet33, 'COO / SKA');

            if ($formEDoc !== null && $mentionsFtaDoc) {
                $formESeri = (string) $formEDoc['seriDokumen'];
                $alreadyLinkedFormE = collect($barangDocs)->contains(
                    fn ($bd) => (string) ($bd['seriDokumen'] ?? '') === $formESeri
                );
                if (!$alreadyLinkedFormE) {
                    $barangDocs[] = [
                        'seriDokumen' => (int) $formESeri,
                        'seriIzin' => count($barangDocs) + 1,
                        'seriBarang' => $seri,
                        'kodeDokumen' => $formEDoc['kodeDokumen'] ?: '861',
                        'nomorDokumen' => $formEDoc['nomorDokumen'],
                        'tanggalDokumen' => $formEDoc['tanggalDokumen'],
                    ];
                }
            }

            $normalizedHeaderDocs = self::normalizeDocumentsForColumn33($data['dokumen'] ?? []);
            if ($lartasFlag === 'Y') {
                foreach ($normalizedHeaderDocs as $nd) {
                    if (!in_array($nd['kodeDokumen'], self::LARTAS_DOC_CODES, true)) {
                        continue;
                    }
                    $targetSeri = (string) $nd['seriDokumen'];
                    $alreadyLinkedSeri = collect($barangDocs)->contains(
                        fn ($bd) => (string) ($bd['seriDokumen'] ?? '') === $targetSeri
                    );
                    if (!$alreadyLinkedSeri) {
                        $barangDocs[] = [
                            'seriDokumen' => (int) $nd['seriDokumen'],
                            'seriIzin' => count($barangDocs) + 1,
                            'seriBarang' => $seri,
                            'kodeDokumen' => $nd['kodeDokumen'],
                            'nomorDokumen' => $nd['nomorDokumen'],
                            'tanggalDokumen' => $nd['tanggalDokumen'],
                        ];
                    }
                }
            }

            if ($fasBm !== '1' || $fasPpn !== '1' || $fasPph !== '1') {
                foreach ($normalizedHeaderDocs as $nd) {
                    if (!in_array($nd['kodeDokumen'], self::FACILITY_DOC_CODES, true)) {
                        continue;
                    }
                    $targetSeri = (string) $nd['seriDokumen'];
                    $alreadyLinkedFac = collect($barangDocs)->contains(
                        fn ($bd) => (string) ($bd['seriDokumen'] ?? '') === $targetSeri
                    );
                    if (!$alreadyLinkedFac) {
                        $barangDocs[] = [
                            'seriDokumen' => (int) $nd['seriDokumen'],
                            'seriIzin' => count($barangDocs) + 1,
                            'seriBarang' => $seri,
                            'kodeDokumen' => $nd['kodeDokumen'],
                            'nomorDokumen' => $nd['nomorDokumen'],
                            'tanggalDokumen' => $nd['tanggalDokumen'],
                        ];
                    }
                }
            }

            $formattedBarang[] = [
                'seriBarang' => $seri,
                'groupBarang' => (int) ($item['group'] ?? ($item['groupBarang'] ?? 1)),
                'kodeBarang' => $item['kode_barang'] ?? ('BRG-' . str_pad((string) $seri, 3, '0', STR_PAD_LEFT)),
                'posTarif' => $posTarif,
                'uraian' => $sanitizedUraian['uraian'] !== '' ? $sanitizedUraian['uraian'] : 'Barang Impor',
                'merk' => $merk,
                'tipe' => $tipe,
                'ukuran' => trim((string) ($item['ukuran'] ?? '-')) ?: '-',
                'spesifikasiLain' => $item['spesifikasi'] ?? ($item['spesifikasiLain'] ?? '-'),
                'kodeKondisiBarang' => $item['kode_kondisi'] ?? '1', // 1: Baik, 2: Baru
                'kodeNegaraAsal' => $item['negara_asal'] ?? ($item['kodeNegaraAsal'] ?? $supplierNegara),
                'kodeSatuanBarang' => $satuan,
                'satuanCipl' => !empty($item['satuan_cipl'] ?? ($item['satuanCipl'] ?? null)) ? strtoupper(trim((string) ($item['satuan_cipl'] ?? $item['satuanCipl']))) : null,
                'jumlahSatuan' => $itemJumlah,
                'jumlahKemasan' => (float) ($item['jumlah_kemasan'] ?? ($item['jumlahKemasan'] ?? $itemJumlah)),
                'kodeJenisKemasan' => $jenisKemasan,
                'netto' => $itemNetto,
                'bruto' => $itemBruto,
                'volume' => $itemVolume,
                'cif' => $itemCif,
                'cifRupiah' => $itemCifRupiah,
                'fob' => (float) ($item['fob'] ?? $itemCif),
                'freight' => (float) ($item['freight'] ?? 0),
                'asuransi' => (float) ($item['asuransi'] ?? 0),
                'hargaSatuan' => round($itemCif / max(1, $itemJumlah), 4),
                'hargaPenyerahan' => $itemCifRupiah,
                'hargaPerolehan' => $itemCifRupiah,
                'hargaPatokan' => 0.0,
                'hargaEkspor' => 0.0,
                'diskon' => 0.0,
                'ndpbm' => $kurs,
                'nilaiBarang' => $itemCif,
                'nilaiDevisa' => $itemCif,
                'nilaiDanaSawit' => 0.0,
                'nilaiTambah' => 0.0,
                'saldoAwal' => $itemJumlah,
                'saldoAkhir' => $itemJumlah,
                'pernyataanLartas' => $lartasFlag,
                'lartasLabel' => $lartasFlag === 'Y' ? 'LARTAS' : 'NON',
                'keteranganFasilitas' => $rawKeterangan33,
                'persentaseImpor' => 100,
                'metodePenentuanNilai' => $item['metode_nilai'] ?? 'Metode 1',
                'alasanMetodePenentuanNilai' => null,
                'statementPerbedaanHarga' => 'T',
                'barangVd' => [],
                'barangSpekKhusus' => [],
                'barangDokumen' => $barangDocs,
                'barangTarif' => [
                    [
                        'kodeJenisPungutan' => 'BM',
                        'kodeJenisTarif' => '1',      // 1: Advalorum
                        'kodeFasilitasTarif' => $fasBm,
                        'tarifFasilitas' => $fasBm === '1' ? 0.0 : 100.0,
                        'tarif' => $tarifBm,
                        'nilaiBayar' => $fasBm === '1' ? $nilaiBm : 0.0,
                        'nilaiFasilitas' => $fasBm === '1' ? 0.0 : $nilaiBm,
                        'jumlahSatuan' => $itemJumlah,
                        'seriBarang' => $seri,
                    ],
                    [
                        'kodeJenisPungutan' => 'PPN',
                        'kodeJenisTarif' => '1',
                        'kodeFasilitasTarif' => $fasPpn,
                        'tarifFasilitas' => $fasPpn === '1' ? 0.0 : 100.0,
                        'tarif' => $tarifPpn,
                        'nilaiBayar' => $fasPpn === '1' ? $nilaiPpn : 0.0,
                        'nilaiFasilitas' => $fasPpn === '1' ? 0.0 : $nilaiPpn,
                        'jumlahSatuan' => $itemJumlah,
                        'seriBarang' => $seri,
                    ],
                    [
                        'kodeJenisPungutan' => 'PPH',
                        'kodeJenisTarif' => '1',
                        'kodeFasilitasTarif' => $fasPph,
                        'tarifFasilitas' => $fasPph === '1' ? 0.0 : 100.0,
                        'tarif' => $tarifPph,
                        'nilaiBayar' => $fasPph === '1' ? $nilaiPph : 0.0,
                        'nilaiFasilitas' => $fasPph === '1' ? 0.0 : $nilaiPph,
                        'jumlahSatuan' => $itemJumlah,
                        'seriBarang' => $seri,
                    ],
                ],
            ];
        }

        $totalPungutan = $totalBeaMasuk + $totalPpn + $totalPph;

        // 2. Data Pelabuhan & TPS
        $kodePelMuat = $data['pelabuhan_muat'] ?? 'CNYTN';
        $kodePelTransit = $data['pelabuhan_transit'] ?? null;
        $kodePelTujuan = $data['pelabuhan_bongkar'] ?? ($data['pelabuhan_tujuan'] ?? 'IDTPP');
        $kodeTps = $data['kode_tps'] ?? 'TPS1';
        $tanggalTiba = $data['tanggal_tiba'] ?? ($data['eta'] ?? date('Y-m-d'));

        // 3. Manifes BC 1.1 Inward
        $nomorBc11 = $data['nomor_bc11'] ?? null;
        $tanggalBc11 = $data['tanggal_bc11'] ?? null;
        $posBc11 = !empty($data['pos_bc11']) ? str_pad((string) $data['pos_bc11'], 4, '0', STR_PAD_LEFT) : null;
        $subposBc11 = !empty($data['subpos_bc11']) ? str_pad((string) $data['subpos_bc11'], 8, '0', STR_PAD_LEFT) : null;
        $subsubposBc11 = $data['subsubpos_bc11'] ?? null;
        $kodeTutupPu = $data['kode_tutup_pu'] ?? '11'; // 11: BC 1.1

        // 4. Data Penandatangan Dokumen Pabean
        $namaTtd = trim((string) ($data['nama_ttd'] ?? '')) !== '' ? trim((string) $data['nama_ttd']) : 'JOHANA MEGAWATI';
        $jabatanTtd = $data['jabatan_ttd'] ?? 'KUASA PENGUSAHA / PPJK';
        $kotaTtd = $data['kota_ttd'] ?? 'JAKARTA';
        $tanggalTtd = $data['tanggal_ttd'] ?? date('Y-m-d');
        $vdAmount = (float) ($data['vd'] ?? 0);

        // Multi-row Kemasan & Kontainer (fallback ke legacy single input jika array kosong)
        $kemasanRows = !empty($data['kemasan']) && is_array($data['kemasan'])
            ? array_values(array_map(function ($k, $idx) {
                return [
                    'seriKemasan' => (int) ($k['seriKemasan'] ?? ($k['seri'] ?? ($idx + 1))),
                    'kodeJenisKemasan' => (string) ($k['kodeJenisKemasan'] ?? ($k['jenis'] ?? 'CT')),
                    'jumlahKemasan' => (int) ($k['jumlahKemasan'] ?? ($k['jumlah'] ?? 1)),
                    'merkKemasan' => (string) ($k['merkKemasan'] ?? ($k['merk'] ?? '-')),
                ];
            }, $data['kemasan'], array_keys($data['kemasan'])))
            : [
                [
                    'seriKemasan' => 1,
                    'kodeJenisKemasan' => $data['kode_kemasan'] ?? 'CT',
                    'jumlahKemasan' => (int) ($data['jumlah_kemasan'] ?? 100),
                    'merkKemasan' => $data['merek_kemasan'] ?? 'N/M',
                ],
            ];

        $kontainerRows = !empty($data['kontainer']) && is_array($data['kontainer'])
            ? array_values(array_map(function ($c, $idx) {
                return [
                    'seriKontainer' => (int) ($c['seriKontainer'] ?? ($c['seri'] ?? ($idx + 1))),
                    'nomorKontainer' => (string) ($c['nomorKontainer'] ?? ($c['nomor'] ?? '')),
                    'kodeUkuranKontainer' => (string) ($c['kodeUkuranKontainer'] ?? ($c['ukuran'] ?? '40')),
                    'kodeJenisKontainer' => (string) ($c['kodeJenisKontainer'] ?? ($c['jenis'] ?? '8')),
                    'kodeTipeKontainer' => (string) ($c['kodeTipeKontainer'] ?? ($c['tipe'] ?? '1')),
                ];
            }, $data['kontainer'], array_keys($data['kontainer'])))
            : (!empty($data['nomor_kontainer']) ? [
                [
                    'seriKontainer' => 1,
                    'nomorKontainer' => (string) $data['nomor_kontainer'],
                    'kodeUkuranKontainer' => (string) ($data['ukuran_kontainer'] ?? '40'),
                    'kodeJenisKontainer' => (string) ($data['tipe_kontainer'] ?? '8'), // 8: FCL
                    'kodeTipeKontainer' => '1', // 1: General/Dry Cargo
                ],
            ] : []);

        $dokumenRows = !empty($data['dokumen']) && is_array($data['dokumen'])
            ? array_values($data['dokumen'])
            : [
                [
                    'seriDokumen' => 1,
                    'kodeDokumen' => '380', // Invoice
                    'nomorDokumen' => $data['invoice_no'] ?? 'INV-' . date('Ymd-01'),
                    'tanggalDokumen' => $data['invoice_date'] ?? date('Y-m-d'),
                ],
                [
                    'seriDokumen' => 2,
                    'kodeDokumen' => ($data['cara_angkut'] ?? '1') === '4' ? '740' : '705', // 705: B/L, 740: AWB
                    'nomorDokumen' => $data['bl_no'] ?? 'BL-' . date('Ymd-01'),
                    'tanggalDokumen' => $data['bl_date'] ?? ($data['invoice_date'] ?? date('Y-m-d')),
                ],
                [
                    'seriDokumen' => 3,
                    'kodeDokumen' => '217', // Packing List
                    'nomorDokumen' => $data['pl_no'] ?? 'PL-' . date('Ymd-01'),
                    'tanggalDokumen' => $data['pl_date'] ?? ($data['invoice_date'] ?? date('Y-m-d')),
                ],
            ];

        // 5. Susunan Flat Root Payload Sesuai Standar DJBC JSON Schema Kirim BC 20
        return [
            // Header Properties (Directly at Root)
            'asalData' => 'S',
            'nomorAju' => $nomorAju,
            'kodeDokumen' => '20',
            'kodeKantor' => $kodeKantor,
            'kodeJenisImpor' => $data['kode_jenis_impor'] ?? '1', // 1: Untuk Dipakai
            'kodeJenisProsedur' => $data['kode_jenis_prosedur'] ?? '1', // 1: Biasa
            'kodeCaraBayar' => $data['kode_cara_bayar'] ?? '1',   // 1: Biasa/Tunai
            'kodeValuta' => $kodeValuta,
            'ndpbm' => $kurs,
            'cif' => $cif,
            'fob' => $fob,
            'freight' => $freight,
            'asuransi' => $asuransi,
            'bruto' => (float) ($data['bruto'] ?? 0),
            'netto' => (float) ($data['netto'] ?? 0),
            'volume' => (float) ($data['volume'] ?? 0),
            'biayaTambahan' => (float) ($data['biaya_tambahan'] ?? 0),
            'biayaPengurang' => (float) ($data['biaya_pengurang'] ?? 0),
            'hargaPenyerahan' => $cifRupiah,
            'idPengguna' => config('ceisa.api.username', 'agungtrans_api'),
            'disclaimer' => '1',
            'jumlahKontainer' => count($kontainerRows),
            'kodeAsuransi' => $data['kode_asuransi'] ?? 'LN',
            'kodeIncoterm' => $data['kode_incoterm'] ?? 'CIF',
            'kodeJenisNilai' => $data['kode_jenis_nilai'] ?? 'KMD',
            'kodePelMuat' => $kodePelMuat,
            'kodePelTransit' => $kodePelTransit,
            'kodePelTujuan' => $kodePelTujuan,
            'kodeTps' => $kodeTps,
            'kodeTutupPu' => $kodeTutupPu,
            'nomorBc11' => $nomorBc11,
            'tanggalBc11' => $tanggalBc11,
            'posBc11' => $posBc11,
            'subposBc11' => $subposBc11,
            'subsubposBc11' => $subsubposBc11,
            'tanggalAju' => date('Y-m-d'),
            'tanggalTiba' => $tanggalTiba,
            'tanggalTtd' => $tanggalTtd,
            'namaTtd' => $namaTtd,
            'jabatanTtd' => $jabatanTtd,
            'kotaTtd' => $kotaTtd,
            'nilaiBarang' => $cif,
            'nilaiIncoterm' => $cif,
            'nilaiMaklon' => 0.0,
            'seri' => 1,
            'totalDanaSawit' => 0.0,
            'flagVd' => !empty($data['flag_vd']) && in_array(strtoupper((string) $data['flag_vd']), ['Y', 'T'], true)
                ? strtoupper((string) $data['flag_vd'])
                : ($vdAmount > 0 ? 'Y' : 'T'),
            'vd' => $vdAmount,
            'noaDocumentId' => $data['noa_document_id'] ?? null,
            'freightDocumentId' => $data['freight_document_id'] ?? null,

            // Entitas Kepabeanan BC 2.0 (Importir, Pemilik, Pengirim, Penjual, Pemusatan, PPJK)
            'entitas' => [
                (function () use ($importirNpwp, $importirNib, $importirNama, $importirAlamat, $data) {
                    $idImp = CeisaPayloadSerializer::normalizeIdentity($importirNpwp, $data['importir_jenis_identitas'] ?? null);
                    return [
                        'seriEntitas' => 1,
                        'kodeEntitas' => '1', // Importir
                        'kodeJenisIdentitas' => $idImp['type'],
                        'nomorIdentitas' => $idImp['number'],
                        'nibEntitas' => $importirNib,
                        'namaEntitas' => $importirNama,
                        'alamatEntitas' => $importirAlamat,
                        'kodeJenisApi' => $data['importir_api'] ?? '01', // 01: API-U
                        'kodeStatus' => (string) ($data['importir_status'] ?? 'LAINNYA'),
                    ];
                })(),
                (function () use ($importirNpwp, $importirNama, $importirAlamat, $data) {
                    $raw = !empty($data['pemilik_npwp']) ? $data['pemilik_npwp'] : $importirNpwp;
                    $idPem = CeisaPayloadSerializer::normalizeIdentity($raw, $data['pemilik_jenis_identitas'] ?? null);
                    return [
                        'seriEntitas' => 2,
                        'kodeEntitas' => '7', // Pemilik Barang
                        'kodeJenisIdentitas' => $idPem['type'],
                        'nomorIdentitas' => $idPem['number'],
                        'namaEntitas' => trim((string) ($data['pemilik_nama'] ?? '')) !== '' ? trim((string) $data['pemilik_nama']) : $importirNama,
                        'alamatEntitas' => trim((string) ($data['pemilik_alamat'] ?? '')) !== '' ? trim((string) $data['pemilik_alamat']) : $importirAlamat,
                        'kodeAfiliasi' => trim((string) ($data['kode_afiliasi'] ?? '')) ?: 'TAH', // TAH: Tidak Berhubungan
                    ];
                })(),
                [
                    'seriEntitas' => 3,
                    'kodeEntitas' => '9', // Pengirim / Supplier LN
                    'kodeNegara' => $supplierNegara,
                    'namaEntitas' => $supplierNama,
                    'alamatEntitas' => $supplierAlamat,
                ],
                [
                    'seriEntitas' => 4,
                    'kodeEntitas' => '10', // Penjual / Seller LN
                    'kodeNegara' => strtoupper(trim((string) ($data['seller_negara'] ?? ''))) ?: $supplierNegara,
                    'namaEntitas' => trim((string) ($data['seller_nama'] ?? '')) !== '' ? trim((string) $data['seller_nama']) : $supplierNama,
                    'alamatEntitas' => trim((string) ($data['seller_alamat'] ?? '')) !== '' ? trim((string) $data['seller_alamat']) : $supplierAlamat,
                ],
                (function () use ($importirNpwp, $importirNama, $importirAlamat, $data) {
                    $raw = !empty($data['pemusatan_npwp']) ? $data['pemusatan_npwp'] : $importirNpwp;
                    $idPusat = CeisaPayloadSerializer::normalizeIdentity($raw, $data['pemusatan_jenis_identitas'] ?? null);
                    return [
                        'seriEntitas' => 5,
                        'kodeEntitas' => '11', // Pemusatan
                        'kodeJenisIdentitas' => $idPusat['type'],
                        'nomorIdentitas' => $idPusat['number'],
                        'namaEntitas' => trim((string) ($data['pemusatan_nama'] ?? '')) !== '' ? trim((string) $data['pemusatan_nama']) : $importirNama,
                        'alamatEntitas' => trim((string) ($data['pemusatan_alamat'] ?? '')) !== '' ? trim((string) $data['pemusatan_alamat']) : $importirAlamat,
                    ];
                })(),
                (function () use ($data) {
                    $raw = !empty($data['ppjk_npwp']) ? $data['ppjk_npwp'] : config('ceisa.company.npwp', '012345678012000');
                    $idPpjk = CeisaPayloadSerializer::normalizeIdentity($raw, $data['ppjk_jenis_identitas'] ?? null);
                    return [
                        'seriEntitas' => 6,
                        'kodeEntitas' => '4', // PPJK
                        'kodeJenisIdentitas' => $idPpjk['type'],
                        'nomorIdentitas' => $idPpjk['number'],
                        'namaEntitas' => trim((string) ($data['ppjk_nama'] ?? '')) !== '' ? trim((string) $data['ppjk_nama']) : (string) config('ceisa.company.name', 'PT AGUNG TRANS SOLUSINDO'),
                        'alamatEntitas' => trim((string) ($data['ppjk_alamat'] ?? '')) !== '' ? trim((string) $data['ppjk_alamat']) : (string) config('ceisa.company.address', ''),
                    ];
                })(),
            ],

            // Dokumen Pelengkap Pabean
            'dokumen' => $dokumenRows,

            // Sarana Pengangkut
            'pengangkut' => [
                [
                    'seriPengangkut' => 1,
                    'kodeCaraAngkut' => (string) ($data['cara_angkut'] ?? '1'), // 1: Laut
                    'namaPengangkut' => $data['nama_sarana_pengangkut'] ?? null,
                    'nomorPengangkut' => $data['nomor_voyage'] ?? null,
                    'kodeBendera' => $data['bendera_kapal'] ?? null,
                ],
            ],

            // Kemasan & Peti Kemas
            'kemasan' => $kemasanRows,
            'kontainer' => $kontainerRows,

            // Detil Barang
            'barang' => $formattedBarang,

            // Matriks Pungutan Negara
            'pungutan' => $pungutanMatrix,

            // Komponen Biaya Impor (Default Empty Array)
            'informasiKomponenBiaya' => [],

            // Kompatibilitas untuk Controller Existing
            'header' => [
                'nomorAju' => $nomorAju,
                'kodeDokumen' => '20',
                'kodeKantor' => $kodeKantor,
                'kodePelTujuan' => $kodePelTujuan,
                'kodePelMuat' => $kodePelMuat,
                'kodeJenisImpor' => $data['kode_jenis_impor'] ?? '1',
                'kodeJenisProsedur' => $data['kode_jenis_prosedur'] ?? '1',
                'kodeCaraBayar' => $data['kode_cara_bayar'] ?? '1',
                'kodeValuta' => $kodeValuta,
                'ndbm' => $kurs,
                'cif' => $cif,
                'cifRupiah' => $cifRupiah,
                'fob' => $fob,
                'freight' => $freight,
                'asuransi' => $asuransi,
                'bruto' => (float) ($data['bruto'] ?? 0),
                'netto' => (float) ($data['netto'] ?? 0),
                'totalBeaMasuk' => $totalBeaMasuk,
                'totalPpn' => $totalPpn,
                'totalPph' => $totalPph,
                'totalPungutan' => $totalPungutan,
            ],
        ];
    }

    /**
     * Audit kepatuhan & rekonsiliasi lokal CEISA 4.0 BC 2.0 (Pre-Flight Check).
     * Mengembalikan daftar error pemblokir, warning audit, skor kesiapan (0-100), dan metrik rekonsiliasi Header vs Barang.
     *
     * @return array<string, mixed>
     */
    public static function validateCompliance(array $payload, array $lartasMap = []): array
    {
        $errors = [];
        $warnings = [];
        $checksPassed = 0;
        $checksTotal = 0;

        $addCheck = function (bool $passed, int $stage, string $code, string $field, string $msg, bool $blocking = true) use (&$errors, &$warnings, &$checksPassed, &$checksTotal) {
            $checksTotal++;
            if ($passed) {
                $checksPassed++;
                return;
            }
            $entry = ['stage' => $stage, 'code' => $code, 'field' => $field, 'message' => $msg];
            if ($blocking) {
                $errors[] = $entry;
            } else {
                $warnings[] = $entry;
            }
        };

        $header = is_array($payload['header'] ?? null) ? $payload['header'] : [];
        $nomorAju = (string) ($payload['nomorAju'] ?? ($header['nomorAju'] ?? ''));
        $kodeKantor = (string) ($payload['kodeKantor'] ?? ($header['kodeKantor'] ?? ''));
        $kodeValuta = strtoupper(trim((string) ($payload['kodeValuta'] ?? ($header['kodeValuta'] ?? ''))));
        $kurs = (float) ($payload['ndpbm'] ?? ($header['ndbm'] ?? 0));
        $cif = (float) ($payload['cif'] ?? ($header['cif'] ?? 0));
        $fob = (float) ($payload['fob'] ?? ($header['fob'] ?? 0));
        $bruto = (float) ($payload['bruto'] ?? ($header['bruto'] ?? 0));
        $netto = (float) ($payload['netto'] ?? ($header['netto'] ?? 0));

        // 1. Header Checks
        $addCheck(strlen(preg_replace('/[^0-9A-Za-z]/', '', $nomorAju)) === 26, 1, 'AJU_LENGTH', 'nomorAju', 'Nomor Aju harus 26 karakter standar DJBC.');
        $addCheck(preg_match('/^\d{6}$/', trim($kodeKantor)) === 1, 1, 'KANTOR_CODE', 'kodeKantor', 'Kode Kantor Pabean wajib 6 digit angka (misal: 040300).');

        // 2. Entitas Checks
        $entitasByKode = collect($payload['entitas'] ?? [])->keyBy('kodeEntitas');
        $eImp = $entitasByKode->get('1', []);
        $ePengirim = $entitasByKode->get('9', []);
        $ePpjk = $entitasByKode->get('4', []);
        $impNpwp = preg_replace('/[^0-9]/', '', (string) ($eImp['nomorIdentitas'] ?? ''));
        $addCheck(
            !empty($eImp['namaEntitas']) && in_array(strlen($impNpwp), [15, 16, 22], true),
            2,
            'IMPORTIR_INVALID',
            'entitas.importir',
            'Nama & NPWP/NITKU Importir (15 digit NPWP atau 22 digit NITKU) wajib terisi valid.'
        );
        foreach ([$eImp, $entitasByKode->get('7', []), $entitasByKode->get('11', []), $ePpjk] as $entCheck) {
            if (empty($entCheck)) {
                continue;
            }
            $kEnt = (string) ($entCheck['kodeEntitas'] ?? '');
            $jId = (string) ($entCheck['kodeJenisIdentitas'] ?? '');
            $idDigits = preg_replace('/[^0-9]/', '', (string) ($entCheck['nomorIdentitas'] ?? ''));
            if ($jId === '6' && strlen($idDigits) !== 22 && strlen($idDigits) !== 16) {
                $addCheck(
                    false,
                    2,
                    "NITKU_LENGTH_{$kEnt}",
                    "entitas.{$kEnt}",
                    "Identitas NITKU (kode 6) pada entitas {$kEnt} wajib 22 digit (saat ini " . strlen($idDigits) . ' digit).'
                );
            }
        }
        $pengirimNegara = strtoupper(trim((string) ($ePengirim['kodeNegara'] ?? '')));
        $addCheck(
            !empty($ePengirim['namaEntitas'])
                && preg_match('/^[A-Z]{2}$/', $pengirimNegara) === 1
                && CeisaReference::isValidCode('negara', $pengirimNegara),
            2,
            'PENGIRIM_INVALID',
            'entitas.pengirim',
            'Nama dan Kode Negara ISO-2 Pengirim/Supplier luar negeri wajib terisi dan sesuai referensi resmi.'
        );
        $addCheck(!empty($ePpjk['namaEntitas']), 2, 'PPJK_EMPTY', 'entitas.ppjk', 'Data PPJK sebaiknya dilengkapi sesuai Surat Kuasa.', false);

        // 3. Dokumen Pelengkap Checks
        $dokumen = $payload['dokumen'] ?? [];
        $docCodes = collect($dokumen)->pluck('kodeDokumen')->map(fn ($c) => (string) $c)->all();
        $hasInvoice = in_array('380', $docCodes, true);
        $hasTransportDoc = in_array('705', $docCodes, true) || in_array('740', $docCodes, true);
        $hasPl = in_array('217', $docCodes, true);
        $addCheck($hasInvoice, 3, 'DOC_INVOICE', 'dokumen.380', 'Commercial Invoice (Kode 380) belum tercantum pada tab Dokumen.', false);
        $addCheck($hasTransportDoc, 3, 'DOC_BL_AWB', 'dokumen.705', 'Bill of Lading (705) atau Air Waybill (740) belum tercantum pada tab Dokumen.', false);
        $addCheck($hasPl, 3, 'DOC_PL', 'dokumen.217', 'Packing List (Kode 217) belum tercantum pada tab Dokumen.', false);

        // 4. Pengangkut & Manifes BC 1.1
        $angkut = $payload['pengangkut'][0] ?? [];
        $addCheck(!empty($angkut['namaPengangkut']), 4, 'CARRIER_NAME', 'pengangkut.namaPengangkut', 'Nama Sarana Pengangkut (Kapal/Pesawat) wajib diisi.');
        $addCheck(
            !empty($payload['kodePelMuat']) && (!empty($payload['kodePelTujuan']) || !empty($payload['kodePelBongkar'])),
            4,
            'PORTS_REQUIRED',
            'pengangkut.pelabuhan',
            'Pelabuhan Muat dan Pelabuhan Bongkar wajib dipilih.'
        );
        $addCheck(
            !empty($payload['nomorBc11']) && !empty($payload['posBc11']),
            4,
            'BC11_MISSING',
            'pengangkut.nomorBc11',
            'Nomor & Pos BC 1.1 belum diisi - lengkapi sebelum pengajuan PIB final agar tidak ditolak manifest CEISA.',
            false
        );

        // 5. Kemasan & Kontainer Checks
        $kemasan = $payload['kemasan'] ?? [];
        $totalKemasanHeader = (int) collect($kemasan)->sum(fn ($k) => (int) ($k['jumlahKemasan'] ?? 0));
        $addCheck($totalKemasanHeader > 0, 5, 'KEMASAN_EMPTY', 'kemasan', 'Jumlah kemasan (header) harus lebih dari 0.', false);

        $kontainer = $payload['kontainer'] ?? [];
        $invalidContainers = [];
        foreach ($kontainer as $kRow) {
            $num = strtoupper(trim((string) ($kRow['nomorKontainer'] ?? '')));
            if ($num !== '' && !preg_match('/^[A-Z]{4}[0-9]{7}$/', $num)) {
                $invalidContainers[] = $num;
            }
        }
        $addCheck(
            empty($invalidContainers),
            5,
            'CONTAINER_ISO6346',
            'kontainer',
            'Nomor kontainer tidak sesuai format ISO 6346 (4 huruf + 7 angka): ' . implode(', ', $invalidContainers),
            false
        );

        // 6. Transaksi & Berat Checks
        $addCheck(
            preg_match('/^[A-Z]{3}$/', $kodeValuta) === 1 && CeisaReference::isValidCode('valuta', $kodeValuta),
            6,
            'VALUTA_CODE',
            'kodeValuta',
            'Kode Valuta wajib 3 huruf ISO dan sesuai referensi valuta resmi CEISA (misal: USD, EUR, JPY).'
        );
        $addCheck($kurs > 0, 6, 'KURS_ZERO', 'ndpbm', 'Kurs NDPBM (KMK) harus lebih besar dari 0.');
        $addCheck($cif > 0, 6, 'CIF_ZERO', 'cif', 'Nilai Pabean (CIF) harus lebih besar dari 0.');
        $addCheck($bruto > 0 && $netto > 0, 6, 'WEIGHT_ZERO', 'bruto', 'Berat Kotor (Bruto) dan Berat Bersih (Netto) wajib lebih besar dari 0.');
        $addCheck($bruto >= $netto, 6, 'BRUTO_LT_NETTO', 'netto', "Berat Kotor ({$bruto} KG) tidak boleh lebih kecil dari Berat Bersih ({$netto} KG).");
        if (strtoupper((string) ($payload['kodeAsuransi'] ?? 'LN')) === 'LN' && (float) ($payload['asuransi'] ?? 0) <= 0 && $fob > 0) {
            $addCheck(false, 6, 'ASURANSI_LN_ZERO', 'asuransi', 'Asuransi Luar Negeri (LN) bernilai 0 - pastikan memang polis DN (Kode 430) atau sudah termasuk CIF.', false);
        }

        // 7. Barang & Rekonsiliasi Checks
        $barang = $payload['barang'] ?? [];
        $addCheck(count($barang) > 0, 7, 'BARANG_EMPTY', 'barang', 'Minimal harus ada 1 item barang dalam PIB BC 2.0.');

        $sumBarangCif = 0.0;
        $sumBarangFob = 0.0;
        $sumBarangNetto = 0.0;
        $sumBarangKemasan = 0;
        $badHsItems = [];
        $emptyUraianItems = [];
        $invalidQtyCifItems = [];
        $lartasUnlinked = [];
        $hasLicenseDoc = !empty(array_intersect($docCodes, array_merge(self::LARTAS_DOC_CODES, ['860', '861', '911'])));

        foreach ($barang as $idx => $item) {
            $seri = $item['seriBarang'] ?? ($idx + 1);
            $pos = preg_replace('/[^0-9]/', '', (string) ($item['posTarif'] ?? ''));
            $uraianItem = trim((string) ($item['uraian'] ?? ''));
            if ($uraianItem === '') {
                $emptyUraianItems[] = "Seri #{$seri}";
            }
            $itemQty = (float) ($item['jumlahSatuan'] ?? 0);
            $itemNetto = (float) ($item['netto'] ?? 0);
            $itemCif = (float) ($item['cif'] ?? 0);
            $itemFob = (float) ($item['fob'] ?? $itemCif);

            if ($itemQty <= 0 || $itemCif <= 0) {
                $invalidQtyCifItems[] = "Seri #{$seri}";
            }

            $sumBarangCif += $itemCif;
            $sumBarangFob += $itemFob;
            $sumBarangNetto += $itemNetto;
            $sumBarangKemasan += (int) ($item['jumlahKemasan'] ?? 0);

            if (strlen($pos) !== 8) {
                $badHsItems[] = "Seri #{$seri} ({$pos})";
            }

            $isLartas = ($item['pernyataanLartas'] ?? 'T') === 'Y' || !empty($lartasMap[$pos]['has_lartas']);
            if ($isLartas && empty($item['barangDokumen']) && !$hasLicenseDoc) {
                $lartasUnlinked[] = "Seri #{$seri} (HS {$pos})";
            }
        }

        $addCheck(empty($badHsItems), 7, 'HS_8_DIGIT', 'barang.posTarif', 'Pos Tarif BTKI wajib 8 digit angka pada: ' . implode(', ', $badHsItems));
        $addCheck(empty($emptyUraianItems), 7, 'URAIAN_EMPTY', 'barang.uraian', 'Uraian barang impor wajib diisi pada: ' . implode(', ', $emptyUraianItems));
        $addCheck(empty($invalidQtyCifItems), 7, 'ITEM_QTY_CIF', 'barang.cif', 'Jumlah satuan & nilai CIF tiap barang harus > 0 pada: ' . implode(', ', $invalidQtyCifItems));
        $addCheck(empty($lartasUnlinked), 7, 'LARTAS_DOC_MISSING', 'barang.barangDokumen', 'Item terindikasi Lartas belum memiliki dokumen perizinan K/L terlampir: ' . implode(', ', $lartasUnlinked), false);

        // Rekonsiliasi CIF & Netto
        $cifDiff = round(abs($cif - $sumBarangCif), 2);
        $cifBalanced = $cif <= 0 || ($cifDiff <= max(1.0, $cif * 0.01));
        $addCheck(
            $cifBalanced,
            7,
            'RECONCILE_CIF',
            'barang.cif',
            "Selisih total CIF barang (" . number_format($sumBarangCif, 2) . ") vs Header CIF (" . number_format($cif, 2) . ") sebesar " . number_format($cifDiff, 2) . ".",
            false
        );

        $nettoDiff = round(abs($netto - $sumBarangNetto), 2);
        $nettoBalanced = $netto <= 0 || ($nettoDiff <= max(1.0, $netto * 0.01));
        $addCheck(
            $nettoBalanced,
            7,
            'RECONCILE_NETTO',
            'barang.netto',
            "Selisih total Netto barang (" . number_format($sumBarangNetto, 2) . " KG) vs Header Netto (" . number_format($netto, 2) . " KG).",
            false
        );

        // 8. Pernyataan Checks
        $addCheck(!empty($payload['namaTtd']), 9, 'TTD_MISSING', 'namaTtd', 'Nama penandatangan pernyataan wajib diisi.', false);

        $officialSchema = CeisaPayloadSerializer::validateOfficialSchema(
            CeisaPayloadSerializer::serialize($payload, '20'),
            '20'
        );

        $score = $checksTotal > 0 ? (int) round(($checksPassed / $checksTotal) * 100) : 0;

        return [
            'valid' => count($errors) === 0,
            'ready_to_submit' => count($errors) === 0,
            'score' => $score,
            'checks_passed' => $checksPassed,
            'checks_total' => $checksTotal,
            'errors' => $errors,
            'warnings' => $warnings,
            'official_schema' => $officialSchema,
            'reconciliation' => [
                'header_fob' => round($fob, 2),
                'items_fob' => round($sumBarangFob, 2),
                'header_cif' => round($cif, 2),
                'items_cif' => round($sumBarangCif, 2),
                'cif_diff' => $cifDiff,
                'cif_balanced' => $cifBalanced,
                'header_netto' => round($netto, 2),
                'items_netto' => round($sumBarangNetto, 2),
                'netto_diff' => $nettoDiff,
                'netto_balanced' => $nettoBalanced,
                'header_kemasan' => $totalKemasanHeader,
                'items_kemasan' => $sumBarangKemasan,
            ],
        ];
    }

    /**
     * Daftar kode dokumen Lartas / perizinan K/L standar CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const LARTAS_DOC_CODES = ['800', '810', '814', '831', '852', '853', '854', '856', '857', '858', '862', '872', '880', '882', '885', '888', '943', '944', '951', '952', '956', '958', '959'];

    /**
     * Daftar kode dokumen SKA / Certificate of Origin standar CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const SKA_DOC_CODES = ['860', '861', '863', '864', '865'];

    /**
     * Daftar kode dokumen SKEP Fasilitas & Pembebasan standar CEISA 4.0.
     *
     * @var array<int, string>
     */
    public const FACILITY_DOC_CODES = ['911', '912', '913', '914', '915', '916'];

    /**
     * Normalisasi daftar dokumen PIB untuk kebutuhan resolusi Kolom 33.
     *
     * @param  array<int, array<string, mixed>>  $dokumenList
     * @return array<int, array{seriDokumen:int,kodeDokumen:string,nomorDokumen:string,tanggalDokumen:string,namaDokumen:string}>
     */
    public static function normalizeDocumentsForColumn33(array $dokumenList): array
    {
        $normalizedDocs = [];
        foreach (array_values($dokumenList) as $idx => $doc) {
            if (!is_array($doc)) {
                continue;
            }
            $kode = trim((string) ($doc['kodeDokumen'] ?? ($doc['kode'] ?? '')));
            $seri = (int) ($doc['seriDokumen'] ?? ($doc['no'] ?? ($idx + 1)));
            $nomor = trim((string) ($doc['nomorDokumen'] ?? ($doc['nomor'] ?? '')));
            $tanggal = trim((string) ($doc['tanggalDokumen'] ?? ($doc['tanggal'] ?? '')));
            $nama = trim((string) ($doc['namaDokumen'] ?? ($doc['uraian'] ?? ($doc['nama'] ?? ''))));
            $normalizedDocs[] = [
                'seriDokumen' => $seri,
                'kodeDokumen' => $kode,
                'nomorDokumen' => $nomor,
                'tanggalDokumen' => $tanggal,
                'namaDokumen' => $nama,
            ];
        }

        return $normalizedDocs;
    }

    /**
     * Cari dokumen SKA / COO (kode 861 atau 860) pada daftar dokumen PIB dan kembalikan seri + nomornya.
     *
     * @param  array<int, array<string, mixed>>  $dokumenList
     * @param  array<int, array<string, mixed>>  $linkedBarangDokumen
     * @return array{seriDokumen:int,kodeDokumen:string,nomorDokumen:string,tanggalDokumen:string,namaDokumen:string}|null
     */
    public static function findFormEDocument(array $dokumenList, array $linkedBarangDokumen = []): ?array
    {
        $normalizedDocs = self::normalizeDocumentsForColumn33($dokumenList);
        if ($normalizedDocs === []) {
            return null;
        }

        $linkedSeris = collect($linkedBarangDokumen)
            ->map(fn ($bd) => (int) ($bd['seriDokumen'] ?? 0))
            ->filter(fn ($s) => $s > 0)
            ->all();

        $skaCodes = self::SKA_DOC_CODES;
        if ($linkedSeris !== []) {
            foreach ($normalizedDocs as $nd) {
                if (in_array($nd['kodeDokumen'], $skaCodes, true) && in_array($nd['seriDokumen'], $linkedSeris, true)) {
                    return $nd;
                }
            }
        }

        foreach (['861', '860', '864', '865', '863'] as $priorityCode) {
            foreach ($normalizedDocs as $nd) {
                if ($nd['kodeDokumen'] === $priorityCode) {
                    return $nd;
                }
            }
        }

        return null;
    }

    /**
     * Deteksi skema fasilitas / FTA Kolom 33 secara otomatis berdasarkan dokumen, negara asal barang, dan atribut item.
     *
     * @param  array<string, mixed>|null  $doc
     * @param  array<string, mixed>  $item
     */
    public static function detectColumn33Scheme(?array $doc, string $originCountry = '', array $item = []): string
    {
        if ($doc !== null) {
            $kode = trim((string) ($doc['kodeDokumen'] ?? ''));
            if ($kode === '911') {
                return 'SK_911';
            }
            if ($kode === '912') {
                return 'MASTERLIST';
            }
            if ($kode === '913') {
                return 'KITE';
            }
            if ($kode === '914') {
                return 'TPB_KB';
            }
            if ($kode === '915') {
                return 'SKB_PAJAK';
            }
            if ($kode === '916') {
                return 'PKSI';
            }
            if ($kode === '863') {
                return 'SKA_NON_PREF';
            }
            if (in_array($kode, self::LARTAS_DOC_CODES, true)) {
                return 'LARTAS';
            }

            $hint = strtoupper(trim((string) ($doc['nomorDokumen'] ?? '') . ' ' . (string) ($doc['namaDokumen'] ?? '')));
            if (str_contains($hint, 'IA-CEPA') || str_contains($hint, 'IACEPA')) {
                return 'IACEPA';
            }
            if (str_contains($hint, 'IK-CEPA') || str_contains($hint, 'IKCEPA')) {
                return 'IKCEPA';
            }
            if (str_contains($hint, 'IE-CEPA') || str_contains($hint, 'IECEPA') || str_contains($hint, 'EFTA')) {
                return 'IECEPA';
            }
            if (str_contains($hint, 'IUAE-CEPA') || str_contains($hint, 'IUAECEPA')) {
                return 'IUAECEPA';
            }
            if (str_contains($hint, 'IP-PTA') || str_contains($hint, 'IPPTA')) {
                return 'IPPTA';
            }
            if (str_contains($hint, 'IC-CEPA') || str_contains($hint, 'ICCEPA')) {
                return 'ICCEPA';
            }
            if (str_contains($hint, 'D-8') || str_contains($hint, 'D8 PTA') || str_contains($hint, 'D8PTA')) {
                return 'D8PTA';
            }
            if (str_contains($hint, 'BMDTP')) {
                return 'BMDTP';
            }
            if (str_contains($hint, 'IMPOR SEMENTARA') || str_contains($hint, 'ATA CARNET')) {
                return 'IMPOR_SEMENTARA';
            }
            if (str_contains($hint, 'RE-IMPOR') || str_contains($hint, 'REIMPOR')) {
                return 'RE_IMPOR';
            }
            if (str_contains($hint, 'FORM D') || str_contains($hint, 'ATIGA')) {
                return 'ATIGA';
            }
            if (str_contains($hint, 'FORM E') || str_contains($hint, 'ACFTA') || preg_match('/\bE[A-Z0-9-]*\d{5,}/', $hint)) {
                return 'ACFTA';
            }
            if (str_contains($hint, 'FORM AK') || str_contains($hint, 'AKFTA') || preg_match('/\bAK\d{4,}/', $hint)) {
                return 'AKFTA';
            }
            if (str_contains($hint, 'IJEPA') || str_contains($hint, 'JIEPA') || str_contains($hint, 'IJ-EPA')) {
                return 'IJEPA';
            }
            if (str_contains($hint, 'AJCEP') || str_contains($hint, 'FORM AJ')) {
                return 'AJCEP';
            }
            if (str_contains($hint, 'AANZ') || str_contains($hint, 'AANZFTA')) {
                return 'AANZFTA';
            }
            if (str_contains($hint, 'AIFTA') || str_contains($hint, 'FORM AI')) {
                return 'AIFTA';
            }
            if (str_contains($hint, 'RCEP')) {
                return 'RCEP';
            }
            if (str_contains($hint, 'KITE')) {
                return 'KITE';
            }
        }

        $origin = strtoupper(trim($originCountry));
        if (in_array($origin, ['CN', 'CHN'], true)) {
            return 'ACFTA';
        }
        if (in_array($origin, ['SG', 'SGP', 'MY', 'MYS', 'TH', 'THA', 'VN', 'VNM', 'PH', 'PHL', 'BN', 'BRN', 'LA', 'LAO', 'KH', 'KHM', 'MM', 'MMR', 'ID', 'IDN'], true)) {
            return 'ATIGA';
        }
        if (in_array($origin, ['KR', 'KOR'], true)) {
            return 'AKFTA';
        }
        if (in_array($origin, ['JP', 'JPN'], true)) {
            return 'IJEPA';
        }
        if (in_array($origin, ['AU', 'AUS', 'NZ', 'NZL'], true)) {
            return 'AANZFTA';
        }
        if (in_array($origin, ['IN', 'IND'], true)) {
            return 'AIFTA';
        }
        if (in_array($origin, ['CH', 'CHE', 'NO', 'NOR', 'IS', 'ISL', 'LI', 'LIE'], true)) {
            return 'IECEPA';
        }
        if (in_array($origin, ['AE', 'ARE'], true)) {
            return 'IUAECEPA';
        }
        if (in_array($origin, ['PK', 'PAK'], true)) {
            return 'IPPTA';
        }
        if (in_array($origin, ['CL', 'CHL'], true)) {
            return 'ICCEPA';
        }

        $hsBasis = strtolower((string) ($item['hs_legal_basis'] ?? ($item['hs_info'] ?? '')));
        if (str_contains($hsBasis, 'ia-cepa') || str_contains($hsBasis, 'iacepa')) {
            return 'IACEPA';
        }
        if (str_contains($hsBasis, 'ik-cepa') || str_contains($hsBasis, 'ikcepa')) {
            return 'IKCEPA';
        }
        if (str_contains($hsBasis, 'ie-cepa') || str_contains($hsBasis, 'iecepa') || str_contains($hsBasis, 'efta')) {
            return 'IECEPA';
        }
        if (str_contains($hsBasis, 'iuae-cepa') || str_contains($hsBasis, 'iuaecepa')) {
            return 'IUAECEPA';
        }
        if (str_contains($hsBasis, 'ip-pta') || str_contains($hsBasis, 'ippta')) {
            return 'IPPTA';
        }
        if (str_contains($hsBasis, 'ic-cepa') || str_contains($hsBasis, 'iccepa')) {
            return 'ICCEPA';
        }
        if (str_contains($hsBasis, 'd-8') || str_contains($hsBasis, 'd8pta')) {
            return 'D8PTA';
        }
        if (str_contains($hsBasis, 'bmdtp')) {
            return 'BMDTP';
        }
        if (str_contains($hsBasis, 'atiga') || str_contains($hsBasis, 'form d')) {
            return 'ATIGA';
        }
        if (str_contains($hsBasis, 'akfta') || str_contains($hsBasis, 'form ak')) {
            return 'AKFTA';
        }
        if (str_contains($hsBasis, 'ijepa')) {
            return 'IJEPA';
        }
        if (str_contains($hsBasis, 'ajcep')) {
            return 'AJCEP';
        }
        if (str_contains($hsBasis, 'aanz')) {
            return 'AANZFTA';
        }
        if (str_contains($hsBasis, 'aifta')) {
            return 'AIFTA';
        }
        if (str_contains($hsBasis, 'rcep')) {
            return 'RCEP';
        }
        if (str_contains($hsBasis, 'kite')) {
            return 'KITE';
        }
        if (str_contains($hsBasis, 'acfta') || str_contains($hsBasis, 'form e')) {
            return 'ACFTA';
        }

        return $doc !== null ? 'SKA_UMUM' : 'ACFTA';
    }

    /**
     * Format string Kolom 33 PIB sesuai skema fasilitas / dokumen referensi.
     *
     * @param  array<string, mixed>|null  $doc
     */
    public static function formatColumn33ByScheme(string $scheme, ?array $doc = null): string
    {
        $seri = $doc !== null ? (int) ($doc['seriDokumen'] ?? 0) : 0;
        $no = $doc !== null ? trim((string) ($doc['nomorDokumen'] ?? '')) : '';
        $kode = $doc !== null ? trim((string) ($doc['kodeDokumen'] ?? '')) : '';
        $hasValidNo = $no !== '' && $no !== '-';
        $docRef = '';
        if ($seri > 0) {
            $docRef = $hasValidNo ? "NO. {$no} ({$seri})" : "({$seri})";
        } elseif ($hasValidNo) {
            $docRef = "NO. {$no}";
        }

        return match (strtoupper($scheme)) {
            'ACFTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA) - FORM E {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN-CHINA (ACFTA)',
            'ATIGA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA) - FORM D {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN (ATIGA) - FORM D',
            'AKFTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA) - FORM AK {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN-KOREA (AKFTA) - FORM AK',
            'IJEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-JAPAN (IJEPA)',
            'AJCEP' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN-JAPAN (AJCEP) - FORM AJ {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN-JAPAN (AJCEP)',
            'AANZFTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN-AUSTRALIA-NZ (AANZFTA) - FORM AANZ {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN-AUSTRALIA-NZ (AANZFTA)',
            'AIFTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI ASEAN-INDIA (AIFTA) - FORM AI {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI ASEAN-INDIA (AIFTA)',
            'RCEP' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI RCEP - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI RCEP',
            'IACEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-AUSTRALIA (IA-CEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-AUSTRALIA (IA-CEPA)',
            'IKCEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-KOREA (IK-CEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-KOREA (IK-CEPA)',
            'IECEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-EFTA (IE-CEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-EFTA (IE-CEPA)',
            'IUAECEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-UAE (IUAE-CEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-UAE (IUAE-CEPA)',
            'IPPTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-PAKISTAN (IP-PTA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-PAKISTAN (IP-PTA)',
            'ICCEPA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI INDONESIA-CHILE (IC-CEPA) - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI INDONESIA-CHILE (IC-CEPA)',
            'D8PTA' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI D-8 PTA - SKA {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI D-8 PTA',
            'BMDTP' => $docRef !== ''
                ? "- BEA MASUK DITANGGUNG PEMERINTAH (BMDTP) {$docRef}"
                : '- BEA MASUK DITANGGUNG PEMERINTAH (BMDTP)',
            'IMPOR_SEMENTARA' => $docRef !== ''
                ? "- FASILITAS IMPOR SEMENTARA / ATA CARNET {$docRef}"
                : '- FASILITAS IMPOR SEMENTARA / ATA CARNET',
            'RE_IMPOR' => $docRef !== ''
                ? "- FASILITAS RE-IMPOR BARANG EKSPOR KEMBALI {$docRef}"
                : '- FASILITAS RE-IMPOR BARANG EKSPOR KEMBALI',
            'SKA_UMUM' => $docRef !== ''
                ? "- PREFERENSI TARIF IMPORTASI (COO / SKA) {$docRef}"
                : '- PREFERENSI TARIF IMPORTASI (COO / SKA)',
            'SKA_NON_PREF' => $docRef !== ''
                ? "- SURAT KETERANGAN ASAL NON-PREFERENSI (863) {$docRef}"
                : '- SURAT KETERANGAN ASAL NON-PREFERENSI (863)',
            'KITE' => $docRef !== ''
                ? "- FASILITAS KITE PEMBEBASAN {$docRef}"
                : '- FASILITAS KITE PEMBEBASAN',
            'MASTERLIST' => $docRef !== ''
                ? "- FASILITAS MASTERLIST BKPM / INVESTASI {$docRef}"
                : '- FASILITAS MASTERLIST BKPM / INVESTASI (912)',
            'TPB_KB' => $docRef !== ''
                ? "- FASILITAS KAWASAN BERIKAT / KEK / TPB {$docRef}"
                : '- FASILITAS KAWASAN BERIKAT / KEK / TPB (914)',
            'SKB_PAJAK' => $docRef !== ''
                ? "- BEBAS PPN / PPH PASAL 22 (SKB DJP) {$docRef}"
                : '- BEBAS PPN / PPH PASAL 22 (915)',
            'PKSI' => $docRef !== ''
                ? "- KEPUTUSAN PENETAPAN KLASIFIKASI / TARIF (PKSI) {$docRef}"
                : '- KEPUTUSAN PENETAPAN KLASIFIKASI / TARIF (916)',
            'SK_911' => $docRef !== ''
                ? "- FASILITAS PEMBEBASAN / KERINGANAN BM - SK {$docRef}"
                : '- FASILITAS PEMBEBASAN / KERINGANAN BEA MASUK (911)',
            'LARTAS' => $doc !== null && $seri > 0
                ? ($hasValidNo
                    ? "- WAJIB PEMENUHAN LARTAS - DOK {$kode} NO. {$no} ({$seri})"
                    : "- WAJIB PEMENUHAN LARTAS ({$seri})")
                : '- WAJIB PEMENUHAN LARTAS',
            default => '-',
        };
    }

    /**
     * Susun nilai default Kolom 33 PIB (Keterangan - Fasilitas & No. Urut) per item berdasarkan
     * dokumen tertaut / header (861/860 SKA, 911 SK Fasilitas, Lartas K/L) serta negara asal barang.
     *
     * @param  array<string, mixed>  $item
     * @param  array<int, array<string, mixed>>  $dokumenList
     */
    public static function resolveDefaultColumn33(array $item, array $dokumenList): string
    {
        $explicit = trim((string) ($item['keteranganFasilitas'] ?? ($item['keterangan_fasilitas'] ?? '')));
        if ($explicit !== '' && $explicit !== '-') {
            return $explicit;
        }

        $normalizedDocs = self::normalizeDocumentsForColumn33($dokumenList);
        $linkedDocs = array_values((array) ($item['barangDokumen'] ?? ($item['barang_dokumen'] ?? [])));
        $linkedSeris = collect($linkedDocs)
            ->map(fn ($bd) => (int) ($bd['seriDokumen'] ?? 0))
            ->filter(fn ($s) => $s > 0)
            ->all();

        $originCountry = strtoupper(trim((string) ($item['negara_asal'] ?? ($item['kodeNegaraAsal'] ?? ''))));

        // 1. Deteksi baris Fasilitas & No. Urut (prioritas dokumen tertaut barangDokumen -> header HANYA jika item belum menautkan barangDokumen eksplisit -> fasilitas BM/basis HS)
        $facilityLine = null;
        if ($linkedSeris !== []) {
            foreach ($normalizedDocs as $nd) {
                if (in_array($nd['kodeDokumen'], self::SKA_DOC_CODES, true) && in_array($nd['seriDokumen'], $linkedSeris, true)) {
                    $scheme = self::detectColumn33Scheme($nd, $originCountry, $item);
                    $facilityLine = self::formatColumn33ByScheme($scheme, $nd);
                    break;
                }
            }
            if ($facilityLine === null) {
                foreach ($normalizedDocs as $nd) {
                    if (in_array($nd['kodeDokumen'], self::FACILITY_DOC_CODES, true) && in_array($nd['seriDokumen'], $linkedSeris, true)) {
                        $scheme = self::detectColumn33Scheme($nd, $originCountry, $item);
                        $facilityLine = self::formatColumn33ByScheme($scheme, $nd);
                        break;
                    }
                }
            }
        } else {
            $skaDoc = self::findFormEDocument($dokumenList, $linkedDocs);
            if ($skaDoc !== null) {
                $scheme = self::detectColumn33Scheme($skaDoc, $originCountry, $item);
                $facilityLine = self::formatColumn33ByScheme($scheme, $skaDoc);
            }
            if ($facilityLine === null) {
                foreach ($normalizedDocs as $nd) {
                    if (in_array($nd['kodeDokumen'], self::FACILITY_DOC_CODES, true)) {
                        $scheme = self::detectColumn33Scheme($nd, $originCountry, $item);
                        $facilityLine = self::formatColumn33ByScheme($scheme, $nd);
                        break;
                    }
                }
            }
        }

        if ($facilityLine === null) {
            $tarifs = collect($item['barangTarif'] ?? [])->keyBy('kodeJenisPungutan');
            $bmFas = (string) ($item['kodeFasilitasBm'] ?? ($item['kode_fasilitas_bm'] ?? ($tarifs->get('BM')['kodeFasilitasTarif'] ?? '1')));
            $hsBasis = strtolower((string) ($item['hs_legal_basis'] ?? ($item['hs_info'] ?? '')));
            if ($bmFas === '4' || $bmFas === '2' || str_contains($hsBasis, 'acfta') || str_contains($hsBasis, 'atiga') || str_contains($hsBasis, 'akfta') || str_contains($hsBasis, 'ijepa') || str_contains($hsBasis, 'rcep') || str_contains($hsBasis, 'cepa') || str_contains($hsBasis, 'pta') || str_contains($hsBasis, 'bmdtp') || str_contains($hsBasis, 'kite')) {
                $scheme = self::detectColumn33Scheme(null, $originCountry, $item);
                $facilityLine = self::formatColumn33ByScheme($scheme, null);
            }
        }

        // 2. Deteksi baris Persyaratan Lartas & No. Urut (dari barangDokumen tertaut maupun status Lartas item)
        $requirementLines = [];
        if ($linkedSeris !== []) {
            foreach ($normalizedDocs as $nd) {
                if (in_array($nd['kodeDokumen'], self::LARTAS_DOC_CODES, true) && in_array($nd['seriDokumen'], $linkedSeris, true)) {
                    $requirementLines[] = self::formatColumn33ByScheme('LARTAS', $nd);
                }
            }
        }

        $lartasFlag = strtoupper(trim((string) ($item['pernyataanLartas'] ?? ($item['pernyataan_lartas'] ?? 'T'))));
        $isLartas = in_array($lartasFlag, ['Y', 'YA', 'LARTAS', '1', 'TRUE'], true) || !empty($item['is_lartas']);
        if ($requirementLines === [] && $isLartas) {
            foreach ($normalizedDocs as $nd) {
                if (in_array($nd['kodeDokumen'], self::LARTAS_DOC_CODES, true)) {
                    $requirementLines[] = self::formatColumn33ByScheme('LARTAS', $nd);
                }
            }
            if ($requirementLines === []) {
                $requirementLines[] = self::formatColumn33ByScheme('LARTAS', null);
            }
        }

        $lines = array_values(array_unique(array_filter(array_merge(
            $facilityLine !== null ? [$facilityLine] : [],
            $requirementLines
        ), fn ($l) => trim((string) $l) !== '' && trim((string) $l) !== '-')));

        return $lines !== [] ? implode("\n", $lines) : '-';
    }
}
